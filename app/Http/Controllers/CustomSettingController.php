<?php

namespace App\Http\Controllers;

use App\Models\CustomSetting;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Http\Controllers\Concerns\AuthorizesModule;

class CustomSettingController extends Controller
{
    use AuthorizesModule;
    protected string $module = 'custom_setting';
    public function index()
    {
        $this->authorizeModule('menu');
        
        $plantId = session('active_plant_id');
        if (!$plantId) {
            return redirect()->back()->with('error', 'Please select a plant first.');
        }

        // Get all custom settings for this plant
        $customSettings = CustomSetting::where('plant_id', $plantId)->get();
        $batchingSettings = $customSettings->firstWhere('module_name', 'batching');

        $numberingSettings = $batchingSettings?->settings ?? [];
        foreach (['invoice', 'billing'] as $numberModule) {
            $keys = array_map(fn ($part) => $numberModule . '_number_' . $part, ['format', 'padding', 'start']);
            if ($numberModule === 'invoice') $keys = array_merge($keys, ['invoice_show_batch_no', 'invoice_show_site_ref', 'invoice_show_customer_po_no']);
            $moduleSettings = $customSettings->firstWhere('module_name', $numberModule)?->settings ?? [];
            $numberingSettings = array_replace($numberingSettings, array_intersect_key($moduleSettings, array_flip($keys)));
        }
        $plant = \App\Models\Plant::find($plantId);

        return Inertia::render('Settings/CustomSetting', [
            'canAssignBatchConversion' => (bool) request()->user()?->isSystemAdmin(),
            'batchingSettings' => $numberingSettings,
            'batchSheetLogoUrl' => !empty($batchingSettings?->settings['batch_sheet_logo_path'])
                ? \Illuminate\Support\Facades\Storage::disk('public')->url($batchingSettings->settings['batch_sheet_logo_path']) : null,
            'batchSheetDrivers' => array_values(array_map(fn ($driver) => [
                'value' => $driver->getDriverCode(), 'label' => $driver->getDriverName(),
            ], app(\App\Services\BatchSheet\Drivers\PlantDriverRegistry::class)->getDrivers())),
            'customSettings' => $customSettings->toArray(),
            'plantId' => $plantId,
            'plantName' => $plant ? $plant->name : 'Unknown Plant'
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeModule('create');
        $plantId = session('active_plant_id');
        if (!$plantId) {
            return redirect()->back()->with('error', 'Plant session expired.');
        }

        $validated = $request->validate([
            'module' => 'required|string|max:100',
        ]);

        $module = $validated['module'];

        // Create with default settings if not exists
        $customSetting = CustomSetting::firstOrCreate(
            ['plant_id' => $plantId, 'module_name' => $module],
            ['module_id' => 0, 'settings' => []]
        );

        return redirect()->back()->with('success', 'Module settings initialized successfully.');
    }

    public function update(Request $request)
    {
        $this->authorizeModule('edit');
        $plantId = session('active_plant_id');
        if (!$plantId) {
            return redirect()->back()->with('error', 'Plant session expired.');
        }

        $module = strtolower(trim((string) $request->input('module', 'batching')));
        $request->validate([
            'settings' => ['required', 'array'],
            'assign_batch_conversion_for_plant' => ['sometimes', 'integer', 'in:'.$plantId],
            'settings.invoice_show_batch_no' => ['sometimes', 'boolean'],
            'settings.invoice_show_site_ref' => ['sometimes', 'boolean'],
            'settings.invoice_show_customer_po_no' => ['sometimes', 'boolean'],
            'settings.batch_series_enabled' => ['sometimes', 'boolean'],
            'settings.default_batch_series' => ['sometimes', 'in:NONE,B,P'],
            'settings.invoice_number_format' => ['sometimes', 'in:0,1,ledger,prefix_number_fy,prefix_compact_fy_number'],
            'settings.billing_number_format' => ['sometimes', 'in:0,1,ledger,prefix_number_fy,prefix_compact_fy_number'],
            'settings.invoice_number_padding' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'settings.billing_number_padding' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'settings.so_number_padding' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'settings.so_number_format' => ['sometimes', 'in:auto,prefix_number_fy'],
            'settings.po_number_format' => ['sometimes', 'in:prefix_fy_number,prefix_number_fy,prefix_compact_fy_number'],
            'settings.po_number_padding' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'settings.inward_number_format' => ['sometimes', 'in:prefix_fy_number,prefix_number_fy,prefix_compact_fy_number'],
            'settings.payment_number_format' => ['sometimes', 'in:prefix_fy_number,prefix_number_fy,prefix_compact_fy_number'],
            'settings.payment_number_padding' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'settings.quote_number_format' => ['sometimes', 'in:prefix_fy_number,prefix_number_fy,prefix_compact_fy_number'],
            'settings.quote_number_padding' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'settings.cpo_number_format' => ['sometimes', 'in:prefix_fy_number,prefix_number_fy,prefix_compact_fy_number'],
            'settings.cpo_number_padding' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'settings.inward_number_padding' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'settings.invoice_number_start' => ['sometimes', 'integer', 'min:1', 'max:9999999999'],
            'settings.billing_number_start' => ['sometimes', 'integer', 'min:1', 'max:9999999999'],
            'settings.batch_creation_source' => ['sometimes', 'in:sales_order,batch_schedule,both'],
            'settings.dispatch_discount_tax_mode' => ['sometimes', 'in:before_tax,after_tax'],
            'settings.invoice_quantity_basis' => ['sometimes', 'in:batch_size,delivered_qty'],
            'settings.show_delivered_qty' => ['sometimes', 'boolean'],
            'settings.batch_quantity_from_net_weight' => ['sometimes', 'boolean'],
            'settings.moisture_profile' => ['sometimes', 'in:auto,modomines,readings_only'],
            'settings.batch_sheet_driver' => ['sometimes', 'nullable', 'string', \Illuminate\Validation\Rule::in(
                array_keys(app(\App\Services\BatchSheet\Drivers\PlantDriverRegistry::class)->getDrivers())
            )],
            'batch_sheet_logo' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
            'remove_batch_sheet_logo' => ['sometimes', 'boolean'],
        ]);
        $settings = $request->input('settings', []);
        unset($settings['batch_quantity_from_net_weight_assigned']);
        if (array_key_exists('payment_number_padding', $settings)) {
            $settings['payment_number_padding'] = (int) $settings['payment_number_padding'];
        }
        if (array_key_exists('quote_number_padding', $settings)) {
            $settings['quote_number_padding'] = (int) $settings['quote_number_padding'];
        }
        if (array_key_exists('cpo_number_padding', $settings)) {
            $settings['cpo_number_padding'] = (int) $settings['cpo_number_padding'];
        }
        if (array_key_exists('inward_number_padding', $settings)) {
            $settings['inward_number_padding'] = (int) $settings['inward_number_padding'];
        }
        if (array_key_exists('po_number_padding', $settings)) {
            $settings['po_number_padding'] = (int) $settings['po_number_padding'];
        }
        if (array_key_exists('so_number_padding', $settings)) {
            $settings['so_number_padding'] = (int) $settings['so_number_padding'];
        }
        foreach (['invoice', 'billing'] as $numberModule) {
            $key = $numberModule . '_number_format';
            if (array_key_exists($key, $settings)) {
                if ($settings[$key] === 'prefix_compact_fy_number') {
                    continue;
                }
                $settings[$key] = in_array($settings[$key], [1, '1', 'prefix_number_fy'], true) ? 1 : 0;
            }
        }
        // Multipart uploads encode numbers as strings; keep toggle settings numeric.
        foreach (['manual_weight', 'weight_mandatory', 'with_inventory', 'camera', 'sheet_upload',
            'hide_batch_form', 'target_to_actual', 'auto_carry_pump', 'print_delivery_ingredients',
            'quotation_price_list', 'batch_series_enabled', 'invoice_show_batch_no', 'invoice_show_site_ref',
            'invoice_show_customer_po_no', 'show_delivered_qty', 'batch_quantity_from_net_weight'] as $key) {
            if (array_key_exists($key, $settings)) {
                $settings[$key] = $request->boolean('settings.' . $key) ? 1 : 0;
            }
        }

        $customSetting = CustomSetting::where('plant_id', $plantId)
            ->whereRaw('LOWER(TRIM(module_name)) = ?', [$module])
            ->first();

        if ($module === 'batching') {
            if ($request->has('assign_batch_conversion_for_plant')) {
                abort_unless($request->user()?->isSystemAdmin(), 403);
                $settings['batch_quantity_from_net_weight_assigned'] = 1;
                $settings['batch_quantity_from_net_weight'] ??= 0;
            } elseif (empty($customSetting?->settings['batch_quantity_from_net_weight_assigned'])) {
                unset($settings['batch_quantity_from_net_weight']);
            }
            foreach (['invoice', 'billing'] as $numberModule) {
                $existingNumberSettings = array_replace($customSetting?->settings ?? [], CustomSetting::getForModule($plantId, $numberModule));
                foreach (['format', 'padding', 'start'] as $part) {
                    $key = $numberModule . '_number_' . $part;
                    if (!array_key_exists($key, $settings) && array_key_exists($key, $existingNumberSettings)) {
                        $settings[$key] = $existingNumberSettings[$key];
                    }
                }
            }
        }

        // Older settings clients may omit the driver; preserve the plant assignment.
        if ($module === 'batching' && !array_key_exists('batch_sheet_driver', $settings)
            && isset($customSetting?->settings['batch_sheet_driver'])) {
            $settings['batch_sheet_driver'] = $customSetting->settings['batch_sheet_driver'];
        }

        // A partial settings save must not erase keys omitted by that client.
        $settings = array_replace($customSetting?->settings ?? [], $settings);

        // File paths belong to the server; ordinary settings saves preserve the current logo.
        unset($settings['batch_sheet_logo_path']);
        $logoPath = $customSetting?->settings['batch_sheet_logo_path'] ?? null;
        if ($module === 'batching') {
            if ($request->hasFile('batch_sheet_logo')) {
                $logoPath = $request->file('batch_sheet_logo')->store("batch-sheet-logos/{$plantId}", 'public');
            } elseif ($request->boolean('remove_batch_sheet_logo')) {
                $logoPath = null;
            }
        }
        if ($logoPath) $settings['batch_sheet_logo_path'] = $logoPath;

        \Illuminate\Support\Facades\DB::transaction(function () use ($customSetting, $settings, $module, $plantId) {
            if ($customSetting) {
                $oldSettings = $customSetting->settings;
                $customSetting->update(['module_name' => $module, 'settings' => $settings]);
            } else {
                $customSetting = CustomSetting::create([
                    'plant_id' => $plantId,
                    'module_name' => $module,
                    'settings' => $settings,
                    'module_id' => 0 // Providing a default for the ID field
                ]);
            }

            if ($module === 'batching') {
                foreach (['invoice', 'billing'] as $numberModule) {
                    $keys = array_map(fn ($part) => $numberModule . '_number_' . $part, ['format', 'padding', 'start']);
                    if ($numberModule === 'invoice') $keys = array_merge($keys, ['invoice_show_batch_no', 'invoice_show_site_ref', 'invoice_show_customer_po_no']);
                    $numberSettings = array_intersect_key($settings, array_flip($keys));
                    if (!$numberSettings) continue;
                    $current = CustomSetting::firstOrNew(['plant_id' => $plantId, 'module_name' => $numberModule]);
                    $current->module_id = $current->module_id ?? 0;
                    $current->settings = array_replace($current->settings ?? [], $numberSettings);
                    $current->save();
                }
            }

        });

        return redirect()->back()->with('success', 'Custom settings updated successfully.');
    }

    public function destroy(CustomSetting $customsetting)
    {
        $this->authorizeModule('delete');
        $plantId = session('active_plant_id');
        if ((int)$customsetting->plant_id !== (int)$plantId) {
            abort(403, 'Unauthorized.');
        }

        $oldSettings = $customsetting->settings;
        $module = $customsetting->module_name;
        $customsetting->delete();

        return redirect()->back()->with('success', 'Module settings deleted successfully.');
    }
}
