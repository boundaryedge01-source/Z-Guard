<?php

use App\Enums\Module;
use App\Enums\RequestType;
use App\Models\User;

it('hides optional modules from the web panel and the API when they are switched off', function () {
    $admin = makePanelUser(User::ROLE_SUPERADMIN);
    $this->actingAs($admin)->get('/admin/payroll-periods')->assertOk();

    tenant()->update(['modules' => []]);

    expect(Module::Payroll->enabled())->toBeFalse()
        ->and(RequestType::enabledValues())->not->toContain('loan')
        ->and(RequestType::options())->toHaveKey('leave')->not->toHaveKey('expenditure');

    $this->actingAs($admin)->get('/admin/payroll-periods')->assertForbidden();
    $this->actingAs($admin)->get('/admin/journals')->assertForbidden();
    $this->actingAs($admin)->get('/admin/assets')->assertForbidden();
    $this->actingAs($admin)->get('/admin/financial-reports')->assertForbidden();
    $this->actingAs($admin)->get('/admin/attendances')->assertOk();

    $employee = makeEmployeeUser();
    $this->actingAs($employee, 'sanctum')->getJson('/api/v1/payslips')->assertForbidden();
    $this->actingAs($employee, 'sanctum')->getJson('/api/v1/loan-requests')->assertForbidden();
    $this->actingAs($employee, 'sanctum')->getJson('/api/v1/leave-requests')->assertOk();
    $this->actingAs($employee, 'sanctum')->getJson('/api/v1/me')->assertJsonPath('data.modules', []);
});

it('keeps every module on for companies that never chose (older installs)', function () {
    expect(tenant()->modules)->toBeNull()
        ->and(Module::enabledValues())->toBe(['payroll', 'finance', 'assets', 'resignation']);
});
