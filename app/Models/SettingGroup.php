<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One group of admin-editable settings (Email, AI services, ...), as listed in config/settings.php.
 */
class SettingGroup extends Model
{
    protected $fillable = ['key', 'name', 'description'];

    /**
     * @return HasMany<Setting, $this>
     */
    public function settings(): HasMany
    {
        return $this->hasMany(Setting::class);
    }
}
