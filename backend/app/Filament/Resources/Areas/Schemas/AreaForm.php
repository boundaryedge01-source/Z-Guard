<?php

namespace App\Filament\Resources\Areas\Schemas;

use App\Domain\Patrol\PatrolPlanner;
use App\Filament\Resources\Areas\AreaResource;
use App\Models\Area;
use App\Models\Shift;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class AreaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Data area')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('client_id')
                            ->label('Klien')
                            ->relationship('client', 'name')
                            ->searchable()
                            ->preload()
                            ->helperText('Kosongkan untuk area internal (kantor sendiri).'),
                        Select::make('branch_id')
                            ->label('Cabang')
                            ->relationship('branch', 'name')
                            ->searchable()
                            ->preload(),
                        TextInput::make('name')
                            ->label('Nama area')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Textarea::make('address')
                            ->label('Alamat')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make('Lokasi absensi')
                    ->description('Pegawai hanya bisa absen bila berada di dalam radius dari titik ini. Salin koordinat dari Google Maps (klik kanan pada peta).')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('latitude')
                            ->label('Latitude')
                            ->required()
                            ->numeric()
                            ->minValue(-90)
                            ->maxValue(90)
                            ->live(onBlur: true),
                        TextInput::make('longitude')
                            ->label('Longitude')
                            ->required()
                            ->numeric()
                            ->minValue(-180)
                            ->maxValue(180)
                            ->live(onBlur: true),
                        TextInput::make('radius_m')
                            ->label('Radius')
                            ->suffix('meter')
                            ->required()
                            ->integer()
                            ->minValue(10)
                            ->maxValue(5000)
                            ->default(100),
                        Text::make(function (Get $get): HtmlString|string {
                            $url = AreaResource::mapUrl(
                                is_numeric($get('latitude')) ? (float) $get('latitude') : null,
                                is_numeric($get('longitude')) ? (float) $get('longitude') : null,
                            );

                            return $url
                                ? new HtmlString('<a href="'.e($url).'" target="_blank" rel="noopener" class="text-primary-600 underline">Cek titik di Google Maps</a>')
                                : 'Isi latitude dan longitude untuk melihat titik di peta.';
                        })
                            ->columnSpanFull(),
                    ]),
                Section::make('Shift dan jadwal patroli')
                    ->description('Shift yang boleh dipilih pegawai di area ini, dan berapa kali petugas wajib keliling dalam satu shift. Lama shift dibagi rata: shift 12 jam dengan 3 ronde berarti patroli tiap 4 jam.')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('shift_schedule')
                            ->hiddenLabel()
                            ->schema([
                                Select::make('shift_id')
                                    ->label('Shift')
                                    ->options(fn (): array => Shift::query()->where('is_active', true)->orderBy('start_time')->get()
                                        ->mapWithKeys(fn (Shift $shift): array => [$shift->id => $shift->label])->all())
                                    ->required()
                                    ->distinct()
                                    ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                                TextInput::make('patrol_rounds')
                                    ->label('Ronde patroli per shift')
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(PatrolPlanner::MAX_ROUNDS)
                                    ->default(0)
                                    ->required(),
                            ])
                            ->table([
                                TableColumn::make('Shift')->markAsRequired(),
                                TableColumn::make('Ronde patroli per shift (0 = tanpa patroli)')->markAsRequired(),
                            ])
                            ->compact()
                            ->reorderable(false)
                            ->defaultItems(0)
                            ->addActionLabel('Tambah shift')
                            ->dehydrated(false)
                            ->helperText('Kosongkan agar pegawai bisa memilih semua shift aktif (tanpa jadwal patroli).'),
                    ]),
            ]);
    }

    /**
     * Isi awal daftar shift dan jumlah ronde dari tabel area_shift.
     *
     * @return list<array{shift_id: int, patrol_rounds: int}>
     */
    public static function scheduleOf(Area $area): array
    {
        return $area->shifts()->orderBy('start_time')->get()
            ->map(fn (Shift $shift): array => ['shift_id' => $shift->id, 'patrol_rounds' => (int) $shift->pivot->patrol_rounds])
            ->values()
            ->all();
    }

    /**
     * Simpan daftar shift beserta jumlah ronde patroli.
     *
     * @param  array<array-key, array{shift_id?: int|string|null, patrol_rounds?: int|string|null}>  $items
     */
    public static function syncSchedule(Area $area, array $items): void
    {
        $sync = [];
        foreach ($items as $item) {
            if (filled($item['shift_id'] ?? null)) {
                $sync[(int) $item['shift_id']] = ['patrol_rounds' => max(0, min(PatrolPlanner::MAX_ROUNDS, (int) ($item['patrol_rounds'] ?? 0)))];
            }
        }

        $area->shifts()->sync($sync);
    }
}
