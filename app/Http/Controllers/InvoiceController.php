<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Patron;
use App\Models\Site;
use App\Models\Tax;
use App\Models\Accounts;
use App\Http\Requests\StoreInvoiceRequest;
use App\Http\Requests\UpdateInvoiceRequest;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Concerns\AuthorizesModule;
use App\Models\CustomSetting;
use Illuminate\Support\Facades\DB;

class InvoiceController extends Controller
{
    use AuthorizesModule;
    protected string $module = 'invoice';

    public function index(Request $request)
    {
        $this->authorizeModule('menu'); 
        $plantId = session('active_plant_id');
        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'search' => ['nullable', 'string', 'max:200'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', ...($request->filled('start_date') ? ['after_or_equal:start_date'] : [])],
            'sort' => ['nullable', 'in:created_at,invoice_number,partner.legal_name,total_amount,invoice_date'],
            'direction' => ['nullable', 'in:asc,desc'],
        ]);
        $filters = [
            'page' => (int) ($validated['page'] ?? 1), 'search' => trim($validated['search'] ?? ''),
            'start_date' => $validated['start_date'] ?? null, 'end_date' => $validated['end_date'] ?? null,
            'sort' => $validated['sort'] ?? 'created_at', 'direction' => $validated['direction'] ?? 'desc',
        ];
        $query = Invoice::query()->where('plant_id', $plantId)
            ->whereIn('invoice_type', \App\Support\InvoiceClassification::aliases('Invoice'));
        if ($filters['start_date']) $query->where('invoice_date', '>=', $filters['start_date']);
        if ($filters['end_date']) $query->where('invoice_date', '<', \Carbon\Carbon::parse($filters['end_date'])->addDay()->toDateString());
        if ($filters['search'] !== '') {
            $search = '%' . strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $fullNumber = DB::getDriverName() === 'sqlite'
                ? "COALESCE(prefix, '') || COALESCE(invoice_number, '')"
                : "CONCAT(COALESCE(prefix, ''), COALESCE(invoice_number, ''))";
            $query->where(function ($q) use ($search, $fullNumber) {
                $q->whereRaw("invoice_number LIKE ? ESCAPE '!'", [$search])
                    ->orWhereRaw("($fullNumber) LIKE ? ESCAPE '!'", [$search])
                    ->orWhereRaw("status LIKE ? ESCAPE '!'", [$search])
                    ->orWhereHas('partner', fn ($q) => $q->whereRaw("legal_name LIKE ? ESCAPE '!'", [$search]))
                    ->orWhereHas('account', fn ($q) => $q->whereRaw("title LIKE ? ESCAPE '!'", [$search]));
            });
        }
        if ($filters['sort'] === 'partner.legal_name') {
            $query->orderBy(DB::table('mm_patrons')->select('legal_name')->whereColumn('mm_patrons.id', 'mm_invoices.partner_id')->limit(1), $filters['direction']);
        } else {
            $query->orderBy($filters['sort'], $filters['direction']);
        }
        $invoices = $query->orderBy('mm_invoices.id', $filters['direction'])
            ->with(['partner:id,legal_name', 'account:id,title', 'destroyer:id,username',
                'items.uom:id,unit_code', 'items.tax', 'adjustmentNotes', 'einvoiceRelation', 'ewaybillDetail'])
            ->paginate(30, ['*'], 'page', $filters['page']);

