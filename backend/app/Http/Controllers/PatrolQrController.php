<?php

namespace App\Http\Controllers;

use App\Domain\Patrol\PatrolQrPdf;
use App\Models\PatrolCheckpoint;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cetak QR titik patroli (web admin). ?ids=1,2,3 atau ?area=ID; tanpa keduanya = semua titik aktif.
 */
class PatrolQrController extends Controller
{
    public function __invoke(Request $request, PatrolQrPdf $pdf): Response
    {
        abort_unless($request->user()->can('create', PatrolCheckpoint::class), 403);

        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids'))));
        $checkpoints = PatrolCheckpoint::query()
            ->with('area.client')
            ->when($ids !== [], fn ($query) => $query->whereKey($ids), fn ($query) => $query->where('is_active', true))
            ->when($request->filled('area'), fn ($query) => $query->where('area_id', $request->integer('area')))
            ->orderBy('area_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit(200)
            ->get();
        abort_if($checkpoints->isEmpty(), 404);

        return $pdf->download($checkpoints);
    }
}
