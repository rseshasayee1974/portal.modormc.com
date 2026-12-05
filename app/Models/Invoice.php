<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\DB;
use App\Traits\PostsToAccounting;
use App\Traits\PlantScoping;
use App\Models\JournalEntry;
use App\Contracts\Postable;
use App\DTO\TaxLineDTO;
use App\DTO\AdjustmentLineDTO;
use App\Accounting\AccountingPostingService;
use App\Accounting\LedgerResolver;
use App\Models\AccountDefaultSetting;
use Carbon\Carbon;
use Illuminate\Support\Collection;

use App\Traits\TracksModelChanges;
class Invoice extends Model implements Postable
{
        use HasFactory, SoftDeletes, PostsToAccounting, PlantScoping, TracksModelChanges;

    protected $table = 'mm_invoices';

    protected $fillable = [
        'plant_id', 'partner_id', 'unload_site_id', 'account_id',
        'invoice_type', 'invoice_label', 'ref_id', 'ref_title',
        'invoice_number', 'prefix', 'invoice_date', 'due_date', 'period',
        'subtotal', 'global_discount_type', 'global_discount', 'discount_total', 'tax_amount', 'adjustment',
        'shipping_charges', 'shipping_tax_id',
        'total_amount', 'round_off', 'tds_amount', 'tds_tax_id',
        'paid_amount', 'balance_amount',
        'status', 'is_tax_inclusive', 'is_duplicate', 'is_sent', 'is_reconciled',
        'is_active', 'notes',
        'created_by', 'updated_by',
    ];

    protected $appends = ['encrypted_id', 'full_number', 'einvoice_irn', 'einvoice_ack_no', 'einvoice_ack_date', 'einvoice_qr_code', 'einvoice_status', 'eway_bill_no', 'eway_bill_date', 'eway_bill_valid_until'];

    public function getEncryptedIdAttribute()
    {
        return encrypt($this->id);
    }

    public function getFullNumberAttribute()
    {
        $prefix = $this->prefix ?? '';
        $num = trim((string)($this->invoice_number ?? ''));
        if (!empty($prefix) && str_starts_with($num, $prefix)) {
            $num = trim(substr($num, strlen($prefix)));
        }
        $num = trim($num, " \t\n\r\0\x0B/-");
        if ($num === '') {
            $num = (string)$this->id;
        }
        $cleanPrefix = !empty($prefix) ? (str_ends_with($prefix, '/') ? $prefix : $prefix . '/') : '';
        return $cleanPrefix . $num;
    }

    public function getEinvoiceIrnAttribute()
    {
        return $this->registeredEinvoice()?->einv_irn ?? $this->attributes['einvoice_irn'] ?? null;
    }

    public function getEinvoiceAckNoAttribute()
    {
        return $this->registeredEinvoice()?->einv_ackno ?? $this->attributes['einvoice_ack_no'] ?? null;
    }

    public function getEinvoiceAckDateAttribute()
    {
        return $this->registeredEinvoice()?->einv_ack_date ?? $this->attributes['einvoice_ack_date'] ?? null;
    }

    public function getEinvoiceQrCodeAttribute()
    {
        return $this->registeredEinvoice()?->einv_signed_qrcode ?? $this->attributes['einvoice_qr_code'] ?? null;
    }

    public function getEinvoiceStatusAttribute()
    {
        return $this->registeredEinvoice()?->einv_status ?? $this->attributes['einvoice_status'] ?? null;
    }

    public function getEwayBillNoAttribute()
    {
        return $this->resolveEwaybillDetail()?->ewaybill_no ?? $this->attributes['eway_bill_no'] ?? null;
    }

    public function getEwayBillDateAttribute()
    {
        return $this->resolveEwaybillDetail()?->ewaybill_date ?? $this->attributes['eway_bill_date'] ?? null;
    }

    public function getEwayBillValidUntilAttribute()
    {
        return $this->resolveEwaybillDetail()?->valid_upto ?? $this->attributes['eway_bill_valid_until'] ?? null;
    }

    protected $casts = [
        'invoice_date'     => 'date',
        'due_date'         => 'date',
        'is_tax_inclusive' => 'boolean',
        'tax_inclusive'    => 'boolean',
    ];

    public function setIsTaxInclusiveAttribute($value): void
    {
        $val = (bool) $value;
        $this->attributes['is_tax_inclusive'] = $val;
    }

    public function setTaxInclusiveAttribute($value): void
    {
        $val = (bool) $value;
        $this->attributes['is_tax_inclusive'] = $val;
    }

    public function setTotalAmountAttribute($value): void
    {
        $this->attributes['total_amount'] = round((float) $value, 0);
    }

    public function setBalanceAmountAttribute($value): void
    {
        $this->attributes['balance_amount'] = round((float) $value, 0);
    }

    // ------------------------------------------------------------------ constants
    const STATUS_DRAFT     = 'Draft';
    const STATUS_APPROVED  = 'Approved';
    const STATUS_PAID      = 'Paid';
    const STATUS_CANCELLED = 'Cancelled';

    public static array $statuses = ['Draft', 'Approved', 'Paid', 'Cancelled'];

