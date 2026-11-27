<?php

namespace App\Console\Commands;

use App\Actions\Invoices\SyncOverdueInvoices;
use App\Models\Business;
use Illuminate\Console\Command;

class SyncOverdueCommand extends Command
{
    protected $signature = 'documind:sync-overdue {--business= : Only this business ID}';

    protected $description = 'Mark unpaid invoices past their due date as overdue (and undo it when a due date moves later)';

    public function handle(SyncOverdueInvoices $sync): int
    {
        $businesses = Business::query()
            ->when($this->option('business'), fn ($query, $id) => $query->whereKey((int) $id))
            ->orderBy('id')
            ->get();

        $rows = $businesses->map(function (Business $business) use ($sync): array {
            $result = $sync->handle($business);

            return [$business->name, $result['overdue'], $result['restored']];
        });

        $this->table(['Business', 'Now overdue', 'No longer overdue'], $rows);

        return self::SUCCESS;
    }
}
