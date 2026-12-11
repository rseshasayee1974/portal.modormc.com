<?php

namespace App\Http\Controllers;

use App\Models\Plant;
use App\Http\Requests\StorePlantRequest;
use App\Http\Requests\UpdatePlantRequest;
use App\Models\Entity;
use App\Models\AddressType;
use App\Models\ContactType;
use App\Models\StateCode;
use App\Models\Address;
use App\Models\Contact;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Services\DashboardPlantAccess;
use App\Services\PlantInitializationService;
use App\Http\Controllers\Concerns\AuthorizesModule;

class PlantController extends Controller
{
    use AuthorizesModule;
    protected string $module = 'plant';

    protected $initService;

    public function __construct(PlantInitializationService $initService)
    {
        $this->initService = $initService;
    }

    public function index(Request $request)
    {
        $this->authorizeModule('menu');

        $user = Auth::user();
        $isSuperUser = $user && $user->hasFullAccess();

        $canViewAllPlants = app(DashboardPlantAccess::class)->canViewAllPlants($user);

        if ($isSuperUser || $canViewAllPlants) {
            $allowedEntityIds = Entity::pluck('id')->toArray();
        } else {
            $allowedEntityIds = $user->entityUsers()->pluck('entity_id')->toArray();
        }

        $query = Plant::query()
            ->whereIn('entity_id', $allowedEntityIds)
            ->when(!$canViewAllPlants, fn ($plants) => $plants->where('entity_id', (int) session('active_entity_id')))
            ->with(['addresses.addressType', 'addresses.state', 'contacts.contactType', 'entity:id,legal_name', 'bankAccounts']);

        if ($isSuperUser) {
            $query->withTrashed();
        }

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%' . $request->search . '%')
                  ->orWhere('code', 'like', '%' . $request->search . '%');
            });
        }

        $sortField = $request->input('sort_field', 'id');
        $sortDirection = $request->input('sort_direction', 'desc');
        
        $plants = $query->orderBy($sortField, $sortDirection)->paginate(10)->withQueryString();
        $plants->getCollection()->makeVisible('bankAccounts');

        $entities = Entity::getAllowedEntities($allowedEntityIds);
        return Inertia::render('Plants/Index', [
            'plants' => $plants,
            'filters' => $request->only(['search', 'sort_field', 'sort_direction']),
            'entities' => $entities,
            'addressTypes' => AddressType::all(['id', 'type']),
            'bankAccountTypes' => \App\Models\BankAccountType::orderBy('type')->get(['id', 'type']),
            'contactTypes' => ContactType::all(['id', 'type']),
            'states' => StateCodesDropdown('India'),
        ]);
    }

    public function store(StorePlantRequest $request)
    {
        $this->authorizeModule('create');

        $validated = $request->validated();
        
        return DB::transaction(function () use ($validated, $request) {
            $entity = Entity::find($validated['entity_id']);
            $entitySlug = \Illuminate\Support\Str::slug($entity?->legal_name ?? 'entity') ?: 'entity';
            $plantSlug = \Illuminate\Support\Str::slug($validated['name'] ?? 'plant') ?: 'plant';

            // Handle Logo Upload
            if ($request->hasFile('logo')) {
                $validated['logo_path'] = $request->file('logo')->storeAs(
                    "plants/{$entitySlug}/{$plantSlug}",
                    "logo_" . time() . "." . $request->file('logo')->getClientOriginalExtension(),
                    'public'
                );
            }

            // Handle Seal & Signature Upload
            if ($request->hasFile('seal_sign')) {
                $validated['seal_sign_path'] = $request->file('seal_sign')->storeAs(
                    "plants/{$entitySlug}/{$plantSlug}",
                    "seal_sign_" . time() . "." . $request->file('seal_sign')->getClientOriginalExtension(),
                    'public'
                );
            }

            // Handle UPI QR Code Upload
            if ($request->hasFile('upi_qr') && \Illuminate\Support\Facades\Schema::hasColumn('mm_plants', 'upi_qr_path')) {
                $validated['upi_qr_path'] = $request->file('upi_qr')->storeAs(
                    "plants/{$entitySlug}/{$plantSlug}",
                    "upi_qr_" . time() . "." . $request->file('upi_qr')->getClientOriginalExtension(),
                    'public'
                );
            }

            $plant = Plant::create($validated);
            $this->saveBankAccounts($plant, $validated);

            // Handle Address
            if (isset($validated['addresses'])) {
                $this->saveAddresses($plant, $validated['addresses'], []);
            } elseif ($request->anyFilled(['address.line_1', 'address.line_2', 'address.city', 'address.zipcode'])) {
                $addressData = $validated['address'];
                $addressData['plant_id'] = $plant->id;
                $addressData['is_primary'] = true;
                
                $address = Address::create($addressData);
                $plant->addresses()->attach($address->id);
            }

            // Handle Contact
            if (!empty($validated['contact']['name'])) {
                $contactData = $validated['contact'];
                $contactData['plant_id'] = $plant->id;
                $contactData['is_primary'] = true;
                
                $contact = Contact::create($contactData);
                $plant->contacts()->attach($contact->id);
            }

            // Automatically initialize plant defaults (modules, accounting, taxes, default settings)
            $this->initService->initialize($plant);

            return redirect()->back()->with('success', 'Plant created successfully.');
        });
    }

    public function update(UpdatePlantRequest $request, Plant $plant)
    {
        $this->authorizeModule('edit');

        $validated = $request->validated();
        foreach (Plant::CREDENTIAL_FIELDS as $field) {
            if (!$request->filled($field)) {
                unset($validated[$field]);
            }
        }
        $user = Auth::user();
        
        return DB::transaction(function () use ($validated, $plant, $user, $request) {
            $updatableFields = $validated;
            if (!$user->hasFullAccess()) {
                unset($updatableFields['code'], $updatableFields['name']);
            }
            if (!\Illuminate\Support\Facades\Schema::hasColumn('mm_plants', 'upi_qr_path')) {
                unset($updatableFields['upi_qr_path']);
            }

            $entity = Entity::find($plant->entity_id);
            $entitySlug = \Illuminate\Support\Str::slug($entity?->legal_name ?? 'entity') ?: 'entity';
            $plantSlug = \Illuminate\Support\Str::slug($plant->name ?? 'plant') ?: 'plant';

            // Handle Logo Upload
            if ($request->hasFile('logo')) {
                if (!empty($plant->logo_path) && \Illuminate\Support\Facades\Storage::disk('public')->exists($plant->logo_path)) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($plant->logo_path);
                }

                $updatableFields['logo_path'] = $request->file('logo')->storeAs(
                    "plants/{$entitySlug}/{$plantSlug}",
                    "logo_" . time() . "." . $request->file('logo')->getClientOriginalExtension(),
                    'public'
                );
            }

            // Handle Seal & Signature Upload
            if ($request->hasFile('seal_sign')) {
                if (!empty($plant->seal_sign_path) && \Illuminate\Support\Facades\Storage::disk('public')->exists($plant->seal_sign_path)) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($plant->seal_sign_path);
                }

                $updatableFields['seal_sign_path'] = $request->file('seal_sign')->storeAs(
                    "plants/{$entitySlug}/{$plantSlug}",
                    "seal_sign_" . time() . "." . $request->file('seal_sign')->getClientOriginalExtension(),
                    'public'
                );
            }

            // Handle UPI QR Code Upload
            if ($request->hasFile('upi_qr') && \Illuminate\Support\Facades\Schema::hasColumn('mm_plants', 'upi_qr_path')) {
                if (!empty($plant->upi_qr_path) && \Illuminate\Support\Facades\Storage::disk('public')->exists($plant->upi_qr_path)) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($plant->upi_qr_path);
                }

                $updatableFields['upi_qr_path'] = $request->file('upi_qr')->storeAs(
                    "plants/{$entitySlug}/{$plantSlug}",
                    "upi_qr_" . time() . "." . $request->file('upi_qr')->getClientOriginalExtension(),
                    'public'
                );
            }

            $plant->update($updatableFields);
            $this->saveBankAccounts($plant, $validated);

            // Handle Address
            if (isset($validated['addresses']) || isset($validated['removed_address_ids'])) {
                $this->saveAddresses($plant, $validated['addresses'] ?? [], $validated['removed_address_ids'] ?? []);
            } elseif ($request->anyFilled(['address.line_1', 'address.line_2', 'address.city', 'address.zipcode'])) {
                $addressData = $validated['address'];
                $addressData['plant_id'] = $plant->id;
                $address = $plant->addresses()->first();
                
                if ($address) {
                    $address->update($addressData);
                } else {
                    $addressData['is_primary'] = true;
                    $address = Address::create($addressData);
                    $plant->addresses()->attach($address->id);
                }
            } elseif ($request->has('address') && $plant->addresses()->exists()) {
                $address = $plant->addresses()->first();
                $plant->addresses()->detach($address->id);
                $address->delete();
            }

            // Handle Contact
            if (!empty($validated['contact']['name'])) {
                $contactData = $validated['contact'];
                $contactData['plant_id'] = $plant->id;
                $contact = $plant->contacts()->first();
                
                if ($contact) {
                    $contact->update($contactData);
                } else {
                    $contactData['is_primary'] = true;
                    $contact = Contact::create($contactData);
                    $plant->contacts()->attach($contact->id);
                }
            } elseif (empty($validated['contact']['name']) && $plant->contacts()->exists()) {
                // If name was cleared, optionally detach/delete
                $contact = $plant->contacts()->first();
                $plant->contacts()->detach($contact->id);
                $contact->delete();
            }

            return redirect()->back()->with('success', 'Plant updated successfully.');
        });
    }

    private function saveBankAccounts(Plant $plant, array $data): void
    {
        if (!isset($data['bank_accounts']) && !isset($data['removed_bank_ids'])) {
            return;
        }
        Plant::withTrashed()->whereKey($plant->id)->lockForUpdate()->firstOrFail();
        $accounts = $plant->bankAccounts()->lockForUpdate()->get()->keyBy('id');
        $removed = $data['removed_bank_ids'] ?? [];
        $primary = null;
        foreach ($data['bank_accounts'] ?? [] as $index => $fields) {
            if (!empty($fields['id'])) {
                $account = $accounts->get($fields['id']);
                if (!$account || in_array($account->id, $removed)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["bank_accounts.$index.id" => 'Reload the plant to edit this account.']);
                }
            } else {
                $account = $plant->bankAccounts()->make();
            }
            $selected = !empty($fields['is_primary']);
            unset($fields['id'], $fields['is_primary']);
            $account->fill($fields)->save();
            if ($selected) {
                if ($primary !== null) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["bank_accounts.$index.is_primary" => 'Choose one primary bank account.']);
                }
                $primary = $account->id;
            }
        }
        $plant->bankAccounts()->whereKey($removed)->delete();
        $primary ??= $plant->bankAccounts()->value('id');
        if ($primary !== null) {
            $plant->bankAccounts()->where('id', '!=', $primary)->where('is_primary', true)->update(['is_primary' => false]);
            $plant->bankAccounts()->whereKey($primary)->update(['is_primary' => true]);
        }
    }

    private function saveAddresses(Plant $plant, array $rows, array $removedIds): void
    {
        $existing = $plant->addresses()->get()->keyBy('id');
        foreach ($rows as $index => $row) {
            if (!empty($row['id'])) {
                $address = $existing->get($row['id']);
                if (!$address || in_array($row['id'], $removedIds)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(["addresses.$index.id" => 'Reload the plant to edit this address.']);
                }
                unset($row['id']);
                $address->update($row);
            } else {
                $address = Address::create(['plant_id' => $plant->id, ...$row]);
                $plant->addresses()->attach($address->id);
            }
        }
        foreach ($existing->only($removedIds) as $address) {
            $plant->addresses()->detach($address->id);
            $address->delete();
        }
        $addresses = $plant->addresses()->with('addressType')->get();
        $primary = $addresses->first(fn ($address) => strcasecmp($address->addressType?->type ?? '', 'Default') === 0)
            ?? $addresses->first();
        foreach ($addresses as $address) {
            if ($address->is_primary !== ($address->id === $primary->id)) {
                $address->update(['is_primary' => $address->id === $primary->id]);
            }
        }
    }

    public function destroy(Plant $plant)
    {
        $this->authorizeModule('delete');

        $plant->delete();
        return redirect()->back()->with('success', 'Plant deleted successfully.');
    }

    /**
     * Get plants for a specific entity (AJAX).
     */
    public function getByEntity(Request $request)
    {
        $entityId = $request->input('entity_id');
        if (!$entityId) return response()->json([]);

        $plants = Plant::where('entity_id', $entityId)
            ->where('is_active', 1)
            ->get(['id as value', 'name as label']);

        return response()->json($plants);
    }

    /**
     * Initialize default masters for a plant.
     */
    public function initialize(Plant $plant)
    {
        $this->authorizeModule('edit');

        $user = Auth::user();

        // Only the two full-access roles can initialize plants.
        if (!$user->hasFullAccess()) {
            return redirect()->back()->with('error', 'Unauthorized access.');
        }

        if ($plant->is_initialized) {
            return redirect()->back()->with('error', 'Plant is already initialized.');
        }

        // Validate plant email before creating user
        $validator = \Illuminate\Support\Facades\Validator::make(
            ['email' => $plant->email_address],
            ['email' => 'required|email:rfc,dns']
        );

        if ($validator->fails()) {
            return redirect()->back()->with('error', 'Invalid plant email address: ' . ($plant->email_address ?: 'Not provided'));
        }

        $success = $this->initService->initialize($plant);

        if ($success) {
            return redirect()->back()->with('success', 'Plant initialized with default settings successfully.');
        }

        return redirect()->back()->with('error', 'Failed to initialize plant.');
    }

    /**
     * Send or resend plant admin credentials.
     */
    public function sendCredentials(Plant $plant)
    {
        $this->authorizeModule('edit');

        if (empty($plant->email_address)) {
            return redirect()->back()->with('error', 'Plant does not have an admin email address.');
        }

        $password = \Illuminate\Support\Str::random(10);
        
        // Ensure user exists or update password
        $user = \App\Models\User::updateOrCreate(
            ['email' => $plant->email_address],
            [
                'username' => $plant->name . ' Admin',
                'password' => \Illuminate\Support\Facades\Hash::make($password),
                'is_active' => 1,
            ]
        );

        // Ensure role and entity assignment
        // Ensure role and entity assignment to Administrator
        $role = \Spatie\Permission\Models\Role::where('name', 'Administrator')->first();
        if ($role) $user->assignRole($role);

        \App\Models\EntityUser::updateOrCreate([
            'user_id' => $user->id,
            'entity_id' => $plant->entity_id,
            'plant_id' => $plant->id,
        ], [
            'role_id' => $role ? $role->id : 4,
            'created_by' => Auth::id() ?? 1,
        ]);

        $success = $this->initService->sendPlantCredentials($plant, $password);

        if ($success) {
            return redirect()->back()->with('success', 'Login credentials sent to ' . $plant->email_address);
        }

        return redirect()->back()->with('error', 'Failed to send credentials.');
    }

    public function restore($id)
    {
        $this->authorizeModule('edit');

        $user = Auth::user();
        if (!$user || !$user->hasFullAccess()) {
            abort(403, 'Unauthorized.');
        }

        $plant = Plant::onlyTrashed()->findOrFail($id);
        $plant->restore();

        return redirect()->back()->with('success', 'Plant restored successfully.');
    }

    public function forceDelete($id)
    {
        $this->authorizeModule('delete');

        $user = Auth::user();
        if (!$user || !$user->hasFullAccess()) {
            abort(403, 'Unauthorized.');
        }

        $plant = Plant::withTrashed()->findOrFail($id);
        
        // Cleanup logo, seal, and upi_qr files if they exist
        if ($plant->logo_path) {
            Storage::disk('public')->delete($plant->logo_path);
        }
        if ($plant->seal_sign_path) {
            Storage::disk('public')->delete($plant->seal_sign_path);
        }
        if ($plant->upi_qr_path) {
            Storage::disk('public')->delete($plant->upi_qr_path);
        }

        $plant->delete();

        return redirect()->back()->with('success', 'Plant deleted successfully.');
    }
}
