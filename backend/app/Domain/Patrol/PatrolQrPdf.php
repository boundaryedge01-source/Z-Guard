<?php

namespace App\Domain\Patrol;

use App\Domain\Assets\AssetLabelPdf;
use App\Models\PatrolCheckpoint;
use App\Models\Setting;
use App\Models\Tenant;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * QR titik patroli untuk dicetak dan ditempel: satu halaman A4 per titik, QR besar, nama titik dan area.
 */
class PatrolQrPdf
{
    /**
     * @param  Collection<int, PatrolCheckpoint>  $checkpoints
     */
    public function download(Collection $checkpoints): Response
    {
        $tenant = tenant();
        $pages = $checkpoints->map(fn (PatrolCheckpoint $checkpoint): array => [
            'name' => $checkpoint->name,
            'area' => $checkpoint->area?->full_name ?? '',
            'order' => $checkpoint->sort_order,
            'qr' => AssetLabelPdf::qr($checkpoint->qrPayload()),
            'fallback' => $checkpoint->code,
        ])->all();

        return Pdf::loadView('patrol.qr', [
            'pages' => $pages,
            'companyName' => Setting::get('company_name', $tenant instanceof Tenant ? $tenant->name : config('app.name')),
            'brandColor' => $tenant instanceof Tenant ? $tenant->primaryColor() : Tenant::DEFAULT_PRIMARY_COLOR,
            'printedAt' => now()->locale('id')->translatedFormat('d F Y'),
        ])->setPaper('a4')->download('qr-titik-patroli-'.now()->format('Ymd-His').'.pdf')->withHeaders([
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
