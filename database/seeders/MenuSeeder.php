<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Menu;
use Illuminate\Support\Facades\Schema;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        // Truncate the table to clear old IDs and prevent orphans
        Schema::disableForeignKeyConstraints();
        Menu::truncate();
        Schema::enableForeignKeyConstraints();

        $menus = [
            // Top Navigation (menutype 1) - Primary Categories
            ['id' => 1,  'menutype' => 1, 'title' => 'Dashboard',   'alias' => 'dashboard', 'link' => 'dashboard',             'icon' => 'HomeIcon',                   'published' => 1, 'parent_id' => 0, 'level' => 0, 'ordering' => 1,  'permission_name' => 'DASHBOARD.VIEW'],
            ['id' => 2,  'menutype' => 1, 'title' => 'Master',      'alias' => 'master',    'link' => 'master/addresstypes',          'icon' => 'Square3Stack3DIcon',         'published' => 1, 'parent_id' => 0, 'level' => 0, 'ordering' => 2,  'permission_name' => 'MASTER.ALL'],
            ['id' => 3,  'menutype' => 1, 'title' => 'Order',       'alias' => 'orders',    'link' => 'orders/quotations',            'icon' => 'CreditCardIcon',              'published' => 1, 'parent_id' => 0, 'level' => 0, 'ordering' => 3,  'permission_name' => 'QUOTATION.VIEW'],
            ['id' => 4,  'menutype' => 1, 'title' => 'Machines',    'alias' => 'machines',  'link' => 'fleet/machines',               'icon' => 'TruckIcon',                  'published' => 1, 'parent_id' => 0, 'level' => 0, 'ordering' => 4,  'permission_name' => 'MACHINE.VIEW'],
            ['id' => 5,  'menutype' => 1, 'title' => 'Inventory',   'alias' => 'inventory', 'link' => 'inventory/products',           'icon' => 'ShoppingCartIcon',            'published' => 1, 'parent_id' => 0, 'level' => 0, 'ordering' => 5,  'permission_name' => 'PRODUCT.VIEW'],
            ['id' => 6,  'menutype' => 1, 'title' => 'Batching',    'alias' => 'Batching',  'link' => 'orders/batches',               'icon' => 'ClipboardDocumentListIcon',  'published' => 1, 'parent_id' => 0, 'level' => 0, 'ordering' => 6,  'permission_name' => 'BATCH.VIEW'],
            ['id' => 7,  'menutype' => 1, 'title' => 'Tenant',      'alias' => 'tenant',    'link' => 'tenant/entities',              'icon' => 'BuildingLibraryIcon',         'published' => 1, 'parent_id' => 0, 'level' => 0, 'ordering' => 7,  'permission_name' => 'ENTITY.VIEW'],
            ['id' => 8,  'menutype' => 1, 'title' => 'Personnel',   'alias' => 'Personnel', 'link' => 'membership/personnel',         'icon' => 'IdentificationIcon',          'published' => 1, 'parent_id' => 0, 'level' => 0, 'ordering' => 8,  'permission_name' => 'PERSONNEL.VIEW'],
            ['id' => 9,  'menutype' => 1, 'title' => 'Finance',     'alias' => 'finance',   'link' => 'finance/ledgers',              'icon' => 'BriefcaseIcon',               'published' => 1, 'parent_id' => 0, 'level' => 0, 'ordering' => 9,  'permission_name' => 'ACCOUNT.VIEW'],
            ['id' => 10, 'menutype' => 1, 'title' => 'Report',      'alias' => 'report',    'link' => 'reports/report',               'icon' => 'DocumentChartBarIcon',                'published' => 1, 'parent_id' => 0, 'level' => 0, 'ordering' => 10, 'permission_name' => 'REPORT.VIEW'],
            ['id' => 11, 'menutype' => 1, 'title' => 'Setting',     'alias' => 'Setting',   'link' => 'settings/sites',               'icon' => 'Cog6ToothIcon',               'published' => 1, 'parent_id' => 0, 'level' => 0, 'ordering' => 11, 'permission_name' => 'SETTING.VIEW'],
            ['id' => 12, 'menutype' => 1, 'title' => 'GPS Tracking', 'alias' => 'gps-tracking', 'link' => 'fleet/gps/live',            'icon' => 'MapIcon',                    'published' => 1, 'parent_id' => 0, 'level' => 0, 'ordering' => 12, 'permission_name' => 'GPS_DEVICE.VIEW'],
            ['id' => 100, 'menutype' => 1, 'title' => 'Quality Control', 'alias' => 'quality', 'link' => 'quality/dashboard',           'icon' => 'BeakerIcon',                 'published' => 1, 'parent_id' => 0, 'level' => 0, 'ordering' => 13, 'permission_name' => 'QC.VIEW'],

            // Sidebar Quality Control (parent_id = 100)
            ['id' => 101, 'menutype' => 2, 'title' => 'Dashboard',           'alias' => 'quality-dashboard',           'link' => 'quality/dashboard',                               'icon' => 'HomeIcon',             'published' => 1, 'parent_id' => 100, 'level' => 1, 'ordering' => 1,  'permission_name' => 'QC.VIEW'],
            ['id' => 108, 'menutype' => 2, 'title' => 'Laboratory Tests',    'alias' => 'quality-tests',               'link' => 'quality/tests',                                   'icon' => 'ClipboardDocumentCheckIcon','published' => 1, 'parent_id' => 100, 'level' => 1, 'ordering' => 2,  'permission_name' => 'QC_TEST.VIEW'],
            ['id' => 102, 'menutype' => 2, 'title' => 'Test Types',          'alias' => 'quality-test-types',          'link' => 'quality/configuration/test-types',               'icon' => 'BeakerIcon',           'published' => 1, 'parent_id' => 100, 'level' => 1, 'ordering' => 3,  'permission_name' => 'QC_CONFIG.VIEW'],
            ['id' => 103, 'menutype' => 2, 'title' => 'Test Parameters',     'alias' => 'quality-test-parameters',     'link' => 'quality/configuration/test-parameters',          'icon' => 'VariableIcon',         'published' => 1, 'parent_id' => 100, 'level' => 1, 'ordering' => 4,  'permission_name' => 'QC_CONFIG.VIEW'],
            ['id' => 112, 'menutype' => 2, 'title' => 'Units Master',        'alias' => 'quality-units',               'link' => 'quality/configuration/units',                    'icon' => 'ScaleIcon',            'published' => 1, 'parent_id' => 100, 'level' => 1, 'ordering' => 5,  'permission_name' => 'QC_CONFIG.VIEW'],
            // ['id' => 105, 'menutype' => 2, 'title' => 'Material Mapping',    'alias' => 'quality-material-mapping',    'link' => 'quality/configuration/material-mapping',         'icon' => 'Square3Stack3DIcon',   'published' => 1, 'parent_id' => 100, 'level' => 1, 'ordering' => 7,  'permission_name' => 'QC_CONFIG.VIEW'],
            // ['id' => 106, 'menutype' => 2, 'title' => 'Test Schedules',      'alias' => 'quality-test-schedules',      'link' => 'quality/configuration/test-schedules',           'icon' => 'ClockIcon',            'published' => 1, 'parent_id' => 100, 'level' => 1, 'ordering' => 8,  'permission_name' => 'QC_CONFIG.VIEW'],
            ['id' => 107, 'menutype' => 2, 'title' => 'Samples',             'alias' => 'quality-samples',             'link' => 'quality/samples',                                 'icon' => 'ArchiveBoxIcon',       'published' => 1, 'parent_id' => 100, 'level' => 1, 'ordering' => 9,  'permission_name' => 'QC_SAMPLE.VIEW'],
            // ['id' => 111, 'menutype' => 2, 'title' => 'QC Reports',          'alias' => 'quality-reports',             'link' => 'quality/reports',                                 'icon' => 'ChartBarIcon',         'published' => 1, 'parent_id' => 100, 'level' => 1, 'ordering' => 10, 'permission_name' => 'QC_REPORT.VIEW'],

            // Sidebar: Membership (parent_id = 8)
            ['id' => 13, 'menutype' => 2, 'title' => 'User',             'alias' => 'Users',              'link' => 'membership/users',              'icon' => 'UsersIcon',                   'published' => 1, 'parent_id' => 8,  'level' => 1, 'ordering' => 1, 'permission_name' => 'USER.VIEW'],
            ['id' => 112, 'menutype' => 2, 'title' => 'Mobile App Permissions', 'alias' => 'mobile-app-permissions', 'link' => 'membership/mobile-app-permissions', 'icon' => 'DevicePhoneMobileIcon', 'published' => 1, 'parent_id' => 8, 'level' => 1, 'ordering' => 2, 'permission_name' => 'MOBILE_MODULE_PERMISSION.VIEW'],
            ['id' => 14, 'menutype' => 2, 'title' => 'Personnel',        'alias' => 'personnel',          'link' => 'membership/personnel',          'icon' => 'IdentificationIcon',          'published' => 1, 'parent_id' => 8,  'level' => 1, 'ordering' => 2, 'permission_name' => 'PERSONNEL.VIEW'],
            ['id' => 15, 'menutype' => 2, 'title' => 'Departments',      'alias' => 'departments',        'link' => 'membership/departments',        'icon' => 'FolderIcon',                  'published' => 1, 'parent_id' => 8,  'level' => 1, 'ordering' => 3, 'permission_name' => 'DEPARTMENT.VIEW'],
            ['id' => 16, 'menutype' => 2, 'title' => 'Designations',     'alias' => 'designations',       'link' => 'membership/designations',       'icon' => 'BriefcaseIcon',               'published' => 1, 'parent_id' => 8,  'level' => 1, 'ordering' => 4, 'permission_name' => 'DESIGNATION.VIEW'],
            ['id' => 17, 'menutype' => 2, 'title' => 'Shifts',           'alias' => 'shifts',             'link' => 'membership/shifts',             'icon' => 'ClockIcon',                   'published' => 1, 'parent_id' => 8,  'level' => 1, 'ordering' => 5, 'permission_name' => 'SHIFT.VIEW'],
            ['id' => 18, 'menutype' => 2, 'title' => 'Attendance',       'alias' => 'attendances',        'link' => 'membership/attendances',        'icon' => 'CalendarIcon',                'published' => 1, 'parent_id' => 8,  'level' => 1, 'ordering' => 6, 'permission_name' => 'ATTENDANCE.VIEW'],
            ['id' => 19, 'menutype' => 2, 'title' => 'Leave Board',      'alias' => 'leave-applications', 'link' => 'membership/leave-applications', 'icon' => 'ClipboardDocumentCheckIcon', 'published' => 1, 'parent_id' => 8,  'level' => 1, 'ordering' => 7, 'permission_name' => 'LEAVE_APPLICATION.VIEW'],
            ['id' => 20, 'menutype' => 2, 'title' => 'Payroll Board',    'alias' => 'payslips',           'link' => 'membership/payslips',           'icon' => 'BanknotesIcon',               'published' => 1, 'parent_id' => 8,  'level' => 1, 'ordering' => 8, 'permission_name' => 'PAYSLIP.VIEW'],

            // Sidebar: Master (parent_id = 2)
            ['id' => 21, 'menutype' => 2, 'title' => 'Roles',                'alias' => 'Roles',                'link' => 'settings/roles',             'icon' => 'ShieldCheckIcon',          'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 1,  'permission_name' => 'ROLE.VIEW'],
            ['id' => 22, 'menutype' => 2, 'title' => 'Permission',           'alias' => 'Permissions',          'link' => 'settings/permissions',       'icon' => 'KeyIcon',                  'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 2,  'permission_name' => 'PERMISSION.VIEW'],
            ['id' => 113, 'menutype' => 2, 'title' => 'Mobile Permission Catalog', 'alias' => 'mobile-permission-catalog', 'link' => 'settings/mobile-permissions', 'icon' => 'DevicePhoneMobileIcon', 'published' => 1, 'parent_id' => 2, 'level' => 1, 'ordering' => 3, 'permission_name' => 'MOBILE_PERMISSION.VIEW'],
            ['id' => 23, 'menutype' => 2, 'title' => 'Address Type',         'alias' => 'AddressTypes',         'link' => 'master/addresstypes',         'icon' => 'MapIcon',                  'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 3,  'permission_name' => 'ADDRESS_TYPE.VIEW'],
            ['id' => 24, 'menutype' => 2, 'title' => 'Bank Account Type',    'alias' => 'BankAccountTypes',     'link' => 'master/bankaccounttypes',    'icon' => 'CreditCardIcon',           'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 4,  'permission_name' => 'BANK_ACCOUNT_TYPE.VIEW'],
            ['id' => 25, 'menutype' => 2, 'title' => 'Contact Type',         'alias' => 'ContactTypes',         'link' => 'master/contacttypes',         'icon' => 'PhoneIcon',                 'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 5,  'permission_name' => 'CONTACT_TYPE.VIEW'],
            ['id' => 26, 'menutype' => 2, 'title' => 'Countries',            'alias' => 'Countries',            'link' => 'master/countries',            'icon' => 'GlobeAltIcon',             'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 6,  'permission_name' => 'COUNTRY.VIEW'],
            ['id' => 27, 'menutype' => 2, 'title' => 'Currencies',           'alias' => 'Currencies',           'link' => 'master/currencies',           'icon' => 'CurrencyDollarIcon',       'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 7,  'permission_name' => 'CURRENCY.VIEW'],
            ['id' => 28, 'menutype' => 2, 'title' => 'Entity Type',          'alias' => 'EntityTypes',          'link' => 'master/entitytypes',          'icon' => 'BuildingOfficeIcon',       'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 8,  'permission_name' => 'ENTITY_TYPE.VIEW'],
            ['id' => 29, 'menutype' => 2, 'title' => 'Invoice Status',       'alias' => 'InvoiceStatuses',      'link' => 'master/invoicestatuses',      'icon' => 'ReceiptPercentIcon',       'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 9,  'permission_name' => 'INVOICE_STATUS.VIEW'],
            ['id' => 30, 'menutype' => 2, 'title' => 'Plan',                 'alias' => 'Plans',                'link' => 'master/plans',                'icon' => 'ClipboardDocumentListIcon','published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 10, 'permission_name' => 'PLAN.VIEW'],
            ['id' => 31, 'menutype' => 2, 'title' => 'State Code',           'alias' => 'StateCodes',           'link' => 'master/statecodes',           'icon' => 'MapPinIcon',               'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 11, 'permission_name' => 'STATE_CODE.VIEW'],
            ['id' => 32, 'menutype' => 2, 'title' => 'Subscription Status',  'alias' => 'SubscriptionStatuses', 'link' => 'master/subscriptionstatuses','icon' => 'ArrowPathIcon',            'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 12, 'permission_name' => 'SUBSCRIPTION_STATUS.VIEW'],
            ['id' => 33, 'menutype' => 2, 'title' => 'Tax Configuration',    'alias' => 'taxes',                'link' => 'settings/taxes',              'icon' => 'ReceiptPercentIcon',       'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 13, 'permission_name' => 'TAX.VIEW'],
            ['id' => 34, 'menutype' => 2, 'title' => 'Menu Management',      'alias' => 'menus',                'link' => 'settings/menus',              'icon' => 'Bars3Icon',                'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 14, 'permission_name' => 'MENU.VIEW'],
            ['id' => 35, 'menutype' => 2, 'title' => 'Terms & Conditions',   'alias' => 'termsconditions',      'link' => 'settings/termsconditions',   'icon' => 'DocumentTextIcon',         'published' => 1, 'parent_id' => 11, 'level' => 1, 'ordering' => 7, 'permission_name' => 'TERMS_CONDITION.VIEW'],
            ['id' => 86, 'menutype' => 2, 'title' => 'Payment Method',      'alias' => 'paymentmethods',       'link' => 'master/paymentmethods',      'icon' => 'CreditCardIcon',           'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 16, 'permission_name' => 'PAYMENT_METHOD.VIEW'],
            ['id' => 87, 'menutype' => 2, 'title' => 'Leave Type',      'alias' => 'leavetypes',       'link' => 'master/leavetypes',      'icon' => 'CreditCardIcon',           'published' => 1, 'parent_id' => 2,  'level' => 1, 'ordering' => 16, 'permission_name' => 'LEAVE_TYPE.VIEW'],

            // Sidebar: Tenant (parent_id = 7)
            ['id' => 36, 'menutype' => 2, 'title' => 'Entities', 'alias' => 'Entities', 'link' => 'tenant/entities', 'icon' => 'BuildingOfficeIcon',     'published' => 1, 'parent_id' => 7, 'level' => 1, 'ordering' => 1, 'permission_name' => 'ENTITY.VIEW'],
            ['id' => 37, 'menutype' => 2, 'title' => 'Plant',    'alias' => 'plants',   'link' => 'tenant/plants',   'icon' => 'BuildingStorefrontIcon', 'published' => 1, 'parent_id' => 7, 'level' => 1, 'ordering' => 2, 'permission_name' => 'PLANT.VIEW'],

            // Sidebar: Fleet (parent_id = 4)
            ['id' => 38, 'menutype' => 2, 'title' => 'Daily Tracker',   'alias' => 'tracker',         'link' => 'fleet/machine-trackers', 'icon' => 'ClockIcon',            'published' => 1, 'parent_id' => 4,   'level' => 1, 'ordering' => 1,  'permission_name' => 'MACHINE_TRACKER.VIEW'],
            ['id' => 39, 'menutype' => 2, 'title' => 'Machine Fleet',   'alias' => 'machines',        'link' => 'fleet/machines',         'icon' => 'TruckIcon',            'published' => 1, 'parent_id' => 4,   'level' => 1, 'ordering' => 2,  'permission_name' => 'MACHINE.VIEW'],
            ['id' => 40, 'menutype' => 2, 'title' => 'Machine Type',    'alias' => 'machinetypes',    'link' => 'fleet/machinetypes',     'icon' => 'CogIcon',              'published' => 1, 'parent_id' => 4,   'level' => 1, 'ordering' => 3,  'permission_name' => 'MACHINE_TYPE.VIEW'],
            ['id' => 41, 'menutype' => 2, 'title' => 'Drivers',         'alias' => 'drivers',         'link' => 'fleet/drivers',          'icon' => 'IdentificationIcon',   'published' => 1, 'parent_id' => 4,   'level' => 1, 'ordering' => 4,  'permission_name' => 'DRIVER.VIEW'],
            ['id' => 42, 'menutype' => 2, 'title' => 'Fuel Logs',       'alias' => 'fuel-logs',       'link' => 'fleet/fuel-logs',        'icon' => 'SwatchIcon',           'published' => 1, 'parent_id' => 4,   'level' => 1, 'ordering' => 5,  'permission_name' => 'FUEL_LOG.VIEW'],
            ['id' => 43, 'menutype' => 2, 'title' => 'Machine Services','alias' => 'machine-services','link' => 'fleet/machine-services', 'icon' => 'WrenchScrewdriverIcon', 'published' => 1, 'parent_id' => 4,  'level' => 1, 'ordering' => 6,  'permission_name' => 'MACHINE_SERVICE.VIEW'],
            ['id' => 44, 'menutype' => 2, 'title' => 'Maintenance',      'alias' => 'maintenance',      'link' => 'fleet/maintenance-requests', 'icon' => 'WrenchIcon',           'published' => 1, 'parent_id' => 4,   'level' => 1, 'ordering' => 7,  'permission_name' => 'MAINTENANCE_REQUEST.VIEW'],

            // Sidebar: GPS Tracking (parent_id = 12)
            ['id' => 46, 'menutype' => 2, 'title' => 'GPS Devices',     'alias' => 'gps-devices',     'link' => 'fleet/gps-devices',      'icon' => 'SignalIcon',           'published' => 1, 'parent_id' => 12, 'level' => 1, 'ordering' => 1,  'permission_name' => 'GPS_DEVICE.VIEW'],
            ['id' => 47, 'menutype' => 2, 'title' => 'Geofences',       'alias' => 'geofences',       'link' => 'fleet/geofences',        'icon' => 'MapPinIcon',           'published' => 1, 'parent_id' => 12, 'level' => 1, 'ordering' => 2,  'permission_name' => 'GEOFENCE.VIEW'],
            ['id' => 48, 'menutype' => 2, 'title' => 'Live Tracking',   'alias' => 'gps-live',        'link' => 'fleet/gps/live',         'icon' => 'RssIcon',              'published' => 1, 'parent_id' => 12, 'level' => 1, 'ordering' => 3,  'permission_name' => 'GPS_DEVICE.VIEW'],
            ['id' => 49, 'menutype' => 2, 'title' => 'Playback',        'alias' => 'gps-playback',    'link' => 'fleet/gps/playback',     'icon' => 'PlayCircleIcon',       'published' => 1, 'parent_id' => 12, 'level' => 1, 'ordering' => 4,  'permission_name' => 'GPS_DEVICE.VIEW'],

            // Sidebar: Finance (parent_id = 9)
            ['id' => 50, 'menutype' => 2, 'title' => 'Chart of Account',    'alias' => 'Accounts',           'link' => 'finance/accounts',   'icon' => 'BriefcaseIcon',      'published' => 1, 'parent_id' => 9, 'level' => 1, 'ordering' => 1, 'permission_name' => 'ACCOUNT.VIEW'],
            ['id' => 51, 'menutype' => 2, 'title' => 'Account Types',       'alias' => 'accounttypes',       'link' => 'finance/accounttypes','icon' => 'ListBulletIcon',     'published' => 1, 'parent_id' => 9, 'level' => 1, 'ordering' => 2, 'permission_name' => 'ACCOUNT_TYPE.VIEW'],
            ['id' => 52, 'menutype' => 2, 'title' => 'Ledger',              'alias' => 'ledgers',            'link' => 'finance/ledgers',    'icon' => 'BookOpenIcon',       'published' => 1, 'parent_id' => 9, 'level' => 1, 'ordering' => 3, 'permission_name' => 'LEDGER.VIEW'],
            ['id' => 53, 'menutype' => 2, 'title' => 'Invoice',             'alias' => 'invoices',           'link' => 'finance/invoices',   'icon' => 'DocumentTextIcon',   'published' => 1, 'parent_id' => 9, 'level' => 1, 'ordering' => 4, 'permission_name' => 'INVOICE.VIEW'],
            ['id' => 75, 'menutype' => 2, 'title' => 'Billing',             'alias' => 'billings',           'link' => 'finance/billings',   'icon' => 'DocumentTextIcon',   'published' => 1, 'parent_id' => 9, 'level' => 1, 'ordering' => 5, 'permission_name' => 'BILLING.VIEW'],
            ['id' => 54, 'menutype' => 2, 'title' => 'Payment',             'alias' => 'payments',           'link' => 'finance/payments',   'icon' => 'DocumentChartBarIcon','published' => 1, 'parent_id' => 9, 'level' => 1, 'ordering' => 6, 'permission_name' => 'PAYMENT.VIEW'],
            ['id' => 55, 'menutype' => 2, 'title' => 'Expense',             'alias' => 'expenses',           'link' => 'finance/expenses',   'icon' => 'BanknotesIcon',      'published' => 1, 'parent_id' => 9, 'level' => 1, 'ordering' => 7, 'permission_name' => 'EXPENSE.VIEW'],
            ['id' => 56, 'menutype' => 2, 'title' => 'Journal Entry',       'alias' => 'journal-entries',    'link' => 'finance/journalentries', 'icon' => 'DocumentChartBarIcon','published' => 1, 'parent_id' => 9, 'level' => 1, 'ordering' => 8, 'permission_name' => 'JOURNAL_ENTRY.VIEW'],
            ['id' => 76, 'menutype' => 2, 'title' => 'Bank Reconciliation', 'alias' => 'reconciliation',     'link' => 'finance/reconciliation', 'icon' => 'BanknotesIcon', 'published' => 1, 'parent_id' => 9, 'level' => 1, 'ordering' => 9, 'permission_name' => 'LEDGER.VIEW'],
            ['id' => 88, 'menutype' => 2, 'title' => 'Customer Outstanding', 'alias' => 'customer-outstanding', 'link' => 'reports/report?type=customer_outstanding', 'icon' => 'DocumentChartBarIcon', 'published' => 1, 'parent_id' => 9, 'level' => 1, 'ordering' => 10, 'permission_name' => 'ACCOUNT.VIEW'],
            ['id' => 89, 'menutype' => 2, 'title' => 'Overall Report', 'alias' => 'overall-report', 'link' => 'reports/report?type=overall', 'icon' => 'PresentationChartLineIcon', 'published' => 1, 'parent_id' => 9, 'level' => 1, 'ordering' => 11, 'permission_name' => 'ACCOUNT.VIEW'],

            // Sidebar: Orders (parent_id = 3)
            ['id' => 57, 'menutype' => 2, 'title' => 'Quotation',       'alias' => 'quotations',    'link' => 'orders/quotations',      'icon' => 'DocumentChartBarIcon',     'published' => 1, 'parent_id' => 3, 'level' => 1, 'ordering' => 1, 'permission_name' => 'QUOTATION.VIEW'],
            ['id' => 79, 'menutype' => 2, 'title' => 'Customer PO',      'alias' => 'customerpos',   'link' => 'orders/customer-po',     'icon' => 'ShoppingBagIcon',          'published' => 1, 'parent_id' => 3, 'level' => 1, 'ordering' => 2, 'permission_name' => 'CUSTOMER_PO.VIEW'],
            ['id' => 59, 'menutype' => 2, 'title' => 'Sales Order',      'alias' => 'salesorders',    'link' => 'orders/salesorders',      'icon' => 'ClipboardDocumentCheckIcon','published' => 1, 'parent_id' => 3, 'level' => 1, 'ordering' => 3, 'permission_name' => 'SALES_ORDER.VIEW'],
            ['id' => 60, 'menutype' => 2, 'title' => 'Party Rate',      'alias' => 'partyrates',    'link' => 'orders/partyrates',      'icon' => 'CurrencyRupeeIcon',         'published' => 1, 'parent_id' => 3, 'level' => 1, 'ordering' => 4, 'permission_name' => 'PARTY_RATE.VIEW'],
            ['id' => 78, 'menutype' => 2, 'title' => 'Batching',        'alias' => 'Batching',      'link' => 'orders/batches',         'icon' => 'ClipboardDocumentListIcon', 'published' => 1, 'parent_id' => 3, 'level' => 1, 'ordering' => 5, 'permission_name' => 'BATCH.VIEW'], // ID updated from 61 to 78
            ['id' => 90, 'menutype' => 2, 'title' => 'Pump Rate',       'alias' => 'pumprates',     'link' => 'orders/pumprates',      'icon' => 'CurrencyRupeeIcon',         'published' => 1, 'parent_id' => 3, 'level' => 1, 'ordering' => 6, 'permission_name' => 'PUMP_RATE.VIEW'],
            ['id' => 95, 'menutype' => 2, 'title' => 'Pump Schedules', 'alias' => 'order-pump-deployments', 'link' => 'production/pump-schedules', 'icon' => 'WrenchScrewdriverIcon', 'published' => 1, 'parent_id' => 3, 'level' => 1, 'ordering' => 7, 'permission_name' => 'PUMP_DEPLOYMENT.VIEW'],
            ['id' => 96, 'menutype' => 2, 'title' => 'Batching Schedules', 'alias' => 'order-batch-schedules', 'link' => 'production/batching-schedules', 'icon' => 'CalendarIcon', 'published' => 1, 'parent_id' => 3, 'level' => 1, 'ordering' => 8, 'permission_name' => 'BATCHING_SCHEDULE.VIEW'],

            // Sidebar: Batching & Production (parent_id = 6)
            ['id' => 91, 'menutype' => 2, 'title' => 'Batching Orders',      'alias' => 'batch-orders',        'link' => 'orders/batches',               'icon' => 'ClipboardDocumentListIcon', 'published' => 1, 'parent_id' => 6, 'level' => 1, 'ordering' => 1, 'permission_name' => 'BATCH.VIEW'],
            ['id' => 92, 'menutype' => 2, 'title' => 'Batching Schedules',   'alias' => 'batching-schedules',  'link' => 'production/batching-schedules','icon' => 'CalendarIcon',              'published' => 1, 'parent_id' => 6, 'level' => 1, 'ordering' => 2, 'permission_name' => 'BATCHING_SCHEDULE.VIEW'],
            ['id' => 93, 'menutype' => 2, 'title' => 'Pump Schedules','alias' => 'pump-deployments',   'link' => 'production/pump-schedules',  'icon' => 'WrenchScrewdriverIcon',     'published' => 1, 'parent_id' => 6, 'level' => 1, 'ordering' => 3, 'permission_name' => 'PUMP_DEPLOYMENT.VIEW'],

            // Sidebar: Fleet additional (parent_id = 4)
            ['id' => 94, 'menutype' => 2, 'title' => 'Pump Schedules','alias' => 'fleet-pump-deployments','link' => 'production/pump-schedules',  'icon' => 'WrenchScrewdriverIcon',     'published' => 1, 'parent_id' => 4, 'level' => 1, 'ordering' => 8, 'permission_name' => 'PUMP_DEPLOYMENT.VIEW'],

            // Sidebar: Inventory (parent_id = 5)
            ['id' => 62, 'menutype' => 2, 'title' => 'Product',         'alias' => 'products',         'link' => 'inventory/products',       'icon' => 'ArchiveBoxIcon',    'published' => 1, 'parent_id' => 5, 'level' => 1, 'ordering' => 1, 'permission_name' => 'PRODUCT.VIEW'],
                        ['id' => 58, 'menutype' => 2, 'title' => 'Purchase Orders', 'alias' => 'purchaseorder', 'link' => 'inventory/purchaseorder','icon' => 'ClipboardDocumentCheckIcon','published' => 1, 'parent_id' => 5, 'level' => 1, 'ordering' => 2, 'permission_name' => 'PURCHASE_ORDER.VIEW'],
            ['id' => 85, 'menutype' => 2, 'title' => 'Purchase Bills',  'alias' => 'purchasebills',  'link' => 'finance/purchase-bills',    'icon' => 'DocumentTextIcon',           'published' => 1, 'parent_id' => 5, 'level' => 1, 'ordering' => 3, 'permission_name' => 'PURCHASE_BILL.VIEW'],

            ['id' => 63, 'menutype' => 2, 'title' => 'Inward',          'alias' => 'inward',           'link' => 'inventory/inwards',        'icon' => 'CogIcon',           'published' => 1, 'parent_id' => 5, 'level' => 1, 'ordering' => 2, 'permission_name' => 'INWARD.VIEW'],
            ['id' => 64, 'menutype' => 2, 'title' => 'Unit',            'alias' => 'productunits',     'link' => 'master/productunits',      'icon' => 'ScaleIcon',         'published' => 1, 'parent_id' => 5, 'level' => 1, 'ordering' => 3, 'permission_name' => 'PRODUCT_UNIT.VIEW'],
            ['id' => 65, 'menutype' => 2, 'title' => 'Mix Design',      'alias' => 'mixdesigns',       'link' => 'inventory/mixdesigns',     'icon' => 'BeakerIcon',        'published' => 1, 'parent_id' => 5, 'level' => 1, 'ordering' => 4, 'permission_name' => 'MIX_DESIGN.VIEW'],
            ['id' => 66, 'menutype' => 2, 'title' => 'Concrete Grade',  'alias' => 'concretegrades',   'link' => 'inventory/concretegrades', 'icon' => 'Square3Stack3DIcon', 'published' => 1, 'parent_id' => 5, 'level' => 1, 'ordering' => 5, 'permission_name' => 'CONCRETE_GRADE.VIEW'],
            ['id' => 67, 'menutype' => 2, 'title' => 'Categories',      'alias' => 'productcategories','link' => 'settings/productcategories','icon' => 'TagIcon',         'published' => 1, 'parent_id' => 5, 'level' => 1, 'ordering' => 6, 'permission_name' => 'PRODUCT_CATEGORY.VIEW'],
            ['id' => 68, 'menutype' => 2, 'title' => 'Concrete Quality Tests', 'alias' => 'concretequalitytests','link' => 'inventory/concrete-quality-tests','icon' => 'BeakerIcon', 'published' => 1, 'parent_id' => 5, 'level' => 1, 'ordering' => 7, 'permission_name' => 'CONCRETE_QUALITY_TEST.VIEW'],
            ['id' => 45, 'menutype' => 2, 'title' => 'Stock Exhausts',   'alias' => 'stock-exhausts',   'link' => 'inventory/stock-exhausts',   'icon' => 'ArrowTrendingDownIcon', 'published' => 1, 'parent_id' => 5,   'level' => 1, 'ordering' => 8,  'permission_name' => 'STOCK_EXHAUST.VIEW'],
            ['id' => 77, 'menutype' => 2, 'title' => 'Stocks',          'alias' => 'stocks',           'link' => 'inventory/stocks',           'icon' => 'CubeTransparentIcon', 'published' => 1, 'parent_id' => 5,   'level' => 1, 'ordering' => 9,  'permission_name' => 'STOCK.VIEW'],

            // Sidebar: Settings (parent_id = 11)
            ['id' => 69, 'menutype' => 2, 'title' => 'Patrons',          'alias' => 'PatronsList',    'link' => 'settings/patrons',      'icon' => 'UserGroupIcon',    'published' => 1, 'parent_id' => 11, 'level' => 1, 'ordering' => 1, 'permission_name' => 'PATRON.VIEW'],
            ['id' => 70, 'menutype' => 2, 'title' => 'Site',             'alias' => 'sites',          'link' => 'settings/sites',        'icon' => 'MapPinIcon',       'published' => 1, 'parent_id' => 11, 'level' => 1, 'ordering' => 2, 'permission_name' => 'SITE.VIEW'],
            ['id' => 71, 'menutype' => 2, 'title' => 'Print Templates',  'alias' => 'templates',      'link' => 'settings/templates',    'icon' => 'SwatchIcon',       'published' => 1, 'parent_id' => 11, 'level' => 1, 'ordering' => 3, 'permission_name' => 'SETTING.VIEW'],
            ['id' => 72, 'menutype' => 2, 'title' => 'Default Accounts', 'alias' => 'defaultaccounts','link' => 'settings/default-accounts','icon' => 'PaintBrushIcon', 'published' => 1, 'parent_id' => 11, 'level' => 1, 'ordering' => 4, 'permission_name' => 'SETTING.VIEW'],
            ['id' => 73, 'menutype' => 2, 'title' => 'Custom Settings',  'alias' => 'customsetting',  'link' => 'settings/customsetting',   'icon' => 'VariableIcon',   'published' => 1, 'parent_id' => 11, 'level' => 1, 'ordering' => 5, 'permission_name' => 'SETTING.VIEW'],
            ['id' => 74, 'menutype' => 2, 'title' => 'Knowledge Base',   'alias' => 'knowledge',      'link' => 'settings/knowledge',       'icon' => 'BookOpenIcon',   'published' => 1, 'parent_id' => 11, 'level' => 1, 'ordering' => 6, 'permission_name' => 'SETTING.VIEW'],
        ];

        foreach ($menus as $menu) {
            Menu::updateOrCreate(
                ['id' => $menu['id']],
                $menu
            );
        }
        Menu::updateOrCreate(['alias' => 'opening-balances'], [
            'menutype' => 2, 'title' => 'Opening Balances', 'link' => 'finance/opening-balances',
            'icon' => 'DocumentChartBarIcon', 'published' => 1, 'parent_id' => 9,
            'level' => 1, 'ordering' => 9, 'permission_name' => 'OPENING_BALANCE.VIEW',
        ]);
        foreach (['sales' => 'Sales Register', 'purchase' => 'Purchase Register'] as $kind => $title) {
            Menu::updateOrCreate(['alias' => $kind.'-register-report'], [
                'menutype' => 2, 'title' => $title, 'link' => 'reports/report?type='.$kind.'_register',
                'icon' => 'DocumentChartBarIcon', 'published' => 1, 'parent_id' => 10,
                'level' => 1, 'ordering' => $kind === 'sales' ? 1 : 2, 'permission_name' => 'REPORT.VIEW',
            ]);
        }
        Menu::updateOrCreate(['alias' => 'detailed-sales-register-report'], [
            'menutype' => 2, 'title' => 'Detailed Sales Register',
            'link' => 'reports/report?type=sales_register&register_view=detail',
            'icon' => 'DocumentChartBarIcon', 'published' => 1, 'parent_id' => 10,
            'level' => 1, 'ordering' => 3, 'permission_name' => 'REPORT.VIEW',
        ]);
        \App\Services\Reports\InstallReportPermissions::syncMenus();
        $this->call(DiscountModuleSeeder::class);
        \App\Services\InstallNoteModule::run();
        \App\Services\InstallCrmModule::run();
        \App\Services\InstallNotificationMenus::run();
        \App\Services\QC\InstallHardenedQcAccess::installMenus();
    }
}
