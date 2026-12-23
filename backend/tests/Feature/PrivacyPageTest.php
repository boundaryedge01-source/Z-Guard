<?php

it('shows the privacy policy without login on the central and company domains', function (string $url) {
    config(['zguard.operator.name' => 'CV Uji Pengelola', 'zguard.operator.email' => 'privasi@uji.test']);

    $this->get($url)
        ->assertOk()
        ->assertSee('Kebijakan privasi')
        ->assertSee('CV Uji Pengelola')
        ->assertSee('mailto:privasi@uji.test', false);
})->with([
    'domain pusat' => 'http://localhost/kebijakan-privasi',
    'domain perusahaan' => '/kebijakan-privasi',
]);

it('falls back to the company HR contact when no operator email is set', function () {
    config(['zguard.operator.email' => null]);

    $this->get('/kebijakan-privasi')->assertOk()->assertDontSee('mailto:', false);
});

it('links the privacy policy from both login pages', function () {
    $this->get('/admin/login')->assertOk()->assertSee('/kebijakan-privasi', false);
    $this->get('http://localhost/owner/login')->assertOk()->assertSee('/kebijakan-privasi', false);
});
