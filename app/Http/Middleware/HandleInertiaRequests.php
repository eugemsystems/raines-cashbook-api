<?php

namespace App\Http\Middleware;

use App\Http\Resources\Api\V1\UserResource;
use App\Services\ImpersonationService;
use App\Services\ModuleManager;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $settings = app(SettingsService::class);
        $publicSettings = $settings->publicSettings();
        $impersonation = app(ImpersonationService::class);

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // ->resolve() (a plain array), not the bare Resource — Inertia's
            // prop resolver treats a JsonResource as Responsable and calls
            // ->toResponse() on it, which re-wraps it in another 'data' key
            // on top of the one already below, leaving auth.user.name undefined.
            'auth' => [
                'user' => $request->user() ? (new UserResource($request->user()))->resolve() : null,
                // The original admin, while impersonating (Section 6.5) — lets
                // the banner render reliably on every page, not just wherever
                // impersonation started.
                'impersonator' => $impersonation->impersonator($request),
                'impersonationMode' => $impersonation->mode($request)?->value,
            ],
            // Enabled module keys — lets the frontend hide a disabled module's
            // navigation without a round-trip.
            'modules' => app(ModuleManager::class)->enabledKeys(),
            // System-wide DataTable defaults (Settings → Tables).
            'tableDefaults' => $settings->tableDefaults(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'logoUrl' => $publicSettings['logo_url'],
            'logoUrlDark' => $publicSettings['logo_dark_url'],
            'faviconUrl' => $publicSettings['favicon_url'],
            'recaptchaSiteKey' => $publicSettings['recaptcha_site_key'],
            'defaultLayout' => $settings->defaultLayoutForUser($request->user()),
            // routes/docs.php only registers the Swagger UI route itself
            // when this is true, so the System settings page can safely
            // link to it without showing a dead link in production.
            'apiDocsEnabled' => config('app.debug'),
        ];
    }
}
