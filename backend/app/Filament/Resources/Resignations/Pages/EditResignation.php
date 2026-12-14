<?php

namespace App\Filament\Resources\Resignations\Pages;

use App\Domain\Requests\ResignationService;
use App\Filament\Resources\Resignations\ResignationResource;
use App\Filament\Support\Pages\EditRequest;
use App\Models\Resignation;
use Illuminate\Database\Eloquent\Model;

class EditResignation extends EditRequest
{
    protected static string $resource = ResignationResource::class;

    /**
     * @param  Resignation  $record
     */
    protected function change(Model $record, array $data, ?string $attachment): Model
    {
        return app(ResignationService::class)->update($record, $data, $attachment, allowPastDate: true);
    }
}
