<?php

namespace App\Filament\Resources\ApprovalFlows\Schemas;

use App\Enums\ApproverType;
use App\Enums\ExpenditureKind;
use App\Enums\RequestType;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

class ApprovalFlowForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Alur')
                    ->description('Alur khusus divisi dipakai lebih dulu; bila tidak ada, dipakai alur untuk semua divisi. Perubahan hanya berlaku untuk pengajuan baru.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama alur')
                            ->required()
                            ->maxLength(255),
                        Select::make('request_type')
                            ->label('Jenis pengajuan')
                            ->options(RequestType::options())
                            ->required()
                            ->live()
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('department_id', $get('department_id') ?: null),
                            )
                            ->validationMessages(['unique' => 'Sudah ada alur untuk jenis pengajuan dan divisi ini.']),
                        Select::make('department_id')
                            ->label('Divisi')
                            ->relationship('department', 'name')
                            ->preload()
                            ->placeholder('Semua divisi (default)')
                            ->helperText('Kosongkan untuk alur default semua divisi.'),
                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true)
                            ->inline(false),
                    ]),
                Section::make('Tahap persetujuan')
                    ->description('Diproses berurutan dari atas. Tahap tanpa approver (mis. pegawai tanpa atasan) dilewati; bila semua tahap sisanya kosong, pengajuan diteruskan ke Admin HR (Keuangan untuk pengeluaran & jurnal) untuk konfirmasi. Untuk pengeluaran, tahap bisa diberi syarat jenis dan nominal.')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('steps')
                            ->hiddenLabel()
                            ->relationship()
                            ->orderColumn('sequence')
                            ->reorderableWithButtons()
                            ->minItems(1)
                            ->maxItems(6)
                            ->defaultItems(1)
                            ->columns(3)
                            ->addActionLabel('Tambah tahap')
                            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => self::normalizeStep($data))
                            ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => self::normalizeStep($data))
                            ->itemLabel(fn (array $state): string => (self::type($state['approver_type'] ?? null)?->label() ?? 'Tahap')
                                .(filled($state['kind'] ?? null) || filled($state['min_amount'] ?? null) || filled($state['max_amount'] ?? null) ? ' (bersyarat)' : ''))
                            ->schema([
                                Select::make('approver_type')
                                    ->label('Approver')
                                    ->options(ApproverType::class)
                                    ->required()
                                    ->live(),
                                Select::make('position_id')
                                    ->label('Jabatan')
                                    ->relationship('position', 'name')
                                    ->preload()
                                    ->required()
                                    ->visible(fn (Get $get): bool => self::is($get('approver_type'), ApproverType::Position)),
                                Toggle::make('same_department')
                                    ->label('Harus dari divisi yang sama')
                                    ->default(true)
                                    ->inline(false)
                                    ->visible(fn (Get $get): bool => self::is($get('approver_type'), ApproverType::Position)),
                                Select::make('role_name')
                                    ->label('Peran')
                                    ->options(collect(UserResource::ROLE_LABELS)->except(User::ROLE_PEGAWAI)->all())
                                    ->required()
                                    ->visible(fn (Get $get): bool => self::is($get('approver_type'), ApproverType::Role)),
                                Select::make('user_id')
                                    ->label('Akun')
                                    ->relationship('user', 'name', fn (Builder $query): Builder => $query->where('is_active', true))
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->visible(fn (Get $get): bool => self::is($get('approver_type'), ApproverType::User)),
                                // Syarat tahap untuk pengajuan pengeluaran: tahap hanya dipakai bila jenis & nominal cocok.
                                Select::make('kind')
                                    ->label('Hanya untuk jenis')
                                    ->options(ExpenditureKind::options())
                                    ->placeholder('Semua jenis')
                                    ->visible(fn (Get $get): bool => self::isExpenditure($get('../../request_type'))),
                                TextInput::make('min_amount')
                                    ->label('Nominal minimal')
                                    ->integer()
                                    ->minValue(0)
                                    ->prefix('Rp')
                                    ->helperText('Kosongkan bila tanpa batas bawah.')
                                    ->visible(fn (Get $get): bool => self::isExpenditure($get('../../request_type'))),
                                TextInput::make('max_amount')
                                    ->label('Nominal maksimal')
                                    ->integer()
                                    ->minValue(0)
                                    ->prefix('Rp')
                                    ->helperText('Kosongkan bila tanpa batas atas.')
                                    ->visible(fn (Get $get): bool => self::isExpenditure($get('../../request_type'))),
                            ]),
                    ]),
            ]);
    }

    /**
     * Kosongkan kolom yang tidak dipakai jenis approver terpilih, agar sisa pilihan lama tidak tersimpan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function normalizeStep(array $data): array
    {
        $type = $data['approver_type'] ?? null;

        return [
            ...$data,
            'position_id' => self::is($type, ApproverType::Position) ? ($data['position_id'] ?? null) : null,
            'same_department' => self::is($type, ApproverType::Position) && (bool) ($data['same_department'] ?? false),
            'role_name' => self::is($type, ApproverType::Role) ? ($data['role_name'] ?? null) : null,
            'user_id' => self::is($type, ApproverType::User) ? ($data['user_id'] ?? null) : null,
            'kind' => filled($data['kind'] ?? null) ? $data['kind'] : null,
            'min_amount' => filled($data['min_amount'] ?? null) ? (int) $data['min_amount'] : null,
            'max_amount' => filled($data['max_amount'] ?? null) ? (int) $data['max_amount'] : null,
        ];
    }

    private static function isExpenditure(mixed $state): bool
    {
        return ($state instanceof RequestType ? $state : RequestType::tryFrom((string) $state)) === RequestType::Expenditure;
    }

    private static function is(mixed $state, ApproverType $type): bool
    {
        return self::type($state) === $type;
    }

    private static function type(mixed $state): ?ApproverType
    {
        return $state instanceof ApproverType ? $state : ApproverType::tryFrom((string) $state);
    }
}
