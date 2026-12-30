<?php

namespace App\Services\Settings;

use App\Models\Setting;
use App\Models\SettingGroup;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Admin-editable settings (catalog in config/settings.php, values in the `setting_groups` and
 * `settings` tables). Saved values replace the matching .env-based config at the start of every
 * request; anything not saved keeps its .env value.
 */
class SystemSettings
{
    /**
     * Config values as .env set them, before any saved value replaced them, keyed by config path.
     *
     * @var array<string, mixed>
     */
    private array $envValues = [];

    /**
     * @return array<string, array{name: string, description: string, fields: array<string, array<string, mixed>>}>
     */
    public function groups(): array
    {
        return config('settings.groups', []);
    }

    /**
     * @return array{name: string, description: string, fields: array<string, array<string, mixed>>}
     */
    public function group(string $groupKey): array
    {
        return $this->groups()[$groupKey] ?? throw new InvalidArgumentException("Unknown settings group [{$groupKey}].");
    }

    /**
     * Overlay every saved value onto the running config. Called once per request from AppServiceProvider;
     * does nothing before the tables exist (fresh install, first migrate).
     */
    public function applyToConfig(): void
    {
        try {
            $saved = $this->savedRows();
        } catch (Throwable) {
            return;
        }

        foreach ($this->groups() as $groupKey => $group) {
            foreach ($group['fields'] as $fieldKey => $field) {
                $value = $this->envValue($field);
                $row = $saved->get($groupKey.'.'.$fieldKey);
                if ($row !== null) {
                    $value = $this->readValue($row, $field) ?? $value;
                }
                config([$field['config'] => $value]);
            }
        }

        // Derived from the driver in config/sms.php, so it has to follow a saved driver.
        config(['sms.available' => config('sms.driver') !== 'log']);
    }

    /**
     * What the admin form shows for one group: current values (never secrets) and where each comes from.
     *
     * @return array<string, array{value: mixed, source: string, secret_hint: ?string, updated: ?string}>
     */
    public function formState(string $groupKey): array
    {
        $group = $this->group($groupKey);
        $saved = $this->savedRows();
        $state = [];

        foreach ($group['fields'] as $fieldKey => $field) {
            $row = $saved->get($groupKey.'.'.$fieldKey);
            $current = $row !== null ? config($field['config']) : $this->envValue($field);
            $isSecret = $field['type'] === 'secret';
            $state[$fieldKey] = [
                'value' => $isSecret ? null : $this->display($current, $field),
                'source' => $row !== null ? 'database' : (filled($current) ? 'env' : 'none'),
                'secret_hint' => $isSecret && filled($current)
                    ? (str_starts_with($fieldKey, 'angelone_') || strlen((string) $current) <= 4 ? '••••' : '••••'.substr((string) $current, -4))
                    : null,
                'updated' => $row !== null ? trim(($row->updated_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? '').' '.($row->editor ? 'by '.$row->editor->name : '')) : null,
            ];
        }

        return $state;
    }

    /**
     * Save one group from the admin form. Empty text means "use .env again"; an empty secret keeps the
     * one saved unless its "clear" box is ticked.
     *
     * @param  array<string, mixed>  $input
     * @param  array<int, string>  $clear  Secret field keys to remove from the database.
     */
    public function save(string $groupKey, array $input, array $clear, ?User $editor): void
    {
        $group = $this->group($groupKey);
        $groupRow = $this->groupRow($groupKey, $group);

        foreach ($group['fields'] as $fieldKey => $field) {
            $raw = $input[$fieldKey] ?? null;
            $value = is_string($raw) ? trim($raw) : $raw;

            if ($field['type'] === 'secret') {
                if (in_array($fieldKey, $clear, true)) {
                    $groupRow->settings()->where('key', $fieldKey)->delete();
                } elseif (filled($value)) {
                    $this->store($groupRow, $fieldKey, $field, (string) $value, $editor);
                }

                continue;
            }

            if (blank($value)) {
                $groupRow->settings()->where('key', $fieldKey)->delete();
            } else {
                $this->store($groupRow, $fieldKey, $field, (string) $value, $editor);
            }
        }

        $this->applyToConfig();
    }

    /**
     * Copy the values the server currently has from .env into the database, for fields not saved yet.
     * Returns how many values were copied.
     */
    public function importFromEnv(?User $editor = null, ?string $onlyGroup = null): int
    {
        $saved = $this->savedRows();
        $copied = 0;

        foreach ($this->groups() as $groupKey => $group) {
            if ($onlyGroup !== null && $onlyGroup !== $groupKey) {
                continue;
            }
            foreach ($group['fields'] as $fieldKey => $field) {
                $current = $this->envValue($field);
                if ($saved->has($groupKey.'.'.$fieldKey) || blank($current)) {
                    continue;
                }
                $this->store($this->groupRow($groupKey, $group), $fieldKey, $field, (string) $this->display($current, $field), $editor);
                $copied++;
            }
        }

        return $copied;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function envValue(array $field): mixed
    {
        if (! array_key_exists($field['config'], $this->envValues)) {
            $this->envValues[$field['config']] = config($field['config']);
        }

        return $this->envValues[$field['config']];
    }

    /**
     * Saved rows keyed "group.field".
     *
     * @return Collection<string, Setting>
     */
    private function savedRows(): Collection
    {
        return Setting::query()->with(['group:id,key', 'editor:id,name'])->get()
            ->keyBy(fn (Setting $setting): string => ($setting->group?->key ?? '').'.'.$setting->key);
    }

    /**
     * @param  array{name: string, description: string}  $group
     */
    private function groupRow(string $groupKey, array $group): SettingGroup
    {
        return SettingGroup::query()->updateOrCreate(['key' => $groupKey], ['name' => $group['name'], 'description' => mb_substr($group['description'], 0, 500)]);
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function store(SettingGroup $groupRow, string $fieldKey, array $field, string $value, ?User $editor): void
    {
        $isSecret = $field['type'] === 'secret';
        $groupRow->settings()->updateOrCreate(['key' => $fieldKey], [
            'value' => $isSecret ? Crypt::encryptString($value) : $value,
            'is_secret' => $isSecret,
            'updated_by' => $editor?->id,
        ]);
    }

    /**
     * The config value for a saved row, or null when a secret cannot be decrypted (saved under another
     * APP_KEY): the .env value is then used instead.
     *
     * @param  array<string, mixed>  $field
     */
    private function readValue(Setting $row, array $field): mixed
    {
        $value = (string) $row->value;
        if ($row->is_secret) {
            try {
                $value = Crypt::decryptString($value);
            } catch (Throwable) {
                Log::warning('A saved setting could not be decrypted; using the .env value', ['setting' => $row->key]);

                return null;
            }
        }

        return match ($field['type']) {
            'number' => (int) $value * ($field['multiplier'] ?? 1),
            'emails' => array_values(array_filter(array_map('trim', explode(',', $value)))),
            default => $value,
        };
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function display(mixed $value, array $field): mixed
    {
        if (isset($field['multiplier']) && is_numeric($value)) {
            return (int) ceil($value / $field['multiplier']);
        }

        return is_array($value) ? implode(', ', $value) : $value;
    }
}
