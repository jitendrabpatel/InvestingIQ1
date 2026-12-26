<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AppShellTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guest_sees_the_responsive_shell_without_private_modules(): void
    {
        $response = $this->get(route('risk-calculator.index'));

        $response->assertOk()
            ->assertSee('id="app-sidebar"', false)
            ->assertSee('id="mobile-nav-drawer"', false)
            ->assertSee('data-global-search-input', false)
            ->assertSee('aria-keyshortcuts="Control+K Meta+K"', false)
            ->assertSee('action="'.route('search').'"', false)
            ->assertSee('aria-label="Quick navigation"', false)
            ->assertSee('Risk Calculator')
            ->assertDontSee(route('watchlists.index'), false)
            ->assertDontSee(route('admin.dashboard'), false);
    }

    public function test_authenticated_user_sees_watchlists_as_an_independent_active_module(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('watchlists.index'));

        $response->assertOk()
            ->assertSee(route('watchlists.index'), false)
            ->assertSee('aria-current="page"', false)
            ->assertDontSee(route('admin.dashboard'), false);
    }

    public function test_admin_sees_the_admin_module_in_navigation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get(route('risk-calculator.index'));

        $response->assertOk()
            ->assertSee(route('admin.dashboard'), false)
            ->assertSee('Admin Panel')
            ->assertSee('data-menu-group="Admin System" data-default-open="1"', false)
            ->assertSee(route('admin.settings.index'), false)
            ->assertSee('System Settings')
            ->assertSee(route('admin.system.index'), false)
            ->assertSee('System Health');

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.settings.index'), false)
            ->assertSee(route('admin.system.index'), false);
    }

    public function test_bottom_bar_groups_research_and_reserves_the_first_tab_for_admins(): void
    {
        $user = User::factory()->subscribed('PRO')->create();

        $html = $this->actingAs($user)->get(route('risk-calculator.index'))->assertOk()->getContent();
        $bar = str($html)->betweenFirst('id="app-bottom-nav"', '</nav>');

        $this->assertSame(3, $bar->substrCount('data-drawer-open'));
        $this->assertFalse($bar->contains('Admin'));
        $this->assertMatchesRegularExpression('/>MF<.*?>Stocks<.*?>Menu</s', (string) $bar);

        $admin = User::factory()->create(['role' => 'admin']);
        $html = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();
        $bar = str($html)->betweenFirst('id="app-bottom-nav"', '</nav>');
        $this->assertSame(4, $bar->substrCount('data-drawer-open'));
        $this->assertMatchesRegularExpression('/>Admin<.*?>MF<.*?>Stocks<.*?>Menu</s', (string) $bar);
        $this->assertMatchesRegularExpression('/aria-label="Stocks".*?aria-current="true".*?>Stocks</s', (string) $bar);
    }

    public function test_every_menu_entry_has_a_route_and_an_icon(): void
    {
        foreach (config('modules') as $module) {
            $this->assertTrue(Route::has($module['route']), $module['route']);
            $this->assertStringContainsString("'{$module['icon']}' =>", file_get_contents(resource_path('views/components/ui/icon.blade.php')));
        }
    }

    public function test_a_page_below_a_module_links_back_to_it(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('settings.display'))
            ->assertOk()
            ->assertSee('aria-label="Breadcrumb"', false)
            ->assertSee('data-back-link', false);

        $this->get(route('risk-calculator.index'))->assertDontSee('aria-label="Breadcrumb"', false);
    }
}
