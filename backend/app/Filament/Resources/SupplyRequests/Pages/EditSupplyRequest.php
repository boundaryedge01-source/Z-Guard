<?php

namespace App\Filament\Resources\SupplyRequests\Pages;

use App\Domain\Reports\SupplyRequestService;
use App\Filament\Resources\SupplyRequests\SupplyRequestResource;
use App\Filament\Support\Pages\EditRequest;
use App\Models\SupplyRequest;
use Illuminate\Database\Eloquent\Model;

class EditSupplyRequest extends EditRequest
{
    protected static string $resource = SupplyRequestResource::class;

    /**
     * @param  SupplyRequest  $record
     */
    protected function change(Model $record, array $data, ?string $attachment): Model
    {
        return app(SupplyRequestService::class)->update($record, $data, $attachment);
    }
}
