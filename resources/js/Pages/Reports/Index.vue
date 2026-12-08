<script setup>
import { APP_LOCALE } from '@/Utils/locale';
import { entityLocaleDateTime, entityCalendarDate } from '@/Utils/entityDateTime';
import AppLayout from '@/Layouts/AppLayout.vue';
import { ref, computed, watch, onMounted, nextTick } from 'vue';
import { useForm, router, Link } from '@inertiajs/vue3';
import axios from 'axios';
import Swal from 'sweetalert2';
import BaseButton from '@/Components/Base/BaseButton.vue';
import BaseSelect from '@/Components/Base/BaseSelect.vue';
import BaseDatePicker from '@/Components/Base/BaseDatePicker.vue';
import ReportScheduleModal from './components/ReportScheduleModal.vue';
import Dialog from 'primevue/dialog';

// Import child report components
import StandardLedgerReport from './components/StandardLedgerReport.vue';
import SalesRegisterReport from './components/SalesRegisterReport.vue';
import PurchaseRegisterReport from './components/PurchaseRegisterReport.vue';
import SiloStockValuationReport from './components/SiloStockValuationReport.vue';
import InventoryStockReport from './components/InventoryStockReport.vue';
import InventoryInwardReport from './components/InventoryInwardReport.vue';
import StockOutReport from './components/StockOutReport.vue';
import ProductionBatchReport from './components/ProductionBatchReport.vue';
import FuelLogReport from './components/FuelLogReport.vue';
import BatchingScheduleReport from './components/BatchingScheduleReport.vue';
import PumpBoomDeploymentReport from './components/PumpBoomDeploymentReport.vue';
import MachinesListReport from './components/MachinesListReport.vue';
import MachineTrackerReport from './components/MachineTrackerReport.vue';
import MachineSummaryReport from './components/MachineSummaryReport.vue';
import VehiclePLReport from './components/VehiclePLReport.vue';
import AttendanceReport from './components/AttendanceReport.vue';
import PayrollPersonnelReport from './components/PayrollPersonnelReport.vue';
import PurchaseReport from './components/PurchaseReport.vue';
import SalesReport from './components/SalesReport.vue';
import CustomerReceiptPaymentReport from './components/CustomerReceiptPaymentReport.vue';
import CreditDebitNoteRegister from './components/CreditDebitNoteRegister.vue';
import ProductConsolidatedReport from './components/ProductConsolidatedReport.vue';
import CustomerConsolidatedReport from './components/CustomerConsolidatedReport.vue';
import TruckConsolidatedReport from './components/TruckConsolidatedReport.vue';
import SiteConsolidatedReport from './components/SiteConsolidatedReport.vue';
import PaymentModeConsolidatedReport from './components/PaymentModeConsolidatedReport.vue';
import SalesExecutiveReport from './components/SalesExecutiveReport.vue';
import DriverReport from './components/DriverReport.vue';
import CancelledDispatchReport from './components/CancelledDispatchReport.vue';
import Gstr1Report from './components/Gstr1Report.vue';
import Gstr3bReport from './components/Gstr3bReport.vue';
import TdsCertificateReport from './components/TdsCertificateReport.vue';
import EsiPfChallanReport from './components/EsiPfChallanReport.vue';
import VoucherReport from './components/VoucherReport.vue';
import QualityTestingReport from './components/QualityTestingReport.vue';
import ExpenseReport from './components/ExpenseReport.vue';
import CustomerOutstandingReport from './components/CustomerOutstandingReport.vue';
import InvoiceWiseAgingReport from './components/InvoiceWiseAgingReport.vue';
import PatronCreditLimitReport from './components/PatronCreditLimitReport.vue';
import OverallReport from './components/OverallReport.vue';
import BulkDocumentReport from './components/BulkDocumentReport.vue';
import DeletedReport from './components/DeletedReport.vue';

import {
    ChartBarIcon,
    MagnifyingGlassIcon,
    ChevronRightIcon,
    XMarkIcon,
    DocumentTextIcon,
    UserGroupIcon,
    ArrowPathIcon,
    ArrowDownTrayIcon,
    BanknotesIcon,
    CubeIcon,
    Cog6ToothIcon,
    TruckIcon,
    UsersIcon,
    InboxIcon,
    AdjustmentsHorizontalIcon,
    ChevronUpIcon,
    ChevronDownIcon,
    ArrowTopRightOnSquareIcon,
    DocumentDuplicateIcon,
    BookOpenIcon,
    ShoppingCartIcon,
    ReceiptPercentIcon,
    ArchiveBoxIcon,
    ArrowDownOnSquareIcon,
    ArrowUpOnSquareIcon,
    MapPinIcon,
    CalendarDaysIcon,
    WrenchScrewdriverIcon,
    CalculatorIcon,
    TrashIcon,
    ArrowUturnLeftIcon,
    IdentificationIcon,
    CreditCardIcon,
    PresentationChartLineIcon,
    ClipboardDocumentCheckIcon,
    CurrencyRupeeIcon,
    ClipboardDocumentListIcon,
    BuildingOfficeIcon,
    ClockIcon
} from '@heroicons/vue/24/outline';

const props = defineProps({
    ledgers: Array,
    patrons: Array,
    machines: Array,
    inwardProducts: { type: Array, default: () => [] },
    sites: Array,
    pumps: Array,
    drivers: Array,
    salesExecutives: Array,
    employees: Array,
    expenseEmployees: { type: Array, default: () => [] },
    expenseCategories: { type: Array, default: () => [] },
    payrollPeriods: Array,
    concreteGrades: Array,
    mixDesigns: Array,
    filters: Object,
    reportPermissions: { type: Object, default: () => ({}) },
});

const getModuleIcon = (id) => {
    switch (id) {
        case 'accounting': return BanknotesIcon;
        case 'inventory': return CubeIcon;
        case 'production': return Cog6ToothIcon;
        case 'machines': return TruckIcon;
        case 'payroll': return UsersIcon;
        case 'compliance': return DocumentTextIcon;
        default: return DocumentTextIcon;
    }
};

const reportIcons = {
    sales_register: DocumentTextIcon,
    detailed_sales_register: ClipboardDocumentListIcon,
    purchase_register: ShoppingCartIcon,
    deleted_report: TrashIcon,
    bulk_documents: DocumentDuplicateIcon,
    ledger: BookOpenIcon,
    customer_outstanding: ClockIcon,
    invoice_wise_aging: ClockIcon,
    patron_credit_limit: BanknotesIcon,
    patron: UserGroupIcon,
    expense: BanknotesIcon,
    payment: ArrowUpOnSquareIcon,
    receipt: ArrowDownOnSquareIcon,
    inventory_stock: ArchiveBoxIcon,
    inventory_inward: InboxIcon,
    stock_out: ArrowTopRightOnSquareIcon,
    purchase: ShoppingCartIcon,
    silo_stock_valuation: CalculatorIcon,
    overall: ChartBarIcon,
    sales: TruckIcon,
    customer_receipt_payment: CreditCardIcon,
    credit_debit_note_register: DocumentTextIcon,
    product_consolidated: CubeIcon,
    customer_consolidated: UserGroupIcon,
    truck_consolidated: TruckIcon,
    site_consolidated: MapPinIcon,
    payment_mode_consolidated: CreditCardIcon,
    sales_executive: PresentationChartLineIcon,
    driver: IdentificationIcon,
    cancelled_dispatch: ArrowUturnLeftIcon,
    batching_schedule: CalendarDaysIcon,
    pump_boom_deployment: WrenchScrewdriverIcon,
    production_batch: Cog6ToothIcon,
    machines_list: TruckIcon,
    fuel_log: ClipboardDocumentListIcon,
    machine_tracker: ClipboardDocumentListIcon,
    machine_summary: ChartBarIcon,
    vehicle_pl: CurrencyRupeeIcon,
    attendance: CalendarDaysIcon,
    payroll_personnel: UsersIcon,
    gstr1: ReceiptPercentIcon,
    gstr3b: CalculatorIcon,
    tds_certificate: ClipboardDocumentCheckIcon,
    esi_pf_challan: BuildingOfficeIcon,
};
const getReportIcon = id => reportIcons[id] || DocumentTextIcon;

