<?php

namespace App\Filament\Resources\Assets\Pages;

use App\Filament\Resources\Assets\AssetResource;
use Filament\Resources\Pages\EditRecord;

/**
 * Ubah data deskriptif aset. Harga, kategori, dan tanggal perolehan dikunci karena sudah dipakai jurnal & penyusutan.
 */
class EditAsset extends EditRecord
{
    protected static string $resource = AssetResource::class;

    protected function getRedirectUrl(): string
    {
        return AssetResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
