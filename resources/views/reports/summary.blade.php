@php
    $money = fn (int $cents): string => (new \App\ValueObjects\Money($cents, $currency))->format();
    $categoryTotal = max(1, array_sum(array_column($byCategory, 'cents')));
    $categoryMax = max(1, ...array_column($byCategory, 'cents') ?: [1]);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Spending summary – {{ $business->name }}</title>
    <style>
        @page { margin: 30mm 16mm 20mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #27272a; }
        header { position: fixed; top: -22mm; left: 0; right: 0; border-bottom: 2px solid #4f46e5; padding-bottom: 6px; }
        footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 8pt; color: #71717a; text-align: center; }
        h1 { font-size: 16pt; margin: 0 0 2px; }
        h2 { font-size: 11pt; margin: 0 0 6px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 5px 6px; text-align: left; vertical-align: top; }
        thead th { font-size: 8pt; color: #71717a; text-transform: uppercase; border-bottom: 1px solid #d4d4d8; }
        tbody td { border-bottom: 1px solid #f4f4f5; }
        .num { text-align: right; }
        .muted { color: #71717a; }
        .section { margin-top: 20px; page-break-inside: avoid; }
        .cards td { width: 25%; border: 1px solid #e4e4e7; padding: 8px 10px; }
        .card-label { font-size: 8pt; color: #71717a; }
        .card-value { font-size: 12pt; font-weight: bold; margin-top: 2px; }
        .track { background: #f4f4f5; height: 6px; width: 100%; }
        .bar { background: #6366f1; height: 6px; }
    </style>
</head>
<body>
    <header>
        <table>
            <tr>
                <td><strong style="font-size: 12pt;">{{ $business->name }}</strong><br><span class="muted">Spending summary</span></td>
                <td class="num muted">DocuMind<br>Generated {{ $generated }}</td>
            </tr>
        </table>
    </header>

    <footer>Prepared for {{ $business->name }}. Figures are by issue date and match the DocuMind dashboard.</footer>

    <main>
        <h1>{{ $period }}</h1>
        <p class="muted" style="margin-top: 0;">{{ $filterLine }}</p>

        <table class="cards section">
            <tr>
                @foreach ($cards as $card)
                    <td>
                        <div class="card-label">{{ $card['label'] }}</div>
                        <div class="card-value">{{ $card['value'] }}</div>
                    </td>
                @endforeach
            </tr>
        </table>

        @if ($otherCurrencies)
            <p class="muted">Breakdowns below are in {{ $currency }}. Also in this period: {{ $otherCurrencies }}.</p>
        @endif

        <div class="section">
            <h2>By category</h2>
            @if ($byCategory === [])
                <p class="muted">No spending in this period.</p>
            @else
                <table>
                    <thead><tr><th>Category</th><th style="width: 35%;"></th><th class="num">Share</th><th class="num">Amount</th></tr></thead>
                    <tbody>
                        @foreach ($byCategory as $row)
                            <tr>
                                <td>{{ $row['name'] }}</td>
                                <td><div class="track"><div class="bar" style="width: {{ round($row['cents'] / $categoryMax * 100, 1) }}%;"></div></div></td>
                                <td class="num">{{ round($row['cents'] / $categoryTotal * 100) }}%</td>
                                <td class="num">{{ $money($row['cents']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="section">
            <h2>Top suppliers</h2>
            @if ($suppliers === [])
                <p class="muted">No suppliers in this period.</p>
            @else
                <table>
                    <thead><tr><th>Supplier</th><th>Invoices</th><th class="num">Amount</th></tr></thead>
                    <tbody>
                        @foreach ($suppliers as $row)
                            <tr><td>{{ $row['name'] }}</td><td>{{ $row['meta'] }}</td><td class="num">{{ $money($row['cents']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        @if ($trend !== [])
            <div class="section">
                <h2>Spending by {{ $bucket }}</h2>
                <table>
                    <thead><tr><th>{{ ucfirst($bucket) }}</th><th class="num">Amount</th></tr></thead>
                    <tbody>
                        @foreach ($trend as $point)
                            <tr><td>{{ $point['label'] }}</td><td class="num">{{ $money($point['cents']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="section">
            <h2>Right now</h2>
            <table>
                <tbody>
                    <tr><td>Owed on unpaid invoices</td><td class="num"><strong>{{ $owed }}</strong></td></tr>
                    <tr><td>Of which overdue</td><td class="num">{{ $overdue }}</td></tr>
                </tbody>
            </table>
        </div>

        @if ($contracts->isNotEmpty())
            <div class="section">
                <h2>Contracts ending or renewing in the next 60 days</h2>
                <table>
                    <thead><tr><th>Contract</th><th>With</th><th>Ends</th><th>Give notice by</th></tr></thead>
                    <tbody>
                        @foreach ($contracts as $contract)
                            <tr>
                                <td>{{ $contract->title }}</td>
                                <td>{{ $contract->counterparty }}</td>
                                <td>{{ $contract->end_date->format('j M Y') }}</td>
                                <td>{{ $contract->auto_renews ? ($contract->noticeDeadline()?->format('j M Y') ?? '—') : 'Does not renew' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </main>
</body>
</html>
