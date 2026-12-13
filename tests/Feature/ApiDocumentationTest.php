<?php

use Symfony\Component\Yaml\Yaml;

test('the swagger UI page loads', function () {
    $this->get('/api/documentation')
        ->assertOk()
        ->assertSee('swagger-ui', false);
});

test('the openapi spec is served as valid yaml describing the actual api', function () {
    $response = $this->get('/api/documentation/openapi.yaml');

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/yaml');

    $spec = Yaml::parse($response->getContent());

    expect($spec['openapi'])->toBe('3.0.3');
    expect($spec['paths'])->toHaveKey('/auth/login');
    expect($spec['paths'])->toHaveKey('/admin/users');
    expect($spec['paths'])->toHaveKey('/admin/ip-allowlist');
    expect($spec['components']['schemas'])->toHaveKey('User');
});
