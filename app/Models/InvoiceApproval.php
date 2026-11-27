<?php

namespace App\Models;

use App\Enums\ApprovalDecision;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One request for approval, and the decision on it.
 *
 * @property int $id
 * @property int $business_id
 * @property int $invoice_id
 * @property int|null $submitted_by
 * @property Carbon $submitted_at
 * @property string|null $note
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property ApprovalDecision|null $decision
 * @property string|null $comment
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class InvoiceApproval extends Model
{
    use BelongsToBusiness;

    protected $fillable = [
        'business_id',
        'invoice_id',
        'submitted_by',
        'submitted_at',
        'note',
        'decided_by',
        'decided_at',
        'decision',
        'comment',
    ];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'decision' => ApprovalDecision::class,
        ];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isDecided(): bool
    {
        return $this->decided_at !== null;
    }

    /** Decides the open request, or records a new one when a manager approves without a request. */
    public static function recordDecision(Invoice $invoice, User $decider, ApprovalDecision $decision, ?string $comment): self
    {
        $approval = self::query()
            ->where('invoice_id', $invoice->getKey())
            ->whereNull('decided_at')
            ->latest('id')
            ->first()
            ?? new self([
                'business_id' => $invoice->business_id,
                'invoice_id' => $invoice->getKey(),
                'submitted_by' => $decider->getKey(),
                'submitted_at' => now(),
            ]);

        $approval->fill([
            'decided_by' => $decider->getKey(),
            'decided_at' => now(),
            'decision' => $decision,
            'comment' => $comment,
        ])->save();

        return $approval;
    }
}
