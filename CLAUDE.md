# AstroLabe — working notes for coding agents

Practice-management SaaS for professional astrologers. Laravel 13 API + Vue 3 SPA on MariaDB.
The specification in `docs/spec` (Serbian) is the source of truth; read the relevant document
before starting a phase. The user communicates in Serbian.

**Start every session with `docs/STATUS.md`**: what is done, decisions, open items, the next phase.

## Must-follow rules

- Never name a table `sessions` for business data — Laravel owns it. The entity is `Consultation`.
- Every tenant table has `workspace_id`; never trust `workspace_id` from the request.
- Chart calculations are a cache (`chart_calculations`); `client_birth_details` is the source of truth.
- All ephemeris access goes through the `EphemerisEngine` contract; tests use `FakeEngine`.
- Never mention Astrodienst or the Swiss Ephemeris authors in the app, docs or marketing
  (license contract clause 9). The label "Swiss Ephemeris" is allowed.
- The repository is public during development: never commit `.env`, keys or real client data.
- No user-facing text is hardcoded — use i18n keys (`resources/js/i18n/locales/*.json`, `lang/`).
- Colours come from the tokens in `resources/css/tokens.css` via Tailwind utilities
  (`bg-surface`, `text-ink-2`, `text-brand` …), never raw hex values in components.
- Lay pages out for a laptop first (docs/spec/06): about 1366 × 650 px visible in the browser,
  checked also at 1280 × 600 and 1536 × 750; a desktop is the less common case. Height is
  the limit — what the page is for should start in the first screen. Phone and tablet keep
  working as before. A form is never wider than `max-w-4xl` (896px), or the client form's
  1200px with its side column; it never spans the page (the user).
- Font sizes are in rem, never px (components.css and `text-[…rem]` in templates): the root
  steps up on a wide screen (106.25 % from 1600px, 112.5 % from 1920px, 118.75 % from 2400px,
  app.css), so type grows on a desktop and a laptop keeps 14px. The sidebar is 14.5rem and
  grows with it; `.content` is at most 1800px. The client portal keeps its own px sizes.
- Every `.btn` gets an icon: `<AppIcon name="…" />` before the words (after them only for
  `next` / `continue`), with a name from `resources/js/lib/icons.js` — pick the meaning that
  is already there ("save", "delete", "addAppointment" …) before adding a new one; a new Lucide
  icon is imported there and nowhere else. A button with only an icon keeps its `aria-label`.
  `tests/js/icons.test.js` fails on a `.btn` without an icon or an unknown name.
- Every button also gets a tooltip: `v-tip="t('tips.<its label key>')"` (global directive from
  `resources/js/lib/tooltip.js`; texts under `tips` in `i18n/locales/en.json` and, for the
  portal, `portal/locales/en.json`). The tip says what happens, not the label again ("Add a new
  consultation for this client"). No `title` on buttons — it would show a second tooltip.
  `tests/js/tooltips.test.js` fails on a button without `v-tip` or a tip key with no text.
- The buttons that end a form or a confirmation sit in `<div class="form-actions">`: the one that
  walks away (Cancel, "Keep it", "Keep the request") comes **first** in the markup with
  `form-cancel` and lands far left; everything else goes right, the main action last. A cancel
  `<button>` is `type="button"`. "Cancel appointment" / "Cancel the deletion" are actions, not
  this. `tests/js/forms.test.js` checks the known walk-away labels.
- Every button that deletes or removes stored data is red: `btn-danger` for the record on screen
  (a consultation, a related person, a service, a client), `btn-ghost … text-danger` for a row in
  a list (a note, a task, a file, a payment). Deleting the record on screen is not in the page
  header: it sits at the end of the page (client: "Manage client", related person: "Manage person"
  card; consultation: a card under its form on the Details tab) with one line on what it removes. The consultation saves only from under its form. `forms.test.js` checks the icons `delete` and
  `unlink`.
- A section that folds away is `<AppAccordion>` (`#title` slot + content): a `<details
  class="accordion">` with the arrow on the right and the brand tint when open; it slides open
  and shut with a Web Animation of the content's height (CSS `::details-content` did not slide
  shut in Chromium), not at all with reduced motion.
- Page tabs are `<nav class="tabs">` with RouterLinks on `?tab=` (`aria-current="page"`), as on the
  client profile and a consultation (Details · Chart · Notes · Files & links · Follow-ups ·
  Billing). The router keeps the scroll position when only `?tab=` changes.

## Multi-tenancy

- Tenant models use the `BelongsToWorkspace` trait: a global `WorkspaceScope` filters by the
  current workspace and new records are stamped with it. The scope fails closed — with no
  current workspace a query returns nothing (or only shared rows, e.g. built-in methods).
- The current workspace lives in `App\Support\Tenancy\CurrentWorkspace`, set by the
  `workspace` middleware (`ResolveCurrentWorkspace`). Jobs and commands must use
  `CurrentWorkspace::run($workspace, fn () => ...)`.
- `workspace` middleware runs before `SubstituteBindings` (bootstrap/app.php), so route model
  binding already sees the scope and another workspace's id yields 404.
- Every new tenant resource gets isolation tests like `tests/Feature/Workspaces/TenantIsolationTest.php`.

## Auth

- Laravel Fortify provides the endpoints (no views) under `/api/v1/auth`; the SPA renders
  every screen. Email links point at SPA routes (`AppServiceProvider`).
- SPA auth is the Sanctum cookie session; `auth:sanctum` + `verified` + `workspace` protect
  practice data. Session-based helper routes live in `routes/web.php` under the same prefix.
- Mail goes to `storage/logs/laravel.log` locally (`MAIL_MAILER=log`).
- Registration is open (`REGISTRATION_MODE=open`, the default since the closed beta was dropped on
  13 Nov 2026); a working invitation for the same address is still used up, any other is ignored.
  With `REGISTRATION_MODE=invite` (a server not open to the public yet) `CreateNewUser` needs a
  valid `RegistrationInvitation` for the same address and uses it up under `lockForUpdate`.
  Invitations come from `php artisan invitations:send` or the admin; only the token's hash is
  stored. A test of invite-only behaviour sets the mode itself. One IP address makes at most
  `REGISTRATION_PER_IP_HOUR` accounts an hour (refused forms do not count).
- Subscriptions (B1, 2 Dec 2026; rules and what was built in `docs/spec/07-sales-and-billing.md`):
  registration starts a 14-day trial (`CreateWorkspace`). The columns live on `workspaces` (`plan`,
  `subscription_status`, the dates, `subscription_notices`) and are read through
  `$workspace->subscription()` (`App\Support\Subscription\Subscription`) — the status applies the dates,
  so never compare `subscription_status` by hand; in SQL use `Workspace::scopeNotReadOnly()` /
  `scopePortalOpen()`. Refuse with `SubscriptionRefusal::*` (403 + `code`). The trial's daily
  calculations are counted by `CalculationMeter::charge()`, called in `ChartService::natal()` (cache
  miss), `TransitService::days()` and `SkyCalendar::calendar()` right before the engine; the dashboard
  calls `exempt()`. The meter is scoped, so a test making several counted requests calls
  `$this->app->forgetScopedInstances()` between them. `practice.writable` makes the practice group
  read-only after the trial or plan; a route the person (not the practice) owns opts out with
  `withoutMiddleware('practice.writable')` and is pinned in `RouteProtectionTest::WRITABLE_WHEN_READ_ONLY`.
  `UserFactory::withWorkspace()` gives tests a paid Professional practice; `onTrial()` a trial one.
  `subscriptions:sweep` (hourly) stores expiry, sends the trial/deletion emails once and schedules the
  deletion after 90 read-only days (`SchedulePracticeDeletion`).
