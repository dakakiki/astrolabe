<?php

namespace App\Http\Resources\Admin;

use App\Models\User;
use App\Models\Workspace;
use App\Support\Admin\Astrologers;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An astrologer for the operator (Admin\Astrologers): account state and
 * practice figures, nothing from inside the practice.
 *
 * @mixin User
 */
class AstrologerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $time = fn ($value) => $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toIso8601ZuluString();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified' => $this->hasVerifiedEmail(),
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'suspended_at' => $this->suspended_at?->toIso8601ZuluString(),
            'suspension_reason' => $this->suspension_reason,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'registered_at' => $this->created_at?->toIso8601ZuluString(),
            'last_login_at' => $time($this->getAttribute('last_login_at')),
            'practice' => $this->getAttribute('practice_id') === null ? null : [
                'id' => (int) $this->getAttribute('practice_id'),
                'name' => $this->getAttribute('practice_name'),
                'created_at' => $time($this->getAttribute('practice_created_at')),
                'deletes_at' => $time($this->getAttribute('practice_deletes_at')),
            ],
            'counts' => [
                'clients' => (int) $this->getAttribute('clients_count'),
                'consultations' => (int) $this->getAttribute('consultations_count'),
                'appointments' => (int) $this->getAttribute('appointments_count'),
            ],
            'storage_bytes' => (int) $this->getAttribute('storage_bytes'),
            'subscription' => $this->getAttribute('practice_id') === null ? null : $this->subscription(),
        ];
    }

    /**
     * The trial or plan, with the status read through the dates as everywhere else: a
     * trial that ended an hour ago is `expired` before the sweep stores it.
     *
     * @return array{status: string, plan: string|null, trial_ends_at: string|null}
     */
    private function subscription(): array
    {
        $practice = (new Workspace)->setRawAttributes(collect(Astrologers::SUBSCRIPTION_COLUMNS)
            ->mapWithKeys(fn (string $column) => [$column => $this->getAttribute("practice_{$column}")])
            ->all());

        return [
            'status' => $practice->subscription()->status()->value,
            'plan' => $practice->plan?->value,
            'trial_ends_at' => $practice->trial_ends_at?->toIso8601ZuluString(),
        ];
    }
}
