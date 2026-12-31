<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class OnlineCustomersExport implements FromCollection, WithHeadings, WithMapping, ShouldAutoSize, WithStyles
{
    public function __construct(private Collection $customers)
    {
    }

    public function collection(): Collection
    {
        return $this->customers;
    }

    public function headings(): array
    {
        return [
            'ID',
            'Name',
            'Phone',
            'Email',
            'Address',
            'Total Orders',
            'Delivered Orders',
            'Cancelled Orders',
            'Total Spent',
            'Last Order Date',
        ];
    }

    public function map($customer): array
    {
        return [
            $customer->id,
            $customer->name,
            $customer->phone ?: '-',
            $customer->email ?: '-',
            $customer->address ?: '-',
            (int) ($customer->orders_count ?? 0),
            (int) ($customer->completed_orders_count ?? 0),
            (int) ($customer->cancelled_orders_count ?? 0),
            round((float) ($customer->total_spent ?? 0), 2),
            $customer->last_order_date ? substr((string) $customer->last_order_date, 0, 10) : '-',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
