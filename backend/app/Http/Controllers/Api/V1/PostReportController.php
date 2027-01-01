<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Reports\PostReportService;
use App\Domain\Reports\ReportPhotoStore;
use App\Enums\PostReportAudience;
use App\Enums\PostReportKind;
use App\Enums\PostReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PostReportResource;
use App\Models\PostReport;
use App\Models\PostReportReply;
use App\Support\Crypto\EncryptedFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laporan pos di aplikasi: daftar laporan untuk pos/tim saya, kirim laporan, balas, tutup.
 */
class PostReportController extends Controller
{
    private const DETAIL_RELATIONS = ['employee', 'user', 'area', 'closer', 'replies.user', 'patrolScan.checkpoint'];

    public function __construct(private readonly PostReportService $reports) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'kind' => ['nullable', Rule::enum(PostReportKind::class)],
            'status' => ['nullable', Rule::in(['open', 'closed'])],
        ]);

        $reports = $this->reports->visibleQuery($request->user())
            ->with(['employee', 'user', 'area', 'closer'])
            ->withCount('replies')
            ->when($request->filled('kind'), fn ($query) => $query->where('kind', $request->input('kind')))
            ->when($request->input('status') === 'open', fn ($query) => $query->where('status', '!=', PostReportStatus::Closed->value))
            ->when($request->input('status') === 'closed', fn ($query) => $query->where('status', PostReportStatus::Closed->value))
            ->latest()
            ->paginate(20);

        return PostReportResource::collection($reports);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::enum(PostReportKind::class)],
            'audience' => ['nullable', Rule::enum(PostReportAudience::class)],
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:2000'],
            'photo' => ['nullable', ...ReportPhotoStore::rules()],
        ], [
            'title.required' => 'Judul laporan wajib diisi.',
            'body.required' => 'Isi laporan wajib diisi.',
            'photo.image' => 'File foto tidak valid.',
        ]);

        $report = $this->reports->create($request->user(), $data, $request->file('photo'));

        return response()->json([
            'message' => $report->audience === PostReportAudience::AllPost
                ? 'Laporan terkirim ke semua petugas pos dan atasan.'
                : 'Laporan terkirim ke atasan.',
            'data' => new PostReportResource($report->load(self::DETAIL_RELATIONS)),
        ], 201);
    }

    public function show(Request $request, int $id): PostReportResource
    {
        return new PostReportResource($this->viewableOrFail($request, $id));
    }

    public function reply(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'photo' => ['nullable', ...ReportPhotoStore::rules()],
        ], ['body.required' => 'Tulis balasan terlebih dahulu.']);

        $report = $this->viewableOrFail($request, $id);
        $this->reports->reply($report, $request->user(), (string) $request->input('body'), $request->file('photo'));

        return response()->json([
            'message' => 'Balasan terkirim.',
            'data' => new PostReportResource($report->refresh()->load(self::DETAIL_RELATIONS)),
        ], 201);
    }

    public function close(Request $request, int $id): JsonResponse
    {
        $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $report = $this->viewableOrFail($request, $id);
        abort_unless($this->reports->canManage($request->user(), $report), 403, 'Hanya atasan atau admin yang bisa menutup laporan.');

        $this->reports->close($report, $request->user(), $request->input('note'));

        return response()->json([
            'message' => 'Laporan ditandai selesai.',
            'data' => new PostReportResource($report->refresh()->load(self::DETAIL_RELATIONS)),
        ]);
    }

    public function photo(Request $request, EncryptedFiles $files, int $id): Response
    {
        $report = $this->viewableOrFail($request, $id);
        abort_unless(filled($report->photo_path), 404);

        return $files->response($report->photo_path, disk: ReportPhotoStore::DISK);
    }

    public function replyPhoto(Request $request, EncryptedFiles $files, int $id, int $replyId): Response
    {
        $report = $this->viewableOrFail($request, $id);
        $reply = PostReportReply::query()->where('post_report_id', $report->id)->findOrFail($replyId);
        abort_unless(filled($reply->photo_path), 404);

        return $files->response($reply->photo_path, disk: ReportPhotoStore::DISK);
    }

    private function viewableOrFail(Request $request, int $id): PostReport
    {
        $report = PostReport::query()->with(self::DETAIL_RELATIONS)->findOrFail($id);
        abort_unless($this->reports->canView($request->user(), $report), 404);

        return $report;
    }
}
