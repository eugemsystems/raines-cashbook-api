<?php

test('every response carries baseline security headers', function () {
    $response = $this->get('/');

    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    $response->assertHeader('X-Frame-Options', 'DENY');
    $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

test('a Content-Security-Policy is set once debug mode is off', function () {
    config(['app.debug' => false]);

    $response = $this->get('/');

    $response->assertHeader('Content-Security-Policy');
    expect($response->headers->get('Content-Security-Policy'))->toContain("default-src 'self'");
});

test('the Content-Security-Policy is skipped in debug mode, matching the Swagger docs availability', function () {
    config(['app.debug' => true]);

    $response = $this->get('/');

    expect($response->headers->has('Content-Security-Policy'))->toBeFalse();
});

test('HSTS is only sent over a secure connection', function () {
    $response = $this->get('/');

    expect($response->headers->has('Strict-Transport-Security'))->toBeFalse();

    $response = $this->get('https://localhost/');

    $response->assertHeader('Strict-Transport-Security');
});

test('the page\'s own inline script carries the nonce the policy allows, and the nonce changes on every page', function () {
    config(['app.debug' => false]);
    $this->withoutVite();

    $nonces = collect([1, 2])->map(function () {
        $response = $this->get('/login')->assertOk();
        preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $policy);
        preg_match('/<script nonce="([^"]+)"/', $response->getContent(), $page);

        expect($policy[1] ?? null)->not->toBeEmpty()->toBe($page[1] ?? null);

        return $policy[1];
    });

    expect($nonces[0])->not->toBe($nonces[1]);
});

test('the policy lets Google\'s reCAPTCHA checkbox load only once a reCAPTCHA key is saved', function () {
    config(['app.debug' => false, 'services.recaptcha.site_key' => null]);
    $without = (string) $this->get('/login')->headers->get('Content-Security-Policy');

    config(['services.recaptcha.site_key' => 'site-key']);
    $with = (string) $this->get('/login')->headers->get('Content-Security-Policy');

    expect($without)->not->toContain('google')
        ->and($with)->toContain('https://www.google.com/recaptcha/')->toContain('https://www.gstatic.com/recaptcha/')
        ->toContain("frame-src 'self' https://www.google.com/recaptcha/")
        ->toContain("connect-src 'self' https://www.google.com/recaptcha/");
});
