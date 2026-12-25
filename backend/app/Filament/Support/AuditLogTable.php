<?php

namespace App\Filament\Support;

use App\Domain\Audit\AuditChainVerifier;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\AuditLog;
use App\Models\Owner;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Tabel log audit (hanya baca) untuk panel admin perusahaan dan panel pemilik.
 */
class AuditLogTable
{
    /** @var array<string, string> */
    public const EVENT_LABELS = [
        'auth.login' => 'Login panel',
        'auth.login_failed' => 'Login panel gagal',
        'auth.logout' => 'Logout panel',
        'auth.mfa_enabled' => '2FA diaktifkan',
        'auth.mfa_disabled' => '2FA dimatikan',
        'auth.mfa_reset' => '2FA direset (server)',
        'api.login' => 'Login aplikasi',
        'api.login_failed' => 'Login aplikasi gagal',
        'api.logout' => 'Logout aplikasi',
        'request.submitted' => 'Pengajuan dibuat',
        'request.approved' => 'Pengajuan disetujui',
        'request.rejected' => 'Pengajuan ditolak',
        'request.cancelled' => 'Pengajuan dibatalkan',
        'export.excel' => 'Export Excel',
        'import.employees' => 'Import pegawai',
        'document.printed' => 'Cetak formulir',
        'document.attachment_viewed' => 'Buka lampiran',
        'user.roles_attached' => 'Role ditambahkan',
        'user.roles_detached' => 'Role dicabut',
        'user.password_reset' => 'Password direset (server)',
        'security.key_rotated' => 'Rotasi kunci enkripsi',
    ];

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')
                    ->label('#')
                    ->sortable(),
                TextColumn::make('occurred_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i:s')
                    ->sortable(),
                TextColumn::make('event')
                    ->label('Kejadian')
                    ->formatStateUsing(fn (string $state): string => self::label($state))
                    ->description(fn (AuditLog $record): string => $record->event)
                    ->badge()
                    ->color(fn (string $state): string => match (true) {
                        str_ends_with($state, 'failed'), str_contains($state, 'mfa_disabled'), str_contains($state, 'mfa_reset') => 'danger',
                        str_starts_with($state, 'export.'), str_starts_with($state, 'document.') => 'warning',
                        str_ends_with($state, '.deleted') => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('actor_id')
                    ->label('Pelaku')
                    ->state(fn (AuditLog $record): string => self::actorName($record))
                    ->description(fn (AuditLog $record): string => $record->channel),
                TextColumn::make('subject_type')
                    ->label('Objek')
                    ->state(fn (AuditLog $record): ?string => $record->subject_type ? self::subjectLabel($record->subject_type)." #{$record->subject_id}" : null)
                    ->placeholder('-'),
                TextColumn::make('context')
                    ->label('Rincian')
                    ->state(fn (AuditLog $record): ?string => $record->context ? Str::limit(self::describeContext($record->context), 140) : null)
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('hash')
                    ->label('Hash')
                    ->formatStateUsing(fn (string $state): string => substr($state, 0, 12).'…')
                    ->fontFamily('mono')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('event')
                    ->label('Kejadian')
                    ->options(self::EVENT_LABELS)
                    ->multiple(),
                Filter::make('today')
                    ->label('Hari ini')
                    ->query(fn (Builder $query): Builder => $query->where('occurred_at', '>=', today())),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function verifyAction(): Action
    {
        return Action::make('verify')
            ->label('Verifikasi rantai')
            ->icon(Heroicon::OutlinedShieldCheck)
            ->action(function (): void {
                $result = app(AuditChainVerifier::class)->verify();
                $notification = Notification::make()->title($result->message());

                ($result->valid ? $notification->success() : $notification->danger()->persistent())->send();
            });
    }

    public static function label(string $event): string
    {
        if (isset(self::EVENT_LABELS[$event])) {
            return self::EVENT_LABELS[$event];
        }

        [$subject, $action] = array_pad(explode('.', $event, 2), 2, '');
        $actionLabel = ['created' => 'dibuat', 'updated' => 'diubah', 'deleted' => 'dihapus', 'restored' => 'dipulihkan'][$action] ?? $action;

        return Str::of($subject)->replace('_', ' ')->ucfirst().' '.$actionLabel;
    }

    /** @var array<string, string> */
    private const CONTEXT_KEYS = [
        'guard' => 'Panel',
        'remember' => 'Ingat saya',
        'fields' => 'Kolom',
        'by' => 'Oleh',
        'reason' => 'Alasan',
        'number' => 'Nomor',
        'source' => 'Sumber',
        'lines' => 'Baris',
        'code' => 'Kode',
        'employee_id' => 'Pegawai #',
        'roles' => 'Role',
        'type' => 'Jenis',
        'note' => 'Catatan',
        'ip' => 'IP',
        'status' => 'Status',
        'step' => 'Tahap',
        'override' => 'Diambil alih',
        'final' => 'Tahap akhir',
        'period' => 'Periode',
        'amount' => 'Nominal',
    ];

    /** @var array<string, string> */
    private const CONTEXT_VALUES = [
        'web' => 'admin',
        'owner' => 'pemilik',
        'api' => 'aplikasi',
        'console' => 'server',
        'demo' => 'data peragaan',
        'depreciation' => 'penyusutan',
        'payroll' => 'penggajian',
        'expenditure' => 'pengeluaran',
    ];

    /**
     * Rincian kejadian dalam bahasa biasa, misalnya "Panel: admin · Ingat saya: tidak" (bukan JSON mentah).
     *
     * @param  array<string, mixed>  $context
     */
    public static function describeContext(array $context): string
    {
        $parts = [];
        foreach ($context as $key => $value) {
            $label = self::CONTEXT_KEYS[$key] ?? Str::of((string) $key)->replace('_', ' ')->ucfirst()->toString();
            $parts[] = str_ends_with($label, '#') ? $label.self::describeValue($value) : $label.': '.self::describeValue($value);
        }

        return implode(' · ', $parts);
    }

    private static function describeValue(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'ya' : 'tidak',
            $value === null => '-',
            is_array($value) => array_is_list($value)
                ? implode(', ', array_map(self::describeValue(...), $value))
                : '('.self::describeContext($value).')',
            default => self::wordFor((string) $value),
        };
    }

    private static function wordFor(string $value): string
    {
        if (isset(self::CONTEXT_VALUES[$value])) {
            return self::CONTEXT_VALUES[$value];
        }
        if ($status = RequestStatus::tryFrom($value)) {
            return strtolower($status->label());
        }

        return RequestType::tryFrom($value)?->label() ?? $value;
    }

    /**
     * Nama objek yang mudah dibaca: "Kasbon #2" untuk pengajuan, "Asset #1" tetap untuk model lain.
     */
    private static function subjectLabel(string $type): string
    {
        return RequestType::tryFrom($type)?->label() ?? class_basename($type);
    }

    private static function actorName(AuditLog $record): string
    {
        if ($record->actor_id === null) {
            return $record->channel === 'console' ? 'Server' : 'Tamu';
        }

        $name = $record->actor_type === 'owner'
            ? Owner::query()->whereKey($record->actor_id)->value('name')
            : User::query()->whereKey($record->actor_id)->value('name');

        return ($name ?? 'Akun terhapus')." #{$record->actor_id}";
    }
}
