<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    public function test_login_page_is_available_to_guests(): void
    {
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertHeader('Server-Timing')
            ->assertSee('Chào mừng trở lại')
            ->assertSee('Đăng nhập')
            ->assertSee('Quên mật khẩu?');
    }

    public function test_forgot_password_page_is_available_and_timed(): void
    {
        $this->get(route('admin.password.request'))
            ->assertOk()
            ->assertHeader('Server-Timing');
    }

    public function test_admin_header_exposes_the_mobile_sidebar_toggle(): void
    {
        $admin = new Admin([
            'name' => 'Test Admin',
            'email' => 'test-admin@example.com',
            'role' => 'admin',
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin');
        $header = view('layouts.partials.header')
            ->with('headerUnreadCount', 0)
            ->with('headerNotifications', collect())
            ->render();

        $this->assertStringContainsString('data-sidebar-mobile-toggle', $header);
        $this->assertStringContainsString('aria-controls="admin-sider"', $header);
    }

    public function test_admin_dashboard_requires_authentication(): void
    {
        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_opening_the_logout_address_redirects_and_signs_nobody_out(): void
    {
        $this->get('/admin/logout')->assertRedirect(route('admin.login'));

        $admin = new Admin([
            'name' => 'Test Admin',
            'email' => 'visit-logout@example.test',
            'role' => 'super_admin',
            'status' => 'active',
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'admin')->get('/admin/logout')->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticated('admin');
    }

    public function test_login_requires_an_email_and_password(): void
    {
        $this->post(route('admin.login.store'), [])
            ->assertSessionHasErrors(['email', 'password']);
    }

    public function test_logging_out_revokes_api_docs_access(): void
    {
        Config::set('app.api_docs_enabled', true);

        $admin = new Admin([
            'name' => 'Test Admin',
            'email' => 'test-admin@example.com',
            'role' => 'admin',
            'status' => 'active',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('api.docs'))
            ->assertOk();

        $this->post(route('admin.logout'))
            ->assertRedirect(route('admin.login'));

        $this->get(route('api.docs'))
            ->assertUnauthorized();
    }
}
