<?php

namespace App\Http\Controllers;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\RequestAccess;
use App\Domain\Audit\AuditLogger;
use App\Domain\Overtime\OvertimeCalculator;
use App\Domain\Requests\RequestAttachmentService;
use App\Enums\RequestType;
use App\Models\Setting;
use App\Models\Tenant;
use App\Support\Crypto\EncryptedFiles;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lampiran dan formulir cetak pengajuan untuk web admin.
 */
class RequestDocumentController extends Controller
{
    public function __construct(private RequestAccess $access) {}

    public function attachment(Request $request, EncryptedFiles $files, string $type, int $id): Response
    {
        $model = $this->viewableOrFail($request, $type, $id);
        app(AuditLogger::class)->record('document.attachment_viewed', $model, ['type' => $type]);

        return $files->response($model->attachment_path, disk: RequestAttachmentService::DISK);
    }

    /**
     * Formulir siap cetak (Ctrl+P / simpan sebagai PDF dari browser).
     */
    public function print(Request $request, string $type, int $id): View
    {
        $model = $this->viewableOrFail($request, $type, $id);
        app(AuditLogger::class)->record('document.printed', $model, ['type' => $type]);
        $tenant = tenant();

        return view('requests.print', [
            'request' => $model,
            'type' => $model->requestType(),
            'companyName' => Setting::get('company_name', $tenant instanceof Tenant ? $tenant->name : config('app.name')),
            'brandName' => $tenant instanceof Tenant ? $tenant->brandName() : config('app.name'),
            'logoUrl' => $tenant instanceof Tenant ? $tenant->logoUrl() : null,
            'multipliers' => $model->requestType() === RequestType::Overtime
                ? OvertimeCalculator::breakdown($model->minutes, $model->day_type, (int) Setting::get('overtime.workdays_per_week', 6))
                : [],
        ]);
    }

    private function viewableOrFail(Request $request, string $type, int $id): Model&Approvable
    {
        $requestType = RequestType::from($type);
        abort_unless($requestType->isEnabled(), 404);

        /** @var Model&Approvable $model */
        $model = $requestType->modelClass()::query()
            ->with([...$requestType->detailRelations(), 'employee.branch', 'approvalSteps.actor'])
            ->findOrFail($id);
        abort_unless($this->access->canView($request->user(), $model), 403);

        return $model;
    }
}
