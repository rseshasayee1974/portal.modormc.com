<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Models\Role;
use App\Models\Entity;

class StoreUserRequest extends FormRequest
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
        /** @var \App\Models\User $user */
        $user = $this->user();
        $isSuperAdmin = $user->roles->contains(fn ($role) => $role->isSuperAdmin());

        return [
            'personnel_id' => ['nullable', 'integer', Rule::exists('mm_personnels', 'id')
                ->where('plant_id', session('active_plant_id'))->where('entity_id', session('active_entity_id'))
                ->whereNull('user_id')->whereNull('deleted_at')],
            'username' => 'required|string|max:191',
            'email' => [
                'required',
                'string',
                'email',
                'max:191',
                Rule::unique('mm_users', 'email')->where('deleted_at', null),
            ],
            'mobile' => 'nullable|string|max:20',
            'password' => ['nullable', 'string', \Illuminate\Validation\Rules\Password::default()],
            'is_active' => 'nullable|boolean',
            'is_otp_enabled' => 'nullable|boolean',
            
            'profile_photo_path' => 'sometimes|nullable|file|image|mimes:jpeg,png,jpg,gif,svg|max:4096',
            'entity_users' => $isSuperAdmin ? 'required|array|min:1' : 'nullable|array',
            'entity_users.*.entity_id' => [
                'required',
                'integer',
                function ($attribute, $value, $fail) use ($user) {
                    if ($user->hasFullAccess()) {
                        if (!Entity::where('id', $value)->exists()) {
                            $fail('The selected entity is invalid.');
                        }
                    } else {
                        $validEntities = $user->entityUsers()->pluck('entity_id')->toArray();
                        if (!in_array((int)$value, $validEntities)) {
                            $fail('You do not have permission to manage this entity.');
                        }
                    }
                }
            ],
            'entity_users.*.plant_id' => ['nullable', 'integer', function ($attribute, $value, $fail) use ($user) {
                $entityId = $this->input(str_replace('.plant_id', '.entity_id', $attribute));
                if (!app(\App\Services\PlantContextService::class)->assignmentPlants($user)
                    ->where('entity_id', (int) $entityId)->whereKey((int) $value)->exists()) {
                    $fail('Select an accessible plant in the current entity.');
                }
            }],
            'entity_users.*.role_id' => [
                'required',
                'integer',
                function ($attribute, $value, $fail) use ($user, $isSuperAdmin) {
                    $assignedRole = Role::find($value);
                    if (!$assignedRole) {
                        return $fail('The selected role is invalid.');
                    }
                    if ($isSuperAdmin && ($assignedRole->grantsSystemAccess() || $assignedRole->status !== 'active')) {
                        return $fail('Select an active role other than Super Admin, SaaS Owner, or Platform Admin.');
                    }
                    $isSuper = $user && $user->hasFullAccess();
                    if (!$isSuper) {
                        $spatieLevel = $user->roles->max('level');
                        $entityLevel = $user->entityUsers()->with('role')->get()->max('role.level');
                        $levels = array_filter([$spatieLevel, $entityLevel], fn($v) => !is_null($v));
                        $userLevel = empty($levels) ? 0 : max($levels);

                        if ($assignedRole->level >= $userLevel || in_array($assignedRole->code, ['SAAS_OWNER', 'PLATFORM_ADMIN', 'SUPER_ADMIN', 'ADMINISTRATOR'])) {
                            $fail('You cannot assign an administrator role or a role equal to or higher than your own.');
                        }
                    }
                }
            ],
        ];
    }
}
