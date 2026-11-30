<?php

namespace App\Models;

use App\Enums\ContractBilling;
use App\Enums\ContractStatus;
use App\Models\Concerns\BelongsToBusiness; // use the same import line as in Invoice.php
use App\ValueObjects\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Contract extends Model
{
    use BelongsToBusiness;
    use HasFactory;

    public const int NOTICE_WINDOW_DAYS = 30;

    public const int ENDING_WINDOW_DAYS = 60;

    protected $fillable = [
        'business_id', 'document_id', 'owner_id', 'title', 'counterparty', 'reference', 'start_date', 'end_date',
        'auto_renews', 'renewal_months', 'notice_days', 'value_cents', 'currency', 'billing_period', 'notes',
        'reminders_sent', 'cancelled_at', 'cancelled_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'auto_renews' => 'boolean',
            'renewal_months' => 'integer',
            'notice_days' => 'integer',
            'value_cents' => 'integer',
            'billing_period' => ContractBilling::class,
            'reminders_sent' => 'array',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function amount(): ?Money
    {
        return $this->value_cents === null ? null : new Money($this->value_cents, $this->currency);
    }

    /** The last day to say "we don't want to renew". Null when there's no end date or notice period. */
    public function noticeDeadline(): ?CarbonImmutable
    {
        return $this->end_date === null || $this->notice_days === null
            ? null
            : $this->end_date->subDays($this->notice_days);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** Must agree with the scopes below. */
    public function status(CarbonInterface $today): ContractStatus
    {
        $today = CarbonImmutable::instance($today)->startOfDay();
        $deadline = $this->noticeDeadline();

        return match (true) {
            $this->isCancelled() => ContractStatus::Cancelled,
            $this->end_date === null => ContractStatus::Active,
            $this->end_date < $today => ContractStatus::Expired,
            $this->auto_renews && $deadline !== null && $deadline >= $today && $deadline <= $today->addDays(self::NOTICE_WINDOW_DAYS) => ContractStatus::NoticeDue,
            $this->end_date <= $today->addDays(self::ENDING_WINDOW_DAYS) => ContractStatus::EndingSoon,
            default => ContractStatus::Active,
        };
    }

    public function statusLabel(CarbonInterface $today): string
    {
        $status = $this->status($today);

        return $status === ContractStatus::EndingSoon && $this->auto_renews ? 'Renews soon' : $status->label();
    }

    /** Signed whole days from today to a date: negative means it has passed. */
    public static function daysUntil(?CarbonImmutable $date, CarbonInterface $today): ?int
    {
        return $date === null ? null : (int) round(CarbonImmutable::instance($today)->startOfDay()->diffInDays($date, false));
    }

    // ---- Scopes (the same rules as status()) ----

    public function scopeCurrent(Builder $query, CarbonInterface $today): void
    {
        $query->whereNull('contracts.cancelled_at')
            ->where(fn (Builder $query) => $query
                ->whereNull('contracts.end_date')
                ->orWhere('contracts.end_date', '>=', $today->toDateString()));
    }

    public function scopeNoticeDueWithin(Builder $query, CarbonInterface $today, int $days = self::NOTICE_WINDOW_DAYS): void
    {
        $query->current($today)
            ->where('contracts.auto_renews', true)
            ->whereNotNull('contracts.notice_days')
            ->whereNotNull('contracts.end_date')
            ->whereRaw('(contracts.end_date - contracts.notice_days) between ? and ?', [
                $today->toDateString(),
                CarbonImmutable::instance($today)->addDays($days)->toDateString(),
            ]);
    }

    public function scopeEndingWithin(Builder $query, CarbonInterface $today, int $days = self::ENDING_WINDOW_DAYS): void
    {
        $query->current($today)->whereBetween('contracts.end_date', [
            $today->toDateString(),
            CarbonImmutable::instance($today)->addDays($days)->toDateString(),
        ]);
    }

    public function scopeExpired(Builder $query, CarbonInterface $today): void
    {
        $query->whereNull('contracts.cancelled_at')->where('contracts.end_date', '<', $today->toDateString());
    }

    public function scopeCancelled(Builder $query): void
    {
        $query->whereNotNull('contracts.cancelled_at');
    }
}
