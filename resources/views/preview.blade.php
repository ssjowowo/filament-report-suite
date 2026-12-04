@php
    /** @var \Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\Schemas\ReportPreview $preview */
@endphp

<div class="fi-report-suite-preview">
    @if ($preview->error)
        <x-filament::callout
            :heading="__('filament-report-suite::reports.preview.invalid_heading')"
            :description="$preview->error"
            color="warning"
            icon="heroicon-o-exclamation-triangle"
        />
    @else
        <p style="margin-bottom: 0.75rem; font-size: 0.875rem; opacity: 0.75;">
            {{ trans_choice('filament-report-suite::reports.preview.summary', $preview->total, ['shown' => count($preview->rows), 'total' => number_format($preview->total)]) }}
        </p>

        <div style="overflow-x: auto;" class="fi-ta-ctn">
            <table class="fi-ta-table" style="width: 100%;">
                <thead>
                    <tr>
                        @foreach ($preview->headings as $index => $heading)
                            <th class="fi-ta-header-cell" style="text-align: {{ ($preview->numeric[$index] ?? false) ? 'end' : 'start' }}; white-space: nowrap;">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($preview->rows as $row)
                        <tr class="fi-ta-row">
                            @foreach ($row as $index => $value)
                                <td class="fi-ta-cell" style="padding: 0.5rem 0.75rem; white-space: nowrap; text-align: {{ ($preview->numeric[$index] ?? false) ? 'end' : 'start' }};">{{ $value ?? '—' }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ max(count($preview->headings), 1) }}" style="padding: 1rem; text-align: center; opacity: 0.75;">
                                {{ __('filament-report-suite::reports.run.empty_heading') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($preview->totals !== null)
                    <tfoot>
                        <tr>
                            @foreach ($preview->totals as $index => $total)
                                <td class="fi-ta-cell" style="padding: 0.5rem 0.75rem; font-weight: 600; white-space: nowrap; text-align: {{ ($preview->numeric[$index] ?? false) ? 'end' : 'start' }};">{{ $index === 0 && $total === null ? __('filament-report-suite::reports.values.total') : $total }}</td>
                            @endforeach
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    @endif
</div>