// SAP Fiori Module Config
const reportCatalog = [
    {
        id: 'accounting',
        name: 'Accounting & Finance',
        reports: [
            { id: 'sales_register', name: 'Sales Register', description: 'Invoice summary and item details with GST rates, totals and exports' },
            { id: 'purchase_register', name: 'Purchase Register', description: 'Supplier bill summary and item details with GST rates, totals and exports' },
            { id: 'credit_debit_note_register', name: 'Credit Note & Debit Note Register', description: 'Credit and debit notes with partner, original invoice or bill, tax and amount totals' },
            { id: 'deleted_report', name: 'Deleted Report', description: 'Audit trail of deleted invoices, bills, payments, receipts, batches, dispatches, expenses, e-way bills, journal entries, and discounts' },
            { id: 'bulk_documents', name: 'Bulk Invoice / Bill Export', description: 'Filter invoices and bills and download one combined PDF, one document per page' },
            { id: 'ledger', name: 'General Ledger', description: 'Account balances, running ledgers and transaction history' },
            { id: 'customer_outstanding', name: 'Customer Outstanding Report', description: 'Customer receivables, billed vs received, outstanding balance and aging analysis' },
            { id: 'invoice_wise_aging', name: 'Invoice-wise Aging Report', description: 'Open invoices and days overdue for a selected patron as of a date' },
            { id: 'patron_credit_limit', name: 'Patron Credit Limit Report', description: 'Credit limit, used credit and available credit by patron' },
            { id: 'patron', name: 'Patron Statement', description: 'Partner transactions, invoice status and balances' },
            { id: 'expense', name: 'Expense Report', description: 'Expense register with category totals, payment ledger, payee, made by and accounting status' },
            { id: 'payment', name: 'Payment Log', description: 'Cash outflow logs, paid vouchers and reference numbers' },
            { id: 'receipt', name: 'Receipt Log', description: 'Cash inflow logs, receipt vouchers and reference numbers' },
        ]
    },
    {
        id: 'inventory',
        name: 'Inventory Management',
        reports: [
            { id: 'inventory_stock', name: 'Stock Status List', description: 'Product stock levels, opening balances and current status' },
            { id: 'inventory_inward', name: 'Purchase Inward Receipts', description: 'Inward histories, truck weights and purchase records' },
            { id: 'stock_out', name: 'Stock Out Report', description: 'Issued stock by product, recipient, vehicle and issue date' },
            { id: 'purchase', name: 'Purchase & Bills Summary', description: 'PO breakdown, product cost logs and vendor bills' },
            // { id: 'purchase_register', name: 'Purchase Register Report', description: 'Itemized purchase bills with supplier GST, rate, and values' },
            // { id: 'silo_stock_valuation', name: 'Silo Stock Valuation', description: 'FIFO / Weighted Average cost valuation for consumed aggregate stock' },
        ]
    },
    {
        id: 'production',
        name: 'Production & Dispatch',
        reports: [
            { id: 'overall', name: 'Overall Daily Report', description: 'Complete day book: production, dispatch, pump, invoices, billing, e-invoice, e-way bill, collections & taxes' },
            { id: 'sales', name: 'Sales & Dispatches', description: 'Invoice listings, dispatch volumes and concrete grades' },
            { id: 'customer_receipt_payment', name: 'Customer Receipt/Payment Amount', description: 'Customer-wise completed receipts, payments, net collections and voucher details' },
            { id: 'product_consolidated', name: 'Product Consolidated Report', description: 'Mix design & concrete grade wise dispatches with batch size, weights, and revenue' },
            { id: 'customer_consolidated', name: 'Customer Report', description: 'Customer wise dispatches consolidated with batch size, weights, and billing totals' },
            { id: 'truck_consolidated', name: 'Truck Consolidated Report', description: 'Transit mixer & vehicle wise dispatches with batch size, weights, and trip counts' },
            { id: 'site_consolidated', name: 'Unload Site Consolidated Report', description: 'Delivery & unloading site destination wise consolidated dispatches' },
            { id: 'payment_mode_consolidated', name: 'Payment Mode Consolidated Report', description: 'Settlement terms & payment mode wise consolidated volumes' },
            { id: 'sales_executive', name: 'Sales Executive Report', description: 'Sales executive wise consolidated dispatches, volumes, trip counts, and revenue performance' },
            { id: 'driver', name: 'Driver Report', description: 'Driver wise vehicle trips, delivered volume, batch sizes, and truck weights' },
            { id: 'cancelled_dispatch', name: 'Cancelled Dispatch Report', description: 'Log of cancelled dispatches, batches, reversed orders, and 50+ word notes' },
            // { id: 'sales_register', name: 'Sales Register Report', description: 'Itemized sales invoices with GST breakdown, rate, and taxable values' },
            { id: 'batching_schedule', name: 'Batching Schedule Report', description: 'Schedule slots, unloading times and volumes filtered by unloading site, truck and pump' },
            { id: 'pump_boom_deployment', name: 'Pump & Boom Deployment Report', description: 'Pump deployment schedules, setup and pour times, durations and delays' },
            { id: 'quality_testing', name: 'Quality Testing Report', description: 'Test counts by age: 7, 15, 28 days and other ages, with completion and result totals' },
            { id: 'production_batch', name: 'Batch Production Sheet', description: 'Batch mix designs, target vs actual aggregate loads' },
        ]
    },
    {
        id: 'machines',
        name: 'Fleet & Machinery',
        reports: [
            { id: 'machines_list', name: 'Machine Fleet Inventory', description: 'Active fleet list, mixer capacities and vehicle specs' },
            { id: 'fuel_log', name: 'Fuel Log Report', description: 'Refueling entries by machine and driver, with fuel quantities, costs and bill numbers' },
            { id: 'machine_tracker', name: 'Machine Tracker Log Sheet', description: 'Daily machine runtime, odometer, hourmeter, EB units, fuel logs, and costs' },
            { id: 'driver', name: 'Driver Trip Report', description: 'Driver transit mixer trips, volume, and vehicle weights' },
            { id: 'machine_summary', name: 'Machine Summary Report', description: 'Overview of fleet metrics: registration, trips, qty, weight, revenue, expenses, and document expiry warnings' },
            { id: 'vehicle_pl', name: 'Vehicle Wise Profit & Loss', description: 'Vehicle financial breakdown: revenue, trip costs, fuel/maintenance, total costs, net profit, and profit margin %' },
        ]
    },
    {
        id: 'payroll',
        name: 'Payroll & Personnel',
        reports: [
            { id: 'attendance', name: 'Attendance Report', description: 'Daily attendance and consolidated employee totals for recorded days and hours' },
            { id: 'payroll_personnel', name: 'Personnel Directory', description: 'Employee master data, contact details and designations' },
            { id: 'sales_executive', name: 'Sales Executive Report', description: 'Sales executive performance, volume, and billing totals' },
            { id: 'driver', name: 'Driver Trip Report', description: 'Driver trip logs, vehicle dispatches, and delivered quantities' },
        ]   
    },
    // {
    //     id: 'compliance',
    //     name: 'Taxation & Compliance',
    //     reports: [
    //         { id: 'gstr1', name: 'GSTR-1 Report', description: 'B2B, B2C, CDNR, and EXP invoice breakups for GST returns' },
    //         { id: 'gstr3b', name: 'GSTR-3B Return Summary', description: 'Table 3.1 outward supplies and Table 4 eligible ITC summary' },
    //         { id: 'tds_certificate', name: 'TDS Certificate Generation', description: 'TDS details and deduction summary for a given patron' },
    //         { id: 'esi_pf_challan', name: 'ESI/PF Challan Generation', description: 'Monthly Employee State Insurance and Provident Fund statutory challan calculations' }
    //     ]
    // }
];

const hasReportPermission = (type, action = 'view', view = 'summary') => {
    const id = type === 'sales_register' && view === 'detail' ? 'detailed_sales_register' : (type === 'deleted' ? 'deleted_report' : type);
    return props.reportPermissions[id]?.[action] === true;
};
const modules = computed(() => reportCatalog.map(module => ({
    ...module,
    reports: module.reports.filter(report => hasReportPermission(report.id)
        || (report.id === 'sales_register' && hasReportPermission(report.id, 'view', 'detail'))),
})).filter(module => module.reports.length));

// Determine initial report type and module from props or URL
const getInitialSelection = () => {
    const urlParams = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : null;
    const requestedType = props.filters?.type || (urlParams ? urlParams.get('type') : null);
    const initialType = requestedType === 'deleted' ? 'deleted_report' : (requestedType || modules.value[0]?.reports[0]?.id);
    const initialModule = props.filters?.module || (urlParams ? urlParams.get('module') : null);

    let resolvedModule = initialModule;
    if (!modules.value.some(m => m.id === resolvedModule && m.reports.some(r => r.id === initialType))) {
        const foundMod = modules.value.find(m => m.reports.some(r => r.id === initialType));
        if (foundMod) resolvedModule = foundMod.id;
    }

    return {
        module: resolvedModule || 'accounting',
        type: initialType,
        registerView: props.filters?.register_view || urlParams?.get('register_view')
    };
};

const initialSelection = getInitialSelection();
const selectedModuleId = ref(initialSelection.module);
const reportType = ref(initialSelection.type);
const selectedId = ref(null);
const patronId = ref(null);
const outstandingGroup = ref('customer');
const viewingStatement = ref(false);
const outstandingGroups = [
    { label: 'Customer-wise', value: 'customer' }, { label: 'Vendor-wise', value: 'vendor' },
    { label: 'Invoice-wise', value: 'invoice' }, { label: 'Bill-wise', value: 'bill' },
];
const outstandingGroupParam = computed(() => reportType.value === 'customer_outstanding' && !viewingStatement.value
    ? outstandingGroup.value : undefined);
const truckId = ref(null);
const productId = ref(null);
const siteId = ref(null);
const pumpVehicleId = ref(null);
const driverId = ref(null);
const salesExecutiveId = ref(null);
const selectedEmployeeId = ref(null);
const expenseCategoryId = ref(null);
const qcCategory = ref(null);
const attendanceView = ref('daily');
const attendanceViewOptions = [{ label: 'Daily detail', value: 'daily' }, { label: 'Consolidated by employee', value: 'consolidated' }];
const attendanceStatus = ref(null);
const attendanceStatusOptions = ['present', 'absent', 'half_day', 'leave', 'holiday', 'weekoff', 'on_duty'].map(value => ({ value, label: value.replaceAll('_', ' ').replace(/\b\w/g, letter => letter.toUpperCase()) }));
const selectedMonth = ref(null);
const mixDesignId = ref(null);
const startDate = ref(props.filters.start_date);
const endDate = ref(props.filters.end_date);

const isFiltersCollapsed = ref(false);
const loading = ref(false);
const reportData = ref(null);
const needsPatron = computed(() => reportType.value === 'invoice_wise_aging' && !patronId.value);
const canExecuteReport = computed(() => !needsPatron.value && (reportType.value !== 'ledger' || !!(selectedId.value || patronId.value)));

const defaultRegisterView = (type) => type === 'sales_register' && !hasReportPermission(type, 'view', 'detail') ? 'summary' : 'detail';
const registerView = ref(['summary', 'detail'].includes(initialSelection.registerView)
    && hasReportPermission(reportType.value, 'view', initialSelection.registerView)
    ? initialSelection.registerView : defaultRegisterView(reportType.value));
const canExportReport = computed(() => !needsPatron.value && hasReportPermission(reportType.value, 'export', registerView.value));
const canShareReport = computed(() => !needsPatron.value && hasReportPermission(reportType.value, 'share', registerView.value));
const canScheduleReport = computed(() => !needsPatron.value && hasReportPermission(reportType.value, 'schedule', registerView.value));
const registerExcelFormat = ref('standard');
const registerExcelFormatOptions = computed(() => [
    { label: 'Standard register', value: 'standard' },
    ...(reportType.value === 'purchase_register' || hasReportPermission('sales_register', 'export', 'detail')
        ? [{ label: 'Address & GST (item wise)', value: 'address_gst' }] : []),
]);
watch([reportType, registerView], () => { registerExcelFormat.value = 'standard'; });
const registerStatus = ref('active');
const registerViewOptions = computed(() => [
    { label: reportType.value === 'sales_register' ? 'Detailed (product, GST and dispatch)' : 'Detailed (item wise)', value: 'detail' },
    { label: 'Summary (invoice / bill)', value: 'summary' },
].filter(option => reportType.value !== 'sales_register' || hasReportPermission('sales_register', 'view', option.value)));
const registerStatusOptions = [{ label: 'Active documents', value: 'active' }, { label: 'All documents', value: 'all' }, { label: 'Cancelled only', value: 'cancelled' }];
const gstType = ref(null);
const paymentStatus = ref(null);
const currentPage = ref(1);

const stockView = ref(props.filters.stock_view === 'current' ? 'current' : 'movement');
const valuationMethod = ref('FIFO');
const valuationMethodOptions = [
    { label: 'FIFO (First-In, First-Out)', value: 'FIFO' },
    { label: 'Weighted Average', value: 'AVERAGE' }
];

const ledgerVoucherFilter = ref('ALL');
const ledgerVoucherFilterOptions = [
    { label: '-- All Vouchers --', value: 'ALL' },
    { label: 'Payments & Receipts', value: 'PAYMENT_RECEIPT' },
    { label: 'Payments Only', value: 'PAYMENT' },
    { label: 'Receipts Only', value: 'RECEIPT' },
    { label: 'Sales Invoices Only', value: 'INVOICE' },
    { label: 'Purchase Bills Only', value: 'BILL' },
];

const getReportComponent = (type) => {
    switch (type) {
        case 'sales_register': return SalesRegisterReport;
        case 'purchase_register': return PurchaseRegisterReport;
        case 'silo_stock_valuation': return SiloStockValuationReport;
        case 'inventory_stock': return InventoryStockReport;
        case 'inventory_inward': return InventoryInwardReport;
        case 'stock_out': return StockOutReport;
        case 'production_batch': return ProductionBatchReport;
        case 'batching_schedule': return BatchingScheduleReport;
        case 'pump_boom_deployment': return PumpBoomDeploymentReport;
        case 'machines_list': return MachinesListReport;
        case 'fuel_log': return FuelLogReport;
        case 'machine_tracker': return MachineTrackerReport;
        case 'machine_summary': return MachineSummaryReport;
        case 'vehicle_pl': return VehiclePLReport;
        case 'attendance': return AttendanceReport;
        case 'payroll_personnel': return PayrollPersonnelReport;
        case 'purchase': return PurchaseReport;
        case 'sales': return SalesReport;
        case 'customer_receipt_payment': return CustomerReceiptPaymentReport;
        case 'credit_debit_note_register': return CreditDebitNoteRegister;
        case 'product_consolidated': return ProductConsolidatedReport;
        case 'customer_consolidated': return CustomerConsolidatedReport;
        case 'customer_outstanding': return reportData.value?.outstanding_group ? InvoiceWiseAgingReport : CustomerOutstandingReport;
        case 'invoice_wise_aging': return InvoiceWiseAgingReport;
        case 'patron_credit_limit': return PatronCreditLimitReport;
        case 'overall': return OverallReport;
        case 'truck_consolidated': return TruckConsolidatedReport;
        case 'site_consolidated': return SiteConsolidatedReport;
        case 'payment_mode_consolidated': return PaymentModeConsolidatedReport;
        case 'sales_executive': return SalesExecutiveReport;
        case 'driver': return DriverReport;
        case 'cancelled_dispatch': return CancelledDispatchReport;
        case 'gstr1': return Gstr1Report;
        case 'gstr3b': return Gstr3bReport;
        case 'tds_certificate': return TdsCertificateReport;
        case 'esi_pf_challan': return EsiPfChallanReport;
        case 'deleted':
        case 'deleted_report': return DeletedReport;
        case 'payment':
        case 'receipt': return VoucherReport;
        case 'expense': return ExpenseReport;
        case 'quality_testing': return QualityTestingReport;
        default: return StandardLedgerReport;
    }
};

