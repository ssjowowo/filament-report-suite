@php
    $operators = ['arithmetic' => '+  -  *  /', 'comparison' => '=  !=  <  <=  >  >=', 'logic' => 'AND  OR  NOT', 'text' => "'…'"];
    $functions = array_keys(\Ssjowowo\FilamentReportSuite\Expressions\Parser::FUNCTIONS);
@endphp

<div class="fi-report-suite-formula-help" style="font-size: 0.875rem; display: grid; gap: 1rem;">
    <p style="opacity: 0.8;">{{ __('filament-report-suite::reports.formulas.help_intro') }}</p>

    <div>
        <p style="font-weight: 600; margin-bottom: 0.25rem;">{{ __('filament-report-suite::reports.formulas.operators_heading') }}</p>
        <table style="width: 100%;">
            <tbody>
                @foreach ($operators as $key => $symbols)
                    <tr>
                        <td style="padding: 0.125rem 0.75rem 0.125rem 0; white-space: nowrap; font-family: ui-monospace, monospace;">{{ $symbols }}</td>
                        <td style="padding: 0.125rem 0;">{{ __("filament-report-suite::reports.formulas.operators.{$key}") }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div>
        <p style="font-weight: 600; margin-bottom: 0.25rem;">{{ __('filament-report-suite::reports.formulas.functions_heading') }}</p>
        <table style="width: 100%;">
            <tbody>
                @foreach ($functions as $function)
                    <tr style="vertical-align: top;">
                        <td style="padding: 0.25rem 0.75rem 0.25rem 0; white-space: nowrap; font-family: ui-monospace, monospace; font-weight: 600;">{{ $function }}</td>
                        <td style="padding: 0.25rem 0;">
                            {{ __("filament-report-suite::reports.formulas.functions.{$function}.description") }}
                            <div style="font-family: ui-monospace, monospace; opacity: 0.75;">{{ __("filament-report-suite::reports.formulas.functions.{$function}.example") }}</div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
