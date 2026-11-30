<!--
Author: ragul-onemodo
Created: 2026-11-30 08:29:11 Asia/Calcutta (UTC+05:30)
-->
<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuleSubTopNav from '@/Navigation/ModuleSubTopNav.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, onUnmounted, ref, watch } from 'vue';
import BaseDataTable from '@/Components/Base/BaseDataTable.vue';
import BaseInput from '@/Components/Base/BaseInput.vue';
import BaseSelect from '@/Components/Base/BaseSelect.vue';
import BaseDatePicker from '@/Components/Base/BaseDatePicker.vue';
import Column from 'primevue/column';
import Toast from 'primevue/toast';
import { useToast } from 'primevue/usetoast';
import { usePermissions } from '@/Composables/usePermissions';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

const props = defineProps<{
    logs: any[];
    tanks: any[];
    filters: { tank_id: number | null; from: string; to: string };
}>();

const toast = useToast();
const page = usePage();
const { can } = usePermissions();
const canCreate = computed(() => can('QC_CURING.CREATE'));
const canDelete = computed(() => can('QC_CURING.UPDATE'));

const filterForm = ref({ ...props.filters });
const applyFilters = () => {
    router.get(route('quality.hardened.curing-logs.index'), {
        tank_id: filterForm.value.tank_id || undefined,
        from: filterForm.value.from || undefined,
        to: filterForm.value.to || undefined,
    }, { preserveScroll: true, preserveState: true });
};

const nowLocal = () => {
    const d = new Date();
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const form = useForm({
    equipment_id: props.filters.tank_id ?? (props.tanks.length === 1 ? props.tanks[0].id : null),
    logged_at: nowLocal(),
    water_temp_c: '' as string | number,
    remarks: '',
});
const selectedTankForForm = computed(() => props.tanks.find(t => t.id === form.equipment_id));
const submit = () => {
    form.post(route('quality.hardened.curing-logs.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.water_temp_c = '';
            form.remarks = '';
            form.logged_at = nowLocal();
        },
    });
};

const removeLog = (log: any) => {
    if (!window.confirm(`Remove the ${log.water_temp_c} °C reading of ${log.logged_at}?`)) return;
    router.delete(route('quality.hardened.curing-logs.destroy', log.id), { preserveScroll: true });
};

// ---- Chart: one tank at a time (single series, so no legend; the title names the tank) ----
const chartTank = computed(() => props.tanks.find(t => t.id === props.filters.tank_id) ?? (props.tanks.length === 1 ? props.tanks[0] : null));
const chartLogs = computed(() => chartTank.value
    ? [...props.logs].filter(l => l.tank_id === chartTank.value.id).reverse()
    : []);

const isDark = ref(document.documentElement.classList.contains('dark'));
const observer = new MutationObserver(() => { isDark.value = document.documentElement.classList.contains('dark'); });
observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
onUnmounted(() => observer.disconnect());

// Validated with the dataviz palette validator (series blue + critical red, light and dark).
const colors = computed(() => isDark.value
    ? { series: '#3987e5', critical: '#d03b3b', text: '#c3c2b7', grid: '#383835', band: 'rgba(57,135,229,0.10)', surface: '#1a1a19' }
    : { series: '#2a78d6', critical: '#d03b3b', text: '#52514e', grid: '#e7e6e2', band: 'rgba(42,120,214,0.08)', surface: '#fcfcfb' });

const toTime = (value: string) => new Date(value.replace(' ', 'T')).getTime();

const chartSeries = computed(() => [{
    name: 'Water temperature',
    data: chartLogs.value.map(l => ({ x: toTime(l.logged_at), y: l.water_temp_c })),
}]);