const handlePageChange = (newPage) => {
    currentPage.value = newPage;
    generateReport({ pagination: true });
};

const returnReportContext = ref(null);
const isNavigatingToStatement = ref(false);

const handleViewStatement = (id) => {
    if (!id || !hasReportPermission('customer_outstanding')) return;
    returnReportContext.value = {
        moduleId: selectedModuleId.value,
        reportType: reportType.value,
        patronId: patronId.value,
    };
    isNavigatingToStatement.value = true;
    selectedModuleId.value = 'accounting';
    reportType.value = 'customer_outstanding';
    viewingStatement.value = true;
    patronId.value = id;
    currentPage.value = 1;
    invalidateReport();
    nextTick(() => {
        isNavigatingToStatement.value = false;
    });
};

const handleSelectPatron = (id) => {
    viewingStatement.value = true;
    patronId.value = id;
    currentPage.value = 1;
    invalidateReport();
};

const handleClearPatron = () => {
    viewingStatement.value = false;
    if (returnReportContext.value) {
        isNavigatingToStatement.value = true;
        selectedModuleId.value = returnReportContext.value.moduleId;
        reportType.value = returnReportContext.value.reportType;
        patronId.value = returnReportContext.value.patronId;
        returnReportContext.value = null;
        currentPage.value = 1;
        invalidateReport();
        nextTick(() => {
            isNavigatingToStatement.value = false;
        });
        return;
    }
    patronId.value = null;
    currentPage.value = 1;
    invalidateReport();
};

const exportProgress = ref(null);
const pollingInterval = ref(null);
const isExporting = ref(false);
const currentExportType = ref(null);

const gstTypeOptions = [
    { label: '-- All GST Types --', value: null },
    { label: 'Intra-State (CGST + SGST)', value: 'intra' },
    { label: 'Inter-State (IGST)', value: 'inter' }
];

const paymentStatusOptions = [
    { label: '-- All Statuses --', value: null },
    { label: 'Paid Only', value: 'paid' },
    { label: 'Unpaid Only', value: 'unpaid' },
    { label: 'Partially Paid', value: 'partial' }
];

const triggerDownload = (url, filename) => {
    const link = document.createElement('a');
    link.href = url;
    link.download = filename || 'report';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
};

const checkExportStatus = (key) => {
    if (pollingInterval.value) {
        clearTimeout(pollingInterval.value);
        pollingInterval.value = null;
    }

    let isFinished = false;
    let pollDelay = 2000;

    const poll = async () => {
        if (isFinished) return;
        try {
            const response = await axios.get(route('reports.export-status', { key }));
            const data = response.data;
            exportProgress.value = data;

            if (data.status === 'completed') {
                isFinished = true;
                if (pollingInterval.value) {
                    clearTimeout(pollingInterval.value);
                    pollingInterval.value = null;
                }
                if (currentExportType.value === 'pdf') {
                    window.open(data.url, '_blank');
                } else {
                    triggerDownload(data.url, data.filename);
                }
                exportProgress.value = null;
                isExporting.value = false;
                currentExportType.value = null;
                return;
            } else if (data.status === 'failed') {
                isFinished = true;
                if (pollingInterval.value) {
                    clearTimeout(pollingInterval.value);
                    pollingInterval.value = null;
                }
                alert('Export failed: ' + (data.error || 'Unknown error'));
                exportProgress.value = null;
                isExporting.value = false;
                currentExportType.value = null;
                return;
            }
        } catch (error) {
            console.error('Error polling export status:', error);
        }

        if (!isFinished) {
            pollingInterval.value = setTimeout(poll, pollDelay + Math.random() * 500);
            pollDelay = Math.min(pollDelay * 1.3, 10000);
        }
    };

    pollingInterval.value = setTimeout(poll, 2000);
};

const activeModule = computed(() => {
    return modules.value.find(m => m.id === selectedModuleId.value) || modules.value[0];
});

const activeReport = computed(() => {
    return activeModule.value?.reports.find(r => r.id === reportType.value) || { name: 'Report' };
});

const reportSearch = ref('');
watch(selectedModuleId, () => { reportSearch.value = ''; });
const reportGroups = computed(() => {
    const query = reportSearch.value.trim().toLowerCase();
    const reports = (activeModule.value?.reports || []).filter(report =>
        `${report.name} ${report.description}`.toLowerCase().includes(query));
    const groups = activeModule.value?.id === 'accounting' ? [
        { name: 'Registers', ids: ['sales_register', 'purchase_register', 'credit_debit_note_register'] },
        { name: 'Accounts & balances', ids: ['ledger', 'customer_outstanding', 'invoice_wise_aging', 'patron_credit_limit', 'patron'] },
        { name: 'Cash movements', ids: ['payment', 'receipt', 'expense'] },
        { name: 'Exports & audit', ids: ['bulk_documents', 'deleted_report'] },
    ] : [{ name: 'Available reports', ids: reports.map(report => report.id) }];
    return groups.map(group => ({ ...group, reports: reports.filter(report => group.ids.includes(report.id)) }))
        .filter(group => group.reports.length);
});
const visibleReportCount = computed(() => reportGroups.value.reduce((total, group) => total + group.reports.length, 0));

const isCustomerReport = computed(() => {
    return ['customer_receipt_payment', 'overall', 'sales_register', 'product_consolidated', 'truck_consolidated', 'site_consolidated', 'payment_mode_consolidated', 'customer_consolidated', 'customer_outstanding', 'sales', 'cancelled_dispatch', 'deleted', 'deleted_report'].includes(reportType.value);
});

const isSupplierReport = computed(() => {
    return ['purchase_register', 'purchase'].includes(reportType.value);
});

const patronLabel = computed(() => {
    if (reportType.value === 'customer_outstanding') return 'Patron';
    if (reportType.value === 'invoice_wise_aging') return 'Patron (required)';
    if (reportType.value === 'expense') return 'Select Payee';
    if (reportType.value === 'inventory_inward') return 'Select Customer / Supplier';
    if (isCustomerReport.value) return 'Select Customer';
    if (isSupplierReport.value) return 'Select Supplier';
    return 'Select Partner';
});

const patronPlaceholder = computed(() => {
    if (reportType.value === 'customer_outstanding') return 'All patrons';
    if (reportType.value === 'invoice_wise_aging') return 'Select a patron';
    if (reportType.value === 'expense') return '-- All Payees --';
    if (reportType.value === 'inventory_inward') return '-- All Customers / Suppliers --';
    if (isCustomerReport.value) return '-- All Customers --';
    if (isSupplierReport.value) return '-- All Suppliers --';
    return '-- All Partners --';
});

const patronOptions = computed(() => {
    const list = (props.patrons || []).filter(patron => {
        if (!['overall', 'customer_receipt_payment'].includes(reportType.value)) return true;
        const types = Array.isArray(patron.patron_type) ? patron.patron_type : [patron.patron_type];
        return types.includes('Customer');
    });
    if (reportType.value === 'invoice_wise_aging') return list;
    const allLabel = patronPlaceholder.value;
    return [
        {
            id: null,
            legal_name: allLabel,
            code: 'ALL',
            contact_person: '',
            email: '',
            phone: '',
        },
        ...list
    ];
});

const ledgerPlaceholder = computed(() => {
    return ['payment', 'receipt'].includes(reportType.value) ? '-- All Accounts --' : '-- All Ledgers --';
});

const ledgerOptions = computed(() => {
    const list = props.ledgers || [];
    return [
        { id: null, title: ledgerPlaceholder.value, name: ledgerPlaceholder.value, code: 'ALL' },
        ...list
    ];
});

const mixDesignOptions = computed(() => {
    const list = props.mixDesigns || [];
    return [
        {
            id: null,
            design_name: '-- All Mix Designs --',
            name: '-- All Mix Designs --',
            title: '-- All Mix Designs --',
            design_code: 'ALL',
            code: 'ALL'
        },
        ...list
    ];
});

const truckOptions = computed(() => {
    const list = props.machines || [];
    return [
        { id: null, registration: ['machine_summary', 'vehicle_pl', 'fuel_log'].includes(reportType.value) ? '-- All Machines --' : '-- All Trucks / Vehicles --' },
        ...list
    ];
});

const driverOptions = computed(() => {
    const list = props.drivers || [];
    return [
        { id: null, name: '-- All Drivers --' },
        ...list
    ];
});

const salesExecutiveOptions = computed(() => {
    const list = props.salesExecutives || [];
    return [
        { id: null, name: '-- All Sales Executives --' },
        ...list
    ];
});

const employeeOptions = computed(() => {
    const list = reportType.value === 'expense' ? props.expenseEmployees : (props.employees || []);
    return [
        { id: null, name: '-- All Employees --' },
        ...list
    ];
});

const monthOptions = computed(() => {
    const options = [
        { label: '-- All Months / Custom Range --', value: null }
    ];

    const cleanDateStr = (dStr) => {
        if (!dStr) return null;
        if (typeof dStr !== 'string') dStr = String(dStr);
        if (dStr.includes('T')) {
            const d = entityCalendarDate(dStr);
            if (d && !isNaN(d.getTime())) {
                const year = d.getFullYear();
                const month = String(d.getMonth() + 1).padStart(2, '0');
                const day = String(d.getDate()).padStart(2, '0');
                return `${year}-${month}-${day}`;
            }
            return dStr.split('T')[0];
        }
        return dStr.split(' ')[0];
    };

    if (props.payrollPeriods && props.payrollPeriods.length > 0) {
        props.payrollPeriods.forEach(p => {
            const from = cleanDateStr(p.from_date);
            const to = cleanDateStr(p.to_date);
            options.push({
                label: `${p.name} (Payroll Period)`,
                value: `period_${p.id}`,
                startDate: from ? `${from} 00:00:00` : null,
                endDate: to ? `${to} 23:59:59` : null
            });
        });
    }

    const now = entityCalendarDate();
    for (let i = 0; i < 18; i++) {
        const d = new Date(now.getFullYear(), now.getMonth() - i, 1);
        const year = d.getFullYear();
        const monthNum = String(d.getMonth() + 1).padStart(2, '0');
        const monthKey = `${year}-${monthNum}`;

        if (!options.some(o => o.value === monthKey)) {
            const monthName = d.toLocaleString(APP_LOCALE, { month: 'long', year: 'numeric' });
            const lastDay = new Date(year, d.getMonth() + 1, 0).getDate();
            options.push({
                label: monthName,
                value: monthKey,
                startDate: `${year}-${monthNum}-01 00:00:00`,
                endDate: `${year}-${monthNum}-${String(lastDay).padStart(2, '0')} 23:59:59`
            });
        }
    }
    return options;
});

watch(selectedMonth, (newVal) => {
    if (!newVal) return;
    const opt = monthOptions.value.find(o => o.value === newVal);
    if (opt && opt.startDate && opt.endDate) {
        startDate.value = opt.startDate;
        endDate.value = opt.endDate;
    }
});

