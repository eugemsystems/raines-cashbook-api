<x-mail::message>
@php
    $accent = match ($level) { 'success' => ['#16a34a', '#dcfce7', '✓'], 'error' => ['#dc2626', '#fee2e2', '!'], default => ['#4f46e5', '#e0e7ff', mb_strtoupper(mb_substr((string) config('app.name'), 0, 1))] };
    $heading = ! empty($greeting) ? $greeting : ($level === 'error' ? __('Heads up') : __('Hi there,'));
@endphp
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin-bottom:18px;"><tr>
<td width="44" valign="middle"><div style="width:40px;height:40px;line-height:40px;border-radius:20px;background:{{ $accent[1] }};color:{{ $accent[0] }};text-align:center;font-size:19px;font-weight:700;">{{ $accent[2] }}</div></td>
<td valign="middle" style="padding-left:12px;font-size:20px;font-weight:700;color:#0f172a;">{{ $heading }}</td>
</tr></table>

{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Action Button --}}
@isset($actionText)
<?php
    $color = match ($level) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Salutation --}}
@if (! empty($salutation))
{{ $salutation }}
@else
{{ __('Warm regards,') }}<br>
**{{ __('The :app team', ['app' => config('app.name')]) }}**
@endif

{{-- Subcopy --}}
@isset($actionText)
<x-slot:subcopy>
@lang(
    "If the \":actionText\" button does not work, copy this link into your browser:",
    ['actionText' => $actionText]
) <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