- Freemius (B2; `docs/spec/07`, "Stanje posle B2"): no SDK — `App\Support\Freemius\FreemiusApi` (Laravel
  `Http`, Bearer `FREEMIUS_API_KEY`, product scope) and the CDN checkout script. `FreemiusSync::license()`
  is the ONLY writer of the subscription columns from Freemius: it re-fetches the license (+ subscription,
  payments) and maps it (active / cancelled / past_due with our 14-day grace / expired). Never trust
  browser data or webhook payloads for access — always re-fetch. Webhook `POST /api/v1/freemius/webhook`
  checks `x-signature` (HMAC-SHA256 of the raw body, secret key), dedupes on the event id
  (`freemius_events`) and queues `ProcessFreemiusEvent`. Buyers are matched by email (Freemius has no
  passthrough field); website purchases are claimed via the signed redirect (`FreemiusSignature`).
  Sandbox = a checkout token from the secret key, only with `FREEMIUS_SANDBOX=true`; there are no
  sandbox keys. Tests use made-up keys (`phpunit.xml` blanks `FREEMIUS_*`) and
  `Http::preventStrayRequests()`. Locally PHP reaches the API only with Avast's HTTPS scanning off.
- Two-factor sign-in is Fortify's TOTP (`confirm` + `confirmPassword`). The SPA gets
  `two_factor: true` from login and then posts the code to `/auth/two-factor-challenge`; Fortify
  takes each code once, so a test that signs in twice in one window uses the next code.
- The `sessions` table is read by `user_id` (Settings → Security, "sign out other devices",
  admin suspension). The client portal therefore has its own guard, cookie and session table
  (`portal_sessions`) on its own host — see "Client portal" below.

## Client portal (Phase 9a)

- Plan and decisions: `docs/spec/12-client-portal-and-pwa.md`. The same app on its own host
  (`PORTAL_DOMAIN`, `config/portal.php`; locally `dev.lcl.portal.astrolabe.online`, or
  `php artisan serve` on localhost with `PORTAL_DOMAIN=localhost`). Email links start with `PORTAL_URL`.
- `PortalServiceProvider` registers the portal's routes (`routes/portal.php`, bound to the host) before
  the app's route files, so the app's SPA catch-all never answers there; `RejectOnPortalHost` (prepended
  to `web` and `api`) makes every app, Fortify and Sanctum route 404 on the portal host.
- The `portal` middleware group starts the portal's own session (`PortalSessionManager`: cookie
  `astrolabe_portal_session`, table `portal_sessions`, 30 days, host-only cookie) and CSRF cookie
  (`PreventPortalRequestForgery`). The `portal` guard (`portal-session` driver, `PortalUser`) fires no auth
  events — `SecurityEventSubscriber` would file them as an astrologer's.
- Use `portal.auth` (`AuthenticatePortal`), never `auth:portal`: `auth:` would make `portal` the default
  guard, and then `auth()->id()` — `created_by` columns, `Audit::record()` — would return a portal
  account's id. In portal code read the person with `Auth::guard('portal')`, and audit with
  `Audit::portal()` (`audit_logs.portal_user_id`).
- `portal.access` (`ResolvePortalAccess`) picks the open practice from the person's usable links
  (`PortalAccess::usable()`: active, client not archived, practice not closing), checked on every
  request, and sets the tenant scope plus `PortalContext` (link, client, practice). Every portal query
  starts from `PortalContext::client()`; nothing in a request names a practice or client.
- `PortalAccess` is a tenant model; the portal side reads a person's links with `acrossPractices()`
  (always together with the portal account). Invitation and sign-in tokens are stored as hashes (the code
  as an HMAC with the app key), single-use, short-lived; email links carry the token after `#` and the SPA
  posts it (mail scanners open links). Asking for a sign-in answers the same for any address (`Timebox`).
- The portal SPA is its own Vite entry (`resources/js/portal/main.js`, `resources/css/portal.css`) with its
  own router, i18n file (`resources/js/portal/locales/en.json`) and session store; it may import shared
  components and pure libs, never the application's pages or stores. The practice's colour becomes the
  `--brand*` tokens through `lib/brand.js` (contrast-checked), its logo comes through a signed link
  (`PracticeLogo::portalUrl`); SVG logos are cleaned by `SvgSanitizer`.
- Tests: `tests/Concerns/InteractsWithPortal` — `portal()` sends one request as a browser would (only the
  portal cookie, guards and session stores rebuilt), `portalUserFor()`, `signInToPortal()`. Portal sessions
  use the database driver in tests (phpunit.xml). A new table holding a client's portal data belongs in
  `DeleteClient`, `DeletePractice`, `Retention` and `PracticeExport`.

## Public booking page (4. 12. 2026)

- `portal…/book/<slug>` (`PublicBookingController`, routes without `portal.auth`): runs inside the practice with
  `CurrentWorkspace::run()` resolved per call — never inject `CurrentWorkspace` into a controller's constructor
  (route-cached controllers keep the first request's instance). `PublicBooking::practice()` decides whether the
  page is open (portal open, booking on, `public_page`, an astrologer); otherwise 404.
- Asking stores only a `PublicBookingRequest` and emails a link + code (`PublicBookingConfirmation`: never the
  name or message typed). `ConfirmPublicBooking` makes the account, a `lead` client with active access (or uses
  the person's existing access) and books through `BookAppointment` with `BookingSource::Public` (always
  `requested`); a 409 rolls everything back and the link still works.

## Portal booking (Phase 9b)

- Plan, decisions and what was built: `docs/spec/12-client-portal-and-pwa.md` ("Zakazivanje (9b)",
  "Stanje posle 9b"). Bookings go to the practice's owner (`BookingPolicy::astrologer()`) until teams;
  members may keep their own hours, unused by the portal for now. Booking is closed while the policy is
  off, the practice has no active owner, or the owner is suspended (403 `booking_disabled`).
- Free times come from `App\Support\Booking`. `Intervals`, `WeeklyHours` and `SlotSearch` are pure — no
  database, no clock — and tested on made-up weeks (`tests/Unit/Booking/SlotSearchTest.php`); keep them
  that way. Free = (working hours − time off) + extra time − appointments (every status but cancelled,
  requests included) with the buffers (at least `after` + `before` between two appointments); the start
  grid begins at each stretch of working time and the whole appointment must fit. `BookingAvailability`
  reads the rows inside the tenant scope and asks `SlotSearch`; `BookingAvailability::for()` is null
  without an owner.
- Working hours are wall-clock `start_time` / `end_time` in the rule's own zone ("24:00" ends a day at
  midnight), so 9–17 stays 9–17 across a clock change; exceptions are UTC with their zone and `all_day`.
  Never store the week in UTC.
- Booking, moving, cancelling, confirming and declining go through `App\Actions\Booking` only. Lock the
  astrologer's `workspace_user` row first (`BookAppointment::lockAstrologer` — the lock the calendar and
  the availability endpoints take too), then check `BookingAvailability::isFree()` again. The portal never
  allows an overlap; there is no `allow_overlap` there. A refused step throws `BookingConflict`, which
  renders itself: 409 `slot_taken` (with a fresh `slots` list), `too_many_open`, `change_too_late`,
  `not_changeable`, `not_requested`; 403 `booking_disabled`. Never tell the client why a time is not free.
- `requested` (`AppointmentStatus::isOpen()` / `openValues()`) holds time like `scheduled` and is answered
  only by `ConfirmAppointment` / `DeclineAppointment` (409 `not_requested` on anything else): the calendar's
  PATCH refuses a status change on it, `/cancel` refuses it, and no consultation is recorded from it. A
  declined request is cancelled with `declined_at`; its `cancellation_reason` is written for the client.
- With `requires_confirmation`, the client's move of a `scheduled` appointment is a move request
  (docs/spec/12, 18 Nov 2026): `RescheduleAppointment` writes `proposed_starts_at` / `proposed_ends_at`
  and leaves the time; the proposal holds time in `BookingAvailability::busy()` for everyone but that
  appointment. Only `ConfirmMove` (overlap check like the calendar, `allow_overlap`) and `DeclineMove`
  answer it (409 `no_move_request`, `move_passed`). `Appointment::booted` drops the proposal whenever
  the time changes or the status stops being scheduled — never clear it by hand elsewhere.
