<?php

namespace App\Filament\Resources\Employees\Schemas;

use App\Enums\EmploymentStatus;
use App\Filament\Support\EncryptedFileUpload;
use App\Models\Area;
use App\Models\Employee;
use App\Rules\UniqueBlindIndex;
use App\Support\Crypto\EncryptedFiles;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class EmployeeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Data pribadi')
                    ->columns(2)
                    ->columnSpan(2)
                    ->schema([
                        TextInput::make('nip')
                            ->label('NIP')
                            ->helperText('Dipakai sebagai username login aplikasi.')
                            ->required()
                            ->maxLength(30)
                            ->alphaDash()
                            ->unique(ignoreRecord: true),
                        TextInput::make('name')
                            ->label('Nama lengkap')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('nickname')
                            ->label('Nama panggilan')
                            ->helperText('Untuk sapaan di aplikasi. Kosongkan untuk memakai kata pertama nama.')
                            ->maxLength(50),
                        Select::make('gender')
                            ->label('Jenis kelamin')
                            ->options(['L' => 'Laki-laki', 'P' => 'Perempuan']),
                        DatePicker::make('birth_date')
                            ->label('Tanggal lahir')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->maxDate(now())
                            ->visible(fn (): bool => Employee::canViewSensitive()),
                        TextInput::make('phone')
                            ->label('No. HP')
                            ->tel()
                            ->telRegex('/^[0-9+()\-.\s]{6,30}$/')
                            ->maxLength(30),
                        Textarea::make('address')
                            ->label('Alamat')
                            ->rows(2)
                            ->columnSpanFull()
                            ->visible(fn (): bool => Employee::canViewSensitive()),
                    ]),
                Section::make('Foto & status')
                    ->columnSpan(1)
                    ->schema([
                        EncryptedFileUpload::apply(FileUpload::make('photo_path'))
                            ->label('Foto')
                            ->image()
                            ->avatar()
                            ->imageEditor()
                            ->disk(EncryptedFiles::DISK)
                            ->directory('employees/photos')
                            ->visibility('private')
                            ->maxSize(4096),
                        Toggle::make('is_active')
                            ->label('Pegawai aktif')
                            ->helperText('Pegawai nonaktif tidak bisa login dan absen.')
                            ->default(true),
                    ]),
                Section::make('Kepegawaian')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('department_id')
                            ->label('Departemen')
                            ->relationship('department', 'name')
                            ->preload()
                            ->required(),
                        Select::make('position_id')
                            ->label('Jabatan')
                            ->relationship('position', 'name')
                            ->preload()
                            ->required(),
                        Select::make('branch_id')
                            ->label('Cabang')
                            ->relationship('branch', 'name')
                            ->preload(),
                        Select::make('area_id')
                            ->label('Area penempatan')
                            ->helperText('Menentukan titik & radius absensi.')
                            ->relationship('area', 'name')
                            ->getOptionLabelFromRecordUsing(fn (Area $record): string => $record->full_name)
                            ->searchable()
                            ->preload(),
                        Select::make('supervisor_id')
                            ->label('Atasan langsung')
                            ->relationship(
                                'supervisor',
                                'name',
                                fn (Builder $query, ?Employee $record): Builder => $query
                                    ->where('is_active', true)
                                    ->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey())),
                            )
                            ->getOptionLabelFromRecordUsing(fn (Employee $record): string => "{$record->nip} - {$record->name}")
                            ->searchable(['nip', 'name']),
                        Select::make('employment_status')
                            ->label('Status kepegawaian')
                            ->options(EmploymentStatus::class)
                            ->default(EmploymentStatus::Kontrak)
                            ->required()
                            ->live(),
                        DatePicker::make('join_date')
                            ->label('Tanggal masuk')
                            ->native(false)
                            ->displayFormat('d M Y'),
                        DatePicker::make('contract_start')
                            ->label('Mulai kontrak')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->visible(fn (Get $get): bool => self::isContract($get('employment_status'))),
                        DatePicker::make('contract_end')
                            ->label('Akhir kontrak')
                            ->native(false)
                            ->displayFormat('d M Y')
                            ->afterOrEqual('contract_start')
                            ->visible(fn (Get $get): bool => self::isContract($get('employment_status'))),
                    ]),
                Section::make('Identitas & BPJS')
                    ->description('Tersimpan terenkripsi (AES-256). Hanya terlihat oleh HR, Payroll, dan Superadmin.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->collapsible()
                    ->visible(fn (): bool => Employee::canViewSensitive())
                    ->schema([
                        TextInput::make('nik')
                            ->label('NIK (KTP)')
                            ->regex('/^\d{16}$/')
                            ->validationMessages(['regex' => 'NIK harus 16 angka.'])
                            ->rule(fn (?Employee $record): UniqueBlindIndex => new UniqueBlindIndex(Employee::class, 'nik', $record?->getKey())),
                        TextInput::make('npwp')
                            ->label('NPWP')
                            ->helperText('15 atau 16 angka; titik dan strip boleh.')
                            ->regex('/^(?:\D*\d){15,16}\D*$/')
                            ->validationMessages(['regex' => 'NPWP harus 15 atau 16 angka.'])
                            ->maxLength(25),
                        TextInput::make('bpjs_kesehatan_no')
                            ->label('No. BPJS Kesehatan')
                            ->regex('/^\d{8,20}$/')
                            ->validationMessages(['regex' => 'Isi angka saja.']),
                        TextInput::make('bpjs_ketenagakerjaan_no')
                            ->label('No. BPJS Ketenagakerjaan')
                            ->regex('/^\d{8,20}$/')
                            ->validationMessages(['regex' => 'Isi angka saja.']),
                    ]),
                Section::make('Kontak darurat')
                    ->columns(3)
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        TextInput::make('emergency_contact_name')
                            ->label('Nama')
                            ->maxLength(255),
                        TextInput::make('emergency_contact_relation')
                            ->label('Hubungan')
                            ->placeholder('Istri / Suami / Orang tua')
                            ->maxLength(50),
                        TextInput::make('emergency_contact_phone')
                            ->label('No. HP')
                            ->tel()
                            ->telRegex('/^[0-9+()\-.\s]{6,30}$/')
                            ->maxLength(30),
                    ]),
                Section::make('Rekening gaji')
                    ->columns(3)
                    ->columnSpanFull()
                    ->collapsible()
                    ->visible(fn (): bool => Employee::canViewSensitive())
                    ->schema([
                        TextInput::make('bank_name')
                            ->label('Bank')
                            ->maxLength(50),
                        TextInput::make('bank_account_no')
                            ->label('No. rekening')
                            ->maxLength(50),
                        TextInput::make('bank_account_name')
                            ->label('Atas nama')
                            ->maxLength(255),
                    ]),
                Section::make('Akun aplikasi')
                    ->description('Akun login aplikasi dibuat otomatis dengan NIP sebagai username.')
                    ->columnSpanFull()
                    ->visibleOn('create')
                    ->schema([
                        TextInput::make('initial_password')
                            ->label('Password awal')
                            ->password()
                            ->revealable()
                            ->minLength(8)
                            ->dehydrated(false)
                            ->helperText('Kosongkan agar sistem membuat password acak. Password akan ditampilkan sekali setelah disimpan.'),
                    ]),
            ]);
    }

    private static function isContract(mixed $status): bool
    {
        return ($status instanceof EmploymentStatus ? $status : EmploymentStatus::tryFrom((string) $status)) === EmploymentStatus::Kontrak;
    }
}
