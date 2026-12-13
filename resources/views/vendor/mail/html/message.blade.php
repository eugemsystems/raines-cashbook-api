<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ config('app.name') }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
{{ config('app.name') }} · {{ __('Simple books for growing businesses') }}

[{{ __('Help centre') }}]({{ rtrim((string) (config('platform.client_url') ?: config('app.url')), '/') }}/help) · [{{ __('Open your books') }}]({{ rtrim((string) (config('platform.client_url') ?: config('app.url')), '/') }})

© {{ date('Y') }} {{ config('app.name') }}. {{ __('All rights reserved.') }} {{ __('You are receiving this email because of activity on your account.') }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
