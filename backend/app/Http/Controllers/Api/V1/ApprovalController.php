<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalService;
use App\Domain\Approvals\RequestAccess;
use App\Domain\Audit\AuditLogger;
use App\Domain\Requests\RequestAttachmentService;
use App\Enums\RequestType;
use App\Http\Controllers\Controller;
use App\Http\Resources\RequestResource;
use App\Models\ApprovalStep;
use App\Support\Crypto\EncryptedFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inbox approval di aplikasi: pengajuan yang menunggu keputusan user, riwayat keputusan, dan aksi setuju/tolak.
 */
class ApprovalController extends Controller
{
    public function __construct(private ApprovalService $approvals, private RequestAccess $access) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $steps = $this->approvals->pendingFor($request->user(), employeeRequestsOnly: true)
            ->with(['approvable' => fn (MorphTo $morph) => $this->eagerLoad($morph)])
            ->oldest()
            ->paginate(20);

        return RequestResource::collection($steps->through(fn (ApprovalStep $step): Model => $step->approvable));
    }

    public function history(Request $request): AnonymousResourceCollection
    {
        $steps = ApprovalStep::query()
            ->where('acted_by', $request->user()->id)
            ->whereIn('approvable_type', RequestType::employeeRequestValues())
            ->with(['approvable' => fn (MorphTo $morph) => $this->eagerLoad($morph)])
            ->latest('acted_at')
            ->paginate(20);

        return RequestResource::collection($steps->through(fn (ApprovalStep $step): Model => $step->approvable));
    }

    public function show(Request $request, string $type, int $id): RequestResource
    {
        return new RequestResource($this->viewableOrFail($request, $type, $id));
    }

    public function approve(Request $request, string $type, int $id): JsonResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $model = $this->viewableOrFail($request, $type, $id);

        $this->approvals->approve($model, $request->user(), $request->input('note'));

        return response()->json([
            'message' => $this->approvals->approvalMessage($model),
            'data' => new RequestResource($model->fresh($model->requestType()->detailRelations())),
        ]);
    }

    public function reject(Request $request, string $type, int $id): JsonResponse
    {
        $request->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => 'Alasan penolakan wajib diisi.']);
        $model = $this->viewableOrFail($request, $type, $id);

        $this->approvals->reject($model, $request->user(), $request->input('note'));

        return response()->json([
            'message' => 'Pengajuan ditolak.',
            'data' => new RequestResource($model->fresh($model->requestType()->detailRelations())),
        ]);
    }

    /**
     * Lampiran pengajuan; hanya pemohon, approver, dan admin yang berwenang.
     */
    public function attachment(Request $request, EncryptedFiles $files, string $type, int $id): Response
    {
        $model = $this->viewableOrFail($request, $type, $id);
        app(AuditLogger::class)->record('document.attachment_viewed', $model, ['type' => $type]);

        return $files->response($model->attachment_path, disk: RequestAttachmentService::DISK);
    }

    private function viewableOrFail(Request $request, string $type, int $id): Model&Approvable
    {
        $requestType = RequestType::from($type);
        abort_unless($requestType->isEmployeeRequest() && $requestType->isEnabled(), 404);

        /** @var Model&Approvable $model */
        $model = $requestType->modelClass()::query()->with($requestType->detailRelations())->findOrFail($id);
        abort_unless($this->access->canView($request->user(), $model), 404);

        return $model;
    }

    private function eagerLoad(MorphTo $morph): MorphTo
    {
        $relations = [];
        foreach (RequestType::cases() as $type) {
            $relations[$type->modelClass()] = $type->detailRelations();
        }

        return $morph->morphWith($relations);
    }
}
