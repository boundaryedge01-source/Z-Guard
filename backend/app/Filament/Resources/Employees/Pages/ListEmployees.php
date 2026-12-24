<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Domain\Audit\AuditedExport;
use App\Domain\Audit\AuditLogger;
use App\Domain\Employees\EmployeeAccountService;
use App\Exports\EmployeesExport;
use App\Exports\EmployeesTemplateExport;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Imports\EmployeesImport;
use App\Models\Employee;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ListEmployees extends ListRecords
{
    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('import')
                    ->label('Import Excel')
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->visible(fn (): bool => auth()->user()->can('create', Employee::class))
                    ->modalDescription('Gunakan template. Baris dengan NIP yang sudah ada akan diperbarui. Bila kolom password kosong, password awal = NIP.')
                    ->schema([
                        FileUpload::make('file')
                            ->label('File Excel (.xlsx)')
                            ->disk('local')
                            ->directory('imports')
                            ->acceptedFileTypes([
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'application/vnd.ms-excel',
                                'text/csv',
                            ])
                            ->maxSize(config('zguard.max_upload_kb'))
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $import = new EmployeesImport(app(EmployeeAccountService::class));
                        Excel::import($import, $data['file'], 'local');
                        Storage::disk('local')->delete($data['file']);
                        app(AuditLogger::class)->record('import.employees', context: [
                            'created' => $import->created,
                            'updated' => $import->updated,
                            'errors' => count($import->errors),
                        ]);

                        $notification = Notification::make()
                            ->title('Import selesai')
                            ->body(sprintf(
                                '%d pegawai baru, %d diperbarui.%s',
                                $import->created,
                                $import->updated,
                                $import->errors ? "\n\n".Str::limit(implode("\n", $import->errors), 1500) : '',
                            ))
                            ->persistent();

                        ($import->errors ? $notification->warning() : $notification->success())->send();
                    }),
                Action::make('template')
                    ->label('Unduh template import')
                    ->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->action(fn (): BinaryFileResponse => Excel::download(new EmployeesTemplateExport, 'template-import-pegawai.xlsx')),
                Action::make('export')
                    ->label('Export Excel')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn (): BinaryFileResponse => AuditedExport::download(
                        new EmployeesExport($this->getFilteredSortedTableQuery()),
                        'pegawai-'.now()->format('Ymd-His').'.xlsx',
                        'pegawai',
                        $this->getFilteredSortedTableQuery(),
                    )),
            ])
                ->label('Excel')
                ->icon(Heroicon::OutlinedTableCells)
                ->button()
                ->color('gray'),
            CreateAction::make()
                ->label('Tambah pegawai'),
        ];
    }
}
