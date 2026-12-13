<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} &mdash; Down for maintenance</title>
    <style>
        :root { color-scheme: light dark; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background: #f8fafc;
            color: #1f2937;
        }
        @media (prefers-color-scheme: dark) {
            body { background: #0f172a; color: #e5e7eb; }
            .card { background: #1e293b; }
            .eta { color: #94a3b8; }
        }
        .card {
            max-width: 28rem;
            margin: 1.5rem;
            padding: 2.5rem;
            border-radius: 1rem;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1), 0 10px 25px rgba(0, 0, 0, 0.06);
            text-align: center;
        }
        h1 { margin: 0 0 0.75rem; font-size: 1.375rem; font-weight: 600; }
        p { margin: 0; line-height: 1.6; }
        .eta { margin-top: 1rem; font-size: 0.875rem; color: #6b7280; }
    </style>
</head>
<body>
    <div class="card">
        <h1>{{ config('app.name') }} is down for maintenance</h1>
        <p>{{ \App\Models\Setting::get('maintenance.message') ?: "We're performing some scheduled maintenance. We'll be back shortly." }}</p>
        @if ($eta = \App\Models\Setting::get('maintenance.eta'))
            <p class="eta">Estimated return: {{ $eta }}</p>
        @endif
    </div>
</body>
</html>