const chartOptions = computed(() => {
    const tank = chartTank.value;
    const c = colors.value;
    const ys = chartLogs.value.map(l => l.water_temp_c);
    const lo = Math.floor(Math.min(tank?.min ?? 25, ...ys) - 1);
    const hi = Math.ceil(Math.max(tank?.max ?? 29, ...ys) + 1);
    return {
        chart: { type: 'line', toolbar: { show: false }, zoom: { enabled: false }, background: 'transparent', fontFamily: 'inherit', animations: { enabled: false } },
        theme: { mode: isDark.value ? 'dark' : 'light' },
        colors: [c.series],
        stroke: { width: 2, curve: 'straight' },
        markers: {
            size: 4,
            strokeWidth: 2,
            strokeColors: c.surface,
            hover: { size: 6 },
            discrete: chartLogs.value
                .map((l, i) => (l.within_range ? null : { seriesIndex: 0, dataPointIndex: i, fillColor: c.critical, strokeColor: c.surface, size: 6 }))
                .filter(Boolean),
        },
        grid: { borderColor: c.grid, strokeDashArray: 0, xaxis: { lines: { show: false } } },
        xaxis: { type: 'datetime', labels: { datetimeUTC: false, style: { colors: c.text } }, axisBorder: { color: c.grid }, axisTicks: { color: c.grid } },
        yaxis: { min: lo, max: hi, tickAmount: Math.min(8, hi - lo), labels: { formatter: (v: number) => `${v.toFixed(0)} °C`, style: { colors: c.text } } },
        annotations: tank ? {
            yaxis: [{
                y: tank.min, y2: tank.max, fillColor: c.band, opacity: 1, borderColor: 'transparent',
                label: { text: `Allowed ${tank.min}–${tank.max} °C`, position: 'left', textAnchor: 'start', offsetX: 8, style: { background: 'transparent', color: c.text, fontSize: '11px' } },
            }],
        } : {},
        tooltip: {
            theme: isDark.value ? 'dark' : 'light',
            x: { format: 'dd MMM yyyy HH:mm' },
            y: { formatter: (v: number, opts: any) => {
                const log = chartLogs.value[opts?.dataPointIndex];
                return `${v.toFixed(1)} °C${log && !log.within_range ? ' (out of range)' : ''}`;
            } },
        },
        legend: { show: false },
        dataLabels: { enabled: false },
    };
});

const outOfRange = computed(() => props.logs.filter(l => !l.within_range).length);
const tableFilters = ref({ global: { value: null, matchMode: 'contains' } });

watch(
    () => (page.props as any).flash,
    (flash: any) => {
        if (flash?.success) toast.add({ severity: 'success', summary: 'Saved', detail: flash.success, life: 2500 });
        if (flash?.error) toast.add({ severity: 'warn', summary: 'Attention', detail: flash.error, life: 5000 });
    },
    { immediate: true, deep: true }
);
</script>

