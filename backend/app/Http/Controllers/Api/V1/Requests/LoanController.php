<?php

namespace App\Http\Controllers\Api\V1\Requests;

use App\Domain\Approvals\Approvable;
use App\Domain\Payroll\LoanService;
use App\Enums\RequestType;
use App\Http\Requests\Api\Requests\LoanRequest;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoanController extends EmployeeRequestController
{
    public function __construct(private LoanService $service) {}

    protected function type(): RequestType
    {
        return RequestType::Loan;
    }

    public function store(LoanRequest $request): JsonResponse
    {
        return $this->storeValidated($request);
    }

    public function update(LoanRequest $request, int $id): JsonResponse
    {
        return $this->updateValidated($request, $id);
    }

    /**
     * Sisa kasbon, cicilan berikutnya, dan batas pengajuan untuk formulir di aplikasi.
     */
    public function summary(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            ...$this->service->summary($request->user()->employee),
            'max_tenor' => max(1, (int) Setting::get('payroll.loan_max_tenor', 12)),
            'max_amount' => (int) Setting::get('payroll.loan_max_amount', 0) ?: null,
            'min_amount' => 50000,
        ]]);
    }

    protected function createRequest(Employee $employee, array $data, Request $request, User $user): Model&Approvable
    {
        return $this->service->create($employee, $data, $request->file('attachment'), $user);
    }

    protected function updateRequest(Model&Approvable $model, array $data, Request $request): Model&Approvable
    {
        /** @var Loan $model */
        return $this->service->update($model, $data, $request->file('attachment'));
    }
}
