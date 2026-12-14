<?php

namespace App\Domain\Audit;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Unduh Excel sekaligus mencatat siapa mengekspor apa dan berapa baris (tanpa isi datanya).
 */
class AuditedExport
{
    /**
     * @param  Builder<Model>|null  $query
     */
    public static function download(object $export, string $filename, string $report, ?Builder $query = null): BinaryFileResponse
    {
        app(AuditLogger::class)->record('export.excel', context: [
            'report' => $report,
            'rows' => $query?->toBase()->getCountForPagination(),
            'filename' => $filename,
        ]);

        return Excel::download($export, $filename);
    }
}
