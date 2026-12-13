<x-mail::message>
# {{ __('Your email settings work') }}

{{ __('This is a test message from :app. If you can read it, emails from your platform are being delivered.', ['app' => config('app.name')]) }}

{{ __('Warm regards,') }}<br>
**{{ __('The :app team', ['app' => config('app.name')]) }}**
</x-mail::message>
