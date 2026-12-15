<?php

namespace App\Notifications\Channels;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Saluran push ke aplikasi Android. Diam-diam dilewati bila FCM belum dikonfigurasi atau perangkat belum terdaftar.
 */
class FcmChannel
{
    public function __construct(private FcmClient $client) {}

    /**
     * Notifikasi wajib punya toFcm() yang mengembalikan title, body, dan data.
     */
    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toFcm') || ! $notifiable instanceof User || blank($notifiable->fcm_token) || ! $this->client->isConfigured()) {
            return;
        }

        $message = $notification->toFcm($notifiable);

        try {
            $stillValid = $this->client->send($notifiable->fcm_token, $message['title'], $message['body'], $message['data']);
        } catch (Throwable $exception) {
            Log::warning('Push notification gagal: '.$exception->getMessage());

            return;
        }

        if (! $stillValid) {
            $notifiable->forceFill(['fcm_token' => null])->save();
        }
    }
}
