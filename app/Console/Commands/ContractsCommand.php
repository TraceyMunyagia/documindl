<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Agreements\ContractReminders;
use App\Agreements\ContractRenewals;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class ContractsCommand extends Command
{
    protected $signature = 'documind:contracts';

    protected $description = 'Roll auto-renewing contracts into their next term, then send notice and expiry reminders';

    public function handle(ContractRenewals $renewals, ContractReminders $reminders): int
    {
        $today = CarbonImmutable::parse(now(config('documind.display_timezone'))->toDateString());

        $renewed = $renewals->run($today);  // first, so reminders are about the new term
        $sent = $reminders->send($today);

        $this->info("Renewed {$renewed} contracts and sent {$sent} reminders.");

        return self::SUCCESS;
    }
}
