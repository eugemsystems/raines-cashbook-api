<?php

use App\Services\Docs\OpenApiGenerator;
use Illuminate\Support\Facades\Route;

// Build plan Section 10 — hand-authored OpenAPI 3.0 spec (resources/openapi/openapi.yaml)
// covering every /api/v1 route, served via Swagger UI (CDN assets, no new
// composer/npm dependency). Only registered when app.debug is on, so a
// production deploy never exposes it unless that's explicitly turned on —
// same convention as Laravel's own debug-gated tooling (e.g. Telescope).
if (! config('app.debug')) {
    return;
}

Route::get('api/documentation', fn () => view('docs.api'))->name('api-docs');

Route::get('api/documentation/openapi.yaml', fn () => response(
    app(OpenApiGenerator::class)->merged(),
    200,
    ['Content-Type' => 'application/yaml'],
))->name('api-docs.spec');
