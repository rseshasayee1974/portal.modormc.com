<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePlantRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->bankRules(),
            ...$this->addressListRules(),
            'entity_id' => ['required', 'exists:mm_entities,id'],
            'code' => ['required', 'string', 'max:255', 'unique:mm_plants,code'],
            'name' => ['required', 'string', 'max:255'],
            'mixer_capacity' => ['nullable', 'numeric'],
            'logo' => ['nullable', 'file', 'mimes:jpeg,png,jpg,webp,svg,gif,bmp,jfif', 'max:10240'],
            'seal_sign' => ['nullable', 'file', 'mimes:jpeg,png,jpg,webp,svg,gif,bmp,jfif', 'max:10240'],
            'upi_qr' => ['nullable', 'file', 'mimes:jpeg,png,jpg,webp,svg,gif,bmp,jfif', 'max:10240'],
            'email_address' => ['required', 'email:rfc,dns', 'max:255'],
            'mobile_number' => ['nullable', 'string', 'max:20'],
            'plant_type' => ['nullable', 'string', 'max:255'],
            'gstin' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'string', 'max:255'],
            'longitude' => ['nullable', 'string', 'max:255'],
            'is_main' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'shift_start_time' => ['nullable', 'date_format:H:i'],
            'shift_end_time' => ['nullable', 'date_format:H:i'],
            
            'scheduler_api_url' => ['nullable', 'url', 'max:255'],
            'scheduler_api_token' => ['nullable', 'string'],
            'scheduler_oauth_url' => ['nullable', 'url', 'max:255'],
            'scheduler_client_id' => ['nullable', 'string', 'max:255'],
            'scheduler_client_secret' => ['nullable', 'string'],
            'plc_ip' => ['nullable', 'string', 'max:45'],

            'einvoice_client_id' => ['nullable', 'string', 'max:255'],
            'einvoice_secret' => ['nullable', 'string', 'max:255'],
            'ewaybill_client_id' => ['nullable', 'string', 'max:255'],
            'ewaybill_secret' => ['nullable', 'string', 'max:255'],
            
            // Address Validation
            'address' => ['nullable', 'array'],
            'address.address_type_id' => ['required_with:address.line_1,address.line_2,address.city,address.zipcode', 'nullable', 'exists:mm_address_types,id'],
            'address.line_1' => ['nullable', 'string', 'max:255'],
            'address.line_2' => ['nullable', 'string', 'max:255'],
            'address.city' => ['required_with:address.line_1', 'nullable', 'string', 'max:255'],
            'address.state_id' => ['required_with:address.line_1', 'nullable', 'exists:mm_state_codes,id'],
            'address.zipcode' => ['required_with:address.line_1', 'nullable', 'string', 'regex:/^[0-9]{6}$/'],
            'address.landmark' => ['nullable', 'string', 'max:255'],

            // Contact Validation
            'contact' => ['nullable', 'array'],
            'contact.contact_type_id' => ['required_with:contact.name', 'nullable', 'exists:mm_contact_types,id'],
            'contact.name' => ['nullable', 'string', 'max:255'],
            'contact.email' => ['nullable', 'email', 'max:255'],
            'contact.mobile' => ['required_with:contact.name', 'nullable', 'string', 'regex:/^[0-9]{10}$/'],
            'contact.alt_mobile' => ['nullable', 'string', 'regex:/^[0-9]{10}$/'],
            'contact.landline' => ['nullable', 'string', 'max:20'],
        ];
    }

    protected function addressListRules(): array
    {
        return [
            'addresses' => ['sometimes', 'array'],
            'addresses.*.id' => ['nullable', 'integer', 'distinct'],
            'addresses.*.address_type_id' => ['required', 'integer', 'exists:mm_address_types,id'],
            'addresses.*.line_1' => ['required', 'string', 'max:200'],
            'addresses.*.line_2' => ['nullable', 'string', 'max:200'],
            'addresses.*.city' => ['required', 'string', 'max:150'],
            'addresses.*.state_id' => ['required', 'integer', 'exists:mm_state_codes,id'],
            'addresses.*.zipcode' => ['required', 'string', 'regex:/^[0-9]{6}$/'],
            'addresses.*.landmark' => ['nullable', 'string', 'max:191'],
            'removed_address_ids' => ['sometimes', 'array'],
            'removed_address_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // Older plant forms submit a single account in top-level fields.
        $fields = $this->only(['bank_name', 'bank_account_name', 'bank_account_number', 'bank_branch', 'ifsc_code']);
        if (!$fields || $this->hasAny(['bank_accounts', 'removed_bank_ids'])) {
            return;
        }
        $plant = $this->route('plant');
        $id = $plant instanceof \App\Models\Plant ? $plant->bankAccounts()->value('id') : null;
        if (collect($fields)->contains(fn ($value) => filled($value))) {
            $this->merge(['bank_accounts' => [array_merge($fields, ['id' => $id, 'is_primary' => true])]]);
        } elseif ($id) {
            $this->merge(['removed_bank_ids' => [$id]]);
        }
    }

    protected function bankRules(): array
    {
        return [
            'bank_accounts' => ['sometimes', 'array'],
            'bank_accounts.*.id' => ['nullable', 'integer', 'distinct'],
            'bank_accounts.*.account_type' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('mm_bank_account_types', 'id')->whereNull('deleted_at')],
            'bank_accounts.*.bank_name' => ['required', 'string', 'max:255'],
            'bank_accounts.*.bank_account_name' => ['nullable', 'string', 'max:255'],
            'bank_accounts.*.bank_account_number' => ['nullable', 'string', 'max:64'],
            'bank_accounts.*.bank_branch' => ['nullable', 'string', 'max:255'],
            'bank_accounts.*.ifsc_code' => ['nullable', 'string', 'regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/'],
            'bank_accounts.*.is_primary' => ['sometimes', 'boolean'],
            'removed_bank_ids' => ['sometimes', 'array'],
            'removed_bank_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'email_address' => 'Admin Email',
            'contact.email' => 'Contact Email',
            'contact.mobile' => 'Contact Mobile',
        ];
    }
}
