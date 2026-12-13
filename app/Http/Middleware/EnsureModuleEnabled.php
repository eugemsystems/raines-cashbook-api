<?php

namespace App\Http\Middleware;

use App\Services\ModuleManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `module:billing` — 404s the route while that module is switched off, so a
 * module's endpoints look like they don't exist rather than being merely
 * forbidden.
 */
class EnsureModuleEnabled
{
    public function __construct(private readonly ModuleManager $modules) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless($this->modules->isEnabled($module), 404);

        return $next($request);
    }
}
