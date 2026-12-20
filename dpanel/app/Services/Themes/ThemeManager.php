<?php

namespace App\Services\Themes;

use App\Models\Theme;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Installs, updates, enables/disables, selects, and deletes uploadable UI themes.
 */
class ThemeManager
{
    public function __construct(
        private readonly ThemePackageInspector $inspector,
        private readonly ActivityLogService $activityLog,
    ) {}

    public function themesRoot(): string
    {
        return rtrim((string) config('dpanel.themes.path', storage_path('app/themes')), DIRECTORY_SEPARATOR);
    }

    public function themeDirectory(string $slug): string
    {
        return $this->themesRoot().DIRECTORY_SEPARATOR.$slug;
    }

    /**
     * Guarantee that the built-in `default` theme record always exists.
     */
    public function ensureBuiltinDefault(): Theme
    {
        $existing = Theme::query()->where('slug', Theme::BUILTIN_DEFAULT)->first();
        if ($existing) {
            return $existing;
        }

        $hasAnyDefault = Theme::query()->where('is_default', true)->exists();

        return Theme::query()->create([
            'slug' => Theme::BUILTIN_DEFAULT,
            'name' => 'dPanel Default',
            'version' => '1.0.0',
            'description' => 'The built-in dPanel theme.',
            'author' => 'dPanel',
            'homepage' => null,
            'api_version' => Theme::SUPPORTED_API_VERSION,
            'manifest' => [
                'id' => Theme::BUILTIN_DEFAULT,
                'name' => 'dPanel Default',
                'version' => '1.0.0',
                'api' => Theme::SUPPORTED_API_VERSION,
                'description' => 'The built-in dPanel theme.',
                'author' => 'dPanel',
                'color_modes' => ['light', 'dark'],
                'entry' => [],
                'provides' => ['skin', 'layouts.authenticated', 'layouts.guest'],
            ],
            'checksum' => null,
            'is_builtin' => true,
            'is_default' => ! $hasAnyDefault,
            'enabled' => true,
        ]);
    }

    /**
     * Install a new theme or update an existing theme with the same `id` from a `.zip`.
     *
     * @return array{theme: Theme, updated: bool}
     */
    public function installFromZip(User $admin, string $zipPath): array
    {
        $this->ensureBuiltinDefault();

        $root = $this->themesRoot();
        $stagingParent = $root.DIRECTORY_SEPARATOR.'.staging';
        if (! is_dir($stagingParent) && ! mkdir($stagingParent, 0755, true) && ! is_dir($stagingParent)) {
            throw new \RuntimeException('Cannot create themes staging directory.');
        }

        $stagingDir = $stagingParent.DIRECTORY_SEPARATOR.(string) Str::uuid();
        $inspected = $this->inspector->inspectAndStage($zipPath, $stagingDir);
        $manifest = $inspected['manifest'];

        $targetDir = $this->themeDirectory($manifest->id);
        $backupDir = null;
        $existing = Theme::query()->where('slug', $manifest->id)->first();
        $previousVersion = $existing?->version;

        if ($existing && $existing->isBuiltinDefault()) {
            ThemePackageInspector::deleteDirectory($stagingDir);
            throw ValidationException::withMessages(['theme' => ['The built-in default theme cannot be overwritten.']]);
        }

        try {
            if (is_dir($targetDir)) {
                $backupDir = $stagingParent.DIRECTORY_SEPARATOR.'.backup-'.$manifest->id.'-'.(string) Str::uuid();
                if (! @rename($targetDir, $backupDir)) {
                    throw new \RuntimeException('Failed to back up previous theme files before update.');
                }
            }

            if (! @rename($stagingDir, $targetDir)) {
                throw new \RuntimeException('Failed to move validated theme into place.');
            }

            $theme = DB::transaction(function () use ($admin, $existing, $manifest, $inspected): Theme {
                $attributes = [
                    'name' => $manifest->name,
                    'version' => $manifest->version,
                    'description' => $manifest->description,
                    'author' => $manifest->author,
                    'homepage' => $manifest->homepage,
                    'api_version' => $manifest->api,
                    'manifest' => $manifest->raw,
                    'checksum' => $inspected['checksum'],
                    'installed_by' => $admin->id,
                    'last_error' => null,
                    'last_error_at' => null,
                ];

                if ($existing) {
                    $existing->forceFill($attributes)->save();

                    return $existing->refresh();
                }

                return Theme::query()->create($attributes + [
                    'slug' => $manifest->id,
                    'is_builtin' => false,
                    'is_default' => false,
                    'enabled' => true,
                ]);
            });

            if ($backupDir !== null) {
                ThemePackageInspector::deleteDirectory($backupDir);
            }
        } catch (\Throwable $e) {
            ThemePackageInspector::deleteDirectory($stagingDir);
            if ($backupDir !== null && is_dir($backupDir)) {
                ThemePackageInspector::deleteDirectory($targetDir);
                @rename($backupDir, $targetDir);
            }
            throw $e;
        }

        $updated = $existing !== null;
        $this->activityLog->log($updated ? 'theme.updated' : 'theme.installed', $theme, [
            'slug' => $theme->slug,
            'version' => $theme->version,
            'previous_version' => $previousVersion,
            'checksum' => $theme->checksum,
        ]);

        return ['theme' => $theme, 'updated' => $updated];
    }

