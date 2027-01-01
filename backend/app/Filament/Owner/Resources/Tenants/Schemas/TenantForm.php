<?php

namespace App\Filament\Owner\Resources\Tenants\Schemas;

use App\Domain\Tenancy\TenantProvisioner;
use App\Enums\Module;
use App\Models\Tenant;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Stancl\Tenancy\Database\Models\Domain;

class TenantForm
{
    public static function configure(Schema $schema): Schema
    {
        $centralDomain = config('tenancy.central_domains')[0] ?? 'localhost';

        return $schema
            ->components([
                Section::make('Perusahaan')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('id')
                            ->label('Kode tenant')
                            ->helperText('Huruf kecil dan angka, tanpa spasi. Dipakai untuk nama database dan tidak bisa diubah.')
                            ->required()
                            ->regex(TenantProvisioner::ID_PATTERN)
                            ->unique(table: Tenant::class, column: 'id')
                            ->maxLength(30)
                            ->disabledOn('edit'),
                        TextInput::make('name')
                            ->label('Nama perusahaan')
                            ->required()
                            ->maxLength(255),
                        DatePicker::make('subscription_ends_at')
                            ->label('Sewa berakhir')
                            ->helperText('Kosongkan bila tanpa batas waktu.')
                            ->native(false)
                            ->displayFormat('d M Y'),
                        TextInput::make('max_employees')
                            ->label('Kuota pegawai')
                            ->helperText('Kosongkan bila tanpa batas.')
                            ->numeric()
                            ->integer()
                            ->minValue(1),
                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true),
                    ]),
                Section::make('Domain')
                    ->description("Subdomain (mis. \"acme\" menjadi acme.{$centralDomain}) atau domain sendiri milik perusahaan.")
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('subdomain')
                            ->label('Subdomain / domain')
                            ->required()
                            ->regex(TenantProvisioner::DOMAIN_PATTERN)
                            ->unique(table: Domain::class, column: 'domain')
                            ->suffix(".{$centralDomain}")
                            ->visibleOn('create'),
                        Repeater::make('domains')
                            ->hiddenLabel()
                            ->relationship()
                            ->simple(
                                TextInput::make('domain')
                                    ->required()
                                    ->regex(TenantProvisioner::DOMAIN_PATTERN)
                                    ->unique(table: Domain::class, column: 'domain', ignoreRecord: true),
                            )
                            ->minItems(1)
                            ->addActionLabel('Tambah domain')
                            ->visibleOn('edit'),
                    ]),
                Section::make('Branding')
                    ->description('Nama, warna, dan logo yang tampil di web admin dan aplikasi perusahaan ini.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('brand_name')
                            ->label('Nama aplikasi')
                            ->placeholder('Sama dengan nama perusahaan')
                            ->maxLength(60),
                        ColorPicker::make('primary_color')
                            ->label('Warna utama')
                            ->hex()
                            ->regex('/^#[0-9a-fA-F]{6}$/')
                            ->placeholder(Tenant::DEFAULT_PRIMARY_COLOR),
                        FileUpload::make('logo_path')
                            ->label('Logo')
                            ->image()
                            ->disk('public')
                            ->directory('tenant-logos')
                            ->visibility('public')
                            ->maxSize(1024)
                            ->columnSpanFull(),
                    ]),
                Section::make('Modul aktif')
                    ->description('Absensi, patroli, laporan pos, izin/cuti, lembur, dan koreksi absensi selalu aktif. Modul di bawah ini bisa dinyalakan bila perusahaan membutuhkannya; data lama tidak hilang saat dimatikan.')
                    ->columnSpanFull()
                    ->schema([
                        CheckboxList::make('modules')
                            ->hiddenLabel()
                            ->options(Module::options())
                            // Perusahaan lama (belum pernah diatur) = semua modul aktif.
                            ->afterStateHydrated(function (CheckboxList $component, ?Tenant $record): void {
                                if ($record !== null && $record->modules === null) {
                                    $component->state(array_keys(Module::options()));
                                }
                            })
                            ->default([])
                            ->columns(2),
                    ]),
                Section::make('Superadmin pertama')
                    ->description('Akun ini dipakai perusahaan untuk login ke web admin dan membuat akun lain.')
                    ->columns(3)
                    ->columnSpanFull()
                    ->visibleOn('create')
                    ->schema([
                        TextInput::make('admin_name')
                            ->label('Nama')
                            ->default('Superadmin')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('admin_email')
                            ->label('Email')
                            ->email()
                            ->required(),
                        TextInput::make('admin_password')
                            ->label('Password')
                            ->password()
                            ->revealable()
                            ->required()
                            ->minLength(8),
                    ]),
            ]);
    }
}