// Watch module change to select first report automatically
watch(selectedModuleId, (newModuleId) => {
    invalidateReport();
    if (isNavigatingToStatement.value) return;
    const mod = modules.value.find(m => m.id === newModuleId);
    if (mod && mod.reports.length > 0) {
        reportType.value = mod.reports[0].id;
        reportData.value = null;
        selectedId.value = null;
        patronId.value = null;
        mixDesignId.value = null;
        truckId.value = null;
    productId.value = null;
        siteId.value = null;
        pumpVehicleId.value = null;
        driverId.value = null;
        salesExecutiveId.value = null;
        selectedEmployeeId.value = null;
        expenseCategoryId.value = null;
    qcCategory.value = null;
        attendanceStatus.value = null;
        selectedMonth.value = null;
        gstType.value = null;
        paymentStatus.value = null;
        currentPage.value = 1;
        if (pollingInterval.value) {
            clearInterval(pollingInterval.value);
            pollingInterval.value = null;
        }
        exportProgress.value = null;
    }
});

watch(reportType, () => {
    invalidateReport();
    if (isNavigatingToStatement.value) return;
    viewingStatement.value = false;
    outstandingGroup.value = 'customer';
    if (['sales_register', 'purchase_register'].includes(reportType.value)) {
        registerView.value = defaultRegisterView(reportType.value);
    }
    reportData.value = null;
    selectedId.value = null;
    patronId.value = null;
    mixDesignId.value = null;
    ledgerVoucherFilter.value = 'ALL';
    gstType.value = null;
    paymentStatus.value = null;
    truckId.value = null;
    productId.value = null;
    siteId.value = null;
    pumpVehicleId.value = null;
    driverId.value = null;
    salesExecutiveId.value = null;
    selectedEmployeeId.value = null;
    expenseCategoryId.value = null;
    qcCategory.value = null;
    attendanceStatus.value = null;
    selectedMonth.value = null;
    currentPage.value = 1;
    if (pollingInterval.value) {
        clearInterval(pollingInterval.value);
        pollingInterval.value = null;
    }
    exportProgress.value = null;
});

watch([outstandingGroup, viewingStatement, selectedId, productId, patronId, mixDesignId, startDate, endDate, gstType, paymentStatus, registerView, registerStatus, stockView, valuationMethod, truckId, siteId, pumpVehicleId, driverId, salesExecutiveId, selectedEmployeeId, expenseCategoryId, qcCategory, attendanceView, attendanceStatus, ledgerVoucherFilter, selectedMonth], () => {
    currentPage.value = 1;
    invalidateReport();
});

let reportRequest = 0;
function invalidateReport() {
    reportRequest++;
    reportData.value = null;
    loading.value = false;
}
const executeReport = () => generateReport({ manual: true });
const generateReport = async ({ manual = false, pagination = false } = {}) => {
    if (!manual && !(pagination && reportData.value)) return;
    if (!hasReportPermission(reportType.value, 'view', registerView.value)) return;
    if (!canExecuteReport.value) return;
    if (reportType.value === 'bulk_documents') {
        return;
    }
    const requestId = ++reportRequest;
    loading.value = true;
    try {
        let url = route('reports.generate');
        let params = {
            type: reportType.value,
            id: selectedId.value,
            outstanding_group: outstandingGroupParam.value,
            patron_id: patronId.value,
            mix_design_id: mixDesignId.value,
            start_date: startDate.value,
            end_date: endDate.value,
            stock_view: reportType.value === 'inventory_stock' ? stockView.value : undefined,
            valuation_method: valuationMethod.value,
            truck_id: truckId.value,
            product_id: ['inventory_inward', 'stock_out', 'production_batch'].includes(reportType.value) ? productId.value : null,
            site_id: siteId.value,
            pump_vehicle_id: pumpVehicleId.value,
            driver_id: driverId.value,
            sales_executive_id: salesExecutiveId.value,
            employee_id: selectedEmployeeId.value,
            expense_type_id: reportType.value === 'expense' ? expenseCategoryId.value : null,
        qc_category: reportType.value === 'quality_testing' ? qcCategory.value : null,
            attendance_view: reportType.value === 'attendance' ? attendanceView.value : undefined,
            attendance_status: attendanceStatus.value,
            month: selectedMonth.value,
            voucher_type_filter: ledgerVoucherFilter.value,
            export: 'view'
        };

        if (reportType.value === 'sales_register') {
            url = route('reports.sales-register');
            params = {
                from_date: startDate.value,
                to_date: endDate.value,
                ledger_id: selectedId.value,
                customer_id: patronId.value,
                gst_type: gstType.value,
                register_view: registerView.value,
                document_status: registerStatus.value,
                payment_status: paymentStatus.value,
                page: currentPage.value
            };
        } else if (reportType.value === 'purchase_register') {
            url = route('reports.purchase-register');
            params = {
                from_date: startDate.value,
                to_date: endDate.value,
                ledger_id: selectedId.value,
                supplier_id: patronId.value,
                gst_type: gstType.value,
                register_view: registerView.value,
                document_status: registerStatus.value,
                page: currentPage.value
            };
        } else if (reportType.value === 'machine_summary') {
            url = route('reports.machine-summary');
            params = {
                from_date: startDate.value,
                to_date: endDate.value,
                machine_id: truckId.value,
                page: currentPage.value
            };
        } else if (reportType.value === 'vehicle_pl') {
            url = route('reports.vehicle-pl');
            params = {
                from_date: startDate.value,
                to_date: endDate.value,
                machine_id: truckId.value,
                page: currentPage.value
            };
        }

        const response = await axios.get(url, { params });
        if (requestId === reportRequest) reportData.value = response.data;
    } catch (error) {
        if (requestId !== reportRequest) return;
        reportData.value = null;
        console.error('Report Generation Error:', error.response?.data || error);
        const errorDetail = error.response?.data?.error || error.response?.data?.message || error.message;
        Swal.fire({
            icon: 'error',
            title: 'Report Generation Failed',
            text: errorDetail + (error.response?.data?.file ? ' (' + error.response.data.file + ')' : ''),
            confirmButtonColor: '#3B82F6',
        });
    } finally {
        if (requestId === reportRequest) loading.value = false;
    }
};

const startQueuedExport = async (url, type = 'export') => {
    if (isExporting.value) return;
    isExporting.value = true;
    currentExportType.value = type;

    try {
        const response = await axios.get(url);
        if (response.data && response.data.queued) {
            if (response.data.export && response.data.export.status === 'completed') {
                if (type === 'pdf') {
                    window.open(response.data.export.url, '_blank');
                } else {
                    triggerDownload(response.data.export.url, response.data.export.filename);
                }
                isExporting.value = false;
                currentExportType.value = null;
            } else {
                exportProgress.value = { status: 'queued', progress: 0 };
                checkExportStatus(response.data.status_key);
            }
        } else {
            alert('Export failed to start.');
            isExporting.value = false;
            currentExportType.value = null;
        }
    } catch (error) {
        console.error('Error initiating export:', error);
        alert('Export failed to start.');
        isExporting.value = false;
        currentExportType.value = null;
    }
};

const exportPdf = () => {
    if (isExporting.value || !canExportReport.value) return;
    let url = route('reports.generate', {
        type: reportType.value,
        id: selectedId.value,
        outstanding_group: outstandingGroupParam.value,
        patron_id: patronId.value,
        mix_design_id: mixDesignId.value,
        start_date: startDate.value,
        end_date: endDate.value,
        voucher_type_filter: ledgerVoucherFilter.value,
        stock_view: reportType.value === 'inventory_stock' ? stockView.value : undefined,
        valuation_method: valuationMethod.value,
        truck_id: truckId.value,
            product_id: ['inventory_inward', 'stock_out', 'production_batch'].includes(reportType.value) ? productId.value : null,
        site_id: siteId.value,
        pump_vehicle_id: pumpVehicleId.value,
        driver_id: driverId.value,
        sales_executive_id: salesExecutiveId.value,
        employee_id: selectedEmployeeId.value,
        expense_type_id: reportType.value === 'expense' ? expenseCategoryId.value : null,
        qc_category: reportType.value === 'quality_testing' ? qcCategory.value : null,
        attendance_view: reportType.value === 'attendance' ? attendanceView.value : undefined,
        attendance_status: attendanceStatus.value,
        month: selectedMonth.value,
        export: 'pdf'
    });

    if (reportType.value === 'sales_register') {
        url = route('reports.sales-register', {
            from_date: startDate.value,
            to_date: endDate.value,
            ledger_id: selectedId.value,
            customer_id: patronId.value,
            gst_type: gstType.value,
            register_view: registerView.value,
            document_status: registerStatus.value,
            payment_status: paymentStatus.value,
            export: 'pdf'
        });
    } else if (reportType.value === 'purchase_register') {
        url = route('reports.purchase-register', {
            from_date: startDate.value,
            to_date: endDate.value,
            ledger_id: selectedId.value,
            supplier_id: patronId.value,
            gst_type: gstType.value,
            register_view: registerView.value,
            document_status: registerStatus.value,
            export: 'pdf'
        });
    } else if (reportType.value === 'machine_summary') {
        url = route('reports.machine-summary', {
            from_date: startDate.value,
            to_date: endDate.value,
            machine_id: truckId.value,
            export: 'pdf'
        });
    } else if (reportType.value === 'vehicle_pl') {
        url = route('reports.vehicle-pl', {
            from_date: startDate.value,
            to_date: endDate.value,
            machine_id: truckId.value,
            export: 'pdf'
        });
    }
    // Initiate queued PDF export and handle streaming when ready
    startQueuedExport(url, 'pdf');
};

const exportExcel = () => {
    if (isExporting.value || !canExportReport.value) return;
    const excelView = registerExcelFormat.value === 'address_gst' ? 'detail' : registerView.value;
    if (['sales_register', 'purchase_register'].includes(reportType.value)
        && !hasReportPermission(reportType.value, 'export', excelView)) return;
    let url = route('reports.generate', {
        type: reportType.value,
        id: selectedId.value,
        outstanding_group: outstandingGroupParam.value,
        patron_id: patronId.value,
        mix_design_id: mixDesignId.value,
        start_date: startDate.value,
        end_date: endDate.value,
        voucher_type_filter: ledgerVoucherFilter.value,
        stock_view: reportType.value === 'inventory_stock' ? stockView.value : undefined,
        valuation_method: valuationMethod.value,
        truck_id: truckId.value,
            product_id: ['inventory_inward', 'stock_out', 'production_batch'].includes(reportType.value) ? productId.value : null,
        site_id: siteId.value,
        pump_vehicle_id: pumpVehicleId.value,
        driver_id: driverId.value,
        sales_executive_id: salesExecutiveId.value,
        employee_id: selectedEmployeeId.value,
        expense_type_id: reportType.value === 'expense' ? expenseCategoryId.value : null,
        qc_category: reportType.value === 'quality_testing' ? qcCategory.value : null,
        attendance_view: reportType.value === 'attendance' ? attendanceView.value : undefined,
        attendance_status: attendanceStatus.value,
        month: selectedMonth.value,
        export: 'excel'
    });

    if (reportType.value === 'sales_register') {
        url = route('reports.sales-register', {
            from_date: startDate.value,
            to_date: endDate.value,
            ledger_id: selectedId.value,
            customer_id: patronId.value,
            gst_type: gstType.value,
            register_view: excelView,
            excel_format: registerExcelFormat.value,
            document_status: registerStatus.value,
            payment_status: paymentStatus.value,
            export: 'excel'
        });
    } else if (reportType.value === 'purchase_register') {
        url = route('reports.purchase-register', {
            from_date: startDate.value,
            to_date: endDate.value,
            ledger_id: selectedId.value,
            supplier_id: patronId.value,
            gst_type: gstType.value,
            register_view: excelView,
            excel_format: registerExcelFormat.value,
            document_status: registerStatus.value,
            export: 'excel'
        });
    } else if (reportType.value === 'machine_summary') {
        url = route('reports.machine-summary', {
            from_date: startDate.value,
            to_date: endDate.value,
            machine_id: truckId.value,
            export: 'excel'
        });
    } else if (reportType.value === 'vehicle_pl') {
        url = route('reports.vehicle-pl', {
            from_date: startDate.value,
            to_date: endDate.value,
            machine_id: truckId.value,
            export: 'excel'
        });
    }
    startQueuedExport(url, 'excel');
};

