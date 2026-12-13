<?php

use App\Rules\Recaptcha;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

function validateRecaptcha(mixed $token): Illuminate\Contracts\Validation\Validator
{
    return Validator::make(['recaptcha_token' => $token], [
        'recaptcha_token' => [new Recaptcha],
    ]);
}

test('validation passes when reCAPTCHA is not configured', function () {
    config(['services.recaptcha.secret_key' => null]);

    expect(validateRecaptcha(null)->passes())->toBeTrue();
});

test('a blank token fails when reCAPTCHA is configured', function () {
    config(['services.recaptcha.secret_key' => 'test-secret']);

    expect(validateRecaptcha(null)->fails())->toBeTrue();
});

test('a valid token passes verification', function () {
    config(['services.recaptcha.secret_key' => 'test-secret']);
    Http::fake([
        'https://www.google.com/recaptcha/api/siteverify' => Http::response(['success' => true]),
    ]);

    expect(validateRecaptcha('good-token')->passes())->toBeTrue();
});

test('an invalid token fails verification', function () {
    config(['services.recaptcha.secret_key' => 'test-secret']);
    Http::fake([
        'https://www.google.com/recaptcha/api/siteverify' => Http::response(['success' => false]),
    ]);

    expect(validateRecaptcha('bad-token')->fails())->toBeTrue();
});

test('it sends the configured secret and the token to google', function () {
    config(['services.recaptcha.secret_key' => 'test-secret']);
    Http::fake([
        'https://www.google.com/recaptcha/api/siteverify' => Http::response(['success' => true]),
    ]);

    validateRecaptcha('the-token')->validate();

    Http::assertSent(fn ($request) => $request['secret'] === 'test-secret' && $request['response'] === 'the-token');
});
