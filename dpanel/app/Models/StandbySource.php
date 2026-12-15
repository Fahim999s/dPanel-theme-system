<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A website of this panel that another dPanel keeps a standby copy of. */
class StandbySource extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'user_id', 'website_id', 'domain', 'standby_name', 'fenced_at', 'closed_at'];

    protected function casts(): array
    {
        return ['fenced_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'domain' => $this->domain,
            'standby_name' => $this->standby_name,
            'fenced_at' => $this->fenced_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
