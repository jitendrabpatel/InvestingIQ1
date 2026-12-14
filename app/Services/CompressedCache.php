<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Caches large computed arrays in compressed form. The database cache stores each value in a single
 * INSERT, and MariaDB refuses statements bigger than max_allowed_packet (1 MB on a default XAMPP
 * install); month-by-month holdings results for every fund are larger than that once serialized.
 */
class CompressedCache
{
    /**
     * @param  Closure(): array<mixed>  $compute
     * @return array<mixed>
     */
    public static function remember(string $key, int $seconds, Closure $compute): array
    {
        return self::decode(Cache::remember($key, $seconds, fn (): string => self::encode($compute()))) ?? $compute();
    }

    /**
     * The cached value, or null when absent or unreadable.
     *
     * @return array<mixed>|null
     */
    public static function get(string $key): ?array
    {
        return self::decode(Cache::get($key));
    }

    /**
     * @param  array<mixed>  $value
     */
    public static function encode(array $value): string
    {
        return base64_encode((string) gzcompress(serialize($value), 6));
    }

    /**
     * @return array<mixed>|null
     */
    public static function decode(mixed $stored): ?array
    {
        if (! is_string($stored)) {
            return null;
        }

        $raw = base64_decode($stored, true);
        $serialized = $raw === false ? false : @gzuncompress($raw);
        $value = $serialized === false ? false : @unserialize($serialized, ['allowed_classes' => false]);

        return is_array($value) ? $value : null;
    }
}