- Practice-side cancelling and moving (`CancelAppointment`, `SaveAppointment`) lock the appointment row and
  check its status again — the client may change the same appointment at the same moment. An edit of
  notes or place must not send the appointment's time.
- Appointment changes dispatch `App\Events\Appointments\*` (`ShouldDispatchAfterCommit`; who acted is an
  `AppointmentActor`, practice moves and cancels carry `notifyClient`). Two listeners send the mail:
  `NotifyClientOfAppointmentChange` (`Client*` notifications) and `NotifyAstrologerOfPortalBooking`
  (`PortalBookingNotice`). Dispatch the event from the action; never send booking mail from a controller.
- Every notification an astrologer may turn off is a kind in `NotificationPreferences::KINDS` with its
  channels (`mail`, `app`); its `via()` asks `notificationPreferences()->via(KIND)` and it has
  `toInApp()` (an `InAppMessage`: ids, UTC times, counts — never names or messages). A new one gets a
  row in `lib/inAppNotifications.js`, words under `settings.notifications.kinds` and `bell.*`. Account
  and security email (verify, reset, invitations, `AccountNotice`) always goes and is not a kind.
- A client's notice about an appointment is a kind in `ClientNotificationPreferences::KINDS` (the name
  of its push, `ClientAppointmentEmail::preference()`), with `mail` and `push`; `via()` goes through
  `ClientChannels::for($user, $kind)`. Push wanted without a live device comes by email; a notice off on
  both comes not at all. The invitation and the sign-in codes always go by email.
- Notification texts are the operator's to word (Admin → Notifications, `message_texts`): every text
  of an email or a push goes through `__()` with a key `NotificationCatalog::wordable()` accepts, never a
  literal string; a new notification gets a sample in `NotificationCatalog::samples()` and a label in
  `admin.notification_texts.messages`. Mail views live in `resources/views/vendor/{notifications,mail}`;
  an email's frame comes from `MailLook` (`forAstrologer`, `forClient`), never set by hand.
