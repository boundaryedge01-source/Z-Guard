<?php

namespace App\Notifications;

use App\Domain\Approvals\Approvable;
use App\Notifications\Channels\FcmChannel;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notification;

/**
 * Notifikasi pengajuan: tersimpan di database (lonceng web admin + aplikasi) dan dikirim sebagai push bila FCM aktif.
 */
abstract class RequestNotification extends Notification
{
    public function __construct(public readonly Model&Approvable $request) {}

    abstract public function title(): string;

    abstract public function body(): string;

    /**
     * Jenis notifikasi untuk aplikasi (menentukan layar yang dibuka saat diketuk).
     */
    abstract public function kind(): string;

    public function status(): string
    {
        return 'info';
    }

    /**
     * @return list<string|class-string>
     */
    public function via(object $notifiable): array
    {
        return ['database', FcmChannel::class];
    }

    /**
     * Format Filament agar tampil di lonceng web admin, ditambah data untuk aplikasi.
     *
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $url = $this->request->requestType()->adminUrl($this->request->getKey());

        $filament = FilamentNotification::make()
            ->title($this->title())
            ->body($this->body())
            ->status($this->status())
            ->actions($url ? [Action::make('view')->label('Lihat')->url($url)->markAsRead()] : [])
            ->getDatabaseMessage();

        return [...$filament, ...$this->meta()];
    }

    /**
     * @return array{title: string, body: string, data: array<string, string>}
     */
    public function toFcm(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => $this->body(),
            'data' => array_map('strval', $this->meta()),
        ];
    }

    /**
     * @return array{kind: string, request_type: string, request_id: int}
     */
    protected function meta(): array
    {
        return [
            'kind' => $this->kind(),
            'request_type' => $this->request->requestType()->value,
            'request_id' => (int) $this->request->getKey(),
        ];
    }

    protected function typeLabel(): string
    {
        return $this->request->requestType()->label();
    }
}
