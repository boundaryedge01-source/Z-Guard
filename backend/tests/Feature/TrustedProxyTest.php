<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

// Mode Cloudflare Tunnel: cloudflared (IP privat Docker) meneruskan HTTPS sebagai HTTP + X-Forwarded-*.
beforeEach(function () {
    Route::get('/_uji-proxy', fn (Request $request) => [
        'secure' => $request->isSecure(),
        'ip' => $request->ip(),
        'origin' => $request->getSchemeAndHttpHost(),
    ]);
});

function proxiedRequest(): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => '172.18.0.7'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '36.71.10.20'])
        ->getJson('http://zguard.test/_uji-proxy');
}

it('ignores forwarded headers when no proxy is trusted (VPS mode)', function () {
    config(['trustedproxy.proxies' => null]);

    proxiedRequest()->assertOk()->assertJson([
        'secure' => false,
        'ip' => '172.18.0.7',
        'origin' => 'http://zguard.test',
    ]);
});

it('honours forwarded proto and client ip from the docker network in tunnel mode', function () {
    config(['trustedproxy.proxies' => '10.0.0.0/8,172.16.0.0/12,192.168.0.0/16']);

    proxiedRequest()->assertOk()->assertJson([
        'secure' => true,
        'ip' => '36.71.10.20',
        'origin' => 'https://zguard.test',
    ]);
});

it('does not trust forwarded headers from public addresses in tunnel mode', function () {
    config(['trustedproxy.proxies' => '10.0.0.0/8,172.16.0.0/12,192.168.0.0/16']);

    test()->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '1.2.3.4'])
        ->getJson('http://zguard.test/_uji-proxy')
        ->assertOk()->assertJson(['secure' => false, 'ip' => '203.0.113.9']);
});
