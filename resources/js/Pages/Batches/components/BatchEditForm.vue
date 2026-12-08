<script setup lang="ts">
import { useDocumentNumberPermission } from '@/Composables/useDocumentNumberPermission';
const canEditDocumentNumber = useDocumentNumberPermission('BATCH');
import TripAssignmentSelect from '@/Components/TripAssignmentSelect.vue';
import { entityCalendarDate } from '@/Utils/entityDateTime';
import { useForm, usePage, router } from '@inertiajs/vue3';
import { computed, watch, ref, nextTick, onMounted, onUnmounted } from 'vue';
import BaseInput from '@/Components/Base/BaseInput.vue';
import BaseInputNumber from '@/Components/Base/BaseInputNumber.vue';
import BaseSelect from '@/Components/Base/BaseSelect.vue';
import BaseDatePicker from '@/Components/Base/BaseDatePicker.vue';
import BaseFormActions from '@/Components/Base/BaseFormActions.vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import TabView from 'primevue/tabview';
import TabPanel from 'primevue/tabpanel';
import axios from 'axios';
import Swal from 'sweetalert2';
import {
    CubeIcon,
    InformationCircleIcon,
    BeakerIcon,
    ListBulletIcon,
    ArrowDownTrayIcon,
    PlusCircleIcon,
    ClockIcon,
    LockClosedIcon,
    CheckCircleIcon,
    PencilSquareIcon
} from '@heroicons/vue/24/outline';
import { useWeighbridge } from '@/Composables/useWeighbridge';
import { usePermissions } from '@/Composables/usePermissions';
import BatchSheetUploader from './BatchSheetUploader.vue';
import BatchSheetReview from './BatchSheetReview.vue';

import type standardCalculations from '../calculations/default';
import type { moistureTargets as calculateMoisture } from '../calculations/modomines';

const calculations = computed<typeof standardCalculations>(() => props.batch.calculations);
const moistureTargets = computed<typeof calculateMoisture | undefined>(() => props.batch.moistureTargets);
interface BatchMaterial {
    id?: number;
    product_id: number | null;
    material_name: string;
    target_qty: number;
    entered_actual_qty?: number | null;
    deviation_quantity?: number;
    uom_id: number | null;
    runs: (number | null)[];
    allocatedFromTotal?: boolean;
    product?: { title: string };
}

interface MoistureReading {
    product_id: number;
    design_moisture_percentage: number | null;
    consumption_moisture_percentage: number | null;
    measured_at: string | null;
    notes: string;
}


const props = withDefaults(defineProps<{
    batch?: any;
    customers?: any[];
    salesOrders?: any[];
    trucks?: any[];
    transporters?: any[];
    sales_executives?: any[];
    drivers?: any[];
    products?: any[];
    uoms?: any[];
    statuses?: { label: string; value: number }[];
    concretePumpOptions?: any[];
    existingBatches?: any[];
    onSaved?: (payload?: { batchId: number, type: 'batching' | 'dispatch' }) => void;
}>(), {
    batch: () => ({}),
    customers: () => [],
    salesOrders: () => [],
    trucks: () => [],
    transporters: () => [],
    sales_executives: () => [],
    drivers: () => [],
    products: () => [],
    uoms: () => [],
    statuses: () => [],
    concretePumpOptions: () => [],
    existingBatches: () => [],
});
const emit = defineEmits<{
    (e: 'saved', payload?: { batchId: number, type: 'batching' | 'dispatch' }): void;
    (e: 'cancel'): void;
    (e: 'download-sheet', batch: any): void;
}>();


const enteredActualQty = (batch: any, productId: number): number | null => {
    const value = batch?.entered_actual_quantities?.[productId];
    return value == null ? null : Number(value);
};

const blankMaterial = (): BatchMaterial => ({
    product_id: null,
    material_name: '',
    target_qty: 0,
    uom_id: null,
    runs: Array(1).fill(null),
});

const page = usePage();
const runSuffix = /\s*[-–—]?\s*Run\s*[-–—]?\s*(\d+)\s*$/i;
const storedRunCount = (batch: any): number => Math.max(0, ...(batch?.materials ?? []).map(
    (item: any) => Number(String(item.material_name).match(runSuffix)?.[1] || 0)
));

const form = useForm({
    customer_id: null as number | null,
    sales_order_id: props.batch?.sales_order_id ?? (props.salesOrders?.[0]?.id ?? null),
    batch_no: props.batch?.batch_no ?? null,
    batch_size: Number(props.batch?.batch_size ?? 1),
    truck_id: props.batch?.dispatches?.[0]?.truck_id || props.batch?.truck_id,
    transport_id: props.batch?.dispatches?.[0]?.transport_id || props.batch?.transport_id,
    driver_id: props.batch?.dispatches?.[0]?.driver_id || props.batch?.driver_id,
    sales_executive_id: props.batch?.dispatches?.[0]?.sales_executive_id || props.batch?.sales_executive_id,
    concrete_pump: props.batch?.dispatches?.[0]?.concrete_pump
        || props.batch?.concrete_pump
        || props.batch?.sales_order?.latest_dispatch?.concrete_pump
        || props.batch?.sales_order?.concrete_pump
        || props.salesOrders?.find((wo: any) => Number(wo.id) === Number(props.batch?.sales_order_id))?.concrete_pump
        || null,
    empty_weight_truck: Number(props.batch?.dispatches?.[0]?.empty_weight_truck ?? props.batch?.empty_weight_truck ?? 0),
    loaded_weight_truck: Number(props.batch?.dispatches?.[0]?.loaded_weight_truck ?? props.batch?.loaded_weight_truck ?? 0),

    loaded_weight_photo: null as string | null,
    net_weight: Number(props.batch?.dispatches?.[0]?.net_weight ?? props.batch?.net_weight ?? 0),
    uom_id: props.batch?.uom_id ? Number(props.batch.uom_id) : (props.uoms?.find((u: any) => String(u.unit_code).toUpperCase() === 'CBM')?.id ?? null),
    status: Number(props.batch?.status ?? 1),
    start_time: props.batch?.start_time ? entityCalendarDate(props.batch.start_time) : entityCalendarDate(),
    end_time: props.batch?.end_time ? entityCalendarDate(props.batch.end_time) : entityCalendarDate(),
    empty_time: props.batch?.dispatches?.[0]?.empty_time ? entityCalendarDate(props.batch.dispatches[0].empty_time) : entityCalendarDate(),
    load_time: props.batch?.dispatches?.[0]?.load_time ? entityCalendarDate(props.batch.dispatches[0].load_time) : null,
    moisture_contents: [] as MoistureReading[],
    materials: [blankMaterial()] as BatchMaterial[],
});

const activeTabIndex = ref(0);

const selectedSalesOrder = computed(() => {
    if (props.batch?.sales_order && (!form.sales_order_id || Number(props.batch.sales_order.id) === Number(form.sales_order_id))) {
        return props.batch.sales_order;
    }
    return props.salesOrders?.find(wo => Number(wo.id) === Number(form.sales_order_id)) || props.batch?.sales_order;
});

const gradeDensity = computed(() => {
    const order = selectedSalesOrder.value;
    if (!order || Number(order.id) !== Number(form.sales_order_id)) return 0;
    return Number(order.mix_design?.concrete_grade?.density_mt_per_m3 ?? order.density_mt_per_m3 ?? 0);
});
const enteredConversionWeight = ref<number | null>();
const conversionWeight = computed({
    get: () => enteredConversionWeight.value === undefined ? form.net_weight : enteredConversionWeight.value,
    set: (value: number | null) => { enteredConversionWeight.value = value; },
});
watch(() => [props.batch?.id, form.sales_order_id, form.net_weight], () => {
    enteredConversionWeight.value = undefined;
});
const batchSizeFromWeight = computed(() => {
    if (!canConvertNetWeight.value) return null;
    if (gradeDensity.value <= 0 || Number(conversionWeight.value) <= 0) return null;
    const size = Number((Number(conversionWeight.value) / gradeDensity.value).toFixed(2));
    return Number.isFinite(size) && size >= 0.01 && size < 10000000 ? size : null;
});

function applyBatchSizeFromWeight() {
    if (!isLocked.value && batchSizeFromWeight.value !== null) {
        form.batch_size = batchSizeFromWeight.value;
    }
}

const mixerCapacity = computed(() => {
    const capacity = Number(props.batch?.plant?.mixer_capacity);
    return Number.isFinite(capacity) && capacity > 0 ? capacity : 0;
});

const runSizes = computed(() => {
    const size = Number(form.batch_size || 1);
    const cap = mixerCapacity.value;
    if (!(cap > 0)) return [];
    return Array.from({ length: Math.ceil(Number((size / cap).toFixed(9))) }, (_, index) =>
        Number(Math.min(cap, size - index * cap).toFixed(3))
    );
});
const numberOfRuns = computed(() => Math.max(runSizes.value.length, storedRunCount(props.batch)));

const customSettings = page.props.custom_settings as any;
const canConvertNetWeight = computed(() => {
    const setting = (page.props.custom_settings as any)?.batching?.batch_quantity_from_net_weight;
    return [true, 1, '1', 'true'].includes(setting);
});
const actualConsumptionVariation = computed(() => {
    const configured = customSettings?.batching?.actual_consumption_variation
        ?? customSettings?.batching?.actual_variation_limit;
    const value = Number(configured);
    return Number.isFinite(value) && value >= 0 ? value : 5;
});
const isWeightMandatory = computed(() => customSettings?.batching?.weight_mandatory === undefined || customSettings?.batching?.weight_mandatory === 1 || customSettings?.batching?.weight_mandatory === true || customSettings?.batching?.weight_mandatory === 'true' || customSettings?.batching?.weight_mandatory === '1');

const isUploadFetchEnabled = computed(() => {
    return !!customSettings?.batching?.sheet_upload;
});

const { can, isAdmin, isSuperAdmin } = usePermissions();
const canEditBatchNo = computed(() => !isLocked.value && canEditDocumentNumber.value);

const duplicateBatchWarning = computed(() => {
    if (!canEditBatchNo.value || !form.batch_no) return null;
    const num = String(form.batch_no).trim().toUpperCase();
    if (!/^(?:[BP])?[1-9][0-9]*$/.test(num)) return null;
    if (num === String(props.batch?.batch_no)) return null;

    const exists = props.existingBatches.some((b: any) => !b.deleted_at && Number(b.id) !== Number(props.batch?.id) && String(b.batch_no).toUpperCase() === num);
    if (exists) {
        return `Batch #${num} already exists in this plant. Duplicate batch numbers are restricted.`;
    }
    return null;
});

watch(() => form.batch_no, () => form.clearErrors('batch_no'));
watch(() => props.existingBatches, () => {
    if (!duplicateBatchWarning.value) form.clearErrors('batch_no');
}, { deep: true });

const hasInvoice = computed(() => {
    if (props.batch?.invoice_id) return true;
    if (props.batch?.invoice_number) return true;
    if (props.batch?.dispatches?.some((d: any) => d.invoice_id || d.status?.invoice_id || d.invoice_number || (d.invoice_status && Number(d.invoice_status) > 0))) return true;
    return false;
});

const isCancelled = computed(() => {
    return Number(props.batch?.status) === 5 || props.batch?.dispatches?.[0]?.dispatch_status === 'Cancelled';
});

const isLocked = computed(() => {
    // Lock editability when invoice is already generated or batch is cancelled
    return hasInvoice.value || isCancelled.value;
});