    /**
     * Persist a user's personal theme selection. Passing null or '' resets them
     * to follow the server-wide default theme.
     */
    public function selectForUser(User $user, ?string $slug, ThemeResolver $resolver): void
    {
        $slug = $slug !== null ? trim($slug) : null;
        if ($slug === null || $slug === '') {
            $user->forceFill(['ui_theme' => null])->save();

            return;
        }

        $theme = Theme::query()->where('slug', $slug)->first();
        if (! $theme || ! $resolver->isUsable($theme)) {
            throw ValidationException::withMessages(['theme' => ['The selected theme is unavailable or disabled.']]);
        }

        $user->forceFill(['ui_theme' => $theme->slug])->save();
    }

    /**
     * Set the server-wide default theme used by guests and users with ui_theme = NULL.
     */
    public function setServerDefault(User $admin, Theme $theme, ThemeResolver $resolver): Theme
    {
        if (! $resolver->isUsable($theme)) {
            throw ValidationException::withMessages(['theme' => ['Only an enabled, compatible theme can be set as the server default.']]);
        }

        DB::transaction(function () use ($theme): void {
            Theme::query()->where('is_default', true)->update(['is_default' => false]);
            $theme->forceFill(['is_default' => true])->save();
        });

        $this->activityLog->log('theme.default_changed', $theme, [
            'slug' => $theme->slug,
            'version' => $theme->version,
            'changed_by' => $admin->id,
        ]);

        return $theme->refresh();
    }

    public function setEnabled(User $admin, Theme $theme, bool $enabled): Theme
    {
        if ($theme->isBuiltinDefault() && ! $enabled) {
            throw ValidationException::withMessages(['theme' => ['The built-in default theme cannot be disabled.']]);
        }

        DB::transaction(function () use ($theme, $enabled): void {
            $theme->forceFill(['enabled' => $enabled])->save();

            if (! $enabled && $theme->is_default) {
                $theme->forceFill(['is_default' => false])->save();
                $default = $this->ensureBuiltinDefault();
                $default->forceFill(['is_default' => true])->save();
            }
        });

        $this->activityLog->log($enabled ? 'theme.enabled' : 'theme.disabled', $theme, [
            'slug' => $theme->slug,
            'changed_by' => $admin->id,
        ]);

        return $theme->refresh();
    }

    /**
     * Delete a theme, reset all users using it back to server default, and remove
     * its extracted files from storage. Refuses to delete the built-in `default` theme.
     */
    public function delete(User $admin, Theme $theme): void
    {
        if ($theme->isBuiltinDefault()) {
            throw ValidationException::withMessages(['theme' => ['The built-in default theme cannot be deleted.']]);
        }

        $slug = $theme->slug;
        $wasDefault = $theme->is_default;

        DB::transaction(function () use ($theme, $slug, $wasDefault): void {
            User::query()->withoutGlobalScopes()->where('ui_theme', $slug)->update(['ui_theme' => null]);
            $theme->delete();

            if ($wasDefault) {
                $default = $this->ensureBuiltinDefault();
                Theme::query()->where('is_default', true)->update(['is_default' => false]);
                $default->forceFill(['is_default' => true])->save();
            }
        });

        ThemePackageInspector::deleteDirectory($this->themeDirectory($slug));

        $this->activityLog->log('theme.deleted', null, [
            'slug' => $slug,
            'deleted_by' => $admin->id,
        ]);
    }

    public function recordClientError(Theme $theme, string $message): void
    {
        if ($theme->isBuiltinDefault()) {
            return;
        }

        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($message)) ?? '');
        if ($clean === '') {
            return;
        }

        $theme->forceFill([
            'last_error' => mb_substr($clean, 0, 500),
            'last_error_at' => now(),
        ])->save();
    }
}
