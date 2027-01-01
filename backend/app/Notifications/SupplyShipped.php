<?php

namespace App\Notifications;

/**
 * Ke petugas yang meminta: barang sudah dikirim, tandai diterima di aplikasi setelah sampai.
 */
class SupplyShipped extends RequestNotification
{
    public function title(): string
    {
        return 'Barang sudah dikirim';
    }

    public function body(): string
    {
        $note = $this->request->shipping_note ? ' Catatan: '.$this->request->shipping_note : '';

        return sprintf('%s sedang dikirim ke pos. Tekan "Sudah diterima" setelah barang sampai.%s', $this->request->summary(), $note);
    }

    public function kind(): string
    {
        return 'supply_shipped';
    }

    public function status(): string
    {
        return 'success';
    }
}