const isRestrictedFieldLocked = computed(() => {
    if (!isAdmin.value && !isSuperAdmin.value) {
        return true;
    }
    return isLocked.value;
});

const savedCustomerId = computed(() => props.batch?.dispatches?.[0]?.customer_id ?? props.batch?.sales_order?.customer?.id);
watch(() => [props.batch?.id, savedCustomerId.value], () => {
    form.customer_id = savedCustomerId.value == null ? null : Number(savedCustomerId.value);
}, { immediate: true });

const salesOrderDetails = computed(() => {
    const wo = selectedSalesOrder.value;
    if (!wo) return [];
    const customer = props.customers.find(customer => Number(customer.id) === Number(savedCustomerId.value))?.legal_name || wo.customer_name || wo.customer?.legal_name || wo.customer?.name || '-';
    const site = wo.site_name || wo.site?.name || '-';
    const design = wo.mix_design_name || wo.mix_design?.design_name || wo.mix_design?.design_code || '-';
    const produced = Number(wo.produced_qty || 0).toFixed(2);
    const total = Number(wo.total_qty || 0).toFixed(2);
    return [
        { label: 'Customer', value: customer },
        { label: 'Site', value: site },
        { label: 'Design', value: design },
        { label: 'Total Qty', value: `${produced} / ${total} mÂ³` },
    ];
});

watch(() => form.batch_size, (newVal) => {
    if (form.sales_order_id && selectedSalesOrder.value?.mix_design?.items) {
        form.materials.forEach((mat) => {
            const originalItem = selectedSalesOrder.value.mix_design.items.find((item: any) => item.product_id === mat.product_id);
            if (originalItem) {
                mat.target_qty = calculations.value.targetQuantity(originalItem, newVal);
            }
        });
    }
});

watch(() => form.driver_id, (newDriverId) => {
    if (newDriverId) {
        const driverObj = props.drivers.find(d => Number(d.id) === Number(newDriverId));
        if (driverObj?.transporter_id) {
            form.transport_id = Number(driverObj.transporter_id);
        }
    }
});




watch(() => form.truck_id, async (newVal, oldVal) => {
    if (oldVal !== undefined && oldVal !== null && newVal) {
        try {
            const response = await axios.get(route('batches.truck-empty-weight'), {
                params: { truck_id: newVal }
            });
            form.empty_weight_truck = response.data.empty_weight || 0;
        } catch (err) {
            console.error('Failed to fetch truck empty weight:', err);
        }
    }
});

watch(() => [form.empty_weight_truck, form.loaded_weight_truck], ([emptyWt, loadedWt]) => {
    form.net_weight = (Number(loadedWt) || 0) - (Number(emptyWt) || 0);
});

const addMaterial = () => {
    const mat = blankMaterial();
    mat.runs = Array(numberOfRuns.value).fill(null);
    form.materials.push(mat);
};
const removeMaterial = (index: number) => {
    if (form.materials.length > 1) form.materials.splice(index, 1);
};

// Auto-fill material_name when product_id is selected
watch(
    () => form.materials.map(m => m.product_id),
    (newIds) => {
        newIds.forEach((productId, index) => {
            if (productId && !form.materials[index].material_name) {
                const product = props.products.find((p: any) => p.id === productId);
                if (product) form.materials[index].material_name = product.title;
            }
        });
    }
);

const applyBatchToForm = (newBatch: any) => {
    form.moisture_contents = (newBatch?.moisture_contents || []).map((reading: any) => ({
        product_id: Number(reading.product_id),
        design_moisture_percentage: Number(reading.design_moisture_percentage ?? 0),
        consumption_moisture_percentage: reading.consumption_moisture_percentage == null ? null : Number(reading.consumption_moisture_percentage),
        measured_at: reading.measured_date_time || reading.measured_at || null,
        notes: reading.notes || '',
    }));

    if (!newBatch || typeof newBatch !== 'object' || !newBatch.id) return;

    form.sales_order_id = newBatch.sales_order_id ?? null;
    form.batch_no = newBatch.batch_no ?? null;
    form.batch_size = Number(newBatch.batch_size ?? 1);

    const dispatch = newBatch.dispatches?.[0];
    const so = newBatch.sales_order || props.salesOrders.find((wo: any) => Number(wo.id) === Number(newBatch.sales_order_id));
    const po = so?.customer_p_o;
    const quotation = po?.quotation;
    const latestDispatch = so?.latest_dispatch;

    form.truck_id = dispatch?.truck_id ? Number(dispatch.truck_id)
        : (latestDispatch?.truck_id ? Number(latestDispatch.truck_id) : null);

    form.driver_id = dispatch?.driver_id ? Number(dispatch.driver_id)
        : (latestDispatch?.driver_id ? Number(latestDispatch.driver_id) : null);

    form.transport_id = dispatch?.transport_id ? Number(dispatch.transport_id)
        : (latestDispatch?.transport_id ? Number(latestDispatch.transport_id)
            : (form.driver_id ? (() => {
                const driverObj = props.drivers?.find((d: any) => Number(d.id) === Number(form.driver_id));
                return driverObj?.transporter_id ? Number(driverObj.transporter_id) : null;
            })() : null));

    form.sales_executive_id = dispatch?.sales_executive_id ? Number(dispatch.sales_executive_id)
        : (so?.sales_executive_id ? Number(so.sales_executive_id)
            : (latestDispatch?.sales_executive_id ? Number(latestDispatch.sales_executive_id) : null));

    const rawPump = dispatch?.concrete_pump
        ?? latestDispatch?.concrete_pump
        ?? so?.concrete_pump
        ?? null;
    if (rawPump !== null) {
        const num = Number(rawPump);
        form.concrete_pump = isNaN(num) ? rawPump : num;
    } else {
        form.concrete_pump = null;
    }
    const emptyWt = dispatch?.empty_weight_truck ?? newBatch.empty_weight_truck ?? latestDispatch?.empty_weight_truck ?? 0;
    const loadedWt = dispatch?.loaded_weight_truck ?? newBatch.loaded_weight_truck ?? latestDispatch?.loaded_weight_truck ?? 0;
    const netWt = dispatch?.net_weight ?? newBatch.net_weight ?? (Number(loadedWt) > 0 ? Number(loadedWt) - Number(emptyWt) : 0);

    form.empty_weight_truck = Number(emptyWt);
    form.loaded_weight_truck = Number(loadedWt);
    form.net_weight = Number(netWt);
    form.empty_time = dispatch?.empty_time ? entityCalendarDate(dispatch.empty_time) : entityCalendarDate();
    form.load_time = dispatch?.load_time ? entityCalendarDate(dispatch.load_time) : null;

    form.uom_id = newBatch.uom_id ? Number(newBatch.uom_id) : (props.uoms?.find((u: any) => String(u.unit_code).toUpperCase() === 'CBM')?.id ?? null);
    form.status = Number(newBatch.status ?? 1);
    form.start_time = newBatch.start_time ? entityCalendarDate(newBatch.start_time) : entityCalendarDate();
    form.end_time = newBatch.end_time ? entityCalendarDate(newBatch.end_time) : entityCalendarDate();

    let initialMaterials = newBatch?.materials || [];
    if (!initialMaterials || !initialMaterials.length) {
        form.materials = [blankMaterial()];
        return;
    }

    const grouped: { [key: string]: any } = {};
    initialMaterials.forEach((item: any) => {
        if (!item.product_id) return;
        if (!grouped[`product-${item.product_id}`]) {
            grouped[`product-${item.product_id}`] = {
                product_id: item.product_id,
                material_name: item.material_name?.replace(runSuffix, '').trim() || item.product?.title || '',
                target_qty: 0,
                uom_id: item.uom_id ?? null,
                rawItems: [],
            };
        }
        grouped[`product-${item.product_id}`].target_qty += Number(item.target_qty || 0);
        grouped[`product-${item.product_id}`].rawItems.push(item);
    });

    const runsCount = numberOfRuns.value;
    form.materials = Object.values(grouped).map((group: any) => {
        const runsArray = Array(runsCount).fill(null);
        const hasRunNames = group.rawItems.some((item: any) => runSuffix.test(item.material_name));
        let allocatedFromTotal = false;

        if (hasRunNames) {
            group.rawItems.forEach((item: any) => {
                const match = String(item.material_name).match(runSuffix);
                if (match) {
                    const runIdx = parseInt(match[1]) - 1;
                    if (runIdx >= 0 && runIdx < runsCount) {
                        if (item.actual_qty != null) runsArray[runIdx] = (runsArray[runIdx] ?? 0) + Number(item.actual_qty);
                    }
                }
            });
        } else {
            const materialTotal = group.rawItems.reduce((sum: number, item: any) => sum + Number(item.actual_qty || 0), 0);
            const totalActual = materialTotal || enteredActualQty(newBatch, group.product_id);
            const size = Number(form.batch_size || 1);
            if (totalActual != null && runSizes.value.length === runsCount) {
                allocatedFromTotal = runsCount > 1;
                let allocated = 0;
                let volume = 0;
                for (let i = 0; i < runsCount; i++) {
                    volume += runSizes.value[i];
                    const cumulative = i === runsCount - 1 ? totalActual : Number((totalActual * volume / size).toFixed(3));
                    runsArray[i] = Number((cumulative - allocated).toFixed(3));
                    allocated = cumulative;
                }
            }
        }

        return {
            product_id: group.product_id,
            material_name: group.material_name.replace(/\s*-\s*Run\s*\d+/gi, '').trim(),
            target_qty: Number(group.target_qty.toFixed(3)),
            entered_actual_qty: enteredActualQty(newBatch, group.product_id),
            uom_id: group.uom_id,
            runs: runsArray,
            allocatedFromTotal,
        };
    });
};

watch(
    () => props.batch,
    (newBatch) => {
        if (newBatch && !form.processing) {
            applyBatchToForm(newBatch);
            nextTick(() => form.defaults());
        }
    },
    { deep: true, immediate: true }
);

// Run on mount with whatever data is available at render time
applyBatchToForm(props.batch);



const { isScaleConnected, captureWeight, captureCameraSnap } = useWeighbridge();

const handleWeightCapture = (type: 'empty' | 'loaded') => {
    captureWeight(async (w) => {
        if (type === 'empty') {
            form.empty_weight_truck = w;
            form.empty_time = entityCalendarDate();
        } else {
            form.loaded_weight_truck = w;
            form.load_time = entityCalendarDate();
        }

        if (customSettings?.batching?.camera == 1 && (customSettings?.batching?.camera_url || customSettings?.batching?.camera_url_1 || customSettings?.batching?.camera_url_2)) {
            let cameraUrl = customSettings.batching.camera_url_1 || customSettings.batching.camera_url;
            if (type === 'loaded' && customSettings.batching.camera_url_2) {
                cameraUrl = customSettings.batching.camera_url_2;
            }

            try {
                const snap = await captureCameraSnap(cameraUrl);
                if (type === 'empty') {
                    // form.empty_weight_photo = snap;
                } else {
                    form.loaded_weight_photo = snap;
                }
            } catch (err) {
                console.error('Camera capture failed:', err);
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'warning',
                    title: `${type} weight captured, but camera failed`,
                    showConfirmButton: false,
                    timer: 1500
                });
            }
        }
    });
};

const isFetchingConsumption = ref(false);
const consumptionMessage = ref('');
watch(() => props.batch?.id, () => { consumptionMessage.value = ''; });
const isSaved = ref(false);
const isScanning = ref(false);
const ocrWarning = ref<string | null>(null);
const sheetUrl = ref<string | null>(props.batch?.original_sheet_url ?? props.batch?.sheet_url ?? null);
const showUploadZone = ref(false);

