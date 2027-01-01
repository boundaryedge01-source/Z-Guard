<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Auth\GoogleOAuth;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;

class BrandingController extends Controller
{
    /**
     * Identitas perusahaan penyewa untuk aplikasi (nama, warna, logo). Tidak butuh login.
     */
    public function __invoke(): JsonResponse
    {
        /** @var Tenant $tenant */
        $tenant = tenant();

        return response()->json([
            'data' => [
                'company_name' => $tenant->name,
                'brand_name' => $tenant->brandName(),
                'primary_color' => $tenant->primaryColor(),
                'logo_url' => $tenant->logoUrl(),
                // Tombol "Lanjutkan dengan Google" di layar login aplikasi.
                'google_login' => GoogleOAuth::isConfigured(),
            ],
        ]);
    }
}
