<?php

namespace App\Notifications;

use App\Models\PayrollPeriod;
use App\Notifications\Channels\FcmChannel;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

/**
 * Ke pegawai: slip gaji periode ini sudah bisa dilihat di aplikasi. Nominal tidak dikirim lewat notifikasi.
 */
class PayslipReleased extends Notification
{
    public function __construct(public readonly PayrollPeriod $period) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', FcmChannel::class];
    }

    public function title(): string
    {
        return 'Slip gaji '.$this->period->label().' tersedia';
    }

    public function body(): string
    {
        return 'Buka menu Slip Gaji untuk melihat rincian gaji Anda.';
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            ...FilamentNotification::make()->title($this->title())->body($this->body())->success()->getDatabaseMessage(),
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
        return ['kind' => 'payslip_released', 'payroll_period_id' => (int) $this->period->id];
    }
}
