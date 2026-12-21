<?php

namespace App\Services;

use App\Models\Approval;
use App\Models\ApprovalRule;
use App\Models\Currency;
use App\Models\Quotation;
use App\Models\User;
use App\Support\Settings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/** Decides whether a quotation needs approval, and whether it has it. */
final class ApprovalService
{
    public const TYPE = 'quotation';

    /** @return list<string> Names of the active rules the quotation trips (empty: no approval needed). */
    public static function reasons(Quotation $quotation): array
    {
        $quotation->loadMissing('lines');
        $reasons = [];

        foreach (ApprovalRule::query()->where('document_type', self::TYPE)->where('active', true)->orderBy('id')->get() as $rule) {
            if (self::trips($rule, $quotation)) {
                $reasons[] = $rule->name;
            }
        }

        return $reasons;
    }

    /** A hash of what an approver looks at: buyer, currency, every line, the discount and the tax. */
    public static function fingerprint(Quotation $quotation): string
    {
        $quotation->loadMissing('lines');
        $lines = $quotation->lines->map(fn ($l) => [$l->item_id, $l->description, (string) $l->qty, (string) $l->unit_price, (string) $l->discount_percent, (string) $l->cost_price])->all();

        return hash('sha256', json_encode([$quotation->buyer_id, $quotation->currency_id, (string) $quotation->discount_amount, (string) $quotation->tax_percent, $lines], JSON_THROW_ON_ERROR));
    }

    /**
     * Where the quotation stands: `required` (a rule trips), the reasons, and the latest request as `state`:
     * none, pending, approved, rejected, or stale (approved, but the quotation changed since).
     *
     * @return array{required: bool, reasons: list<string>, state: string, approval: ?Approval}
     */
    public static function status(Quotation $quotation): array
    {
        $reasons = self::reasons($quotation);
        $latest = Approval::query()->where('approvable_type', self::TYPE)->where('approvable_id', $quotation->id)->latest('id')->first();
        $state = match (true) {
            $latest === null => 'none',
            $latest->status === 'approved' => $latest->fingerprint === self::fingerprint($quotation) ? 'approved' : 'stale',
            $latest->status === 'withdrawn' => 'none',
            default => $latest->status,
        };

        return ['required' => $reasons !== [], 'reasons' => $reasons, 'state' => $state, 'approval' => $latest];
    }

    /** True when the quotation may be sent as far as approvals go. */
    public static function clearToSend(Quotation $quotation): bool
    {
        $status = self::status($quotation);

        return ! $status['required'] || $status['state'] === 'approved';
    }

    /** @return Collection<int, User> Active users who may decide approvals, except the one named. */
    public static function approvers(?int $exceptUserId = null): Collection
    {
        return User::query()->whereNull('suspended_at')->when($exceptUserId, fn ($q, $id) => $q->whereKeyNot($id))->get()
            ->filter(fn (User $u) => $u->checkPermissionTo('approvals.decide'))->values();
    }

    private static function trips(ApprovalRule $rule, Quotation $quotation): bool
    {
        $threshold = BigDecimal::of((string) $rule->threshold);

        return match ($rule->trigger) {
            'discount_percent_over' => self::discountPercent($quotation)->isGreaterThan($threshold),
            'margin_percent_under' => ($margin = QuotationMargin::overall($quotation)) !== null && BigDecimal::of($margin)->isLessThan($threshold),
            'total_over' => self::totalInBase($quotation)?->isGreaterThan($threshold) ?? true, // no rate: ask, to be safe
            default => false,
        };
    }

    /** The largest discount in play: a line's, or the quotation discount as a share of the subtotal. */
    private static function discountPercent(Quotation $quotation): BigDecimal
    {
        $max = BigDecimal::zero();

        foreach ($quotation->lines as $line) {
            $max = $max->isGreaterThan((string) $line->discount_percent) ? $max : BigDecimal::of((string) $line->discount_percent);
        }

        $subtotal = BigDecimal::of((string) $quotation->subtotal);

        if ($subtotal->isPositive()) {
            $whole = BigDecimal::of((string) $quotation->discount_amount)->multipliedBy(100)->dividedBy($subtotal, 2, RoundingMode::HalfUp);
            $max = $max->isGreaterThan($whole) ? $max : $whole;
        }

        return $max;
    }

    private static function totalInBase(Quotation $quotation): ?BigDecimal
    {
        $base = Currency::query()->where('code', Settings::get('base_currency'))->value('id');

        if ($base === null) {
            return null;
        }

        $converted = CurrencyConverter::convert((string) $quotation->total, $quotation->currency_id, (int) $base, $quotation->quote_date->toDateString(), 2);

        return $converted === null ? null : BigDecimal::of($converted);
    }
}
