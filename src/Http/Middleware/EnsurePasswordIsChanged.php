<?php

namespace MajidShafik\FilamentPasswordPolicy\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Filament\Livewire\Notifications;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Mechanisms\ComponentRegistry;
use MajidShafik\FilamentPasswordPolicy\Pages\ForcePasswordChangePage;
use MajidShafik\FilamentPasswordPolicy\Pages\TwoFactorSetupPage;
use MajidShafik\FilamentPasswordPolicy\PasswordPolicyPlugin;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class EnsurePasswordIsChanged
{
    public function __construct(
        protected PasswordPolicyService $passwordPolicy,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $guardName = $this->resolveGuardName();
        $guard = Auth::guard($guardName);

        if (! $guard->check()) {
            return $next($request);
        }

        $user = $guard->user();
        if (! $user instanceof Authenticatable) {
            return $next($request);
        }

        if ($this->shouldTerminateSessionByWatermark($request, $user)) {
            $guard->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Session expired due to password change.',
                ], 401);
            }

            return redirect()->to($this->resolveLoginUrl());
        }

        if ($this->passwordPolicy->shouldForcePasswordChange($user, $request)) {
            $forcePageClass = $this->resolveForceChangePageClass();
            $panelId = $this->resolvePanelId();
            $forceUrl = $this->resolvePageUrl(
                $forcePageClass,
                $panelId,
                (string) config('filament-password-policy.force_change.slug', 'force-password-change'),
            );

            return $this->enforceRequiredPage(
                $request,
                $next,
                $forcePageClass,
                $panelId,
                $forceUrl,
                [
                    'message' => __('filament-password-policy::password-policy.force_change.api_blocked'),
                    'must_change_password' => true,
                ],
            );
        }

        if ($this->passwordPolicy->shouldForceTwoFactorSetup($user, $request)) {
            $setupPageClass = $this->resolveTwoFactorSetupPageClass();
            $panelId = $this->resolvePanelId();
            $setupUrl = $this->resolvePageUrl(
                $setupPageClass,
                $panelId,
                (string) config('filament-password-policy.two_factor.setup_slug', 'two-factor-setup'),
            );

            return $this->enforceRequiredPage(
                $request,
                $next,
                $setupPageClass,
                $panelId,
                $setupUrl,
                [
                    'message' => __('filament-password-policy::password-policy.two_factor.api_blocked'),
                    'two_factor_setup_required' => true,
                ],
            );
        }

        return $next($request);
    }

    /**
     * @param  class-string  $pageClass
     * @param  array<string, mixed>  $apiPayload
     */
    protected function enforceRequiredPage(
        Request $request,
        Closure $next,
        string $pageClass,
        ?string $panelId,
        string $targetUrl,
        array $apiPayload,
    ): Response {
        $targetPath = trim((string) (parse_url($targetUrl, PHP_URL_PATH) ?: ''), '/');

        if ($this->isAllowedRoute($request, $targetPath, $pageClass, $panelId)) {
            return $next($request);
        }

        if ($this->isLivewireUpdateRequest($request)) {
            if ($this->isAllowedLivewireUpdate($request, $pageClass)) {
                return $next($request);
            }

            return response()->json($apiPayload, 403);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json($apiPayload, 403);
        }

        if ($request->isMethod('get') && $request->hasSession()) {
            $intendedKey = (string) config('filament-password-policy.force_change.intended_session_key', 'filament_password_policy.intended_url');
            if (! $request->session()->has($intendedKey)) {
                $uri = $request->getRequestUri();
                if (is_string($uri) && str_starts_with($uri, '/') && ! str_starts_with($uri, '//')) {
                    $request->session()->put($intendedKey, $uri);
                }
            }
        }

        return redirect()->to($targetUrl);
    }

    protected function shouldTerminateSessionByWatermark(Request $request, Authenticatable $user): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        $prefix = (string) config('filament-password-policy.sessions.force_logout_cache_prefix', 'filament_password_policy:force_logout_at:');
        $storeName = config('filament-password-policy.cache.store');
        $cache = is_string($storeName) && $storeName !== '' ? Cache::store($storeName) : Cache::store();
        $logoutAt = $cache->get($prefix.$user->getAuthIdentifier());

        if (! $logoutAt) {
            return false;
        }

        $loginAtKey = (string) config('filament-password-policy.sessions.session_login_at_key', 'filament_password_policy.login_at');
        $loginAt = (int) $request->session()->get($loginAtKey, 0);

        return $loginAt < (int) $logoutAt;
    }

    protected function isAllowedRoute(
        Request $request,
        string $forcePath,
        ?string $forcePageClass = null,
        ?string $panelId = null,
    ): bool {
        if ($this->matchesForceChangePage($request, $forcePath, $forcePageClass, $panelId)) {
            return true;
        }

        $exceptRoutes = (array) config('filament-password-policy.force_change.except_routes', []);
        if ($exceptRoutes !== [] && $request->routeIs(...$exceptRoutes)) {
            return true;
        }

        $exceptPaths = (array) config('filament-password-policy.force_change.except_paths', []);
        if ($exceptPaths !== [] && $request->is(...$exceptPaths)) {
            return true;
        }

        if ($request->isMethod('get') && ($request->routeIs('livewire.*') || str_contains($request->path(), 'livewire'))) {
            return true;
        }

        return false;
    }

    protected function matchesForceChangePage(
        Request $request,
        string $forcePath,
        ?string $forcePageClass,
        ?string $panelId,
    ): bool {
        $route = $request->route();

        if ($forcePageClass !== null) {
            if ($route !== null && $route->getControllerClass() === $forcePageClass) {
                return true;
            }

            try {
                if (method_exists($forcePageClass, 'getRouteName')) {
                    $panel = $panelId !== null ? Filament::getPanel($panelId) : Filament::getCurrentOrDefaultPanel();
                    $routeName = $forcePageClass::getRouteName($panel);

                    if (is_string($routeName) && $routeName !== '' && $request->routeIs($routeName)) {
                        return true;
                    }
                }
            } catch (Throwable) {
            }
        }

        $candidateForcePaths = array_filter([$forcePath], static fn (string $p): bool => $p !== '');

        $prefixesToStrip = array_values(array_unique(array_filter([
            trim($request->getBaseUrl(), '/'),
            trim($request->getBasePath(), '/'),
            trim((string) (parse_url((string) config('app.url'), PHP_URL_PATH) ?: ''), '/'),
        ], static fn (string $p): bool => $p !== '')));

        foreach ($prefixesToStrip as $prefix) {
            if ($forcePath === $prefix) {
                continue;
            }

            if (str_starts_with($forcePath, $prefix.'/')) {
                $stripped = trim(substr($forcePath, strlen($prefix)), '/');
                if ($stripped !== '') {
                    $candidateForcePaths[] = $stripped;
                }
            }
        }

        $candidateForcePaths = array_values(array_unique($candidateForcePaths));

        $requestPath = trim($request->path(), '/');
        $requestUriPath = trim((string) (parse_url($request->getRequestUri(), PHP_URL_PATH) ?: ''), '/');

        return in_array($requestPath, $candidateForcePaths, true)
            || ($requestUriPath !== '' && in_array($requestUriPath, $candidateForcePaths, true));
    }

    protected function isLivewireUpdateRequest(Request $request): bool
    {
        return $request->hasHeader('X-Livewire') || $request->routeIs('*livewire.update');
    }

    protected function isAllowedLivewireUpdate(Request $request, string $targetPageClass): bool
    {
        $components = $request->input('components');
        if (! is_array($components) || $components === []) {
            return false;
        }

        $allowedClasses = array_values(array_unique([
            $targetPageClass,
            ForcePasswordChangePage::class,
            TwoFactorSetupPage::class,
            Notifications::class,
        ]));

        $allowedNames = array_values(array_filter([
            ...$allowedClasses,
            ...array_map(fn (string $class): ?string => $this->normalizeLivewireComponentName($class), $allowedClasses),
            'filament-language-switch',
            ...(array) config('filament-password-policy.force_change.allowed_livewire_components', []),
        ]));

        foreach ($components as $component) {
            $snapshotRaw = $component['snapshot'] ?? null;
            $snapshot = is_string($snapshotRaw) ? json_decode($snapshotRaw, true) : $snapshotRaw;
            $name = is_array($snapshot) ? ($snapshot['memo']['name'] ?? null) : null;

            if (! is_string($name) || $name === '') {
                return false;
            }

            $normalized = $this->normalizeLivewireComponentName($name);
            $resolvedClass = $this->resolveLivewireComponentClass($name);

            $isAllowed = in_array($name, $allowedNames, true)
                || ($normalized !== null && in_array($normalized, $allowedNames, true))
                || ($resolvedClass !== null && in_array($resolvedClass, $allowedClasses, true));

            if (! $isAllowed) {
                return false;
            }
        }

        return true;
    }

    protected function normalizeLivewireComponentName(string $nameOrClass): ?string
    {
        try {
            if (app()->bound('livewire.finder')) {
                return app('livewire.finder')->normalizeName($nameOrClass);
            }

            if (app()->bound(ComponentRegistry::class)) {
                return app(ComponentRegistry::class)->getName($nameOrClass);
            }
        } catch (Throwable) {
        }

        return null;
    }

    protected function resolveLivewireComponentClass(string $name): ?string
    {
        try {
            if (app()->bound('livewire.finder')) {
                return app('livewire.finder')->resolveClassComponentClassName($name);
            }

            if (app()->bound(ComponentRegistry::class)) {
                return app(ComponentRegistry::class)->getClass($name);
            }
        } catch (Throwable) {
        }

        return null;
    }

    protected function resolveGuardName(): string
    {
        try {
            $panelGuard = Filament::getCurrentPanel()?->getAuthGuard();
            if (is_string($panelGuard) && $panelGuard !== '') {
                return $panelGuard;
            }
        } catch (Throwable) {
        }

        $configured = config('filament-password-policy.guard');

        return is_string($configured) && $configured !== ''
            ? $configured
            : (string) config('auth.defaults.guard', 'web');
    }

    protected function resolvePanelId(): ?string
    {
        try {
            return Filament::getCurrentPanel()?->getId() ?? Filament::getDefaultPanel()?->getId();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return class-string
     */
    protected function resolveForceChangePageClass(): string
    {
        try {
            $panel = Filament::getCurrentPanel();
            if ($panel !== null && $panel->hasPlugin(PasswordPolicyPlugin::ID)) {
                $plugin = $panel->getPlugin(PasswordPolicyPlugin::ID);
                if ($plugin instanceof PasswordPolicyPlugin) {
                    return $plugin->getForcePasswordChangePage();
                }
            }
        } catch (Throwable) {
        }

        return ForcePasswordChangePage::class;
    }

    /**
     * @return class-string
     */
    protected function resolveTwoFactorSetupPageClass(): string
    {
        try {
            $panel = Filament::getCurrentPanel();
            if ($panel !== null && $panel->hasPlugin(PasswordPolicyPlugin::ID)) {
                $plugin = $panel->getPlugin(PasswordPolicyPlugin::ID);
                if ($plugin instanceof PasswordPolicyPlugin) {
                    return $plugin->getTwoFactorSetupPage();
                }
            }
        } catch (Throwable) {
        }

        return TwoFactorSetupPage::class;
    }

    protected function resolvePageUrl(string $pageClass, ?string $panelId, string $defaultSlug): string
    {
        try {
            if (method_exists($pageClass, 'getUrl')) {
                return $pageClass::getUrl(panel: $panelId);
            }
        } catch (Throwable) {
        }

        $slug = trim($defaultSlug, '/');

        return url('/'.($panelId ? trim($panelId, '/').'/' : '').$slug);
    }

    protected function resolveLoginUrl(): string
    {
        try {
            return Filament::getLoginUrl() ?? '/login';
        } catch (Throwable) {
            return '/login';
        }
    }
}
