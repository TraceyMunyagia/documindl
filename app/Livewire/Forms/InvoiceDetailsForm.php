<?php

namespace App\Livewire\Forms;

use App\Models\Invoice;
use App\ValueObjects\Money;
use Closure;
use Livewire\Form;

class InvoiceDetailsForm extends Form
{
    public string $supplier = '';

    public string $number = '';

    public string $issueDate = '';

    public string $dueDate = '';

    public string $total = '';

    public string $tax = '';

    public function setFrom(Invoice $invoice): void
    {
        $this->supplier = $invoice->supplier_name;
        $this->number = $invoice->invoice_number;
        $this->issueDate = $invoice->issue_date->toDateString();
        $this->dueDate = (string) $invoice->due_date?->toDateString();
        $this->total = number_format($invoice->total_cents / 100, 2, '.', '');
        $this->tax = $invoice->tax_cents === null ? '' : number_format($invoice->tax_cents / 100, 2, '.', '');
    }

    /** @return list<string> the columns that changed */
    public function save(Invoice $invoice): array
    {
        $this->supplier = trim(preg_replace('/\s+/u', ' ', $this->supplier) ?? '');
        $this->number = trim($this->number);
        $this->total = preg_replace('/[^\d.]/', '', $this->total) ?? '';
        $this->tax = preg_replace('/[^\d.]/', '', $this->tax) ?? '';

        $amount = 'regex:/^\d{1,12}(\.\d{1,2})?$/';

        $this->validate([
            'supplier' => ['required', 'string', 'max:255'],
            'number' => ['required', 'string', 'max:100'],
            'issueDate' => ['required', 'date_format:Y-m-d'],
            'dueDate' => ['required', 'date_format:Y-m-d', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && $this->issueDate !== '' && $value < $this->issueDate) {
                    $fail("The due date can't be before the issue date.");
                }
            }],
            'total' => ['required', $amount, 'not_regex:/^0+(\.0+)?$/'],
            'tax' => ['nullable', $amount, function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== '' && $this->total !== '' && (float) $value > (float) $this->total) {
                    $fail("The tax can't be more than the total.");
                }
            }],
        ], [
            'total.regex' => 'Enter the total as a number, e.g. 13660.16.',
            'total.not_regex' => 'The total must be more than zero.',
            'tax.regex' => 'Enter the tax as a number, e.g. 1884.16.',
        ], [
            'number' => 'invoice number',
            'issueDate' => 'issue date',
            'dueDate' => 'due date',
        ]);

        $invoice->fill([
            'supplier_name' => $this->supplier,
            'invoice_number' => $this->number,
            'issue_date' => $this->issueDate,
            'due_date' => $this->dueDate,
            'total' => Money::fromDecimal($this->total, $invoice->currency),
            'tax' => $this->tax === '' ? null : Money::fromDecimal($this->tax, $invoice->currency),
        ]);

        $changed = array_keys($invoice->getDirty());
        $invoice->save();

        return $changed;
    }
}
