<?php

namespace App\Notifications;

use App\Models\AssetAssignment;
use App\Notifications\Channels\FcmChannel;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

/**
 * Ke pegawai: ada aset perusahaan yang diserahkan dan perlu dikonfirmasi penerimaannya di aplikasi.
 */
class AssetAssigned extends Notification
{
    public function __construct(public readonly AssetAssignment $assignment) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', FcmChannel::class];
    }

    public function title(): string
    {
        return 'Serah terima aset: '.$this->assignment->asset->name;
    }

    public function body(): string
    {
        return 'Buka menu Aset Saya dan konfirmasi bahwa aset '.$this->assignment->asset->code.' sudah Anda terima.';
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            ...FilamentNotification::make()->title($this->title())->body($this->body())->info()->getDatabaseMessage(),
            ...$this->meta(),
        ];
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
     * @return array<string, int|string>
     */
    private function meta(): array
    {
        return ['kind' => 'asset_assigned', 'asset_assignment_id' => (int) $this->assignment->id];
    }
}