- Client email goes only to the portal account of a usable link (`ClientRecipient::access()` —
  `PortalAccess::usable()`), checked again in `shouldSend()`; a client without the portal gets nothing.
  It names the practice (`Workspace::portalName()`), shows times in the client's zone
  (`portal_users.timezone`, else the practice's) with the zone written out, links to
  `config('portal.url').'/appointments'`, and never carries notes, `client_note` or the practice's own
  cancellation reason. Astrologer email never names the client or quotes their message, and waits for
  quiet hours.
- Portal resources (`PortalAppointmentResource`, `PortalServiceResource`) never expose `notes`,
  `client_note`, the practice's cancellation reason or money beyond the informational service price.
  Read the policy and the astrologer once per request through `App\Support\Portal\PortalBooking` — a list
  must not ask per row (`PortalOverviewTest` counts queries). Look ids up among the client's own
  (`AppointmentController::forClient($context)`, `PortalBooking::services()`), never by model binding;
  anything else is 404 whatever the body says.
- The portal's booking POSTs (book, reschedule, cancel) carry `idempotent` — `EnsureIdempotency` keys them
  per portal account, apart from the app's keys — and `throttle:portal-booking`. `starts_at` is ISO 8601
  with a zone; a time without one is refused. A client may hold at most
  `config('portal.booking.max_open_per_client')` open appointments ahead (`PORTAL_BOOKING_MAX_OPEN`).
- `availability_rules`, `availability_exceptions` and `booking_policies` are in `DeletePractice` and
  `PracticeExport` (`availability.json`, `booking_policy` in `practice.json`); the new appointment columns
  (`portal_user_id`, `client_note`, `cancelled_by`, `declined_at`) travel with the appointment. A new
  booking table belongs in both. Policy changes audit as `practice_settings_changed` with `booking.*`
  field names; working hours are personal and not audited.
- Tests: `tests/Feature/Portal/BookingFixtures` (policy, working week, exceptions, `starts()`,
  `portalWithKey()`) and `tests/Feature/Notifications/BooksInThePortal` (practice, hours, a portal client in
  New York, booking through the actions). Cover DST with the astrologer and the client in different zones.
  When several agents run PHPUnit at once, each uses its own test database (`DB_DATABASE=…`); never run
  two suites in parallel on one database.

## Client PWA and web push (Phase 9c)

- Plan, decisions and what was built: `docs/spec/12-client-portal-and-pwa.md` ("PWA za klijente (9c)",
  "Stanje posle 9c"). The PWA's own files come from `routes/portal-pwa.php` on the portal host, outside the
  `portal` group — no session, no cookie (`RouteProtectionTest` knows the three paths): `/sw.js`
  (`PwaController` serves `resources/js/portal/service-worker.js` with `self.__PORTAL_SW__ = {version,
  precache}` in front; the version follows the Vite manifest and the source), `/manifest.webmanifest` and
  `/offline`. Never put a static `sw.js` or manifest in `public/`.
- The service worker keeps only `/build/*` files and `/offline`. Pages always come from the network (the
  offline page only when there is none) and the API is never intercepted; nothing about a client goes into
  Cache Storage, localStorage or IndexedDB (UI flags only: theme, install hint). Keep the worker a plain
  script without imports; `tests/js/portal-sw.test.js` runs it against a fake service-worker global.
- A new worker waits until the SPA's "Reload" (`resources/js/portal/pwa/serviceWorker.js`, `UpdateBanner`)
  posts `SKIP_WAITING`; the page reloads once on `controllerchange`. The worker is registered only in a
  production build on a secure origin (`localhost` counts).
- Web push is opt-in per device (Portal → Profile → Notifications). A `portal_push_subscriptions` row belongs
  to the portal account and to the portal session it was made in (`PortalPushSubscription::live()`):
  sign-out, "Sign out everywhere", expiry (`data:prune`), revoking without another active link and deleting
  the account remove it. The endpoint and keys never go back to the SPA — devices are matched by
  `endpoint_hash`.
- Client notices pick their channels in `ClientAppointmentEmail::via()` → `ClientChannels::for()` (the
  account's `notification_channel`: email, push or both; push only with a live device, otherwise email).
  `toPortalPush()` is generic — what happened and when on the client's clock, never the practice, the
  service, notes or messages; a new client notice needs its `push()`. `PortalPushChannel` sends the email
  itself when no device took the push and the client chose push alone.
- Sending goes through `PortalPush` (off unless both VAPID keys are set; endpoints only HTTPS on the push
  services in `portal.push.endpoint_hosts`, plain DNS hosts — the server never posts to a made-up address)
  and the `PushSender` contract: `WebPushSender` (`minishlink/web-push`) in the app, `FakePushSender` in
  tests (`InteractsWithPortal::fakePush()`, `pushDevice()`). 404 / 410 deletes the row; logs and the audit
  log never hold an endpoint. `php artisan portal:push-keys` prints a VAPID pair.
- Locally on Windows, PHP cannot make EC keys unless `OPENSSL_CONF` points at
  `C:/wamp64/bin/php/php8.3.29/extras/ssl/openssl.cnf` (the push-keys command, real sending; three tests
  skip without it). phpunit.xml empties the VAPID keys, so only `fakePush()` turns push on in tests.

## SPA shell

- `App.vue` picks the layout with `layoutOf(route.meta)` (`resources/js/lib/layout.js`):
  `auth`, `bare` (no layout — the page draws its own header) or `app`. Don't look the
  component up with `??`: `bare` maps to `null`.
- Routes live in `resources/js/router/routes.js` (no browser globals) so tests can resolve them
  with `createMemoryHistory()`; `router/index.js` only creates the browser router and guard.
- The AstroLabe mark is `BrandMark.vue` (colours from the `--logo-*` tokens — the product's,
  not the workspace's `--brand`); it is generated by the website repo's `logos.mjs`.
- Icons (18 Nov 2026) are Lucide (`@lucide/vue`, ISC) through `AppIcon.vue` and the registry
  `lib/icons.js` (one name per meaning). `AppIcon` renders `class="icon"` (1em, stroke 1.75,
  `aria-hidden`); sizes come from the holder in `components.css` (`.btn` 15 px, `.btn-sm` 14 px,
  `.nav a .ico` 16 px, `.menu`, `.subnav`, `.editor-toolbar`, `.menu-btn`) and `portal.css`
  (`.portal-nav` — icon above the label as five tabs below 560 px). Navigation items keep the
  icon name in data (`icon: 'calendar'`, `sectionIcons`). No icon on choices that are not
  actions: segmented switches, tabs, text links, calendar events, portal time slots.
- Settings: the section menu sticks under the top bar (`md:sticky md:top-[72px]`), and every
  settings form ends with its Save in `.form-actions-sticky` inside the card body; the orbs
  card puts "Restore defaults" on the left (`tests/js/settings-laptop.test.js`).

## Security and operations (Phase 8a)

- The audit log (`audit_logs`, `App\Support\Audit\Audit::record()`) is separate from the client
  timeline and only ever appended. Record who, what, when — never values or content: field names,
  filter names, counts. Auth events arrive through `SecurityEventSubscriber`; deletions through the
  models listed in `AppServiceProvider::auditCriticalOperations()` (add new deletable practice data
  there); exports, downloads and practice settings where they happen. A new event is a new case in
  `App\Enums\AuditEvent` plus a label in `admin.events` (a test checks every case has one). Only the
  operator's admin reads the log; astrologers do not (Phase 8c).
- Every API route counts against `throttle:api`. A route that may start the ephemeris engine also
  gets `throttle:engine`; `RouteProtectionTest` lists them and checks that every API route needs
  sign-in, the workspace and a verified email unless it is on its public list.
- `SecurityHeaders` (global) sets the CSP with a per-response nonce for the page; an inline
  `<script>` must carry `nonce="{{ Vite::cspNonce() }}"`. No `eval`, no external scripts, fonts or
  images — add a host to the policy deliberately or not at all. CORS is off (`config/cors.php`).
- Uploaded images lose their metadata in `StoreAttachment` (`ImageMetadata`, no re-encoding);
  size and checksum describe the stored file.
- CI audits production dependencies: `composer audit --no-dev` and `node scripts/npm-audit.mjs`
  (`npm audit --omit=dev`, high/critical fail). An advisory with no fix that cannot reach the
  browser or the server may go into the script's `ACCEPTED` list — only with the user's OK, a
  reason and a last day (it fails again after that day). The list is empty since 4 Dec 2026
  (picomatch GHSA-fc5q-39xc-vjpf, accepted from 18 Nov, got its fix). On the Composer side,
  `config.policy.advisories.ignore-id` in composer.json holds two old Laravel advisories whose
  version ranges on Packagist are malformed and match every version (user's OK, 10 Dec 2026;
  the reasons are in composer.json).
- Tests that `travelTo()` a fixed date must not let the wall clock in: a value Laravel computes
  from the test clock (cookie expiry, session age) compared with `time()` breaks the test a month
  later. `InteractsWithPortal` checks the portal cookie's expiry on the test clock for that reason.
- `GET /api/v1/health` answers yes/no per part (200/503); `health:check` runs every five minutes and
  `OperatorAlerts` emails `OPERATOR_EMAIL` about failures and reported exceptions — at most hourly,
  sent at once (not queued), and never with an exception's message (it can quote client data).

## Operator's admin (Phase 8c)

- The admin is a separate account (`users.is_admin`), made only by `admin:create`, never a member of
  a practice; `is_admin` is never mass-assignable. `/api/v1/admin/*` uses `auth:sanctum` + `verified`
  + `admin` (`EnsureAdmin`: the flag, two-factor sign-in on, 30 idle minutes) and never `workspace`;
  the strict `workspace` middleware refuses the admin everywhere else, `/me` alone uses
  `workspace:optional`. `RouteProtectionTest` checks both sides.
- The admin sees metadata only — accounts, counts, sizes, dates (`App\Support\Admin\Astrologers`) —
  never client names, birth data, notes, files or amounts. A failed job shows its class and the
  exception's class, never the message or payload. Every admin read is `AuditEvent::AdminViewed`
  (screen and filter names), every action its own event; account-help actions need
  `password.confirm` and a reason, and email the astrologer (`AccountNotice`).
- Suspension (`users.suspended_at`) stops sign-in in `RejectSuspendedAccount` (Fortify pipeline, after
  the password is right) and every request in `ResolveCurrentWorkspace`; suspending deletes the
  person's sessions and cycles the remember token.
- Feedback from the app (`POST /feedback`) keeps the screen as a pattern (`Feedback::pagePattern`, no ids
  or query) and goes with its author's account; the operator's email never carries the message.
- The SPA uses the same `AppLayout` with the admin's own menu (`shell-admin`); the router guard keeps
  admins on `meta.admin` routes (only `admin.security` until 2FA is on) and astrologers off them.
- Announcements (`announcements`, `announcement_dismissals`): the operator's banner for every
  astrologer, plain text (https addresses become links, `lib/announcements.js` `linkParts`, never
  v-html), from `starts_at` to `ends_at` (open-ended without). The form sends the operator's wall
  clock with `timezone`. `AnnouncementBanners` in `AppLayout` reads `GET /announcements` on mount,
  every 5 minutes and when the tab returns; closing is per person on every device and stays
  closed after a change. Both routes are the person's own, so they stay open while the practice is
  read-only or closing. The audit log keeps id, tone and dates, never the words.
- Deletions & exports (`GET /admin/data-requests`): practices scheduled for deletion (owner or
  sweep), read-only practices with the day the sweep schedules theirs, and the exports still kept —
  names, dates, states and sizes, never paths or contents. Earlier ones are in the audit log.

## Legal documents (Phase 8c)

- Terms of Service, the Data Processing Agreement and the Privacy Policy are one Markdown file each,
  `resources/legal/<document>.md`, with a short header (`title`, `updated` = date of the last change);
  `App\Support\Legal\LegalDocuments`. **A change is made in the file itself, with a new `updated` date —
  nobody is notified and nothing is accepted again** (user, 2 Dec 2026; there is no lawyer review, the texts
  are final). Changing a price still needs the 30 days' notice the Terms promise, and a new sub-processor
  the DPA's 30 days by email (GDPR Art. 28) — both by hand. `docs/legal-review.md` keeps the open questions.
- Registration needs `accept_terms` and the dates of the texts the page showed (`legal`); `AcceptLegalDocuments`
  writes `legal_acceptances` (that date as `version`, time, IP, browser) and the audit event. A text that
  changed while the form was open is refused, never accepted unread. Admins accept nothing. Test users
  accept the current texts in `UserFactory::configure()`. `/me` sends only `user.legal.accepted`.
- People read them on the **website** (since 2 Dec 2026): `astrolabepractice.com/legal/<document>/` (theme
  `inc/legal.php` in the `astrolabe-website` repo) shows the HTML this app serves from the public
  `GET /api/v1/legal/{document}` (raw HTML stripped), cached 10 minutes with a last good copy. Every link in the
  app goes there through `legalUrl()` (`resources/js/lib/legal.js`, the site from `<meta name="astrolabe-site">`
  = `config('astrolabe.site_url')`, env `SITE_URL`) or `LegalDocuments::url()`; the app's old `/legal/{document}`
  redirects there (`legal.website`, and the SPA's `LegalRedirectPage`). The source of truth stays here.
- The provider is an individual (Davor Kikindjanin, Ive Lole Ribara 15, Melenci, Serbia;
  hello@astrolabepractice.com), not a company; no EU representative (user's decision). Never name the
  ephemeris library's owner or authors in the texts (a test checks).

## Performance (Phase 8c)

- `Model::preventLazyLoading()` is on: a relation loaded row by row is an exception locally and in tests,
  and a log line in production. Eager-load what a list shows; load only the columns a list needs from a
  table with big text columns (consultations, notes).
- `QueryCountTest` asserts the main screens ask the same number of queries for 6 and for 16 clients; add a
  new list screen there. Sums over many rows belong in SQL (`Ledger::outstanding`), not in PHP.
- `php artisan perf:seed [--fresh]` builds a local practice with 2,000 clients (`perf.owner@example.com`);
  `php artisan perf:measure [--only=…] [--queries]` times the main requests on it. Both refuse production.
- The MariaDB session runs on UTC (`DB_TIMEZONE`, default `+00:00`); never rely on the server's zone.

## Data lifecycle (Phase 8b)

- Retention lives in `config/astrolabe.php` (`retention`, `exports`, `backup`) and is applied nightly by
  `data:prune` (`App\Support\Retention\Retention`): trashed rows go for good after `deleted_days`,
  files from the disk first. A new soft-deletable table with files or charts needs its step there.
  Clients are never trashed — archive is a status, `DeleteClient` is immediate and for good.
- `DeleteClient` and `DeletePractice` delete with plain queries, children first, and write one audit
  entry with counts (never names); file deletion happens after the transaction commits. A new table
  holding client data must be added to both — and to `PracticeExport` — or it survives an erasure.
- A deleted client's payments stay anonymised (`client_id` null, no purpose, reference or notes):
  they count in the ledger and the CSV, can be removed but not edited (`PaymentPolicy::update`).
- A practice with `workspaces.deletes_at` set is closed: `practice.active` (`EnsurePracticeIsActive`)
  wraps every practice route; `RouteProtectionTest::OPEN_WHILE_CLOSING` lists the few left open.
  Scheduled emails skip such practices. The SPA follows `workspace.deletion` (router guard, `closing` meta)
  and the 403 code `practice_pending_deletion` (`setPracticeClosedHandler`).
- The practice export (`BuildPracticeExport` → `PracticeExport`) reads with queries by workspace id,
  so birth data comes out exactly as entered; the "ready" email holds a signed web link
  (`practice-exports.link`) that still needs the owner signed in.
- Backups: `backup:run` / `backup:restore [--verify]` (`App\Support\Backup`): `mariadb-dump` through a
  temporary option file (never a password on the command line), then gzip + libsodium secretstream with
  `BACKUP_KEY`. Commands without a signed-in person audit with `Audit::system()`. Tests fake the tools
  with `Process::fake()`; the real round trip runs only where the MariaDB tools are installed.

## Clients

- The client list keeps one low row per client (about 52px) for a laptop: the birth place under
  the date, the default method and the first tag with "+N" for the rest (a `v-tip` names them,
  an `sr-only` span reads them all), and a capped client cell whose name and e-mail end in "…",
  so the table needs no sideways scroll at 1280px (`tests/js/clients-list.test.js`).
- The client form has Practice as a 320px side column from 1024px (`lg:row-span-2`, kept last
  in the markup so the tab order stays Person, Birth data, Practice), and its Cancel / Save bar
  is `.form-actions-sticky`: it stays at the bottom of the window until the form's end is in
  view. Use that class on other long forms rather than a new bar (`tests/js/client-form.test.js`).
- The profile's Overview opens with `.stat-strip.stat-strip-4` (consultations, received,
  outstanding, last activity; notes and files keep their counts on the tabs), and its side
  column leads with private notes and open tasks (`tests/js/client-profile.test.js`).
- The profile's chart tab uses `NatalChart` with `split`: from 1024px the wheel card is a sticky
  left column (`.chart-side`, wheel sized to the window height) and the birth data (`#lead`
  slot), notices, tables and engine note stand on the right. A related person's chart tab is the
  same (`tests/js/natal-chart-laptop.test.js`).
- Every natal and transit wheel has an "enlarge" icon button in its corner that opens
  `ChartZoomDialog`: the wheel as large as the window allows, the legend in a corner, all the
  chart's tables in `#side`, each a `<section>` with an `<h3>` (beside the wheel on a wide
  screen, where only they scroll and each heading sticks; below it on a narrow one), an optional
  `subtitle` (the transits' moment, the synastry pair; plain text, not the figures font) and
  "Full screen" on the stage inside the dialog. A natal chart's is `NatalChartZoom`.
- The profile's Transits tab (and a related person's) uses `TransitsPanel` with `split`: from
  1280px the wheel card is the left column (`.wheel-column`), as tall as the tables; its head
  scrolls away and `.wheel-stick` keeps the wheel and legend under the top bar, while the contacts
  (`TransitContactsTable`, applying / separating under the orb) and the planets stand in a right
  column of up to 36rem. Below 1280px that column would leave the wheel too small, so the wheel
  stands above the tables (`tests/js/transits-laptop.test.js`).
- The Synastry tab uses the same `.wheel-column` / `.wheel-stick` from 1280px, its tables in a
  column of up to 32rem. The person select in the card head is `min-w-0` (at most 16rem), so the
  view switch and PDF stay on its row (`tests/js/synastry-laptop.test.js`).
- A related person's page has the client profile's tabs (Overview, Birth data & chart,
  Transits): the Overview's side column (340px) holds the contact and "Manage person". Its form,
  for a new person, has the Relationship card as a 320px side column and the sticky Cancel /
  Save bar, as the client form (`tests/js/related-person-laptop.test.js`).
- The consultations list (`ConsultationsTable`, also the client's Consultations tab) keeps a
  consultation in two lines (the title; duration · service · topics) and its first method with
  "+N", so it needs no sideways scroll at 1280px. A consultation's Details tab is `max-w-4xl`,
  deleting under it, with the sticky Cancel / Save bar (Cancel to the client's Consultations
  tab, or to all consultations); the attached chart has a Chart tab of its own (`NatalChart`
  `split`, `ConsultationChartCard` in `#lead`). Notes and Follow-ups are the list with a 380px
  form beside it, as on the client (`tests/js/consultations-laptop.test.js`).
- While a wheel is calculated again (another house system, another transit moment), say so with
  `<WheelBusy>` inside the `.wheel-wrap` (given `is-busy`): a pill over the dimmed wheel and an
  always-present `role="status"`. Never put the status in a card head, where it makes the head
  wrap (`tests/js/wheel-busy.test.js`). Tooltips inside a modal
  `<dialog>` or a full-screen element move into it (`lib/tooltip.js`); otherwise they would show
  behind the top layer.

## Birth data

- Birth places come from the local GeoNames copy (`places`, `place_names`) through the
  `App\Astrology\Contracts\Geocoder` contract. Never call an external geocoder directly.
- A chosen place is copied into `client_birth_details` and frozen: re-sending the same
  `place_id` must not re-resolve it (`SaveBirthDetails`). Hand-entered locations are `manual`.
- Birth date/time are stored as entered (local), never converted to UTC in the database.
- Clients and related people keep birth data in two tables of the same shape
  (`client_birth_details`, `related_person_birth_details`), both models extending
  `App\Models\BirthDetails`. Put birth logic there, and keep `BirthDetails::FIELDS` complete:
  converting a related person into a client copies exactly those columns.

## Charts

- `App\Astrology\Contracts\EphemerisEngine` is the only way to an ephemeris: `SwissEphemerisEngine`
  (swetest process, array arguments, never user input) or `FakeEngine` (tests; `EPHEMERIS_ENGINE=fake`
  in phpunit.xml). `ChartService` builds the request and caches results in `chart_calculations`.
- Accuracy tests against NASA JPL Horizons (`tests/fixtures/ephemeris`) must stay green; they skip
  where swetest is not installed. CI builds a Linux `swetest` with `scripts/build-swetest.sh` (pinned
  commit; the source URL is the `SWISSEPH_SOURCE` secret — it names the author, licence clause 9, so it
  never goes into the repo) and runs them, then `php artisan ephemeris:benchmark`.
- Longitudes are shown truncated to whole minutes (never rounded into the next sign).
- A consultation's chart snapshot is a `chart_calculation_id`; calculations are never overwritten,
  so never delete a calculation a consultation points to.
- Houses and angles come from the same swetest call (`-house<lon>,<lat>,<code>`, format `-fPpls`).
  Inside the polar circles swetest replaces Placidus/Koch with Porphyry and prints
  `error: House method … failed, Porphyry calculated instead`; the adapter tolerates exactly that
  line and records both `requested_system` and `system`. Any other error or warning still fails.
- The engine's `fingerprint()` (version + data-file checksums) is part of `input_hash`. The real
  engine remembers both in the app cache, keyed by the files' size and mtime, so reading a cached
  chart starts no process; never add a per-request `swetest` call just to describe the engine.
- `ChartService::PAYLOAD_VERSION` and the workspace's aspect orbs are part of `input_hash`. Bump
  the version whenever the payload shape changes; `ChartResource` must keep reading older rows
  (consultation snapshots from before Phase 5 have positions only).
- Aspects and houses are calculated on the server (`AspectCalculator`, `AspectSettings`,
  `Houses`); `resources/js/lib/chart.js` is geometry and wording only.
- Pointing at a body or angle of `ChartWheel` (mouse; a tap holds it on touch screens) names it in
  the shared tooltip bubble (`showTooltip` / `hideTooltip` from `lib/tooltip.js`) and keeps its lines
  and the points at their other ends in view — `wheelFocus()` in `lib/chart.js` (pure, tested) decides
  which. GSAP (`gsap`, core only, GSAP's Standard no-charge licence; 11 Dec 2026) tweens the CSS
  variables `--dim` / `--lit` that `.wheel .asp` and `.wheel .body` read, so line weights stay in
  the stylesheet (equal to the PDF's). Stop what runs on an element with `gsap.killTweensOf()` before
  a new tween: `overwrite: 'auto'` let the fade-back of the point just left win. The svg carries its
  name as `aria-label`, never a `<title>` (browsers show it as a tooltip over the whole wheel).
- Tables beside a wheel point with it: the parent keeps one `pointed` ref, hands it to `ChartWheel`
  as `focus` (a point `{ ring, key }` or one line `{ line: { a, b } }` — a contact, `a` outer and `b`
  inner — or `{ line, within: true }` for an aspect of the chart itself — or a house
  `{ ring: 'house', key, from, to }`; lit without a tooltip) and to `PositionsTable` (`ring`),
  `AspectsTable`, `SynastryContactsTable`, `HouseCuspsTable` and the transits table as `pointed`; the
  wheel and the tables report with a `point` event (null when it ends), and `pointShown()` /
  `lineShown()` in `lib/chart.js` decide which rows are marked — a house by longitude (`inHouse()`),
  never by a table's house column, which in synastry is the other person's (`wheelHouses` on
  `PositionsTable` says the column is the wheel's houses: its numbers then point at houses). Mouse
  only. Never pass the wheel a `chart` / `outer` / `contacts` built by a function call in the
  template: a new array at every render reads as a new chart and drops what is pointed — use a
  `computed`.
- `NatalChart` has no one-column mode any more. The appointment detail beside the calendar opens
  the client's chart in `NatalChartZoom`, the natal chart's enlarged view (the same component as
  the wheel's enlarge button, `v-model:pointed` shared with the page). Never put a chart in the
  calendar's side panel: a 380px column has no room for it, and the user found a stuck wheel
  there unusable.
- `HouseAccuracyTest` checks angles and houses against textbook formulas (Meeus); keep reference
  values independent of the engine and never from sources the licence contract forbids naming.

## Transits

- Transits (`TransitService`) are calculated on every request and never stored — not in
  `chart_calculations`, not in the Laravel cache. Only the natal chart underneath is cached.
- Starting `swetest` costs far more than calculating (~210 ms vs ~17 ms on local Windows). Never
  call the engine per day or per client: `EphemerisEngine::series()` returns a daily series in one
  run, and the sky is the same for every client, so a request reuses one series (`TransitService::days`).
- The series runs `SEARCH_DAYS` (365) either side of the moment; its middle entry is the moment.
  Exact dates come from sign changes of the signed distance (`TransitService::exactDates`).
- Transit orbs are their own set (`workspaces.transit_orbs`, `AspectSettings::transitsFromArray`),
  never the natal `aspect_orbs`. Transits touch the ASC and MC only with a known birth time, and
  never the natal Moon when the time is unknown (`TransitService::natalPoints`).
- The UI takes the moment as wall-clock time on the viewer's clock (`at` + `timezone`); links to
  a date go through `transitsRoute()` in `resources/js/lib/transits.js`.

## Sky calendar

- `SkyCalendar` lists what the sky does in a period (aspects between planets to the minute,
  stations, ingresses, new and full moons, retrograde arcs). Calculated on request, never stored.
- Two engine runs per request: hourly positions through the period and daily ones a year either
  side (arcs). Never call the engine per event. `series()` prints one line per moment (`-hor`)
  because swetest stops at 36,525 lines; keep steps under a day in whole minutes (`-s60m`).
- Work on series as lists of numbers per body (`[body => [longitudes, speeds]]`), not objects: a
  year of hours is ~100,000 positions. The search is pure static code (`events()`, `arcs()`),
  tested on made-up skies in `SkyCalendarSearchTest`; keep it that way.
- Crossings use the *signed* separation minus the target, scanned by day and interpolated within
  the hour; a jump from +180° to −180° is not a crossing. An arc needs the same lap *and* both
  planets within 30° of the first pass (the Sun and Mercury never lap).
- Times go out as UTC minutes; the page groups them by day on the viewer's clock
  (`resources/js/lib/sky.js`). Signs follow the workspace's zodiac; aspects do not depend on it.
- The positions come with their `aspects` (`AspectCalculator::between`, the practice's natal orbs)
  for the small sky wheel beside the table: no houses or angles, so 0° Aries sits on the left. The
  aspects stay on the server, as for every chart.
- The page has Events and Positions tabs (`?tab=`). Events is the list, with the retrograde
  passes in a sticky 340px `.sky-side` column from 1024px while aspects show. Positions is laid
  out as a client's chart: the wheel in `.chart-side` with the enlarge button (`ChartZoomDialog`
  with the table), the table on the right. The period and filters are one low row of `h-8!`
  controls with `sr-only` labels (`tests/js/sky-laptop.test.js`).

## Synastry and the composite

- `GET /clients/{id}/synastry?with_person=|with_client=` compares two cached natal charts
  (`SynastryService`, `CompositeChart`) on every request. It never runs the engine itself and
  nothing is stored — no `chart_calculations` row, no cache, no timeline entry.
- Points come from `AspectCalculator::storedPoints()` (shared with transits). Contacts use
  `AspectCalculator::betweenCharts()`: the other person's point first (`a`), the client's second
  (`b`), no `applying`, and angle–angle pairs count. Orbs are the practice's *natal* orbs.
- The composite is pure static code on two payloads, tested on made-up charts in
  `CompositeChartTest`: midpoints on the shorter arc; cusps measured from each chart's first cusp so
  they stay in order; Whole Sign from the composite ASC; Porphyry from the composite angles when
  the two charts used different systems; the MC kept above the composite horizon. Keep it free of
  the database and the engine.
- `ChartWheel` draws another set of positions on its outer ring through `outer` (+ `outerLabel`);
  transits and synastry share it. Angles ride along as bodies `asc` / `mc`, an unknown-time Moon
  carries `range`. Contact lines take `{ a, b, type, orb, from, to }` (transit lines still name
  their points `transit` / `natal`).
- The UI keeps who is compared in the URL (`?tab=synastry&with=person-5&view=composite`); links go
  through `synastryRoute()` in `resources/js/lib/synastry.js`.

## Chart PDF

- `GET …/chart/pdf`, `…/transits/pdf` (clients and related people) and `/clients/{id}/synastry/pdf`
  (`view=synastry|composite`) take the same parameters as the JSON endpoints and build the PDF from
  the same data (`MakesChartPdf` + `ShowsNatalChart` / `ShowsTransits`) — never a calculation of its
  own. Professional only (`PlanFeature::ChartPdf`), refused before the engine runs.
- `App\Support\ChartPdf`: dompdf on one Blade template (`resources/views/pdf/chart.blade.php`). dompdf
  reads CSS 2.1 with tables only — no flex, grid or CSS variables — and runs closed (no remote files,
  PHP or JS; `chroot` to its font folder). Page numbers are written by `page_script` in `render()`
  (`counter(pages)` stays 0).
- The wheel is `ChartWheelSvg`, a PHP port of `ChartWheel.vue` (`Zodiac` ports `lib/zodiac.js` /
  `lib/chart.js`, `spread` included): a change to the wheel or its geometry goes into both. php-svg-lib
  draws it: no `tspan`, no `dominant-baseline` (text is centred by hand), and SVG text needs the full
  font path as its family. DejaVu Sans has every sign, planet, Chiron, ☊ and ℞ but not the minor-aspect
  glyphs, so the PDF writes aspect names.
- Colours are the day theme (`PdfPalette`, copied from `tokens.css`; aspect styles from the `.asp-*`
  rules) and the names come from `lang/en/pdf.php` (copied from `en.json`); `ChartPdfSupportTest` keeps
  all of them equal. The practice's logo goes in as a data URI (`PracticeLogo::dataUri`): SVG always,
  PNG and WebP only where PHP has GD (dompdf reads both through it).
- The SPA downloads through `lib/download.js` (`downloadFile`); `lib/http` reads the JSON of a refusal
  out of a Blob response, so the plan's 403 shows its toast as for any request. `ChartPdfButton` keeps
  its place on a plan without PDFs (lock icon; pressing it leads to Plan & billing).

## Consultations, notes, files, timeline

- `internal_notes`, `client_summary` and `next_steps` are separate fields; lists never return them.
- Formatted text (notes, consultation notes) is sanitized on save with `App\Support\RichText`
  (allowlist). The SPA renders stored HTML only through `RichText.vue`. Never render any other
  user HTML with `v-html`, and never store editor output without `RichText::sanitize()`.
- The client of a consultation or note is set on creation and never changes.
- Deleted (trashed) files stay on disk for the retention period; `data:prune` removes them (Phase 8b).
- Visibility (`private`, `team`, `shared_with_client`): someone else's private note or file must be
  a 404 (`Response::denyAsNotFound()` in the policy, `Gate::authorize` in FormRequests) and must
  be left out of lists and the timeline (`visibleTo($user)` scopes).
- Uploads: `App\Support\Attachments\AllowedFileTypes` decides from the file's content, not its
  name or the browser's type. Files go to the private `attachments` disk under a generated name;
  downloads only through `GET /api/v1/attachments/{id}/download`. Tests use `Storage::fake('attachments')`.
- The timeline reads `activity_events`. Models with one timeline entry use `ProjectsActivity`
  (kept in step on save/delete); changes that exist nowhere else are recorded with `ActivityLog`
  (field names only, never values). `php artisan activity:rebuild` must be able to recreate every
  projected entry — a new projected type needs its model in `RebuildActivity::SUBJECTS`.
- Projections also run outside a request (`activity:rebuild`, factories), where the workspace
  scope returns nothing: read related rows with `withoutGlobalScopes()` inside `activityProjection()`.

## Services and related people

- Money is an integer in the currency's smallest unit plus an ISO 4217 code, sent as
  `{amount, currency}`; `config('astrolabe.currency_decimals')` lists the exceptions to two
  decimals. Never use floats for money, in PHP or in JS (`resources/js/lib/money.js`).
- Service colours are the names in `App\Enums\ServiceColor`, drawn from the `--svc-*` tokens
  (`resources/js/lib/services.js`); never store or render a hex value.
- A service in use (any consultation or appointment, deleted ones too) is deactivated, never
  deleted; the foreign keys restrict deletion as the last guard.
- `ClientRelationship` has exactly one of `related_client_id` / `related_person_id`. A link
  between two clients is one row; seen from `related_client_id` its type is inverted
  (`RelationshipType::inverse()`), and edits from that side send `as_seen_by`.
- Related people exist through their links: removing the last link soft-deletes the person.
- The service form is one `max-w-4xl` card with the sticky Cancel / Save bar under it
  (`tests/js/services-laptop.test.js`).

## Calendar

- Appointments store `starts_at` / `ends_at` in UTC plus the IANA `timezone` they were entered
  in; the API takes local wall-clock time + zone (`SaveAppointment::applyTime`). Test anything
  time-related across a DST change.
- Appointments are never deleted: they are moved (same row, `appointment_rescheduled` on the
  timeline), marked held / no-show, or cancelled with a reason (`CancelAppointment`).
- Overlaps are checked in `SaveAppointment::guardOverlaps` inside the transaction, after locking
  the astrologer's `workspace_user` row. They are refused with 409 (`OverlappingAppointments`)
  unless the request sends `allow_overlap: true` — never silently allowed or silently refused.
  This is the astrologer's calendar only: a portal booking never overlaps (see "Portal booking").
  A `requested` appointment occupies time like a scheduled one, here and in the portal.
- A move (`PATCH`) and `/cancel` take `notify_client` (default true): whether a client who can use
  the portal is emailed. The UI offers it only when the email would really go (open, still ahead).
- Creating endpoints that must not run twice use the `idempotent` middleware
  (`Idempotency-Key`); only successful responses are remembered.
- At most one consultation per appointment (`consultations.appointment_id`), checked again under
  `lockForUpdate` in `SaveConsultation`. A consultation recorded from an appointment replaces the
  appointment's timeline entry (`Consultation::booted` re-syncs the appointment's projection).
- The calendar UI works on day keys in the astrologer's zone (`resources/js/lib/calendar.js`);
  keep date arithmetic there, pure and covered by Vitest. Generate idempotency keys with
  `idempotencyKey()` from `lib/http.js` (`crypto.randomUUID` needs HTTPS; the local host is HTTP).
- On a laptop (from 1024px) the calendar fits the window: `CalendarPage` measures the height left
  under the toolbar (`--cal-fit`, at least 320px, again on resize). Day and week hours scroll
  inside the grid (`.cal-fit`, day names sticky), opening an hour before now this week or half an
  hour before the first appointment; the days share the width (`minmax(0, 1fr)`), so all seven
  fit beside an open appointment. The month's six weeks share the height (`CalendarMonth` `fit`;
  `monthShown()` in `lib/calendar.js` says how many appointments a day shows), "+N more" beside
  the day number. The side panel (`.cal-panel`) is as tall as the calendar and scrolls inside,
  the appointment form's buttons sticky at its bottom. The toolbar's date and filters are
  `h-8! text-xs!`, one line at 1280px (`tests/js/calendar-laptop.test.js`).

## Tasks and the dashboard

- A task's due date is kept as entered (`due_date`, optional `due_time`, `timezone`) plus
  `due_at`, the UTC deadline from `Task::deadline()` (the time, or the start of the next day).
  Query deadlines through the `Task` scopes (`overdue`, `dueToday`, `dueLater`, `byDeadline`),
  always with "now" and the start of tomorrow in the *viewer's* zone.
- A follow-up is a task with `consultation_id`; its client must be the consultation's client
  (checked in `SaveTaskRequest::after`, derived in `SaveTask` when left out).
- A row may keep more than one timeline entry: `ProjectsActivity::projectedActivityTypes()` and
  `activityProjections()` (a task has `task` and, while done, `task_completed`). Both are rebuilt
  by `activity:rebuild`, so completion is never an `ActivityLog` entry.
- `GET /dashboard` (`DashboardController`) is one request for the whole start screen; the
  viewer's own appointments and tasks, the practice's clients and files. Add a new widget there
  rather than as a separate call, and keep its lists short (limits in the controller).
- Its transits card has one small wheel for the client whose rows the pointer reached last (the
  first at the start): each client comes with `natal` (what the wheel draws, no aspects) and the
  transit `positions`. Switching client redraws the wheel, which lets go of its focus, so a
  contact's line is set after `nextTick`.
- Its six figures are one `.stat-strip` (components.css): tiles on a phone and a tablet, one low
  strip of six from 1024px with `repeat(6, auto)` columns, so a long label ("Received in
  September") keeps one line at 1280px. The side column is 300px, 340px from 1536px.
- A figure in a `.stat-strip` that opens something is an `<a>` with `<AppIcon name="open"
  class="stat-go" />` and a `v-tip` saying where it goes; only `a.stat` reacts to the pointer,
  so a plain figure (a `div`) reads as a number, not a link. Same on the client profile.
- Deadline wording lives in `resources/js/lib/tasks.js` (Vitest); the server's `due_state`
  decides overdue / today, the frontend only words it.
- `TaskForm` ends with `.form-actions-sticky` inside its card body (`.card-body
  .form-actions-sticky`: as wide as the card, on its colour); beside the list it sticks at
  `lg:top-[72px]`, under the top bar (`tests/js/tasks-laptop.test.js`).

## Payments

- A payment is money received (`kind: payment`) or given back (`refund`), always a positive amount;
  it has no status. A consultation's billing (`Consultation::billing()`) — status, paid, balance,
  owed — is derived from its fee (`fee_amount`, `fee_currency`; 0 = no charge, null = none) and
  its payments. Never store a derived billing value.
- Lists add billing in the same query with `Consultation::scopeWithBilling()`; "owed" is
  `scopeOwed()` (completed or no-show, balance > 0). Sums over payments use `Payment::NET_SQL`.
- One currency per consultation (its fee's, else its first payment's); nothing is ever converted.
  Figures across the practice are lists of money per currency (`Ledger`), the workspace currency first.
- A payment for an appointment is a deposit; `SavePayment::claimDeposits()` moves it to the
  consultation recorded from that appointment (called from `SaveConsultation`).
- A streamed response (CSV export) runs after the `workspace` middleware has cleared the current
  workspace: read the rows inside `CurrentWorkspace::run()` (see `PaymentsCsv`), or the tenant
  scope returns nothing.
- Money on screen goes through `useMoney()` (decimals per currency from reference-data).
- Recording and editing a payment have pages of their own (`payments.create` with `?client=`
  or `?consultation=`, `payments.edit`: `PaymentFormPage`, `PaymentForm` with `page`), never a
  form beside the list; Cancel and Save go back to the list (history back when it came from
  there). The figures are `.stat-strip.stat-strip-4`, the filters one row with `sr-only`
  labels. The Billing card and an appointment's deposit keep the form in place
  (`tests/js/payments-laptop.test.js`).

## Notifications

- Email stays generic: times, zones and links — never a client's name in the astrologer's email, a
  task title, notes or anything private. Tests assert that. Since Phase 9b clients get email too, but
  only while they have a usable portal link (`ClientRecipient`): booked or request received, confirmed,
  declined, moved, cancelled (`portal.mail.*`) and a reminder a day before, which they switch off in
  Portal → Profile (`portal_users.appointment_reminders`). Astrologers get "New portal booking"
  (`notification_preferences.portal_bookings`, default on) about the client's actions, held back by
  quiet hours (see "Portal booking").
- Preferences are per user (`users.notification_preferences`, `NotificationPreferences` laid over
  the defaults; `UserResource` always sends them complete). Times are wall-clock on the user's clock.
- Nothing is computed when sending. When an email goes out is planned ahead as a UTC moment:
  `appointments.remind_at` (`AppointmentReminders::plan`, from `Appointment::booted` whenever the
  start, lead time, status or astrologer changes), `appointments.client_remind_at` (`ClientReminders::plan`,
  a day before a scheduled appointment) and `users.next_digest_at` (`TaskDigest::nextAt`,
  from `User::booted`). A change to someone's preferences or zone replans their unsent reminders.
- Quiet hours (`QuietHours::shift`): a reminder inside them goes when they end, or the minute before
  they began if the appointment starts first; a moment already past is not planned at all.
- The scheduled commands (`notifications:send-reminders`, `notifications:send-digests`,
  `notifications:send-client-reminders` — Phase 9b, claims `appointments.client_remind_at`; every minute)
  claim each item with one conditional update before queueing it, so nothing is sent twice. Keep
  that pattern for any new scheduled email. The client reminder claims rows without a recipient too
  (`client_reminder_sent_at` means handled), so the set of due rows stays small. Queued notifications re-check their subject in
  `shouldSend()` (a moved or cancelled appointment gets no stale reminder).
- Commands run outside a request: query across workspaces with
  `withoutGlobalScope(WorkspaceScope::class)` (keeps soft deletes), and count tenant rows inside
  `CurrentWorkspace::run()`.
- Locally mail goes to `laravel.log` and the queue is `database`: run `php artisan schedule:run`
  and `php artisan queue:work --stop-when-empty` to see an email. Tests use `Notification::fake()`
  and `travelTo()`.

## Database

- MariaDB, connection `mariadb`. Local server: `127.0.0.1:3307`, databases
  `astrolabe_online__10_2026` and `astrolabe_online__10_2026_test`.
- Database names must not contain dots (Laravel splits qualified names on `.`).
- The shared local server defaults to MyISAM/COMPACT; `config/database.php` forces
  `InnoDB ROW_FORMAT=DYNAMIC`. Do not change the server's global config.
- Tests run against MariaDB, not SQLite.
- Avoid MySQL-8-only SQL (e.g. the `->>` operator); use the query builder.

## Commands

```bash
php artisan test
npm test
vendor/bin/pint
npm run format
npm run build
```

## Production

- The plan is `docs/deployment.md`: the app alone on a Hetzner Cloud server (`app.astrolabepractice.com`),
  WordPress and the domain's mail on Hetzner Webhosting. Never put server addresses, passwords or
  `.env` contents into the repo.
- `SESSION_DOMAIN` stays the app's own host, never the parent domain (the WordPress site lives there).
- Mail goes through a Webhosting mailbox on port 587; the cloud server cannot send on 25 or 465.
- The server files live in `deploy/` (Phase 8d): `provision.sh <step>` sets a fresh Ubuntu 24.04 up as
  root, `deploy.sh` puts a new version live as the `deploy` user, `bin/set-env.sh` edits `.env`
  (secrets only with `--secret`, typed by the owner), `bin/backup-offsite.sh` mirrors the backups to
  the Storage Box; templates in `deploy/files` use `__PLACEHOLDERS__` filled by `lib.sh`'s `render`.
  CI job "Deploy scripts" runs shellcheck and `deploy/ci/check.sh`. Only public host names, paths and
  user names may appear there.
- On the server PHP-FPM, the worker and cron run as `astrolabe`, which writes only `storage/` and
  `bootstrap/cache`; the code belongs to `deploy`. Run artisan commands that read backups or client
  files as `astrolabe` (`sudo -u astrolabe php artisan backup:list`).
- Nginx sends only `/build/*` as static `.js`; `/sw.js`, `/manifest.webmanifest` and `/offline` must
  reach PHP — `deploy/ci/check.sh` fails otherwise. A new health item needs a label in
  `admin.system.checkNames`.

## API

See `docs/api-conventions.md`: everything under `/api/v1`, responses wrapped in `data`,
snake_case keys, UTC ISO 8601 timestamps, 404 for resources of another workspace.
