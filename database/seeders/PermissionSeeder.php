<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 0. Reset Cache
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. CLEANUP LEGACY PERMISSIONS
        // Delete permissions that don't match the new uppercase MODULE.ACTION pattern
        Permission::where('name', 'NOT REGEXP', '^[A-Z0_1-9]+\.[A-Z_]+$')->delete();
        
        // Also delete any existing valid permissions to ensure a clean sync if needed
        // (Optional: depending on if you want it strictly additive or restrictive)
        // For this refactor, we ensure only our generated permissions exist.
        // Permission::truncate();

        // 2. DEFINE MODULES AND THEIR SPECIFIC VALID ACTIONS
        $moduleActions = [
            // Core System
            'USER' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'MOBILE_MODULE_PERMISSION' => ['VIEW', 'UPDATE', 'DELETE'],
            'MOBILE_PERMISSION' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'ROLE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'PERMISSION' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'ENTITY' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'PLANT' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'MENU' => ['VIEW'],
            'DASHBOARD' => ['VIEW'],
            'SETTING' => ['VIEW', 'UPDATE'],
            'REPORT' => ['VIEW', 'EXPORT'],
            'MASTER' => ['ALL'],
            
            // Financials
            'ACCOUNT' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'ACCOUNT_TYPE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'LEDGER' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT', 'PDF'],
            'VOUCHER' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'VOUCHER_TYPE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'JOURNAL_ENTRY' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'OPENING_BALANCE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'AUDIT_LOG'],
            'FISCAL_YEAR' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'EXPENSE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'EXPENSE_TYPE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'DISCOUNT' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'PETTY_CASH' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'PAYMENT' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'BILLING' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'CRDRNOTE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'CRM_LEAD' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'ASSIGN', 'CONVERT', 'APPROVE'],
            
            // Commerce
            'PATRON' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT'],
            'PRODUCT' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT'],
            'PRODUCT_CATEGORY' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'PRODUCT_UNIT' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'TAX' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'PRICE_LIST' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'QUOTATION' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'CUSTOMER_PO' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'SALES_ORDER' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'PURCHASE_ORDER' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'PURCHASE_BILL' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'INVOICE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'PARTY_RATE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT'],
            'PUMP_RATE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT'],
            'BATCH' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT', 'PDF', 'SYNC', 'BATCH_SHEET', 'PRINT_TOKEN', 'SHARE', 'EMAIL'],
            'INWARD' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            
            // Logistics & Ops
            'TRIP' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'MACHINE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT'],
            'MACHINE_TYPE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'MACHINE_TRACKER' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'MACHINE_SERVICE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'MAINTENANCE_REQUEST' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'STOCK_EXHAUST' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'STOCK' => ['VIEW'],
            'GPS_DEVICE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'GEOFENCE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'PERSONNEL' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT'],
            'DEPARTMENT' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'DESIGNATION' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'SHIFT' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'ATTENDANCE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT'],
            'HOLIDAY' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'LEAVE_TYPE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'LEAVE_APPLICATION' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE'],
            'SALARY_COMPONENT' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'PAYROLL_PERIOD' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'PAYSLIP' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'DRIVER' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'FUEL_LOG' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'SITE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'MIX_DESIGN' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT'],
            'CONCRETE_GRADE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'CONCRETE_QUALITY_TEST' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT', 'PDF'],
            'DISPATCH' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT', 'PDF', 'GENERATE_INVOICE', 'PRINT_INVOICE', 'DOWNLOAD_INVOICE', 'DELETE_INVOICE', 'GENERATE_EINVOICE', 'PRINT_EINVOICE', 'WHATSAPP'],
            'INVENTORY_AUDIT_LOG' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],

            // Production & Concrete Placement
            'PUMP_DEPLOYMENT' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT'],
            'BATCHING_SCHEDULE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT'],

            // Quality Control (QC Module & Testing)
            'QC' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'EXPORT', 'APPROVE'],
            'QC_TEST' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'EXPORT', 'PDF'],
            'QC_CONFIG' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'QC_SAMPLE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'QC_REPORT' => ['VIEW', 'EXPORT', 'PDF'],
            'QC_EQUIPMENT' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'QC_CURING' => ['VIEW', 'CREATE', 'UPDATE'],
            'QC_CONFORMITY' => ['VIEW'],
            'QC_NCR' => ['VIEW', 'CREATE', 'UPDATE', 'CLOSE'],
            
            // Master Data / Settings
            'NOTIFICATION_EMAIL' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'NOTIFICATION_WHATSAPP' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'ADDRESS_TYPE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'ENTITY_TYPE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'CONTACT_TYPE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'BANK_ACCOUNT_TYPE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'COUNTRY' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'CURRENCY' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'STATE_CODE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'INVOICE_STATUS' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'PAYMENT_STATUS' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'PAYMENT_METHOD' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'PLAN' => ['VIEW', 'CREATE', 'UPDATE'],
            'SUBSCRIPTION_STATUS' => ['VIEW', 'CREATE', 'UPDATE'],
            'TERMS_CONDITION' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE'],
            'TEMPLATE' => ['VIEW', 'CREATE', 'UPDATE', 'DELETE']
        ];

        foreach (\App\Services\Reports\ReportPermissions::REPORTS as $id => $label) {
            $moduleActions['REPORT_'.strtoupper($id)] = \App\Services\Reports\ReportPermissions::ACTIONS;
        }
        $allPermissionNames = [];

        foreach ($moduleActions as $module => $actions) {
            foreach ($actions as $action) {
                $name = "{$module}.{$action}";
                Permission::updateOrCreate(
                    ['name' => $name],
                    [
                        'guard_name'  => 'web',
                        'is_system'   => true,
                        'description' => Str::title(str_replace('_', ' ', $action)) . ' ' . Str::title(str_replace('_', ' ', $module)),
                        'module'      => $module
                    ]
                );
                $allPermissionNames[] = $name;
            }
        }

        // Clean up any old/legacy permissions that are not part of the active list
        Permission::whereNotIn('name', $allPermissionNames)->delete();

        // 3. DEFINE ROLE PERMISSION MAPPING
        
        // SAAS_OWNER & PLATFORM_ADMIN get everything
        $fullAccessRoles = ['SAAS_OWNER', 'PLATFORM_ADMIN', 'SUPER_ADMIN'];
        foreach ($fullAccessRoles as $roleCode) {
            $role = Role::where('code', $roleCode)->first();
            if ($role) {
                $role->syncPermissions($allPermissionNames);
            }
        }

        // ADMINISTRATOR (Entity Level) - Everything except System configs (Roles/Permissions)
        $adminRole = Role::where('code', 'ADMINISTRATOR')->first();
        if ($adminRole) {
            $adminPermissions = array_filter($allPermissionNames, function($p) {
                return !Str::startsWith($p, ['PERMISSION', 'ROLE']);
            });
            $adminRole->syncPermissions($adminPermissions);
        }

        // ACCOUNTANT - Financials + Invoices + View basic masters
        $accountantRole = Role::where('code', 'ACCOUNTANT')->first();
        if ($accountantRole) {
            $accountantPermissions = array_filter($allPermissionNames, function($p) {
                return Str::startsWith($p, ['ACCOUNT', 'LEDGER', 'VOUCHER', 'INVOICE', 'PAYMENT', 'EXPENSE', 'DISCOUNT', 'PETTY_CASH', 'TAX', 'CURRENCY', 'BILLING', 'CRDRNOTE'])
                       || Str::endsWith($p, '.VIEW');
            });
            $accountantRole->syncPermissions($accountantPermissions);
        }

        // SALES_MANAGER - Sales modules full access + View basic masters
        $salesRole = Role::where('code', 'SALES_MANAGER')->first();
        if ($salesRole) {
            $salesPermissions = array_filter($allPermissionNames, function($p) {
                return Str::startsWith($p, ['QUOTATION', 'SALES_ORDER', 'CUSTOMER_PO', 'INVOICE', 'CRDRNOTE', 'CRM_LEAD', 'PATRON', 'PRODUCT', 'SITE'])
                       || Str::endsWith($p, '.VIEW');
            });
            $salesRole->syncPermissions($salesPermissions);
        }

        // TRANSPORT_OPERATOR - Trip and Logistics focus
        $transportRole = Role::where('code', 'TRANSPORT_OPERATOR')->first();
        if ($transportRole) {
            $transportPermissions = array_filter($allPermissionNames, function($p) {
                return Str::startsWith($p, ['TRIP', 'MACHINE', 'PERSONNEL', 'DRIVER', 'FUEL_LOG', 'SITE', 'PUMP_DEPLOYMENT', 'BATCHING_SCHEDULE', 'BATCH', 'DISPATCH'])
                       || Str::contains($p, 'DASHBOARD.VIEW');
            });
            $transportRole->syncPermissions($transportPermissions);
        }

        // TRIP_OPERATOR - Trip and Logistics focus (create/update trips)
        $tripOperatorRole = Role::where('code', 'TRIP_OPERATOR')->first();
        if ($tripOperatorRole) {
            $tripOperatorPermissions = array_filter($allPermissionNames, function($p) {
                return Str::startsWith($p, ['TRIP', 'CUSTOMER_PO','SALES_ORDER', 'MACHINE', 'PERSONNEL', 'SITE', 'PATRON', 'PUMP_DEPLOYMENT', 'BATCHING_SCHEDULE', 'BATCH', 'DISPATCH'])
                       || Str::contains($p, 'DASHBOARD.VIEW');
            });
            $tripOperatorRole->syncPermissions($tripOperatorPermissions);
        }

        // FLEET_MANAGER - Full Logistics access
        $fleetManagerRole = Role::where('code', 'FLEET_MANAGER')->first();
        if ($fleetManagerRole) {
            $fleetPermissions = array_filter($allPermissionNames, function($p) {
                return Str::startsWith($p, ['TRIP', 'MACHINE', 'MACHINE_TYPE', 'PERSONNEL', 'DRIVER', 'FUEL_LOG', 'SITE', 'PUMP_DEPLOYMENT', 'BATCHING_SCHEDULE', 'BATCH', 'DISPATCH'])
                       || Str::endsWith($p, '.VIEW');
            });
            $fleetManagerRole->syncPermissions($fleetPermissions);
        }

        // OPERATIONS_MANAGER - Broad access
        $opsManagerRole = Role::where('code', 'OPERATIONS_MANAGER')->first();
        if ($opsManagerRole) {
            $opsPermissions = array_filter($allPermissionNames, function($p) {
                return !Str::startsWith($p, ['PERMISSION', 'ROLE', 'FISCAL_YEAR', 'USER']);
            });
            $opsManagerRole->syncPermissions($opsPermissions);
        }

        // HR_MANAGER - Personnel and HRMS full access
        $hrManagerRole = Role::where('code', 'HR_MANAGER')->first();
        if ($hrManagerRole) {
            $hrPermissions = array_filter($allPermissionNames, function($p) {
                return Str::startsWith($p, [
                    'PERSONNEL',
                    'DEPARTMENT',
                    'DESIGNATION',
                    'SHIFT',
                    'ATTENDANCE',
                    'LEAVE_TYPE',
                    'LEAVE_APPLICATION',
                    'SALARY_COMPONENT',
                    'PAYROLL_PERIOD',
                    'PAYSLIP'
                ]) || $p === 'USER.VIEW';
            });
            $hrManagerRole->syncPermissions($hrPermissions);
        }

        // FINANCE_MANAGER - Financials + Invoices + View basic masters
        $financeManagerRole = Role::where('code', 'FINANCE_MANAGER')->first();
        if ($financeManagerRole) {
            $financePermissions = array_filter($allPermissionNames, function($p) {
                return Str::startsWith($p, ['ACCOUNT', 'LEDGER', 'VOUCHER', 'INVOICE', 'PAYMENT', 'EXPENSE', 'DISCOUNT', 'PETTY_CASH', 'TAX', 'CURRENCY', 'BILLING', 'CRDRNOTE'])
                       || Str::endsWith($p, '.VIEW');
            });
            $financeManagerRole->syncPermissions($financePermissions);
        }

        // QUALITY_MANAGER - Full Quality Control access + View Masters
        $qcManagerRole = Role::where('code', 'QUALITY_MANAGER')->first();
        if ($qcManagerRole) {
            $qcManagerPermissions = array_filter($allPermissionNames, function($p) {
                return Str::startsWith($p, ['QC', 'PRODUCT', 'MIX_DESIGN', 'CONCRETE_GRADE', 'CONCRETE_QUALITY_TEST', 'INWARD', 'BATCH'])
                       || Str::endsWith($p, '.VIEW');
            });
            $qcManagerRole->syncPermissions($qcManagerPermissions);
        }

        // LAB_TECHNICIAN - Execution & Logging focus
        $labTechRole = Role::where('code', 'LAB_TECHNICIAN')->first();
        if ($labTechRole) {
            $labTechPermissions = array_filter($allPermissionNames, function($p) {
                return Str::startsWith($p, ['QC_TEST', 'QC_SAMPLE', 'QC_CURING', 'CONCRETE_QUALITY_TEST'])
                       || in_array($p, ['QC.VIEW', 'QC_CONFIG.VIEW', 'QC_REPORT.VIEW', 'QC_EQUIPMENT.VIEW', 'QC_CONFORMITY.VIEW', 'QC_NCR.VIEW', 'PRODUCT.VIEW', 'MIX_DESIGN.VIEW', 'CONCRETE_GRADE.VIEW']);
            });
            $labTechRole->syncPermissions($labTechPermissions);
        }

        // RE-FLUSH
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
