<?php

namespace App\Http\Controllers\Api\V1\Requests;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalService;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Http\Controllers\Controller;
use App\Http\Resources\RequestResource;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Dasar endpoint pengajuan milik pegawai yang login: daftar, buat, detail, ubah, batalkan.
 */
abstract class EmployeeRequestController extends Controller
{
    abstract protected function type(): RequestType;

    /**
     * @param  array<string, mixed>  $data
     */
    abstract protected function createRequest(Employee $employee, array $data, Request $request, User $user): Model&Approvable;

    /**
     * @param  array<string, mixed>  $data
     */
    abstract protected function updateRequest(Model&Approvable $model, array $data, Request $request): Model&Approvable;

    /**
     * Pesan tambahan setelah pengajuan dibuat (misalnya peringatan masa pemberitahuan resign).
     */
    protected function warningFor(Model&Approvable $model): ?string
    {
        return null;
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', Rule::enum(RequestStatus::class)]]);

        $modelClass = $this->type()->modelClass();
        $requests = $modelClass::query()
            ->with($this->type()->detailRelations())
            ->where('employee_id', $request->user()->employee_id)
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->latest()
            ->paginate(20);

        return RequestResource::collection($requests);
    }

    protected function storeValidated(FormRequest $request): JsonResponse
    {
        $user = $request->user();
        $model = $this->createRequest($user->employee, $request->validated(), $request, $user);

        return response()->json([
            'message' => 'Pengajuan terkirim dan menunggu persetujuan.',
            'warning' => $this->warningFor($model),
            'data' => new RequestResource($model->load($this->type()->detailRelations())),
        ], 201);
    }

    public function show(Request $request, int $id): RequestResource
    {
        return new RequestResource($this->ownedOrFail($request, $id));
    }

    protected function updateValidated(FormRequest $request, int $id): JsonResponse
    {
        $model = $this->updateRequest($this->ownedOrFail($request, $id), $request->validated(), $request);

        return response()->json([
            'message' => 'Pengajuan diperbarui.',
            'data' => new RequestResource($model->load($this->type()->detailRelations())),
        ]);
    }

    public function cancel(Request $request, int $id, ApprovalService $approvals): JsonResponse
    {
        $model = $this->ownedOrFail($request, $id);
        $approvals->cancel($model);

        return response()->json([
            'message' => 'Pengajuan dibatalkan.',
            'data' => new RequestResource($model->load($this->type()->detailRelations())),
        ]);
    }

    protected function ownedOrFail(Request $request, int $id): Model&Approvable
    {
        $modelClass = $this->type()->modelClass();

        /** @var Model&Approvable */
        return $modelClass::query()
            ->with($this->type()->detailRelations())
            ->where('employee_id', $request->user()->employee_id)
            ->findOrFail($id);
    }
}
