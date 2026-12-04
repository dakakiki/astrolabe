<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Booking\ConfirmPublicBooking;
use App\Enums\AuditEvent;
use App\Enums\LocationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\BookAppointmentRequest;
use App\Http\Resources\Portal\PortalServiceResource;
use App\Models\BookingPolicy;
use App\Models\PortalUser;
use App\Models\PublicBookingRequest;
use App\Models\Workspace;
use App\Notifications\PublicBookingConfirmation;
use App\Support\Audit\Audit;
use App\Support\Booking\BookingConflict;
use App\Support\Booking\PublicBooking;
use App\Support\Portal\PortalBooking;
use App\Support\Portal\PortalSessionState;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The practice's public booking page (docs/spec/12, "Javna stranica za zakazivanje"),
 * on the portal host and without signing in: what the practice offers, its free times,
 * asking for one, and confirming the address that asked.
 *
 * Asking books nothing: it emails a link and a code to the address given. Only when one
 * of them comes back does the person become the practice's client, with portal access,
 * and the time a request the astrologer confirms by hand (ConfirmPublicBooking). The
 * free times are the same as in the portal — the booking astrologer's real ones — and
 * a page that is not open (PublicBooking) is not found.
 */
class PublicBookingController extends Controller
{
    public function show(Request $request, string $slug): JsonResponse
    {
        $workspace = self::practice($slug);

        return self::in($workspace, function () use ($request, $workspace) {
            $policy = PortalBooking::policy($request);

            return response()->json(['data' => [
                'practice' => PortalSessionState::practice($workspace),
                'client_note' => $policy->client_note,
                'max_days_ahead' => $policy->max_days_ahead,
                'min_notice_minutes' => $policy->min_notice_minutes,
                'practice_timezone' => PortalBooking::timezone($request),
                'confirm_minutes' => (int) config('portal.public_booking.minutes'),
                'services' => PortalServiceResource::collection(
                    PortalBooking::services()->orderBy('name')->orderBy('id')->get()
                )->resolve($request),
            ]]);
        });
    }

    /** Free starts for a service: the policy's whole window, soonest first (as in the portal). */
    public function slots(Request $request, string $slug): JsonResponse
    {
        $workspace = self::practice($slug);
        $data = $request->validate(['service_id' => ['required', 'integer']]);

        return self::in($workspace, function () use ($request, $data) {
            $now = CarbonImmutable::now();
            $policy = PortalBooking::policy($request);
            $minutes = PortalBooking::services()->findOrFail($data['service_id'])->duration_minutes;
            $availability = PortalBooking::availability($request) ?? throw BookingConflict::disabled();

            return response()->json(['data' => [
                'duration_minutes' => $minutes,
                'from' => $policy->earliestStart($now)->toIso8601ZuluString(),
                'to' => $policy->latestStart($now)->toIso8601ZuluString(),
                'practice_timezone' => PortalBooking::timezone($request),
                'slots' => BookingConflict::slotList($availability->slots($minutes, $now), $minutes),
            ]]);
        });
    }

    /**
     * Asks for a time: 202 once the email to confirm the address is on its way. The time
     * must be free now (409 with fresh free times otherwise); it is not held until the
     * address is confirmed.
     */
    public function store(Request $request, string $slug): JsonResponse
    {
        $workspace = self::practice($slug);

        $data = $request->validate([
            'service_id' => ['required', 'integer'],
            'starts_at' => BookAppointmentRequest::startRules(),
            'location_type' => ['nullable', Rule::enum(LocationType::class)->only([LocationType::Online, LocationType::InPerson])],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:1000'],
            'timezone' => ['required', 'string', 'max:64', 'timezone:all'],
        ]);
        $email = PortalUser::normaliseEmail($data['email']);

        $this->limit('public-booking-email:'.sha1($email), config('portal.public_booking.per_email'));
        $this->limit('public-booking-ip:'.$request->ip(), config('portal.public_booking.per_ip'));
        $this->limit('public-booking-practice:'.$workspace->getKey(), config('portal.public_booking.per_practice'));

        self::in($workspace, function () use ($request, $workspace, $data, $email) {
            $service = PortalBooking::services()->findOrFail($data['service_id']);
            $availability = PortalBooking::availability($request) ?? throw BookingConflict::disabled();
            $start = BookAppointmentRequest::moment($data['starts_at']);
            $minutes = $service->duration_minutes;
            $now = CarbonImmutable::now();

            if (! $availability->isFree($start, $minutes, $now)) {
                throw BookingConflict::slotTaken($availability->slots($minutes, $now), $minutes);
            }

            [, $token, $code] = PublicBookingRequest::issue($workspace, [
                'service_id' => $service->getKey(),
                'email' => $email,
                'first_name' => trim($data['first_name']),
                'last_name' => filled($data['last_name'] ?? null) ? trim($data['last_name']) : null,
                'client_note' => filled($data['message'] ?? null) ? $data['message'] : null,
                'starts_at' => $start,
                'timezone' => $data['timezone'],
                'location_type' => $data['location_type'] ?? null,
            ], $request);

            Notification::route('mail', $email)->notify(new PublicBookingConfirmation(
                $workspace->getKey(),
                $workspace->portalName(),
                $service->name,
                $start->toIso8601ZuluString(),
                $start->addMinutes($minutes)->toIso8601ZuluString(),
                $data['timezone'],
                $token,
                $code,
            ));

            Audit::portal(AuditEvent::PublicBookingRequested, null, properties: ['service_id' => $service->getKey()], workspace: $workspace);
        });

        return response()->json([
            'message' => __('portal.public_booking.sent', ['email' => $email]),
            'data' => ['email' => $email, 'confirm_minutes' => (int) config('portal.public_booking.minutes')],
        ], 202);
    }

