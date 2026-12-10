<?php

namespace App\Services\Reports;

use App\Models\Invoice;
use App\Models\AccountDiscount;
use App\Models\JournalEntryLine;
use App\Models\Patron;
use App\Models\Payment;
use App\Models\Plant;
use App\Models\PurchaseOrder;
use App\Services\PlantContextService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CustomerOutstandingReportService implements ReportServiceInterface
{
    public function __construct(private readonly PlantContextService $ctx) {}

    /** Current partner balance with payment records included even if their journal is missing. */
    public function creditBalancesForPlant(?int $plantId): \Illuminate\Support\Collection
    {
        $balances = DB::table('mm_journal_entry_lines as l')
            ->join('mm_journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.plant_id', $plantId)
            ->where('l.partner_type', 'Patron')->whereNotNull('l.partner_id')
            ->whereNull('l.deleted_at')->whereNull('e.deleted_at')
            ->where(fn ($q) => $q->whereNull('l.is_deleted')->orWhere('l.is_deleted', 0))
            ->where(fn ($q) => $q->whereNull('e.is_deleted')->orWhere('e.is_deleted', 0))
            // Payment rows are applied below from mm_payments, so exclude their journal lines to avoid double counting.
            ->where(fn ($q) => $q->whereNull('e.ref_module')->orWhere('e.ref_module', '!=', 'payment'))
            ->groupBy('l.partner_id')
            ->selectRaw('l.partner_id, SUM(l.debit_amount - l.credit_amount) as balance')
            ->pluck('balance', 'partner_id');

        $paymentAdjustments = DB::table('mm_payments')
            ->where('plant_id', $plantId)->whereNotNull('patron_id')->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['cancelled', 'rejected', 'failed']))
            ->whereIn('transaction_type', ['receipt', 'payment'])
            ->groupBy('patron_id')
            ->selectRaw("patron_id, SUM(CASE WHEN transaction_type = 'receipt' THEN -amount ELSE amount END) as balance_adjustment")
            ->pluck('balance_adjustment', 'patron_id');

        foreach ($paymentAdjustments as $patronId => $adjustment) {
            $balances[$patronId] = (float) ($balances[$patronId] ?? 0) + (float) $adjustment;
        }

        return $balances;
    }

    public function generate(array $params): array
    {
        $plantId  = $params['plant_id'] ?? $this->ctx->plantId() ?? session('active_plant_id');
        $patronId = $params['patron_id'] ?? null;
        $start    = $params['start'] ?? null;
        $end      = $params['end'] ?? null;

        $group = $params['outstanding_group'] ?? null;
        if ($group !== null) {
            abort_unless($plantId && in_array($group, ['customer', 'vendor', 'invoice', 'bill', 'sales_executive'], true), 422);
            if ($patronId !== null) {
                validator($params, ['patron_id' => InvoiceWiseAgingReportService::patronRules($plantId)])->validate();
            }
            $asOf = Carbon::parse($end ?? now())->startOfDay();
            $vendor = in_array($group, ['vendor', 'bill'], true);
            $summary = $this->agingSummary($plantId, $patronId, null, $asOf->toDateString(), $asOf, $vendor ? 'purchase' : 'sale', $group === 'sales_executive');
            if ($group === 'customer') {
                return $summary;
            }
            return InvoiceWiseAgingReportService::formatSummary($summary, $asOf, $group);
        }

        if ($patronId) {
            return $this->generateSinglePatronStatement((int)$patronId, $plantId, $start, $end, $params);
        }

        return $this->agingSummary($plantId, null, $start, $end, now()->startOfDay());
    }

    public function agingSummary(?int $plantId, ?int $patronId, ?string $start, ?string $end, Carbon $today, ?string $side = null, bool $includeSalesExecutive = false): array
    {
        $invoiceQuery = $this->commercialDocumentQuery($plantId);

        if ($plantId) {
            $invoiceQuery->where('plant_id', $plantId);
        }

        if ($patronId) {
            $invoiceQuery->where('partner_id', $patronId);
        }

        if ($end) {
            $invoiceQuery->whereDate('invoice_date', '<=', $end);
        }

        $documents = $invoiceQuery->orderBy('invoice_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $invoices = $documents->filter(fn ($document) => in_array($document->invoice_type, \App\Support\InvoiceClassification::aliases('Invoice'), true));
        $billsByCustomer = $documents->filter(fn ($document) => in_array($document->invoice_type, \App\Support\InvoiceClassification::aliases('Bill'), true))->groupBy('partner_id');
        $notes = $documents->whereIn('invoice_type', ['credit_note', 'debit_note']);
        if ($side !== null) {
            $notes->loadMissing('sourceDocument:id,invoice_type');
            $notes = $notes->filter(fn ($note) => ($note->accountingModule() === 'Purchase') === ($side === 'purchase'));
        }
        $notesByCustomer = $notes->groupBy('partner_id');

        // 2. Fetch all Payments and Receipts from mm_payments where deleted_at IS NULL
        $paymentQuery = \App\Models\Payment::query()
            ->with(['ledger:id,title'])
            ->whereNull('deleted_at')
            ->whereNotNull('patron_id')
            ->where(function ($q) {
                $q->whereNull('status')
                  ->orWhereNotIn('status', ['cancelled', 'rejected', 'failed']);
            });

        if ($plantId) {
            $paymentQuery->where('plant_id', $plantId);
        }

        if ($patronId) {
            $paymentQuery->where('patron_id', $patronId);
        }

        if ($end) {
            $endDateOnly = substr($end, 0, 10);
            $paymentQuery->where('transaction_date', '<=', $endDateOnly);
        }

        $allPaymentsAndReceipts = $paymentQuery->orderBy('transaction_date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        // Discount-module records are authoritative, including records without a journal.
        $discounts = $this->discountQuery($plantId)
            ->when($side === 'purchase', fn ($q) => $q->where('primary_type', 'Purchase'))
            ->when($side === 'sale', fn ($q) => $q->where(fn ($type) => $type->whereNull('primary_type')->orWhere('primary_type', '!=', 'Purchase')))
            ->when($patronId, fn ($q) => $q->where('partner_id', $patronId))
            ->when($end, fn($q) => $q->where('date', '<=', substr($end, 0, 10)))->get();
        $discountsByCustomer = $discounts->groupBy('partner_id');

        // Only active opening journals contribute; replaced records/lines are soft deleted.
        $openings = DB::table('mm_journal_entry_lines as l')
            ->join('mm_journal_entries as e','e.id','=','l.journal_entry_id')
            ->whereNotNull('l.partner_id')->whereNull('l.deleted_at')->whereNull('e.deleted_at')
            ->where(fn($q)=>$q->where('l.is_deleted',0)->orWhereNull('l.is_deleted'))
            ->where(fn($q)=>$q->where('e.is_deleted',0)->orWhereNull('e.is_deleted'))
            ->whereIn('e.ref_module',['opening_balance','opening_balance_reversal'])
            ->when($plantId,fn($q)=>$q->where('l.plant_id',$plantId)->where('e.plant_id',$plantId))
            ->when($patronId,fn($q)=>$q->where('l.partner_id',$patronId))
            ->when($end,fn($q)=>$q->where('e.voucher_date','<=',substr($end,0,10)))
            ->when($side !== null, function ($query) use ($side) {
                // Older opening entries may have no distinct receivable and payable ledger.
                $query->join('mm_patrons as p', 'p.id', '=', 'l.partner_id')
                    ->whereRaw("CASE
                        WHEN l.account_id = p.debit_ledger_id AND (p.credit_ledger_id IS NULL OR p.credit_ledger_id != l.account_id) THEN 'sale'
                        WHEN l.account_id = p.credit_ledger_id AND (p.debit_ledger_id IS NULL OR p.debit_ledger_id != l.account_id) THEN 'purchase'
                        WHEN l.credit_amount > l.debit_amount THEN 'purchase'
                        ELSE 'sale' END = ?", [$side]);
            })
            ->groupBy('l.partner_id')
            ->selectRaw('l.partner_id, SUM(l.debit_amount-l.credit_amount) as balance, MIN(e.voucher_date) as opening_date')
            ->get()->keyBy('partner_id');

        // 3. Collect distinct patron IDs across all outstanding-balance sources.
        $patronIdsFromInvoices = $documents->pluck('partner_id')->filter()->unique()->all();
        $patronIdsFromPayments = $allPaymentsAndReceipts->pluck('patron_id')->filter()->unique()->all();
        $allPatronIds = array_values(array_unique(array_merge($patronIdsFromInvoices, $patronIdsFromPayments, $discounts->pluck('partner_id')->filter()->all(), $openings->keys()->all())));

        if ($patronId && !in_array($patronId, $allPatronIds)) {
            $allPatronIds[] = $patronId;
        }

        // 4. Load Customer Master Details (whereNull('deleted_at'))
        $allPatrons = Patron::with(['contacts:id,patron_id,name,mobile,alt_mobile,landline,email,is_primary'])
            ->when($includeSalesExecutive, fn ($q) => $q->with(['salesExecutive' => fn ($personnel) => $personnel
                ->where('plant_id', $plantId)->select('id', 'first_name', 'last_name')]))
            ->whereNull('deleted_at')
            ->when($plantId, fn ($q) => $q->where('plant_id', $plantId))
            ->whereIn('id', $allPatronIds)
            ->get()
            ->keyBy('id');

        // Group invoices and payment transactions by customer
        $invoicesByCustomer = $invoices->groupBy('partner_id');
        $receiptsByCustomer = $allPaymentsAndReceipts->filter(function ($p) {
            $type = strtolower($p->transaction_type ?? '');
            return in_array($type, ['receipt', 'rcpt']) || str_contains($type, 'receipt');
        })->groupBy('patron_id');

        $paymentsByCustomer = $allPaymentsAndReceipts->filter(function ($p) {
            $type = strtolower($p->transaction_type ?? '');
            return in_array($type, ['payment', 'pmt']) || (!str_contains($type, 'receipt') && $type === 'payment');
        })->groupBy('patron_id');

        $allOpenInvoices = [];
        $allReceiptsList = [];
        $allPaymentsList = [];
        $customersList   = [];

        // 5. Process each customer
        foreach ($allPatronIds as $cId) {
            $partner = $allPatrons->get($cId);
            $contacts = $partner?->contacts ?? collect();
            $primaryContact = $contacts->firstWhere('is_primary', 1) ?? $contacts->first();

            $customerCode = $partner?->code ?? '-';
            $customerName = $partner?->legal_name ?? ('Customer #' . $cId);
            $phone = $primaryContact?->mobile ?: ($primaryContact?->alt_mobile ?: ($primaryContact?->landline ?? '-'));

            $custInvoices = $invoicesByCustomer->get($cId, collect())->sortBy('invoice_date')->values();
            $custReceipts = $receiptsByCustomer->get($cId, collect())->values();
            $custPayments = $paymentsByCustomer->get($cId, collect())->values();

            // Total Invoiced, Receipts, and Payments
            $totalInvoiced = round((float)$custInvoices->sum(fn($i) => (float)($i->total_amount ?? 0)), 2);
            $totalReceipt  = round((float)$custReceipts->sum(fn($p) => (float)($p->amount ?? 0)), 2);
            $totalPayment  = round((float)$custPayments->sum(fn($p) => (float)($p->amount ?? 0)), 2);
            $totalDiscount = round($discountsByCustomer->get($cId, collect())->sum(fn($d) => abs((float)$d->amount)), 2);
            $totalPurchased = round((float) $billsByCustomer->get($cId, collect())->sum('total_amount'), 2);
            $custNotes = $notesByCustomer->get($cId, collect());
            $totalCreditNote = round((float) $custNotes->where('invoice_type', 'credit_note')->sum('total_amount'), 2);
            $totalDebitNote = round((float) $custNotes->where('invoice_type', 'debit_note')->sum('total_amount'), 2);
            $opening = $openings->get($cId);
            $openingBalance = round((float)($opening?->balance ?? 0),2);

            // Receipts and discounts both settle outstanding invoices; refunds increase it.
            $netCollections = max(0.00, round($totalReceipt + $totalDiscount + $totalPurchased + $totalCreditNote - $totalPayment - $totalDebitNote + max(0,-$openingBalance), 2));

            // Discount-module amounts always subtract, regardless of journal direction.
            $netOutstanding = round($openingBalance + $totalInvoiced - $totalPurchased + $totalDebitNote - $totalCreditNote + $totalPayment - $totalReceipt - $totalDiscount, 2);

            if ($side !== null) {
                $vendor = $side === 'purchase';
                $openingBalance = $vendor ? -$openingBalance : $openingBalance;
                $settlements = $vendor
                    ? $totalPayment + $totalDiscount + $totalDebitNote - $totalCreditNote
                    : $totalReceipt + $totalDiscount + $totalCreditNote - $totalDebitNote;
                $netCollections = max(0, round($settlements + max(0, -$openingBalance), 2));
                $netOutstanding = round($openingBalance + ($vendor ? $totalPurchased : $totalInvoiced) - $settlements, 2);
                if ($vendor) {
                    $custInvoices = $billsByCustomer->get($cId, collect());
                }
            }

            $aging0to15    = 0.00;
            $aging16to30   = 0.00;
            $aging31to60   = 0.00;
            $aging61to90   = 0.00;
            $aging90plus   = 0.00;
            $openInvoicesCount = 0;

            $custInvoiceItems     = [];
            $custOpenInvoiceItems = [];
            $custReceiptItems     = [];
            $custPaymentItems     = [];

            // Process Invoices with FIFO allocation of Net Collections
            $remainingCollectionsToAllocate = $netCollections;
            if ($openingBalance > 0) {
                $openingPaid = min($openingBalance,$remainingCollectionsToAllocate);
                $remainingCollectionsToAllocate = round($remainingCollectionsToAllocate-$openingPaid,2);
                $openingDue = round($openingBalance-$openingPaid,2);
                $openingDays = max(0,(int)Carbon::parse($opening->opening_date)->diffInDays($today,false));
                if ($openingDays > 90) $aging90plus += $openingDue;
                elseif ($openingDays > 60) $aging61to90 += $openingDue;
                elseif ($openingDays > 30) $aging31to60 += $openingDue;
                elseif ($openingDays > 15) $aging16to30 += $openingDue;
                else $aging0to15 += $openingDue;
            }

            foreach ($custInvoices as $inv) {
                $invTotal = round((float)($inv->total_amount ?? 0), 2);

                if ($remainingCollectionsToAllocate >= $invTotal) {
                    $invPaid = $invTotal;
                    $invBal  = 0.00;
                    $remainingCollectionsToAllocate = round($remainingCollectionsToAllocate - $invTotal, 2);
                } else {
                    $invPaid = $remainingCollectionsToAllocate;
                    $invBal  = round($invTotal - $invPaid, 2);
                    $remainingCollectionsToAllocate = 0.00;
                }

                $dueDate = !empty($inv->due_date) 
                    ? Carbon::parse($inv->due_date)->startOfDay() 
                    : ($inv->invoice_date ? Carbon::parse($inv->invoice_date)->startOfDay() : $today);

                $daysPastDue = (int)$dueDate->diffInDays($today, false);
                $daysOverdue = max(0, $daysPastDue);
                $isOverdue   = $daysOverdue > 0;

                $bracket = match (true) {
                    $daysOverdue > 90 => 'aging_90_plus',
                    $daysOverdue > 60 => 'aging_61_90',
                    $daysOverdue > 30 => 'aging_31_60',
                    $daysOverdue > 15 => 'aging_16_30',
                    default           => 'aging_0_15',
                };

                $invItem = [
                    'id'             => $inv->id,
                    'encrypted_id'   => $inv->encrypted_id,
                    'full_number'    => $inv->full_number ?: ('INV-' . $inv->id),
                    'prefix'         => $inv->prefix,
                    'invoice_number' => $inv->invoice_number,
                    'invoice_date'   => $inv->invoice_date ? Carbon::parse($inv->invoice_date)->format('d/m/Y') : '-',
                    'raw_date'       => $inv->invoice_date ? Carbon::parse($inv->invoice_date)->format('Y-m-d') : '',
                    'due_date'       => $inv->due_date ? Carbon::parse($inv->due_date)->format('d/m/Y') : '-',
                    'raw_due_date'   => $inv->due_date ? Carbon::parse($inv->due_date)->format('Y-m-d') : '',
                    'days_overdue'   => $daysOverdue,
                    'is_overdue'     => $isOverdue,
                    'aging_bucket'   => $bracket,
                    'total_amount'   => $invTotal,
                    'paid_amount'    => $invPaid,
                    'balance_amount' => $invBal,
                    'status'         => $invBal <= 0 ? 'Paid' : ($invPaid > 0 ? 'Partially Paid' : 'Unpaid'),
                    'customer_id'    => $cId,
                    'customer_name'  => $customerName,
                    'customer_code'  => $customerCode,
                ];

                $custInvoiceItems[] = $invItem;

                if ($invBal > 0) {
                    $custOpenInvoiceItems[] = $invItem;
                    $allOpenInvoices[]      = $invItem;
                    $openInvoicesCount++;

                    if ($bracket === 'aging_90_plus') {
                        $aging90plus += $invBal;
                    } elseif ($bracket === 'aging_61_90') {
                        $aging61to90 += $invBal;
                    } elseif ($bracket === 'aging_31_60') {
                        $aging31to60 += $invBal;
                    } elseif ($bracket === 'aging_16_30') {
                        $aging16to30 += $invBal;
                    } else {
                        $aging0to15  += $invBal;
                    }
                }
            }

            // If net balance is zero or customer is in advance
            if ($netOutstanding <= 0) {
                $unallocatedAdvance = abs($netOutstanding);
                $finalOutstanding   = 0.00;
                $aging0to15         = 0.00;
                $aging16to30        = 0.00;
                $aging31to60        = 0.00;
                $aging61to90        = 0.00;
                $aging90plus        = 0.00;
            } else {
                $unallocatedAdvance = 0.00;
                $finalOutstanding   = $netOutstanding;

                // If customer has a net debit from extra payments/refunds without corresponding invoices, bucket in 0-15
                $sumAging = round($aging0to15 + $aging16to30 + $aging31to60 + $aging61to90 + $aging90plus, 2);
                if ($finalOutstanding > $sumAging) {
                    $aging0to15 = round($aging0to15 + ($finalOutstanding - $sumAging), 2);
                }
            }

            // Process Receipts
            foreach ($custReceipts as $p) {
                $pAmt = round((float)($p->amount ?? 0), 2);
                $rItem = [
                    'id'               => $p->id,
                    'voucher_no'       => $p->reference ?? ('RCPT-' . $p->id),
                    'reference'        => $p->reference,
                    'transaction_date' => $p->transaction_date ? Carbon::parse($p->transaction_date)->format('d/m/Y') : '-',
                    'raw_date'         => $p->transaction_date ? Carbon::parse($p->transaction_date)->format('Y-m-d') : '',
                    'amount'           => $pAmt,
                    'type'             => 'receipt',
                    'mode'             => ucfirst($p->transaction_mode ?: 'Cash'),
                    'account'          => $p->ledger?->title ?? 'Cash/Bank',
                    'status'           => ucfirst($p->status ?: 'paid'),
                    'description'      => $p->description ?? '',
                    'customer_id'      => $cId,
                    'customer_name'    => $customerName,
                    'customer_code'    => $customerCode,
                ];
                $custReceiptItems[] = $rItem;
                $allReceiptsList[]  = $rItem;
            }

            // Process Payments (Refunds/Outflows to customer)
            foreach ($custPayments as $p) {
                $pAmt = round((float)($p->amount ?? 0), 2);
                $pItem = [
                    'id'               => $p->id,
                    'voucher_no'       => $p->reference ?? ('PMT-' . $p->id),
                    'reference'        => $p->reference,
                    'transaction_date' => $p->transaction_date ? Carbon::parse($p->transaction_date)->format('d/m/Y') : '-',
                    'raw_date'         => $p->transaction_date ? Carbon::parse($p->transaction_date)->format('Y-m-d') : '',
                    'amount'           => $pAmt,
                    'type'             => 'payment',
                    'mode'             => ucfirst($p->transaction_mode ?: 'Cash'),
                    'account'          => $p->ledger?->title ?? 'Cash/Bank',
                    'status'           => ucfirst($p->status ?: 'paid'),
                    'description'      => $p->description ?? '',
                    'customer_id'      => $cId,
                    'customer_name'    => $customerName,
                    'customer_code'    => $customerCode,
                ];
                $custPaymentItems[] = $pItem;
                $allPaymentsList[]  = $pItem;
            }

            $customersList[] = [
                ...($includeSalesExecutive ? [
                    'sales_executive_id' => $partner?->salesExecutive?->id,
                    'sales_executive_name' => $partner?->salesExecutive?->full_name ?: 'Unassigned',
                ] : []),
                'customer_id'         => $partner?->id ?? $cId,
                'customer_code'       => $customerCode,
                'customer_name'       => $customerName,
                'party_name'          => $customerName,
                'gstin'               => $partner?->gstin ?? '-',
                'pan_no'              => $partner?->pan_no ?? '-',
                'contact_person'      => $primaryContact?->name ?? '-',
                'phone'               => $phone,
                'email'               => $primaryContact?->email ?? '-',
                'total_invoiced'      => $totalInvoiced,
                'total_purchased'     => $totalPurchased,
                'total_credit_note'   => $totalCreditNote,
                'total_debit_note'    => $totalDebitNote,
                'opening_balance'    => $openingBalance,
                'total_receipt'       => $totalReceipt,
                'total_payment'       => $totalPayment,
                'total_discount'      => $totalDiscount,
                'total_paid'          => $totalReceipt,
                'total_outstanding'   => $finalOutstanding,
                'unallocated_advance' => $unallocatedAdvance,
                'aging_0_15'          => round($aging0to15, 2),
                'aging_16_30'         => round($aging16to30, 2),
                'aging_31_60'         => round($aging31to60, 2),
                'aging_61_90'         => round($aging61to90, 2),
                'aging_90_plus'       => round($aging90plus, 2),
                'invoices_count'      => count($custInvoiceItems),
                'open_invoices_count' => $openInvoicesCount,
                'receipts_count'      => count($custReceiptItems),
                'payments_count'      => count($custPaymentItems),
                'invoices'            => $custInvoiceItems,
                'open_invoices'       => $custOpenInvoiceItems,
                'receipts'            => $custReceiptItems,
                'payments'            => $custPaymentItems,
            ];
        }

        // Sort customers: customer_name ascending order and filter out zero balances
        $customersList = collect($customersList)
            ->where('total_outstanding', '>', 0)
            ->sortBy(function ($r) {
                return strtolower($r['customer_name'] ?? '');
            })->values()->all();

        // Totals
        $totalInvoiced    = round(collect($customersList)->sum('total_invoiced'), 2);
        $totalReceipt     = round(collect($customersList)->sum('total_receipt'), 2);
        $totalPayment     = round(collect($customersList)->sum('total_payment'), 2);
        $totalOutstanding = round(collect($customersList)->sum('total_outstanding'), 2);
        $totalAging0to15  = round(collect($customersList)->sum('aging_0_15'), 2);
        $totalAging16to30 = round(collect($customersList)->sum('aging_16_30'), 2);
        $totalAging31to60 = round(collect($customersList)->sum('aging_31_60'), 2);
        $totalAging61to90 = round(collect($customersList)->sum('aging_61_90'), 2);
        $totalAging90Plus = round(collect($customersList)->sum('aging_90_plus'), 2);
        $totalOpenInvCount= (int)collect($customersList)->sum('open_invoices_count');
        $customersWithBal = collect($customersList)->where('total_outstanding', '>', 0)->count();

        $plant = $plantId ? Plant::with(['addresses.state'])->whereNull('deleted_at')->find($plantId) : null;
        $patron = $patronId ? Patron::with(['addresses'])->where('plant_id', $plantId)->whereNull('deleted_at')->find($patronId) : null;

        return [
            'transactions'               => $customersList,
            'items'                      => $customersList,
            'customer_summary'           => $customersList,
            'open_invoices'              => $allOpenInvoices,
            'all_receipts'               => $allReceiptsList,
            'all_payments'               => $allPaymentsList,
            'total_customers'            => count($customersList),
            'customers_with_balance'     => $customersWithBal,
            'total_invoiced_amount'      => $totalInvoiced,
            'total_receipt_amount'       => $totalReceipt,
            'total_payment_amount'       => $totalPayment,
            'total_discount_amount'      => round(collect($customersList)->sum('total_discount'), 2),
            'total_credit_note_amount'   => round(collect($customersList)->sum('total_credit_note'), 2),
            'total_debit_note_amount'    => round(collect($customersList)->sum('total_debit_note'), 2),
            'total_paid_amount'          => $totalReceipt,
            'total_outstanding_amount'   => $totalOutstanding,
            'total_amount'               => $totalOutstanding,
            'aging_0_15'                 => $totalAging0to15,
            'aging_16_30'                => $totalAging16to30,
            'aging_31_60'                => $totalAging31to60,
            'aging_61_90'                => $totalAging61to90,
            'aging_90_plus'              => $totalAging90Plus,
            'total_open_invoices'        => $totalOpenInvCount,
            'total_receipts_count'       => count($allReceiptsList),
            'total_payments_count'       => count($allPaymentsList),
            'plant'                      => $plant,
            'patron'                     => $patron,
            'generated_at'               => now()->format('d/m/Y h:i A'),
            'filters'                    => [
                'start'     => $start,
                'end'       => $end,
                'patron_id' => $patronId,
            ],
        ];
    }

    /**
     * Generate a complete, chronological statement of accounts for a single patron.
     */
    public function generateSinglePatronStatement(int $patronId, ?int $plantId, ?string $start, ?string $end, array $params = []): array
    {
        $plantId = $plantId ?? $params['plant_id'] ?? $this->ctx->plantId() ?? session('active_plant_id');

        $patron = Patron::with(['addresses.state', 'contacts'])->whereNull('deleted_at')->find($patronId);

        // Normalize patron address fields for both Vue and Blade views
        if ($patron && $patron->addresses) {
            foreach ($patron->addresses as $addr) {
                $addr->address_line_1 = $addr->address_line_1 ?? $addr->line_1;
                $addr->address_line_2 = $addr->address_line_2 ?? $addr->line_2;
                $addr->postal_code    = $addr->postal_code ?? $addr->zipcode;
            }
        }

        // Primary contact details
        $contacts = $patron?->contacts ?? collect();
        $primaryContact = $contacts->firstWhere('is_primary', 1) ?? $contacts->first();
        $phone = $primaryContact?->mobile ?: ($primaryContact?->alt_mobile ?: ($primaryContact?->landline ?: ($patron?->phone ?? '-')));

        // Plant details
        $plant = $plantId ? Plant::with(['addresses.state'])->whereNull('deleted_at')->find($plantId) : null;
        if ($plant && $plant->addresses) {
            foreach ($plant->addresses as $addr) {
                $addr->address_line_1 = $addr->address_line_1 ?? $addr->line_1;
                $addr->address_line_2 = $addr->address_line_2 ?? $addr->line_2;
                $addr->postal_code    = $addr->postal_code ?? $addr->zipcode;
            }
        }

        $startDateOnly = $start ? substr($start, 0, 10) : null;
        $endDateOnly   = $end ? substr($end, 0, 10) : null;

        $invQuery = $this->commercialDocumentQuery($plantId)->where('partner_id', $patronId);

        if ($plantId) {
            $invQuery->where('plant_id', $plantId);
        }

        // 2. Payments & Receipts Query
        $pmtQuery = Payment::query()
            ->with(['ledger:id,title'])
            ->where('patron_id', $patronId)
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->whereNull('status')
                  ->orWhereNotIn('status', ['cancelled', 'rejected', 'failed']);
            });

        if ($plantId) {
            $pmtQuery->where('plant_id', $plantId);
        }

        // 3. Journal Entry Lines Query (non-invoice, non-payment entries: manual JVs, adjustments)
        $jelQuery = JournalEntryLine::query()
            ->with(['entry', 'ledger'])
            ->where('partner_id', $patronId)
            ->where('partner_type', 'Patron')
            ->whereNull('deleted_at')
            ->where(fn($q) => $q->where('is_deleted', 0)->orWhereNull('is_deleted'))
            ->whereHas('entry', function ($q) {
                $q->whereNull('deleted_at')
                  ->where(fn($sq) => $sq->where('is_deleted', 0)->orWhereNull('is_deleted'))
                  ->where(function ($sq) {
                      $sq->whereNull('ref_module')
                         ->orWhereNotIn('ref_module', ['invoice', 'bill', 'payment', 'discount', 'credit_note', 'debit_note', 'purchase_credit_note', 'purchase_debit_note']);
                  });
            });

        if ($plantId) {
            $jelQuery->where('plant_id', $plantId);
        }

        $discountQuery = $this->discountQuery($plantId)->where('partner_id', $patronId);

        // 4. Calculate Opening Balance prior to start date
        if ($startDateOnly) {
            $openingInvoiced = (clone $invQuery)
                ->whereDate('invoice_date', '<', $startDateOnly)
                ->get()->sum(fn ($invoice) => $this->documentDirection($invoice) * (float) $invoice->total_amount);

            $openingReceipts = (clone $pmtQuery)
                ->where('transaction_date', '<', $startDateOnly)
                ->where(function ($q) {
                    $q->where('transaction_type', 'like', '%receipt%')
                      ->orWhere('transaction_type', 'rcpt');
                })
                ->sum('amount') ?: 0;

            $openingPayments = (clone $pmtQuery)
                ->where('transaction_date', '<', $startDateOnly)
                ->where(function ($q) {
                    $q->where('transaction_type', 'payment')
                      ->orWhere('transaction_type', 'pmt');
                })
                ->sum('amount') ?: 0;

            $openingJel = (clone $jelQuery)
                ->whereHas('entry', function ($q) use ($startDateOnly) {
                    $q->where(function ($dateQ) use ($startDateOnly) {
                        $dateQ->where(function ($normalQ) use ($startDateOnly) {
                            $normalQ->where('voucher_date', '<', $startDateOnly)
                                    ->where(function ($sq) {
                                        $sq->whereNull('ref_module')->orWhere('ref_module', '!=', 'opening_balance');
                                    })
                                    ->where(function ($sq) {
                                        $sq->whereNull('voucher_type')->orWhere('voucher_type', '!=', 'OPENING');
                                    });
                        })->orWhere(function ($obQ) use ($startDateOnly) {
                            $obQ->where('voucher_date', '<=', $startDateOnly)
                                ->where(function ($sq) {
                                    $sq->where('ref_module', 'opening_balance')
                                       ->orWhere('voucher_type', 'OPENING');
                                });
                        });
                    });
                })
                ->selectRaw('SUM(debit_amount) - SUM(credit_amount) as bal')
                ->value('bal') ?: 0;

            $openingDiscount = (clone $discountQuery)->where('date', '<', $startDateOnly)
                ->get()->sum(fn($discount) => abs((float)$discount->amount));

            $openingBalance = round((float)$openingInvoiced - (float)$openingReceipts + (float)$openingPayments + (float)$openingJel - $openingDiscount, 2);
        } else {
            $openingJel = (clone $jelQuery)
                ->whereHas('entry', function ($q) {
                    $q->where('ref_module', 'opening_balance')
                      ->orWhere('voucher_type', 'OPENING');
                })
                ->selectRaw('SUM(debit_amount) - SUM(credit_amount) as bal')
                ->value('bal') ?: 0;

            $openingBalance = round((float)$openingJel, 2);
        }

        // 5. Fetch transactions within period
        $periodInvoices = (clone $invQuery)
            ->with(['items.mixDesign.concreteGrade', 'items.uom'])
            ->when($startDateOnly, fn($q) => $q->whereDate('invoice_date', '>=', $startDateOnly))
            ->when($endDateOnly, fn($q) => $q->whereDate('invoice_date', '<=', $endDateOnly))
            ->orderBy('invoice_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $purchaseBills = $periodInvoices->filter(fn ($invoice) =>
            in_array($invoice->invoice_type, \App\Support\InvoiceClassification::aliases('Bill'), true)
            && strtolower((string) $invoice->invoice_label) === 'purchase');
        $purchaseOrders = PurchaseOrder::query()->where('vendor_id', $patronId)
            ->when($plantId, fn ($query) => $query->where('plant_id', $plantId))
            ->whereIn('id', $purchaseBills->pluck('ref_id')->filter())
            ->get(['id', 'po_number', 'ref_no', 'bill_number'])->keyBy('id');

        $dispatchIds = $periodInvoices->filter(fn ($invoice) => strtolower((string) $invoice->invoice_label) === 'dispatch')
            ->pluck('ref_id')->filter()->values();
        $statementDispatches = \App\Models\Dispatch::query()
            ->when($plantId, fn ($query) => $query->where('plant_id', $plantId))
            ->where(fn ($query) => $query->whereIn('id', $dispatchIds)
                ->orWhereHas('status', fn ($status) => $status->whereIn('invoice_id', $periodInvoices->pluck('id'))))
            ->with(['truck', 'batch', 'status'])->get();

        $periodPayments = (clone $pmtQuery)
            ->when($startDateOnly, fn($q) => $q->where('transaction_date', '>=', $startDateOnly))
            ->when($endDateOnly, fn($q) => $q->where('transaction_date', '<=', $endDateOnly))
            ->orderBy('transaction_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $periodJel = (clone $jelQuery)
            ->whereHas('entry', function ($q) {
                $q->where(function ($sq) {
                    $sq->whereNull('ref_module')->orWhere('ref_module', '!=', 'opening_balance');
                })->where(function ($sq) {
                    $sq->whereNull('voucher_type')->orWhere('voucher_type', '!=', 'OPENING');
                });
            })
            ->when($startDateOnly, fn($q) => $q->whereHas('entry', fn($sq) => $sq->where('voucher_date', '>=', $startDateOnly)))
            ->when($endDateOnly, fn($q) => $q->whereHas('entry', fn($sq) => $sq->where('voucher_date', '<=', $endDateOnly)))
            ->get();

        $periodDiscounts = (clone $discountQuery)
            ->when($startDateOnly, fn($q) => $q->where('date', '>=', $startDateOnly))
            ->when($endDateOnly, fn($q) => $q->where('date', '<=', $endDateOnly))->get();

        // 6. Compute Account Summary Totals
        $invoicedTaxTotal    = 0.0;
        $invoicedNonTaxTotal = 0.0;
        $salesDiscount       = 0.0;

        foreach ($periodInvoices as $inv) {
            if (!in_array($inv->invoice_type, \App\Support\InvoiceClassification::aliases('Invoice'), true)) continue;
            $invTotal = (float)($inv->total_amount ?? 0);
            if ((float)($inv->tax_amount ?? 0) > 0) {
                $invoicedTaxTotal += $invTotal;
            } else {
                $invoicedNonTaxTotal += $invTotal;
            }
        }

        $totalInvoiced = round($invoicedTaxTotal + $invoicedNonTaxTotal, 2);

        $receiptsList = $periodPayments->filter(function ($p) {
            $type = strtolower($p->transaction_type ?? '');
            return str_contains($type, 'receipt') || in_array($type, ['receipt', 'rcpt']);
        });

        $paymentsList = $periodPayments->filter(function ($p) {
            $type = strtolower($p->transaction_type ?? '');
            return !str_contains($type, 'receipt') && in_array($type, ['payment', 'pmt']);
        });

        $paymentsList->load(['allocations.invoice' => fn ($query) => $query
            ->where('partner_id', $patronId)
            ->when($plantId, fn ($query) => $query->where('plant_id', $plantId))
            ->whereIn('invoice_type', \App\Support\InvoiceClassification::aliases('Bill'))]);

        $amountReceived = round((float)$receiptsList->sum('amount'), 2);
        $amountPaid     = round((float)$paymentsList->sum('amount'), 2);

        // Purchases (if customer also acts as vendor)
        $purchased = round((float) $periodInvoices
            ->filter(fn ($invoice) => in_array($invoice->invoice_type, \App\Support\InvoiceClassification::aliases('Bill'), true))
            ->sum('total_amount'), 2);

        $creditNotes = round((float) $periodInvoices->where('invoice_type', 'credit_note')->sum('total_amount'), 2);
        $debitNotes = round((float) $periodInvoices->where('invoice_type', 'debit_note')->sum('total_amount'), 2);
        $credits = round((float)$periodJel->sum('credit_amount') + $creditNotes, 2);

        // 7. Assemble Unified Chronological Items
        $items = collect();

        foreach ($periodInvoices as $inv) {
            $invTotal = round((float)($inv->total_amount ?? 0), 2);
            $isBill = in_array($inv->invoice_type, \App\Support\InvoiceClassification::aliases('Bill'), true);
            $isNote = in_array($inv->invoice_type, ['credit_note', 'debit_note'], true);
            $isCredit = $this->documentDirection($inv) < 0;
            $label = $isNote ? ($inv->invoice_type === 'credit_note' ? 'Credit Note' : 'Debit Note') : ($isBill ? 'Bill' : 'Sales Invoice');
            $voucherType = $isNote ? strtoupper($inv->invoice_type) : ($isBill ? 'BILL' : 'INVOICE');
            $invNum   = $inv->full_number ?: ('INV-' . $inv->id);
            $details  = $invNum;
            $detailLines = [['text' => $invNum, 'bold' => false]];
            if ($isBill) {
                $order = strtolower((string) $inv->invoice_label) === 'purchase' ? $purchaseOrders->get($inv->ref_id) : null;
                $references = ['Against' => $inv->ref_title ?: ($order?->po_number ?: $order?->ref_no),
                    'Vendor bill' => $order?->bill_number];
                foreach ($references as $labelText => $value) {
                    if (blank($value)) continue;
                    $text = $labelText . ': ' . $value;
                    $details .= "\n" . $text;
                    $detailLines[] = ['text' => $text, 'bold' => false];
                }
            }
            if (!$isBill && !$isNote) {
                $descriptions = $inv->items->map(function ($item) {
                    // Prefer the description saved when the dispatch was invoiced.
                    $name = trim((string) $item->item_name)
                        ?: (trim((string) $item->mixDesign?->design_name)
                            ?: (trim((string) $item->mixDesign?->concreteGrade?->name)
                                ?: trim((string) $item->mixDesign?->grade)));
                    return [
                        'name' => $name,
                        'metadata' => 'UOM: ' . ($item->uom?->unit_code ?: ($item->uom?->unit_name ?: '-'))
                            . ' | Unit price: ' . ($item->price_unit !== null ? '₹ ' . number_format((float) $item->price_unit, 2) : '-'),
                    ];
                })->unique(fn ($description) => json_encode($description))->values();
                if ($descriptions->isNotEmpty()) {
                    foreach ($descriptions as $description) {
                        if ($description['name'] !== '') {
                            $productName = '[' . $description['name'] . ']';
                            $details .= "\n" . $productName;
                            $detailLines[] = ['text' => $productName, 'bold' => true];
                        }
                        $details .= "\n" . $description['metadata'];
                        $detailLines[] = ['text' => $description['metadata'], 'bold' => false];
                    }
                }
                $dispatches = $statementDispatches->filter(fn ($dispatch) =>
                    (int) $dispatch->getRelation('status')?->invoice_id === (int) $inv->id
                    || (strtolower((string) $inv->invoice_label) === 'dispatch' && (string) $dispatch->id === (string) $inv->ref_id));
                foreach ($dispatches as $dispatch) {
                    $dispatchDetails = 'Truck: ' . ($dispatch->truck?->registration ?: '-')
                        . ' | Batch No: ' . ($dispatch->batch?->batch_no ?? '-')
                        . ' | Delivered Qty: ' . number_format((float) $dispatch->delivered_qty, 3) . ' m³';
                    $details .= "\n" . $dispatchDetails;
                    $detailLines[] = ['text' => $dispatchDetails, 'bold' => false];
                }
            }
            if (!empty($inv->remarks)) {
                $details .= "\n" . $inv->remarks;
                $detailLines[] = ['text' => $inv->remarks, 'bold' => false];
            }

            $items->push([
                'timestamp'    => $inv->invoice_date ? Carbon::parse($inv->invoice_date)->timestamp : 0,
                'raw_date'     => $inv->invoice_date ? Carbon::parse($inv->invoice_date)->format('Y-m-d') : '',
                'date'         => $inv->invoice_date ? Carbon::parse($inv->invoice_date)->format('d-m-Y') : '-',
                'sort_order'   => 1,
                'id'           => $inv->id,
                'transactions' => $label,
                'narration'    => $label . ' ' . $invNum,
                'details'      => $details,
                'detail_lines' => $detailLines,
                'type'         => $isNote ? $voucherType : ($isBill ? 'BILL' : 'INV'),
                'voucher_type' => $voucherType,
                'voucher_no'   => $invNum,
                'debit'        => $isCredit ? 0.0 : $invTotal,
                'credit'       => $isCredit ? $invTotal : 0.0,
                'discount'     => $isNote ? 0.0 : (float)($inv->discount_total ?? $inv->discount_amount ?? 0),
            ]);
        }

        foreach ($receiptsList as $p) {
            $pAmt    = round((float)($p->amount ?? 0), 2);
            $rcptNum = $p->reference ?: ('RCPT-' . $p->id);
            $details = $rcptNum;
            if ($p->ledger?->title) {
                $details .= "\n" . $p->ledger->title;
            }
            if ($p->transaction_mode) {
                $details .= " (" . ucfirst($p->transaction_mode) . ")";
            }
            if (!empty($p->description)) {
                $details .= "\n" . $p->description;
            }

            $items->push([
                'timestamp'    => $p->transaction_date ? Carbon::parse($p->transaction_date)->timestamp : 0,
                'raw_date'     => $p->transaction_date ? Carbon::parse($p->transaction_date)->format('Y-m-d') : '',
                'date'         => $p->transaction_date ? Carbon::parse($p->transaction_date)->format('d-m-Y') : '-',
                'sort_order'   => 2,
                'id'           => $p->id,
                'transactions' => 'Payment Received',
                'narration'    => 'Receipt ' . $rcptNum,
                'details'      => $details,
                'type'         => 'RCPT',
                'voucher_type' => 'RECEIPT',
                'voucher_no'   => $rcptNum,
                'debit'        => 0.0,
                'credit'       => $pAmt,
                'discount'     => 0.0,
            ]);
        }

        foreach ($paymentsList as $p) {
            $pAmt    = round((float)($p->amount ?? 0), 2);
            $pmtNum  = $p->reference ?: ('PMT-' . $p->id);
            $details = $pmtNum;
            foreach ($p->allocations as $allocation) {
                if ($bill = $allocation->invoice) {
                    $details .= "\nAgainst bill: " . $bill->full_number . ' - ₹ '
                        . number_format((float) $allocation->amount, 2);
                }
            }
            if ($p->ledger?->title) {
                $details .= "\n" . $p->ledger->title;
            }
            if (!empty($p->description)) {
                $details .= "\n" . $p->description;
            }

            $items->push([
                'timestamp'    => $p->transaction_date ? Carbon::parse($p->transaction_date)->timestamp : 0,
                'raw_date'     => $p->transaction_date ? Carbon::parse($p->transaction_date)->format('Y-m-d') : '',
                'date'         => $p->transaction_date ? Carbon::parse($p->transaction_date)->format('d-m-Y') : '-',
                'sort_order'   => 3,
                'id'           => $p->id,
                'transactions' => 'Payment Made',
                'narration'    => 'Payment ' . $pmtNum,
                'details'      => $details,
                'type'         => 'PMT',
                'voucher_type' => 'PAYMENT',
                'voucher_no'   => $pmtNum,
                'debit'        => $pAmt,
                'credit'       => 0.0,
                'discount'     => 0.0,
            ]);
        }

        foreach ($periodJel as $line) {
            $dr        = round((float)($line->debit_amount ?? 0), 2);
            $cr        = round((float)($line->credit_amount ?? 0), 2);
            $vNum      = $line->entry?->voucher_number ?: ('JV-' . $line->id);
            $vType     = strtoupper($line->entry?->voucher_type ?? 'JOURNAL');
            $isDiscount = $this->isDiscountLine($line);

            if ($isDiscount) {
                $discAmt = abs($cr != 0 ? $cr : $dr);
                $details = $vNum . "\n" . ($line->line_narration ?: $line->entry?->narration ?: 'Sales Discount');
                $vDate   = $line->entry?->voucher_date;

                $items->push([
                    'timestamp'    => $vDate ? Carbon::parse($vDate)->timestamp : 0,
                    'raw_date'     => $vDate ? Carbon::parse($vDate)->format('Y-m-d') : '',
                    'date'         => $vDate ? Carbon::parse($vDate)->format('d-m-Y') : '-',
                    'sort_order'   => 4,
                    'id'           => $line->id,
                    'transactions' => 'Sales Discount',
                    'narration'    => $vType . ' ' . $vNum,
                    'details'      => $details,
                    'type'         => $vType,
                    'voucher_type' => $vType,
                    'voucher_no'   => $vNum,
                    'debit'        => 0.0,
                    'credit'       => 0.0,
                    'discount'     => $discAmt,
                ]);
            } else {
                $label   = match (true) {
                    str_contains($vType, 'CREDIT') => 'Credit Note',
                    str_contains($vType, 'DEBIT')  => 'Debit Note',
                    default                        => 'Journal Voucher',
                };
                $details = $vNum . "\n" . ($line->line_narration ?: $line->entry?->narration ?: $label);
                $vDate   = $line->entry?->voucher_date;

                $items->push([
                    'timestamp'    => $vDate ? Carbon::parse($vDate)->timestamp : 0,
                    'raw_date'     => $vDate ? Carbon::parse($vDate)->format('Y-m-d') : '',
                    'date'         => $vDate ? Carbon::parse($vDate)->format('d-m-Y') : '-',
                    'sort_order'   => 4,
                    'id'           => $line->id,
                    'transactions' => $label,
                    'narration'    => $vType . ' ' . $vNum,
                    'details'      => $details,
                    'type'         => $vType,
                    'voucher_type' => $vType,
                    'voucher_no'   => $vNum,
                    'debit'        => $dr,
                    'credit'       => $cr,
                    'discount'     => 0.0,
                ]);
            }
        }

        foreach ($periodDiscounts as $discount) {
            $date = Carbon::parse($discount->date);
            $number = $discount->reference_number ?: 'DISC-'.$discount->id;
            $items->push([
                'timestamp' => $date->timestamp, 'raw_date' => $date->format('Y-m-d'),
                'date' => $date->format('d-m-Y'), 'sort_order' => 4, 'id' => $discount->id,
                'transactions' => 'Discount', 'narration' => 'Discount '.$number,
                'details' => $number.($discount->note ? "\n".$discount->note : ''),
                'type' => 'DISCOUNT', 'voucher_type' => 'DISCOUNT', 'voucher_no' => $number,
                'debit' => 0.0, 'credit' => 0.0, 'discount' => abs((float)$discount->amount),
            ]);
        }

        // Sort items by raw_date asc, then sort_order asc, then id asc
        $sortedItems = $items->sort(function ($a, $b) {
            if ($a['raw_date'] !== $b['raw_date']) {
                return strcmp($a['raw_date'], $b['raw_date']);
            }
            if ($a['sort_order'] !== $b['sort_order']) {
                return $a['sort_order'] <=> $b['sort_order'];
            }
            return $a['id'] <=> $b['id'];
        })->values();

        // 8. Build Running Balance Rows
        $runningBalance = $openingBalance;
        $rows = [];

        $openingDr = $openingBalance > 0 ? abs($openingBalance) : 0.0;
        $openingCr = $openingBalance < 0 ? abs($openingBalance) : 0.0;

        // Row 1: Opening Balance Row
        $rows[] = [
            's_no'                    => 1,
            'date'                    => $startDateOnly ? Carbon::parse($startDateOnly)->format('d-m-Y') : '-',
            'raw_date'                => $startDateOnly ?: '',
            'transactions'            => 'Opening Balance',
            'narration'               => 'Opening Balance',
            'details'                 => 'Opening Balance',
            'type'                    => '-',
            'voucher_type'            => 'OPENING',
            'voucher_no'              => '---',
            'invoice_bill_display'    => '-',
            'receipt_payment_display' => '-',
            'discount_display'        => '-',
            'balance_display'         => ($openingBalance != 0 ? ($openingBalance > 0 ? 'Dr ' : 'Cr ') : '') . '₹ ' . number_format(abs($openingBalance), 2),
            'balance_type'            => $openingBalance >= 0 ? 'Dr' : 'Cr',
            'balance'                 => $openingBalance,
            'debit'                   => $openingDr,
            'credit'                  => $openingCr,
            'discount'                => 0.0,
            'is_opening'              => true,
        ];

        $sNo = 2;
        foreach ($sortedItems as $it) {
            $debit  = (float)$it['debit'];
            $credit = (float)$it['credit'];
            $disc   = (float)$it['discount'];

            // Invoice totals already include their own discounts. Only standalone
            // discount rows cause an additional subtraction from outstanding.
            $isDocument = in_array($it['transactions'], ['Sales Invoice', 'Bill', 'Credit Note', 'Debit Note'], true);
            $isPayment = in_array($it['transactions'], ['Payment Received', 'Payment Made'], true);
            $balanceDiscount = $isDocument ? 0.0 : abs($disc);
            $runningBalance = round($runningBalance + $debit - $credit - $balanceDiscount, 2);
            $salesDiscount  += $disc;

            $rows[] = [
                's_no'                    => $sNo++,
                'id'                      => $it['id'],
                'date'                    => $it['date'],
                'raw_date'                => $it['raw_date'],
                'transactions'            => $it['transactions'],
                'narration'               => $it['narration'],
                'details'                 => $it['details'],
                'detail_lines'            => $it['detail_lines'] ?? null,
                'type'                    => $it['type'],
                'voucher_type'            => $it['voucher_type'],
                'voucher_no'              => $it['voucher_no'],
                'invoice_bill_display'    => ($isDocument || (!$isPayment && $debit > 0)) ? '₹ ' . number_format($debit + $credit, 2) : '-',
                'receipt_payment_display' => ($isPayment || (!$isDocument && $credit > 0)) ? '₹ ' . number_format($debit + $credit, 2) : '-',
                'discount_display'        => $disc > 0 ? '₹ ' . number_format($disc, 2) : '-',
                'balance_display'         => ($runningBalance != 0 ? ($runningBalance > 0 ? 'Dr ' : 'Cr ') : '') . '₹ ' . number_format(abs($runningBalance), 2),
                'balance_type'            => $runningBalance >= 0 ? 'Dr' : 'Cr',
                'balance'                 => $runningBalance,
                'debit'                   => $debit,
                'credit'                  => $credit,
                'discount'                => $disc,
                'is_opening'              => false,
            ];
        }

        $closingBalance = $runningBalance;

        $accountSummary = [
            'opening_balance'         => (float)$openingBalance,
            'opening_balance_display' => ($openingBalance != 0 ? ($openingBalance > 0 ? 'Dr ' : 'Cr ') : '') . '₹ ' . number_format(abs($openingBalance), 2),
            'invoiced_tax'            => (float)$invoicedTaxTotal,
            'invoiced_tax_display'    => $invoicedTaxTotal > 0 ? '₹ ' . number_format($invoicedTaxTotal, 2) : '0',
            'invoiced_nontax'         => (float)$invoicedNonTaxTotal,
            'invoiced_nontax_display' => $invoicedNonTaxTotal > 0 ? '₹ ' . number_format($invoicedNonTaxTotal, 2) : '0',
            'total_invoiced'          => (float)$totalInvoiced,
            'total_invoiced_display'  => $totalInvoiced > 0 ? '₹ ' . number_format($totalInvoiced, 2) : '0',
            'sales_discount'          => (float)$salesDiscount,
            'sales_discount_display'  => $salesDiscount > 0 ? '₹ ' . number_format($salesDiscount, 2) : '0',
            'purchased'               => (float)$purchased,
            'purchased_display'       => $purchased > 0 ? '₹ ' . number_format($purchased, 2) : '0',
            'amount_received'         => (float)$amountReceived,
            'amount_received_display' => $amountReceived > 0 ? '₹ ' . number_format($amountReceived, 2) : '0',
            'amount_paid'             => (float)$amountPaid,
            'amount_paid_display'     => $amountPaid > 0 ? '₹ ' . number_format($amountPaid, 2) : '0',
            'credit_notes'            => $creditNotes,
            'debit_notes'             => $debitNotes,
            'credits'                 => (float)$credits,
            'credits_display'         => $credits > 0 ? '₹ ' . number_format($credits, 2) : '0',
            'balance_due'             => (float)$closingBalance,
            'balance_due_display'     => ($closingBalance != 0 ? ($closingBalance > 0 ? 'Dr ' : 'Cr ') : '') . '₹ ' . number_format(abs($closingBalance), 2),
            'balance_due_type'        => $closingBalance >= 0 ? 'Dr' : 'Cr',
        ];

        $balanceDueDisplay = ($closingBalance != 0 ? ($closingBalance > 0 ? 'Dr ' : 'Cr ') : '') . '₹ ' . number_format(abs($closingBalance), 2);

        return [
            'is_single_patron'     => true,
            'plant'                => $plant,
            'patron'               => $patron,
            'phone'                => $phone,
            'start'                => $start,
            'end'                  => $end,
            'start_formatted'      => $startDateOnly ? Carbon::parse($startDateOnly)->format('d-m-Y') : '',
            'end_formatted'        => $endDateOnly ? Carbon::parse($endDateOnly)->format('d-m-Y') : '',
            'transactions'         => $rows,
            'ledger_transactions'  => $rows,
            'account_summary'      => $accountSummary,
            'balance_due_display'  => $balanceDueDisplay,
            'balance_due'          => (float)$closingBalance,
            'opening_balance'      => (float)$openingBalance,
            'total_amount'         => (float)$closingBalance,
            'generated_at'         => now()->format('d/m/Y h:i A'),
            'filters'              => $params,
        ];
    }

    private function commercialDocumentQuery($plantId)
    {
        $types = array_merge(\App\Support\InvoiceClassification::aliases('Invoice'),
            \App\Support\InvoiceClassification::aliases('Bill'), ['credit_note', 'debit_note']);
        return Invoice::query()->whereIn('invoice_type', $types)
            ->when($plantId, fn ($query) => $query->where('plant_id', $plantId))
            ->where(function ($query) {
                $query->where(function ($documents) {
                    $documents->whereNotIn('invoice_type', ['credit_note', 'debit_note'])
                        ->where(fn ($status) => $status->whereNull('status')->orWhereRaw('LOWER(status) != ?', ['cancelled']));
                })->orWhere(function ($notes) {
                    $notes->whereIn('invoice_type', ['credit_note', 'debit_note'])
                        ->whereRaw('LOWER(status) IN (?, ?)', ['approved', 'paid']);
                });
            });
    }

    private function documentDirection(Invoice $document): int
    {
        return in_array(strtolower((string) $document->invoice_type), ['bill', 'purchase', 'credit_note'], true) ? -1 : 1;
    }

    private function discountQuery(?int $plantId): \Illuminate\Database\Eloquent\Builder
    {
        return AccountDiscount::query()->where('status', 1)->whereNull('deleted_at')
            ->when($plantId, fn($q) => $q->where('plant_id', $plantId));
    }

    private function isDiscountLine(JournalEntryLine $line): bool
    {
        return strtolower($line->entry?->ref_module ?? '') === 'discount'
            || str_contains(strtolower($line->entry?->voucher_type ?? ''), 'discount')
            || str_contains(strtolower($line->entry?->voucher_number ?? ''), 'disc')
            || str_contains(strtolower(($line->line_narration ?? '').' '.($line->entry?->narration ?? '')), 'discount');
    }

    public function targetName(array $params): string
    {
        return isset($params['patron_id']) && $params['patron_id']
            ? (Patron::whereNull('deleted_at')->find($params['patron_id'])?->legal_name ?? 'Customer Outstanding Report')
            : (in_array($params['outstanding_group'] ?? null, ['vendor', 'bill'], true) ? 'All Vendors Outstanding Report' : 'All Customers Outstanding Report');
    }
}
