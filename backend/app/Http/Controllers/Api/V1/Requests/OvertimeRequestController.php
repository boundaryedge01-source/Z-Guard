<?php

namespace App\Http\Controllers\Api\V1\Requests;

use App\Domain\Approvals\Approvable;
use App\Domain\Overtime\OvertimeRequestService;
use App\Enums\RequestType;
use App\Http\Requests\Api\Requests\OvertimeRequestRequest;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OvertimeRequestController extends EmployeeRequestController
{
    public function __construct(private OvertimeRequestService $service) {}

    protected function type(): RequestType
    {
        return RequestType::Overtime;
    }

    public function store(OvertimeRequestRequest $request): JsonResponse
    {
        return $this->storeValidated($request);
    }

    public function update(OvertimeRequestRequest $request, int $id): JsonResponse
    {
        return $this->updateValidated($request, $id);
    }

    protected function createRequest(Employee $employee, array $data, Request $request, User $user): Model&Approvable
    {
        return $this->service->create($employee, $data, $request->file('attachment'), $user);
    }

    protected function updateRequest(Model&Approvable $model, array $data, Request $request): Model&Approvable
    {
        return $this->service->update($model, $data, $request->file('attachment'));
    }
}
