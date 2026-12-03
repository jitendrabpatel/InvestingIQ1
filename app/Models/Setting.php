<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved value that replaces a .env setting. Secret values are encrypted with APP_KEY by
 * App\Services\Settings\SystemSettings before they reach this table.
 */
class Setting extends Model
{
    protected $fillable = ['setting_group_id', 'key', 'value', 'is_secret', 'updated_by'];

    protected $hidden = ['value'];

    protected function casts(): array
    {
        return ['is_secret' => 'boolean'];
    }

    /**
     * @return BelongsTo<SettingGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(SettingGroup::class, 'setting_group_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
