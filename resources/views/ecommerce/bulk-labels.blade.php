<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Shipping Labels ({{ $orders->count() }})</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Arial, sans-serif; margin: 0; padding: 16px; color: #0f172a; background: #f8fafc; }
        .toolbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; padding: 12px 16px; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; }
        .btn { background: #4f46e5; color: #fff; border: none; padding: 8px 16px; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 13px; }
        .grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
        .label { background: #fff; border: 2px solid #0f172a; border-radius: 6px; padding: 12px; font-size: 12px; page-break-inside: avoid; }
        .header { display: flex; justify-content: space-between; border-bottom: 1px solid #cbd5e1; padding-bottom: 6px; margin-bottom: 8px; }
        .store { font-weight: 800; font-size: 14px; }
        .order-no { font-family: monospace; font-weight: 700; font-size: 12px; text-align: right; }
        .section { margin-bottom: 8px; }
        .muted { color: #64748b; font-size: 10px; text-transform: uppercase; font-weight: 700; }
        .cod { font-size: 16px; font-weight: 800; background: #f1f5f9; padding: 6px 8px; border-radius: 4px; display: flex; justify-content: space-between; align-items: center; margin-top: 8px; }
        .items { margin: 4px 0 0; padding-left: 16px; font-size: 11px; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .grid { gap: 8px; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <strong>{{ $orders->count() }} Shipping Label(s) Ready</strong>
        <button class="btn" onclick="window.print()">Print Labels</button>
    </div>

    <div class="grid">
        @foreach($orders as $order)
            @php
                $addr = $order->shipping_address;
                $addrText = is_array($addr)
                    ? implode(', ', array_filter([$addr['street'] ?? null, $addr['city'] ?? null, $addr['postal_code'] ?? null]))
                    : ($order->customer?->address ?? '');
                $codDue = $order->payment_status === 'paid' ? 0 : max(0, (float) $order->total_amount - (float) $order->paid_amount);
            @endphp
            <div class="label">
                <div class="header">
                    <div>
                        <div class="store">{{ $storeName }}</div>
                        @if($storePhone)<div style="font-size:11px;color:#475569;">{{ $storePhone }}</div>@endif
                    </div>
                    <div class="order-no">
                        <div>{{ $order->order_number }}</div>
                        <div style="font-size:10px;color:#64748b;">{{ $order->order_date?->format('Y-m-d') ?? $order->order_date }}</div>
                    </div>
                </div>

                <div class="section">
                    <div class="muted">Deliver To</div>
                    <div style="font-weight:700;font-size:13px;">{{ $order->customer?->name ?? 'Guest' }}</div>
                    <div style="font-weight:700;">{{ $order->customer?->phone ?? '' }}</div>
                    <div style="margin-top:2px;">{{ $addrText }}</div>
                </div>

                @if($order->courier_tracking_code || $order->order_tracking_code)
                    <div class="section" style="font-family:monospace;font-size:11px;">
                        <span class="muted">Tracking:</span>
                        {{ $order->courier_tracking_code ?: $order->order_tracking_code }}
                        @if($order->courier_provider) ({{ strtoupper($order->courier_provider) }}) @endif
                    </div>
                @endif

                <div class="section">
                    <div class="muted">Items ({{ (int) $order->items->sum('quantity') }})</div>
                    <ul class="items">
                        @foreach($order->items as $item)
                            <li>{{ $item->product?->name ?? 'Product' }} &times; {{ (int) $item->quantity }}</li>
                        @endforeach
                    </ul>
                </div>

                @if($order->notes)
                    <div class="section" style="font-size:10px;color:#334155;">
                        <strong>Note:</strong> {{ $order->notes }}
                    </div>
                @endif

                <div class="cod">
                    <span>{{ $codDue > 0 ? 'COD AMOUNT' : 'PAID' }}</span>
                    <span>{{ $currencySymbol }}{{ number_format($codDue, 2) }}</span>
                </div>
            </div>
        @endforeach
    </div>
</body>
</html>
