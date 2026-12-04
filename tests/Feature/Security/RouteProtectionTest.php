<?php

namespace Tests\Feature\Security;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * A new API route must be protected like the others, or be listed here as
 * public on purpose (security review, Phase 8a).
 */
class RouteProtectionTest extends TestCase
{
    /** Reachable without signing in. */
    private const PUBLIC = [
        'api/v1/status',
        'api/v1/health',
        // The Terms, the DPA and the privacy policy (Phase 8c).
        'api/v1/legal',
        'api/v1/legal/{document}',
        // Freemius' webhooks (B2): the signature over the body is the proof.
        'api/v1/freemius/webhook',
    ];

    /** Signed in, but before the email address is verified. */
    private const UNVERIFIED = [
        'api/v1/me',
    ];

    /**
     * @return list<Route>
     */
    private function apiRoutes(): array
    {
        return array_values(array_filter(
            Router::getRoutes()->getRoutes(),
            // Fortify's auth endpoints and session helpers have their own rules (config/fortify.php).
            fn (Route $route) => str_starts_with($route->uri(), 'api/v1/') && ! str_starts_with($route->uri(), 'api/v1/auth/'),
        ));
    }

    /** The operator's admin (Phase 8c): its own guard instead of a practice. */
    private function isAdminRoute(Route $route): bool
    {
        return str_starts_with($route->uri(), 'api/v1/admin/');
    }

    public function test_every_practice_route_needs_a_verified_member_of_the_workspace(): void
    {
        foreach ($this->apiRoutes() as $route) {
            $middleware = $route->gatherMiddleware();

            if (in_array($route->uri(), self::PUBLIC, true)) {
                $this->assertNotContains('auth:sanctum', $middleware, $route->uri());

                continue;
            }

            $this->assertContains('auth:sanctum', $middleware, "{$route->uri()} must require sign-in");

            if ($this->isAdminRoute($route)) {
                continue;
            }

            // `/me` alone lets an account without a practice through: the admin's.
            $this->assertContains($route->uri() === 'api/v1/me' ? 'workspace:optional' : 'workspace', $middleware, "{$route->uri()} must resolve the workspace");

            if (! in_array($route->uri(), self::UNVERIFIED, true)) {
                $this->assertContains('verified', $middleware, "{$route->uri()} must require a verified email");
            }
        }
    }

    public function test_every_admin_route_needs_the_admin_and_never_a_practice(): void
    {
        $admin = array_filter($this->apiRoutes(), fn (Route $route) => $this->isAdminRoute($route));
        $this->assertNotEmpty($admin);

        foreach ($admin as $route) {
            $middleware = $route->gatherMiddleware();
            $name = $route->uri().' '.implode('|', $route->methods());

            $this->assertContains('admin', $middleware, "{$name} must require the admin");
            $this->assertContains('verified', $middleware, $name);
            $this->assertEmpty(array_filter($middleware, fn ($entry) => is_string($entry) && str_starts_with($entry, 'workspace')), "{$name} must not resolve a practice");

            // Changing an astrologer's account asks for the password again.
            if (str_contains($route->uri(), '/astrologers/{user}/') && ! in_array('GET', $route->methods(), true)) {
                $this->assertNotEmpty(array_filter($middleware, fn ($entry) => is_string($entry) && str_starts_with($entry, 'password.confirm')), "{$name} must confirm the password");
            }
        }
    }

    /** Open while the practice is scheduled for deletion (Phase 8b): the closing screen needs them. */
    private const OPEN_WHILE_CLOSING = [
        'api/v1/me',
        'api/v1/reference-data',
        'api/v1/workspace GET|HEAD',
        // The operator's announcements: closing one is the person's own.
        'api/v1/announcements GET|HEAD',
        'api/v1/announcements/{announcement}/dismissal POST',
        'api/v1/workspace/exports GET|HEAD',
        'api/v1/workspace/exports POST',
        'api/v1/workspace/exports/{export}/download GET|HEAD',
        'api/v1/workspace/deletion POST',
        'api/v1/workspace/deletion DELETE',
        // Plan & billing (docs/spec/07, B2): a read-only practice, or one the sweep scheduled for
        // deletion, is kept by paying — so paying is never closed.
        'api/v1/subscription GET|HEAD',
        'api/v1/subscription/checkout GET|HEAD',
        'api/v1/subscription/purchases POST',
        'api/v1/subscription/claims POST',
        'api/v1/subscription/sync POST',
        'api/v1/subscription/portal POST',
        'api/v1/subscription/payments/{payment}/invoice GET|HEAD',
    ];

