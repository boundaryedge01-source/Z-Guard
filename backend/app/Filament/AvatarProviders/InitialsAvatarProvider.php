<?php

namespace App\Filament\AvatarProviders;

use App\Support\Avatar;
use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;

/**
 * Avatar inisial yang dibuat lokal, agar nama admin tidak dikirim ke layanan avatar pihak ketiga.
 */
class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model $record): string
    {
        return Avatar::initials(Filament::getNameForDefaultAvatar($record));
    }
}
