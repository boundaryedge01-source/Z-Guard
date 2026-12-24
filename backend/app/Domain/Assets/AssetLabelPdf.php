<?php

namespace App\Domain\Assets;

use App\Models\Asset;
use App\Models\Setting;
use App\Models\Tenant;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Label aset untuk ditempel: kode QR berisi kode aset, nama, dan nama perusahaan (A4, 3 kolom).
 * QR dibuat dengan pustaka yang sudah terpasang bersama Filament; bila tidak tersedia, label memakai kode teks saja.
 */
class AssetLabelPdf
{
    /**
     * @param  Collection<int, Asset>  $assets
     */
    public function download(Collection $assets): Response
    {
        $tenant = tenant();
        $labels = $assets->map(fn (Asset $asset): array => [
            'code' => $asset->code,
            'name' => $asset->name,
            'qr' => self::qr($asset->code),
        ])->all();

        return Pdf::loadView('assets.labels', [
            'labels' => $labels,
            'companyName' => Setting::get('company_name', $tenant instanceof Tenant ? $tenant->name : config('app.name')),
        ])->setPaper('a4')->download('label-aset-'.now()->format('Ymd-His').'.pdf')->withHeaders([
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * Gambar QR (data URI PNG, atau SVG tanpa GD) atau null bila pustaka QR tidak tersedia.
     */
    public static function qr(string $content): ?string
    {
        if (! class_exists(QRCode::class)) {
            return null;
        }

        try {
            // PNG butuh GD; tanpa GD (mis. Vercel) QR dibuat sebagai SVG, yang juga dirender dompdf.
            return (new QRCode(new QROptions(config('zguard.image_processing') ? [
                'outputInterface' => QRGdImagePNG::class,
                'outputBase64' => true,
                'scale' => 6,
            ] : [
                'outputInterface' => QRMarkupSVG::class,
                'outputBase64' => true,
                'svgAddXmlHeader' => true,
            ])))->render($content);
        } catch (Throwable) {
            return null;
        }
    }
}
