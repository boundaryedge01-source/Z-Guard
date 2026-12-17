<?php

use App\Domain\Assets\AssetService;
use App\Enums\ExpenditureKind;
use App\Enums\RequestStatus;
use App\Models\AssetCategory;
use App\Models\Budget;
use App\Models\Expenditure;
use App\Models\ExpenditureCategory;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo('2027-01-12 09:00:00');
    Notification::fake();
});

function opexCategoryId(): int
{
    return ExpenditureCategory::query()->where('kind', ExpenditureKind::Opex->value)->orderBy('id')->value('id');
}

it('lists expenditure categories with the division budget', function () {
    $org = makeFinanceOrg();
    Budget::query()->create(['department_id' => $org->department->id, 'year' => 2027, 'kind' => ExpenditureKind::Opex->value, 'amount' => 10_000_000]);

    $this->actingAs($org->employee, 'sanctum')->getJson('/api/v1/expenditure-categories')
        ->assertOk()
        ->assertJsonPath('budgets.opex.budget', 10_000_000)
        ->assertJsonPath('budgets.opex.remaining', 10_000_000)
        ->assertJsonPath('budgets.capex', null)
        ->assertJsonStructure(['data' => [['id', 'name', 'kind', 'kind_label']]]);
});

it('submits an expenditure from the app and routes it by amount', function () {
    $org = makeFinanceOrg();
    Budget::query()->create(['department_id' => $org->department->id, 'year' => 2027, 'kind' => ExpenditureKind::Opex->value, 'amount' => 4_000_000]);

    $response = $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/expenditure-requests', [
        'expenditure_category_id' => opexCategoryId(),
        'vendor' => 'Toko Seragam',
        'items' => [
            ['name' => 'Seragam PDL', 'qty' => 10, 'price' => 350_000],
            ['name' => 'Sepatu PDL', 'qty' => 2, 'price' => 400_000],
        ],
        'reason' => 'Seragam personel baru',
    ])->assertCreated()
        ->assertJsonPath('data.type', 'expenditure')
        ->assertJsonPath('data.details.amount', 4_300_000)
        ->assertJsonPath('data.details.items.1.subtotal', 800_000)
        ->assertJsonPath('data.details.kind', 'opex')
        ->assertJsonPath('data.can_cancel', true)
        ->assertJsonCount(2, 'data.steps');

    expect($response->json('warning'))->toContain('Melebihi anggaran divisi sebesar Rp 300.000');
    $id = $response->json('data.id');

    // Atasan melihat rincian dan peringatan anggaran di kotak masuk aplikasi.
    $this->actingAs($org->supervisor, 'sanctum')->getJson("/api/v1/approvals/expenditure/{$id}")
        ->assertOk()
        ->assertJsonPath('data.can_approve', true)
        ->assertJsonPath('data.details.items.0.name', 'Seragam PDL');
    $this->postJson("/api/v1/approvals/expenditure/{$id}/approve")->assertOk();

    $this->actingAs($org->peer, 'sanctum')->getJson("/api/v1/expenditure-requests/{$id}")->assertNotFound();

    $this->actingAs($org->employee, 'sanctum')
        ->putJson("/api/v1/expenditure-requests/{$id}", ['expenditure_category_id' => opexCategoryId(), 'items' => [['name' => 'X', 'qty' => 1, 'price' => 1]], 'reason' => 'x'])
        ->assertStatus(422);

    $this->getJson('/api/v1/expenditure-requests')->assertOk()->assertJsonCount(1, 'data');
});

it('validates expenditure items', function () {
    $org = makeFinanceOrg();

    $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/expenditure-requests', [
        'expenditure_category_id' => opexCategoryId(),
        'items' => [['name' => 'ATK', 'qty' => 0, 'price' => 1000]],
        'reason' => 'ATK',
    ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.qty']);

    $this->postJson('/api/v1/expenditure-requests', ['items' => [], 'reason' => 'x'])
        ->assertUnprocessable()->assertJsonValidationErrors(['expenditure_category_id', 'items']);

    expect(Expenditure::query()->count())->toBe(0);
});

it('lets an employee cancel a pending expenditure', function () {
    $org = makeFinanceOrg();
    $id = $this->actingAs($org->employee, 'sanctum')->postJson('/api/v1/expenditure-requests', [
        'expenditure_category_id' => opexCategoryId(),
        'items' => [['name' => 'Kertas', 'qty' => 5, 'price' => 50_000]],
        'reason' => 'ATK pos',
    ])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/expenditure-requests/{$id}/cancel")->assertOk()->assertJsonPath('data.status', RequestStatus::Cancelled->value);
});

it('shows assets held by the employee and confirms the handover', function () {
    $org = makeFinanceOrg();
    $service = app(AssetService::class);
    $category = AssetCategory::query()->where('name', 'Peralatan Keamanan (HT, CCTV, Metal Detector)')->firstOrFail();
    $asset = $service->register(['name' => 'HT Motorola', 'asset_category_id' => $category->id, 'acquired_on' => '2027-01-05', 'cost' => 2_400_000, 'residual' => 0, 'serial_no' => 'HT-001'], null, $org->finance);
    $assignment = $service->assign($asset, $org->employee->employee, 'Untuk pos depan', $org->hr);

    $this->actingAs($org->employee, 'sanctum')->getJson('/api/v1/assets/mine')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.asset.code', $asset->code)
        ->assertJsonPath('data.0.asset.serial_no', 'HT-001')
        ->assertJsonPath('data.0.needs_confirmation', true)
        ->assertJsonPath('data.0.note', 'Untuk pos depan')
        ->assertJsonMissingPath('data.0.asset.cost');

    $this->actingAs($org->peer, 'sanctum')->postJson("/api/v1/assets/assignments/{$assignment->id}/confirm")->assertNotFound();
    $this->getJson('/api/v1/assets/mine')->assertOk()->assertJsonCount(0, 'data');

    $this->actingAs($org->employee, 'sanctum')
        ->postJson("/api/v1/assets/assignments/{$assignment->id}/confirm", ['device' => 'Samsung A15'])
        ->assertOk()
        ->assertJsonPath('data.needs_confirmation', false);

    expect($assignment->refresh()->confirmed_at)->not->toBeNull()
        ->and($assignment->confirm_device)->toBe('Samsung A15');
});
