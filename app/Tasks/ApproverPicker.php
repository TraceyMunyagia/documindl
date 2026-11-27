<?php

declare(strict_types=1);

namespace App\Tasks;

use App\Enums\ApprovalStatus;
use App\Enums\BusinessRole;
use App\Enums\TaskStatus;
use App\Models\Business;
use App\Models\Invoice;
use App\Models\Scopes\BusinessScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;

final class ApproverPicker
{
    /** @return Collection<int, User> the business's owners and managers, except $except */
    public function approvers(Business $business, ?User $except = null): Collection
    {
        return $business->members()
            ->wherePivotIn('role', [BusinessRole::Owner->value, BusinessRole::Manager->value])
            ->when($except, fn ($query, User $user) => $query->where('users.id', '!=', $user->getKey()))
            ->orderBy('users.id')
            ->get();
    }

    /**
     * The approver with the fewest open tasks, managers before the owner.
     * The submitter themselves only when nobody else can approve.
     */
    public function pick(Business $business, User $submitter): User
    {
        $candidates = $this->approvers($business, $submitter);

        if ($candidates->isEmpty()) {
            return $submitter;
        }

        $openTasks = Task::withoutGlobalScope(BusinessScope::class)
            ->where('business_id', $business->getKey())
            ->where('status', '!=', TaskStatus::Done->value)
            ->whereIn('assigned_to', $candidates->modelKeys())
            ->selectRaw('assigned_to, count(*) as open_count')
            ->groupBy('assigned_to')
            ->pluck('open_count', 'assigned_to');

        return $candidates
            ->sort(fn (User $a, User $b): int => $this->rank($a, $openTasks) <=> $this->rank($b, $openTasks))
            ->first();
    }

    /** Four eyes: managers and owners decide, but not on their own request when someone else could. */
    public function mayDecide(User $user, Invoice $invoice): bool
    {
        if (! ($user->roleIn($invoice->business_id)?->canManage() ?? false)) {
            return false;
        }

        $ownSubmission = $invoice->approval_status === ApprovalStatus::Submitted
            && $invoice->submitted_by === $user->getKey();

        return ! $ownSubmission || $this->approvers($invoice->business, $user)->isEmpty();
    }

    /**
     * @param  BaseCollection<array-key, mixed>  $openTasks  open task count per user ID
     * @return array{int, int, int} open tasks, owner last, then whoever joined first
     */
    private function rank(User $user, BaseCollection $openTasks): array
    {
        return [
            (int) ($openTasks[$user->getKey()] ?? 0),
            $user->membership->role === BusinessRole::Owner ? 1 : 0,
            $user->getKey(),
        ];
    }
}
