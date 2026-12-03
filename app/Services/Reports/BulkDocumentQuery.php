<?php

namespace App\Services\Reports;

use App\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class BulkDocumentQuery
{
    public function build(int $plantId, array $filters): Builder
    {
        $query = Invoice::query()->where('plant_id', $plantId)
            ->whereRaw("LOWER(invoice_type) IN ('invoice', 'sales', 'bill', 'purchase')")
            ->where(function ($q) { $q->whereNull('status')->orWhereRaw("LOWER(status) NOT IN ('cancelled', 'canceled')"); })
            ->whereDate('invoice_date', '>=', $filters['start_date'])
            ->whereDate('invoice_date', '<=', $filters['end_date']);
        if ($type = $filters['type'] ?? null) {
            $query->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(invoice_type)'), strtolower($type) === 'invoice' ? ['invoice', 'sales'] : ['bill', 'purchase']);
        }
        if ($subtype = $filters['subtype'] ?? null) {
            [$type, $labels] = match ($subtype) {
                'manual_invoice' => ['sales', ['manual', 'tax invoice']],
                'dispatch_invoice' => ['sales', ['dispatch']],
                'manual_bill' => ['bill', ['manual']],
                'vendor_bill' => ['bill', ['purchase', 'vendor bill']],
            };
            $query->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(invoice_type)'), $type === 'sales' ? ['invoice', 'sales'] : ['bill', 'purchase'])
                ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(invoice_label)'), $labels);
        }
        if ($patron = $filters['patron_id'] ?? null) $query->where('partner_id', $patron);
        if ($site = $filters['site_id'] ?? null) {
            $dispatches = DB::table('mm_dispatches as d')->where('d.plant_id', $plantId)->whereNull('d.deleted_at');
            $atSite = (clone $dispatches)->leftJoin('mm_sales_orders as so', function ($join) {
                $join->on('so.id', '=', 'd.sales_order_id')->on('so.plant_id', '=', 'd.plant_id');
            })->whereRaw('COALESCE(NULLIF(d.unload_site_id, 0), so.site_id) = ?', [$site]);
            $linked = DB::table('mm_dispatch_statuses as ds')->select('ds.dispatch_id')
                ->whereColumn('ds.invoice_id', 'mm_invoices.id')->whereNull('ds.deleted_at');

            $dispatchMatch = function ($q) use ($dispatches, $atSite, $linked) {
                $q->whereExists((clone $atSite)->selectRaw('1')->whereIn('d.id', clone $linked))
                    ->orWhere(function ($legacy) use ($dispatches, $atSite, $linked) {
                        // Older dispatch invoices store comma-separated dispatch IDs in ref_id.
                        $legacy->whereRaw("LOWER(TRIM(mm_invoices.invoice_label)) = 'dispatch'")
                            ->whereNotExists((clone $dispatches)->selectRaw('1')->whereIn('d.id', clone $linked))
                            ->whereExists((clone $atSite)->selectRaw('1')->whereRaw(
                                "CONCAT(',', REPLACE(mm_invoices.ref_id, ' ', ''), ',') LIKE CONCAT('%,', d.id, ',%')"
                            ));
                    });
            };
            $query->whereRaw("LOWER(mm_invoices.invoice_type) IN ('invoice', 'sales')")
                ->where(fn ($invoice) => $invoice->where('mm_invoices.unload_site_id', $site)
                    ->orWhere(fn ($fallback) => $fallback->whereNull('mm_invoices.unload_site_id')->where($dispatchMatch)));
        }
        if (!empty($filters['invoice_ids'])) {
            $query->whereIn('mm_invoices.id', $filters['invoice_ids']);
        }
        // Match only live journals belonging to this document and plant.
        $journal = function ($q) use ($plantId) {
            $q->selectRaw('1')->from('mm_journal_entries as j')
                ->whereColumn('j.ref_id', 'mm_invoices.id')->where('j.plant_id', $plantId)
                ->whereRaw("j.ref_module = CASE WHEN LOWER(mm_invoices.invoice_type) IN ('invoice', 'sales') THEN 'invoice' ELSE 'bill' END")
                ->whereNull('j.deleted_at')->where('j.is_deleted', 0);
        };
        if ($ledger = $filters['ledger_id'] ?? null) {
            $query->where(function ($q) use ($ledger, $journal) {
                $q->where('account_id', $ledger)->orWhereExists(function ($j) use ($ledger, $journal) {
                    $journal($j);
                    $j->join('mm_journal_entry_lines as l', 'l.journal_entry_id', '=', 'j.id')
                        ->where('l.account_id', $ledger)->whereNull('l.deleted_at')->where('l.is_deleted', 0);
                });
            });
        }
        if ($search = trim($filters['reference'] ?? '')) {
            $query->where(function ($q) use ($search, $journal) {
                $q->where('invoice_number', 'like', '%'.$search.'%')
                    ->orWhereRaw("CONCAT(COALESCE(prefix, ''), '/', invoice_number) LIKE ?", ['%'.$search.'%'])
                    ->orWhereExists(function ($j) use ($search, $journal) {
                        $journal($j); $j->where('j.voucher_number', 'like', '%'.$search.'%');
                    });
            });
        }
        if ($tax = $filters['tax_type'] ?? null) {
            if ($tax === 'no_tax') $query->where('tax_amount', 0);
            else {
                $groups = $tax === 'igst' ? ['IGST'] : ['GST', 'CGST', 'SGST'];
                $query->where('tax_amount', '>', 0)->where(function ($q) use ($groups) {
                    $q->whereHas('items.tax', fn($t) => $t->whereIn('tax_group', $groups))
                        ->orWhereHas('orderTaxes.tax', fn($t) => $t->whereIn('tax_group', $groups));
                });
            }
        }
        return $query->orderBy('invoice_date')->orderBy('id');
    }
}
