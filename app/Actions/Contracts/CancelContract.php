<?php

declare(strict_types=1);

namespace App\Actions\Contracts;

use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\User;

final class CancelContract
{
    public function handle(Contract $contract, User $user): Contract
    {
        if ($contract->isCancelled()) {
            return $contract;
        }

        $contract->update(['cancelled_at' => now(), 'cancelled_by' => $user->id]);
        AuditLog::record('contract.cancelled', $contract, ['title' => $contract->title]);

        return $contract;
    }
}
