<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\TaskKind;
use App\Exceptions\InvoiceActionException;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\User;
use App\Tasks\InvoiceTasks;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

final class RecordPayment
{
    public function __construct(private InvoiceTasks $tasks) {}

    public function handle(
        Invoice $invoice,
        User $payer,
        DateTimeInterface $paidOn,
        PaymentMethod $method,
        ?string $reference = null,
    ): Invoice {
        $reference = trim((string) $reference) ?: null;

        return DB::transaction(function () use ($invoice, $payer, $paidOn, $method, $reference): Invoice {
            $locked = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->canBePaid()) {
                throw InvoiceActionException::cannotPay();
            }

            $locked->forceFill([
                'status' => InvoiceStatus::Paid,
                'paid_at' => $paidOn,
                'paid_by' => $payer->getKey(),
                'payment_method' => $method,
                'payment_reference' => $reference,
            ])->save();

            AuditLog::record('invoice.paid', $locked, [
                'paid_on' => $paidOn->format('Y-m-d'),
                'method' => $method->value,
                'reference' => $reference,
            ]);

            $this->tasks->close($locked, $payer, TaskKind::Pay);

            return $locked;
        });
    }
}
