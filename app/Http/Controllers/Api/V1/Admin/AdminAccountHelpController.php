<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuditEvent;
use App\Enums\SubscriptionStatus;
use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AstrologerResource;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\AccountNotice;
use App\Notifications\TrialExtended;
use App\Support\Admin\Astrologers;
use App\Support\Audit\Audit;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Account help from the admin (Phase 8c): turning off two-factor sign-in for an
 * astrologer who lost their phone and recovery codes, sending the confirmation
 * email again, suspending and restoring an account, and extending a trial (B1).
 * Each needs the operator's password again (routes/api.php) and a reason; each
 * is recorded in the audit log with that reason and told to the astrologer by
 * email. Admin accounts are never touched from here — they are managed from the
 * command line.
 */
class AdminAccountHelpController extends Controller
{
    public function resetTwoFactor(Request $request, User $user): AstrologerResource
    {
        $reason = $this->reason($request, $user);
        abort_unless($user->hasTwoFactorEnabled(), Response::HTTP_CONFLICT, __('admin.two_factor_off'));

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        Audit::record(AuditEvent::AdminTwoFactorReset, $user, ['reason' => $reason]);
        $user->notify(new AccountNotice(AccountNotice::TWO_FACTOR_RESET, $reason));

        return $this->fresh($user);
    }

    public function resendVerification(Request $request, User $user): AstrologerResource
    {
        $reason = $this->reason($request, $user, required: false);
        abort_if($user->hasVerifiedEmail(), Response::HTTP_CONFLICT, __('admin.already_verified'));

        $user->sendEmailVerificationNotification();
        Audit::record(AuditEvent::AdminVerificationResent, $user, ['reason' => $reason]);

        return $this->fresh($user);
    }

    /** Signing in stops at once: sessions and "keep me signed in" end with it. */
    public function suspend(Request $request, User $user): AstrologerResource
    {
        $reason = $this->reason($request, $user);
        abort_if($user->isSuspended(), Response::HTTP_CONFLICT, __('admin.already_suspended'));

        DB::transaction(function () use ($user, $reason) {
            $user->forceFill([
                'suspended_at' => now(),
                'suspension_reason' => $reason,
                'remember_token' => Str::random(60),
            ])->save();

            DB::table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
        });

        Audit::record(AuditEvent::AccountSuspended, $user, ['reason' => $reason]);
        $user->notify(new AccountNotice(AccountNotice::SUSPENDED, $reason));

        return $this->fresh($user);
    }

    public function restore(Request $request, User $user): AstrologerResource
    {
        $reason = $this->reason($request, $user, required: false);
        abort_unless($user->isSuspended(), Response::HTTP_CONFLICT, __('admin.not_suspended'));

        $user->forceFill(['suspended_at' => null, 'suspension_reason' => null])->save();

        Audit::record(AuditEvent::AccountRestored, $user, ['reason' => $reason]);
        $user->notify(new AccountNotice(AccountNotice::RESTORED, $reason));

        return $this->fresh($user);
    }

    /**
     * 7 or 14 more days of the trial of the practice the astrologer owns (docs/spec/07,
     * "Trial"): a running trial from its end, an ended one from now — back to a trial, the
     * read-only days and the sent emails forgotten. A paid plan is Freemius' (a coupon), and
     * a practice scheduled for deletion is closed: both 409.
     */
    public function extendTrial(Request $request, User $user, CurrentWorkspace $current): AstrologerResource
    {
        $reason = $this->reason($request, $user);
        $days = (int) $request->validate(['days' => ['required', 'integer', Rule::in([7, 14])]])['days'];

        [$practice, $reopened] = DB::transaction(function () use ($user, $days) {
            // Locked: two extensions at once both count, neither overwrites the other.
            $practice = Workspace::query()
                ->whereIn('id', DB::table('workspace_user')->select('workspace_id')
                    ->where('user_id', $user->getKey())
                    ->where('role', WorkspaceRole::Owner->value))
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            abort_if($practice === null, Response::HTTP_CONFLICT, __('admin.no_practice'));
            abort_if($practice->isPendingDeletion(), Response::HTTP_CONFLICT, __('admin.practice_closing'));

            $subscription = $practice->subscription();
            abort_if(
                $subscription->plan() !== null || ! in_array($subscription->status(), [SubscriptionStatus::Trialing, SubscriptionStatus::Expired], true),
                Response::HTTP_CONFLICT,
                __('admin.paid_plan'),
            );

            $reopened = $subscription->isReadOnly();
            $from = $reopened ? now()->toImmutable() : max(now()->toImmutable(), $practice->trial_ends_at ?? now()->toImmutable());

            $practice->forceFill([
                'subscription_status' => SubscriptionStatus::Trialing,
                'trial_ends_at' => $from->addDays($days),
                'expired_at' => null,
                // A new end: "trial ends soon" goes again before it, the read-only emails after it.
                'subscription_notices' => null,
            ])->save();

            return [$practice, $reopened];
        });

        // In the practice, so the entry names it; the admin's own requests have none.
        $current->run($practice, fn () => Audit::record(AuditEvent::TrialExtended, $user, [
            'days' => $days,
            'reason' => $reason,
            'reopened' => $reopened,
        ]));
        $user->notify(new TrialExtended($practice->name, $days, $practice->trial_ends_at->toIso8601ZuluString(), $reopened));

        return $this->fresh($user);
    }

    /** The operator's own words; also checks that this is an astrologer's account. */
    private function reason(Request $request, User $user, bool $required = true): ?string
    {
        abort_if($user->isAdmin(), Response::HTTP_FORBIDDEN, __('admin.not_an_astrologer'));

        $data = $request->validate([
            'reason' => [$required ? 'required' : 'nullable', 'string', 'max:500'],
        ]);

        return isset($data['reason']) ? trim($data['reason']) : null;
    }

    private function fresh(User $user): AstrologerResource
    {
        return AstrologerResource::make(Astrologers::query()->where('users.id', $user->getKey())->firstOrFail());
    }
}
