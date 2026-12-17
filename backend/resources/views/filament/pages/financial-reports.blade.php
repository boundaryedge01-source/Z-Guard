<x-filament-panels::page>
    @php($data = $this->reportData())

    <x-filament::section>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem;">
            <label>
                <span style="display:block;font-size:.875rem;font-weight:500;margin-bottom:.25rem;">Laporan</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="report">
                        @foreach (\App\Filament\Pages\FinancialReports::REPORTS as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            @if (in_array($report, ['profit_loss', 'general_ledger'], true))
                <label>
                    <span style="display:block;font-size:.875rem;font-weight:500;margin-bottom:.25rem;">Dari tanggal</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="date" wire:model.live="from" />
                    </x-filament::input.wrapper>
                </label>
            @endif
            <label>
                <span style="display:block;font-size:.875rem;font-weight:500;margin-bottom:.25rem;">{{ in_array($report, ['profit_loss', 'general_ledger'], true) ? 'Sampai tanggal' : 'Per tanggal' }}</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="date" wire:model.live="to" />
                </x-filament::input.wrapper>
            </label>
            @if ($report === 'general_ledger')
                <label>
                    <span style="display:block;font-size:.875rem;font-weight:500;margin-bottom:.25rem;">Akun</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="account">
                            @foreach ($this->accountOptions() as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            @endif
            @if ($report !== 'balance_sheet')
                <label>
                    <span style="display:block;font-size:.875rem;font-weight:500;margin-bottom:.25rem;">Pusat biaya</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="costCenter">
                            <option value="">Semua</option>
                            @foreach ($this->costCenterOptions() as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            @endif
        </div>
    </x-filament::section>

    <x-filament::section :heading="$data['title']" :description="$data['note']">
        @if ($data['rows'] === [])
            <p style="opacity:.7;">Belum ada data.</p>
        @else
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:.875rem;">
                    <thead>
                        <tr>
                            @foreach ($data['headings'] as $index => $heading)
                                <th style="text-align:{{ $index >= count($data['headings']) - ($report === 'trial_balance' ? 2 : ($report === 'general_ledger' ? 3 : 1)) ? 'right' : 'left' }};padding:.5rem;border-bottom:1px solid rgba(127,127,127,.35);">{{ $heading }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($data['rows'] as $row)
                            <tr style="{{ ($row['bold'] ?? false) ? 'font-weight:600;' : '' }}">
                                @foreach ($row['cells'] as $index => $cell)
                                    <td style="text-align:{{ $index >= count($row['cells']) - ($report === 'trial_balance' ? 2 : ($report === 'general_ledger' ? 3 : 1)) ? 'right' : 'left' }};padding:.4rem .5rem;border-bottom:1px solid rgba(127,127,127,.15);{{ $index >= count($row['cells']) - 3 ? 'font-variant-numeric:tabular-nums;white-space:nowrap;' : '' }}">{{ $cell }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
