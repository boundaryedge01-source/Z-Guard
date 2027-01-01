<?php

namespace App\Notifications;

/**
 * Ke admin: permintaan barang sudah disetujui atasan dan perlu dikirim ke pos.
 */
class SupplyToShip extends RequestNotification
{
    public function title(): string
    {
        return 'Barang perlu dikirim ke pos';
    }

    public function body(): string
    {
        return sprintf('%s: %s untuk %s.', $this->request->employee?->name ?? 'Petugas', $this->request->summary(), $this->request->area?->name ?? 'pos');
    }

    public function kind(): string
    {
        return 'supply_to_ship';
    }
}
