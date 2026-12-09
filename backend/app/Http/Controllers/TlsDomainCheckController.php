<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Models\Domain;

class TlsDomainCheckController extends Controller
{
    /**
     * Dipanggil Caddy (on-demand TLS) sebelum menerbitkan sertifikat HTTPS: 200 bila domain milik
     * layanan ini (domain pusat, subdomain tenant, atau domain sendiri tenant), 404 bila bukan.
     */
    public function __invoke(Request $request): Response
    {
        $host = strtolower((string) $request->query('domain'));
        $centralDomains = config('tenancy.central_domains');

        if (in_array($host, $centralDomains, true)) {
            return response('ok');
        }

        $candidates = [$host];
        foreach ($centralDomains as $centralDomain) {
            if (Str::endsWith($host, '.'.$centralDomain)) {
                $candidates[] = Str::beforeLast($host, '.'.$centralDomain);
            }
        }

        abort_unless(Domain::query()->whereIn('domain', $candidates)->exists(), 404);

        return response('ok');
    }
}
