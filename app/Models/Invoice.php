<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ApprovalStatus;
use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Invoices\InvoiceKeys;
use App\Models\Concerns\BelongsToBusiness;
use App\ValueObjects\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $business_id
 * @property int|null $document_id
 * @property string $supplier_name
 * @property string $invoice_number
 * @property Carbon $issue_date
 * @property Carbon|null $due_date
 * @property string $currency
 * @property int $total_cents
 * @property int|null $tax_cents
 * @property Money|null $total
 * @property Money|null $tax
 * @property InvoiceStatus $status
 * @property InvoiceKind $kind
 * @property string $supplier_key
 * @property string $number_key
 * @property PaymentMethod|null $payment_method
 * @property string|null $payment_reference
 * @property int|null $paid_by
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $paid_at
 * @property ApprovalStatus $approval_status
 * @property int|null $submitted_by
 * @property Carbon|null $submitted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Invoice extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'document_id',
        'supplier_name',
        'invoice_number',
        'issue_date',
        'due_date',
        'total',
        'tax',
        'status',
        'kind',
        'approval_status',
    ];

    protected $attributes = [
        'status' => 'pending',
        'kind' => 'invoice',
        'approval_status' => 'not_submitted',
    ];

    protected static function booted(): void
    {
        // Normalised copies of the supplier and number, kept in sync for fast duplicate lookups.
        static::saving(function (Invoice $invoice): void {
            $invoice->supplier_key = InvoiceKeys::supplier($invoice->supplier_name);
            $invoice->number_key = InvoiceKeys::number($invoice->invoice_number);
        });

        // A new due date deserves its own reminders.
        static::updated(function (Invoice $invoice): void {
            if ($invoice->wasChanged('due_date')) {
                SentReminder::withoutGlobalScopes()
                    ->where('remindable_type', $invoice->getMorphClass())
                    ->where('remindable_id', $invoice->getKey())
                    ->delete();
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'due_date' => 'date',
            'status' => InvoiceStatus::class,
            'total_cents' => 'integer',
            'tax_cents' => 'integer',
            'total' => MoneyCast::class.':total_cents,currency',
            'tax' => MoneyCast::class.':tax_cents,currency',
            'approved_at' => 'datetime',
            'paid_at' => 'datetime',
            'kind' => InvoiceKind::class,
            'payment_method' => PaymentMethod::class,
            'approval_status' => ApprovalStatus::class,
            'submitted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return HasMany<InvoiceApproval, $this> */
    public function approvals(): HasMany
    {
        return $this->hasMany(InvoiceApproval::class);
    }

    /** @return HasOne<InvoiceApproval, $this> */
    public function latestApproval(): HasOne
    {
        return $this->hasOne(InvoiceApproval::class)->latestOfMany();
    }

    /** @return MorphMany<Task, $this> */
    public function tasks(): MorphMany
    {
        return $this->morphMany(Task::class, 'taskable');
    }

    /** @param Builder<self> $query */
    public function scopeOutstanding(Builder $query): void
    {
        $query->where('status', '!=', InvoiceStatus::Paid->value);
    }

    /** @param Builder<self> $query */
    public function scopeOverdue(Builder $query, ?CarbonInterface $today = null): void
    {
        $this->scopeOutstanding($query);

        $query->whereNotNull('due_date')
            ->whereDate('due_date', '<', ($today ?? now())->toDateString());
    }

    public function isOverdue(?CarbonInterface $today = null): bool
    {
        return $this->status->isOpen()
            && $this->due_date !== null
            && $this->due_date->lt(($today ?? now())->startOfDay());
    }

    /**
     * Unpaid invoices nobody has approved yet. Receipts never need approval.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingApproval(Builder $query): void
    {
        $this->scopeOutstanding($query);

        $query
            ->whereNull('approved_at')
            ->where('kind', InvoiceKind::Invoice->value);
    }

    public function isReceipt(): bool
    {
        return $this->kind === InvoiceKind::Receipt;
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    /** A sent-back invoice must be fixed and resubmitted before anyone approves it. */
    public function canBeApproved(): bool
    {
        return ! $this->isReceipt()
            && $this->status->isOpen()
            && ! $this->isApproved()
            && $this->approval_status !== ApprovalStatus::Rejected;
    }

    public function canBeRejected(): bool
    {
        return ! $this->isReceipt()
            && $this->status->isOpen()
            && $this->approval_status === ApprovalStatus::Submitted;
    }

    /** Details can change until approval is requested, and again after it's sent back. */
    public function isEditable(): bool
    {
        return ! $this->isReceipt()
            && $this->status->isOpen()
            && in_array($this->approval_status, [ApprovalStatus::NotSubmitted, ApprovalStatus::Rejected], true);
    }

    /** Submitting is allowed exactly when editing is: before approval is requested, or after it's sent back. */
    public function canBeSubmitted(): bool
    {
        return $this->isEditable();
    }

    /** Payment needs approval first: a simple control against paying unchecked invoices. */
    public function canBePaid(): bool
    {
        return ! $this->isReceipt() && $this->status->isOpen() && $this->isApproved();
    }

    public function canUndoPayment(): bool
    {
        return ! $this->isReceipt() && $this->status === InvoiceStatus::Paid;
    }

    /** Whole days until the due date in Nairobi time (negative = overdue), or null with no due date. */
    public function daysUntilDue(): ?int
    {
        if ($this->due_date === null) {
            return null;
        }

        // Compare plain dates, so the server's timezone can't shift the answer by a day.
        $today = CarbonImmutable::parse(now(config('documind.display_timezone'))->toDateString());
        $due = CarbonImmutable::parse($this->due_date->toDateString());

        return (int) round($today->diffInDays($due, false));
    }
}
