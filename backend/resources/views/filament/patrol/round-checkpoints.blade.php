@php
    /** @var \App\Models\PatrolRound $round */
    $round = $getRecord();
    $round->loadMissing(['area.checkpoints', 'scans']);
    $scans = $round->scans->keyBy('patrol_checkpoint_id');
    $files = app(\App\Support\Crypto\EncryptedFiles::class);
    $checkpoints = $round->area?->checkpoints->filter(fn ($checkpoint) => $checkpoint->is_active || $scans->has($checkpoint->id)) ?? collect();
@endphp

@if ($checkpoints->isEmpty())
    <p class="zg-empty-note">Area ini belum punya titik patroli.</p>
@else
    <ol class="zg-patrol-grid">
        @foreach ($checkpoints as $checkpoint)
            @php($scan = $scans->get($checkpoint->id))
            <li @class(['zg-patrol-point', 'is-missing' => ! $scan, 'is-anomaly' => $scan?->is_anomaly])>
                @if ($scan && $scan->photo_path)
                    <a href="{{ $files->temporaryUrl($scan->photo_path) }}" target="_blank" rel="noopener" class="zg-patrol-photo">
                        <img src="{{ $files->temporaryUrl($scan->photo_path) }}" alt="Foto titik {{ $checkpoint->name }}" width="320" height="240" loading="lazy">
                    </a>
                @else
                    <div class="zg-patrol-photo zg-patrol-photo-empty" aria-hidden="true">{{ $scan ? 'Tanpa foto' : 'Belum dipindai' }}</div>
                @endif
                <div class="zg-patrol-body">
                    <div class="zg-patrol-head">
                        <span class="zg-patrol-name">{{ $checkpoint->sort_order ? $checkpoint->sort_order.'. ' : '' }}{{ $checkpoint->name }}</span>
                        @if ($scan?->is_anomaly)
                            <span class="zg-tag zg-tag-danger">Kejanggalan</span>
                        @elseif ($scan)
                            <span class="zg-tag zg-tag-ok">Aman</span>
                        @endif
                    </div>
                    @if ($scan)
                        <div class="zg-patrol-meta zg-num">
                            {{ $scan->scanned_at->format('H:i') }} WIB
                            @if ($scan->distance_m !== null)
                                · {{ $scan->distance_m }} m dari titik
                            @endif
                        </div>
                        @if ($scan->note)
                            <p class="zg-patrol-note">{{ $scan->note }}</p>
                        @endif
                    @else
                        <div class="zg-patrol-meta">Tidak ada pindaian di ronde ini.</div>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
@endif