const openUploadZone = () => { showUploadZone.value = true; };
const closeUploadZone = () => { showUploadZone.value = false; };

const findMatchingProduct = (rawName: string) => {
    if (!rawName || !props.products?.length) return null;
    const clean = rawName.toUpperCase().replace(/[^A-Z0-9]/g, '');

    // 1. Exact match by title
    let match = props.products.find((p: any) => p.title?.toUpperCase().trim() === rawName.toUpperCase().trim());
    if (match) return match;

    // 2. Substring / contains match
    match = props.products.find((p: any) => {
        const pClean = p.title?.toUpperCase().replace(/[^A-Z0-9]/g, '') || '';
        return pClean && (clean.includes(pClean) || pClean.includes(clean));
    });
    if (match) return match;

    // 3. Domain alias matching rules:
    // Sand: 'SAND', 'MSAND', 'CSAND', 'DSAND', 'PSAND', 'FINE AGGREGATE'
    if (/SAND/i.test(clean)) {
        match = props.products.find((p: any) => /sand/i.test(p.title));
        if (match) return match;
    }
    // Aggregate: 10mm, 12mm, 20mm, 40mm
    const aggMatch = rawName.match(/(40|20|12|10|6)\s*MM/i);
    if (aggMatch) {
        match = props.products.find((p: any) => new RegExp(aggMatch[1] + '\\s*mm', 'i').test(p.title));
        if (match) return match;
    }
    // Cement: 'CEM', 'OPC', 'PPC', 'PSC', 'CEMENT'
    if (/CEM|OPC|PPC|PSC/i.test(clean)) {
        match = props.products.find((p: any) => /cement|opc|ppc|psc/i.test(p.title));
        if (match) return match;
    }
    // Water
    if (/WATER|WTR|H2O/i.test(clean)) {
        match = props.products.find((p: any) => /water/i.test(p.title));
        if (match) return match;
    }
    // Admixture / Chemical
    if (/ADMIX|PLASTIC|HYPER|CHEMICAL|RETARDER/i.test(clean)) {
        match = props.products.find((p: any) => /admix|chemical|additive|hyper|plastic/i.test(p.title));
        if (match) return match;
    }
    // Fly ash / Micro silica / GGBS
    if (/FLY|ASH|GGBS|SLAG|SILICA/i.test(clean)) {
        match = props.products.find((p: any) => /fly\s*ash|ggbs|slag|silica/i.test(p.title));
        if (match) return match;
    }

    return null;
};

const parseTimeString = (timeStr: any): Date | null => {
    if (!timeStr) return null;
    if (timeStr instanceof Date) return timeStr;
    const s = String(timeStr).trim();
    if (!s) return null;
    if (/^\d{1,2}:\d{2}(:\d{2})?$/.test(s)) {
        const parts = s.split(':').map(Number);
        const d = entityCalendarDate();
        d.setHours(parts[0], parts[1], parts[2] || 0, 0);
        return d;
    }
    const d = entityCalendarDate(s);
    return d;
};

const applyHeaderData = (header: any) => {
    if (!header || typeof header !== 'object') return;

    if (header.batch_no || header.batch_number) {
        form.batch_no = String(header.batch_no || header.batch_number);
    }
    if (header.batch_size || header.production_quantity || header.order_quantity) {
        const sz = Number(header.batch_size || header.production_quantity || header.order_quantity);
        if (sz > 0) form.batch_size = sz;
    }
    if (header.start_time || header.batch_start_time) {
        const parsed = parseTimeString(header.start_time || header.batch_start_time);
        if (parsed) form.start_time = parsed;
    }
    if (header.end_time || header.batch_end_time) {
        const parsed = parseTimeString(header.end_time || header.batch_end_time);
        if (parsed) form.end_time = parsed;
    }
    if (header.truck_id) {
        form.truck_id = Number(header.truck_id);
    } else if (header.truck_number) {
        const cleanTruck = String(header.truck_number).toUpperCase().replace(/[^A-Z0-9]/g, '');
        const matchedTruck = props.trucks?.find((t: any) => {
            const reg = (t.registration || t.plate_number || t.title || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
            return reg && (cleanTruck.includes(reg) || reg.includes(cleanTruck));
        });
        if (matchedTruck) form.truck_id = Number(matchedTruck.id);
    }
    if (header.driver_id) {
        form.driver_id = Number(header.driver_id);
    } else if (header.driver) {
        const cleanDriver = String(header.driver).toUpperCase().trim();
        const matchedDriver = props.drivers?.find((d: any) => {
            const name = (d.first_name ? `${d.first_name} ${d.last_name || ''}` : (d.name || '')).toUpperCase().trim();
            return name && (name.includes(cleanDriver) || cleanDriver.includes(name));
        });
        if (matchedDriver) form.driver_id = Number(matchedDriver.id);
    }
    if (header.sales_order_id) {
        form.sales_order_id = Number(header.sales_order_id);
    }
};

// Shared function â€“ applies extracted material list to the form
const applyMaterialData = (materials: any[]) => {
    if (!materials || !materials.length) return;

    // Check if form currently only has one empty default row
    const isOnlyBlank = form.materials.length === 1 && !form.materials[0].product_id && Number(form.materials[0].target_qty || 0) === 0;
    if (isOnlyBlank) {
        form.materials = [];
    }

    const runsCount = numberOfRuns.value;
    const size = Number(form.batch_size || 1);
    const usedIndices = new Set<number>();

    materials.forEach((apiMat: any) => {
        const rawName = (apiMat.material_name || apiMat.item || apiMat.name || '').toString().trim();
        if (!rawName) return;

        const targetQty = Number(apiMat.target_qty ?? apiMat.target ?? 0);
        const actualQty = Number(apiMat.actual_qty ?? apiMat.actual ?? apiMat.act ?? 0);
        const prodId = apiMat.product_id ? Number(apiMat.product_id) : null;

        // Find match in existing form.materials
        let matchIdx = form.materials.findIndex((mat, idx) => {
            if (usedIndices.has(idx)) return false;
            if (prodId && mat.product_id === prodId) return true;
            if (mat.material_name && mat.material_name.toUpperCase().trim() === rawName.toUpperCase()) return true;
            const p = props.products?.find((p: any) => p.id === mat.product_id);
            if (p && p.title.toUpperCase().trim() === rawName.toUpperCase()) return true;
            return false;
        });

        const matchedProduct = prodId ? props.products?.find((p: any) => p.id === prodId) : findMatchingProduct(rawName);
        const resolvedProductId = prodId || (matchedProduct?.id ?? null);
        const resolvedLabel = matchedProduct?.title || rawName;

        // Distribute actual across runs
        const runsArray = Array(runsCount).fill(null);
        if (actualQty > 0) {
            for (let i = 0; i < runsCount; i++) {
                const runSz = runSizes.value[i] || 0;
                runsArray[i] = Number((actualQty * (runSz / size)).toFixed(3));
            }
        }

        if (matchIdx !== -1) {
            usedIndices.add(matchIdx);
            if (!form.materials[matchIdx].product_id && resolvedProductId) {
                form.materials[matchIdx].product_id = resolvedProductId;
            }
            if (!form.materials[matchIdx].material_name) {
                form.materials[matchIdx].material_name = resolvedLabel;
            }
            if (targetQty > 0) {
                form.materials[matchIdx].target_qty = targetQty;
            }
            generatedRuns.delete(form.materials[matchIdx]);
            form.materials[matchIdx].runs = runsArray;
        } else {
            form.materials.push({
                product_id: resolvedProductId,
                material_name: resolvedLabel,
                target_qty: targetQty,
                uom_id: null,
                runs: runsArray,
            });
            usedIndices.add(form.materials.length - 1);
        }
    });

    if (form.materials.length === 0) {
        form.materials.push(blankMaterial());
    }
};

const handleUploaderCompleted = (result: any) => {
    const data = result.data || result;
    const header = data.header || result.header || data.normalized_json?.header || data.parsed_json?.header_fields || {};
    const materials = data.materials || result.materials || data.normalized_json?.materials || data.parsed_json?.materials || [];

    if (result.file_url || data.file_url || data.original_url || data.url) {
        sheetUrl.value = result.file_url || data.file_url || data.original_url || data.url;
    }

    // 1. Auto apply header details (batch_no, batch_size, timings, truck, driver)
    applyHeaderData(header);

    // 2. Auto apply materials breakdown table (products, target_qty, actual runs)
    if (materials && materials.length) {
        applyMaterialData(materials);
    }

    if (result.status === false) {
        ocrWarning.value = result.message || 'Automatic parsing failed. Please enter the data manually.';
        Swal.fire({ toast: true, position: 'top-end', icon: 'warning', title: 'File uploaded, but manual verification needed', showConfirmButton: false, timer: 3000 });
    } else {
        ocrWarning.value = null;
        const count = materials.length;
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: count > 0 ? `Batch sheet analysed! ${count} materials auto-applied.` : 'Batch sheet uploaded & analysed successfully',
            showConfirmButton: false,
            timer: 2200
        });
    }

    setTimeout(() => closeUploadZone(), 600);
};

const activeUploadReviewId = ref<number | null>(null);

const handleOpenReview = (uploadId: number) => {
    activeUploadReviewId.value = uploadId;
    closeUploadZone();
};

const handleReviewSaved = () => {
    activeUploadReviewId.value = null;
    Swal.fire({
        title: 'Batch Imported!',
        text: 'Batch sheet data and materials saved successfully.',
        icon: 'success',
        timer: 2000,
        showConfirmButton: false
    }).then(() => {
        router.reload();
    });
};

const viewBatchSheet = () => {
    const url = sheetUrl.value ?? props.batch?.original_sheet_url ?? props.batch?.sheet_url;
    if (url) {
        window.open(url, '_blank');
    }
};
const unifiedSalesOrders = computed(() => {
    const list = [...(props.salesOrders || [])];
    const so = props.batch?.sales_order;
    if (so && so.id) {
        const exists = list.some(item => Number(item.id) === Number(so.id));
        if (!exists) {
            const baseNo = (so.prefix || '') + String(so.order_no || '');
            const custName = so.customer_name || so.customer?.legal_name || so.customer?.name || '';
            const fullNo = custName ? `${baseNo} (${custName})` : baseNo;
            list.unshift({
                ...so,
                full_number: so.full_number?.includes('(') ? so.full_number : fullNo,
            });
        }
    }
    return list.map(order => ({
        ...order,
        dropdown_label: [order.full_number, order.mix_design_name || order.mix_design?.design_name].filter(Boolean).join(' â€” '),
    }));
});
const fetchConsumption = async () => {
    if (isFetchingConsumption.value) return;
    const batchId = props.batch?.id;
    isFetchingConsumption.value = true;
    consumptionMessage.value = 'Checking the mixer for readings…';
    try {
        const { data } = await axios.get(route('batches.consumption', batchId), { headers: { Accept: 'application/json' } });
        if (props.batch?.id !== batchId) return;
        if (!Array.isArray(data?.mat)) throw new Error('The server returned an unexpected response. Refresh the page and retry.');
        if (!data.mat.length) {
            consumptionMessage.value = data.message;
            return;
        }

        const key = (name: unknown) => String(name ?? '').toUpperCase().replace(/[^A-Z0-9]/g, '');
        const notes: string[] = [];
        let updated = 0;
        for (const row of data.mat) {
            const name = key(row?.item);
            const matches = form.materials.filter(material => {
                const product = props.products.find(p => Number(p.id) === Number(material.product_id));
                return name && [material.material_name, product?.title, product?.alias].some(label => key(label) === name);
            });
            if (matches.length !== 1 || data.mat.filter((other: any) => key(other?.item) === name).length !== 1) {
                notes.push('Check the material mapping for ' + (row?.item || 'unnamed material') + '.');
                continue;
            }
            const valid = (v: unknown) => (typeof v === 'number' || (typeof v === 'string' && v.trim() !== '')) && Number.isFinite(Number(v)) && Number(v) >= 0;
            const runs = Array.isArray(row.runs) ? row.runs : numberOfRuns.value === 1 ? [row.act] : [];
            if (runs.length !== numberOfRuns.value || !runs.every(valid)) {
                notes.push(valid(row.act) ? row.item + ': mixer total ' + row.act + ' kg. Individual run readings are unavailable.' : 'Missing run readings for ' + row.item + '.');
                continue;
            }
            runs.forEach((value: number | string, index: number) => setMeasuredRun(matches[0], index, Number(value)));
            updated++;
        }
        if (updated) notes.unshift('Loaded run actuals for ' + updated + ' material(s). Click Save Changes to keep them.');
        consumptionMessage.value = notes.join(' ');
    } catch (error: any) {
        if (props.batch?.id === batchId) consumptionMessage.value = error.response?.data?.message || error.message || 'Unable to fetch mixer readings.';
    } finally {
        isFetchingConsumption.value = false;
    }
};