<template>
    <AppLayout title="Curing Logs">
        <template #header>
            <ModuleSubTopNav />
        </template>
        <Head title="Curing Tank Logs" />
        <Toast />

        <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8 space-y-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-gray-900 dark:text-gray-100">Curing Tank Logs</h1>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Record curing water temperature at least once a day. Readings outside a tank's range raise a dashboard alert.
                    </p>
                </div>
                <Link :href="route('quality.hardened.curing.board')" class="text-sm font-bold text-indigo-600 dark:text-indigo-400 hover:underline">
                    <i class="pi pi-box text-xs mr-1"></i>Curing board
                </Link>
            </div>

            <div v-if="!tanks.length" class="rounded-2xl border border-amber-200 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/30 px-4 py-3 text-sm text-amber-800 dark:text-amber-200">
                <i class="pi pi-info-circle mr-1"></i>No curing tank is set up for this plant.
                <Link :href="route('quality.config.lab-equipment.index')" class="font-bold underline">Add one under Lab Equipment</Link>.
            </div>

            <!-- Entry -->
            <form v-if="canCreate && tanks.length" @submit.prevent="submit" class="rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-4 grid grid-cols-1 md:grid-cols-5 gap-3 items-end">
                <BaseSelect v-model="form.equipment_id" :options="tanks" optionLabel="label" optionValue="id" label="Curing tank" required :error="form.errors.equipment_id" />
                <BaseDatePicker v-model="form.logged_at" label="Reading time" showTime required :error="form.errors.logged_at" />
                <BaseInput
                    v-model="form.water_temp_c"
                    type="number"
                    step="0.1"
                    label="Water temperature (°C)"
                    required
                    :hint="selectedTankForForm ? `Allowed ${selectedTankForForm.min}–${selectedTankForForm.max} °C` : undefined"
                    :error="form.errors.water_temp_c"
                />
                <BaseInput v-model="form.remarks" label="Remarks" :error="form.errors.remarks" />
                <button type="submit" :disabled="form.processing" class="h-10 px-4 rounded-xl text-xs font-extrabold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 cursor-pointer">
                    <i class="pi pi-plus text-[10px] mr-1"></i>Record reading
                </button>
            </form>

            <!-- Filters: one row above the chart -->
            <div class="flex flex-wrap items-end gap-3">
                <BaseSelect
                    v-model="filterForm.tank_id"
                    :options="[{ label: 'All tanks', id: null }, ...tanks]"
                    optionLabel="label"
                    optionValue="id"
                    label="Tank"
                    class="w-64"
                    @update:modelValue="applyFilters"
                />
                <BaseDatePicker v-model="filterForm.from" label="From" class="w-44" @update:modelValue="applyFilters" />
                <BaseDatePicker v-model="filterForm.to" label="To" class="w-44" @update:modelValue="applyFilters" />
                <div class="ml-auto text-xs text-gray-500">
                    {{ logs.length }} reading(s)<template v-if="outOfRange"> · <span class="font-bold text-rose-600 dark:text-rose-400"><i class="pi pi-exclamation-triangle text-[10px] mr-0.5"></i>{{ outOfRange }} out of range</span></template>
                </div>
            </div>

            <!-- Chart -->
            <div class="rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-4">
                <template v-if="chartTank && chartLogs.length">
                    <h2 class="text-sm font-bold text-gray-900 dark:text-gray-100">Water temperature · {{ chartTank.label }}</h2>
                    <p class="text-xs text-gray-500 mb-2">Shaded band = allowed range; red points are out-of-range readings.</p>
                    <VueApexCharts type="line" height="280" :options="chartOptions" :series="chartSeries" />
                </template>
                <p v-else-if="!chartTank" class="py-8 text-center text-sm text-gray-500">Select a tank to see its temperature chart.</p>
                <p v-else class="py-8 text-center text-sm text-gray-500">No readings for {{ chartTank.label }} in this period.</p>
            </div>

            <!-- Table view -->
            <BaseDataTable
                :value="logs"
                dataKey="id"
                showSearch
                :showAdvancedFilter="false"
                v-model:filters="tableFilters"
                :globalFilterFields="['tank', 'logged_at', 'logged_by', 'remarks']"
                :paginator="true"
                :rows="50"
                heading="Readings"
                headingIcon="pi pi-list"
                class="rounded-2xl overflow-hidden border border-gray-200/80 dark:border-gray-800"
            >
                <template #empty><div class="text-center py-10 text-sm text-gray-500">No readings in this period.</div></template>
                <Column field="logged_at" header="Time" sortable style="min-width: 10rem">
                    <template #body="{ data }"><span class="text-xs font-mono">{{ data.logged_at }}</span></template>
                </Column>
                <Column field="tank" header="Tank" sortable style="min-width: 12rem" />
                <Column field="water_temp_c" header="Temperature" sortable style="min-width: 10rem">
                    <template #body="{ data }">
                        <span class="text-sm font-mono font-bold text-gray-900 dark:text-gray-100">{{ data.water_temp_c.toFixed(1) }} °C</span>
                    </template>
                </Column>
                <Column field="within_range" header="Status" sortable style="min-width: 9rem">
                    <template #body="{ data }">
                        <span v-if="data.within_range" class="text-xs font-bold text-emerald-700 dark:text-emerald-400"><i class="pi pi-check-circle text-[10px] mr-1"></i>In range</span>
                        <span v-else class="text-xs font-bold text-rose-700 dark:text-rose-400"><i class="pi pi-exclamation-triangle text-[10px] mr-1"></i>Out of range</span>
                    </template>
                </Column>
                <Column field="logged_by" header="By" style="min-width: 8rem" />
                <Column field="remarks" header="Remarks" style="min-width: 12rem" />
                <Column v-if="canDelete" header="" style="width: 4rem; text-align: right">
                    <template #body="{ data }">
                        <button type="button" @click="removeLog(data)" class="p-1 rounded-lg text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/50 cursor-pointer" title="Remove reading">
                            <i class="pi pi-trash text-[11px]"></i>
                        </button>
                    </template>
                </Column>
            </BaseDataTable>
        </div>
    </AppLayout>
</template>