    public function test_a_practice_scheduled_for_deletion_is_closed_everywhere_else(): void
    {
        foreach ($this->apiRoutes() as $route) {
            if (in_array($route->uri(), self::PUBLIC, true) || $this->isAdminRoute($route)) {
                continue;
            }

            $name = $route->uri().' '.implode('|', $route->methods());
            $open = in_array($route->uri(), self::OPEN_WHILE_CLOSING, true) || in_array($name, self::OPEN_WHILE_CLOSING, true);

            $this->assertSame(! $open, in_array('practice.active', $route->gatherMiddleware(), true), $name);
        }
    }

    /**
     * Writable while the practice is read-only (docs/spec/07): the person's own settings,
     * the bell and the Feedback button change the person, not the practice. Their own
     * account (Fortify), the export and the deletion sit outside the group.
     */
    private const WRITABLE_WHEN_READ_ONLY = [
        'api/v1/feedback POST',
        // A client's request to be erased (GDPR) does not wait for a plan.
        'api/v1/clients/{client} DELETE',
        'api/v1/notification-preferences PUT',
        'api/v1/notification-preferences/test POST',
        'api/v1/notifications/read-all POST',
        'api/v1/notifications/{notification}/read POST',
    ];

    /**
     * A read-only practice (the trial or plan over) is closed for changes exactly where a
     * closing one is closed altogether — so what a closing practice keeps (seeing who you
     * are, export, leaving) a read-only one keeps too — except the listed personal routes.
     */
    public function test_a_read_only_practice_refuses_changes_on_the_same_routes_but_the_persons_own(): void
    {
        $exempt = [];

        foreach ($this->apiRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            $name = $route->uri().' '.implode('|', $route->methods());

            $this->assertSame(in_array('practice.active', $middleware, true), in_array('practice.writable', $middleware, true), $name);

            // withoutMiddleware() keeps the name in gatherMiddleware(); the router leaves it out.
            if (in_array('practice.writable', $route->excludedMiddleware(), true)) {
                $this->assertNotContains('GET', $route->methods(), "{$name}: a read passes anyway");
                $exempt[] = $name;
            }
        }

        $this->assertEqualsCanonicalizing(self::WRITABLE_WHEN_READ_ONLY, $exempt);
    }

    /**
     * Freemius' webhooks (B2) arrive without a session and are not about a practice the
     * request could name; they have their own limit on top of the general one.
     */
    public function test_the_freemius_webhook_needs_no_session_and_has_its_own_limit(): void
    {
        $route = collect($this->apiRoutes())->first(fn (Route $route) => $route->uri() === 'api/v1/freemius/webhook');
        $this->assertNotNull($route);
        $middleware = $route->gatherMiddleware();

        $this->assertSame(['POST'], $route->methods());
        $this->assertContains('throttle:120,1', $middleware);
        $this->assertEmpty(array_filter($middleware, fn ($entry) => is_string($entry)
            && (str_starts_with($entry, 'auth') || str_starts_with($entry, 'workspace') || str_starts_with($entry, 'practice.'))));
    }

    public function test_every_api_route_counts_against_the_general_limit(): void
    {
        $this->assertContains('throttle:api', $this->app['router']->getMiddlewareGroups()['api']);

        foreach ($this->apiRoutes() as $route) {
            $this->assertContains('api', $route->gatherMiddleware(), $route->uri());
        }
    }