        return Inertia::render('Invoices/Index', [
            'invoices' => $invoices->items(),
            'pagination' => ['total' => $invoices->total(), 'page' => $invoices->currentPage(), 'per_page' => 30],
            'registryFilters' => $filters,
            'patrons' => fn () => PatronsDropdown()->map(fn ($patron) => [
                'label' => $patron->legal_name,
                'value' => $patron->id,
                'due_date_days' => $patron->due_date_days,
            ])->values(),
            'taxes'   => fn () => Tax::forPlant($plantId)->ofTaxType('sales')->ofGroup(['GST', 'IGST'])->parentOnly()->where('status', 1)->with('children')->orderBy('tax_name')->get()->map(fn($t) => [
                'label' => $t->tax_name,
                'value' => $t->id,
                'tax_type' => $t->tax_type,
                'rate'  => $t->tax_rate,
                'component_rates' => $t->children->pluck('tax_rate')->map(fn($rate) => (float) $rate)->all(),
            ]),
            'accounts' => fn () => toSelectOptions(LedgersDropdown('REVENUE'), 'title'),
            'mixdesign' => fn () => MixDesignsOptions(),
            'units'    => fn () => toSelectOptions(Productunit(), 'unit_code'),
            'machines' => fn () => toSelectOptions(MachinesDropdown(), 'registration', 'registration'),
            'instant_invoice_patron' => fn () => CustomSetting::getForModule(session('active_entity_id'), 'invoice')['instant_invoice_patron'] ?? 0,
            'next_invoice_number' => fn () => Invoice::generateNumber($plantId, 'sales')['full_number'],
            'next_invoice_details' => fn () => Invoice::generateNumber($plantId, 'sales'),
        ]);
    }

    public function patronDestination(Request $request)
    {
        $this->authorizeModule('view');
        $plantId = (int) session('active_plant_id');
        $id = $request->validate(['partner_id' => 'required|integer|min:1'])['partner_id'];
        $patron = Patron::where('plant_id', $plantId)->with(['contacts.addresses.state', 'addresses.state'])->findOrFail($id);
        $billing = \App\Services\PrintDataFormatter::formatPartner($patron);
        $siteFields = ['id', 'name', 'site_address_1', 'site_address_2', 'city', 'state', 'zipcode', 'country'];
        $sites = Site::invoiceDestinations($plantId, $patron->id)->orderBy('name')->get($siteFields);

        return response()->json([
            'address' => implode(', ', array_filter([$billing['address'], $billing['city'], $billing['state'], $billing['pin']])),
            'billing' => collect($billing)->only(['name', 'address', 'city', 'state', 'pin', 'gstin']),
            'plant_id' => $plantId,
            'sites' => $sites->map->only($siteFields),
        ]);
    }

    private function validateUnloadSite(array $data, ?Invoice $invoice = null): void
    {
        $id = $data['unload_site_id'] ?? null;
        if (!$id || ($invoice && (int) $invoice->unload_site_id === (int) $id && (int) $invoice->partner_id === (int) $data['partner_id'])) {
            return;
        }
        if (!Site::invoiceDestinations((int) session('active_plant_id'), (int) $data['partner_id'])->whereKey($id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['unload_site_id' => 'Select an unload site available to this patron and plant.']);
        }
    }

    public function store(StoreInvoiceRequest $request)
    {
        \App\Support\DocumentNumberAccess::validate($request, 'INVOICE', 'invoice_number');
        // dd(request()->all());
        $this->authorizeModule('create');
        $plantId = session('active_plant_id');

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $plantId) {
            $validated = $request->validated();
            $this->validateUnloadSite($validated);
            $fromDispatch = !empty($validated['dispatch_ids']);
            $validated['invoice_type'] = 'Invoice';
            $validated['invoice_label'] = $fromDispatch ? 'Dispatch' : 'Manual';
            
            // Enforce the plant's numbering settings or verified ledger prefix.
            $details = Invoice::generateNumber($plantId, $validated['invoice_type'] ?? 'Invoice', $validated['account_id'] ?? null);
            $validated['prefix'] = $details['prefix'];

            // Auto-generate numbering if not provided
            if (empty($validated['invoice_number'])) {
                $validated['invoice_number'] = $details['next_number'];
            } else {
                $validated['invoice_number'] = Invoice::normalizeNumber((string) $validated['invoice_number'], $details);
            }

            // Detect tax inclusive setting
            $isTaxInclusive = (bool)($validated['is_tax_inclusive'] ?? false);
            if (!$isTaxInclusive && $request->has('dispatch_ids') && is_array($request->dispatch_ids)) {
                $dispatches = \App\Models\Dispatch::whereIn('id', $request->dispatch_ids)->get();
                if ($dispatches->contains(fn($d) => (bool)$d->is_tax_inclusive)) {
                    $isTaxInclusive = true;
                }
            }
            $validated['is_tax_inclusive'] = $isTaxInclusive;

            $dueDate = $validated['due_date'] ?? null;
            if (!$dueDate) {
                $dueDays = Patron::where('plant_id', $plantId)->whereKey($validated['partner_id'])->value('due_date_days') ?? 0;
                $dueDate = \Illuminate\Support\Carbon::parse($validated['invoice_date'])->addDays((int) $dueDays)->toDateString();
            }

            // Ensure mandatory fields and defaults
            $invoice = Invoice::createWithItems(array_merge($validated, [
                'plant_id'        => $plantId,
                'status'          => Invoice::STATUS_APPROVED,
                'due_date'        => $dueDate,
                'einvoice_status' => 0,
                'created_by'      => Auth::id(),
            ]));

            // If dispatch-wise invoicing, update the dispatches with the invoice info
            if ($request->has('dispatch_ids') && is_array($request->dispatch_ids)) {
                $dispatches = \App\Models\Dispatch::whereIn('id', $request->dispatch_ids)->get();
                foreach ($dispatches as $dispatch) {
                    $dispatch->invoice($invoice);
                }
            }

            $invoice->postToAccounting();

            return redirect()->back()->with('success', 'Invoice created successfully as ' . $invoice->invoice_number);
        });
    }

    public function getUninvoicedDispatches(Request $request)
    {
        $this->authorizeModule('menu');
        
        $validated = $request->validate([
            'partner_id' => 'required|exists:mm_patrons,id',
            'start_date' => 'required|date',
            'end_date'   => 'required|date',
        ]);

        $startDate = \Illuminate\Support\Carbon::parse($validated['start_date'])->startOfDay();
        $endDate   = \Illuminate\Support\Carbon::parse($validated['end_date'])->endOfDay();

        $dispatches = \App\Models\Dispatch::with(['mixDesign.concreteGrade', 'mixDesign.unit', 'truck', 'status', 'batch', 'uom'])
            ->where('customer_id', $validated['partner_id'])
            ->where(function($q) use ($startDate, $endDate) {
                $q->whereBetween('dispatch_time', [$startDate, $endDate])
                  ->orWhereBetween('created_at', [$startDate, $endDate]);
            })->whereHas('batch',function($q){
                $q->where('status',3);
            })
            ->whereHas('status', function($q) {
                $q->whereNull('invoice_id');
            })
            ->latest()
            ->get();

        return response()->json($dispatches);
    }

    public function checkInvoiceNumber(Request $request)
    {
        $this->authorizeModule('menu');
        $plantId = session('active_plant_id');

        $rawNumber = trim((string)$request->query('invoice_number', ''));
        $accountId = $request->query('account_id');
        $type = $request->query('invoice_type', 'Invoice');
        $excludeId = $request->query('exclude_id');

        // Determine numbering from the plant settings and ledger, never client input.
        $gen = Invoice::generateNumber($plantId, $type, $accountId ? (int)$accountId : null);
        $prefix = $gen['prefix'];

        if ($rawNumber === '') {
            return response()->json([
                'exists' => false,
                'available' => true,
                'message' => '',
                'full_number' => '',
                'prefix' => $prefix,
            ]);
        }

        $numOnly = Invoice::normalizeNumber($rawNumber, $gen);
        $fullNumber = $prefix . $numOnly;
        $exists = Invoice::numberExists((int) $plantId, $prefix, $numOnly, $excludeId ? (int) $excludeId : null);

        return response()->json([
            'exists' => $exists,
            'available' => !$exists,
            'full_number' => $fullNumber,
            'message' => $exists
                ? "Invoice #{$fullNumber} already exists in this plant. Duplicate not allowed."
                : "Invoice #{$fullNumber} is available.",
        ]);
    }

    public function getNextNumber(Request $request)
    {
        $this->authorizeModule('menu');
        $plantId = session('active_plant_id');
        $accountId = $request->query('account_id');
        $type = $request->query('invoice_type', 'Invoice');

        $details = Invoice::generateNumber($plantId, $type, $accountId ? (int)$accountId : null);

        return response()->json($details);
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice)
    {
        \App\Support\DocumentNumberAccess::validate($request, 'INVOICE', 'invoice_number', $invoice);
        $this->authorizeModule('edit');

        if ($invoice->status !== Invoice::STATUS_DRAFT && !$request->has('status')) {
            return redirect()->back()->withErrors(['error' => 'Only draft invoices can be edited.']);
        }

        $data = $request->validated();
        if ((int) $invoice->partner_id !== (int) $data['partner_id']) {
            $data['unload_site_id'] ??= null;
        }
        $this->validateUnloadSite($data, $invoice);
        $invoice->updateWithItems(array_merge($data, [
            'updated_by' => Auth::id(),
        ]));

        return redirect()->back()->with('success', 'Invoice updated successfully.');
    }

    public function show(Invoice $invoice)
    {
        // Handle manually if needed or use withTrashed in Route binding if possible.
        // But since $invoice is already resolved by Route Model Binding, if it was deleted, it would 404.
        // We should change the Route Binding or handle it here.
        $this->authorizeModule('view');
        
        return response()->json(
            $invoice->load([
                'partner:id,legal_name',
                'unloadSite:id,name',
                'items.tax',
                'items.uom:id,unit_code',
                'orderTaxes',
                'account:id,title',
                'createdBy:id,username',
                'destroyer:id,username',
            ])
        );
       
    }

    public function outstanding(Request $request)
    {
        $this->authorizeModule('menu');
        $plantId = session('active_plant_id');
// dd($request->all());
        $query = Invoice::where('plant_id', $plantId)
            ->whereIn('status', ['Approved', 'approved', 'APPROVED'])
            ->where('balance_amount', '>', 0);

        if ($request->has('partner_id')) {
            $query->where('partner_id', $request->partner_id);
        }

        if ($request->has('type') || $request->has('invoice_type')) {
            // 'sales' or 'bill'
            $query->whereIn('invoice_type', \App\Support\InvoiceClassification::aliases($request->input('invoice_type', $request->type)));
        }
// dd($query->latest()->get());
        return response()->json($query->latest()->get());
    }

    public function printTaxInvoice(Request $request, $id)
    {
        $realId = $id;
        try { $realId = decrypt($id); } catch (\Exception $e) { }

        $invoice = Invoice::with([
            'plant.entity.bankAccounts',
            'plant.addresses.state',
            'partner.addresses.state',
            'items.tax',
            'items.uom',
        ])->findOrFail($realId);

        $copyType = $request->get('copy') ?? ($invoice->is_duplicate ? 'DUPLICATE' : 'ORIGINAL');

        if ($request->get('download') === 'pdf') {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdfs.invoices.tax_invoice', [
                'invoice' => $invoice,
                'copy_type' => $copyType,
                'is_pdf' => true,
            ]);
            return $pdf->download("Tax_Invoice_{$invoice->full_number}.pdf");
        }

        return view('pdfs.invoices.tax_invoice', [
            'invoice' => $invoice,
            'copy_type' => $copyType,
        ]);
    }

    public function destroy($id)
    {
        $this->authorizeModule('delete');

        $realId = $id;
        try {
            $realId = decrypt($id);
        } catch (\Exception $e) {
            // If it wasn't encrypted or failed decrypt, try using raw id
        }

        $invoice = Invoice::findOrFail($realId);

        DB::transaction(function () use ($invoice) {
            $invoice->delete();
        });

        return redirect()->back()->with('success', 'Invoice voided successfully.');
    }
}
