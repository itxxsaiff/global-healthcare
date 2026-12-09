<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Tests\TestCase;

class AdminTwoFactorSwitchTest extends TestCase
{
    public function test_production_admin_needs_2fa_unless_switched_off_for_testing(): void
    {
        $admin = User::factory()->admin()->create();
        $this->app->detectEnvironment(fn () => 'production');

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertRedirect(route('account.edit'));

        config(['platform.admin_require_2fa' => false]);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
    }
}
