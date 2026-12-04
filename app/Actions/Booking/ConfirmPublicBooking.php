<?php

namespace App\Actions\Booking;

use App\Enums\AuditEvent;
use App\Enums\BookingSource;
use App\Enums\ClientStatus;
use App\Enums\PortalAccessStatus;
use App\Models\Appointment;
use App\Models\BookingPolicy;
use App\Models\Client;
use App\Models\PortalAccess;
use App\Models\PortalUser;
use App\Models\PublicBookingRequest;
use App\Support\Audit\Audit;
use App\Support\Booking\BookingConflict;
use App\Support\Booking\PublicBooking;
use App\Support\Portal\PortalBooking;
use App\Support\Portal\PortalContext;
use App\Support\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The address on a public booking request is confirmed (docs/spec/12, "Javna stranica
 * za zakazivanje"): the emailed link or code came back. In one transaction:
 *
 * 1. the portal account for the address — found, or made now (the address proved itself);
 * 2. the person's open link to this practice, if they already have one — otherwise a new
 *    client (status `lead`, the booking astrologer's) with an active portal link, so the
 *    astrologer sees who asked and the person can follow the request in the portal;
 * 3. the booking itself (BookAppointment, source `public`): always a request the
 *    astrologer confirms by hand, checked again under the astrologer's lock.
 *
 * A time taken in the meantime is a 409 with fresh free times, and everything is rolled
 * back: the request stays open, so the person can pick another time with the same link
 * or code (`$start`). Signing in is the controller's part.
 */
final class ConfirmPublicBooking
{
    public function __construct(
        private readonly BookAppointment $book,
        private readonly CurrentWorkspace $current,
    ) {}

    /**
     * @return array{0: PortalAccess, 1: Appointment}
     */
    public function handle(PublicBookingRequest $request, ?CarbonImmutable $start = null): array
    {
        return DB::transaction(function () use ($request, $start) {
            $row = PublicBookingRequest::query()->open()->lockForUpdate()->find($request->getKey())
                ?? throw ValidationException::withMessages(['token' => __('portal.public_booking.link_invalid')]);

            $workspace = $row->workspace;

            if (! PublicBooking::available($workspace)) {
                throw BookingConflict::disabled();
            }

            return $this->current->run($workspace, function () use ($row, $workspace, $start) {
                $service = PortalBooking::services()->find($row->service_id) ?? throw BookingConflict::disabled();
                $user = $this->account($row);
                [$access, $created] = $this->access($row, $user);

                $context = new PortalContext;
                $context->set($access->setRelation('workspace', $workspace));

                $appointment = $this->book->handle(
                    $context,
                    $user,
                    $service,
                    $start ?? $row->starts_at,
                    $row->location_type,
                    $row->client_note,
                    BookingSource::Public,
                );

                $row->forceFill(['used_at' => now(), 'appointment_id' => $appointment->getKey()])->save();

                Audit::portal(AuditEvent::PublicBookingConfirmed, $user, $access, array_filter([
                    'new_client' => $created ?: null,
                ]), $workspace);

                return [$access, $appointment];
            });
        });
    }

    /** The portal account for the address: confirmed by the email it just answered. */
    private function account(PublicBookingRequest $row): PortalUser
    {
        $user = PortalUser::findByEmail($row->email);

        if ($user === null) {
            // Another practice's page may confirm the same new address at the same moment.
            try {
                $user = DB::transaction(fn () => tap(new PortalUser, fn (PortalUser $new) => $new->forceFill(['email' => PortalUser::normaliseEmail($row->email)])->save()));
            } catch (UniqueConstraintViolationException) {
                $user = PortalUser::findByEmail($row->email) ?? throw BookingConflict::disabled();
            }
        }

        $user->forceFill([
            'email_verified_at' => $user->email_verified_at ?? now(),
            'name' => $user->name ?? mb_substr(trim($row->first_name.' '.$row->last_name), 0, 120),
            'timezone' => $user->timezone ?? $row->timezone,
        ])->save();

        return $user;
    }

    /**
     * The account's active link to this practice (its client neither archived nor
     * deleted), or a new client with one. A client of the practice with this address
     * but without portal access is not taken over: the practice decides who sees that
     * record in the portal (an invitation), so the person gets a record of their own.
     *
     * @return array{0: PortalAccess, 1: bool} the link, and whether it is new
     */
    private function access(PublicBookingRequest $row, PortalUser $user): array
    {
        $existing = PortalAccess::query()
            ->where('portal_user_id', $user->getKey())
            ->where('status', PortalAccessStatus::Active->value)
            ->whereHas('client', fn (Builder $client) => $client->where('status', '!=', ClientStatus::Archived->value))
            ->with('client')
            ->orderBy('accepted_at')
            ->orderBy('id')
            ->first();

        if ($existing !== null) {
            return [$existing, false];
        }

        $client = new Client([
            'first_name' => $row->first_name,
            'last_name' => $row->last_name,
            'email' => $user->email,
            'timezone' => $row->timezone,
            'status' => ClientStatus::Lead,
            'assigned_user_id' => BookingPolicy::current()->astrologer()?->getKey(),
        ]);
        $client->last_activity_at = now();
        $client->save();

        $access = new PortalAccess([
            'client_id' => $client->getKey(),
            'portal_user_id' => $user->getKey(),
            'email' => $user->email,
            'status' => PortalAccessStatus::Active,
            'invited_by' => null,
            'invited_at' => now(),
            'accepted_at' => now(),
        ]);
        $access->save();

        return [$access->setRelation('client', $client), true];
    }
}
