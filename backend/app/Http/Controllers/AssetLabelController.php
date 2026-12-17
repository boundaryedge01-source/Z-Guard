<?php

namespace App\Http\Controllers;

use App\Domain\Assets\AssetLabelPdf;
use App\Models\Asset;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cetak label QR aset (web admin). ?ids=1,2,3; tanpa ids = semua aset yang belum dilepas.
 */
class AssetLabelController extends Controller
{
    public function __invoke(Request $request, AssetLabelPdf $pdf): Response
    {
        abort_unless($request->user()->can('viewAny', Asset::class), 403);

        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids'))));
        $assets = Asset::query()
            ->when($ids !== [], fn ($query) => $query->whereKey($ids), fn ($query) => $query->where('status', '!=', 'disposed'))
            ->orderBy('code')
            ->limit(300)
            ->get();
        abort_if($assets->isEmpty(), 404);

        return $pdf->download($assets);
    }
}
