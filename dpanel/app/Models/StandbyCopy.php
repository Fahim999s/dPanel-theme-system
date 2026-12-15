<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A website of another dPanel kept up to date on this server (StandbyService). */
class StandbyCopy extends Model
{
    /** setting_up → running → promoting → promoted; failed: the set-up did not finish. */
    public const FOLLOWING = ['running', 'promoting'];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id', 'connection_id', 'user_id', 'website_id', 'domain', 'status', 'message', 'options', 'health',
        'checked_at', 'main_down_since', 'alerted', 'fence_pending', 'promoted_at',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'health' => 'array',
            'checked_at' => 'datetime',
            'main_down_since' => 'datetime',
            'fence_pending' => 'boolean',
            'promoted_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(PanelConnection::class, 'connection_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'connection_id' => $this->connection_id,
            'website_id' => $this->website_id,
            'domain' => $this->domain,
            'status' => $this->status,
            'message' => $this->message,
            'health' => $this->health,
            'files_every' => (int) ($this->options['files_every'] ?? 60),
            'checked_at' => $this->checked_at?->toIso8601String(),
            'main_down_since' => $this->main_down_since?->toIso8601String(),
            'fence_pending' => $this->fence_pending,
            'promoted_at' => $this->promoted_at?->toIso8601String(),
        ];
    }
}
