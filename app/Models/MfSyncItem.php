<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MfSyncItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scheme_code' => 'integer',
            'is_discovery' => 'boolean',
            'attempts' => 'integer',
            'rows' => 'integer',
            'available_at' => 'datetime',
        ];
    }
}
