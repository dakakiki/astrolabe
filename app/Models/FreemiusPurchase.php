<?php

namespace App\Models;

use App\Enums\Plan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Freemius license the app has heard of (docs/spec/07, B2), claimed by a practice or
 * still waiting for one (`workspace_id` null: bought on the website before the buyer
 * registered, or with another address). Not a tenant model: webhooks and the
 * verification of an address look across practices. Written by FreemiusSync only.
 *
 * @property int $license_id
 * @property int|null $freemius_user_id
 * @property string|null $email lower case
 * @property Plan|null $plan
 * @property int|null $workspace_id
 * @property CarbonImmutable|null $claimed_at
 * @property int $environment 0 = production, 1 = sandbox
 */
class FreemiusPurchase extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'license_id' => 'integer',
            'freemius_user_id' => 'integer',
            'plan' => Plan::class,
            'claimed_at' => 'immutable_datetime',
            'environment' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
