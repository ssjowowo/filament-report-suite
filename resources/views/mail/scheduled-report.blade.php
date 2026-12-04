<x-mail::message>
# {{ $reportName }}

@if ($description)
{{ $description }}

@endif
{{ trans_choice('filament-report-suite::reports.schedules.notification.body', $rows, ['count' => $rows]) }}

@if ($totals !== [])
<x-mail::table>
| | |
| :-- | --: |
@foreach ($totals as $label => $value)
| {{ $label }} | {{ $value }} |
@endforeach
</x-mail::table>
@endif

{{ __('filament-report-suite::reports.schedules.mail.attached') }}

@if ($url)
<x-mail::button :url="$url">
{{ __('filament-report-suite::reports.schedules.open') }}
</x-mail::button>
@endif

<x-mail::subcopy>
{{ __('filament-report-suite::reports.schedules.mail.footer', ['schedule' => $scheduleName]) }}
</x-mail::subcopy>
</x-mail::message>
