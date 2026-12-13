<?php

namespace App\Services\Docs;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route as Router;
use Symfony\Component\Yaml\Yaml;

/**
 * Builds the OpenAPI paths for the SaaS endpoints (businesses, billing, reports, imports, coach, support, content,
 * admin console) straight from the route table, so the spec can never lag behind the routes. Each operation carries
 * its auth, the permission/capability middleware, the module that owns it and its rate limit. Request and response
 * bodies are described in docs/FRONTEND-HANDOFF.md and the phase notes; this file is the machine-readable index
 * (paths, methods, path parameters, access rules) for generating a typed client.
 * Routes already described in the hand-written resources/openapi/openapi.yaml are left to that file.
 */
class OpenApiGenerator
{
    public const FILE = 'openapi/saas.yaml';

    /** @return array{paths: array<string, array<string, array<string, mixed>>>, tags: list<array{name: string}>} */
    public function build(): array
    {
        $existing = $this->existing();
        $paths = [];
        $tags = [];

        foreach (Router::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();

            if (! str_starts_with($uri, 'api/v1/') || ! str_contains((string) ($route->getActionName()), 'Controllers\\Api\\V1\\')) {
                continue;
            }

            $path = '/'.substr($uri, strlen('api/v1/'));

            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                $method = strtolower($method);

                if (isset($existing[$path][$method]) || isset($existing[$this->normalise($path)][$method])) {
                    continue;
                }

                $tag = $this->tag($path);
                $tags[$tag] = true;
                $paths[$path][$method] = $this->operation($route, $path, $tag);
            }
        }

        ksort($paths);
        ksort($tags);

        return ['paths' => $paths, 'tags' => array_map(fn (string $t): array => ['name' => $t], array_keys($tags))];
    }

    public function render(): string
    {
        return Yaml::dump(['openapi' => '3.0.3', 'info' => ['title' => 'SaaS API (generated from routes)', 'version' => '1.0'], 'x-generated' => 'php artisan docs:openapi'] + $this->build(), 8, 2, Yaml::DUMP_OBJECT_AS_MAP | Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE);
    }

    /** The hand-written spec with the generated paths added (what Swagger UI shows). */
    public function merged(): string
    {
        $base = Yaml::parse(File::get(resource_path('openapi/openapi.yaml')));
        $extra = $this->build();
        $paths = (array) ($base['paths'] ?? []);

        foreach ($extra['paths'] as $path => $ops) {
            $paths[$path] = ((array) ($paths[$path] ?? [])) + $ops; // per method, so a path the hand-written file only half covers is completed
        }

        $base['paths'] = $paths;
        $base['tags'] = array_merge($base['tags'] ?? [], $extra['tags']);

        return Yaml::dump($base, 10, 2, Yaml::DUMP_OBJECT_AS_MAP | Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE);
    }

    /** @return array<string, array<string, mixed>> */
    private function existing(): array
    {
        $spec = Yaml::parse(File::get(resource_path('openapi/openapi.yaml')));
        $out = [];

        foreach ((array) ($spec['paths'] ?? []) as $path => $ops) {
            $out[$this->normalise((string) $path)] = (array) $ops;
        }

        return $out;
    }

    /** Parameter names differ between the hand-written spec and Laravel; compare shapes only. */
    private function normalise(string $path): string
    {
        return (string) preg_replace('/\{[^}]+\}/', '{}', $path);
    }

    private function tag(string $path): string
    {
        $segments = array_values(array_filter(explode('/', $path), fn (string $s): bool => $s !== '' && ! str_starts_with($s, '{')));

        if (($segments[0] ?? '') === 'admin') {
            return 'admin-'.($segments[1] ?? 'console');
        }

        return $segments[0] === 'businesses' ? ($segments[1] ?? 'businesses') : $segments[0];
    }

    /** @return array<string, mixed> */
    private function operation(Route $route, string $path, string $tag): array
    {
        $middleware = array_map('strval', $route->gatherMiddleware());
        $named = fn (string $prefix): array => array_values(array_map(fn (string $m): string => substr($m, strlen($prefix)), array_filter($middleware, fn (string $m): bool => str_starts_with($m, $prefix))));
        $authed = array_filter($middleware, fn (string $m): bool => str_starts_with($m, 'auth'));
        $action = $route->getActionMethod();
        $params = [];

        preg_match_all('/\{([^}]+)\}/', $path, $m);

        foreach ($m[1] as $name) {
            $params[] = ['name' => $name, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']];
        }

        $responses = ['200' => ['description' => 'Success']];
        $authed !== [] && $responses['401'] = ['description' => 'Not signed in'];
        ($named('can:') !== [] || $named('business.can:') !== []) && $responses['403'] = ['description' => 'Not permitted'];
        in_array('business.member', $middleware, true) && $responses['404'] = ['description' => 'Not found, or not a member of the business'];
        in_array($route->methods()[0], ['POST', 'PUT', 'PATCH'], true) && $responses['422'] = ['description' => 'Validation error'];

        $op = [
            'tags' => [$tag],
            'operationId' => (string) ($route->getName() ?: strtolower($route->methods()[0]).'_'.preg_replace('/\W+/', '_', $path)),
            'summary' => ucfirst((string) preg_replace('/(?<!^)[A-Z]/', ' $0', $action)).' ('.class_basename($route->getControllerClass() ?? 'closure').')',
            'security' => $authed === [] ? [] : [['sanctumSession' => []], ['bearerAuth' => []]],
            'responses' => $responses,
        ];

        $params !== [] && $op['parameters'] = $params;
        $module = $named('module:');
        $module !== [] && $op['x-module'] = $module[0];
        $permissions = [...$named('can:'), ...$named('business.can:')];
        $permissions !== [] && $op['x-permissions'] = $permissions;
        $throttle = $named('throttle:');
        $throttle !== [] && $op['x-throttle'] = $throttle[0];

        return $op;
    }
}
