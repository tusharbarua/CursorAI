<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\DeliveryChallan;
use App\Modules\Sales\Models\DeliveryChallanLine;
use App\Modules\Sales\Models\QuotationTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DeliveryChallanService
{
    public function generateNumber(int $organizationId): string
    {
        $year = now()->format('Y');
        $prefix = "DC-{$year}-";

        $last = DeliveryChallan::withTrashed()
            ->where('organization_id', $organizationId)
            ->where('challan_number', 'like', "{$prefix}%")
            ->orderByDesc('challan_number')
            ->value('challan_number');

        $next = 1;
        if ($last && preg_match('/-(\d{5})$/', $last, $matches)) {
            $next = (int) $matches[1] + 1;
        }

        return $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = DeliveryChallan::query()
            ->where('organization_id', $organizationId)
            ->with(['customer']);

        if ($search = $filters['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $q->where('challan_number', 'ilike', "%{$search}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'ilike', "%{$search}%"));
            });
        }

        if ($status = $filters['status'] ?? null) {
            $query->where('status', $status);
        }

        if ($customerId = $filters['customer_id'] ?? null) {
            $query->where('customer_id', $customerId);
        }

        return $query->orderByDesc('challan_date')->paginate($perPage);
    }

    public function create(int $organizationId, int $userId, array $data): DeliveryChallan
    {
        return DB::transaction(function () use ($organizationId, $data) {
            $lines = $data['lines'] ?? [];
            unset($data['lines']);

            $data['organization_id'] = $organizationId;
            $data['challan_number'] = $data['challan_number'] ?? $this->generateNumber($organizationId);
            $data['status'] = $data['status'] ?? 'draft';

            $challan = DeliveryChallan::create($data);
            $this->syncLines($challan, $lines);

            return $this->loadFull($challan);
        });
    }

    public function update(DeliveryChallan $challan, array $data): DeliveryChallan
    {
        if ($challan->status !== 'draft') {
            throw new InvalidArgumentException('Only draft delivery challans can be updated.');
        }

        return DB::transaction(function () use ($challan, $data) {
            $lines = $data['lines'] ?? null;
            unset($data['lines']);

            $challan->update($data);

            if ($lines !== null) {
                $this->syncLines($challan, $lines);
            }

            return $this->loadFull($challan->fresh());
        });
    }

    public function delete(DeliveryChallan $challan): void
    {
        if ($challan->status !== 'draft') {
            throw new InvalidArgumentException('Only draft delivery challans can be deleted.');
        }

        $challan->delete();
    }

    public function dispatch(DeliveryChallan $challan, int $userId, array $data = []): DeliveryChallan
    {
        if ($challan->status !== 'draft') {
            throw new InvalidArgumentException('Only draft challans can be dispatched.');
        }

        $challan->update(array_merge([
            'status' => 'dispatched',
            'dispatched_by' => $userId,
            'vehicle_no' => $data['vehicle_no'] ?? $challan->vehicle_no,
            'driver_name' => $data['driver_name'] ?? $challan->driver_name,
        ], collect($data)->only(['delivery_address', 'notes'])->filter()->all()));

        return $this->loadFull($challan->fresh());
    }

    public function deliver(DeliveryChallan $challan, array $data = []): DeliveryChallan
    {
        if ($challan->status !== 'dispatched') {
            throw new InvalidArgumentException('Only dispatched challans can be marked delivered.');
        }

        $challan->update([
            'status' => 'delivered',
            'delivered_at' => now(),
            'received_by_name' => $data['received_by_name'] ?? $challan->received_by_name,
            'signature_notes' => $data['signature_notes'] ?? $challan->signature_notes,
        ]);

        return $this->loadFull($challan->fresh());
    }

    public function loadFull(DeliveryChallan $challan): DeliveryChallan
    {
        return $challan->load([
            'customer', 'project', 'invoice', 'quotation', 'lines.product', 'dispatcher',
        ]);
    }

    public function generatePdf(DeliveryChallan $challan): \Barryvdh\DomPDF\PDF
    {
        $challan = $this->loadFull($challan);

        $template = QuotationTemplate::query()
            ->where('organization_id', $challan->organization_id)
            ->where('is_default', true)
            ->first();

        return Pdf::loadView('pdf.delivery-challan', [
            'challan' => $challan,
            'template' => $template,
            'customer' => $challan->customer,
            'lines' => $challan->lines,
        ])
            ->setPaper('a4')
            ->setOption('isRemoteEnabled', true)
            ->setOption('isHtml5ParserEnabled', true);
    }

    public function downloadPdf(DeliveryChallan $challan): Response
    {
        return $this->generatePdf($challan)->download("{$challan->challan_number}.pdf");
    }

    public function streamPdf(DeliveryChallan $challan): Response
    {
        return $this->generatePdf($challan)->stream("{$challan->challan_number}.pdf");
    }

    protected function syncLines(DeliveryChallan $challan, array $lines): void
    {
        $challan->lines()->delete();

        foreach ($lines as $index => $line) {
            DeliveryChallanLine::create([
                'organization_id' => $challan->organization_id,
                'delivery_challan_id' => $challan->id,
                'line_number' => $line['line_number'] ?? ($index + 1),
                'product_id' => $line['product_id'] ?? null,
                'description' => $line['description'],
                'quantity' => $line['quantity'] ?? 1,
                'unit' => $line['unit'] ?? 'pcs',
                'serial_number' => $line['serial_number'] ?? null,
            ]);
        }
    }
}