// A generated cell may be recalculated until the operator or mixer supplies its reading.
const generatedRuns = new WeakMap<BatchMaterial, Map<number, number | null>>();

const fillGeneratedRuns = (material: BatchMaterial) => {
    const size = mixerCapacity.value;
    if (!material.product_id || !(size > 0)) return;
    const volumes = runSizes.value;
    const displayed = displayRunQuantities.value[Number(material.product_id)];
    const digits = Math.min(runPrecision(material), 2);
    const candidates = displayed == null ? volumes.map(() => null)
        : calculations.value.generateRuns(Number(displayed.toFixed(digits)), size, volumes, runTolerance(material));
    const previous = generatedRuns.get(material);
    const generated = new Map<number, number | null>();
    previous?.forEach((oldValue, index) => {
        if (index >= volumes.length && index < material.runs.length && material.runs[index] === oldValue) material.runs[index] = null;
    });
    candidates.forEach((candidate, index) => {
        const current = material.runs[index];
        if (current != null && previous?.get(index) !== current) return;
        generated.set(index, candidate);
        material.runs[index] = candidate;
    });
    generatedRuns.set(material, generated);
};

const setMeasuredRun = (material: BatchMaterial, index: number, value: number | null) => {
    material.runs[index] = value;
    generatedRuns.get(material)?.delete(index);
};

const generateRunActuals = () => {
    if (isLocked.value) return;
    form.materials.forEach(fillGeneratedRuns);
    Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        // title: 'Actual quantities generated within Â±5 of run targets',
        title: 'Run quantities generated',
        showConfirmButton: false,
        timer: 1500
    });
};

const materialDisplay = (material: BatchMaterial) => props.batch?.material_display?.[material.product_id ?? '']
    ?? props.products.find((product: any) => Number(product.id) === Number(material.product_id))?.batch_display;

const materialPrecision = (material: BatchMaterial): number => calculations.value.precision(materialDisplay(material)?.precision, !!props.batch?.modomines_moisture);
const isAdmixture = (material: BatchMaterial) => materialDisplay(material)?.group === 'Admixture';
const runPrecision = (material: BatchMaterial): number => isAdmixture(material) ? materialPrecision(material) : 0;
const runTolerance = (material: BatchMaterial): number => isAdmixture(material) ? 2 : actualConsumptionVariation.value;
const displayedDeviation = (item: BatchMaterial): number => Number(calculations.value.deviation(item).toFixed(materialPrecision(item)));

const moistureMaterials = computed(() => form.materials.filter((material, index, list) =>
    material.product_id && materialDisplay(material)?.supports_moisture
    && list.findIndex(other => Number(other.product_id) === Number(material.product_id)) === index
));

const productMoisture = (productId: number): number | null => {
    const product = props.products.find((item: any) => Number(item.id) === productId);
    const value = product?.moisture ?? props.batch?.material_display?.[productId]?.moisture;
    return value == null ? null : Number(value);
};

type MoistureField = 'design_moisture_percentage' | 'consumption_moisture_percentage';
const moistureRows = computed(() => props.batch?.modomines_moisture ? [
    { label: 'Default moisture (%)', field: 'consumption_moisture_percentage' },
    { label: 'Moisture (%)', field: 'design_moisture_percentage' },
] as const : [
    { label: 'Design Moisture (%)', field: 'design_moisture_percentage' },
    { label: 'Consumption Moisture (%)', field: 'consumption_moisture_percentage' },
] as const);

const inlineReadings = computed(() => moistureMaterials.value.map(material => {
    const productId = Number(material.product_id);
    const saved = form.moisture_contents.find(reading => reading.product_id === productId);
    return {
        product_id: productId,
        measured_at: saved?.measured_at ?? null,
        notes: saved?.notes ?? '',
        design_moisture_percentage: props.batch?.modomines_moisture
            ? saved?.design_moisture_percentage ?? null
            : productMoisture(productId) ?? saved?.design_moisture_percentage ?? null,
        consumption_moisture_percentage: saved?.consumption_moisture_percentage ?? (props.batch?.modomines_moisture ? productMoisture(productId) : null) ?? 0,
    };
}));

const moistureMaterialsForCalculation = computed(() => {
    if (!props.batch?.modomines_moisture || !form.moisture_contents.length) return;
    const recipe = selectedSalesOrder.value?.mix_design?.items ?? [];
    const rates = new Map<number, number>();
    for (const item of recipe) {
        const id = Number(item.product_id);
        rates.set(id, (rates.get(id) ?? 0) + Number(item.actual_quantity ?? 0));
    }
    const readings = new Map(inlineReadings.value.map(reading => [reading.product_id, reading] as const));
    return form.materials.map(item => {
        const productId = Number(item.product_id);
        const reading = readings.get(productId);
        return {
            productId, name: item.material_name || 'Product ' + productId, batchTarget: Number(item.target_qty ?? 0),
            group: materialDisplay(item)?.group, designRate: rates.get(productId) ?? 0,
            moisture: reading?.consumption_moisture_percentage ?? 0,
            absorption: reading?.design_moisture_percentage ?? 0,
        };
    });
});



const targetNumber = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 6 });
const liveRun = computed(() => {
    const size = mixerCapacity.value;
    const readings = new Map(inlineReadings.value.map(row => [row.product_id, row]));
    const quantities = new Map<number, number>();
    const steps = new Map<number, string[]>();
    const displayOnly = new Set<number>();
    const materials = form.materials.filter(item => item.product_id).map(item => {
        const productId = Number(item.product_id);
        const designRate = calculations.value.quantityPerCbm(item.target_qty, form.batch_size) ?? 0;
        const reading = readings.get(productId);
        const group = materialDisplay(item)?.group;
        const enteredMoisture = Number(reading?.design_moisture_percentage ?? 0);
        const absorption = enteredMoisture > 0 ? enteredMoisture : 0;
        const defaultMoisture = reading?.consumption_moisture_percentage ?? 0;
        let moisture = enteredMoisture > 0 ? defaultMoisture : 0;
        if (props.batch?.modomines_moisture && group === 'Aggregate' && /\b12\s*mm\b/i.test(item.material_name)
            && defaultMoisture > 0 && defaultMoisture === productMoisture(productId)) {
            if (defaultMoisture !== enteredMoisture) moisture = 0;
            displayOnly.add(productId);
        }
        const scaledTarget = designRate * size;
        quantities.set(productId, scaledTarget);
        steps.set(productId, [`${targetNumber.format(designRate)} kg/m³ × ${size} m³ = ${targetNumber.format(scaledTarget)} kg`]);
        if (displayOnly.has(productId) && enteredMoisture > 0 && moisture !== defaultMoisture) {
            steps.get(productId)!.push('12MM display uses 0% default moisture.');
        }
        return { productId, name: item.material_name, batchTarget: item.target_qty, group, designRate, moisture, absorption };
    });
    if (moistureTargets.value && form.moisture_contents.length) {
        const corrections = new Map<number, number>();
        const corrected = moistureTargets.value(materials, size, size, (id, delta) => corrections.set(id, delta));
        const fmt = targetNumber.format;
        for (const item of materials) {
            const lines = steps.get(item.productId)!;
            const base = quantities.get(item.productId)!;
            const delta = corrections.get(item.productId);
            if (!corrected.targets.has(item.productId)) {
                if (corrected.error && ['Aggregate', 'Water / Ice'].includes(item.group)) lines.push(corrected.error);
                continue;
            }
            if (delta !== undefined && item.absorption > 0) {
                const difference = item.moisture - item.absorption;
                lines.push(`${fmt(item.moisture)}% − ${fmt(item.absorption)}% = ${fmt(difference)} percentage points`,
                    `${fmt(base)} × ${fmt(difference)}% = ${fmt(delta)} kg`,
                    `${fmt(base)} ${delta < 0 ? '−' : '+'} ${fmt(Math.abs(delta))} = ${fmt(base + delta)} kg`);
            } else if (item.group === 'Water / Ice') {
                const terms = [...corrections.values()];
                const sum = terms.reduce((total, value) => total + value, 0);
                lines.push(`Aggregate correction: ${terms.map(v => v < 0 ? '(' + fmt(v) + ')' : fmt(v)).join(' + ') || '0'} = ${fmt(sum)} kg`,
                    `${fmt(base)} ${sum < 0 ? '+' : '−'} ${fmt(Math.abs(sum))} = ${fmt(base - sum)} kg`);
            } else if (item.group === 'Aggregate') {
                lines.push('Moisture correction: 0 kg');
            }
        }
        for (const [id, quantity] of corrected.targets) quantities.set(id, quantity);
        if (displayOnly.size) {
            for (const item of materials) {
                if (item.group === 'Water / Ice' && corrected.targets.has(item.productId)) displayOnly.add(item.productId);
            }
        }
    }
    return { quantities, displayOnly, steps };
});

const displayRunQuantities = ref<Record<number, number | null>>({});
watch([() => props.batch?.id, liveRun], ([, run]) => {
    displayRunQuantities.value = Object.fromEntries(run.quantities);
}, { immediate: true });

const batchMoistureResult = computed(() => {
    const materials = moistureMaterialsForCalculation.value;
    return materials && moistureTargets.value?.(materials, Number(form.batch_size), mixerCapacity.value);
});

const correctedBatchQuantities = computed(() => batchMoistureResult.value?.targets);

const updateActualQuantity = (item: BatchMaterial, value: number | null) => {
    const id = Number(item.product_id);
    displayRunQuantities.value[id] = value;
    if (liveRun.value.displayOnly.has(id) || !(mixerCapacity.value > 0)) return;
    item.entered_actual_qty = value == null ? null
        : calculations.value.batchQuantityFromRate(value / mixerCapacity.value, form.batch_size);
};

