<?php

declare(strict_types=1);

namespace App\Agreements;

use App\Models\Contract;
use Carbon\CarbonImmutable;

/** Moves auto-renewing contracts whose term has ended into their next term. Every business (console). */
final class ContractRenewals
{
    public function run(CarbonImmutable $today): int
    {
        $renewed = 0;

        Contract::withoutGlobalScopes()
            ->whereNull('cancelled_at')
            ->where('auto_renews', true)
            ->where('renewal_months', '>', 0)
            ->whereNotNull('end_date')
            ->where('end_date', '<', $today->toDateString())
            ->lazyById(200)
            ->each(function (Contract $contract) use ($today, &$renewed): void {
                $start = $contract->start_date;
                $end = $contract->end_date;

                while ($end < $today) {
                    $start = $end->addDay();
                    $end = $end->addMonthsNoOverflow($contract->renewal_months);
                }

                $contract->update(['start_date' => $start, 'end_date' => $end]);
                $renewed++;
            });

        return $renewed;
    }
}
