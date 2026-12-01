<?php

/*
Author: ragul-onemodo
Created: 2026-11-30 07:56:24 Asia/Calcutta (UTC+05:30)
*/

namespace App\Services\QC;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Installs the permissions and Quality Control sidebar menus of the hardened concrete
 * testing process. Idempotent: safe to run from migrations and from MenuSeeder.
 */
class InstallHardenedQcAccess
{
    /**
     * module => [label, actions, existing module whose grants are copied for the same action,
     *            or an action => existing permission map]
     */
    public const MODULES = [
        'QC_EQUIPMENT' => ['Lab Equipment', ['VIEW', 'CREATE', 'UPDATE', 'DELETE'], 'QC_CONFIG'],
        'QC_CURING' => ['Curing & Custody', ['VIEW', 'CREATE', 'UPDATE'], 'QC_SAMPLE'],
        'QC_CONFORMITY' => ['IS 456 Conformity', ['VIEW'], 'QC_TEST'],
        'QC_NCR' => ['Non-conformance Reports', ['VIEW', 'CREATE', 'UPDATE', 'CLOSE'], ['VIEW' => 'QC_TEST.VIEW', 'CREATE' => 'QC_TEST.CREATE', 'UPDATE' => 'QC_TEST.UPDATE', 'CLOSE' => 'QC_TEST.APPROVE']],
    ];

    /**
     * alias => [title, link, permission, icon, ordering]
     */
    public const MENUS = [
        'quality-raw-material-sample' => ['New Raw Material Sample', 'quality/raw-material/samples/create', 'QC_SAMPLE.CREATE', 'BeakerIcon', 12],
        'quality-lab-equipment' => ['Lab Equipment', 'quality/configuration/lab-equipment', 'QC_EQUIPMENT.VIEW', 'WrenchScrewdriverIcon', 6],
        'quality-testing-due' => ['Testing Due Board', 'quality/hardened/due', 'QC_TEST.VIEW', 'CalendarIcon', 3],
        'quality-curing-board' => ['Curing Board', 'quality/hardened/curing', 'QC_CURING.VIEW', 'CubeTransparentIcon', 7],
        'quality-conformity' => ['IS 456 Conformity', 'quality/hardened/conformity', 'QC_CONFORMITY.VIEW', 'ShieldCheckIcon', 9],
        'quality-ncr' => ['Non-conformance (NCR)', 'quality/hardened/ncr', 'QC_NCR.VIEW', 'DocumentTextIcon', 10],
        'quality-hardened-reports' => ['Hardened Concrete Reports', 'quality/reports/hardened', 'QC_REPORT.VIEW', 'DocumentChartBarIcon', 11],
        'quality-curing-logs' => ['Curing Logs', 'quality/hardened/curing-logs', 'QC_CURING.VIEW', 'PresentationChartLineIcon', 8],
    ];

    private const SYSTEM_ROLES = ['SAAS_OWNER', 'PLATFORM_ADMIN', 'SUPER_ADMIN'];

    public static function run(): void
    {
        DB::transaction(function () {
            self::installPermissions();
            self::installMenus();
        });

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        if (method_exists(\App\Models\EntityUser::class, 'clearGlobalRolesCache')) {
            \App\Models\EntityUser::clearGlobalRolesCache();
        }
    }

    public static function installPermissions(): void
    {
        if (!Schema::hasTable('mm_permissions')) {
            return;
        }

        $systemRoles = Schema::hasTable('mm_roles')
            ? DB::table('mm_roles')->whereNull('deleted_at')->whereIn('code', self::SYSTEM_ROLES)->pluck('id')
            : collect();

        foreach (self::MODULES as $module => [$label, $actions, $copyFrom]) {
            foreach ($actions as $action) {
                $name = $module.'.'.$action;
                $id = DB::table('mm_permissions')->where('name', $name)->where('guard_name', 'web')->value('id');
                if ($id) {
                    continue;
                }

                $id = DB::table('mm_permissions')->insertGetId([
                    'name' => $name, 'guard_name' => 'web', 'module' => $module,
                    'description' => ucfirst(strtolower($action)).' '.$label, 'is_system' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                // Users who could manage QC configuration keep equivalent access to the new module.
                $source = is_array($copyFrom) ? ($copyFrom[$action] ?? null) : $copyFrom.'.'.$action;
                $legacy = $source ? DB::table('mm_permissions')->where('guard_name', 'web')
                    ->where(DB::raw('UPPER(name)'), strtoupper($source))->pluck('id') : collect();
                foreach (['mm_role_has_permissions', 'mm_model_has_permissions'] as $table) {
                    foreach (DB::table($table)->whereIn('permission_id', $legacy)->get() as $grant) {
                        DB::table($table)->insertOrIgnore(array_replace((array) $grant, ['permission_id' => $id]));
                    }
                }
                foreach ($systemRoles as $role) {
                    DB::table('mm_role_has_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $id]);
                }
            }
        }
    }

    public static function installMenus(?array $aliases = null): void
    {
        if (!Schema::hasTable('mm_menus')) {
            return;
        }

        $parent = self::qualityParentQuery()->whereNull('deleted_at')->value('id');
        if (!$parent) {
            return;
        }

        $menus = $aliases === null ? self::MENUS : array_intersect_key(self::MENUS, array_flip($aliases));
        foreach ($menus as $alias => [$title, $link, $permission, $icon, $order]) {
            $data = [
                'menutype' => 2, 'title' => $title, 'alias' => $alias, 'link' => $link,
                'icon' => $icon, 'published' => 1, 'parent_id' => $parent, 'level' => 1,
                'ordering' => $order, 'permission_name' => $permission,
                'deleted_at' => null, 'updated_at' => now(),
            ];
            $existing = DB::table('mm_menus')->where('alias', $alias)->orWhere('link', $link)->value('id');
            if ($existing) {
                DB::table('mm_menus')->where('id', $existing)->update($data);
            } else {
                DB::table('mm_menus')->insert($data + ['created_at' => now()]);
            }
        }
    }

    public static function qualityParentQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('mm_menus')->where('menutype', 1)
            ->where(fn ($q) => $q->whereIn('alias', ['quality', 'quality-control'])
                ->orWhereIn('link', ['quality/dashboard', '/quality/dashboard', '/quality/dashboard/'])
                ->orWhereIn('title', ['Quality Control', 'Quality Testing & Report']))
            ->orderByRaw('CASE WHEN deleted_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('published')->orderByRaw("CASE WHEN alias = 'quality' THEN 0 ELSE 1 END")->orderBy('id');
    }

    /**
     * Unpublish the menus and remove the permissions (used by migration rollback).
     */
    public static function uninstall(): void
    {
        self::uninstallModules(array_keys(self::MODULES), array_keys(self::MENUS));
    }

    /**
     * Remove only the given permission modules and menu aliases (per-phase migration rollback).
     */
    public static function uninstallModules(array $modules, array $menuAliases): void
    {
        if (Schema::hasTable('mm_menus')) {
            DB::table('mm_menus')->whereIn('alias', $menuAliases)
                ->update(['published' => 0, 'deleted_at' => now(), 'updated_at' => now()]);
        }
        if (Schema::hasTable('mm_permissions')) {
            $ids = DB::table('mm_permissions')->whereIn('module', $modules)->pluck('id');
            foreach (['mm_role_has_permissions', 'mm_model_has_permissions'] as $table) {
                DB::table($table)->whereIn('permission_id', $ids)->delete();
            }
            DB::table('mm_permissions')->whereIn('id', $ids)->delete();
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