const schedules = ref([]);
const isScheduleModalOpen = ref(false);

const fetchSchedules = async () => {
    if (!Object.values(props.reportPermissions).some(actions => actions.schedule)) return;
    try {
        const response = await axios.get(route('reports.schedules.index'));
        schedules.value = response.data;
    } catch (err) {
        console.error('Failed to fetch schedules:', err);
    }
};

const deleteSchedule = async (id) => {
    const result = await Swal.fire({
        title: 'Cancel Schedule?',
        text: 'This report will no longer be sent automatically.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, cancel it',
        cancelButtonText: 'No, keep it',
        confirmButtonColor: '#dc2626',
    });

    if (!result.isConfirmed) return;

    try {
        await axios.delete(route('reports.schedules.destroy', { schedule: id }));
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: 'Schedule cancelled successfully.',
            showConfirmButton: false,
            timer: 2000
        });
        fetchSchedules();
    } catch (err) {
        console.error('Failed to delete schedule:', err);
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: 'Failed to cancel schedule.'
        });
    }
};

const currentReportParams = computed(() => {
    return {
        attendance_view: reportType.value === 'attendance' ? attendanceView.value : undefined,
        attendance_status: attendanceStatus.value,
        employee_id: selectedEmployeeId.value,
        expense_type_id: reportType.value === 'expense' ? expenseCategoryId.value : null,
        qc_category: reportType.value === 'quality_testing' ? qcCategory.value : null,
        id: selectedId.value,
        ledger_id: ['sales_register', 'purchase_register'].includes(reportType.value) ? selectedId.value : undefined,
        outstanding_group: outstandingGroupParam.value,
        patron_id: patronId.value,
        voucher_type_filter: ledgerVoucherFilter.value,
        gst_type: gstType.value,
        register_view: registerView.value,
        document_status: registerStatus.value,
        payment_status: paymentStatus.value,
        stock_view: reportType.value === 'inventory_stock' ? stockView.value : undefined,
        valuation_method: valuationMethod.value,
        truck_id: truckId.value,
        product_id: ['inventory_inward', 'stock_out', 'production_batch'].includes(reportType.value) ? productId.value : null,
        site_id: siteId.value,
        pump_vehicle_id: pumpVehicleId.value,
    };
});

const openScheduleModal = () => {
    if (!canScheduleReport.value) return;
    isScheduleModalOpen.value = true;
};

onMounted(() => {
    fetchSchedules();
});

const showShareModal = ref(false);
const shareExpiry = ref('7');
const shareLink = ref('');
const isGeneratingLink = ref(false);

const openShareReport = () => {
    if (!canShareReport.value) return;
    shareExpiry.value = '7';
    shareLink.value = '';
    showShareModal.value = true;
};

const generateShareLink = async () => {
    if (!canShareReport.value) return;
    isGeneratingLink.value = true;
    try {
        const response = await axios.post(route('reports.share'), {
            document_type: 'report',
            expiry: shareExpiry.value,
            report_params: {
                type: reportType.value,
                id: selectedId.value,
                ledger_id: ['sales_register', 'purchase_register'].includes(reportType.value) ? selectedId.value : undefined,
                outstanding_group: outstandingGroupParam.value,
                patron_id: patronId.value,
                start_date: startDate.value,
                end_date: endDate.value,
                voucher_type_filter: ledgerVoucherFilter.value,
                stock_view: reportType.value === 'inventory_stock' ? stockView.value : undefined,
                valuation_method: valuationMethod.value,
                gst_type: gstType.value,
                register_view: registerView.value,
                document_status: registerStatus.value,
                payment_status: paymentStatus.value,
                truck_id: truckId.value,
            product_id: ['inventory_inward', 'stock_out', 'production_batch'].includes(reportType.value) ? productId.value : null,
                site_id: siteId.value,
                pump_vehicle_id: pumpVehicleId.value,
                employee_id: selectedEmployeeId.value,
                expense_type_id: reportType.value === 'expense' ? expenseCategoryId.value : null,
        qc_category: reportType.value === 'quality_testing' ? qcCategory.value : null,
                attendance_view: reportType.value === 'attendance' ? attendanceView.value : undefined,
                attendance_status: attendanceStatus.value,
                month: selectedMonth.value,
            }
        });

        if (response.data && response.data.url) {
            shareLink.value = response.data.url;
        } else {
            Swal.fire('Error', 'Failed to generate share link.', 'error');
        }
    } catch (error) {
        console.error('Error sharing report:', error);
        Swal.fire('Error', error.response?.data?.message || 'An error occurred while generating the link.', 'error');
    } finally {
        isGeneratingLink.value = false;
    }
};

const copyShareLink = async () => {
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(shareLink.value);
        } else {
            const textArea = document.createElement('textarea');
            textArea.value = shareLink.value;
            textArea.style.position = 'fixed';
            document.body.appendChild(textArea);
            textArea.focus();
            textArea.select();
            document.execCommand('copy');
            document.body.removeChild(textArea);
        }
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: 'Share link copied to clipboard!',
            showConfirmButton: false,
            timer: 2000
        });
    } catch (err) {
        console.error('Failed to copy text: ', err);
    }
};

const shareWhatsApp = () => {
    const text = encodeURIComponent(`Here is the link to view the report: ${shareLink.value}`);
    window.open(`https://api.whatsapp.com/send?text=${text}`, '_blank');
};

const shareEmail = () => {
    const reportName = activeReport.value?.name || 'Report';
    const subject = encodeURIComponent(`${reportName} - Shared Link`);
    const body = encodeURIComponent(`Dear Customer,\n\nPlease find the secure link to view the report online:\n\n${shareLink.value}\n\nThank you.`);
    window.open(`mailto:?subject=${subject}&body=${body}`, '_blank');
};

</script>

