<?php

namespace App\Notifications;

use App\Models\PostReport;
use App\Notifications\Channels\FcmChannel;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Notifikasi laporan pos: laporan baru, perintah atasan, tindak lanjut, atau laporan ditutup.
 * Tersimpan di database (lonceng web + aplikasi) dan dikirim sebagai push bila FCM aktif.
 */
class PostReportNotification extends Notification
{
    public function __construct(
        public readonly PostReport $report,
        public readonly string $kind,
        public readonly string $title,
        public readonly string $body,
    ) {}

    /**
     * @return list<string|class-string>
     */
    public function via(object $notifiable): array
    {
        return ['database', FcmChannel::class];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $route = 'filament.admin.resources.post-reports.view';
        $url = Route::has($route) ? route($route, ['record' => $this->report->id]) : null;

        $filament = FilamentNotification::make()
            ->title($this->title)
            ->body(Str::limit($this->body, 160))
            ->status($this->report->isFinding() ? 'danger' : 'info')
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
            'title' => $this->title,
            'body' => Str::limit($this->body, 160),
            'data' => array_map('strval', $this->meta()),
        ];
    }

    /**
     * @return array{kind: string, report_id: int, report_kind: string}
     */
    private function meta(): array
    {
        return [
            'kind' => $this->kind,
            'report_id' => (int) $this->report->id,
            'report_kind' => $this->report->kind->value,
        ];
    }
}
