<?php

namespace App\Filament\Resources\PostReports\Pages;

use App\Domain\Reports\PostReportService;
use App\Enums\PostReportStatus;
use App\Filament\Resources\PostReports\PostReportResource;
use App\Models\PostReport;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ViewPostReport extends ViewRecord
{
    protected static string $resource = PostReportResource::class;

    public function getTitle(): string
    {
        return $this->report()->title;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reply')
                ->label(fn (): string => $this->report()->isFinding() ? 'Beri perintah' : 'Balas')
                ->icon(Heroicon::OutlinedChatBubbleLeft)
                ->color('primary')
                ->visible(fn (): bool => $this->report()->status !== PostReportStatus::Closed && $this->canManage())
                ->modalHeading(fn (): string => ($this->report()->isFinding() ? 'Perintah untuk ' : 'Balas ').($this->report()->employee?->name ?? 'pelapor'))
                ->modalDescription(fn (): string => $this->report()->title)
                ->modalSubmitActionLabel('Kirim')
                ->schema([
                    Textarea::make('body')
                        ->label(fn (): string => $this->report()->isFinding() ? 'Perintah' : 'Balasan')
                        ->placeholder(fn (): string => $this->report()->isFinding() ? 'Contoh: Periksa area belakang, foto hasilnya.' : '')
                        ->required()
                        ->rows(3)
                        ->maxLength(2000),
                    FileUpload::make('photo')
                        ->label('Foto (opsional)')
                        ->image()
                        ->storeFiles(false)
                        ->maxSize((int) config('zguard.max_upload_kb')),
                ])
                ->action(function (array $data): void {
                    $photo = $data['photo'] ?? null;
                    try {
                        app(PostReportService::class)->reply(
                            $this->report(),
                            $this->user(),
                            (string) $data['body'],
                            $photo instanceof TemporaryUploadedFile || $photo instanceof UploadedFile ? $photo : null,
                        );
                    } catch (ValidationException $exception) {
                        Notification::make()->title('Tidak terkirim')->body(collect($exception->errors())->flatten()->first())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Terkirim ke petugas')->success()->send();
                    $this->refreshFormData([]);
                }),
            Action::make('close')
                ->label('Tandai selesai')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (): bool => $this->report()->status !== PostReportStatus::Closed && $this->canManage())
                ->modalHeading('Tandai laporan selesai?')
                ->modalDescription('Pelapor diberi tahu bahwa laporan ini sudah ditangani.')
                ->modalSubmitActionLabel('Tandai selesai')
                ->schema([
                    Textarea::make('note')->label('Catatan penutup (opsional)')->rows(2)->maxLength(1000),
                ])
                ->action(function (array $data): void {
                    app(PostReportService::class)->close($this->report(), $this->user(), $data['note'] ?? null);
                    Notification::make()->title('Laporan ditutup')->success()->send();
                }),
        ];
    }

    private function report(): PostReport
    {
        /** @var PostReport */
        return $this->getRecord();
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }

    private function canManage(): bool
    {
        return app(PostReportService::class)->canManage($this->user(), $this->report());
    }
}
