<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Facades\Gate;

/**
 * Reusable permission check for all resource controllers.
 *
 * Each controller that uses this trait must define:
 *   protected string $module = 'users';
 *
 * Permission names follow the pattern: {module}.{action}
 * e.g. users.menu, users.create, users.edit, users.delete, users.show
 * or uppercase module patterns: BATCH.VIEW, BATCHES.VIEW
 */
trait AuthorizesModule
{
    /**
     * Abort with 403 if the current user lacks the given permission.
     */
    protected function authorizeModule(string $action, ?string $module = null): void
    {
        abort_unless(auth()->user(), 401);
        if (!$this->canAccessModule($action, $module)) {
            $module ??= $this->module;
            abort(403, "Access denied for the {$action} action in the {$module} module.");
        }
    }

    protected function canAccessModule(string $action, ?string $module = null): bool
    {
        $module ??= $this->module;
        $user = auth()->user();
        if (!$user) {
            return false;
        }

        if ($user->hasFullAccess()) {
            return true;
        }

        // Fetch active entity role for user if available
        $activeEntityId = session('active_entity_id');
        $activeRole = null;
        if ($activeEntityId) {
            $entityUser = \App\Models\EntityUser::forContext($user->id, (int) $activeEntityId, session('active_plant_id'));
            if ($entityUser && $entityUser->role_id) {
                $activeRole = \App\Models\Role::with('permissions')->find($entityUser->role_id);
            }
        }

        if ($activeRole?->grantsFullAccess()) return true;

        // Map common controller actions to uppercase actions
        $actionMap = [
            'menu'    => 'VIEW',
            'listing' => 'VIEW',
            'show'    => 'VIEW',
            'create'  => 'CREATE',
            'store'   => 'CREATE',
            'edit'    => 'UPDATE',
            'update'  => 'UPDATE',
            'destroy' => 'DELETE',
            'delete'  => 'DELETE',
        ];

        $mappedAction = $actionMap[$action] ?? strtoupper($action);
        
        // Check both singular and plural forms (e.g. BATCH.VIEW and BATCHES.VIEW)
        $singular = strtoupper(\Illuminate\Support\Str::singular($module));
        $plural   = strtoupper(\Illuminate\Support\Str::plural($module));
        
        $permissionSingular = "{$singular}.{$mappedAction}";
        $permissions = $permissionSingular === 'PLANT.VIEW'
            ? [$permissionSingular]
            : [$permissionSingular, "{$plural}.{$mappedAction}"];

        $tenantPermissions = collect();
        if ($activeRole) {
            $tenantPermissions = $activeRole->permissions->pluck('name');
            $tenantPermissions = $tenantPermissions->merge($user->getDirectPermissions()->pluck('name'))->unique()->values();
        } elseif (!$activeEntityId) {
            $tenantPermissions = $user->getAllPermissions()->pluck('name');
        }

        $upperTenantPermissions = $tenantPermissions->map(fn($p) => strtoupper($p));

        return collect($permissions)->contains(fn ($permission) =>
            $upperTenantPermissions->contains($permission) || (!$activeEntityId && Gate::allows($permission))
        );

    }
}
