<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MfSyncRun extends Model
{
    public const ACTIVE = ['discovering', 'running', 'finalizing'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['heartbeat_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(MfSyncItem::class);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }
}
