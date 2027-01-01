<?php

namespace App\Domain\Reports;

use App\Domain\Approvals\ApprovalException;
use App\Domain\Approvals\ApprovalService;
use App\Domain\Requests\RequestAttachmentService;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\Employee;
use App\Models\SupplyRequest;
use App\Models\User;
use App\Notifications\SupplyShipped;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Permintaan barang pos lewat alur approval bawaan (atasan langsung), lalu dikirim dan diterima.
 */
class SupplyRequestService
{
    public function __construct(
        private readonly ApprovalService $approvals,
        private readonly RequestAttachmentService $attachments,
    ) {}

    /**
     * @param  array{item_name: string, quantity: int|string, unit?: string|null, reason: string}  $data
     */
    public function create(Employee $employee, array $data, UploadedFile|string|null $attachment, User $submittedBy): SupplyRequest
    {
        $request = DB::transaction(fn (): SupplyRequest => SupplyRequest::query()->create([
            ...$this->attributes($data),
            'employee_id' => $employee->id,
            'area_id' => $employee->area_id,
            'attachment_path' => $this->attachments->persist($attachment, null, RequestType::SupplyRequest),
            'submitted_by' => $submittedBy->id,
        ]));

        $this->approvals->submit($request);

        return $request->refresh();
    }

    /**
     * @param  array{item_name: string, quantity: int|string, unit?: string|null, reason: string}  $data
     *
     * @throws ApprovalException
     */
    public function update(SupplyRequest $request, array $data, UploadedFile|string|null $attachment): SupplyRequest
    {
        if (! $request->isEditable()) {
            throw new ApprovalException('not_editable', 'Pengajuan sudah diproses dan tidak bisa diubah.');
        }

        $request->update([
            ...$this->attributes($data),
            'attachment_path' => $this->attachments->persist($attachment, $request->attachment_path, RequestType::SupplyRequest),
        ]);

        return $request->refresh();
    }

    /**
     * Atasan langsung atau admin yang mengurus pos menandai barang sudah dikirim.
     *
     * @throws ValidationException
     */
    public function markShipped(SupplyRequest $request, User $actor, ?string $note = null): SupplyRequest
    {
        if (! $this->canShip($actor, $request)) {
            throw ValidationException::withMessages(['request' => 'Hanya atasan atau admin yang bisa menandai barang dikirim.']);
        }

        if ($request->deliveryStatus() !== 'to_ship') {
            throw ValidationException::withMessages(['request' => $request->status === RequestStatus::Approved
                ? 'Barang ini sudah ditandai dikirim.'
                : 'Permintaan belum disetujui.']);
        }

        $request->update(['shipped_at' => now(), 'shipped_by' => $actor->id, 'shipping_note' => filled($note) ? trim((string) $note) : null]);

        $requester = $request->employee?->user;
        if ($requester !== null && $requester->id !== $actor->id) {
            $requester->notify(new SupplyShipped($request));
        }

        return $request->refresh();
    }

    /**
     * Petugas yang meminta menandai barang sudah sampai di pos.
     *
     * @throws ValidationException
     */
    public function markReceived(SupplyRequest $request): SupplyRequest
    {
        if ($request->deliveryStatus() === 'to_ship' || $request->deliveryStatus() === null) {
            throw ValidationException::withMessages(['request' => 'Barang belum ditandai dikirim.']);
        }

        if ($request->received_at === null) {
            $request->update(['received_at' => now()]);
        }

        return $request->refresh();
    }

    public function canShip(User $user, SupplyRequest $request): bool
    {
        if ($user->employee_id !== null && $request->employee?->supervisor_id === $user->employee_id) {
            return true;
        }

        return $user->can('reports.manage') && ! $user->isScopedToTeam();
    }

    /**
     * @param  array{item_name: string, quantity: int|string, unit?: string|null, reason: string}  $data
     * @return array{item_name: string, quantity: int, unit: string|null, reason: string}
     */
    private function attributes(array $data): array
    {
        return [
            'item_name' => trim($data['item_name']),
            'quantity' => (int) $data['quantity'],
            'unit' => filled($data['unit'] ?? null) ? trim((string) $data['unit']) : null,
            'reason' => trim($data['reason']),
        ];
    }
}
