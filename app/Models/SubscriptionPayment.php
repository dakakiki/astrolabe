<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * What the practice paid AstroLabe, or got back, as Freemius reports it (Settings →
 * Plan & billing; docs/spec/07, B2). Copied from the API by FreemiusSync, never typed in:
 * nothing here is the practice's own bookkeeping (that is `payments`). Amounts are
 * Freemius' decimals, both positive: `gross` is the net price, `vat` the tax on it.
 *
 * @property int $freemius_payment_id
 * @property string $type payment|refund
 * @property string $gross
 * @property string $vat
 * @property string $currency
 * @property string|null $plan
 * @property string|null $billing_cycle
 * @property bool $is_renewal
 * @property CarbonImmutable $paid_at
 */
class SubscriptionPayment extends Model
{
    use BelongsToWorkspace;

    public const PAYMENT = 'payment';

    public const REFUND = 'refund';

    protected $guarded = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return [
            'freemius_payment_id' => 'integer',
            'is_renewal' => 'boolean',
            'paid_at' => 'immutable_datetime',
        ];
    }

    /** Freemius issues an invoice for a payment; a refund has none of its own. */
    public function hasInvoice(): bool
    {
        return $this->type === self::PAYMENT;
    }

    /** Net price plus VAT, in cents, so nothing is added as floats. */
    public function totalCents(): int
    {
        return self::cents($this->gross) + self::cents($this->vat);
    }

    /** "19.00" → 1900, read as text (the column is DECIMAL(10,2)). */
    private static function cents(?string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', ltrim((string) $amount, '-'), 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }
}
