<?php

namespace App\Http\Controllers\Api\V1\Requests;

use App\Domain\Approvals\Approvable;
use App\Domain\Reports\SupplyRequestService;
use App\Enums\RequestType;
use App\Http\Requests\Api\Requests\SupplyRequestRequest;
use App\Http\Resources\RequestResource;
use App\Models\Employee;
use App\Models\SupplyRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplyRequestController extends EmployeeRequestController
{
    public function __construct(private SupplyRequestService $service) {}

    protected function type(): RequestType
    {
        return RequestType::SupplyRequest;
    }

    public function store(SupplyRequestRequest $request): JsonResponse
    {
        return $this->storeValidated($request);
    }

    public function update(SupplyRequestRequest $request, int $id): JsonResponse
    {
        return $this->updateValidated($request, $id);
    }

    /**
     * Atasan/admin: barang sudah dikirim ke pos.
     */
    public function shipped(Request $request, int $id): JsonResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $model = SupplyRequest::query()->with(RequestType::SupplyRequest->detailRelations())->findOrFail($id);
        abort_unless($this->service->canShip($request->user(), $model), 404);

        $model = $this->service->markShipped($model, $request->user(), $request->input('note'));

        return response()->json([
            'message' => 'Barang ditandai sudah dikirim. Petugas diberi tahu.',
            'data' => new RequestResource($model->load(RequestType::SupplyRequest->detailRelations())),
        ]);
    }

    /**
     * Petugas yang meminta: barang sudah sampai di pos.
     */
    public function received(Request $request, int $id): JsonResponse
    {
        /** @var SupplyRequest $model */
        $model = $this->ownedOrFail($request, $id);
        $model = $this->service->markReceived($model);

        return response()->json([
            'message' => 'Terima kasih, barang ditandai sudah diterima.',
            'data' => new RequestResource($model->load(RequestType::SupplyRequest->detailRelations())),
        ]);
    }

    protected function createRequest(Employee $employee, array $data, Request $request, User $user): Model&Approvable
    {
        return $this->service->create($employee, $data, $request->file('attachment'), $user);
    }

    protected function updateRequest(Model&Approvable $model, array $data, Request $request): Model&Approvable
    {
        /** @var SupplyRequest $model */
        return $this->service->update($model, $data, $request->file('attachment'));
    }
}
