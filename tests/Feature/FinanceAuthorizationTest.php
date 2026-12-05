<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FinanceAuthorizationTest extends TestCase
{
    public function test_finance_gate_allows_finance_and_admin_roles_only(): void
    {
        foreach (['finance', 'admin'] as $role) {
            $this->assertTrue(Gate::forUser(new User(['role' => $role]))->allows('finance'));
        }

        foreach (['approver', 'user'] as $role) {
            $this->assertFalse(Gate::forUser(new User(['role' => $role]))->allows('finance'));
        }
    }

    public function test_user_management_is_admin_only(): void
    {
        $this->assertTrue(Gate::forUser(new User(['role' => 'admin']))->allows('admin'));
        $this->assertFalse(Gate::forUser(new User(['role' => 'finance']))->allows('admin'));

        foreach ([
            'master.users.index',
            'master.users.create',
            'master.users.edit',
            'api.users.datatables',
            'api.users.store',
            'api.users.update',
            'api.users.destroy',
        ] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, "Route {$routeName} should exist.");
            $this->assertContains('can:admin', $route->getAction('middleware'), "{$routeName} should require admin access.");
        }
    }

    public function test_finance_menu_does_not_show_user_management(): void
    {
        $financeUser = new User(['name' => 'Finance', 'email' => 'finance@example.test', 'role' => 'finance']);
        $financeUser->setRelation('company', null);

        $this->actingAs($financeUser);
        $menu = view('components.navbar')->render();

        $this->assertStringNotContainsString('User Management', $menu);
        $this->assertStringContainsString('Chart of Account', $menu);
        $this->assertStringNotContainsString('Contact Group', $menu);

        $adminUser = new User(['name' => 'Admin', 'email' => 'admin@example.test', 'role' => 'admin']);
        $adminUser->setRelation('company', null);

        $this->actingAs($adminUser);
        $menu = view('components.navbar')->render();

        $this->assertStringContainsString('User Management', $menu);
        $this->assertStringContainsString('Master Data', $menu);
    }

    public function test_financial_pages_and_apis_require_finance_access(): void
    {
        foreach ([
            'master.chart-of-accounts.index',
            'transaction.cash-banks.index',
            'report.account-statement.index',
            'api.chart-of-accounts.index',
            'api.cash-banks.index',
            'api.reports.account-statement',
        ] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, "Route {$routeName} should exist.");
            $this->assertContains('can:finance', $route->getAction('middleware'), "{$routeName} should require finance access.");
        }
    }
}
