<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Assets\AssetService;
use App\Domain\Ledger\LedgerException;
use App\Http\Controllers\Controller;
use App\Models\AssetAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Aset yang dipegang pegawai yang login, dan konfirmasi serah terima dari aplikasi.
 * Nilai perolehan/buku aset tidak dikirim ke aplikasi.
 */
class AssetController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $assignments = AssetAssignment::query()
            ->with(['asset.category', 'assigner'])
            ->where('employee_id', $request->user()->employee_id)
            ->whereNull('returned_at')
            ->latest('assigned_at')
            ->get();

        return response()->json(['data' => $assignments->map(fn (AssetAssignment $assignment): array => $this->present($assignment))->values()]);
    }

    public function confirm(Request $request, AssetService $assets, int $id): JsonResponse
    {
        $request->validate(['device' => ['nullable', 'string', 'max:250']]);

        $assignment = AssetAssignment::query()
            ->with(['asset.category', 'assigner'])
            ->where('employee_id', $request->user()->employee_id)
            ->findOrFail($id);

        try {
            $assets->confirm($assignment, $request->user(), $request->input('device') ?? $request->userAgent());
        } catch (LedgerException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Serah terima aset dikonfirmasi.',
            'data' => $this->present($assignment->refresh()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AssetAssignment $assignment): array
    {
        $asset = $assignment->asset;

        return [
            'assignment_id' => $assignment->id,
            'asset' => [
                'id' => $asset->id,
                'code' => $asset->code,
                'name' => $asset->name,
                'category' => $asset->category?->name,
                'serial_no' => $asset->serial_no,
                'status' => $asset->status->value,
                'status_label' => $asset->status->label(),
            ],
            'assigned_at' => $assignment->assigned_at?->toIso8601String(),
            'assigned_by' => $assignment->assigner?->name,
            'note' => $assignment->note,
            'confirmed_at' => $assignment->confirmed_at?->toIso8601String(),
            'needs_confirmation' => $assignment->confirmed_at === null,
        ];
    }
}
