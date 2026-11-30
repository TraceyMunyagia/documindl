<?php

namespace App\Console\Commands;

use App\Actions\Invoices\SyncOverdueInvoices;
use App\Models\Business;
use App\Reminders\DueDateReminders;
use Illuminate\Console\Command;

class SendRemindersCommand extends Command
{
    protected $signature = 'documind:send-reminders {--business= : Only this business ID}';

    protected $description = 'Bring overdue statuses up to date, then send due-date reminders for invoices and tasks';

    public function handle(SyncOverdueInvoices $sync, DueDateReminders $reminders): int
    {
        $rows = Business::query()
            ->when($this->option('business'), fn ($query, $id) => $query->whereKey((int) $id))
            ->orderBy('id')
            ->get()
            ->map(function (Business $business) use ($sync, $reminders): array {
                $synced = $sync->handle($business);
                $sent = $reminders->run($business);

                return [$business->name, $synced['overdue'], $sent['invoices'], $sent['tasks']];
            });

        $this->table(['Business', 'Newly overdue', 'Invoice reminders sent', 'Task reminders sent'], $rows);

        return self::SUCCESS;
    }
}
