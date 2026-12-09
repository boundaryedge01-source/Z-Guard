<?php

namespace App\Http\Controllers\Api\V1\Requests;

use App\Domain\Approvals\Approvable;
use App\Domain\Requests\ResignationService;
use App\Enums\RequestType;
use App\Http\Requests\Api\Requests\ResignationRequest;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ResignationController extends EmployeeRequestController
{
    public function __construct(private ResignationService $service) {}

    protected function type(): RequestType
    {
        return RequestType::Resignation;
    }

    public function store(ResignationRequest $request): JsonResponse
    {
        return $this->storeValidated($request);
    }

    public function update(ResignationRequest $request, int $id): JsonResponse
    {
        return $this->updateValidated($request, $id);
    }

    protected function warningFor(Model&Approvable $model): ?string
    {
        return $this->service->noticeWarning($model);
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
