<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Online Customers Report</title>
    <style>
        @page {
            @if($team && ($bgPath = $team->getReportBgAbsolutePath()))
                background: url('{{ $bgPath }}') no-repeat 0 0;
                background-image-resize: 6;
            @endif
            margin-top: {{ $team?->report_bg_path ? ($team->report_margin_top ?? 42) : 12 }}mm;
            margin-bottom: {{ $team?->report_bg_path ? ($team->report_margin_bottom ?? 25) : 12 }}mm;
            margin-left: 12mm;
            margin-right: 12mm;
        }
        body { font-family: Arial, sans-serif; font-size: 9px; color: #0f172a; margin: 0; padding: 0; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #1e293b; color: #ffffff; font-size: 9px; text-transform: uppercase; padding: 7px 6px; text-align: left; }
        table.data td { border-bottom: 1px solid #e2e8f0; padding: 6px; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #f8fafc; }
        .text-center { text-align: center; }
        .mono { font-family: monospace; }
    </style>
</head>
<body>
    @if(!$team?->report_bg_path)
        <div style="margin-bottom: 12px; padding-bottom: 8px; border-bottom: 1px solid #cbd5e1;">
            <table style="width: 100%; border-collapse: collapse;">
                <tr>
                    <td style="font-size: 14px; font-weight: bold; color: #0f172a;">{{ $storeName }}</td>
                    <td style="text-align: right; font-size: 11px; font-weight: bold; color: #334155;">Online Customers Report</td>
                </tr>
                <tr>
                    <td style="font-size: 9px; color: #64748b;">Total Customers: {{ $customers->count() }}</td>
                    <td style="text-align: right; font-size: 9px; color: #64748b;">Generated: {{ now()->format('d M Y, h:i A') }}</td>
                </tr>
            </table>
        </div>
    @endif
    <table class="data">
        <thead>
            <tr>
                <th style="width: 5%;">#</th>
                <th style="width: 22%;">NAME</th>
                <th style="width: 15%;">PHONE</th>
                <th style="width: 24%;">EMAIL</th>
                <th style="width: 25%;">ADDRESS</th>
                <th class="text-center" style="width: 9%;">ORDERS</th>
            </tr>
        </thead>
        <tbody>
            @forelse($customers as $i => $c)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $c->name }}</strong></td>
                    <td class="mono">{{ $c->phone ?: '-' }}</td>
                    <td>{{ $c->email ?: '-' }}</td>
                    <td>{{ $c->address ?: '-' }}</td>
                    <td class="text-center"><strong>{{ (int) $c->orders_count }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center" style="padding: 18px; color: #64748b;">No online customers found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
