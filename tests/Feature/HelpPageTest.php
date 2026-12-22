<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class HelpPageTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_guide_is_public_and_explains_terms_like_pp(): void
    {
        $this->get(route('help.index'))
            ->assertOk()
            ->assertSee('How to use InvestingIQ')
            ->assertSee('Glossary of terms')
            ->assertSee('pp (percentage points)')
            ->assertSee('Momentum Dashboard')
            ->assertSee('MF Trends')
            ->assertDontSee('id="admin"', false);
    }

    public function test_admins_see_the_admin_tools_section(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('help.index'))
            ->assertOk()
            ->assertSee('id="admin"', false)
            ->assertSee('Automatic intraday updates', false);
    }
}
