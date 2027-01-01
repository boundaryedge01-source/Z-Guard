<?php

use App\Domain\Assets\AssetLabelPdf;
use App\Domain\Requests\RequestAttachmentService;
use App\Filament\Support\RequestForm;
use App\Models\Attendance;
use App\Models\Shift;
use App\Support\Crypto\EncryptedFiles;
use App\Support\Storage\SupabaseDisk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/*
| Mode tanpa GD dan tanpa penjadwal (Vercel): selfie disimpan apa adanya, QR berupa SVG, tugas harian lewat route cron.
*/

it('stores the original selfie encrypted when image processing is unavailable', function () {
    Storage::fake('local');
    config(['zguard.image_processing' => false]);
    $user = makeEmployeeUser();
    $this->travelTo('2026-12-09 07:55:00');
    $photo = UploadedFile::fake()->image('selfie.jpg', 1200, 1600);
    $original = file_get_contents($photo->getRealPath());

    $this->actingAs($user, 'sanctum')
        ->post('/api/v1/attendances/check-in', attendancePayload(['shift_id' => Shift::first()->id, 'photo' => $photo]), ['Accept' => 'application/json'])
        ->assertCreated();

    $path = Attendance::first()->check_in_photo;
    expect(Storage::disk('local')->get($path))->toStartWith(EncryptedFiles::HEADER)
        ->and(app(EncryptedFiles::class)->get($path))->toBe($original);
});

it('renders asset QR codes as SVG without GD', function () {
    config(['zguard.image_processing' => false]);

    expect(AssetLabelPdf::qr('AST-0001'))->toStartWith('data:image/svg+xml;base64,');
});

it('runs the daily tasks only with the cron secret', function () {
    config(['zguard.cron_secret' => 'rahasia-cron']);
    Artisan::shouldReceive('call')->times(3)->andReturn(0);

    $this->get('http://localhost/_cron/harian')->assertNotFound();
    $this->get('http://localhost/_cron/harian', ['Authorization' => 'Bearer salah'])->assertNotFound();
    $this->travelTo('2026-12-09 00:20:00');
    $this->get('http://localhost/_cron/harian', ['Authorization' => 'Bearer rahasia-cron'])
        ->assertOk()->assertJsonPath('ok', true);
});

it('adds depreciation to the daily tasks on the first of the month', function () {
    config(['zguard.cron_secret' => 'rahasia-cron']);
    Artisan::shouldReceive('call')->times(4)->andReturn(0);
    $this->travelTo('2027-01-01 00:20:00');

    $this->get('http://localhost/_cron/harian', ['Authorization' => 'Bearer rahasia-cron'])
        ->assertOk()->assertJsonCount(4, 'results');
});

it('keeps the cron route closed when no secret is configured', function () {
    config(['zguard.cron_secret' => null]);

    $this->get('http://localhost/_cron/harian', ['Authorization' => 'Bearer '])->assertNotFound();
});

it('builds the supabase disk without per-file ACL calls', function () {
    $disk = Storage::build([
        'driver' => 'supabase',
        'key' => 'kunci',
        'secret' => 'rahasia',
        'region' => 'ap-southeast-1',
        'bucket' => 'altera-publik',
        // Alamat yang tidak bisa dihubungi: setVisibility tidak boleh memanggil server.
        'endpoint' => 'http://127.0.0.1:9',
        'use_path_style_endpoint' => true,
        'url' => 'https://contoh.supabase.co/storage/v1/object/public/altera-publik',
        'visibility' => 'public',
    ]);

    expect($disk)->toBeInstanceOf(SupabaseDisk::class)
        ->and($disk->setVisibility('tenant-logos/a.png', 'public'))->toBeTrue()
        ->and($disk->getVisibility('tenant-logos/a.png'))->toBe('public')
        ->and($disk->url('tenant-logos/a.png'))->toBe('https://contoh.supabase.co/storage/v1/object/public/altera-publik/tenant-logos/a.png');
});

it('follows the configured upload limit for request attachments', function () {
    config(['zguard.max_upload_kb' => 4096]);

    expect(RequestAttachmentService::rules())->toContain('max:4096')
        ->and(RequestForm::maxUploadLabel())->toBe('4 MB');
});