const updateMoisture = (productId: number, field: MoistureField, value: number | null) => {
    const reading = inlineReadings.value.find(item => item.product_id === Number(productId));
    if (!reading) return;
    const index = form.moisture_contents.findIndex(item => item.product_id === reading.product_id);
    const updated = { ...reading, [field]: value };
    if (index < 0) form.moisture_contents.push(updated);
    else form.moisture_contents[index] = updated;

    const quantities = correctedBatchQuantities.value;
    if (!quantities?.size) return;
    for (const material of form.materials) {
        const corrected = quantities.get(Number(material.product_id));
        if (corrected !== undefined) {
            material.entered_actual_qty = corrected;
        } else if (material.entered_actual_qty == null && material.target_qty > 0) {
            material.entered_actual_qty = material.target_qty;
        }
    }
};

const normalizeNumber = (val: any) => {
    const n = Number(val);
    return isNaN(n) || val === null || val === '' ? 0 : n;
}

// Run it on key financial fields whenever they change
watch(() => [
    form.empty_weight_truck,
    form.loaded_weight_truck,
    form.batch_size,
    ...form.materials.flatMap(m => [m.target_qty, ...(m.runs || [])])
], () => {
    form.batch_size = form.batch_size ? normalizeNumber(form.batch_size) || 1 : 1;

    form.materials.forEach(m => {
        if (m.target_qty !== null && m.target_qty !== undefined && m.target_qty !== '') {
            m.target_qty = normalizeNumber(m.target_qty);
        }
        if (!m.runs) m.runs = Array(numberOfRuns.value).fill(null);
        m.runs.forEach((r, idx) => {
            if (r !== null && r !== undefined && r !== '') {
                m.runs[idx] = normalizeNumber(r);
            }
        });
    });
}, { deep: true });

watch(numberOfRuns, (newVal) => {
    form.materials.forEach((mat) => {
        if (!mat.runs) mat.runs = [];
        if (mat.runs.length < newVal) {
            const diff = newVal - mat.runs.length;
            mat.runs.push(...Array(diff).fill(null));
        } else if (mat.runs.length > newVal) {
            mat.runs = mat.runs.slice(0, newVal);
        }
    });
}, { immediate: true });
// Keep generated cells in sync with the editable per-run row, including partial loads.
watch(() => [
    isLocked.value, mixerCapacity.value, numberOfRuns.value, actualConsumptionVariation.value,
    ...runSizes.value,
    ...form.materials.flatMap(material => [material, displayRunQuantities.value[Number(material.product_id)]]),
], () => {
    if (isLocked.value) return;
    for (const material of form.materials) {
        if (!material.product_id) continue;
        if (props.batch?.modomines_moisture && material.entered_actual_qty == null && material.target_qty > 0
            && !generatedRuns.has(material) && material.runs.some(value => value == null)) {
            material.entered_actual_qty = correctedBatchQuantities.value?.get(Number(material.product_id)) ?? material.target_qty;
        }
        fillGeneratedRuns(material);
    }
}, { immediate: true });

const handleNextTab = () => {
    activeTabIndex.value = 1;
};

const submit = (onSuccessCallback?: () => void) => {
    // console.log('BatchEditForm: submit called! Trigger trace:');
    // console.trace();
    form.clearErrors();
    if (isLocked.value) return;

    if (!mixerCapacity.value && form.materials.some(material => material.product_id)) {
        Swal.fire({ icon: 'warning', title: 'Mixer capacity required', text: 'Set the mixer capacity in the Plant module before saving batch materials.' });
        return;
    }

    if (!form.load_time) {
        form.load_time = entityCalendarDate();
    }

    let hasErrors = false;
    if (isWeightMandatory.value) {
        if (form.empty_weight_truck === null || form.empty_weight_truck === undefined || form.empty_weight_truck === '' || Number(form.empty_weight_truck) <= 0) {
            form.setError('empty_weight_truck', 'Empty Weight must be greater than 0');
            hasErrors = true;
        }
        if (form.loaded_weight_truck === null || form.loaded_weight_truck === undefined || form.loaded_weight_truck === '' || Number(form.loaded_weight_truck) <= 0) {
            form.setError('loaded_weight_truck', 'Full Weight is required');
            hasErrors = true;
        } else if (Number(form.loaded_weight_truck) <= Number(form.empty_weight_truck)) {
            form.setError('loaded_weight_truck', 'Loaded Weight must be greater than Empty Weight');
            hasErrors = true;
        }
        if (!form.empty_time) {
            form.setError('empty_time', 'Empty Time is required');
            hasErrors = true;
        }
    } else {
        if (form.loaded_weight_truck !== null && form.loaded_weight_truck !== undefined && form.loaded_weight_truck !== '' && Number(form.loaded_weight_truck) > 0) {
            if (form.empty_weight_truck !== null && form.empty_weight_truck !== undefined && form.empty_weight_truck !== '' && Number(form.empty_weight_truck) > 0) {
                if (Number(form.loaded_weight_truck) <= Number(form.empty_weight_truck)) {
                    form.setError('loaded_weight_truck', 'Loaded Weight must be greater than Empty Weight');
                    hasErrors = true;
                }
            }
        }
    }
    if (canEditBatchNo.value) {
        if (!form.batch_no || !/^(?:[BP])?[1-9][0-9]*$/i.test(String(form.batch_no))) {
            form.setError('batch_no', 'Batch Number is required');
            hasErrors = true;
        } else if (duplicateBatchWarning.value) {
            form.setError('batch_no', duplicateBatchWarning.value);
            hasErrors = true;
        }
    }
    if (hasErrors) {
        Swal.fire({
            icon: 'error',
            title: 'Validation Failed',
            text: 'Please check the required fields.',
            confirmButtonColor: '#0891b2',
        });
        return;
    }

    const formatDateTime = (date: Date | null | string) => {
        if (!date) return null;
        const d = date instanceof Date ? date : new Date(date);
        if (isNaN(d.getTime())) return null;
        const year = d.getFullYear();
        const month = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        const hours = String(d.getHours()).padStart(2, '0');
        const minutes = String(d.getMinutes()).padStart(2, '0');
        const seconds = String(d.getSeconds()).padStart(2, '0');
        return `${year}-${month}-${day} ${hours}:${minutes}:${seconds}`;
    };
    form.transform(({ customer_id, ...data }) => ({
        ...data,
        ...(Number(customer_id) !== Number(savedCustomerId.value) ? { customer_id } : {}),
        batch_no: canEditBatchNo.value ? String(data.batch_no).trim().toUpperCase() : (props.batch?.batch_no ?? null),
        start_time: formatDateTime(data.start_time),
        end_time: formatDateTime(data.end_time),
        empty_time: formatDateTime(data.empty_time),
        load_time: formatDateTime(data.load_time),
        moisture_contents: data.moisture_contents.length ? inlineReadings.value.map(reading => ({
            ...reading,
            design_moisture_percentage: reading.design_moisture_percentage ?? 0,
            consumption_moisture_percentage: reading.consumption_moisture_percentage ?? 0,
        })) : [],
        materials: data.materials.map((mat: any) => {
            const pTitle = props.products.find((p: any) => p.id === mat.product_id)?.title || 'Material';
            const baseName = (mat.material_name || pTitle).replace(/\s*-\s*Run\s*\d+/gi, '').trim();
            const totalActual = calculations.value.totalActual(mat);
            const target = Number(mat.target_qty || 0);
            return {
                product_id: mat.product_id,
                material_name: baseName,
                target_qty: Number(target.toFixed(3)),
                actual_qty: Number(totalActual.toFixed(3)),
                entered_actual_qty: mat.entered_actual_qty ?? null,
                runs: (mat.runs || []).map((value: any) => Number(Number(value || 0).toFixed(3))),
                deviation_quantity: Number(calculations.value.deviation(mat).toFixed(3)),
                uom_id: mat.uom_id
            };
        }),
    }));
    // router.reload({ only: ['batch'] });

    updateBatch(onSuccessCallback);
};

const updateBatch = (onSuccessCallback?: () => void) => {
    // console.log('BatchEditForm: sending put to batches.update with payload:', form.data());
    form.put(route('batches.update', props.batch?.id), {
        preserveState: true,
        preserveScroll: true,
        onSuccess: async () => {
            // console.log('BatchEditForm: updateBatch onSuccess called');
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Batch updated',
                timer: 1500,
                showConfirmButton: false,
            });
            isSaved.value = true;

            try {
                if (props.batch?.id) {
                    const res = await axios.get(route('batches.show', props.batch.id));
                    if (res.data) {
                        applyBatchToForm(res.data);
                    }
                }
            } catch (err) {
                console.error('Failed to reload fresh batch details after update:', err);
            }

            emit('saved', { batchId: props.batch.id, type: 'batching' });
            emit('cancel');
            if (typeof onSuccessCallback === 'function') {
                onSuccessCallback();
            }
        },
        onError: (errors) => {
            console.error('BatchEditForm: updateBatch onError:', errors);
            const errorMessages = Object.values(errors).flat().join('\n');
            Swal.fire({
                icon: 'error',
                title: 'Update Failed',
                text: errorMessages || 'Please check the input fields.',
                confirmButtonColor: '#0891b2',
            });
        }
    });
};

console.log('test');

</script>

