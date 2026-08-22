<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class OrdersExport implements FromQuery, ShouldAutoSize, ShouldQueue, WithHeadings, WithMapping
{
    /** @param  array<string, mixed>  $filters */
    public function __construct(private readonly array $filters = []) {}

    public function query(): Builder
    {
        return Order::query()
            ->with(['customer', 'payment', 'shipment.shippingMethod'])
            ->when($this->filters['search'] ?? null, function ($query, $search): void {
                $query->where('reference_number', 'like', sprintf('%%%s%%', $search))
                    ->orWhereHas('customer', fn ($q) => $q->where('first_name', 'like', sprintf('%%%s%%', $search))
                        ->orWhere('email', 'like', sprintf('%%%s%%', $search)));
            })
            ->when($this->filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($this->filters['date_from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($this->filters['date_to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))->latest();
    }

    /** @return string[] */
    public function headings(): array
    {
        return [
            'Reference', 'Status', 'Customer Name', 'Customer Email',
            'Subtotal', 'Discount', 'Shipping', 'Total', 'Currency',
            'Payment Provider', 'Payment Status', 'Shipping Method',
            'Tracking Number', 'Created At',
        ];
    }

    /** @param Order $row */
    public function map(mixed $row): array
    {
        return [
            $row->reference_number,
            (string) $row->status,
            $row->customer?->first_name.' '.$row->customer?->last_name,
            $row->customer?->email,
            number_format($row->subtotal / 100, 2),
            number_format($row->discount_amount / 100, 2),
            number_format($row->shipping_cost / 100, 2),
            number_format($row->total / 100, 2),
            $row->currency_code,
            $row->payment?->provider,
            $row->payment?->status,
            $row->shipment?->shippingMethod?->name,
            $row->shipment?->tracking_number,
            $row->created_at->toDateTimeString(),
        ];
    }
}
