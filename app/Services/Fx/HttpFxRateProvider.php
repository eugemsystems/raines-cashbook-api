<?php

namespace App\Services\Fx;

use Illuminate\Support\Facades\Http;

/**
 * Generic JSON-over-HTTP provider: GET `fx.provider.url` ({base} is replaced) and read the `rates` (or `conversion_rates`)
 * map. Which commercial provider to use is an open decision (plan §21.1), so nothing is hard-coded here.
 */
class HttpFxRateProvider implements FxRateProvider
{
    public function latest(string $base): array
    {
        $url = (string) config('fx.provider.url');

        if ($url === '') {
            throw new \RuntimeException('No FX provider is configured (set FX_PROVIDER_URL).');
        }

        $request = Http::timeout(15)->acceptJson();
        $key = (string) config('fx.provider.key');

        if ($key !== '') {
            $request = $request->withHeaders([(string) config('fx.provider.key_header', 'Authorization') => (string) config('fx.provider.key_prefix', 'Bearer ').$key]);
        }

        $response = $request->get(str_replace('{base}', rawurlencode($base), $url));

        if (! $response->successful()) {
            throw new \RuntimeException("The FX provider answered HTTP {$response->status()}.");
        }

        $map = $response->json('rates') ?? $response->json('conversion_rates');

        if (! is_array($map) || $map === []) {
            throw new \RuntimeException('The FX provider response had no rates.');
        }

        $out = [];

        foreach ($map as $code => $rate) {
            if (is_string($code) && preg_match('/^[A-Z]{3}$/', $code) === 1 && is_numeric($rate) && (float) $rate > 0) {
                $out[$code] = number_format((float) $rate, 10, '.', '');
            }
        }

        return $out;
    }
}