    /**
     * What the emailed link is for, before anything is used up (mail scanners open links on
     * their own): the practice, the service and the time asked for.
     */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:128']]);
        $row = PublicBookingRequest::findOpenByToken($data['token']);
        $service = $row?->service;

        if ($row === null || $service === null || ! PublicBooking::available($row->workspace)) {
            throw ValidationException::withMessages(['token' => __('portal.public_booking.link_invalid')]);
        }

        return response()->json(['data' => [
            'practice' => PortalSessionState::practice($row->workspace) + ['slug' => $row->workspace->slug],
            'service' => $service->name,
            'starts_at' => $row->starts_at->toIso8601ZuluString(),
            'ends_at' => $row->starts_at->addMinutes($service->duration_minutes)->toIso8601ZuluString(),
            'timezone' => $row->timezone,
            'max_days_ahead' => self::in($row->workspace, fn () => BookingPolicy::current()->max_days_ahead),
        ]]);
    }

    /**
     * The link (`token`) or the code (`email` + `code`) came back: the request goes to the
     * practice and the person is signed in to the portal with this practice open.
     * `starts_at` picks another time after a 409 — the link or code still works then.
     */
    public function confirm(Request $request, ConfirmPublicBooking $confirm): JsonResponse
    {
        if ($request->filled('code')) {
            $request->merge(['code' => preg_replace('/\D+/', '', (string) $request->input('code'))]);
        }

        $data = $request->validate([
            'token' => ['required_without:code', 'nullable', 'string', 'max:128'],
            'email' => ['required_with:code', 'nullable', 'string', 'email', 'max:255'],
            'code' => ['required_without:token', 'nullable', 'string', 'size:6'],
            'starts_at' => BookAppointmentRequest::startRules(required: false),
        ]);

        $row = filled($data['token'] ?? null)
            ? PublicBookingRequest::findOpenByToken($data['token'])
            : $this->byCode($data['email'], $data['code']);

        if ($row === null) {
            $field = filled($data['token'] ?? null) ? 'token' : 'code';

            Audit::portal(AuditEvent::PortalSignInFailed, null, properties: ['method' => "public_booking_{$field}"]);

            throw ValidationException::withMessages([$field => __("portal.public_booking.{$field}_invalid")]);
        }

        $start = filled($data['starts_at'] ?? null) ? BookAppointmentRequest::moment($data['starts_at']) : null;
        [$access, $appointment] = $confirm->handle($row, $start);

        PortalSessionState::signIn($request, $access->portalUser, 'public_booking', $access);

        return response()->json([
            'data' => PortalSessionState::for($request),
            'appointment_id' => $appointment->getKey(),
        ]);
    }

    /** The address's open request whose code this is; a wrong code counts against it, five end it. */
    private function byCode(string $email, string $code): ?PublicBookingRequest
    {
        return DB::transaction(function () use ($email, $code) {
            $row = PublicBookingRequest::openFor(PortalUser::normaliseEmail($email));

            if ($row === null) {
                return null;
            }

            $row = PublicBookingRequest::query()->lockForUpdate()->find($row->getKey());

            if ($row->codeMatches($code)) {
                return $row;
            }

            $row->increment('attempts');

            return null;
        });
    }

    /**
     * Runs in the practice, as `portal.access` would: the tenant scope, PortalBooking.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private static function in(Workspace $workspace, callable $callback): mixed
    {
        return app(CurrentWorkspace::class)->run($workspace, $callback);
    }

    private static function practice(string $slug): Workspace
    {
        return PublicBooking::practice($slug) ?? abort(404, __('portal.public_booking.not_found'));
    }

    /**
     * @param  array{0: int, 1: int}  $limit  attempts, minutes
     */
    private function limit(string $key, array $limit): void
    {
        [$attempts, $minutes] = $limit;

        if (RateLimiter::tooManyAttempts($key, $attempts)) {
            throw new ThrottleRequestsException(__('portal.errors.too_many'), headers: ['Retry-After' => RateLimiter::availableIn($key)]);
        }

        RateLimiter::hit($key, $minutes * 60);
    }
}