<template>
    <AppLayout title="Operational Reports">
        <!-- SAP Fiori Quartz Light Shell Frame -->
        <div class="bg-slate-50 min-h-screen text-slate-800 font-sans antialiased">

            <!-- SAP Fiori Shell Header -->
            <div
                class="bg-[#3B638E] text-white px-6 py-3.5 shadow flex items-center justify-between border-b border-[#2A4869]">
                <div class="flex items-center gap-4">
                    <span class="text-xs uppercase font-semibold text-[#E6EEF6] tracking-wider">RMC Launchpad</span>
                    <span class="text-xs text-[#E6EEF6]">|</span>
                    <h1 class="text-sm font-bold tracking-tight text-white uppercase">Operational Report Floorplan</h1>
                </div>
                <div class="text-[11px] text-[#E6EEF6] font-semibold bg-[#2A4869] px-3 py-1 rounded">
                    Active Plant Scoped
                </div>
            </div>

            <!-- SAP Fiori Tab Navigation Bar (Module selection - horizontally scrollable on mobile) -->
            <div
                class="bg-white border-b border-slate-300 px-4 lg:px-6 flex overflow-x-auto whitespace-nowrap scrollbar-none gap-1">
                <button v-for="mod in modules" :key="mod.id" @click="selectedModuleId = mod.id"
                    class="px-5 py-3.5 text-xs font-bold transition-all border-b-2 -mb-px flex items-center gap-2 shrink-0"
                    :class="[
                        selectedModuleId === mod.id
                            ? 'border-[#3B638E] bg-[#E6EEF6] text-[#2A4869]'
                            : 'border-transparent text-slate-500 hover:text-slate-800 hover:border-slate-300'
                    ]">
                    <!-- Crystal-clear dynamic Heroicons component -->
                    <component :is="getModuleIcon(mod.id)" class="w-3.5 h-3.5 stroke-[2.5]" />
                    {{ mod.name }}
                </button>
            </div>

            <!-- SAP Split-Screen Master-Detail Layout -->
            <div class="flex flex-col lg:flex-row min-h-[calc(100vh-100px)]">

                <!-- Master Pane (Left Column: Report selector - Hidden on Mobile/Tablet) -->
                <aside class="hidden lg:block w-72 xl:w-80 shrink-0 border-r border-slate-300 bg-white no-print" aria-label="Report navigation">
                    <div class="sticky top-0 flex max-h-screen flex-col">
                        <div class="px-5 pt-6 pb-4">
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex items-center gap-2.5">
                                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#E6EEF6] text-[#3B638E] ring-1 ring-inset ring-slate-300">
                                        <ChartBarIcon class="h-5 w-5" aria-hidden="true" />
                                    </span>
                                    <h2 class="text-sm font-bold tracking-tight text-slate-800">Reports</h2>
                                </div>
                                <span class="rounded-full bg-[#FDF3EC] px-2 py-0.5 text-[10px] font-semibold tabular-nums text-slate-800 ring-1 ring-inset ring-[#E28743]/30" aria-label="Available report count">{{ activeModule?.reports.length || 0 }}</span>
                            </div>
                            <p class="mt-3 text-xs text-slate-500">{{ activeModule?.name }}</p>
                            <div class="relative mt-4">
                                <MagnifyingGlassIcon class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-slate-500" aria-hidden="true" />
                                <input v-model="reportSearch" type="search" aria-label="Search reports in this category" placeholder="Find a report…"
                                    class="report-search w-full rounded-lg border border-slate-300 bg-slate-50 py-2 pl-9 pr-8 text-xs text-slate-800 placeholder:text-slate-500 focus:border-[#3B638E] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#E6EEF6]" />
                                <button v-if="reportSearch" type="button" @click="reportSearch = ''" aria-label="Clear report search"
                                    class="absolute right-1.5 top-1.5 rounded p-1 text-slate-500 hover:text-slate-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#3B638E]">
                                    <XMarkIcon class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                        <nav class="report-catalog-scroll min-h-0 flex-1 overflow-y-auto px-3 pb-5" aria-label="Reports in selected category">
                            <section v-for="group in reportGroups" :key="group.name" class="mt-4 first:mt-0" :aria-label="group.name">
                                <h3 class="mb-2 px-3 text-[9px] font-semibold uppercase tracking-[0.12em] text-slate-500">{{ group.name }}</h3>
                                <div class="space-y-1">
                                    <button v-for="rep in group.reports" :key="rep.id" type="button" @click="reportType = rep.id"
                                        :aria-current="reportType === rep.id ? 'page' : undefined" :title="rep.description"
                                        class="group flex min-h-11 w-full items-center gap-3 rounded-lg border px-3 py-2 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#3B638E] focus-visible:ring-offset-2"
                                        :class="reportType === rep.id ? 'border-[#3B638E] bg-[#3B638E] text-white hover:border-[#2A4869] hover:bg-[#2A4869]' : 'border-transparent text-slate-800 hover:border-slate-300 hover:bg-[#E6EEF6] hover:text-[#2A4869]'">
                                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md" :class="reportType === rep.id ? 'bg-[#2A4869] text-white' : 'text-slate-500 group-hover:text-slate-600'">
                                            <component :is="getReportIcon(rep.id)" class="h-4 w-4" aria-hidden="true" />
                                        </span>
                                        <span class="min-w-0 flex-1 text-xs leading-5" :class="reportType === rep.id ? 'font-semibold' : 'font-medium'">{{ rep.name }}</span>
                                        <ChevronRightIcon v-if="reportType === rep.id" class="h-3.5 w-3.5 shrink-0 text-[#E28743]" aria-hidden="true" />
                                    </button>
                                </div>
                            </section>
                            <div v-if="!visibleReportCount" class="rounded-xl border border-dashed border-slate-300 px-4 py-8 text-center" role="status">
                                <MagnifyingGlassIcon class="mx-auto mb-3 h-6 w-6 text-slate-300" aria-hidden="true" />
                                <p class="text-xs font-semibold text-slate-700">No reports found</p>
                                <p class="mt-1 text-xs text-slate-500">Try a different name or keyword.</p>
                            </div>
                        </nav>
                        <div class="mx-5 border-t border-slate-300 py-3 text-[10px] text-slate-500" aria-live="polite">{{ visibleReportCount }} {{ visibleReportCount === 1 ? 'report' : 'reports' }}{{ reportSearch.trim() ? ' matching your search' : ' available' }}</div>
                    </div>
                </aside>

                <!-- Detail Pane (Right Column: Filters & Table - Responsive padding) -->
                <div class="flex-1 p-4 sm:p-6 overflow-y-auto">

                    <!-- Mobile Report Selector (only visible below lg breakpoint) -->
                    <div class="block lg:hidden mb-5 bg-white p-4 rounded border border-slate-300 shadow-sm">
                        <span class="text-[9px] font-black text-slate-500 uppercase tracking-widest block mb-1">Select
                            Report Category</span>
                        <div class="flex items-center gap-2">
                        <component :is="getReportIcon(reportType)" class="w-5 h-5 shrink-0 text-[#3B638E]" aria-hidden="true" />
                        <select v-model="reportType"
                            class="w-full text-xs font-bold text-slate-700 bg-slate-50 border border-slate-300 rounded p-2 focus:outline-none focus:ring-1 focus:ring-[#3B638E]">
                            <option v-for="rep in activeModule.reports" :key="rep.id" :value="rep.id">
                                {{ rep.name }}
                            </option>
                        </select>
                        </div>
                    </div>

                    <!-- Background Progress Alert -->
                    <div v-if="exportProgress"
                        class="mb-6 bg-[#f2f7fc] border border-[#0064d2] p-4 rounded flex items-center gap-4">
                        <span
                            class="w-5 h-5 border-2 border-[#0064d2] border-t-transparent rounded-full animate-spin shrink-0"></span>
                        <div class="flex-1">
                            <h4 class="text-xs font-bold text-[#0064d2] uppercase">Export Generation in Progress</h4>
                            <p class="text-[10px] text-slate-500 mt-0.5">Please wait while the server builds your
                                document. This won't block other tasks.</p>
                            <div v-if="exportProgress.progress"
                                class="w-full bg-slate-200 h-1.5 rounded-full mt-2 overflow-hidden">
                                <div class="bg-[#0064d2] h-full transition-all duration-300"
                                    :style="{ width: exportProgress.progress + '%' }"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Bulk Documents Report (General Ledger Report UI style) -->
                    <BulkDocumentReport v-if="reportType === 'bulk_documents'" :patrons="patrons" :ledgers="ledgers" :sites="sites"
                        :allow-export="canExportReport" :default-start-date="startDate" :default-end-date="endDate" />

                    <template v-else>
                        <!-- SAP Fiori Smart Filter Bar (Collapsible) -->
                        <div
                            class="bg-white rounded border border-slate-200 shadow-sm mb-6 transition-all duration-200">
                            <div
                                class="px-5 py-3.5 border-b border-slate-100 bg-slate-50/50 flex flex-wrap justify-between items-center gap-3">
                                <div class="flex items-center gap-3">
                                    <div>
                                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">{{
                                            activeModule.name }}</span>
                                        <h3 class="text-sm font-bold text-[#1d2d3e] mt-0.5 flex items-center gap-2">
                                            <component :is="getReportIcon(reportType)" class="w-4 h-4 shrink-0" aria-hidden="true" />
                                            <span>{{ activeReport.name }}</span>
                                        </h3>
                                    </div>
                                    <div v-if="isFiltersCollapsed"
                                        class="hidden sm:flex items-center gap-2 pl-3 border-l border-slate-200 text-xs text-slate-500">
                                        <span
                                            class="font-semibold bg-blue-50 text-[#0064d2] px-2 py-0.5 rounded text-[11px] border border-blue-100">
                                            {{ startDate?.substring(0, 10) }} to {{ endDate?.substring(0, 10) }}
                                        </span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span v-if="['payroll_personnel'].includes(reportType)"
                                        class="text-[10px] px-2 py-0.5 bg-blue-50 border border-blue-200 rounded text-[#0064d2] font-semibold">
                                        Payroll Period Scoped
                                    </span>
                                    <!-- Quick Run when Collapsed -->
                                    <button v-if="isFiltersCollapsed" @click="executeReport" :disabled="loading || !canExecuteReport"
                                        class="px-3 py-1.5 bg-[#0064d2] hover:bg-[#0057b8] text-white text-xs font-bold rounded transition-all flex items-center gap-1.5 shadow-2xs cursor-pointer"
                                        title="Re-run query with current filters">
                                        <span v-if="loading"
                                            class="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                                        <ArrowPathIcon v-else class="w-3.5 h-3.5" />
                                        <span>{{ reportType === 'fuel_log' ? 'Run report' : 'Execute Query' }}</span>
                                    </button>
                                    <!-- Toggle Button -->
                                    <button type="button" @click="isFiltersCollapsed = !isFiltersCollapsed"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded text-xs font-bold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 hover:text-slate-900 transition-colors shadow-2xs cursor-pointer"
                                        :title="isFiltersCollapsed ? 'Show all filters' : 'Collapse filters to maximize report table view'">
                                        <AdjustmentsHorizontalIcon class="w-3.5 h-3.5 text-slate-500" />
                                        <span>{{ isFiltersCollapsed ? 'Show Filters' : 'Collapse Filters' }}</span>
                                        <ChevronDownIcon v-if="isFiltersCollapsed" class="w-3.5 h-3.5 text-slate-400" />
                                        <ChevronUpIcon v-else class="w-3.5 h-3.5 text-slate-400" />
                                    </button>
                                </div>
                            </div>

                            <div v-show="!isFiltersCollapsed" class="p-5">
                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 items-end">
                                    <!-- Target Dropdown (Ledger / Bank & Cash Account) -->
                                    <div v-if="['ledger', 'payment', 'receipt', 'expense', 'sales_register', 'purchase_register'].includes(reportType)"
                                        class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">
                                            {{ ['payment', 'receipt'].includes(reportType) ? 'Bank / Cash Account' :
                                                'Account Ledger' }}
                                        </span>
                                        <BaseSelect v-model="selectedId" :options="ledgerOptions" optionLabel="title"
                                            optionValue="id" :placeholder="ledgerPlaceholder" filter showClear />
                                    </div>

                                    <!-- Voucher Type Filter (General Ledger) -->
                                    <div v-if="reportType === 'credit_debit_note_register'" class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Note Type</span>
                                        <BaseSelect v-model="ledgerVoucherFilter" :options="[
                                            { label: 'All Notes', value: 'ALL' },
                                            { label: 'Credit Notes', value: 'CREDIT_NOTE' },
                                            { label: 'Debit Notes', value: 'DEBIT_NOTE' },
                                        ]" optionLabel="label" optionValue="value" />
                                    </div>
                                    <div v-if="reportType === 'ledger'" class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Voucher
                                            Type</span>
                                        <BaseSelect v-model="ledgerVoucherFilter" :options="ledgerVoucherFilterOptions"
                                            optionLabel="label" optionValue="value" placeholder="All Vouchers" />
                                    </div>

                                    <div v-if="reportType === 'customer_outstanding'" class="lg:col-span-1">
                                        <BaseSelect v-model="outstandingGroup" required label="Group by" :options="outstandingGroups"
                                            optionLabel="label" optionValue="value" :showClear="false"
                                            @change="viewingStatement = false" />
                                    </div>
                                    <!-- Patron / Customer Dropdown -->
                                    <div v-if="['expense', 'credit_debit_note_register', 'customer_receipt_payment', 'overall', 'ledger', 'patron', 'sales', 'purchase', 'inventory_inward', 'stock_out', 'payment', 'receipt', 'sales_register', 'purchase_register', 'tds_certificate', 'customer_consolidated', 'customer_outstanding', 'invoice_wise_aging', 'product_consolidated', 'truck_consolidated', 'site_consolidated', 'payment_mode_consolidated', 'cancelled_dispatch', 'deleted', 'deleted_report'].includes(reportType)"
                                        class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">
                                            {{ patronLabel }}
                                        </span>
                                        <BaseSelect v-model="patronId" :required="reportType === 'invoice_wise_aging'" :options="patronOptions" optionLabel="legal_name"
                                            optionValue="id"
                                            :filterFields="['legal_name', 'email', 'phone', 'contact_person']"
                                            :placeholder="patronPlaceholder" filter showClear />
                                    </div>

                                    <div v-if="reportType === 'inventory_stock'" class="lg:col-span-1">
                                        <BaseSelect v-model="stockView" label="Stock view"
                                            :options="[{ name: 'Stock movements', id: 'movement' }, { name: 'Current stock list', id: 'current' }]"
                                            optionLabel="name" optionValue="id" />
                                    </div>
                                    <div v-if="['inventory_inward', 'stock_out', 'production_batch'].includes(reportType)" class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Product</span>
                                        <BaseSelect v-model="productId" :options="inwardProducts" optionLabel="title" optionValue="id"
                                            placeholder="All Products" filter showClear />
                                    </div>

                                    <div v-if="['sales_register', 'purchase_register'].includes(reportType)"
                                        class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Register
                                            View</span>
                                        <BaseSelect v-model="registerView" :options="registerViewOptions"
                                            optionLabel="label" optionValue="value" />
                                    </div>
                                    <div v-if="['sales_register', 'purchase_register'].includes(reportType)"
                                        class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Document
                                            Status</span>
                                        <BaseSelect v-model="registerStatus" :options="registerStatusOptions"
                                            optionLabel="label" optionValue="value" />
                                    </div>

                                    <div v-if="['sales_register', 'purchase_register'].includes(reportType) && canExportReport"
                                        class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Excel
                                            Format</span>
                                        <BaseSelect v-model="registerExcelFormat" :options="registerExcelFormatOptions"
                                            optionLabel="label" optionValue="value" />
                                    </div>

                                    <!-- GST Type (Sales & Purchase Register) -->
                                    <div v-if="['sales_register', 'purchase_register'].includes(reportType)"
                                        class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">GST Type</span>
                                        <BaseSelect v-model="gstType" :options="gstTypeOptions" optionLabel="label"
                                            optionValue="value" placeholder="All GST Types" showClear />
                                    </div>

                                    <!-- Payment Status (Sales Register only) -->
                                    <div v-if="reportType === 'sales_register'" class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Payment
                                            Status</span>
                                        <BaseSelect v-model="paymentStatus" :options="paymentStatusOptions"
                                            optionLabel="label" optionValue="value" placeholder="All Statuses"
                                            showClear />
                                    </div>

                                    <!-- Valuation Method (Silo Stock Valuation only) -->
                                    <div v-if="reportType === 'silo_stock_valuation'" class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Valuation
                                            Method</span>
                                        <BaseSelect v-model="valuationMethod" :options="valuationMethodOptions"
                                            optionLabel="label" optionValue="value" placeholder="Valuation Method" />
                                    </div>

                                    <!-- Truck Dropdown -->
                                    <div v-if="['sales', 'machine_summary', 'vehicle_pl', 'machines_list', 'fuel_log', 'machine_tracker', 'truck_consolidated', 'driver', 'batching_schedule', 'stock_out'].includes(reportType)"
                                        class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">{{
                                            reportType === 'sales' ? 'Truck Number' :
                                            ['machine_summary', 'vehicle_pl', 'fuel_log'].includes(reportType) ? 'Select Machine' :
                                                'Select Truck / Vehicle' }}</span>
                                        <BaseSelect v-model="truckId" :options="truckOptions" optionLabel="registration"
                                            optionValue="id"
                                            :placeholder="['machine_summary', 'vehicle_pl', 'fuel_log'].includes(reportType) ? 'All Machines' : 'All Trucks'"
                                            filter showClear />
                                    </div>

                                    <div v-if="['overall', 'sales', 'batching_schedule', 'pump_boom_deployment', 'site_consolidated', 'product_consolidated'].includes(reportType)" class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Unloading
                                            Site</span>
                                        <BaseSelect v-model="siteId" :options="sites || []" optionLabel="name"
                                            optionValue="id" placeholder="All Unloading Sites" filter showClear />
                                        <small v-if="reportType === 'overall' && siteId">Cash flow, purchase bills and inwards use plant-wide data.</small>
                                    </div>
                                    <div v-if="['batching_schedule', 'pump_boom_deployment'].includes(reportType)" class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Pump</span>
                                        <BaseSelect v-model="pumpVehicleId" :options="pumps || []"
                                            optionLabel="registration" optionValue="id" placeholder="All Pumps" filter
                                            showClear />
                                    </div>

                                    <!-- Driver Dropdown -->
                                    <div v-if="['driver', 'fuel_log', 'machine_tracker'].includes(reportType)"
                                        class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Select Driver /
                                            Operator</span>
                                        <BaseSelect v-model="driverId" :options="driverOptions" optionLabel="name"
                                            optionValue="id" placeholder="All Drivers / Operators" filter showClear />
                                    </div>

                                    <!-- Sales Executive Dropdown -->
                                    <div v-if="reportType === 'sales_executive'" class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Select Sales
                                            Executive</span>
                                        <BaseSelect v-model="salesExecutiveId" :options="salesExecutiveOptions"
                                            optionLabel="name" optionValue="id" placeholder="All Sales Executives"
                                            filter showClear />
                                    </div>

                                    <!-- Mix Design Dropdown -->
                                    <div v-if="['sales', 'product_consolidated', 'production_batch', 'batching_schedule', 'pump_boom_deployment', 'customer_consolidated', 'truck_consolidated', 'site_consolidated', 'payment_mode_consolidated', 'sales_executive', 'driver', 'cancelled_dispatch'].includes(reportType)"
                                        class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Select Mix
                                            Design</span>
                                        <BaseSelect v-model="mixDesignId" :options="mixDesignOptions"
                                            optionLabel="design_name" optionValue="id"
                                            :filterFields="['design_name', 'design_code']" placeholder="All Mix Designs"
                                            filter showClear />
                                    </div>

                                    <div v-if="reportType === 'expense'" class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Expense Category</span>
                                        <BaseSelect v-model="expenseCategoryId" :options="expenseCategories"
                                            optionLabel="name" optionValue="id" placeholder="-- All Categories --" filter showClear />
                                    </div>

                                    <div v-if="reportType === 'quality_testing'" class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Test Type</span>
                                        <BaseSelect v-model="qcCategory"
                                            :options="[{ label: 'All', value: null }, { label: 'Mix Design', value: 'Concrete' }, { label: 'Raw Material', value: 'Raw Material' }]"
                                            optionLabel="label" optionValue="value" placeholder="All" showClear />
                                    </div>

                                    <!-- Employee Dropdown (Payroll & Personnel Directory) -->
                                    <div v-if="['payroll_personnel', 'attendance', 'expense'].includes(reportType)" class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">{{ reportType === 'expense' ? 'Made By (Employee)' : 'Select Employee' }}</span>
                                        <BaseSelect v-model="selectedEmployeeId" :options="employeeOptions"
                                            optionLabel="name" optionValue="id" placeholder="-- All Employees --" filter
                                            showClear />
                                    </div>

                                    <div v-if="reportType === 'attendance'" class="lg:col-span-1">
                                        <span class="mb-1 block text-[11px] font-bold text-slate-500">Attendance View</span>
                                        <BaseSelect v-model="attendanceView" :options="attendanceViewOptions" optionLabel="label" optionValue="value" />
                                    </div>
                                    <div v-if="reportType === 'attendance'" class="lg:col-span-1">
                                        <span class="mb-1 block text-[11px] font-bold text-slate-500">Attendance Status</span>
                                        <BaseSelect v-model="attendanceStatus" :options="attendanceStatusOptions" optionLabel="label" optionValue="value" placeholder="All statuses" showClear />
                                    </div>

                                    <!-- Month Select (Payroll Month / Cycle) -->
                                    <div v-if="reportType === 'payroll_personnel'" class="lg:col-span-1">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">Select Month /
                                            Cycle</span>
                                        <BaseSelect v-model="selectedMonth" :options="monthOptions" optionLabel="label"
                                            optionValue="value" placeholder="-- All Months / Custom Range --" filter
                                            showClear />
                                    </div>

                                    <div v-if="reportType === 'invoice_wise_aging' || outstandingGroupParam">
                                        <span class="text-[11px] font-bold text-slate-500 block mb-1">As of date</span>
                                        <BaseDatePicker v-model="endDate" fluid placeholder="Select date" />
                                    </div>
                                    <!-- Date & Time Range -->
                                    <div v-else class="lg:col-span-2 grid grid-cols-2 gap-4">
                                        <div>
                                            <span class="text-[11px] font-bold text-slate-500 block mb-1">Start Date &
                                                Time</span>
                                            <BaseDatePicker v-model="startDate" :showTime="true" showSeconds hourFormat="12" fluid
                                                placeholder="Select start date & time" />
                                        </div>
                                        <div>
                                            <span class="text-[11px] font-bold text-slate-500 block mb-1">End Date &
                                                Time</span>
                                            <BaseDatePicker v-model="endDate" :showTime="true" showSeconds hourFormat="12" fluid
                                                placeholder="Select end date & time" />
                                        </div>
                                    </div>
                                </div>

                                <!-- SAP Fiori Action Bar -->
                                <div class="mt-6 pt-4 border-t border-slate-100 flex justify-end items-center">
                                    <!-- <span class="text-[10px] text-slate-400 font-semibold uppercase tracking-wider">Smart Filter floorplan</span> -->
                                    <div class="flex gap-2">
                                        <!-- <button 
                                        @click="openScheduleModal"
                                        class="px-4 py-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-xs font-bold rounded transition-all flex items-center gap-1.5"
                                    >
                                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5m-9-6h.008v.008H12v-.008zM12 15h.008v.008H12V15zm0 2.25h.008v.008H12v-.008zM9.75 15h.008v.008H9.75V15zm0 2.25h.008v.008H9.75v-.008zM7.5 15h.008v.008H7.5V15zm0 2.25h.008v.008H7.5v-.008zm6.75-4.5h.008v.008h-.008v-.008zm0 2.25h.008v.008h-.008v-.008zm2.25-4.5h.008v.008H16.5v-.008zm0 2.25h.008v.008H16.5V15z" />
                                        </svg>
                                        Schedule Report
                                    </button> -->
                                        <button v-if="canExportReport" @click="exportExcel" :disabled="isExporting"
                                            :class="[
                                                'px-4 py-2 border text-xs font-bold rounded transition-all flex items-center gap-1.5',
                                                isExporting
                                                    ? 'opacity-60 cursor-not-allowed bg-emerald-50 text-emerald-700 border-emerald-200'
                                                    : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200 cursor-pointer'
                                            ]">
                                            <span v-if="isExporting && currentExportType === 'excel'"
                                                class="w-3.5 h-3.5 border-2 border-emerald-700 border-t-transparent rounded-full animate-spin"></span>
                                            <svg v-else class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none"
                                                xmlns="http://www.w3.org/2000/svg">
                                                <path
                                                    d="M11.85 21H18.75C19.99 21 21 19.99 21 18.75V5.25C21 4.01 19.99 3 18.75 3H11.85V21Z"
                                                    fill="#107C41" />
                                                <rect x="13.5" y="5.5" width="2.5" height="2.5" rx="0.5" fill="#ffffff"
                                                    fill-opacity="0.3" />
                                                <rect x="17" y="5.5" width="2.5" height="2.5" rx="0.5" fill="#ffffff"
                                                    fill-opacity="0.3" />
                                                <rect x="13.5" y="9.5" width="2.5" height="2.5" rx="0.5" fill="#ffffff"
                                                    fill-opacity="0.3" />
                                                <rect x="17" y="9.5" width="2.5" height="2.5" rx="0.5" fill="#ffffff"
                                                    fill-opacity="0.3" />
                                                <rect x="13.5" y="13.5" width="2.5" height="2.5" rx="0.5" fill="#ffffff"
                                                    fill-opacity="0.3" />
                                                <rect x="17" y="13.5" width="2.5" height="2.5" rx="0.5" fill="#ffffff"
                                                    fill-opacity="0.3" />
                                                <path
                                                    d="M12.15 21H5.25C4.01 21 3 19.99 3 18.75V5.25C3 4.01 4.01 3 5.25 3H12.15V21Z"
                                                    fill="#0E6836" />
                                                <path d="M5.5 7.5L9.5 16.5M9.5 7.5L5.5 16.5" stroke="white"
                                                    stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                            {{ isExporting && currentExportType === 'excel' ? 'Exporting Excel...' :
                                                'Export Excel' }}
                                        </button>
                                        <button v-if="canExportReport" @click="exportPdf" :disabled="isExporting"
                                            :class="[
                                                'px-4 py-2 border text-xs font-bold rounded transition-all flex items-center gap-1.5',
                                                isExporting
                                                    ? 'opacity-60 cursor-not-allowed bg-rose-50 text-rose-700 border-rose-200'
                                                    : 'bg-rose-50 hover:bg-rose-100 text-rose-700 border-rose-200 cursor-pointer'
                                            ]">
                                            <span v-if="isExporting && currentExportType === 'pdf'"
                                                class="w-3.5 h-3.5 border-2 border-rose-700 border-t-transparent rounded-full animate-spin"></span>
                                            <svg v-else class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none"
                                                xmlns="http://www.w3.org/2000/svg">
                                                <path
                                                    d="M19 3H5C3.9 3 3 3.9 3 5V19C3 20.1 3.9 21 5 21H19C20.1 21 21 20.1 21 19V5C21 3.9 20.1 3 19 3Z"
                                                    fill="#E21A1A" />
                                                <path fill-rule="evenodd" clip-rule="evenodd"
                                                    d="M12 6.5C12.5 6.5 13 8.5 12 10.5C11 8.5 11.5 6.5 12 6.5ZM9.5 14C8 14.5 6 15 7.5 16C9 17 10.5 15 9.5 14ZM14.5 14C16 15 17.5 16 16.5 16.8C15.5 17.6 13.5 15.5 14.5 14Z"
                                                    fill="white" />
                                                <path
                                                    d="M12.2 11.2C12.8 11.8 14 12.8 13.8 13.5C13.6 14.2 11 15 10.2 13.8C9.4 12.6 11.6 10.6 12.2 11.2Z"
                                                    fill="white" fill-opacity="0.8" />
                                            </svg>
                                            {{ isExporting && currentExportType === 'pdf'
                                                ? 'Exporting PDF...' : 'Export PDF' }}
                                        </button>
                                        <!-- <button 
                                        @click="openShareReport"
                                        class="px-4 py-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-xs font-bold rounded transition-all flex items-center gap-1.5"
                                    >
                                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.684 10.742l-1.996-1.002a2.003 2.003 0 110-3.048l1.996-1.002a2.003 2.003 0 113.417 1.41l-1.996 1.002a2.003 2.003 0 010 3.048l1.996 1.002a2.003 2.003 0 11-3.417-1.41z" />
                                        </svg>
                                        Share Report
                                    </button> -->
                                        <button @click="executeReport" :disabled="loading || !canExecuteReport"
                                            class="px-5 py-2 bg-[#0064d2] hover:bg-[#0057b8] text-white text-xs font-bold rounded transition-all flex items-center gap-1.5 shadow-sm">
                                            <span v-if="loading"
                                                class="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                                            <ArrowPathIcon v-else class="w-3.5 h-3.5" />
                                            {{ reportType === 'fuel_log' ? 'Run report' : 'Execute Query' }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Active Schedules Panel -->
                        <!-- <div class="bg-white rounded border border-slate-200 shadow-sm mb-6 no-print">
                        <div class="px-5 py-4 border-b border-slate-100 bg-slate-50/50 flex justify-between items-center">
                            <div>
                                <h3 class="text-xs font-bold text-[#1d2d3e] uppercase tracking-wider">Automated Schedules for this Plant</h3>
                            </div>
                            <span class="text-[9px] bg-indigo-50 border border-indigo-200 rounded text-indigo-600 px-2 py-0.5 font-bold uppercase tracking-widest">
                                {{ schedules.length }} ACTIVE
                            </span>
                        </div>
                        <div class="p-5">
                            <div v-if="schedules.length === 0" class="text-center py-6 text-xs text-slate-400">
                                No recurring schedules configured for this plant. Click <strong>Schedule Report</strong> to create one.
                            </div>
                            <div v-else class="overflow-x-auto">
                                <table class="w-full text-left text-xs border-collapse">
                                    <thead>
                                        <tr class="border-b border-slate-100 bg-slate-50/50">
                                            <th class="px-4 py-2 font-bold text-slate-500 uppercase">Report Type</th>
                                            <th class="px-4 py-2 font-bold text-slate-500 uppercase">Frequency</th>
                                            <th class="px-4 py-2 font-bold text-slate-500 uppercase">Time</th>
                                            <th class="px-4 py-2 font-bold text-slate-500 uppercase">Recipients</th>
                                            <th class="px-4 py-2 font-bold text-slate-500 uppercase">Last Run</th>
                                            <th class="px-4 py-2 font-bold text-slate-500 uppercase text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <tr v-for="sch in schedules" :key="sch.id" class="hover:bg-slate-50 transition-colors">
                                            <td class="px-4 py-3 font-semibold text-slate-700 capitalize">
                                                {{ sch.report_type.replace('_', ' ') }}
                                            </td>
                                            <td class="px-4 py-3">
                                                <span class="px-2 py-0.5 bg-slate-100 border border-slate-200 rounded text-[10px] font-bold uppercase text-slate-600">
                                                    {{ sch.frequency }}
                                                </span>
                                            </td>
                                            <td class="px-4 py-3 font-medium text-slate-600">{{ sch.schedule_time }}</td>
                                            <td class="px-4 py-3 text-slate-500 max-w-xs truncate" :title="sch.email_recipients">
                                                {{ sch.email_recipients }}
                                            </td>
                                            <td class="px-4 py-3 text-slate-400">
                                                {{ sch.last_run_at ? entityLocaleDateTime(sch.last_run_at, APP_LOCALE) : 'Never' }}
                                            </td>
                                            <td class="px-4 py-3 text-right">
                                                <button @click="deleteSchedule(sch.id)" class="text-rose-600 hover:text-rose-800 font-bold hover:underline">
                                                    Cancel Schedule
                                                </button>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div> -->

                        <!-- SAP Fiori Responsive Table Grid -->
                        <div v-if="reportData"
                            class="bg-white rounded border border-slate-200 shadow-sm overflow-hidden animate-in fade-in duration-200">

                            <div
                                class="px-5 py-4 border-b border-slate-100 bg-slate-50/50 flex flex-wrap gap-2 justify-between items-center">
                                <h3 v-if="reportType === 'fuel_log'" class="text-base font-semibold text-slate-900">Refueling summary</h3>
                                <span v-else class="text-xs font-bold text-[#1d2d3e] uppercase tracking-wider">Statement Result Grid</span>
                                <div v-if="reportType === 'fuel_log' && isFiltersCollapsed && canExportReport" class="flex gap-2">
                                    <button type="button" @click="exportPdf" :disabled="isExporting" class="rounded border border-slate-300 bg-white px-3 py-2 text-sm font-semibold disabled:opacity-50">{{ isExporting && currentExportType === 'pdf' ? 'Exporting…' : 'Export PDF' }}</button>
                                    <button type="button" @click="exportExcel" :disabled="isExporting" class="rounded border border-slate-300 bg-white px-3 py-2 text-sm font-semibold disabled:opacity-50">{{ isExporting && currentExportType === 'excel' ? 'Exporting…' : 'Export Excel' }}</button>
                                </div>
                                <!-- <div class="flex items-center gap-2">
                                <span class="lg:hidden text-[9px] bg-slate-100 text-slate-500 border border-slate-200 px-2 py-0.5 rounded font-bold uppercase tracking-wider">Swipe ➡️</span>
                                <button 
                                    @click="exportPdf"
                                    class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[10px] font-bold rounded transition-all flex items-center gap-1"
                                >
                                    <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M19 3H5C3.9 3 3 3.9 3 5V19C3 20.1 3.9 21 5 21H19C20.1 21 21 20.1 21 19V5C21 3.9 20.1 3 19 3Z" fill="#E21A1A" />
                                        <path fill-rule="evenodd" clip-rule="evenodd" d="M12 6.5C12.5 6.5 13 8.5 12 10.5C11 8.5 11.5 6.5 12 6.5ZM9.5 14C8 14.5 6 15 7.5 16C9 17 10.5 15 9.5 14ZM14.5 14C16 15 17.5 16 16.5 16.8C15.5 17.6 13.5 15.5 14.5 14Z" fill="white" />
                                        <path d="M12.2 11.2C12.8 11.8 14 12.8 13.8 13.5C13.6 14.2 11 15 10.2 13.8C9.4 12.6 11.6 10.6 12.2 11.2Z" fill="white" fill-opacity="0.8" />
                                    </svg>
                                    Save PDF
                                </button>
                            </div> -->
                            </div>

                            <div class="p-5">
                                <component :is="getReportComponent(reportType)" :report-data="reportData"
                                    :current-page="currentPage" :start-date="startDate"
                                    :valuation-method="valuationMethod" @page-change="handlePageChange"
                                    @select-patron="handleSelectPatron" @view-statement="handleViewStatement"
                                    @clear-patron="handleClearPatron" />
                            </div>
                        </div>

                        <!-- Empty State -->
                        <div v-else
                            class="bg-white rounded border border-slate-200 py-20 text-center flex flex-col items-center shadow-sm">
                            <div
                                class="w-14 h-14 bg-slate-50 border border-slate-200 rounded flex items-center justify-center mb-5 text-slate-400">
                                <component :is="getReportIcon(reportType)" class="h-7 w-7" aria-hidden="true" />
                            </div>
                            <h3 class="text-xs font-bold text-slate-700 uppercase tracking-widest">{{ reportType === 'fuel_log' ? 'Run the fuel log report' : 'Execute Query Statement' }}</h3>
                            <p class="text-slate-400 max-w-xs mx-auto mt-2 text-[11px] leading-relaxed">
                                <template v-if="reportType === 'fuel_log'">Choose a date range and select Run report to see refueling entries.</template>
                                <template v-else-if="reportType === 'ledger'">Select a patron or account ledger, then click Execute Query to load the statement.</template>
                                <template v-else>Choose a report from the master list catalog pane, set smart filter query scopes, and click Execute to load database rows.</template>
                            </p>
                        </div>
                    </template>
                </div>

            </div>
        </div>

        <!-- Report Scheduling Modal -->
        <ReportScheduleModal :is-open="isScheduleModalOpen" :report-type="reportType"
            :report-params="currentReportParams" @close="isScheduleModalOpen = false" @saved="fetchSchedules" />

        <!-- Premium Share Report Dialog -->
        <Dialog v-model:visible="showShareModal" modal header="Share Report" :style="{ width: '450px' }"
            class="premium-dialog">
            <div class="p-2">
                <p class="text-xs text-slate-500 mb-4">
                    Generate a secure, read-only link to share this report with your customer.
                </p>

                <!-- Expiry Options -->
                <div class="mb-5">
                    <label class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block mb-2">Link
                        Expiry</label>
                    <div class="grid grid-cols-4 gap-2">
                        <button v-for="opt in [
                            { label: '1 Day', value: '1' },
                            { label: '7 Days', value: '7' },
                            { label: '30 Days', value: '30' },
                            { label: 'Never', value: '0' }
                        ]" :key="opt.value" type="button" @click="shareExpiry = opt.value"
                            class="px-2 py-2 text-xs font-semibold rounded-lg border text-center transition-all" :class="[
                                shareExpiry === opt.value
                                    ? 'bg-indigo-50 border-indigo-500 text-indigo-700'
                                    : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100'
                            ]">
                            {{ opt.label }}
                        </button>
                    </div>
                </div>

                <!-- Action Button or Generated Link Display -->
                <div v-if="!shareLink" class="mt-6 flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="showShareModal = false"
                        class="px-4 py-2 text-xs font-bold text-slate-600 hover:text-slate-800 bg-slate-100 hover:bg-slate-200 rounded-lg transition-all">
                        Cancel
                    </button>
                    <button type="button" @click="generateShareLink" :disabled="isGeneratingLink"
                        class="px-4 py-2 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 rounded-lg transition-all flex items-center gap-1.5 shadow-sm">
                        <span v-if="isGeneratingLink"
                            class="w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                        <i v-else class="pi pi-link text-xs"></i>
                        Generate Link
                    </button>
                </div>

                <div v-else class="mt-6 space-y-4 animate-in fade-in duration-200">
                    <!-- Link Textbox -->
                    <div>
                        <label class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block mb-1.5">Secure
                            Share
                            Link</label>
                        <div class="flex gap-2">
                            <input type="text" readonly :value="shareLink"
                                class="flex-1 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 text-xs text-slate-600 dark:text-slate-300 font-mono focus:outline-none" />
                            <button @click="copyShareLink"
                                class="px-3 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-lg text-xs font-bold flex items-center gap-1 transition-all">
                                <i class="pi pi-copy"></i>
                                Copy
                            </button>
                        </div>
                    </div>

                    <!-- Social Share Action Buttons -->
                    <div class="pt-4 border-t border-slate-100 dark:border-slate-700 flex gap-2">
                        <button @click="shareWhatsApp"
                            class="flex-1 py-2 px-3 bg-emerald-500 hover:bg-emerald-600 text-white font-bold rounded-lg text-xs flex items-center justify-center gap-1.5 transition-all shadow-sm">
                            <i class="pi pi-whatsapp text-sm"></i>
                            WhatsApp
                        </button>
                        <button @click="shareEmail"
                            class="flex-1 py-2 px-3 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-lg text-xs flex items-center justify-center gap-1.5 transition-all shadow-sm">
                            <i class="pi pi-envelope text-sm"></i>
                            Email
                        </button>
                    </div>
                </div>
            </div>
        </Dialog>
    </AppLayout>
</template>

<style scoped>
.report-catalog-scroll {
    scrollbar-width: thin;
    scrollbar-color: #cbd5e1 transparent;
}
.report-search::-webkit-search-cancel-button {
    display: none;
}
@media print {
    .no-print {
        display: none !important;
    }

    body {
        background: white !important;
        margin: 0;
        padding: 0;
    }

    .max-w-7xl {
        max-width: 100% !important;
    }
}
</style>