<template>
    <div class="rounded-2xl border border-slate-100 bg-white shadow-xl shadow-slate-100/50 overflow-hidden">
        <!-- Premium Header Banner -->
        <!-- <div class="bg-gradient-to-r from-slate-900 via-cyan-950 to-slate-900 px-6 py-5 text-white">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <div class="rounded-xl bg-white/10 p-2.5 backdrop-blur-md ring-1 ring-white/20">
                        <CubeIcon class="h-6 w-6 text-cyan-300" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold uppercase tracking-wider text-white">Edit Batch Details</h2>
                        <p class="mt-0.5 text-xs text-slate-300">Modify execution parameters and perform material reconciliation.</p>
                    </div>
                </div>

                <div class="flex items-center gap-3 rounded-xl bg-white/10 px-4 py-2 backdrop-blur-md border border-white/10 self-start sm:self-center">
                    <span class="text-[10px] font-bold uppercase tracking-widest text-slate-300">Batch ID</span>
                    <span class="text-base font-black text-cyan-300">#{{ batch.batch_no }}</span>
                </div>
            </div>
        </div> -->

        <div>
            <!-- Section 1: Sales Order Selection & Reference Card (Unified Full-Width) -->
            <div class="rounded-2xl border border-slate-100 bg-slate-50/50 p-5 shadow-sm">
                <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
                    <div class="flex flex-col justify-center">
                        <h3
                            class="text-xs font-bold uppercase tracking-wider text-slate-600 mb-3 flex items-center gap-2">
                            <span class="h-2 w-2 rounded-full bg-cyan-600"></span>
                            Sales Order Context
                        </h3>
                        <BaseSelect v-model="form.sales_order_id" optionLabel="dropdown_label"
                            :options="unifiedSalesOrders" optionValue="id" filter :disabled="true" label="Sales Order"
                            :error="form.errors.sales_order_id" />
                        <div v-if="page.props.is_context_administrator && props.batch?.dispatches?.length && !isLocked && can('BATCH.UPDATE')"
                            class="mt-3 space-y-2">
                            <BaseSelect v-model="form.customer_id" label="Batch Patron" :options="customers"
                                optionLabel="legal_name" optionValue="id" filter
                                :error="form.errors.customer_id" />
                        </div>
                    </div>

                    <div v-if="salesOrderDetails.length"
                        class="lg:col-span-3 border-t lg:border-t-0 lg:border-l border-slate-200/60 lg:pl-6 pt-4 lg:pt-0">
                        <h3
                            class="mb-3 text-[10px] font-bold uppercase tracking-widest text-cyan-600 flex items-center justify-between">
                            <span>Reference Details</span>
                            <div class="flex items-center gap-2">
                                <span v-if="hasInvoice"
                                    class="inline-flex items-center gap-1 rounded bg-amber-100 px-2 py-0.5 text-[9px] font-bold text-amber-800">
                                    <LockClosedIcon class="w-3 h-3 text-amber-600" />
                                    Invoice Generated (Locked)
                                </span>
                                <span v-else
                                    class="inline-flex items-center gap-1 rounded bg-emerald-100 px-2 py-0.5 text-[9px] font-bold text-emerald-800">
                                    <PencilSquareIcon class="w-3 h-3 text-emerald-600" />
                                    Editable (Pre-Invoice)
                                </span>
                            </div>
                        </h3>
                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-4">
                            <!-- Batch Number Card -->
                            <div class="flex flex-col">
                                <span class="text-xs font-bold uppercase tracking-normal text-indigo-600">Batch
                                    Number</span>
                                <div v-if="canEditBatchNo" class="mt-0.5">
                                    <div class="flex items-center gap-1">
                                        <span class="text-xs font-bold text-slate-400">#</span>
                                        <input type="text" v-model="form.batch_no" maxlength="40"
                                            class="w-24 px-2 py-0.5 text-xs font-bold border rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500 bg-white"
                                            :class="duplicateBatchWarning || form.errors.batch_no ? '!border-rose-500 !text-rose-600 bg-rose-50/30' : 'border-slate-300 text-slate-800'" />
                                    </div>
                                    <p v-if="duplicateBatchWarning || form.errors.batch_no"
                                        class="text-[10px] font-semibold text-rose-600 mt-0.5">
                                        {{ duplicateBatchWarning || form.errors.batch_no }}
                                    </p>
                                </div>
                                <span v-else class="text-xs font-bold text-slate-800 mt-0.5 leading-tight">#{{
                                    form.batch_no }}</span>
                            </div>

                            <div v-for="detail in salesOrderDetails" :key="detail.label" class="flex flex-col">
                                <span class="text-xs font-bold uppercase tracking-normal text-indigo-600">{{
                                    detail.label }}</span>
                                <span class="text-xs font-bold text-slate-800 mt-0.5 leading-tight">{{ detail.value
                                }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 2: Tabbed Workspace -->
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                <TabView v-model:activeIndex="activeTabIndex" class="batch-tabview">
                    <!-- Tab 1: Production Details & Weights -->
                    <TabPanel>
                        <template #header>
                            <div :class="[
                                'flex items-center gap-2.5 px-4 py-2.5 rounded-xl transition-all duration-200 text-xs font-bold uppercase tracking-wider',
                                activeTabIndex === 0
                                    ? 'bg-cyan-600 text-white shadow-md shadow-cyan-600/25 ring-1 ring-cyan-500'
                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200/80 hover:text-slate-800'
                            ]">
                                <ClockIcon
                                    :class="['w-4 h-4 transition-colors', activeTabIndex === 0 ? 'text-white' : 'text-slate-500']" />
                                <span>1. Details & Weights</span>
                            </div>
                        </template>

                        <div class="p-5 space-y-6">
                            <!-- Parameters Grid -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-5 gap-5">
                                <div>
                                    <div class="flex items-end gap-2">
                                        <div class="flex-1">
                                            <BaseInputNumber v-model="form.empty_weight_truck" :minFractionDigits="0"
                                                :maxFractionDigits="2" :disabled="isLocked" label="Empty Weight"
                                                :required="isWeightMandatory" :error="form.errors.empty_weight_truck" />
                                        </div>
                                    </div>
                                </div>
                                <div>
                                    <div class="flex items-end gap-2">
                                        <div class="flex-1">
                                            <BaseInputNumber v-model="form.loaded_weight_truck" :minFractionDigits="0"
                                                :maxFractionDigits="2"
                                                :disabled="isLocked || customSettings?.batching?.manual_weight === 0"
                                                label="Full Weight" :required="isWeightMandatory"
                                                :error="form.errors.loaded_weight_truck" />
                                        </div>
                                        <button
                                            v-if="!isLocked && !customSettings?.batching?.manual_weight && form.net_weight <= 0"
                                            @click="handleWeightCapture('loaded')" type="button"
                                            :class="['p-2.5 rounded-xl transition-all duration-200 border shadow-sm flex items-center justify-center', isScaleConnected ? 'bg-emerald-50 text-emerald-600 hover:bg-emerald-100 border-emerald-200' : 'bg-amber-50 text-amber-600 hover:bg-amber-100 border-amber-200']"
                                            :title="isScaleConnected ? 'Capture Current Weight' : 'Connect & Capture'">
                                            <div class="flex flex-col items-center gap-0.5">
                                                <ArrowDownTrayIcon class="w-4 h-4" />
                                                <span v-if="customSettings?.batching?.camera == 1"
                                                    class="text-[7px] font-black uppercase tracking-widest">Snap</span>
                                            </div>
                                        </button>
                                    </div>
                                    <div v-if="form.loaded_weight_photo"
                                        class="mt-2 relative group rounded-xl overflow-hidden shadow-inner border border-slate-100">
                                        <img :src="form.loaded_weight_photo" class="w-full h-24 object-cover" />
                                        <div
                                            class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center">
                                            <button @click="form.loaded_weight_photo = null" type="button"
                                                class="text-white text-xs font-bold bg-red-600 hover:bg-red-700 px-3 py-1.5 rounded-lg transition-all">Remove
                                                Snap</button>
                                        </div>
                                    </div>
                                </div>
                                <div>
                                    <BaseInputNumber v-model="form.net_weight"
                                        :disabled="isLocked || customSettings?.batching?.manual_weight === 1"
                                        label="Net Weight (MT)" :error="form.errors.net_weight" />
                                </div>
                                <div>
                                    <BaseSelect v-model="form.uom_id" :options="uoms" label="UOM"
                                        optionLabel="unit_code" optionValue="id" size="small" :fluid="true"
                                        :error="form.errors.uom_id" :disabled="isLocked" />
                                </div>
                                <div>
                                    <TripAssignmentSelect v-model="form.truck_id" :options="trucks" kind="truck"
                                        label="Truck Assignment" :error="form.errors.truck_id" :disabled="isLocked" />
                                </div>
                                <div>
                                    <BaseSelect v-model="form.transport_id" :options="transporters"
                                        optionLabel="legal_name" optionValue="id" filter label="Transporter" showClear
                                        :error="form.errors.transport_id" :disabled="isLocked" />
                                </div>
                                <div>
                                    <TripAssignmentSelect v-model="form.driver_id" :options="drivers" kind="driver"
                                        label="Driver" :error="form.errors.driver_id" :disabled="isLocked" />
                                </div>
                                <div>
                                    <BaseSelect v-model="form.sales_executive_id" :options="sales_executives"
                                        optionLabel="label" optionValue="id" filter label="Sales Executive" showClear
                                        :error="form.errors.sales_executive_id" :disabled="isLocked" />
                                </div>
                                <div>
                                    <BaseInputNumber v-model="form.batch_size" label="Batch Quantity (m³)"
                                        :minFractionDigits="2" :maxFractionDigits="2" :min="0.01" :disabled="isLocked"
                                        :error="form.errors.batch_size" />
                                    <div v-if="!isLocked && canConvertNetWeight" class="mt-1 space-y-1">
                                        <BaseInputNumber v-model="conversionWeight" label="Net weight for conversion (MT)"
                                            :min="0" :minFractionDigits="0" :maxFractionDigits="3" />
                                        <button type="button" :disabled="batchSizeFromWeight === null"
                                            class="text-xs font-semibold text-indigo-700 disabled:text-slate-400"
                                            @click="applyBatchSizeFromWeight">Use net weight<span v-if="batchSizeFromWeight !== null"> ({{ batchSizeFromWeight }} m³)</span></button>
                                        <p class="text-xs text-slate-500">{{ gradeDensity > 0
                                            ? 'Grade density: ' + gradeDensity + ' MT/m³'
                                            : 'Set the density in Concrete Grades to convert net weight.' }}</p>
                                    </div>
                                </div>
                                <div>
                                    <BaseDatePicker label="Empty Time" v-model="form.empty_time" showTime
                                        hourFormat="12" fluid :error="form.errors.empty_time" :disabled="isLocked" />
                                </div>
                                <div>
                                    <BaseDatePicker label="Load Time" v-model="form.load_time" required showTime
                                        hourFormat="12" fluid :error="form.errors.load_time" :disabled="isLocked" />
                                </div>
                                <div>
                                    <BaseSelect v-model="form.concrete_pump" :options="concretePumpOptions"
                                        label="Concrete Type" placeholder="Select Concrete Type" optionLabel="label"
                                        optionValue="value" :fluid="true" :error="form.errors.concrete_pump" />
                                </div>
                            </div>

                            <!-- Target Recipe Visualization -->
                            <div v-if="selectedSalesOrder?.mix_design?.items?.length"
                                class="rounded-2xl border border-cyan-100 bg-cyan-50/10 p-5 shadow-sm">
                                <div class="mb-4 flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <BeakerIcon class="w-5 h-5 text-cyan-600" />
                                        <h3 class="text-xs font-bold uppercase tracking-wider text-cyan-900">Calculated
                                            Target Yields</h3>
                                    </div>
                                    <span class="rounded-lg bg-cyan-100 px-3 py-1 text-xs font-bold text-cyan-700">
                                        Batch Size: {{ form.batch_size }} mÂ³
                                    </span>
                                </div>
                                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4  gap-3">
                                    <div v-for="item in selectedSalesOrder.mix_design.items" :key="item.id"
                                        class="flex items-center justify-between rounded-xl bg-white border border-cyan-100/50 p-3 shadow-sm hover:border-cyan-200 transition-all duration-200">
                                        <div class="flex flex-col">
                                            <span
                                                class="text-[9px] font-bold text-slate-400 uppercase tracking-wider">Material</span>
                                            <span class="text-xs font-bold text-slate-700 mt-0.5">{{ item.product?.title
                                                || 'Material' }}</span>
                                        </div>
                                        <div class="text-right">
                                            <span
                                                class="text-[9px] font-bold text-cyan-400 uppercase tracking-wider">Target
                                                Qty</span>
                                            <div class="text-xs font-black text-cyan-700 mt-0.5">
                                                {{ (Number(item.cross_quantity || item.quantity || 0) *
                                                    form.batch_size).toFixed(2) }}
                                                <span class="text-[9px] font-normal text-slate-400 ml-0.5">{{
                                                    item.uom?.unit_code || 'KGS'
                                                }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </TabPanel>

                    <!-- Tab 2: Material Reconciliation -->
                    <TabPanel>
                        <template #header>
                            <div :class="[
                                'flex items-center gap-2.5 px-4 py-2.5 rounded-xl transition-all duration-200 text-xs font-bold uppercase tracking-wider',
                                activeTabIndex === 1
                                    ? 'bg-cyan-600 text-white shadow-md shadow-cyan-600/25 ring-1 ring-cyan-500'
                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200/80 hover:text-slate-800'
                            ]">
                                <ListBulletIcon
                                    :class="['w-4 h-4 transition-colors', activeTabIndex === 1 ? 'text-white' : 'text-slate-500']" />
                                <span>2. Input Reconciliation</span>
                            </div>
                        </template>

                        <div class="p-5 space-y-6">
                            <!-- Action Control Header bar -->
                            <div
                                class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                                <div class="flex items-center gap-2">
                                    <ListBulletIcon class="w-5 h-5 text-slate-400" />
                                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Raw Batch
                                        Reconciliation</h3>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">

                                    <!-- Upload Batch Sheet button -->
                                    <Button v-if="!hasInvoice && isUploadFetchEnabled"
                                        :label="sheetUrl || props.batch?.sheet_url ? 'Re-upload Sheet' : 'Upload Batch Sheet'"
                                        icon="pi pi-upload" size="small" severity="info" outlined class="!text-xs"
                                        :loading="isScanning" @click="openUploadZone" />

                                    <!-- Upload Dialog -->
                                    <Transition name="ocr-fade">
                                        <div v-if="showUploadZone"
                                            class="fixed inset-0 z-[9999] flex items-center justify-center p-4"
                                            style="background:rgba(15,23,42,0.55);backdrop-filter:blur(4px)"
                                            @click.self="closeUploadZone">
                                            <div
                                                class="relative w-full max-w-2xl mx-4 rounded-2xl bg-white shadow-2xl overflow-hidden max-h-[90vh] overflow-y-auto">
                                                <div
                                                    class="flex items-center justify-between px-5 py-4 border-b border-slate-100 bg-gradient-to-r from-cyan-50 to-blue-50">
                                                    <div class="flex items-center gap-3">
                                                        <div
                                                            class="w-8 h-8 rounded-lg bg-cyan-100 flex items-center justify-center">
                                                            <svg class="w-4 h-4 text-cyan-600" fill="none"
                                                                viewBox="0 0 24 24" stroke="currentColor">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                                            </svg>
                                                        </div>
                                                        <div>
                                                            <p class="text-xs font-bold text-slate-700">Upload Batch
                                                                Sheet</p>
                                                            <p class="text-[10px] text-slate-400">AI will extract
                                                                material weights
                                                                automatically</p>
                                                        </div>
                                                    </div>
                                                    <button @click="closeUploadZone"
                                                        class="w-7 h-7 rounded-full bg-slate-100 hover:bg-slate-200 flex items-center justify-center transition-colors">
                                                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none"
                                                            viewBox="0 0 24 24" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                                stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                        </svg>
                                                    </button>
                                                </div>
                                                <div class="p-5">
                                                    <BatchSheetUploader :batchId="props.batch?.id"
                                                        @completed="handleUploaderCompleted" @close="closeUploadZone" />
                                                </div>
                                            </div>
                                        </div>
                                    </Transition>

                                    <Button v-if="can('BATCH.PDF') || can('BATCH.EXPORT')" type="button" label="Download Batch Sheet"
                                        icon="pi pi-download" size="small" outlined @click="emit('download-sheet', batch)" />

                                    <!-- View/Download Batch Sheet -->
                                    <Button v-if="(sheetUrl || props.batch?.sheet_url) && isUploadFetchEnabled"
                                        label="View Sheet" icon="pi pi-eye" size="small" severity="help" outlined
                                        class="!text-xs" @click="viewBatchSheet" />

                                    <!-- Sync Consumption -->
                                    <Button v-if="!hasInvoice && !isUploadFetchEnabled" label="Sync Consumption"
                                        icon="pi pi-sync" size="small" severity="secondary" outlined class="!text-xs"
                                        type="button" :disabled="isLocked" :loading="isFetchingConsumption" @click="fetchConsumption" />

                                    <!-- One-Click Target to Actual -->
                                    <Button v-if="!hasInvoice && customSettings?.batching?.target_to_actual == 1"
                                        label="Generate Run Actuals" icon="pi pi-copy" size="small" severity="success"
                                        outlined class="!text-xs" :disabled="isLocked" @click="generateRunActuals" />

                                    <Button v-if="!hasInvoice" label="Add Material" icon="pi pi-plus" size="small"
                                        outlined severity="info" class="!text-xs" @click="addMaterial" />
                                </div>
                            </div>

                            <p v-if="consumptionMessage" role="status" class="rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-800">{{ consumptionMessage }}</p>

                            <!-- OCR Failure Warning -->
                            <div v-if="ocrWarning"
                                class="p-4 rounded-xl bg-orange-50 border border-orange-200 text-orange-800 text-xs shadow-sm flex items-start gap-3 relative overflow-hidden">
                                <div class="absolute inset-y-0 left-0 w-1 bg-orange-400"></div>
                                <div class="mt-0.5 bg-orange-100 rounded-full p-1.5 flex-shrink-0">
                                    <svg class="w-4 h-4 text-orange-600" fill="none" viewBox="0 0 24 24"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                </div>
                                <div class="flex-1">
                                    <h4 class="font-bold text-orange-800 text-sm mb-1">Manual Entry Required</h4>
                                    <p class="text-orange-700">{{ ocrWarning }}</p>
                                </div>
                                <button @click="ocrWarning = null"
                                    class="text-orange-400 hover:text-orange-600 transition-colors p-1 rounded-full hover:bg-orange-100/50">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            <div v-if="form.errors.materials"
                                class="p-4 rounded-xl bg-rose-50 border border-rose-100 text-rose-800 text-xs flex flex-col gap-1.5 shadow-sm">
                                <div class="font-bold flex items-center gap-2 text-rose-700">
                                    <svg class="w-4 h-4 text-rose-500 flex-shrink-0" fill="none" viewBox="0 0 24 24"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                    Stock Validation Failed
                                </div>
                                <ul class="list-disc list-inside mt-1 space-y-1 font-semibold text-rose-600">
                                    <li v-for="err in (Array.isArray(form.errors.materials) ? form.errors.materials : [form.errors.materials])"
                                        :key="err">
                                        {{ err }}
                                    </li>
                                </ul>
                            </div>

                            <!-- Materials Table Layout -->
                            <div>
                                <div v-if="form.materials.length === 0"
                                    class="rounded-2xl border-2 border-dashed border-slate-200 py-12 text-center bg-slate-50/30">
                                    <svg class="mx-auto mb-2 h-10 w-10 text-slate-300" fill="none" viewBox="0 0 24 24"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                            d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                                    </svg>
                                    <p class="text-xs font-bold text-slate-400 uppercase tracking-widest">No materials
                                        added</p>
                                    <p class="text-[10px] text-slate-300 mt-1">Click "Add Material" above to customize
                                        ingredients</p>
                                </div>

                                <div v-else class="grid grid-cols-1">
                                    <div
                                        class="overflow-auto max-h-[620px] min-w-0 border border-slate-200 rounded-xl shadow-sm bg-white">
                                        <table :data-batch-materials="batch.id" :data-run-size="mixerCapacity" :data-production-qty="form.batch_size" class="w-full text-left border-collapse whitespace-nowrap">
                                            <thead class="sticky top-0 z-20">
                                                <tr class="bg-slate-900 text-white">
                                                    <th class="p-0" :colspan="form.materials.length + 1">
                                                        <div
                                                            class="px-4 py-3 font-bold uppercase text-xs tracking-wider sticky left-0 w-max">
                                                            Materials Breakdown & Tolerances
                                                        </div>
                                                    </th>
                                                </tr>
                                                <tr class="bg-slate-50 text-slate-800 border-b border-slate-200">
                                                    <th
                                                        class="border-r border-slate-200 px-4 py-3 font-bold uppercase w-48 bg-slate-100 text-[10px] text-slate-500 tracking-wider sticky left-0 z-30 shadow-[1px_0_0_0_#e2e8f0]">
                                                        Product</th>
                                                    <th v-for="(item, index) in form.materials" :key="index" :data-product-id="item.product_id" :data-target="item.target_qty"
                                                        class="border-r border-slate-200 px-3 py-2 min-w-[180px] bg-slate-50">
                                                        <div class="flex items-center gap-1.5">
                                                            <BaseSelect v-model="form.materials[index].product_id"
                                                                :options="products" optionLabel="title" optionValue="id"
                                                                filter size="small" :fluid="true" :disabled="isLocked"
                                                                :error="form.errors[`materials.${index}.product_id`]"
                                                                placeholder="Select Product"
                                                                class="!text-[10px] w-full" />
                                                            <Button v-if="!isLocked" icon="pi pi-trash" text rounded
                                                                severity="danger" class="!h-6 !w-6 !p-0 flex-shrink-0"
                                                                @click="removeMaterial(index)" />
                                                        </div>
                                                        <!-- <BaseInput v-model="form.materials[index].material_name"
                                                            disabled size="small" :fluid="true" placeholder="Label"
                                                            class="mt-1.5" /> -->
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-100">
                                                <!-- Target Qty Row -->
                                                <tr>
                                                    <td
                                                        class="border-r border-slate-200 px-4 py-2.5 font-bold bg-slate-50 text-slate-600 uppercase text-[10px] tracking-wider sticky left-0 z-10 shadow-[1px_0_0_0_#e2e8f0]">
                                                        Target Qty per CBM</td>
                                                    <td v-for="(item, index) in form.materials" :key="index"
                                                        class="border-r border-slate-200 px-3 py-2 bg-white">
                                                        <BaseInputNumber :modelValue="calculations.quantityPerCbm(item.target_qty, form.batch_size)"
                                                            @update:modelValue="item.target_qty = calculations.batchQuantityFromRate($event ?? 0, form.batch_size)"
                                                            :disabled="isLocked || !(form.batch_size > 0)"
                                                            :minFractionDigits="isAdmixture(item) ? 2 : 0"
                                                            :maxFractionDigits="isAdmixture(item) ? 2 : 0" size="small"
                                                            :fluid="true"
                                                            :error="form.errors[`materials.${index}.target_qty`]"
                                                            class="!text-[11px] !font-bold text-center" />
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td
                                                        class="border-r border-slate-200 px-4 py-2.5 font-bold bg-slate-50 text-slate-600 uppercase text-[10px] tracking-wider sticky left-0 z-10 shadow-[1px_0_0_0_#e2e8f0]">
                                                        {{ mixerCapacity ? 'Actual Qty per ' + mixerCapacity + ' m³ run' : 'Set mixer capacity in the Plant module' }}</td>
                                                    <td v-for="(item, index) in form.materials" :key="index"
                                                        class="border-r border-slate-200 px-3 py-2 bg-white">
                                                        <BaseInputNumber :modelValue="mixerCapacity ? (displayRunQuantities[Number(item.product_id)] ?? (isAdmixture(item) ? 0 : null)) : null"
                                                            @update:modelValue="updateActualQuantity(item, $event)"
                                                            :min="0" :disabled="!mixerCapacity || (!liveRun.displayOnly.has(Number(item.product_id)) && (isLocked || !(form.batch_size > 0)))"
                                                            :label="item.material_name + ' actual quantity per run'"
                                                            fieldClass="[&_label]:sr-only"
                                                            :minFractionDigits="Math.min(runPrecision(item), 2)"
                                                            :maxFractionDigits="Math.min(runPrecision(item), 2)" size="small"
                                                            :fluid="true"
                                                            :error="form.errors[`materials.${index}.entered_actual_qty`]"
                                                            class="!text-[11px] !font-bold text-center" />
                                                        <div v-if="item.product_id && mixerCapacity > 0" class="mt-2 max-w-72 whitespace-normal rounded border border-slate-200 bg-slate-50 px-2 py-1.5 text-xs leading-5 tabular-nums text-slate-600">
                                                            <p class="font-medium text-slate-800">Target × plant mixer capacity</p>
                                                            <p v-for="(line, step) in liveRun.steps.get(Number(item.product_id))" :key="step">{{ line }}</p>
                                                            <p class="font-semibold text-slate-800">Calculated per run: {{ liveRun.quantities.get(Number(item.product_id))?.toLocaleString('en-IN', { minimumFractionDigits: Math.min(runPrecision(item), 2), maximumFractionDigits: Math.min(runPrecision(item), 2) }) }} kg</p>
                                                            <p v-if="displayRunQuantities[Number(item.product_id)] !== liveRun.quantities.get(Number(item.product_id))">Actual quantity manually edited.</p>
                                                        </div>
                                                    </td>
                                                </tr>
                                                <tr v-for="row in moistureRows" :key="row.field" :class="props.batch?.modomines_moisture ? 'bg-amber-50' : 'bg-cyan-50/30'">
                                                    <th scope="row" class="sticky left-0 z-10 border-r border-slate-200 px-4 py-2 text-left text-[10px] font-bold uppercase" :class="props.batch?.modomines_moisture ? 'bg-amber-100 text-amber-900' : 'bg-slate-50 text-slate-600'">
                                                        {{ row.label }}
                                                    </th>
                                                    <td v-for="(item, index) in form.materials" :key="index"
                                                        class="border-r border-slate-200 px-3 py-2">
                                                        <BaseInputNumber v-if="item.product_id && materialDisplay(item)?.supports_moisture"
                                                            :modelValue="inlineReadings.find(r => r.product_id === Number(item.product_id))?.[row.field]"
                                                            @input="updateMoisture(Number(item.product_id), row.field, $event.value)"
                                                            @update:modelValue="updateMoisture(Number(item.product_id), row.field, $event)"
                                                            :label="(item.material_name || 'Material') + ' ' + row.label"
                                                            fieldClass="[&_label]:sr-only" size="small" fluid
                                                            :min="0" :max="100" :minFractionDigits="2" :maxFractionDigits="2"
                                                            :disabled="isLocked || form.processing || (!props.batch?.modomines_moisture && row.field === 'design_moisture_percentage' && productMoisture(Number(item.product_id)) !== null)" />
                                                    </td>
                                                </tr>
                                                <tr v-if="moistureMaterialsForCalculation && (batchMoistureResult?.error || runSizes.length !== numberOfRuns)">
                                                    <td :colspan="form.materials.length + 1" role="status" class="px-4 py-2 text-sm text-amber-800">
                                                        {{ runSizes.length !== numberOfRuns ? 'Check the batch volume, stored run count and mixer capacity.' : batchMoistureResult?.error }}
                                                    </td>
                                                </tr>
                                                <!-- Recipe Targets Summary -->
                                                <tr class="bg-slate-50/50">
                                                    <td :colspan="form.materials.length + 1"
                                                        class="p-0 border-r bg-slate-100">
                                                        <div
                                                            class="px-4 py-2 text-left text-slate-500 font-bold uppercase text-[9px] tracking-wider sticky left-0 w-max">
                                                            Total Recipe Targets:
                                                            <span class="ml-1 text-slate-800 font-black text-xs">
                                                                {{ calculations.totalTargets(form.materials) }} KGS
                                                            </span>
                                                        </div>
                                                    </td>
                                                </tr>
                                                <tr v-if="form.materials.some(material => generatedRuns.get(material)?.size)">
                                                    <td :colspan="form.materials.length + 1" class="px-4 py-2 text-xs text-slate-600">
                                                        Generated run tolerance is &plusmn;2 for admixture and &plusmn;{{ actualConsumptionVariation }} for other materials.
                                                    </td>
                                                </tr>
                                                <tr v-if="form.materials.some(material => material.allocatedFromTotal)">
                                                    <td :colspan="form.materials.length + 1" class="px-4 py-2 text-xs text-slate-600">
                                                        For materials saved only as a batch total, run weights are estimated by run volume.
                                                    </td>
                                                </tr>
                                                <!-- Runs Rows -->
                                                <tr v-for="runIdx in numberOfRuns" :key="runIdx">
                                                    <td :data-export-label="`Run ${runIdx} Actual`"
                                                        class="border-r border-slate-200 px-4 py-2.5 font-bold bg-slate-50 text-slate-600 uppercase text-[10px] tracking-wider sticky left-0 z-10 shadow-[1px_0_0_0_#e2e8f0]">
                                                        Run {{ runIdx }} Actual
                                                        <span class="block font-medium normal-case">
                                                            {{ runIdx > runSizes.length ? 'Saved reading' : runSizes[runIdx - 1] + ' m³' + (runSizes[runIdx - 1] < mixerCapacity ? ' · Partial run' : '') }}
                                                        </span>
                                                    </td>
                                                    <td v-for="(item, index) in form.materials" :key="index"
                                                        class="border-r border-slate-200 px-3 py-2 bg-white">
                                                        <BaseInputNumber
                                                            :modelValue="form.materials[index].runs?.[runIdx - 1]"
                                                            @update:modelValue="setMeasuredRun(item, runIdx - 1, $event == null ? null : Number($event))"
                                                            :disabled="isLocked"
                                                            :placeholder="isLocked ? 'No saved reading' : undefined"
                                                            :minFractionDigits="Math.min(runPrecision(item), 2)"
                                                            :maxFractionDigits="Math.min(runPrecision(item), 2)" size="small"
                                                            :fluid="true"
                                                            class="!text-[11px] !font-bold text-center bg-cyan-50/10 focus:bg-cyan-50/30" />
                                                    </td>
                                                </tr>
                                                <!-- Total Actual Row -->
                                                <tr class="bg-slate-50/30">
                                                    <td
                                                        class="border-r border-slate-200 px-4 py-2.5 font-bold bg-slate-50 text-slate-600 uppercase text-[10px] tracking-wider sticky left-0 z-10 shadow-[1px_0_0_0_#e2e8f0]">
                                                        Total Actual</td>
                                                    <td v-for="(item, index) in form.materials" :key="index"
                                                        class="border-r border-slate-200 px-3 py-2 font-black text-center text-xs text-slate-800 bg-white">
                                                        {{ calculations.totalActual(item).toLocaleString('en-US', { useGrouping: false, minimumFractionDigits: Math.min(materialPrecision(item), 2), maximumFractionDigits: 2 }) }}
                                                    </td>
                                                </tr>
                                                <!-- Deviation Row -->
                                                <tr>
                                                    <td
                                                        class="border-r border-slate-200 px-4 py-2.5 font-bold bg-slate-50 text-slate-600 uppercase text-[10px] tracking-wider sticky left-0 z-10 shadow-[1px_0_0_0_#e2e8f0]">
                                                        Deviation</td>
                                                    <td v-for="(item, index) in form.materials" :key="index"
                                                        class="border-r border-slate-200 px-3 py-2.5 font-black text-center text-xs bg-white"
                                                        :class="displayedDeviation(item) > 0 ? '!text-rose-600 !bg-rose-50/30' : displayedDeviation(item) < 0 ? '!text-emerald-600 !bg-emerald-50/30' : '!text-slate-500 !bg-slate-50/10'">
                                                        {{ displayedDeviation(item) > 0 ? '+' : '' }}{{
                                                            calculations.deviation(item).toFixed(Math.min(materialPrecision(item), 2)) }}
                                                    </td>
                                                </tr>
                                                <!-- Actual Set Weight Summary -->
                                                <tr class="bg-slate-50/50 border-t border-slate-200">
                                                    <td :colspan="form.materials.length + 1"
                                                        class="p-0 border-r bg-slate-100">
                                                        <div
                                                            class="px-4 py-2 text-left text-slate-500 font-bold uppercase text-[9px] tracking-wider sticky left-0 w-max">
                                                            Total Set Actual Weight:
                                                            <span class="ml-1 text-slate-800 font-black text-xs">
                                                                {{ calculations.totalWeight(form.materials) }} KGS
                                                            </span>
                                                        </div>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </TabPanel>
                </TabView>
            </div>
        </div>

        <!-- Update Actions Footer (Sticky) -->
        <div class="border-t border-slate-100 bg-slate-50/50 px-6 py-4 flex items-center justify-between gap-3"
            v-if="!isLocked">
            <div>
                <Button v-if="activeTabIndex === 1" label="Back" icon="pi pi-arrow-left" severity="secondary" outlined
                    class="!px-2 !py-0.5 !rounded-xl text-[8px]  uppercase tracking-wider !text-slate-600 hover:!bg-slate-100"
                    @click="activeTabIndex = 0" />
            </div>

            <div class="flex items-center gap-3">
                <Button label="Cancel" severity="secondary" text
                    class="!px-6 !py-2.5 !rounded-xl text-[13px] border border-gray-300 font-bold  tracking-wider text-slate-600 hover:!bg-slate-100"
                    @click="emit('cancel')" />

                <!-- Tab 1: Save & Next Button -->
                <Button v-if="activeTabIndex === 0" label="Save & Next" icon="pi pi-arrow-right" iconPos="right"
                    class="!bg-cyan-600 hover:!bg-cyan-700 !border-cyan-600 !px-8 !py-2.5 !rounded-xl !text-[13px] font-bold uppercase tracking-wider shadow-lg shadow-cyan-100"
                    @click="handleNextTab" />

                <!-- Tab 2: Save Changes Button -->
                <Button v-else label="Save Changes" icon="pi pi-check"
                    class="!bg-cyan-600 hover:!bg-cyan-700 !border-cyan-600 !px-8 !py-2.5 !rounded-xl !text-[13px] font-bold uppercase tracking-wider shadow-lg shadow-cyan-100"
                    :loading="form.processing" @click="submit()" />
            </div>
        </div>

        <div v-else
            class="border-t border-amber-200 bg-amber-50/70 px-6 py-3.5 flex items-center justify-between gap-3 text-xs text-amber-800 font-semibold">
            <div class="flex items-center gap-2">
                <LockClosedIcon class="w-4 h-4 text-amber-600 flex-shrink-0" />
                <span>
                    {{ isCancelled ? 'This batch is cancelled. Editing is locked.'
                        : 'Invoice has already been generated for this batch.Editing is locked.' }}
                </span>
            </div>
            <Button label="Close" severity="secondary" outlined size="small"
                class="!px-4 !py-1.5 !rounded-xl text-xs font-bold" @click="emit('cancel')" />
        </div>



        <!-- Fullscreen Split-Screen Document & Mapping Verification Window -->
        <Dialog :visible="activeUploadReviewId !== null" modal :closable="false" :dismissableMask="false"
            class="!w-[96vw] !h-[94vh] !max-w-none !p-0 !overflow-hidden" :contentClass="'!p-0 !h-full'">
            <BatchSheetReview v-if="activeUploadReviewId" :uploadId="activeUploadReviewId"
                @close="activeUploadReviewId = null" @saved="handleReviewSaved" />
        </Dialog>
    </div>
</template>

<style scoped>
:deep(.batch-tabview .p-tabview-nav) {
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    padding: 0.75rem 1.25rem;
    gap: 0.5rem;
    display: flex;
}

:deep(.batch-tabview .p-tabview-header) {
    margin: 0 !important;
}

:deep(.batch-tabview .p-tabview-nav-link) {
    background: transparent !important;
    border: none !important;
    padding: 0 !important;
    box-shadow: none !important;
    border-radius: 0.75rem !important;
}

:deep(.batch-tabview .p-tabview-ink-bar) {
    display: none !important;
}

:deep(.batch-tabview .p-tabview-panels) {
    padding: 0 !important;
    background: transparent !important;
}

.ocr-fade-enter-active,
.ocr-fade-leave-active {
    transition: opacity 0.2s ease, transform 0.2s ease;
}

.ocr-fade-enter-from,
.ocr-fade-leave-to {
    opacity: 0;
    transform: scale(0.97);
}
</style>
