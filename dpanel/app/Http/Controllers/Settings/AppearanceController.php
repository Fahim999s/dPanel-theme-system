<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Theme;
use App\Models\User;
use App\Services\Themes\ThemeManager;
use App\Services\Themes\ThemeResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings -> Appearance: every authenticated user can pick their own UI theme
 * (or follow the server default); only admins can upload, update, enable/disable,
 * delete, or change the server-wide default theme.
 */
class AppearanceController extends Controller
{
    public function __construct(
        private readonly ThemeManager $manager,
        private readonly ThemeResolver $resolver,
    ) {}

    public function index(Request $request): Response
    {
        $this->manager->ensureBuiltinDefault();
        $this->manager->syncFromDisk();

        $user = $request->user();
        $isAdmin = $user->hasRole('admin');
        $safeMode = $request->query('theme') === Theme::BUILTIN_DEFAULT;

        $usageCounts = $isAdmin
            ? User::query()
                ->whereNotNull('ui_theme')
                ->selectRaw('ui_theme, count(*) as total')
                ->groupBy('ui_theme')
                ->pluck('total', 'ui_theme')
                ->all()
            : [];

        $themes = Theme::query()
            ->orderByDesc('is_builtin')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->filter(fn (Theme $theme): bool => $isAdmin || $this->resolver->isUsable($theme))
            ->map(fn (Theme $theme): array => $this->present($theme, $isAdmin, (int) ($usageCounts[$theme->slug] ?? 0)))
            ->values();

        $serverDefault = Theme::query()->where('is_default', true)->value('slug') ?? Theme::BUILTIN_DEFAULT;
        $maxZipBytes = (int) config('dpanel.themes.max_zip_bytes', 20 * 1024 * 1024);

        return Inertia::render('Settings/Appearance/Index', [
            'themes' => $themes,
            'activeTheme' => $this->resolver->forUser($user, $safeMode),
            'serverDefault' => $serverDefault,
            'userSelection' => $user->ui_theme ?: null,
            'canManage' => $isAdmin,
            'limits' => [
                'max_zip_mb' => round($maxZipBytes / (1024 * 1024), 1),
            ],
        ]);
    }

    /** Switch the signed-in user's personal UI theme (null/empty = follow server default). */
    public function select(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'theme' => ['nullable', 'string', 'max:64'],
        ]);

        $this->manager->selectForUser($request->user(), $validated['theme'] ?? null, $this->resolver);

        return response()->json([
            'ok' => true,
            'message' => 'Theme preference saved.',
            'user_selection' => $request->user()->fresh()?->ui_theme ?: null,
            'theme' => $this->resolver->forUser($request->user()->fresh()),
        ]);
    }

    /** Admin only: upload a built `.zip` theme package to install or update it. */
    public function store(Request $request): JsonResponse
    {
        $maxKb = (int) ceil(((int) config('dpanel.themes.max_zip_bytes', 20 * 1024 * 1024)) / 1024);
        $request->validate([
            'archive' => ['required', 'file', 'mimes:zip', "max:{$maxKb}"],
        ]);

        $file = $request->file('archive');
        $result = $this->manager->installFromZip($request->user(), (string) $file->getRealPath());
        $theme = $result['theme'];
        $updated = $result['updated'];

        return response()->json([
            'ok' => true,
            'updated' => $updated,
            'message' => $updated
                ? "{$theme->name} updated to v{$theme->version}."
                : "{$theme->name} v{$theme->version} installed.",
            'theme' => $this->present($theme, true, User::query()->where('ui_theme', $theme->slug)->count()),
        ], $updated ? 200 : 201);
    }

    /** Admin only: set the server-wide default theme. */
    public function setDefault(Request $request, string $token, string $themeId): JsonResponse
    {
        $theme = Theme::query()->findOrFail($themeId);
        $updated = $this->manager->setServerDefault($request->user(), $theme, $this->resolver);

        return response()->json([
            'ok' => true,
            'message' => "{$updated->name} is now the server default theme.",
            'theme' => $this->present($updated, true, User::query()->where('ui_theme', $updated->slug)->count()),
        ]);
    }

    /** Admin only: enable or disable an installed theme. */
    public function state(Request $request, string $token, string $themeId): JsonResponse
    {
        $theme = Theme::query()->findOrFail($themeId);
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $updated = $this->manager->setEnabled($request->user(), $theme, (bool) $validated['enabled']);

        return response()->json([
            'ok' => true,
            'message' => $updated->enabled ? "{$updated->name} enabled." : "{$updated->name} disabled.",
            'theme' => $this->present($updated, true, User::query()->where('ui_theme', $updated->slug)->count()),
        ]);
    }

    /** Admin only: delete an installed theme (built-in `default` is refused). */
    public function destroy(Request $request, string $token, string $themeId): JsonResponse
    {
        $theme = Theme::query()->findOrFail($themeId);
        $name = $theme->name;
        $this->manager->delete($request->user(), $theme);

        return response()->json([
            'ok' => true,
            'message' => "{$name} deleted.",
        ]);
    }

    /** Authenticated users: report a client-side load/render error for diagnostics. */
    public function report(Request $request, string $token, string $themeKey): JsonResponse
    {
        $validated = $request->validate([
            'error' => ['required', 'string', 'max:500'],
        ]);

        $theme = ctype_digit($themeKey)
            ? Theme::query()->find($themeKey)
            : Theme::query()->where('slug', $themeKey)->first();

        if ($theme && ! $theme->isBuiltinDefault()) {
            $this->manager->recordClientError($theme, $validated['error']);
        }

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> */
    private function present(Theme $theme, bool $isAdmin, int $usersCount): array
    {
        $payload = [
            'id' => $theme->id,
            'slug' => $theme->slug,
            'name' => $theme->name,
            'version' => $theme->version,
            'release' => $theme->releaseTag(),
            'description' => $theme->description,
            'author' => $theme->author,
            'homepage' => $theme->homepage,
            'license' => $theme->manifest['license'] ?? null,
            'api_version' => $theme->api_version,
            'is_builtin' => $theme->isBuiltinDefault(),
            'is_default' => $theme->is_default,
            'enabled' => $theme->enabled,
            'usable' => $this->resolver->isUsable($theme),
            'color_modes' => $theme->colorModes(),
            'provides' => $theme->provides(),
            'screenshot_url' => $this->resolver->screenshotUrl($theme),
            'has_css' => $theme->entryCss() !== null,
            'has_js' => $theme->entryJs() !== null,
        ];

        if ($isAdmin) {
            $payload['checksum'] = $theme->checksum;
            $payload['users_count'] = $usersCount;
            $payload['last_error'] = $theme->last_error;
            $payload['last_error_at'] = $theme->last_error_at?->toIso8601String();
            $payload['installed_at'] = $theme->created_at?->toIso8601String();
            $payload['updated_at'] = $theme->updated_at?->toIso8601String();
        }

        return $payload;
    }
}
