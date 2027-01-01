<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

/**
 * Tugas harian untuk server tanpa proses penjadwal (Vercel Cron, lihat vercel.json): sama dengan
 * routes/console.php. Vercel mengirim "Authorization: Bearer <CRON_SECRET>"; tanpa CRON_SECRET route ini mati.
 */
class DailyCronController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('zguard.cron_secret');
        abort_if($secret === '' || ! hash_equals('Bearer '.$secret, (string) $request->header('Authorization')), 404);

        $commands = ['tenants:run zguard:apply-resignations', 'tenants:run zguard:close-patrols', 'zguard:audit-verify'];
        // Penyusutan aset bulan sebelumnya hanya pada tanggal 1 (waktu aplikasi).
        if (now()->day === 1) {
            $commands[] = 'tenants:run zguard:depreciate';
        }

        $results = [];
        foreach ($commands as $command) {
            $results[$command] = Artisan::call($command);
        }

        return response()->json(['ok' => ! in_array(1, $results, true), 'results' => $results]);
    }
}