    // ------------------------------------------------------------------ boot / audit
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($m) {
            $plantId = (int)($m->plant_id ?: session('active_plant_id') ?: 1);
            $m->plant_id = $plantId;

            if (DB::transactionLevel() > 0) {
                Plant::withoutGlobalScopes()->whereKey($plantId)->lockForUpdate()->first();
            }

            // Generate default details for prefix and next number
            $type = strtolower((string) $m->invoice_type);
            $isNote = in_array($type, ['credit_note', 'debit_note'], true);
            $details = self::generateNumber($plantId, $isNote ? $type : ($type === 'bill' ? 'bill' : ($m->invoice_label ?? $m->invoice_type ?? 'Invoice')), $m->account_id);
            if ($details['requires_ledger'] ?? false) {
                throw \Illuminate\Validation\ValidationException::withMessages(['account_id' => 'Select a ledger with a prefix for document numbering.']);
            }

            if ($isNote || ($details['number_suffix'] ?? null) !== null || empty($m->prefix) || in_array(trim($m->prefix), ['INV', 'INV/', 'Inv', 'Inv/'], true)) {
                $m->prefix = $details['prefix'];
            }

            if (empty($m->invoice_number)) {
                $m->invoice_number = $details['next_number'];
            }

            $m->invoice_number = self::normalizeNumber((string) $m->invoice_number, array_merge($details, ['prefix' => $m->prefix]));

            if ($m->numberAlreadyExists()) {
                throw new \Exception("The invoice number '{$m->prefix}{$m->invoice_number}' is already in use and active in the database.");
            }

            $m->adjustment = $m->adjustment ?? 0;
            $m->shipping_charges = $m->shipping_charges ?? 0;
            $m->round_off = $m->round_off ?? 0;
        });

        static::saving(function ($m) {
            $m->invoice_type = \App\Support\InvoiceClassification::normalizeInvoiceType($m->invoice_type);
            $m->document_type = null;
            $m->document_source = null;

            if (empty($m->prefix)) {
                $plantId = (int)($m->plant_id ?: session('active_plant_id') ?: 1);
                $details = self::generateNumber($plantId, strtolower((string) $m->invoice_type) === 'bill' ? 'bill' : ($m->invoice_label ?? $m->invoice_type ?? 'Invoice'), $m->account_id);
                $m->prefix = $details['prefix'];
            }

            if (!empty($m->prefix) && !empty($m->invoice_number) && str_starts_with((string)$m->invoice_number, $m->prefix)) {
                $m->invoice_number = substr($m->invoice_number, strlen($m->prefix));
            }

            if ($m->exists && ctype_digit((string) $m->invoice_number)
                && preg_match('/^(\d+)\/(\d{2}-\d{2})$/', (string) $m->getRawOriginal('invoice_number'), $parts)) {
                $width = str_starts_with($parts[1], '0') ? strlen($parts[1]) : 0;
                $m->invoice_number = str_pad((string) (int) $m->invoice_number, $width, '0', STR_PAD_LEFT) . '/' . $parts[2];
            }

            // Only check duplicate on saving if invoice_number or prefix was actually modified, and not during deactivation/deletion
            if ($m->exists && ($m->isDirty('invoice_number') || $m->isDirty('prefix')) && (int)$m->is_active === 1 && empty($m->deleted_at)) {
                if ($m->numberAlreadyExists()) {
                    throw new \Exception("The invoice number '{$m->prefix}{$m->invoice_number}' is already in use and active in the database.");
                }
            }
        });

        static::deleted(function ($m) {
            // Use withTrashed() and handle multiple possible ref_module values for backward compatibility
            JournalEntry::withTrashed()
                ->whereIn('ref_module', ['invoice', 'bill', 'credit_note', 'debit_note', 'purchase_credit_note', 'purchase_debit_note'])
                ->where('plant_id', $m->plant_id)
                ->where('ref_id', $m->id)
                ->get()
                ->each(function($entry) {
                    // Rename voucher number to avoid unique constraint violations on regeneration
                    // and mark as deleted for audit purposes.
                    $entry->updateQuietly([
                        'voucher_number' => $entry->voucher_number,
                        'is_deleted'     => 1,
                        'deleted_by'     => auth()->id(),
                        'deleted_at'     => now(),
                    ]);

                    // Also update lines
                    $entry->lines()->withTrashed()->update([
                        'is_deleted' => 1,
                        'deleted_by' => auth()->id(),
                        'deleted_at' => now(),
                    ]);
                    $entry->delete();
                });

            // Cascading soft deletes for invoice components
            $m->items->each->delete();
            $m->orderTaxes()->delete();

            // Release only the quantities belonging to the voided bill.
            if (in_array(strtolower((string) $m->invoice_type), ['bill', 'purchase'], true) && $m->ref_id) {
                foreach (\App\Models\PurchaseOrder::whereIn('id', explode(',', $m->ref_id))->lockForUpdate()->get() as $order) {
                    $linked = $m->items->whereNotNull('purchase_order_item_id');
                    foreach ($linked as $line) {
                        $item = $order->items()->find($line->purchase_order_item_id);
                        if ($item) {
                            $released = (new \App\Services\PurchaseReceiptBilling)->originalQuantity($order, $item, $m, $line);
                            $item->update(['invoiced_quantity' => max(0, (float)$item->invoiced_quantity - $released)]);
                        }
                    }
                    // Legacy bills predate line links; release their matching product quantities.
                    if ($linked->isEmpty()) {
                        foreach ($m->items as $line) {
                            $remaining = (float)$line->quantity;
                            foreach ($order->items()->where('product_id', $line->item_id)->where('product_uom', $line->uom_id)->get() as $item) {
                                $released = min($remaining, (float)$item->invoiced_quantity);
                                $item->update(['invoiced_quantity' => (float)$item->invoiced_quantity - $released]);
                                $remaining -= $released;
                            }
                        }
                    }
                    $latest = $order->bills()->whereKeyNot($m->id)->latest('id')->first();
                    $order->update([
                        'invoice_status' => $latest ? 1 : 0,
                        'billing_id' => $latest?->id,
                        'journal_status' => $latest ? 1 : 0,
                        'billed_date' => $latest?->invoice_date,
                        'state' => 'approved',
                    ]);
                }
            }
            // Reverse Dispatch Status if applicable
            $dispatches = \App\Models\Dispatch::whereHas('status', function ($q) use ($m) {
                $q->where('invoice_id', $m->id);
            })->get();
            foreach ($dispatches as $dispatch) {
                $dispatch->resetInvoice();
            }
        });
    }

    // ------------------------------------------------------------------ business logic

    /**
     * Generate the next plant series using custom numbering or the ledger prefix.
     */
    public static function generateNumber(?int $plantId = null, ?string $label = 'sales', ?int $accountId = null): array
    {
        $plantId = (int)($plantId ?: session('active_plant_id') ?: 1);
        $now = now();
        $startYear = $now->month >= 4 ? $now->year : $now->year - 1;
        $endYear = $startYear + 1;
        $fy = substr($startYear, -2) .'-'. substr($endYear, -2);

        $normalizedLabel = str_replace(' ', '_', strtolower(trim((string)$label)));
        $isNote = in_array($normalizedLabel, ['credit_note', 'debit_note'], true);
        $defaultPrefix = match ($normalizedLabel) {
            'purchase', 'bill' => 'BILL/',
            'credit_note' => 'CN/',
            'debit_note' => 'DN/',
            'batching', 'dispatch' => 'INV/',
            default => 'INV/',
        };

        $prefix = $defaultPrefix . $fy . '/';
        $ledger = null;
        if ($accountId) {
             $ledger = \App\Models\Ledger::withoutGlobalScopes()->where('plant_id', $plantId)->whereNull('deleted_at')->find($accountId);
             if (!$ledger) {
                 throw \Illuminate\Validation\ValidationException::withMessages(['account_id' => 'Select a ledger belonging to the active plant.']);
             }
             if (trim((string) $ledger->description) !== '') {
                 $desc = trim((string) $ledger->description);
                 if ($isNote) $desc = str_ireplace('{type}', rtrim($defaultPrefix, '/'), $desc);
                 if (stripos($desc, '{fy}') !== false) {
                     $prefix = str_ireplace('{fy}', $fy, $desc);
                     if ($isNote) $prefix = rtrim($prefix, '/') . '/';
                 } else {
                     $cleanDesc = rtrim($desc, '/');
                     $prefix = "{$cleanDesc}/{$fy}/";
                 }
             }
        }

        $suffix = null;
        $padding = 0;
        $startingNumber = 1;
        $requiresLedger = false;
        if (\Illuminate\Support\Facades\Schema::hasTable('mm_custom_settings')) {
            $settings = CustomSetting::getForModule($plantId, 'batching');
            $module = in_array($normalizedLabel, ['bill', 'purchase', 'debit_note'], true) ? 'billing' : 'invoice';
            $moduleSettings = CustomSetting::getForModule($plantId, $module);
            $settings = array_replace($settings, $moduleSettings);
            $customFormat = in_array($settings[$module . '_number_format'] ?? 0, [1, '1', 'prefix_number_fy'], true);
            if (!$isNote && ($settings[$module . '_number_format'] ?? null) === 'prefix_compact_fy_number') {
                $prefix = str_replace($fy, str_replace('-', '', $fy), $prefix);
            }

            if (!$isNote) {
                $padding = max(0, min(10, (int) ($settings[$module . '_number_padding'] ?? 0)));
                $startingNumber = max(1, (int) ($settings[$module . '_number_start'] ?? 1));
            }

            if ($customFormat) {
                $ledgerPrefix = preg_replace('~/\{fy\}(?=/|$)|^\{fy\}/?~i', '', trim((string) $ledger?->description));
                $ledgerPrefix = trim($ledgerPrefix, " \t\n\r\0\x0B/");
                if ($isNote) $ledgerPrefix = str_ireplace('{type}', rtrim($defaultPrefix, '/'), $ledgerPrefix);
                $prefix = $ledgerPrefix !== '' ? $ledgerPrefix . '/' : $defaultPrefix;
                $suffix = $fy;
            }
        }

        // A series belongs to a plant and prefix, even when several ledgers use it.
        // Keep automatic numbering past the active frontier while reusing deleted or inactive numbers after it.
        $highestActive = $startingNumber - 1;
        $reusable = [];
        $numbers = $requiresLedger ? collect() : self::numberSeries($plantId, $prefix, includeDeleted: true)
            ->get(['invoice_number', 'deleted_at', 'is_active']);
        foreach ($numbers as $invoice) {
            $sequence = self::sequenceValue((string) $invoice->invoice_number, $prefix, $suffix);
            if ($sequence === null || $sequence < $startingNumber) continue;
            if ($invoice->deleted_at === null && ($isNote || (int) $invoice->is_active === 1)) {
                $highestActive = max($highestActive, $sequence);
            } else {
                $reusable[$sequence] = true;
            }
        }
        $reusableAfterFrontier = array_filter(array_keys($reusable), fn (int $sequence) => $sequence > $highestActive);
        $next = $reusableAfterFrontier ? min($reusableAfterFrontier) : $highestActive + 1;
        $nextNumber = str_pad((string)$next, $padding, '0', STR_PAD_LEFT) . ($suffix !== null ? '/' . $suffix : '');

        return [
            'prefix' => $prefix,
            'next_number' => $nextNumber,
            'full_number' => $requiresLedger ? '' : $prefix . $nextNumber,
            'number_suffix' => $suffix,
            'number_padding' => $padding,
            'requires_ledger' => $requiresLedger,
        ];
    }

    public static function normalizeNumber(string $number, array $details): string
    {
        $number = trim($number);
        $prefix = $details['prefix'] ?? '';
        if ($prefix !== '' && strncasecmp($number, $prefix, strlen($prefix)) === 0) {
            $number = substr($number, strlen($prefix));
        }
        if ($number === '') return '';
        $suffix = $details['number_suffix'] ?? null;
        if ($suffix !== null) {
            if (str_ends_with($number, '/' . $suffix)) {
                $number = substr($number, 0, -strlen('/' . $suffix));
            }
            if (!ctype_digit($number) || (int) $number < 1) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'invoice_number' => 'Enter a positive sequence number or a full number ending in /' . $suffix . '.',
                ]);
            }
            return str_pad((string) (int) $number, (int) ($details['number_padding'] ?? 0), '0', STR_PAD_LEFT) . '/' . $suffix;
        }

        return ctype_digit($number) ? str_pad((string) (int) $number, (int) ($details['number_padding'] ?? 0), '0', STR_PAD_LEFT) : $number;
    }

    private static function numberSeries(int $plantId, string $prefix, bool $includeDeleted = false)
    {
        return self::withoutGlobalScopes()->where('plant_id', $plantId)
            ->when(!$includeDeleted, fn ($query) => $query->whereNull('deleted_at'))
            ->where(function ($query) use ($prefix) {
                $query->whereRaw('LOWER(prefix) = ?', [strtolower($prefix)])
                    ->orWhereRaw('LOWER(SUBSTR(invoice_number, 1, ?)) = ?', [strlen($prefix), strtolower($prefix)]);
            });
    }

    public static function adjustmentNoteNumber(int $plantId, string $type, ?string $number = null, ?int $excludeId = null, ?int $accountId = null): array
    {
        $details = self::generateNumber($plantId, $type, $accountId);
        $number = trim((string) $number);
        if ($number === '') {
            $number = $details['next_number'];
        }
        if (strncasecmp($number, $details['prefix'], strlen($details['prefix'])) === 0) {
            $number = substr($number, strlen($details['prefix']));
        }
        $number = self::normalizeNumber($number, $details);
        $sequence = self::sequenceValue($number, $details['prefix'], $details['number_suffix']);
        if ($sequence === null || $sequence < 1 || strlen((string) $sequence) > 10) {
            throw \Illuminate\Validation\ValidationException::withMessages(['invoice_number' => 'Enter a positive note number or a full number using ' . $details['prefix'] . '.']);
        }
        $query = self::numberSeries($plantId, $details['prefix']);
        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }
        foreach ($query->pluck('invoice_number') as $existing) {
            if (self::sequenceValue((string) $existing, $details['prefix'], $details['number_suffix']) === $sequence) {
                throw \Illuminate\Validation\ValidationException::withMessages(['invoice_number' => 'This note number already exists in the active factory.']);
            }
        }
        return ['prefix' => $details['prefix'], 'invoice_number' => $number, 'full_number' => $details['prefix'] . $number];
    }

    private static function sequenceValue(string $number, string $prefix, ?string $suffix = null): ?int
    {
        if (strncasecmp($number, $prefix, strlen($prefix)) === 0) {
            $number = substr($number, strlen($prefix));
        }
        if ($suffix !== null) {
            if (!str_ends_with($number, '/' . $suffix)) return null;
            $number = substr($number, 0, -strlen('/' . $suffix));
        }
        return ctype_digit($number) ? (int)$number : null;
    }

    private function numberAlreadyExists(): bool
    {
        if (empty($this->prefix) || empty($this->invoice_number) || empty($this->plant_id)) return false;

        return self::numberExists((int) $this->plant_id, $this->prefix, (string) $this->invoice_number, $this->exists ? $this->id : null);
    }

    public static function numberExists(int $plantId, string $prefix, string $number, ?int $excludeId = null): bool
    {
        $suffix = preg_match('/\/(\d{2}-\d{2})$/', $number, $parts) ? $parts[1] : null;
        $sequence = self::sequenceValue($number, $prefix, $suffix);
        $query = self::numberSeries($plantId, $prefix)
            ->where('is_active', 1)->whereNull('deleted_at');
        if ($excludeId !== null) $query->where('id', '!=', $excludeId);
        foreach ($query->pluck('invoice_number') as $existing) {
            if ($sequence !== null && self::sequenceValue((string)$existing, $prefix, $suffix) === $sequence) return true;
            if (strcasecmp((string)$existing, $number) === 0) return true;
        }
        return false;
    }

    /**
     * Recompute all invoice totals from lines and persist.
     * Called after any item create / update / delete.
     */
    public function recalculate(): void
    {
        $items = $this->items()->withTrashed(false)->get();

        $subtotal = $items->sum('subtotal');
        $itemDiscountTotal = $items->sum('discount_amount');

        $globalDiscount = 0;
        if ($this->global_discount_type === '%') {
            $globalDiscount = $subtotal * (($this->global_discount ?? 0) / 100);
        } else {
            $globalDiscount = $this->global_discount ?? 0;
        }

        $discountTotal  = $itemDiscountTotal + $globalDiscount;
        $taxAmount      = $items->sum('line_tax_amount');

        // Add shipping charges to total
        $rawTotal       = $subtotal + $taxAmount - $globalDiscount + $this->adjustment + ($this->shipping_charges ?? 0);
        $roundOff       = (float) ($this->round_off ?? 0);
        $totalAmount    = (float)($rawTotal);

        $this->updateQuietly([
            'subtotal'       => $subtotal,
            'discount_total' => $discountTotal,
            'tax_amount'     => $taxAmount,
            'total_amount'   => $totalAmount,
            'round_off'      => $roundOff,
            'balance_amount' => round($totalAmount - (float)($this->paid_amount ?? 0), 0),
        ]);
    }

    /**
     * Transition the invoice to a new status with guard.
     */
    public function transitionTo(string $status): void
    {
        $allowed = [
            self::STATUS_DRAFT     => [self::STATUS_APPROVED, self::STATUS_CANCELLED],
            self::STATUS_APPROVED  => [self::STATUS_PAID, self::STATUS_CANCELLED],
            self::STATUS_PAID      => [],
            self::STATUS_CANCELLED => [],
        ];

        throw_unless(
            in_array($status, $allowed[$this->status] ?? []),
            \InvalidArgumentException::class,
            "Cannot transition invoice from [{$this->status}] to [{$status}]."
        );

        $this->update(['status' => $status]);
    }

    // ------------------------------------------------------------------ relations
    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /**
     * Direct relationship to tax splits at invoice level.
     */
    public function orderTaxes()
    {
        return $this->hasMany(OrderTax::class, 'order_id')
            ->whereIn('order_type', ['Invoice', 'Purchase']);
    }

    public function partner()
    {
        return $this->belongsTo(Patron::class, 'partner_id');
    }

    public function sourceDocument()
    {
        return $this->belongsTo(self::class, 'ref_id');
    }

    public function adjustmentNotes()
    {
        return $this->hasMany(self::class, 'ref_id')->whereIn('invoice_type', ['credit_note', 'debit_note']);
    }

    public function accountingModule(): string
    {
        $type = strtolower((string) $this->invoice_type);
        if (in_array($type, ['credit_note', 'debit_note'], true)) {
            $type = strtolower((string) $this->sourceDocument?->invoice_type);
        }
        return in_array($type, ['bill', 'purchase'], true) ? 'Purchase' : 'Invoice';
    }

    public function generateAdjustmentNote(string $type, string $date, string $reason, array $changes = []): self
    {
        return DB::transaction(function () use ($type, $date, $reason, $changes) {
            $source = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if (!in_array($type, ['credit_note', 'debit_note'], true)
                || !in_array(strtolower((string) $source->invoice_type), ['invoice', 'sales', 'bill', 'purchase'], true)
                || !in_array(strtolower((string) $source->status), ['approved', 'paid'], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['note_type' => 'Notes can only be generated against an approved or paid invoice or bill.']);
            }
            $requiredSourceType = $type === 'credit_note' || ($changes['debit_source'] ?? null) === 'sales' ? 'Invoice' : 'Bill';
            if (\App\Support\InvoiceClassification::normalizeInvoiceType($source->invoice_type) !== $requiredSourceType) {
                throw \Illuminate\Validation\ValidationException::withMessages(['note_type' => 'Select a source document that matches the note type and debit note source.']);
            }
            if ($source->adjustmentNotes()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['note_type' => 'A credit or debit note already exists for this document. Only one note is allowed.']);
            }
            if ((float) $source->total_amount <= 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(['note_type' => 'The source document must have a positive amount.']);
            }
            Plant::withoutGlobalScopes()->whereKey($source->plant_id)->lockForUpdate()->firstOrFail();
            $accountId = $changes['account_id'] ?? $source->account_id;
            $details = self::adjustmentNoteNumber($source->plant_id, $type, $changes['invoice_number'] ?? null, accountId: $accountId);
            $fields = ['plant_id', 'partner_id', 'account_id', 'subtotal', 'global_discount_type', 'global_discount',
                'discount_total', 'tax_amount', 'adjustment', 'shipping_charges', 'shipping_tax_id',
                'total_amount', 'round_off', 'is_tax_inclusive'];
            $note = self::create(array_merge($source->only($fields), [
                'account_id' => $accountId,
                'invoice_type' => $type, 'invoice_label' => $type === 'credit_note' ? 'Credit Note' : 'Debit Note',
                'prefix' => $details['prefix'], 'invoice_number' => $details['invoice_number'],
                'ref_id' => $source->id, 'ref_title' => $source->full_number,
                'invoice_date' => $date, 'due_date' => $date, 'notes' => $reason,
                'paid_amount' => 0, 'balance_amount' => $source->total_amount,
                'status' => self::STATUS_APPROVED, 'created_by' => auth()->id(),
            ]));
            $copiedIds = [];
            foreach ($source->items as $item) {
                $copy = $item->replicate(['id', 'created_at', 'updated_at', 'deleted_at', 'deleted_by',
                    'purchase_order_item_id', 'purchase_order_history_id']);
                $copy->invoice_id = $note->id;
                $copy->saveQuietly();
                $copiedIds[$item->id] = $copy->id;
            }
            if (isset($changes['items'])) {
                $items = array_map(function ($item) use ($copiedIds) {
                    if (!isset($copiedIds[$item['id']])) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Select items from the source document only.']);
                    }
                    $item['id'] = $copiedIds[$item['id']];
                    return $item;
                }, $changes['items']);
                $note->updateWithItems(['items' => $items, 'is_tax_inclusive' => $changes['is_tax_inclusive'] ?? $source->is_tax_inclusive]);
                if ((float) $note->total_amount <= 0) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'The note amount must be positive.']);
                }
            }
            $note->postToAccounting();
            return $note->refresh();
        });
    }

    public function vendor() { return $this->partner(); }
    public function customer() { return $this->partner(); }

    public function einvoiceRelation()
    {
        return $this->hasOne(EinvoiceInvoiceRel::class, 'invoice_id');
    }

    public function noteEinvoiceRelation()
    {
        return $this->hasOne(EinvoiceInvoiceRel::class, 'cr_dr_id');
    }

    public function isAdjustmentNote(): bool
    {
        return in_array($this->invoice_type, ['credit_note', 'debit_note'], true);
    }

    public function registeredEinvoice(): ?EinvoiceInvoiceRel
    {
        // Older notes stored their own document ID in invoice_id.
        return $this->isAdjustmentNote()
            ? ($this->noteEinvoiceRelation ?? $this->einvoiceRelation)
            : $this->einvoiceRelation;
    }

    public function ewaybillDetail()
    {
        return $this->hasOne(EwaybillDetail::class, 'origin_id')
            ->whereIn('generation_type', ['invoice', 'Invoice'])->latest('created_at');
    }

    private function resolveEwaybillDetail(): ?EwaybillDetail
    {
        if (!$this->exists) {
            return null;
        }
        if ($this->ewaybillDetail) {
            return $this->ewaybillDetail;
        }
        $batchIds = \Illuminate\Support\Facades\DB::table('mm_dispatches as d')
            ->join('mm_dispatch_statuses as ds', 'ds.dispatch_id', '=', 'd.id')
            ->where('ds.invoice_id', $this->id)->whereNotNull('d.batch_id')
            ->select('d.batch_id');
        $detail = EwaybillDetail::where('plant_id', $this->plant_id)
            ->whereIn('generation_type', ['batch', 'Batch'])
            ->whereIn('origin_id', $batchIds)->latest('created_at')->first();
        if ($detail) {
            $this->setRelation('ewaybillDetail', $detail);
        }
        return $detail;
    }

    public function plant()
    {
        return $this->belongsTo(Plant::class);
    }

    public function unloadSite()
    {
        return $this->belongsTo(Site::class, 'unload_site_id')->withTrashed();
    }

    public function postedBillJournals()
    {
        return $this->hasMany(JournalEntry::class, 'ref_id')
            ->where('ref_module', 'bill')->where('is_status', 'POSTED');
    }

    public function account()
    {
        return $this->belongsTo(Ledger::class, 'account_id');
    }

    // public function journal()
    // {
    //     return $this->belongsTo(JournalEntry::class, 'journal_id');
    // }

    // public function truck()
    // {
    //     return $this->belongsTo(Machine::class, 'truck_id');
    // }

    public function shippingTax()
    {
        return $this->belongsTo(Tax::class, 'shipping_tax_id');
    }

    public function paymentAllocations()
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Create invoice and its items in a transaction.
     */
    public static function createWithItems(array $data): self
    {
        return DB::transaction(function () use ($data) {
            $itemsData = $data['items'] ?? [];
            unset($data['items']);

            $isTaxInclusive = (bool)($data['is_tax_inclusive'] ?? false);
            $data['is_tax_inclusive'] = $isTaxInclusive;

            $invoice = self::create($data);

            foreach ($itemsData as $itemData) {
                if (empty($itemData['item_id']) && !empty($itemData['mix_design_id'])) {
                    $itemData['item_id'] = $itemData['mix_design_id'];
                }

                $itemTaxRate = 0;
                if (!empty($itemData['tax_id'])) {
                    $tax = Tax::find($itemData['tax_id']);
                    $itemTaxRate = $tax?->rate ?? 0;
                }

                $item = new InvoiceItem($itemData);
                $item->invoice_id = $invoice->id;
                $item->compute($itemTaxRate, $isTaxInclusive);
                $item->save();
            }

            $invoice->refresh();
            $invoice->round_off = $data['round_off'] ?? 0;
            $invoice->recalculate();

            // For now, we still sync aggregated splits at invoice level using a weighted average or just the first item's rate for split naming
            // In a full implementation, we might want per-item splits, but let's stick to the invoice level for now as per syncTaxSplits signature.
            $invoice->syncTaxSplits($invoice['invoice_type']);

            return $invoice;
        });
    }

    /**
     * Update invoice and sync its items.
     */
    public function updateWithItems(array $data): self
    {
        if ($this->items()->whereNotNull('purchase_order_item_id')->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Void this receipt bill from the purchase order and generate it again to change it.']);
        }
        return DB::transaction(function () use ($data) {
            $requestedRoundOff = $data['round_off'] ?? $this->round_off;
            $itemsData = $data['items'] ?? [];
            unset($data['items']);

            $isTaxInclusive = isset($data['is_tax_inclusive']) 
                ? (bool)$data['is_tax_inclusive'] 
                : (bool)($this->is_tax_inclusive ?? false);
            $data['is_tax_inclusive'] = $isTaxInclusive;

            $this->update($data);

            $keptIds = collect($itemsData)->pluck('id')->filter()->toArray();
            // Use get() then delete() to ensure model events (AuditFields) are triggered
            $this->items()->whereNotIn('id', $keptIds)->get()->each->delete();

            foreach ($itemsData as $itemData) {
                if (empty($itemData['item_id']) && !empty($itemData['mix_design_id'])) {
                    $itemData['item_id'] = $itemData['mix_design_id'];
                }

                $itemTaxRate = 0;
                if (!empty($itemData['tax_id'])) {
                    $tax = Tax::find($itemData['tax_id']);
                    $itemTaxRate = $tax?->rate ?? 0;
                }

                if (!empty($itemData['id'])) {
                    $item = InvoiceItem::find($itemData['id']);
                    $item->fill($itemData);
                } else {
                    $item = new InvoiceItem($itemData);
                    $item->invoice_id = $this->id;
                }
                $item->compute($itemTaxRate, $isTaxInclusive);
                $item->save();
            }

            $this->refresh();
            $this->round_off = $requestedRoundOff;
            $this->recalculate();
            $this->syncTaxSplits($this['invoice_type']);

            return $this;
        });
    }

    /**
     * Sync CGST/SGST/IGST splits at invoice level.
     */
    public function syncTaxSplits(string $invoice_type = 'Invoice'): void
    {
        $normalizedType = $this->accountingModule();
        $keptTaxIds = [];

        // 1. Process line items individually to capture specific item IDs and accounts
        foreach ($this->items()->with('tax')->get() as $item) {
            if (!$item->tax_id || $item->line_tax_amount <= 0) continue;

            $tax = $item->tax;
            $fullRate = $tax ? $tax->tax_rate : 0;
            if ($fullRate <= 0) continue;
            $tax_group = $tax->tax_group;

            if ($tax_group == 'GST') {
                $savedIds = OrderTax::createIntraStateSplit($this, $normalizedType, $item->subtotal, $fullRate, $item->tax_id, $item->id);
            } else {
                $savedIds = OrderTax::createInterStateSplit($this, $normalizedType, $item->subtotal, $fullRate, $item->tax_id, $item->id);
            }

            $keptTaxIds = array_merge($keptTaxIds, $savedIds);
        }

        // 2. Only prune obsolete records if line items were removed or taxes changed
        if (!empty($keptTaxIds)) {
            $this->orderTaxes()->whereNotIn('id', $keptTaxIds)->forceDelete();
        } else {
            $this->orderTaxes()->forceDelete();
        }

        // Component amounts are rounded independently. Keep line/header tax and
        // round off consistent with those amounts while preserving the agreed total.
        $items = $this->items()->get();
        foreach ($items as $item) {
            $splits = $this->orderTaxes()->where('order_items_id', $item->id)->get();
            if ($splits->isNotEmpty()) {
                $item->updateQuietly(['line_tax_amount' => round((float) $splits->sum('amount'), 2)]);
            }
        }
        if ($items->isNotEmpty()) {
            $taxAmount = round((float) $items->sum('line_tax_amount'), 2);
            $globalDiscount = $this->global_discount_type === '%'
                ? (float) $this->subtotal * ((float) $this->global_discount / 100)
                : (float) $this->global_discount;
            $beforeRound = (float) $this->subtotal + $taxAmount - $globalDiscount
                + (float) $this->adjustment + (float) $this->shipping_charges;
            $totalAmount = round((float) $this->total_amount, 0);
            $this->updateQuietly([
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'round_off' => round($totalAmount - $beforeRound, 2),
                'balance_amount' => round($totalAmount - (float) $this->paid_amount, 0),
            ]);
        }
    }

    /**
     * Globally common function to generate an Invoice from a source document (PO, SO, etc.)
     */
    public static function createFromSource($source, string $type, array $params = []): self
    {
        $type = match (strtolower($type)) {
            'bill', 'purchase' => 'bill',
            'sales', 'invoice' => 'sales',
            default => throw new \InvalidArgumentException('Source document type must be INVOICE or BILL.'),
        };
        return DB::transaction(function () use ($source, $type, $params) {
            $plantId = $params['plant_id'] ?? session('active_plant_id');
            $userId  = auth()->id();

            if ($source instanceof Dispatch && $source->batch_id) {
                $source->fill(\App\Services\DispatchDiscountCalculator::forDispatch($source->getAttributes(),
                    (bool) ($params['is_tax_inclusive'] ?? $source->is_tax_inclusive)));
                $source->saveQuietly();
            }

            $subtotalSum = 0;
            $taxSum = 0;
            $discountSum = 0;

            $itemsData = [];
            foreach ($source->items as $item) {
                if ($type === 'bill') {
                    // For a Purchase Bill, quantity is the received/invoiced quantity
                    $qty = (float) ($item->invoiced_quantity > 0 ? $item->invoiced_quantity : ($item->received_quantity > 0 ? $item->received_quantity : $item->received_quantity));
                    $priceUnit = (float) data_get($item, 'unit_price');
                     $item_id = data_get($item, 'product_id');
                    // Recalculate discount
                    $discountType = data_get($item, 'discount_type');
                    $discountVal = (float) data_get($item, 'discount_amount');
                    $lineSubtotalBeforeDiscount = $qty * $priceUnit;

                    if ($discountType === '%') {
                        $lineDiscount = ($lineSubtotalBeforeDiscount * $discountVal) / 100;
                    } else {
                        // Scale the fixed discount proportionally if quantity changed from ordered quantity
                        $orderedQty = (float) data_get($item, 'product_quantity');
                        if ($qty == $orderedQty || $orderedQty == 0) {
                            $lineDiscount = $discountVal;
                        } else {
                            $lineDiscount = ($discountVal / $orderedQty) * $qty;
                        }
                    }

                    $lineSubtotal = $lineSubtotalBeforeDiscount - $lineDiscount;

                    // Recalculate tax
                    $taxRate = 0;
                    $taxId = data_get($item, 'tax_id');
                    if ($taxId) {
                        $tax = \App\Models\Tax::find($taxId);
                        if ($tax) {
                            $taxRate = (float) $tax->tax_rate;
                        }
                    }

                    $lineTax = ($lineSubtotal * $taxRate) / 100;
                    $lineTotal = $lineSubtotal + $lineTax;
                } else {
                    // For sales/invoice, use original values
                    $item_id = data_get($item, 'mix_design_id');
                    $qty = (float) (data_get($item, 'quantity') ?? data_get($item, 'product_quantity') ?? 0);
                    $priceUnit = (float) data_get($item, 'unit_price');
                    $lineDiscount = (float) data_get($item, 'total_discount');
                    $lineSubtotal = (float) data_get($item, 'price_subtotal');
                    $lineTax = (float) data_get($item, 'price_tax');
                    $lineTotal = (float) data_get($item, 'price_total');
                    $taxId = data_get($item, 'tax_id');
                }

                $subtotalSum += $lineSubtotal;
                $taxSum += $lineTax;
                $discountSum += $lineDiscount;

                $itemsData[] = [
                    'item_id'         => $item_id,
                    'item_name'       => data_get($item, 'product.title') ?? data_get($item, 'description'),
                    'hsn_code'        => data_get($item, 'product.hsn_code'),
                    'quantity'        => $qty,
                    'uom_id'          => data_get($item, 'product_uom') ?? data_get($item, 'uom_id'),
                    'price_unit'      => $priceUnit,
                    'discount_type'   => data_get($item, 'discount_type'),
                    'discount'        => data_get($item, 'discount_amount'),
                    'discount_amount' => $lineDiscount,
                    'subtotal'        => $lineSubtotal,
                    'line_tax_amount' => $lineTax,
                    'line_total'      => $lineTotal,
                    'tax_id'          => $taxId,
                ];
            }

            $subtotal = $type === 'bill' ? ($subtotalSum - $source->discount_amount) : (float)($source->amount_untaxed ?? $subtotalSum);
            $discountTotal = $type === 'bill' ? ($discountSum + $source->discount_amount) : (float)($source->discount_amount ?? 0);
            $dispatchDiscountBeforeTax = $source instanceof Dispatch && $source->discount_tax_mode === 'before_tax';
            if ($dispatchDiscountBeforeTax) {
                // The discount is already included in the dispatch line's net subtotal.
                $discountTotal = 0;
            }
            $taxAmount = $type === 'bill' ? $taxSum : (float)($source->amount_tax ?? $taxSum);

            $adjustment = (float)($source->adjustment ?? 0);
            $shippingCharges = (float)($source->shipping_charges ?? 0);

            if ($type === 'bill') {
                $totalAmount = round($subtotal + $taxAmount + $shippingCharges + $adjustment, 2);
                $roundOff = 0.0;
            } else {
                $roundOff = (float) ($source->rounding_value ?? $source->round_off ?? 0);
                $pumpCharges = (float) ($source->pump_charges ?? 0);
                if ($source instanceof Dispatch) $pumpCharges = 0; // Already included in the dispatch subtotal.
                $passAmount = (float) ($source->pass_amount ?? 0);

                $sourceTotal = (float)($source->amount_total ?? $source->total_amount ?? 0);
                $calcBeforeRound = ($subtotal + $taxAmount + $pumpCharges + $shippingCharges + $passAmount + $adjustment) - $discountTotal;

                if ($sourceTotal > 0) {
                    $totalAmount = round($sourceTotal, 2);
                    if ($roundOff == 0) {
                        $roundOff = round($totalAmount - $calcBeforeRound, 2);
                    }
                } else {
                    $totalAmount = round(($calcBeforeRound + $roundOff), 2);
                }
            }

            $roundedTotal = round($totalAmount, 0);
            $roundOff = round($roundOff + $roundedTotal - $totalAmount, 2);
            $totalAmount = $roundedTotal;
            $isTaxInclusive = (bool)($params['is_tax_inclusive'] ?? $source->is_tax_inclusive ?? false);

            // 1. Create the Invoice Header
            $invoiceHeaderData = [
                'plant_id'         => $plantId,
                'partner_id'       => $params['partner_id'] ?? ($type === 'Bill' ? $source->vendor_id : $source->customer_id),
                'unload_site_id'   => $source instanceof Dispatch ? $source->unload_site_id : null,
                'account_id'       => $params['account_id'] ?? null,
                'invoice_type'     => $type,
                'invoice_label'    => $params['invoice_label'] ?? ($type === 'Bill' ? 'Purchase' : 'Dispatch'),
                'is_tax_inclusive' => $isTaxInclusive,
                'ref_id'           => $source->id,
                'ref_title'        => null,
                'invoice_date'     => $params['invoice_date'] ?? now(),
                'due_date'         => $params['due_date'] ?? $source->due_date,
                'subtotal'         => round($subtotal, 2),
                'global_discount'  => round($discountTotal, 2),
                'tax_amount'       => round($taxAmount, 2),
                'adjustment'       => round($adjustment, 2),
                'shipping_charges' => round($shippingCharges, 2),
                'round_off'        => round($roundOff, 2),
                'total_amount'     => round($totalAmount, 2),
                'balance_amount'   => round($totalAmount, 0),
                'status'           => self::STATUS_APPROVED,
                'notes'            => $params['notes'] ?? null,
                'created_by'       => $userId,
                'updated_by'       => $userId,
            ];

            // Resolve prefix automatically if not supplied
            $prefixDetails = self::generateNumber($plantId, $type === 'Bill' ? 'bill' : ($params['invoice_label'] ?? $type), $params['account_id'] ?? null);
            $autoPrefix = $params['prefix'] ?? $prefixDetails['prefix'];

            if (!empty($params['invoice_number'])) {
                $rawNumber = trim((string)$params['invoice_number']);
                if (!empty($autoPrefix) && str_starts_with($rawNumber, $autoPrefix)) {
                    $rawNumber = substr($rawNumber, strlen($autoPrefix));
                }
                $rawNumber = self::normalizeNumber($rawNumber, $prefixDetails);
                $invoiceHeaderData['invoice_number'] = $rawNumber;
                $invoiceHeaderData['prefix'] = $autoPrefix;
            } else {
                $invoiceHeaderData['invoice_number'] = $prefixDetails['next_number'];
                $invoiceHeaderData['prefix'] = $autoPrefix;
            }

            $invoice = self::create($invoiceHeaderData);

            // 2. Create Invoice Items
            foreach ($itemsData as $itemData) {
                $invoice->items()->create($itemData);
            }

            // Refresh the invoice model to load the recalculated totals from DB
            $invoice->refresh();

            // Item save events must not replace the source document's agreed total.
            $invoice->updateQuietly([
                'total_amount' => $totalAmount,
                'balance_amount' => round($totalAmount - (float) $invoice->paid_amount, 0),
            ]);

            // 3. Tax Splits and Automated Accounting Posting
            if ($invoice->status === self::STATUS_APPROVED || $invoice->status === self::STATUS_PAID) {
                $invoice->postToAccounting();
            } else {
                $invoice->syncTaxSplits($type);
            }
            return $invoice;
        });
    }

    public function resolveRouteBinding($value, $field = null)
    {
        try {
            $decrypted = decrypt($value);
            return $this->withTrashed()->where($field ?? $this->getRouteKeyName(), $decrypted)->first();
        } catch (\Exception $e) {
            return parent::resolveRouteBinding($value, $field);
        }
    }

    // ================================================================== Postable implementation
    // These methods fulfill the App\Contracts\Postable contract so that
    // AccountingPostingService can work with Invoice without knowing its internals.

    public function getDocumentId(): int
    {
        return $this->id;
    }

    public function getDocumentType(): string
    {
        // Normalize 'bill' to 'bill', 'sales' to 'invoice' — keeps DocumentTypeConfig simple
        $type = strtolower($this->invoice_type ?? 'invoice');
        if (in_array($type, ['credit_note', 'debit_note'], true) && $this->accountingModule() === 'Purchase') {
            return 'purchase_' . $type;
        }
        return match($type) {
            'sales'    => 'invoice',
            'purchase' => 'bill',
            default    => $type, // 'invoice', 'bill', 'expense', 'stockin', 'stockout', etc.
        };
    }

    public function getVoucherNumber(): string
    {
        return $this->full_number ?? $this->invoice_number ?? '---';
    }

    public function getVoucherDate(): Carbon
    {
        return $this->invoice_date instanceof Carbon
            ? $this->invoice_date
            : Carbon::parse($this->invoice_date ?? now());
    }

    public function getPlantId(): int
    {
        // Never falls back to session — plant_id MUST be persisted on the record
        if (!$this->plant_id) {
            throw new \App\Exceptions\AccountingException(
                "Invoice #{$this->id} has no plant_id set. Cannot post to accounting."
            );
        }
        return (int) $this->plant_id;
    }

    public function getEntityId(): int
    {
        return (int) ($this->plant?->entity_id ?? 1);
    }

    public function getPartnerId(): ?int
    {
        return $this->partner_id ? (int) $this->partner_id : null;
    }

    public function getPartnerLedgerId(): ?int
    {
        $config = \App\Accounting\DocumentTypeConfig::get($this->getDocumentType());
        $field = $config['partner_setting'] . '_id';
        $ledgerId = $this->partner?->{$field};
        return $ledgerId ? (int) $ledgerId : null;
    }

    public function getPartnerName(): string
    {
        return $this->partner?->legal_name ?? '';
    }

    public function getBaseAccountId(): ?int
    {
        return $this->account_id ? (int) $this->account_id : null;
    }

    public function getContraAccountId(): ?int
    {
        return null; // Not applicable for invoices/bills
    }

    public function getSubtotalCents(): int
    {
        return (int) round((float)($this->subtotal ?? 0) * 100);
    }

    public function getTaxTotalCents(): int
    {
        return (int) round((float)($this->tax_amount ?? 0) * 100);
    }

    public function getTotalAmountCents(): int
    {
        return (int) round((float)($this->total_amount ?? 0) * 100);
    }

    /**
     * Build TaxLineDTO collection from the already-synced mm_order_taxes rows.
     * syncTaxSplits() MUST be called before postToAccounting() — which is already
     * guaranteed by the pipeline in createWithItems / updateWithItems / createFromSource.
     */
    public function getTaxLines(): Collection
    {
        $docType = $this->getDocumentType();
        $module = $this->accountingModule();

        return OrderTax::query()
            ->where('order_id', $this->id)
            ->where('order_type', $module)
            ->get()
            ->map(fn($row) => new TaxLineDTO(
                amountCents: (int) round((float)($row->amount ?? 0) * 100),
                accountId:   $row->account_id ? (int) $row->account_id : null,
                taxName:     $row->name ?? 'Tax',
                taxId:       $row->tax_id ? (int) $row->tax_id : null,
            ));
    }

    /**
     * Build AdjustmentLineDTO collection for shipping, round-off, and global discount.
     * Adjustment lines are all handled here; account IDs are resolved via AccountDefaultSetting.
     */
    public function getAdjustmentLines(): Collection
    {
        $adjustments = collect();
        $plantId = $this->getPlantId();
        $module = $this->accountingModule();

        $resolver = app(LedgerResolver::class);

        $map = [
            'shipping_charges' => ['key' => 'shipping_account',   'label' => 'Shipping',   'invert' => false],
            'adjustment'       => ['key' => 'adjustment_account',  'label' => 'Adjustment', 'invert' => false],
            'round_off'        => ['key' => 'round_off_account',   'label' => 'Round Off',  'invert' => false],
            'global_discount'  => ['key' => 'discount_account',    'label' => 'Discount',   'invert' => true],
        ];

        foreach ($map as $field => $cfg) {
            $value = (float)($this->{$field} ?? 0);
            if (abs($value) < 0.01) continue;

            $amountCents = (int) round($value * 100);
            if ($cfg['invert']) $amountCents = -$amountCents; // discount = negative

            $accountId = $resolver->resolve($plantId, $module, $cfg['key'], $cfg['label']);

            $adjustments->push(new AdjustmentLineDTO(
                amountCents: $amountCents,
                accountId:   $accountId,
                label:       $cfg['label'],
            ));
        }

        return $adjustments;
    }

    // ================================================================== Accounting trigger

    /**
     * Post (or re-post idempotently) this invoice to the journal.
     * Delegates entirely to AccountingPostingService via the Postable contract.
     * Kept as a public method for backward-compat with all call sites (controllers, observers).
     *
     * MUST be called inside an open DB transaction.
     *
     * @throws \App\Exceptions\AccountingException on user-fixable config errors
     */
    public function postToAccounting(): JournalEntry
    {
        // Make sure tax splits are always in sync before posting
        $this->syncTaxSplits($this->invoice_type ?? 'sales');

        return app(AccountingPostingService::class)->post($this);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function destroyer()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }
}