    public function test_the_engine_routes_and_only_they_have_the_engine_limit(): void
    {
        $limited = [];

        foreach ($this->apiRoutes() as $route) {
            if (in_array('throttle:engine', $route->gatherMiddleware(), true)) {
                $limited[] = $route->uri().' '.implode('|', $route->methods());
            }
        }

        $this->assertEqualsCanonicalizing([
            'api/v1/dashboard GET|HEAD',
            'api/v1/clients/{client}/chart GET|HEAD',
            'api/v1/clients/{client}/transits GET|HEAD',
            'api/v1/clients/{client}/synastry GET|HEAD',
            'api/v1/related-people/{relatedPerson}/chart GET|HEAD',
            'api/v1/related-people/{relatedPerson}/transits GET|HEAD',
            'api/v1/sky GET|HEAD',
            'api/v1/consultations/{consultation}/chart POST',
            // The same charts as PDFs (Professional).
            'api/v1/clients/{client}/chart/pdf GET|HEAD',
            'api/v1/clients/{client}/transits/pdf GET|HEAD',
            'api/v1/clients/{client}/synastry/pdf GET|HEAD',
            'api/v1/related-people/{relatedPerson}/chart/pdf GET|HEAD',
            'api/v1/related-people/{relatedPerson}/transits/pdf GET|HEAD',
        ], $limited);
    }

    /** The client portal (Phase 9a) without signing in: its session, invitations and signing in. */
    private const PORTAL_PUBLIC = [
        'api/portal/v1/session',
        'api/portal/v1/invitations/preview',
        'api/portal/v1/invitations/accept',
        'api/portal/v1/sign-in',
        'api/portal/v1/sign-in/link',
        'api/portal/v1/sign-in/code',
        // The practice's public booking page (docs/spec/12, "Javna stranica za zakazivanje").
        'api/portal/v1/book/{slug}',
        'api/portal/v1/book/{slug}/slots',
        'api/portal/v1/book/{slug}/requests',
        'api/portal/v1/booking-requests/preview',
        'api/portal/v1/booking-requests/confirm',
        // A signed link instead of a session (the logo before a practice is open).
        'api/portal/v1/practices/{workspace}/logo',
    ];

    /** Signed in to the portal, without a practice open: the account itself. */
    private const PORTAL_ACCOUNT = [
        'api/portal/v1/sign-out',
        'api/portal/v1/practice',
        'api/portal/v1/sessions',
        // Web push on this device (Phase 9c).
        'api/portal/v1/push',
        'api/portal/v1/push/subscriptions',
        'api/portal/v1/push/test',
    ];

    /** The client PWA's own files (Phase 9c): no data, no session, no cookie — only read. */
    private const PORTAL_PWA_FILES = ['sw.js', 'manifest.webmanifest', 'offline'];

    public function test_every_portal_route_lives_on_the_portal_host_with_its_own_session(): void
    {
        $portal = array_filter(Router::getRoutes()->getRoutes(), fn (Route $route) => $route->getDomain() === config('portal.domain'));
        $this->assertNotEmpty($portal);

        foreach ($portal as $route) {
            $middleware = $route->gatherMiddleware();
            $name = $route->uri().' '.implode('|', $route->methods());

            if (in_array($route->uri(), self::PORTAL_PWA_FILES, true)) {
                $this->assertSame(['GET', 'HEAD'], $route->methods(), $name);
                $this->assertSame([], $middleware, "{$name} must start no session");

                continue;
            }

            $this->assertContains('portal', $middleware, $name);
            $this->assertNotContains('web', $middleware, $name);
            $this->assertNotContains('api', $middleware, $name);
            $this->assertEmpty(array_filter($middleware, fn ($entry) => is_string($entry)
                && (str_starts_with($entry, 'auth') || str_starts_with($entry, 'workspace'))), "{$name} must not use the application's guard");

            if (! str_starts_with($route->uri(), 'api/portal/v1/')) {
                continue;
            }

            if (in_array($route->uri(), self::PORTAL_PUBLIC, true)) {
                $this->assertNotContains('portal.auth', $middleware, $name);

                continue;
            }

            $this->assertContains('portal.auth', $middleware, "{$name} must require signing in to the portal");
            $this->assertContains('throttle:portal', $middleware, $name);
            $this->assertSame(! in_array($route->uri(), self::PORTAL_ACCOUNT, true), in_array('portal.access', $middleware, true), "{$name} must open a practice");
        }

        // Nothing of the portal is reachable outside its host.
        foreach (Router::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/portal/')) {
                $this->assertSame(config('portal.domain'), $route->getDomain(), $route->uri());
            }
        }
    }
}
