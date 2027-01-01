<?php

namespace App\Filament\Support;

use App\Domain\Approvals\Approvable;
use App\Domain\Audit\AuditedExport;
use App\Enums\RequestStatus;
use App\Exports\RequestsExport;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Kerangka tabel daftar pengajuan: pegawai, kolom khusus jenis, status, tahap aktif, dan filter umum.
 */
class RequestTable
{
    /**
     * @param  list<Column>  $columns
     * @param  list<BaseFilter>  $filters
     */
    public static function configure(Table $table, array $columns, array $filters = []): Table
    {
        return $table
            ->columns([
                TextColumn::make('employee.name')
                    ->label('Pegawai')
                    ->description(fn (Model $record): ?string => $record->employee?->nip)
                    ->searchable(['name', 'nip']),
                ...$columns,
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->description(fn (Model&Approvable $record): ?string => $record->status === RequestStatus::Pending
                        ? 'Menunggu: '.($record->currentApprovalStep()?->label ?? '-')
                        : null),
                TextColumn::make('created_at')
                    ->label('Diajukan')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(RequestStatus::class)
                    ->multiple(),
                ...$filters,
                SelectFilter::make('department')
                    ->label('Divisi')
                    ->relationship('employee.department', 'name')
                    ->preload(),
                Filter::make('created_at')
                    ->label('Tanggal pengajuan')
                    ->schema([
                        DatePicker::make('from')->label('Diajukan dari')->native(false)->displayFormat('d M Y'),
                        DatePicker::make('until')->label('Sampai')->native(false)->displayFormat('d M Y'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '>=', substr($date, 0, 10)))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '<=', substr($date, 0, 10)))),
            ])
            ->recordActions([
                ViewAction::make(),
                RequestActions::approve(),
                RequestActions::reject(),
            ]);
    }

    /**
     * Tombol export Excel sesuai filter tabel yang sedang aktif.
     *
     * @param  Closure(): Builder<Model>  $query
     */
    public static function exportAction(Closure $query, string $filename): Action
    {
        return Action::make('export')
            ->label('Export Excel')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->action(fn (): BinaryFileResponse => AuditedExport::download(
                new RequestsExport($query()),
                $filename.'-'.now()->format('Ymd-His').'.xlsx',
                $filename,
                $query(),
            ));
    }
}
