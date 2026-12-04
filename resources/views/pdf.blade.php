<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $name }}</title>
    <style>
        @page { margin: 18mm 12mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1f2937; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        .description { margin: 0 0 4px; color: #4b5563; }
        .meta { margin: 0 0 12px; color: #6b7280; font-size: 8px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-weight: bold; border-bottom: 1.5px solid #374151; padding: 4px 6px; }
        td { border-bottom: 0.5px solid #e5e7eb; padding: 3px 6px; vertical-align: top; }
        .number { text-align: right; white-space: nowrap; }
        tfoot td { font-weight: bold; border-top: 1.5px solid #374151; border-bottom: none; }
        .empty { text-align: center; color: #6b7280; padding: 12px; }
    </style>
</head>
<body>
    <h1>{{ $name }}</h1>

    @if (filled($description))
        <p class="description">{{ $description }}</p>
    @endif

    <p class="meta">
        {{ __('filament-report-suite::reports.export.generated_at', ['date' => $generatedAt]) }}
        @if ($totalRows > count($rows))
            · {{ __('filament-report-suite::reports.export.truncated', ['shown' => \Illuminate\Support\Number::format(count($rows)), 'total' => \Illuminate\Support\Number::format($totalRows)]) }}
        @endif
    </p>

    <table>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th @class(['number' => $column->isNumeric()])>{{ $column->label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $index => $cell)
                        <td @class(['number' => $columns[$index]->isNumeric()]) @if ($cell['color']) style="color: {{ $cell['color'] }}; font-weight: bold;" @endif>{{ $cell['value'] }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td class="empty" colspan="{{ max(count($columns), 1) }}">{{ __('filament-report-suite::reports.run.empty_heading') }}</td>
                </tr>
            @endforelse
        </tbody>
        @if ($totals !== null)
            <tfoot>
                <tr>
                    @foreach ($totals as $index => $total)
                        <td @class(['number' => $columns[$index]->isNumeric()])>{{ $index === 0 && $total === null ? __('filament-report-suite::reports.values.total') : $total }}</td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>
</body>
</html>
