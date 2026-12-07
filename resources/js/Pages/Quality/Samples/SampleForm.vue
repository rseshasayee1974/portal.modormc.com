<script setup lang="ts">
import { usePermissions } from '@/Composables/usePermissions';
import { entityToday, entityLocaleDate, entityAddDays } from '@/Utils/entityDateTime';
import { useForm, Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { ref, computed, watch, nextTick, onUnmounted, useId } from 'vue';
import BaseInput from '@/Components/Base/BaseInput.vue';
import BaseSelect from '@/Components/Base/BaseSelect.vue';
import BaseField from '@/Components/Base/BaseField.vue';
import MultiSelect from 'primevue/multiselect';
import BaseDatePicker from '@/Components/Base/BaseDatePicker.vue';
import BaseDataTable from '@/Components/Base/BaseDataTable.vue';
import BaseButton from '@/Components/Base/BaseButton.vue';
import BaseDeleteButton from '@/Components/Base/BaseDeleteButton.vue';
import Column from 'primevue/column';
import Popover from 'primevue/popover';
import Button from 'primevue/button';

const props = defineProps<{
    directory?: { page: number; total: number; entries: any[] };
    filters?: { age?: number; status?: string; search?: string };
    supportedTestAges?: number[];
    sample?: any;
    additionalSamples?: any[];
    isEditing?: boolean;
    embedded?: boolean;
    concreteGrades?: any[];
    materials?: any[];
    customers?: any[];
    dispatches?: any[];
    batches?: any[];
    salesOrders?: any[];
    usedBatchIds?: number[];
    usedDispatchIds?: number[];
    testTypes?: any[];
    personnels?: any[];
}>();

const { can } = usePermissions();
const canCreateTests = computed(() => can('QC_TEST.CREATE'));
const canCreateSamples = computed(() => can('QC_SAMPLE.CREATE') && canCreateTests.value);

const emit = defineEmits<{
    (e: 'saved'): void;
    (e: 'cancel'): void;
}>();

const initialOrder = props.sample && (props.salesOrders || []).find(order =>
    order.dispatches?.some((dispatch: any) =>
        dispatch.id == props.sample.dispatch_id ||
        (props.sample.batch_id != null && dispatch.batch_id == props.sample.batch_id)) ||
    (props.sample.batch?.sales_order_id != null && order.id == props.sample.batch.sales_order_id));
const initialDispatch = initialOrder?.dispatches?.find((dispatch: any) => dispatch.id == props.sample?.dispatch_id)
    || initialOrder?.dispatches?.find((dispatch: any) => dispatch.batch_id == props.sample?.batch_id);
const initialKey = initialDispatch ? `dispatch:${initialDispatch.id}` : null;
const form = useForm({
    execute_after_create: false,
    additional_sample: false,
    test_type_id: null as number | null,
    sales_order_id: initialOrder?.id || null,
    source_keys: initialKey ? [initialKey] : [] as string[],
    sample_date: props.sample?.sample_date ? props.sample.sample_date.substring(0, 10) : entityToday(),
    tested_by: props.sample?.tested_by || null,
    concrete_grade_id: props.sample?.concrete_grade_id || null,
    material_id: props.sample?.material_id || null,
    dispatch_id: props.sample?.dispatch_id || null,
    batch_id: props.sample?.batch_id || null,
    customer_id: props.sample?.customer_id || null,
    truck_no: props.sample?.truck_no || '',
    site_name: props.sample?.site_name || '',
    source_location: props.sample?.source_location || 'Batching Plant Discharge',
    slump_mm: props.sample?.slump_mm ?? 120,
    concrete_temp_c: props.sample?.concrete_temp_c ?? 28.0,
    ambient_temp_c: props.sample?.ambient_temp_c ?? 32.0,
    specimen_size: props.sample?.specimen_size || '150x150x150 mm',
    specimen_count: props.sample?.specimen_count || 3,
    curing_tank_id: props.sample?.curing_tank_id || 'Tank-1 (27±2°C)',
    sample_quantity: props.sample?.sample_quantity || '3 Cubes',
    // Hardened concrete testing (casting details)
    sample_origin: (props.sample ? props.sample.sample_origin ?? null : 'plant') as string | null,
    pour_quantity_m3: props.sample?.pour_quantity_m3 ?? '',
    structure_element: props.sample?.structure_element || '',
    cast_by_personnel_id: props.sample?.cast_by_personnel_id ?? null,
    // Fresh concrete readings (IS 1199)
    specified_slump_mm: props.sample?.specified_slump_mm ?? '',
    fresh_density_kg_m3: props.sample?.fresh_density_kg_m3 ?? '',
    air_content_pct: props.sample?.air_content_pct ?? '',
    air_entrained: Boolean(props.sample?.air_entrained),
    schedule_milestones: [] as number[],
    test_type_ids: props.sample?.tests ? props.sample.tests.map((t: any) => t.test_type_id) : [],
    status: props.sample?.status || 'pending_test',
    remarks: props.sample?.remarks || '',
});

// Dropdown options
const personnelOptions = computed(() => {
    return (props.personnels || []).map((p: any) => {
        const name = p.label || `${p.first_name || ''} ${p.last_name || ''}`.trim();
        const code = p.employee_code ? ` (${p.employee_code})` : '';
        return {
            label: name.includes('(') ? name : `${name}${code}`,
            value: p.id || p.value,
        };
    });
});
const parameterAge = (parameter: any): number | null => {
    if (parameter.is_active === false || parameter.is_active === 0 || parameter.is_active === '0') return null;
    for (const value of [parameter.name, parameter.code, parameter.default_value]) {
        const match = String(value ?? '').match(/(?:^|[^\d])(\d+)\s*[-_]?\s*(?:days?|d)\b/i);
        if (match) {
            const age = Number(match[1]);
            return age > 0 && age <= 36500 ? age : null;
        }
    }
    const context = `${parameter.name ?? ''} ${parameter.code ?? ''} ${parameter.unit ?? ''}`;
    const age = Number(parameter.default_value);
    return /\bage\b|days?|^d$/i.test(context) && Number.isInteger(age) && age > 0 && age <= 36500 ? age : null;
};
const testAges = (type: any): number[] => [...new Set<number>((type?.parameters || [])
    .map(parameterAge).filter((age: number | null): age is number => age !== null))].sort((a, b) => a - b);
const supportedTestAges = computed(() => [...new Set<number>([
    ...(props.supportedTestAges || []),
    ...(props.testTypes || []).flatMap(testAges),
])].sort((a, b) => a - b));
const ageFilter = ref<number | null>(null);
const statusFilter = ref('All');
const statusOptions = [
    { label: 'All statuses', value: 'All' },
    { label: 'Not sampled', value: 'not_sampled' },
    { label: 'Pending', value: 'pending' },
    { label: 'Passed', value: 'pass' },
    { label: 'Failed', value: 'fail' },
    { label: 'Hold', value: 'hold' },
    { label: 'Retest', value: 'retest' },
];
const loadSearch = ref('');
const tableFirst = ref(0);
watch(() => [props.directory, props.filters], () => {
    ageFilter.value = props.filters?.age ? Number(props.filters.age) : null;
    statusFilter.value = props.filters?.status || 'All';
    loadSearch.value = props.filters?.search || '';
    tableFirst.value = ((props.directory?.page || 1) - 1) * 30;
}, { immediate: true });
let searchTimer: ReturnType<typeof setTimeout>;
let cancelVisit: (() => void) | undefined;
function loadPage(page: number, delay = 0) {
    clearTimeout(searchTimer);
    cancelVisit?.();
    searchTimer = setTimeout(() => {
        router.get(route('quality.samples.index'), {
            page, search: loadSearch.value.trim() || undefined, age: ageFilter.value ?? undefined,
            status: statusFilter.value === 'All' ? undefined : statusFilter.value,
        }, {
            only: ['directory', 'filters', 'salesOrders', 'additionalSamples'], preserveScroll: true, preserveState: true,
            replace: delay > 0, showProgress: false,
            onCancelToken: token => { cancelVisit = () => token.cancel(); },
            onFinish: () => { cancelVisit = undefined; },
            onSuccess: () => { closeEditor(); },
        });
    }, delay);
}
onUnmounted(() => { clearTimeout(searchTimer); cancelVisit?.(); });
const ageOptions = computed(() => [
    { label: 'All ages', value: null },
    ...supportedTestAges.value.map(age => ({ label: `${age} ${age === 1 ? 'day' : 'days'}`, value: age })),
]);
const currentAge = (value?: string) => {
    if (!value) return null;
    const calendarDay = (date: string) => {
        const [year, month, day] = date.split('-').map(Number);
        return Date.UTC(year, month - 1, day);
    };
    const days = Math.floor((calendarDay(entityToday()) - calendarDay(entityToday(value))) / 86400000);
    return Number.isFinite(days) ? days : null;
};
const isDispatched = (dispatch: any) => dispatch?.dispatch_time && dispatch?.dispatch_no
    && !['Draft', 'Loading', 'Cancelled'].includes(dispatch.dispatch_status);
const sourceRows = (orders: any[] = [], samples: any[] = []) => [...orders.flatMap(order =>
    (order.dispatches || []).filter(isDispatched).map((dispatch: any) => {
        const batch = dispatch.batch;
        const sample = dispatch.quality_sample || batch?.quality_sample;
        const key = `dispatch:${dispatch.id}`;
        return {
            key, order, batch, dispatch, sample,
            age: dispatch.qc_due_age ?? currentAge(dispatch.dispatch_time),
            cancelled: Number(batch?.status) === 5,
        };
    })
), ...samples.map(sample => ({
    key: `sample:${sample.id}`, sample, batch: sample.batch,
    dispatch: sample.dispatch || {},
    order: { id: sample.dispatch?.sales_order_id, customer_id: sample.customer_id, customer: sample.customer, site: { name: sample.site_name } },
    age: currentAge(sample.dispatch?.dispatch_time),
    cancelled: Number(sample.batch?.status) === 5 || sample.dispatch?.dispatch_status === 'Cancelled',
}))];
const productionRows = computed(() => sourceRows(props.salesOrders, props.additionalSamples));
const filteredRows = computed(() => {
    const sources = new Map(productionRows.value.map(row => [row.key, row]));
    return (props.directory?.entries || []).flatMap(entry => {
        const sourceKey = entry.dispatch_id ? `dispatch:${entry.dispatch_id}` : `sample:${entry.sample_id}`;
        const source = sources.get(sourceKey);
        if (!source) return [];
        const test = source.sample?.tests?.find((item: any) => item.id == entry.test_id);
        return [{ ...source, sourceKey, key: test ? `${sourceKey}:test:${test.id}` : sourceKey, test }];
    });
});
const invoiceNumber = (row: any) => row.dispatch?.invoice_status?.invoice?.invoice_number || row.dispatch?.invoice_status?.invoice_number || 'Not invoiced';
const fieldTechnician = (row: any) => personnelOptions.value.find(person => person.value == row.sample?.tested_by)?.label
    || [row.sample?.tester?.first_name, row.sample?.tester?.last_name].filter(Boolean).join(' ') || '-';
const formMode = ref<'create' | 'edit'>(props.isEditing ? 'edit' : 'create');
const editing = computed(() => formMode.value === 'edit');
const editorSource = ref<any>(null);
const editingSample = ref<any>(props.sample || null);
const sourceKey = ref<string | null>(initialKey);
const editorId = useId();
const editorElement = ref<HTMLElement | null>(null);
const activeRowKey = computed(() => editing.value ? editorSource.value?.key : null);
const targetId = (key?: string) => key ? editorId + '-row-' + key : editorId + '-create';
const mountedRowKey = ref<string | null>(null);
watch(activeRowKey, async key => {
    mountedRowKey.value = null;
    if (key) {
        // PrimeVue creates the expansion cell after the row state updates.
        await nextTick();
        if (activeRowKey.value !== key) return;
        mountedRowKey.value = key;
        await nextTick();
        if (activeRowKey.value === key) editorElement.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
});
const expandedRows = computed(() => activeRowKey.value ? { [activeRowKey.value]: true } : {});
const defaults = form.data();
const preferredTestType = () => (props.testTypes || []).find(type => /compressive/i.test(type.name))?.id || props.testTypes?.[0]?.id || null;
form.test_type_id = preferredTestType();
const testTypeOptions = computed(() => (props.testTypes || []).map(type => ({ label: type.name, value: type.id })));
const ageOptionsForTest = computed(() => testAges((props.testTypes || []).find(type => type.id == form.test_type_id))
    .map(age => ({ label: `${age} ${age === 1 ? 'day' : 'days'}`, value: age })));
watch(ageOptionsForTest, options => {
    if (editing.value) return;
    const valid = form.schedule_milestones.filter(age => options.some(option => option.value === age));
    form.schedule_milestones = valid.length ? valid : options.length ? [options[0].value] : [];
}, { immediate: true });
const pickerRows = ref<any[] | null>(null);
const pickerPage = ref(1);
const pickerTotal = ref(0);
const pickerSearch = ref('');
const pickerError = ref('');
let pickerRequest: AbortController | undefined;
let pickerTimer: ReturnType<typeof setTimeout>;
function findSources(page: number, delay = 0) {
    clearTimeout(pickerTimer);
    pickerRequest?.abort();
    pickerTimer = setTimeout(async () => {
        const request = new AbortController();
        pickerRequest = request;
        pickerError.value = '';
        try {
            const { data } = await axios.get(route('quality.samples.sources'), {
                params: { search: pickerSearch.value.trim(), page }, signal: request.signal,
            });
            if (request.signal.aborted) return;
            pickerRows.value = sourceRows(data.salesOrders, data.additionalSamples);
            pickerPage.value = data.directory.page;
            pickerTotal.value = data.directory.total;
        } catch {
            if (!request.signal.aborted) pickerError.value = 'Could not load sources. Please try again.';
        }
    }, delay);
}
onUnmounted(() => { clearTimeout(pickerTimer); pickerRequest?.abort(); });
const selectableSources = computed(() => {
    const rows = pickerRows.value ?? productionRows.value;
    const selected = editorSource.value;
    return selected && !rows.some(row => row.key === sourceKey.value)
        ? [{ ...selected, key: sourceKey.value }, ...rows] : rows;
});
const sourceOptions = computed(() => selectableSources.value.filter(row => !row.cancelled).map(row => ({
    value: row.key,
    label: 'DP-' + (row.dispatch?.dispatch_no || row.sample?.sample_no || '') + ' (' + (row.order?.customer?.legal_name || '') + ')',
})));
const existingSample = computed(() => editorSource.value?.sample);
const metadataReadOnly = computed(() => !editing.value && !!existingSample.value);
const readOnlySampleFields = computed(() => [
    { label: 'Casting date', value: form.sample_date ? entityLocaleDate(form.sample_date) : '', icon: 'pi pi-calendar' },
    { label: 'Field technician', value: personnelOptions.value.find(person => person.value == form.tested_by)?.label || '', icon: 'pi pi-user' },
    { label: 'Project / Site', value: form.site_name, icon: 'pi pi-map-marker' },
    { label: 'Truck number', value: form.truck_no, icon: 'pi pi-truck' },
    { label: 'Slump (mm)', value: form.slump_mm, icon: 'pi pi-chart-bar' },
    { label: 'Sampling point', value: form.source_location, icon: 'pi pi-map-marker' },
    { label: 'Concrete temp (C)', value: form.concrete_temp_c, icon: 'pi pi-sun' },
    { label: 'Ambient temp (C)', value: form.ambient_temp_c, icon: 'pi pi-sun' },
    { label: 'Mould size', value: form.specimen_size, icon: 'pi pi-box' },
    { label: 'Curing tank', value: form.curing_tank_id, icon: 'pi pi-inbox' },
    { label: 'Specimens per load', value: form.specimen_count, icon: 'pi pi-th-large' },
    { label: 'Sample quantity', value: form.sample_quantity, icon: 'pi pi-box' },
]);
const sampleTests = ref<any[]>([]);
const testsLoading = ref(false);
const testsError = ref('');
const testsRetry = ref(0);
watch([() => editingSample.value?.id, testsRetry], async ([id], _, onCleanup) => {
    sampleTests.value = editingSample.value?.tests || [];
    testsError.value = '';
    testsLoading.value = !!(props.directory && id);
    if (!testsLoading.value) return;
    const request = new AbortController();
    onCleanup(() => request.abort());
    try {
        const { data } = await axios.get(route('quality.samples.test-summary', id), { signal: request.signal });
        if (!request.signal.aborted) sampleTests.value = data;
    } catch {
        if (!request.signal.aborted) testsError.value = 'Could not load the test history. Retry';
    } finally {
        if (!request.signal.aborted) testsLoading.value = false;
    }
}, { immediate: true });
const existingTest = computed(() => !editing.value && sampleTests.value.find(test => test.test_type_id == form.test_type_id && form.schedule_milestones.includes(Number(test.age_days))));
const laboratoryTests = computed(() => sampleTests.value.filter(test => supportedTestAges.value.includes(Number(test.age_days))));
const milestoneError = computed(() => Object.entries(form.errors).find(([key]) => key === 'schedule_milestones' || key.startsWith('schedule_milestones.') || key === 'age_days')?.[1]);
const scheduledDate = computed(() => {
    const origin = editorSource.value?.dispatch.dispatch_time || editingSample.value?.dispatch?.dispatch_time || form.sample_date;
    if (!origin) return '';
    return [...form.schedule_milestones].sort((a, b) => a - b).map(age => {
        return `${age}D: ${entityLocaleDate(entityAddDays(origin, Number(age)))}`;
    }).join(' / ');
});
const sourceDetails = computed(() => [
    { label: 'Load / Sample', value: editorSource.value?.dispatch?.dispatch_no || editingSample.value?.sample_no || '-', icon: 'pi pi-truck', accent: false },
    { label: 'Account name', value: editorSource.value?.order?.customer?.legal_name || editingSample.value?.customer?.legal_name || '-', icon: 'pi pi-building', accent: false },
    { label: 'Invoice', value: editorSource.value ? invoiceNumber(editorSource.value) : '-', icon: 'pi pi-file', accent: false },
    { label: 'Grade / Material', value: (props.concreteGrades || []).find(grade => grade.id == form.concrete_grade_id)?.name || editingSample.value?.material?.title || '-', icon: 'pi pi-box', accent: true },
    { label: 'Project / Site', value: form.site_name || '-', icon: 'pi pi-map-marker', accent: false },
    { label: 'Truck number', value: form.truck_no || '-', icon: 'pi pi-truck', accent: false },
    // { label: 'Sample number', value: editingSample.value?.sample_no || 'Generated on save', icon: 'pi pi-hashtag', accent: true },
    ...(!editing.value ? [{ label: 'Scheduled testing dates', value: scheduledDate.value || '-', icon: 'pi pi-calendar', accent: true }] : []),
]);
const loadSource = (row?: any) => {
    form.reset();
    form.clearErrors();
    form.test_type_id = preferredTestType();
    const preferredAge = Number(row?.test?.age_days || ageFilter.value || row?.age);
    const ages = ageOptionsForTest.value.map(option => option.value);
    form.schedule_milestones = ages.includes(preferredAge) ? [preferredAge] : ages.length ? [ages[0]] : [];
    editorSource.value = row || null;
    editingSample.value = row?.sample || null;
    if (!row) return;
    for (const key of Object.keys(defaults)) {
        if (row.sample?.[key] != null) (form as any)[key] = row.sample[key];
    }
    form.sales_order_id = row.order.id || null;
    form.source_keys = [row.sample?.dispatch_id ? 'dispatch:' + row.sample.dispatch_id : row.sourceKey || row.key];
    form.sample_date = entityToday(row.sample?.sample_date || row.dispatch.dispatch_time);
    form.batch_id = row.sample?.batch_id || row.batch?.id || null;
    form.dispatch_id = row.sample?.dispatch_id || row.dispatch.id || null;
    form.customer_id = row.sample?.customer_id || row.order.customer_id || null;
    form.concrete_grade_id = row.sample?.concrete_grade_id || row.dispatch.mix_design?.concrete_grade_id || row.order.mix_design?.concrete_grade_id || null;
    form.site_name = row.sample?.site_name || row.dispatch.unload_site?.name || row.order.site?.name || '';
    form.truck_no = row.sample?.truck_no || row.dispatch.truck?.registration || '';
    // Older samples have no origin recorded; keep it empty rather than assuming the plant.
    if (row.sample && row.sample.sample_origin == null) form.sample_origin = null;
};

// Fresh concrete checks (mirrors FreshConcreteCheckService; limits from config/qc_hardened.php).
const freshLimits = computed<any>(() => (usePage().props as any).freshLimits ?? null);
const numberOrNull = (v: any) => (v === null || v === undefined || v === '' || Number.isNaN(Number(v)) ? null : Number(v));
const freshChecks = computed(() => {
    const l = freshLimits.value;
    if (!l) return [];
    const slump = numberOrNull(form.slump_mm);
    const specified = numberOrNull(form.specified_slump_mm);
    const temp = numberOrNull(form.concrete_temp_c);
    const density = numberOrNull(form.fresh_density_kg_m3);
    const air = numberOrNull(form.air_content_pct);
    const within = (v: number, min: number, max: number) => v >= min - 1e-9 && v <= max + 1e-9;
    return [
        {
            label: 'Slump', value: slump, unit: 'mm',
            limit: specified !== null ? `${specified} ± ${l.slump_tolerance_mm} mm` : 'enter specified slump',
            status: slump === null || specified === null ? 'not_checked' : Math.abs(slump - specified) <= l.slump_tolerance_mm + 1e-9 ? 'pass' : 'fail',
        },
        {
            label: 'Temperature', value: temp, unit: '°C', limit: `≤ ${l.max_concrete_temp_c} °C`,
            status: temp === null ? 'not_checked' : temp <= l.max_concrete_temp_c + 1e-9 ? 'pass' : 'fail',
        },
        {
            label: 'Wet density', value: density, unit: 'kg/m³', limit: `${l.density_kg_m3.min}–${l.density_kg_m3.max} kg/m³`,
            status: density === null ? 'not_checked' : within(density, l.density_kg_m3.min, l.density_kg_m3.max) ? 'pass' : 'fail',
        },
        {
            label: 'Air content', value: air, unit: '%',
            limit: form.air_entrained ? `${l.air_entrained_pct.min}–${l.air_entrained_pct.max} %` : `≤ ${l.max_air_pct} %`,
            status: air === null ? 'not_checked'
                : form.air_entrained ? (within(air, l.air_entrained_pct.min, l.air_entrained_pct.max) ? 'pass' : 'fail')
                    : air <= l.max_air_pct + 1e-9 ? 'pass' : 'fail',
        },
    ];
});
const freshStatusMeta: Record<string, { label: string; icon: string; cls: string }> = {
    pass: { label: 'Within limit', icon: 'pi pi-check-circle', cls: 'text-emerald-700 dark:text-emerald-300' },
    fail: { label: 'Outside limit', icon: 'pi pi-times-circle', cls: 'text-rose-700 dark:text-rose-300' },
    not_checked: { label: 'Not checked', icon: 'pi pi-minus-circle', cls: 'text-slate-500 dark:text-slate-400' },
};

// IS 456 cl 15.2.2 sampling requirement for the pour of the selected dispatch.
const samplingRequirement = ref<any | null>(null);
const sampleOriginOptions = [
    { label: 'Plant', value: 'plant' },
    { label: 'Site', value: 'site' },
    { label: 'In-situ (core / NDT)', value: 'in_situ' },
];
let requirementRequest = 0;
watch(() => form.dispatch_id, async (dispatchId) => {
    const request = ++requirementRequest;
    samplingRequirement.value = null;
    if (!dispatchId || !can('QC_SAMPLE.VIEW')) return;
    try {
        const { data } = await axios.get(route('quality.hardened.sampling-requirement'), { params: { dispatch_id: dispatchId } });
        if (request === requirementRequest) samplingRequirement.value = data;
    } catch {
        // The requirement is advisory; the form keeps working without it.
    }
}, { immediate: true });
watch(sourceKey, key => {
    if (!editing.value) loadSource(selectableSources.value.find(row => row.key === key));
}, { flush: 'sync' });
const scrollToForm = async () => {
    await nextTick();
    editorElement.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};
const openCreateTest = (row?: any) => {
    formMode.value = 'create';
    sourceKey.value = row?.sourceKey || row?.key || null;
    loadSource(row);
    if (props.directory) { pickerSearch.value = ''; findSources(1); }
    void scrollToForm();
};
const canAddAnotherSample = (row: any) => canCreateSamples.value && !!row?.sample && !!row.dispatch?.id && !row.cancelled;
const startAdditionalSample = (row: any) => {
    if (!canAddAnotherSample(row)) return;
    formMode.value = 'create';
    sourceKey.value = row.sourceKey || row.key;
    loadSource({ ...row, sourceKey: 'dispatch:' + row.dispatch.id, sample: null, test: null });
    form.concrete_grade_id ??= row.sample.concrete_grade_id;
    form.truck_no ||= row.sample.truck_no || '';
    form.additional_sample = true;
    void scrollToForm();
};
const openEditor = (row: any) => {
    formMode.value = 'edit';
    loadSource(row);
    if (!filteredRows.value.some((entry: any) => entry.key === row.key)) {
        ageFilter.value = null;
        statusFilter.value = 'All';
        loadSearch.value = '';
    }
};
const closeEditor = () => {
    if (props.isEditing) emit('cancel');
    else {
        formMode.value = 'create';
        sourceKey.value = null;
        loadSource();
    }
};
const toggleEditor = (row: any) => {
    if (!row.sample || !can('QC_SAMPLE.UPDATE')) return;
    if (activeRowKey.value === row.key) closeEditor();
    else openEditor(row);
};
const mouldOptions = [
    { label: '150 x 150 x 150 mm', value: '150x150x150 mm' },
    { label: '100 x 100 x 100 mm', value: '100x100x100 mm' },
    { label: '70.6 x 70.6 x 70.6 mm', value: '70.6x70.6x70.6 mm' },
];
const samplingPointOptions = ['Batching Plant Discharge', 'Transit Mixer (TM) Chute', 'Pump Outlet at Site', 'Formwork / Placing Point', 'Other'].map(value => ({ label: value, value }));
const rowStatus = (row: any) => row.cancelled ? 'Cancelled' : row.test?.overall_status || (row.sample ? 'No test' : 'Not sampled');
const canDownloadReport = (row: any) => {
    const type = (props.testTypes || []).find(type => type.id == row.test?.test_type_id);
    const name = `${type?.name || ''} ${type?.code || ''}`.toLowerCase();
    return ['pass', 'fail', 'retest'].includes(row.test?.overall_status)
        && !/flexur|slump|tensile|beam|cement|aggregate/.test(name)
        && (type?.category === 'Concrete' || /cube|compressive/.test(name));
};
const actionPopover = ref<InstanceType<typeof Popover> | null>(null);
const actionRow = ref<any>(null);
const openActions = (event: Event, row: any) => {
    actionRow.value = row;
    actionPopover.value?.toggle(event);
};
const editAction = () => {
    if (actionRow.value?.sample) openEditor(actionRow.value);
    actionPopover.value?.hide();
};
const executeAction = () => {
    if (actionRow.value && !actionRow.value.test) openCreateTest(actionRow.value);
    actionPopover.value?.hide();
};
const statusClass = (row: any) => ({
    pass: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
    fail: 'bg-rose-50 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300',
    retest: 'bg-tangerine-50 text-tangerine-700 dark:bg-tangerine-900/40 dark:text-tangerine-300',
} as Record<string, string>)[row.test?.overall_status as string] || 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300';
const submit = () => {
    if (testsLoading.value || testsError.value) return;
    const success = () => emit('saved');
    if (editing.value) {
        form.transform(data => {
            const { schedule_milestones, test_type_ids, test_type_id, execute_after_create, additional_sample, ...metadata } = data;
            if (metadata.sales_order_id) return metadata;
            const { sales_order_id, source_keys, ...details } = metadata;
            return details;
        }).put(route('quality.samples.update', editingSample.value.id), { preserveScroll: true, onSuccess: success });
    } else if (existingSample.value) {
        form.transform(data => ({ sample_id: existingSample.value.id, test_type_id: data.test_type_id, schedule_milestones: data.schedule_milestones, remarks: data.remarks }))
            .post(route('quality.tests.store'), { onSuccess: success });
    } else {
        if (!sourceKey.value) return;
        form.transform(({ sales_order_id, source_keys, ...data }) => ({ ...data,
            ...(data.additional_sample && !sales_order_id ? {} : { sales_order_id, source_keys }),
            test_type_ids: data.test_type_id ? [data.test_type_id] : [], schedule_milestones: data.schedule_milestones, execute_after_create: true }))
            .post(route('quality.samples.store'), { onSuccess: success });
    }
};
</script>

<template>
    <div class="sample-form min-w-0 space-y-4 text-sm text-slate-700 dark:text-slate-200">
        <div :id="targetId()" class="min-w-0"></div>

        <div v-if="!isEditing" class="min-w-0">
            <BaseDataTable :value="filteredRows" dataKey="key" paginator lazy :rows="30" :totalRecords="directory?.total ?? 0"
                :rowsPerPageOptions="[30]" :first="tableFirst"
                @page="loadPage($event.page + 1)" :stripedRows="true"
                :expandedRows="expandedRows" :expandOnRowClick="false"
                :rowClass="(row: any) => [row.cancelled ? 'opacity-60' : '', row.key === activeRowKey ? 'qc-active-row' : ''].join(' ')"
                :showAdvancedFilter="false" heading="Concrete Test Directory" headingIcon="ListBulletIcon" showSerial
                class="qc-production-table">
                <template #toolbar>
                    <div class="flex flex-wrap items-center gap-3">
                        <BaseInput v-model="loadSearch" :maxlength="200" @update:modelValue="loadPage(1, 300)" placeholder="Search dispatch, sample or customer"
                            aria-label="Search concrete tests" class="w-full sm:w-64" />
                        <BaseSelect v-model="ageFilter" @update:modelValue="loadPage(1)" :options="ageOptions" optionLabel="label" optionValue="value"
                            placeholder="Test age" aria-label="Filter test age" class="w-36" />
                        <BaseSelect v-model="statusFilter" @update:modelValue="loadPage(1)" :options="statusOptions" optionLabel="label"
                            optionValue="value" aria-label="Filter status" class="w-36" />
                        <!-- <BaseButton type="button" v-if="canCreateTests" label="New test" icon="pi pi-plus" @click="openCreateTest()" /> -->
                    </div>
                </template>
                <Column header="Test / Sample" style="min-width: 190px">
                    <template #body="{ data }">
                        <button v-if="data.sample && can('QC_SAMPLE.UPDATE')" type="button"
                            class="mb-1 flex items-center gap-1 rounded px-1 py-1 text-xs font-semibold text-indigo-700 hover:underline dark:text-indigo-300"
                            :aria-expanded="activeRowKey === data.key" @click.stop="toggleEditor(data)">
                            <i :class="activeRowKey === data.key ? 'pi pi-chevron-down' : 'pi pi-chevron-right'" aria-hidden="true"></i>
                            {{ activeRowKey === data.key ? 'Close editor' : 'Edit sample' }}
                        </button>
                        <Link v-if="data.test" :href="route('quality.tests.execute', data.test.id)"
                            class="block font-medium text-indigo-600 hover:text-indigo-700 hover:underline dark:text-indigo-300 dark:hover:text-indigo-200">
                            {{ data.test.test_no }}</Link>
                        <span v-else class="text-slate-500">{{ data.sample?.sample_no || data.dispatch.dispatch_no
                        }}</span>
                        <span class="mt-2 inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-bold capitalize"
                            :class="statusClass(data)">{{ rowStatus(data) }}</span>

                    </template>
                </Column>
                <Column header="Account / Invoice" style="min-width: 200px">
                    <template #body="{ data }">
                        <p class="font-medium text-slate-800 dark:text-slate-100">{{ data.order.customer?.legal_name ||
                            '-' }}</p>
                        <p class="mt-1 text-xxs text-slate-500">{{ data.dispatch.id ? invoiceNumber(data) : '-' }}</p>
                    </template>
                </Column>
                <Column header="Grade / Age" style="min-width: 120px">
                    <template #body="{ data }">
                        <p class="font-medium">{{ data.sample?.concrete_grade?.name ||
                            data.dispatch.mix_design?.concrete_grade?.name ||
                            data.order.mix_design?.concrete_grade?.name || data.sample?.material?.title || '-' }}</p>
                        <p class="mt-1 text-xxs text-slate-500">{{ data.test ? (data.test.age_days ? data.test.age_days + 'D test' : data.test.test_type?.name || 'Material test') : data.age
                            === null ? '-' : data.age + 'd old' }}</p>
                    </template>
                </Column>
                <Column header="Dispatch / Due date" style="min-width: 180px">
                    <template #body="{ data }">
                        <p>{{ entityLocaleDate(data.dispatch.dispatch_time) }}</p>
                        <p v-if="data.test" class="mt-1 text-xxs text-slate-500">Scheduled {{
                            entityLocaleDate(data.test.scheduled_date) }}</p>
                        <p v-else-if="supportedTestAges.includes(data.age)" class="mt-1 text-xxs text-slate-500">Due
                            today <span class="text-indigo-600 font-bold text-xs">{{
                                data.age
                            }}D</span></p>
                    </template>
                </Column>
                <Column header="Field / Lab technician" style="min-width: 180px">
                    <template #body="{ data }">
                        <p>{{ fieldTechnician(data) }}</p>
                        <p class="mt-1 text-xxs text-slate-500">{{ data.test && (data.test.evaluated_at ||
                            data.test.overall_status !== 'pending') ? data.test.tester?.username || '-' : 'Not tested'
                        }}</p>
                    </template>
                </Column>
                <Column header="Actions" style="width: 60px">
                    <template #body="{ data }">
                        <Button type="button" icon="pi pi-ellipsis-v" text rounded severity="secondary"
                            aria-label="Test actions" aria-haspopup="true" aria-controls="sample-test-actions"
                            @click.stop="openActions($event, data)" />
                    </template>
                </Column>
                <template #expansion="{ data }">
                    <div :id="targetId(data.key)" class="min-w-0 p-3"></div>
                </template>
                <template #empty>
                    <p class="py-6 text-center text-sm text-slate-500">No 7-day, 15-day or 28-day loads or samples match
                        your filters.</p>
                </template>
            </BaseDataTable>
            <p class="mt-2 text-xxs text-slate-500">Only tests to perform exactly 7, 15 or 28 days after dispatch are
                listed.
                Completed tests and other ages are excluded.</p>
        </div>

        <Popover ref="actionPopover" id="sample-test-actions">
            <div v-if="actionRow" class="flex min-w-48 flex-col gap-1 text-sm text-slate-700 dark:text-slate-200">
                <p
                    class="border-b border-slate-100 px-3 py-2 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                    {{
                        actionRow.test?.test_no || actionRow.sample?.sample_no || actionRow.dispatch.dispatch_no }}</p>
                <button type="button" class="qc-menu-item" :disabled="!actionRow.sample || !can('QC_SAMPLE.UPDATE')"
                    @click="editAction"><i class="pi pi-pencil" aria-hidden="true"></i>Edit sample</button>
                <button v-if="canAddAnotherSample(actionRow)" type="button" class="qc-menu-item"
                    @click="startAdditionalSample(actionRow); actionPopover?.hide()"><i class="pi pi-plus" aria-hidden="true"></i>Add another sample for this load</button>
                <Link v-if="actionRow.test && can('QC_TEST.VIEW')"
                    :href="route('quality.tests.execute', { test: actionRow.test.id, view: 1 })" class="qc-menu-item"
                    @click="actionPopover?.hide()"><i class="pi pi-eye" aria-hidden="true"></i>View
                </Link>
                <button v-else type="button" class="qc-menu-item" disabled><i class="pi pi-eye"
                        aria-hidden="true"></i>View</button>
                <Link v-if="actionRow.test && can('QC_TEST.UPDATE')"
                    :href="route('quality.tests.execute', actionRow.test.id)" class="qc-menu-item"
                    @click="actionPopover?.hide()"><i
                        :class="actionRow.test.evaluated_at ? 'pi pi-pencil' : 'pi pi-play'" aria-hidden="true"></i>{{
                            actionRow.test.evaluated_at ? 'Edit results' : 'Execute test' }}</Link>
                <button v-else type="button"
                    :disabled="!!actionRow.test || !canCreateTests || (!actionRow.sample && !canCreateSamples)"
                    class="qc-menu-item" @click="executeAction"><i class="pi pi-play" aria-hidden="true"></i>Execute
                    test</button>
                <a v-if="canDownloadReport(actionRow) && can('QC_TEST.PDF')"
                    :href="route('quality.tests.cube-report-pdf', { test: actionRow.test.id, inline: 1 })"
                    target="_blank" rel="noopener" class="qc-menu-item" @click="actionPopover?.hide()"><i
                        class="pi pi-print" aria-hidden="true"></i>Print results</a>
                <button v-else type="button" class="qc-menu-item" disabled><i class="pi pi-print"
                        aria-hidden="true"></i>Print
                    results</button>
                <a v-if="actionRow.sample && can('QC_SAMPLE.VIEW')"
                    :href="route('quality.hardened.samples.labels', actionRow.sample.id)"
                    target="_blank" rel="noopener" class="qc-menu-item" @click="actionPopover?.hide()"><i
                        class="pi pi-qrcode" aria-hidden="true"></i>Print cube labels</a>
                <div class="border-t border-slate-100 pt-1">
                    <BaseDeleteButton v-if="actionRow.sample"
                        :disabled="!can(actionRow.test ? 'QC_TEST.DELETE' : 'QC_SAMPLE.DELETE')"
                        :url="actionRow.test ? route('quality.tests.destroy', actionRow.test.id) : route('quality.samples.destroy', actionRow.sample.id)"
                        :title="actionRow.test ? 'Delete test?' : 'Delete sample?'"
                        :text="actionRow.test ? 'Delete this test and retain its sample?' : 'Delete this sample?'"
                        :iconOnly="false" buttonText="Delete" class="!w-full !justify-start !border-0 !text-rose-600"
                        @success="actionPopover?.hide(); emit('saved')" />
                    <button v-else type="button" class="qc-menu-item text-rose-600" disabled><i class="pi pi-trash"
                            aria-hidden="true"></i>Delete</button>
                </div>
            </div>
        </Popover>

        <Teleport v-if="!activeRowKey || mountedRowKey === activeRowKey" defer :key="activeRowKey" :to="`[id='${targetId(activeRowKey)}']`">
            <section v-if="editing || canCreateTests" id="sample-create-editor" ref="editorElement"
                class="min-w-0 rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-3 p-5">
                    <div class="flex items-center gap-4">
                        <div class="rounded-xl bg-indigo-50 p-2.5 dark:bg-indigo-900/40">
                            <i class="pi pi-clipboard text-indigo-600 dark:text-indigo-300" aria-hidden="true"></i>
                        </div>
                        <div>
                            <h2 class="text-sm font-bold uppercase tracking-wider text-slate-800 dark:text-slate-100">{{
                                editing
                                    ? 'Edit sample' : 'Create sample & test' }}</h2>
                            <p class="text-[10px] font-medium tracking-tight text-slate-400">Record concrete samples and
                                manage
                                cube testing</p>
                        </div>
                    </div>
                    <span v-if="editingSample"
                        class="rounded-md border border-indigo-100 bg-indigo-50 px-2.5 py-1 text-xxs font-medium text-indigo-700 dark:border-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300">{{
                            editingSample.sample_no }}</span>
                </div>
                <form @submit.prevent="submit"
                    class="space-y-6 border-t border-slate-100 p-4 sm:p-6 dark:border-slate-800">
                    <p v-if="testsLoading" role="status">Loading test history…</p>
                    <button v-if="testsError" type="button" @click="testsRetry++">{{ testsError }}</button>

                    <div class="grid grid-cols-1 items-stretch gap-6 lg:grid-cols-12">
                        <!-- Left Column: Stacked vertically to match the height of Load Details & prevent text cutoff -->
                        <div v-if="!editing"
                            class="flex flex-col justify-between gap-4 sm:grid sm:grid-cols-3 lg:flex lg:col-span-4 lg:flex-col">
                            <BaseInput v-if="directory" v-model="pickerSearch" :maxlength="200" placeholder="Find a load or sample"
                                aria-label="Search all load and sample sources" @update:modelValue="findSources(1, 300)" />
                            <BaseSelect v-model="sourceKey" label="Load / Sample" required :options="sourceOptions"
                                optionLabel="label" optionValue="value" :filter="!directory" placeholder="Select a load or sample"
                                :error="form.errors.source_keys || form.errors.sample_id" />
                            <BaseButton v-if="canAddAnotherSample(editorSource)"
                                type="button" label="Add another sample for this load" severity="secondary" @click="startAdditionalSample(editorSource)" />
                            <div v-if="pickerTotal > 30" class="flex items-center gap-3">
                                <button type="button" :disabled="pickerPage <= 1" @click="findSources(pickerPage - 1)">Previous sources</button>
                                <span>{{ pickerPage }} / {{ Math.ceil(pickerTotal / 30) }}</span>
                                <button type="button" :disabled="pickerPage * 30 >= pickerTotal" @click="findSources(pickerPage + 1)">Next sources</button>
                            </div>
                            <button v-if="pickerError" type="button" @click="findSources(pickerPage)">{{ pickerError }}</button>
                            <BaseSelect v-model="form.test_type_id" label="Test type" required
                                :options="testTypeOptions" optionLabel="label" optionValue="value"
                                :error="form.errors.test_type_id || form.errors.test_type_ids" />
                            <BaseField label="Test ages" required :error="milestoneError"
                                :hint="ageOptionsForTest.length ? 'Select ages configured for this test type.' : 'No test ages configured in this test type’s active parameters.'">
                                <template #default="{ invalid, inputId }">
                                    <MultiSelect :inputId="inputId" v-model="form.schedule_milestones"
                                        :options="ageOptionsForTest" optionLabel="label" optionValue="value"
                                        display="chip" placeholder="Select test ages" :invalid="invalid"
                                        :disabled="!ageOptionsForTest.length"
                                        :maxSelectedLabels="3" class="w-full" />
                                </template>
                            </BaseField>
                        </div>

                        <!-- Right Column: Clean Load Details without field icons -->
                        <section :class="editing ? 'lg:col-span-12' : 'lg:col-span-8'"
                            class="flex flex-col rounded-xl border border-indigo-100 bg-indigo-50/40 p-5 dark:border-indigo-800/80 dark:bg-indigo-950/20"
                            aria-label="Read-only load details">
                            <!-- Clean Header (No truck/lock icons) -->
                            <div
                                class="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-indigo-100/80 pb-3 dark:border-indigo-800/60">
                                <h3
                                    class="text-xs font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-300">
                                    Load &amp; Batch Details
                                </h3>
                                <span
                                    class="rounded-md bg-indigo-100/70 px-2.5 py-0.5 text-[11px] font-medium text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-300">
                                    Read only
                                </span>
                            </div>

                            <div v-if="!sourceKey && !editing" class="flex flex-1 items-center justify-center py-8">
                                <p class="text-xs italic text-slate-500 dark:text-slate-400">
                                    Select a load or sample on the left to populate these details.
                                </p>
                            </div>

                            <!-- Clean 4-Column Data Grid with Typographic Headers instead of Icons -->
                            <dl v-else class="grid flex-1 grid-cols-2 content-between gap-x-6 gap-y-5 sm:grid-cols-4">
                                <div v-for="field in sourceDetails" :key="field.label"
                                    class="min-w-0 pl-3 dark:border-indigo-800/70">
                                    <dt
                                        class="text-[11px] font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500">
                                        {{ field.label }}
                                    </dt>
                                    <dd class="mt-1 break-words text-sm font-semibold leading-snug"
                                        :class="field.accent ? 'text-indigo-700 dark:text-indigo-300' : 'text-slate-800 dark:text-slate-100'">
                                        {{ field.value || '—' }}
                                    </dd>
                                </div>
                            </dl>
                        </section>
                    </div>
                    <div class="grid min-w-0 grid-cols-1 items-end gap-6 sm:grid-cols-2 lg:grid-cols-5">
                        <fieldset v-if="!metadataReadOnly" class="contents">
                            <BaseDatePicker v-model="form.sample_date" label="Casting date" required
                                dateFormat="yy-mm-dd" :disabled="metadataReadOnly" :error="form.errors.sample_date" />
                            <BaseSelect v-model="form.tested_by" label="Field technician" :options="personnelOptions"
                                optionLabel="label" optionValue="value" filter :disabled="metadataReadOnly"
                                :error="form.errors.tested_by" />
                            <BaseInput v-model="form.slump_mm" type="number" label="Slump (mm)" min="0" max="500"
                                :error="form.errors.slump_mm" />
                            <BaseSelect v-model="form.source_location" label="Sampling point"
                                :options="samplingPointOptions" optionLabel="label" optionValue="value"
                                :disabled="metadataReadOnly" :error="form.errors.source_location" />
                            <BaseInput v-model="form.concrete_temp_c" type="number" step="0.5" label="Concrete temp (C)"
                                :error="form.errors.concrete_temp_c" />
                            <BaseInput v-model="form.ambient_temp_c" type="number" step="0.5" label="Ambient temp (C)"
                                :error="form.errors.ambient_temp_c" />
                            <BaseInput v-model="form.specified_slump_mm" type="number" step="5" min="0" max="500"
                                label="Specified slump (mm)" hint="From the order / mix design"
                                :error="form.errors.specified_slump_mm" />
                            <BaseInput v-model="form.fresh_density_kg_m3" type="number" step="1" min="1000" max="3500"
                                label="Wet density (kg/m³)" :error="form.errors.fresh_density_kg_m3" />
                            <BaseInput v-model="form.air_content_pct" type="number" step="0.1" min="0" max="20"
                                label="Air content (%)" :error="form.errors.air_content_pct" />
                            <label class="flex items-center gap-2 self-center text-xs font-semibold text-slate-600 dark:text-slate-300 pt-5">
                                <input v-model="form.air_entrained" type="checkbox"
                                    class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-100" />
                                Air-entrained concrete
                            </label>
                            <BaseSelect v-model="form.specimen_size" label="Mould size" :options="mouldOptions"
                                optionLabel="label" optionValue="value" :disabled="metadataReadOnly"
                                :error="form.errors.specimen_size" />
                            <BaseInput v-model="form.curing_tank_id" label="Curing tank"
                                :error="form.errors.curing_tank_id" />
                            <BaseInput v-model="form.specimen_count" type="number" label="Specimens per load" min="1"
                                max="30" step="1" :error="form.errors.specimen_count" />
                            <BaseInput v-model="form.sample_quantity" label="Sample quantity"
                                :error="form.errors.sample_quantity" />
                            <BaseSelect v-model="form.sample_origin" label="Cast at" :options="sampleOriginOptions"
                                optionLabel="label" optionValue="value" :error="form.errors.sample_origin" />
                            <BaseSelect v-model="form.cast_by_personnel_id" label="Cast by" :options="personnelOptions"
                                optionLabel="label" optionValue="value" filter :error="form.errors.cast_by_personnel_id" />
                            <BaseInput v-model="form.pour_quantity_m3" type="number" step="0.01" min="0"
                                label="Quantity represented (m³)" hint="Defaults to the load quantity"
                                :error="form.errors.pour_quantity_m3" />
                            <BaseInput v-model="form.structure_element" label="Structure element"
                                placeholder="e.g. Slab L3, grid B-C" class="sm:col-span-2"
                                :error="form.errors.structure_element" />
                        </fieldset>
                        <div v-if="freshChecks.length && !metadataReadOnly"
                            class="rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3 sm:col-span-2 lg:col-span-5 dark:border-slate-700 dark:bg-slate-800/40"
                            aria-label="Fresh concrete checks">
                            <div class="mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                Fresh concrete checks (IS 1199)
                            </div>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                <div v-for="check in freshChecks" :key="check.label"
                                    class="rounded-lg border border-slate-200 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-900">
                                    <div class="flex items-center justify-between gap-2 text-xs">
                                        <span class="font-semibold text-slate-700 dark:text-slate-200">{{ check.label }}</span>
                                        <span class="inline-flex items-center gap-1 font-bold" :class="freshStatusMeta[check.status].cls">
                                            <i :class="freshStatusMeta[check.status].icon" class="text-[10px]" aria-hidden="true"></i>{{ freshStatusMeta[check.status].label }}
                                        </span>
                                    </div>
                                    <div class="mt-1 text-[11px] text-slate-500">
                                        <span class="font-mono font-bold text-slate-800 dark:text-slate-100">{{ check.value !== null ? check.value + ' ' + check.unit : '—' }}</span>
                                        · limit {{ check.limit }}
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div v-if="samplingRequirement && samplingRequirement.required > 0"
                            class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-xl border px-4 py-2.5 text-xs sm:col-span-2 lg:col-span-5"
                            :class="samplingRequirement.shortfall > 0
                                ? 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200'
                                : 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-200'"
                            role="status">
                            <span class="font-bold"><i class="pi pi-info-circle mr-1" aria-hidden="true"></i>IS 456 sampling</span>
                            <span>Pour on {{ entityLocaleDate(samplingRequirement.pour_date) }}
                                <template v-if="samplingRequirement.grade_name"> · {{ samplingRequirement.grade_name }}</template>
                                <template v-if="samplingRequirement.site_name"> · {{ samplingRequirement.site_name }}</template>:
                                {{ samplingRequirement.quantity_m3 }} m³ in {{ samplingRequirement.dispatch_count }} load(s)</span>
                            <span>Required {{ samplingRequirement.required }} · Taken {{ samplingRequirement.taken }}</span>
                            <span v-if="samplingRequirement.shortfall > 0" class="font-bold">
                                {{ samplingRequirement.shortfall }} more sample(s) needed for this pour
                            </span>
                            <span v-else class="font-bold">Sampling requirement met</span>
                        </div>
                        <section v-else
                            class="rounded-xl border border-slate-200 bg-slate-50 p-4 sm:col-span-2 lg:col-span-5 dark:border-slate-700 dark:bg-slate-800/50"
                            aria-label="Existing sample details">
                            <h3
                                class="mb-4 flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                <i class="pi pi-lock" aria-hidden="true"></i>Existing sample details
                            </h3>
                            <dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-5">
                                <div v-for="field in readOnlySampleFields.filter(field => !['Project / Site', 'Truck number'].includes(field.label))"
                                    :key="field.label" class="min-w-0">
                                    <dt class="text-[10px] font-semibold text-slate-500 dark:text-slate-400">{{
                                        field.label }}
                                    </dt>
                                    <dd class="mt-1 break-words text-sm font-medium text-slate-800 dark:text-slate-100">
                                        {{
                                            field.value === '' || field.value == null ? '-' : field.value }}</dd>
                                </div>
                            </dl>
                        </section>
                        <BaseInput v-model="form.remarks" label="Description / Remarks"
                            class="sm:col-span-2 lg:col-span-5" :error="form.errors.remarks" />
                    </div>
                    <div class="space-y-3 border-t border-slate-200 pt-4 dark:border-slate-700">
                        <h3 class="text-[11px] font-black uppercase tracking-[0.2em] text-slate-400">Laboratory test
                            information
                        </h3>
                        <div v-if="laboratoryTests.length" class="divide-y divide-slate-100 dark:divide-slate-800">
                            <div v-for="test in laboratoryTests" :key="test.id"
                                class="flex flex-wrap items-center justify-between gap-3 py-2 text-sm">
                                <div><span class="font-medium">{{ test.age_days }}D · {{ test.test_no }}</span>
                                    <p class="text-xs text-slate-500">{{ test.test_date ? 'Tested ' +
                                        entityLocaleDate(test.test_date) : 'Due ' +
                                        entityLocaleDate(test.scheduled_date) }} ·
                                        {{ test.overall_status }}</p>
                                </div>
                                <Link :href="route('quality.tests.execute', test.id)"
                                    class="text-indigo-600 hover:text-indigo-700 hover:underline dark:text-indigo-300 dark:hover:text-indigo-200">
                                    {{ [`pending`, `retest`].includes(test.overall_status) ? `Enter cube results` :
                                        `Edit cube
                                    results` }}</Link>
                            </div>
                        </div>
                        <p v-else class="text-xs text-slate-500">Save the sample to enter cube weights and loads,
                            calculate
                            compressive strength and record the lab technician in the results editor.</p>
                    </div>
                    <p v-if="metadataReadOnly" class="text-xs text-slate-500">Existing sample details are shown for
                        reference.
                        Use the row's Edit sample action to change them.</p>
                    <p v-else-if="!editing && sourceKey" class="text-xs text-slate-500">Scheduled testing dates: {{
                        scheduledDate
                    }}. After saving, enter the specimen weights and loads to execute the test.</p>
                    <p v-if="existingTest" role="alert" class="text-xs text-tangerine-700 dark:text-tangerine-300">This
                        test
                        already exists at one of the selected ages. Remove that age to schedule the others.
                        <Link :href="route('quality.tests.execute', existingTest.id)" class="font-medium underline">Open
                            {{
                                existingTest.test_no }}</Link>
                    </p>
                    <p v-if="form.errors.sales_order_id" role="alert" class="text-xs text-rose-600 dark:text-rose-400">
                        {{
                            form.errors.sales_order_id }}</p>
                    <div class="flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                        <BaseButton type="button" :label="editing ? 'Cancel' : 'Reset'" severity="secondary"
                            @click="closeEditor" />
                        <BaseButton type="submit" :label="editing ? 'Save sample' : 'Save & enter results'"
                            :disabled="testsLoading || !!testsError" :loading="form.processing" />
                    </div>
                </form>
            </section>
        </Teleport>
    </div>
</template>

<style scoped>
.qc-menu-item {
    @apply flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left transition-colors hover:bg-indigo-50 hover:text-indigo-700 disabled:cursor-not-allowed disabled:opacity-40 dark:hover:bg-indigo-900/40 dark:hover:text-indigo-300;
}

.qc-menu-item i {
    @apply text-sm text-indigo-500;
}

.sample-form .grid>*,
.sample-form fieldset>* {
    min-width: 0;
}

.sample-form :deep(.qc-production-table .p-datatable-table-container) {
    overflow-x: auto;
}

.sample-form :deep(.qc-production-table .p-datatable-table) {
    min-width: 1100px;
}
</style>
