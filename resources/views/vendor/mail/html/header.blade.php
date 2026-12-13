@props(['url'])
@php
    // The logo uploaded under Settings → Branding. Mail clients need an
    // absolute URL, so a relative storage path is resolved against the app URL.
    $logoUrl = app(\App\Services\SettingsService::class)->publicSettings()['logo_url'];

    if ($logoUrl && ! preg_match('#^https?://#i', $logoUrl)) {
        $logoUrl = rtrim((string) config('app.url'), '/').'/'.ltrim($logoUrl, '/');
    }
@endphp
<tr>
<td class="header" align="center">
<a href="{{ $url }}" style="display: inline-block;">
@if ($logoUrl)
<img src="{{ $logoUrl }}" class="logo" height="44" alt="{{ config('app.name') }}">
@else
<span class="wordmark">{!! $slot !!}</span>
@endif
</a>
</td>
</tr>
