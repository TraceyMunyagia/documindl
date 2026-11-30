<?php

declare(strict_types=1);

namespace App\Enums;

/** Every question DocuMind can answer. Gemini must pick one of these; it can never invent a query. */
enum InsightIntent: string
{
    case SpendingTotal = 'spending_total';
    case SpendingByCategory = 'spending_by_category';
    case TopSuppliers = 'top_suppliers';
    case SpendingTrend = 'spending_trend';
    case SupplierSpending = 'supplier_spending';
    case OverdueInvoices = 'overdue_invoices';
    case UpcomingInvoices = 'upcoming_invoices';
    case AwaitingApproval = 'awaiting_approval';
    case OutstandingTotal = 'outstanding_total';
    case Unsupported = 'unsupported';

    public function label(): string
    {
        return match ($this) {
            self::SpendingTotal => 'Total spending',
            self::SpendingByCategory => 'Spending by category',
            self::TopSuppliers => 'Top suppliers',
            self::SpendingTrend => 'Spending over time',
            self::SupplierSpending => 'Spending with a supplier',
            self::OverdueInvoices => 'Overdue invoices',
            self::UpcomingInvoices => 'Invoices due soon',
            self::AwaitingApproval => 'Waiting for approval',
            self::OutstandingTotal => 'Total owed',
            self::Unsupported => 'Not supported yet',
        };
    }

    /** What Gemini is told each intent means. */
    public function description(): string
    {
        return match ($this) {
            self::SpendingTotal => 'How much was spent in a period, optionally for one category or invoice status.',
            self::SpendingByCategory => 'Spending in a period split by category.',
            self::TopSuppliers => 'The suppliers with the most spending in a period. Use limit for "top N".',
            self::SpendingTrend => 'How spending changed over time in a period (by day, week or month).',
            self::SupplierSpending => 'Spending with one named supplier in a period, and its invoices. Needs supplier.',
            self::OverdueInvoices => 'Unpaid invoices past their due date, right now.',
            self::UpcomingInvoices => 'Unpaid invoices due in the next N days (days, default 7).',
            self::AwaitingApproval => 'Invoices waiting for someone to approve them, right now.',
            self::OutstandingTotal => 'How much is owed in total right now (all unpaid invoices).',
            self::Unsupported => 'Anything else, including requests to change or delete data.',
        };
    }

    /** Spending intents look at a period; the others describe "right now". */
    public function usesPeriod(): bool
    {
        return in_array($this, [
            self::SpendingTotal, self::SpendingByCategory, self::TopSuppliers, self::SpendingTrend, self::SupplierSpending,
        ], true);
    }
}
