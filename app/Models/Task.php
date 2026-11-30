<?php

namespace App\Models;

use App\Enums\TaskKind;
use App\Enums\TaskStatus;
use App\Models\Concerns\BelongsToBusiness;
use App\Observers\TaskObserver;
use Carbon\CarbonImmutable;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $business_id
 * @property int|null $created_by
 * @property int|null $assigned_to
 * @property string|null $taskable_type
 * @property int|null $taskable_id
 * @property string $title
 * @property string|null $description
 * @property TaskStatus $status
 * @property TaskKind $kind
 * @property int|null $completed_by
 * @property Carbon|null $due_date
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[ObservedBy([TaskObserver::class])]
class Task extends Model
{
    use BelongsToBusiness;

    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    protected $fillable = [
        'business_id',
        'created_by',
        'assigned_to',
        'taskable_type',
        'taskable_id',
        'title',
        'description',
        'status',
        'due_date',
        'completed_at',
        'kind',
        'completed_by',
    ];

    protected $attributes = [
        'status' => 'open',
        'kind' => 'general',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'due_date' => 'date',
            'completed_at' => 'datetime',
            'kind' => TaskKind::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return MorphTo<Model, $this> */
    public function taskable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /** @param  Builder<self>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', '!=', TaskStatus::Done->value);
    }

    public function isOpen(): bool
    {
        return $this->status !== TaskStatus::Done;
    }

    public function isAutomatic(): bool
    {
        return $this->kind->isAutomatic();
    }

    /**
     * Shared by TaskPolicy and the Tasks page, which checks many rows at once
     * and so passes in the user's role instead of looking it up per row.
     */
    public function isChangeableBy(User $user, bool $userCanManage): bool
    {
        return ! $this->isAutomatic()
            && ($this->assigned_to === $user->getKey() || $this->created_by === $user->getKey() || $userCanManage);
    }

    /** Whole days until due in Nairobi time (negative = overdue), or null with no due date. */
    public function daysUntilDue(): ?int
    {
        if ($this->due_date === null) {
            return null;
        }

        $today = CarbonImmutable::parse(now(config('documind.display_timezone'))->toDateString());

        return (int) round($today->diffInDays(CarbonImmutable::parse($this->due_date->toDateString()), false));
    }
}
