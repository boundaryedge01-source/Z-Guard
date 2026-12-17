<?php

namespace App\Http\Controllers\Api\V1\Requests;

use App\Domain\Approvals\Approvable;
use App\Domain\Assets\ExpenditureService;
use App\Enums\ExpenditureKind;
use App\Enums\RequestType;
use App\Http\Requests\Api\Requests\ExpenditureRequest;
use App\Models\Employee;
use App\Models\Expenditure;
use App\Models\ExpenditureCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpenditureController extends EmployeeRequestController
{
    public function __construct(private ExpenditureService $service) {}

    protected function type(): RequestType
    {
        return RequestType::Expenditure;
    }

    public function store(ExpenditureRequest $request): JsonResponse
    {
        return $this->storeValidated($request);
    }

    public function update(ExpenditureRequest $request, int $id): JsonResponse
    {
        return $this->updateValidated($request, $id);
    }

    /**
     * Kategori pengeluaran aktif dan sisa anggaran divisi pegawai untuk formulir di aplikasi.
     */
    public function categories(Request $request): JsonResponse
    {
        $departmentId = $request->user()->employee?->department_id;
        $year = (int) now()->year;

        $budgets = [];
        foreach (ExpenditureKind::cases() as $kind) {
            $budgets[$kind->value] = $this->service->budgetStatus($departmentId, $year, $kind);
        }

        return response()->json([
            'data' => ExpenditureCategory::query()->where('is_active', true)->orderBy('kind')->orderBy('name')->get()
                ->map(fn (ExpenditureCategory $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'kind' => $category->kind->value,
                    'kind_label' => $category->kind->label(),
                ])->values(),
            'budgets' => $budgets,
        ]);
    }

    protected function warningFor(Model&Approvable $model): ?string
    {
        /** @var Expenditure $model */
        return $this->service->budgetWarning($model);
    }

    protected function createRequest(Employee $employee, array $data, Request $request, User $user): Model&Approvable
    {
        return $this->service->create($employee, $data, $request->file('attachment'), $user);
    }

    protected function updateRequest(Model&Approvable $model, array $data, Request $request): Model&Approvable
    {
        /** @var Expenditure $model */
        return $this->service->update($model, $data, $request->file('attachment'));
    }
}
