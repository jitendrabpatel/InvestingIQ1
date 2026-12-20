<?php

namespace App\Support;

use App\Models\User;
use App\Services\FeatureAccess;
use Illuminate\Support\Collection;

/**
 * The menu entries of config/modules.php as one visitor may see them, shared by the sidebar, the
 * phone's bottom bar, the section tabs and the breadcrumbs.
 */
class Navigation
{
    /** Pages without a menu entry of their own, and the entry they are reached from. */
    private const PARENTS = [
        'insights.*' => 'dashboard',
        'research.*' => 'dashboard',
        'settings.display' => 'profile',
        'brokers.*' => 'portfolio.index',
    ];

    public function __construct(private readonly FeatureAccess $features) {}

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function modules(?User $user): Collection
    {
        $isAdmin = $user?->isAdmin() ?? false;

        return collect(config('modules'))
            ->filter(function (array $module) use ($user, $isAdmin): bool {
                if (($module['auth_only'] ?? false) && $user === null) {
                    return false;
                }
                if ($isAdmin) {
                    return true;
                }

                return ! ($module['admin_only'] ?? false)
                    && ! (isset($module['feature']) && $this->features->isHiddenFor($module['feature'], $user));
            })
            ->values();
    }

    /**
     * The menu entry the current page belongs to.
     *
     * @return array<string, mixed>|null
     */
    public function current(?User $user): ?array
    {
        $modules = $this->modules($user);
        $module = $modules->first(fn (array $module): bool => request()->routeIs(...$module['active']));
        if ($module !== null) {
            return $module;
        }

        foreach (self::PARENTS as $pattern => $route) {
            if (request()->routeIs($pattern)) {
                return $modules->firstWhere('route', $route);
            }
        }

        return null;
    }
}
