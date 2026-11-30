<?php

declare(strict_types=1);

namespace App\Reports;

use App\Models\Contract;
use Carbon\CarbonImmutable;

/** The contract register: every contract with its status as of today. */
final class ContractExport
{
    public function __construct(private CarbonImmutable $today) {}

    /** @return list<string> */
    public function header(): array
    {
        return [
            'Title', 'With', 'Reference', 'Status', 'Starts', 'Ends', 'Auto-renews', 'Renewal months', 'Notice days',
            'Give notice by', 'Billing', 'Currency', 'Value', 'Responsible', 'Link',
        ];
    }

    /** @return \Generator<list<mixed>> */
    public function rows(): \Generator
    {
        $query = Contract::query()->with('owner:id,name')->orderByRaw('end_date asc nulls last')->orderBy('id');

        foreach ($query->lazy(500) as $contract) {
            yield [
                $contract->title,
                $contract->counterparty,
                $contract->reference,
                $contract->statusLabel($this->today),
                $contract->start_date,
                $contract->end_date,
                $contract->auto_renews,
                $contract->renewal_months,
                $contract->notice_days,
                $contract->auto_renews ? $contract->noticeDeadline() : null,
                $contract->billing_period?->label(),
                $contract->currency,
                Csv::amount($contract->value_cents),
                $contract->owner?->name,
                route('contracts.show', $contract),
            ];
        }
    }
}
