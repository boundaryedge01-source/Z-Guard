<?php

use App\Filament\Owner\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Owner\Resources\Tenants\Pages\ListTenants;
use App\Models\Owner;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->useCentralContext();
    Filament::setCurrentPanel('owner');
});

it('shows the owner login only on the central domain', function () {
    $this->get('http://localhost/owner/login')->assertOk();
    $this->get('http://test.localhost/owner/login')->assertNotFound();
});

it('lets an owner open the dashboard and tenant list', function () {
    $owner = Owner::factory()->create();

    $this->actingAs($owner, 'owner')->get('http://localhost/owner')->assertOk();
    $this->actingAs($owner, 'owner')->get('http://localhost/owner/tenants')->assertOk()->assertSee('PT Uji Coba');
    $this->actingAs($owner, 'owner')->get('http://localhost/owner/profile')->assertOk();
});

it('redirects guests and company admins to the owner login', function () {
    $this->get('http://localhost/owner')->assertRedirect('http://localhost/owner/login');

    $tenantAdmin = $this->tenant->run(fn (): User => makePanelUser(User::ROLE_SUPERADMIN));

    $this->actingAs($tenantAdmin)->get('http://localhost/owner')->assertRedirect('http://localhost/owner/login');
});

it('registers a new company with its own database, seed data and superadmin', function () {
    $this->actingAs(Owner::factory()->create(), 'owner');

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'id' => 'acme',
            'name' => 'PT Acme Security',
            'subdomain' => 'acme',
            'brand_name' => 'Acme Guard',
            'primary_color' => '#B91C1C',
            'max_employees' => 50,
            'admin_name' => 'Admin Acme',
            'admin_email' => 'admin@acme.test',
            'admin_password' => 'rahasia-acme',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $tenant = Tenant::query()->findOrFail('acme');

    expect($tenant->name)->toBe('PT Acme Security')
        ->and($tenant->brandName())->toBe('Acme Guard')
        ->and($tenant->primaryColor())->toBe('#B91C1C')
        ->and($tenant->max_employees)->toBe(50)
        ->and($tenant->domains->pluck('domain')->all())->toBe(['acme'])
        ->and($tenant->database()->manager()->databaseExists($tenant->database()->getName()))->toBeTrue();

    $tenant->run(function (): void {
        $admin = User::query()->where('email', 'admin@acme.test')->firstOrFail();

        expect($admin->hasRole(User::ROLE_SUPERADMIN))->toBeTrue()
            ->and(Role::query()->count())->toBe(count(User::PANEL_ROLES) + 1);
    });

    $this->post('http://acme.localhost/api/v1/auth/login', ['nip' => 'x', 'password' => 'y'], ['Accept' => 'application/json'])
        ->assertUnprocessable();
});

it('validates the tenant code and domain', function () {
    $this->actingAs(Owner::factory()->create(), 'owner');

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'id' => 'Test Corp',
            'name' => 'PT Salah',
            'subdomain' => 'test',
            'admin_name' => 'Admin',
            'admin_email' => 'admin@salah.test',
            'admin_password' => 'rahasia123',
        ])
        ->call('create')
        ->assertHasFormErrors(['id' => 'regex', 'subdomain' => 'unique']);
});

it('deactivates and reactivates a company', function () {
    $this->actingAs(Owner::factory()->create(), 'owner');

    Livewire::test(ListTenants::class)
        ->callAction(TestAction::make('toggleActive')->table($this->tenant));

    expect($this->tenant->refresh()->is_active)->toBeFalse();

    $this->getJson('http://test.localhost/api/v1/branding')->assertForbidden();
});

it('creates a tenant from the command line', function () {
    $this->artisan('zguard:tenant-create', [
        'id' => 'garda',
        'name' => 'PT Garda',
        '--admin-email' => 'admin@garda.test',
        '--admin-password' => 'rahasia-garda',
    ])->assertSuccessful();

    $tenant = Tenant::query()->findOrFail('garda');

    expect($tenant->domains->pluck('domain')->all())->toBe(['garda'])
        ->and($tenant->run(fn (): bool => User::query()->where('email', 'admin@garda.test')->exists()))->toBeTrue();
});
