@php
    /** @var \App\Models\PostReport $report */
    $report = $getRecord();
    $report->loadMissing('replies.user');
    $files = app(\App\Support\Crypto\EncryptedFiles::class);
@endphp

@if ($report->replies->isEmpty())
    <p class="zg-empty-note">
        @if ($report->isFinding())
            Belum ada perintah. Tekan "Beri perintah" agar petugas tahu apa yang harus diperiksa.
        @else
            Belum ada balasan.
        @endif
    </p>
@else
    <ol class="zg-thread">
        @foreach ($report->replies as $reply)
            <li class="zg-thread-item is-{{ $reply->kind->value }}">
                <div class="zg-thread-head">
                    <span class="zg-thread-kind">{{ $reply->kind->label() }}</span>
                    <span class="zg-thread-author">{{ $reply->user?->name ?? 'Pengguna dihapus' }}</span>
                    <span class="zg-thread-time zg-num">{{ $reply->created_at?->format('d M, H:i') }}</span>
                </div>
                <p class="zg-thread-body">{{ $reply->body }}</p>
                @if ($reply->photo_path)
                    <a href="{{ $files->temporaryUrl($reply->photo_path) }}" target="_blank" rel="noopener" class="zg-thread-photo">
                        <img src="{{ $files->temporaryUrl($reply->photo_path) }}" alt="Foto {{ mb_strtolower($reply->kind->label()) }}" width="180" height="135" loading="lazy">
                    </a>
                @endif
            </li>
        @endforeach
    </ol>
@endif
