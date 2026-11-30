<!--
Author: ragul-onemodo
Created: 2026-11-30 11:30:07 Asia/Calcutta (UTC+05:30)
-->
<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuleSubTopNav from '@/Navigation/ModuleSubTopNav.vue';
import { Head, router } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, onUnmounted, ref } from 'vue';
import BaseDataTable from '@/Components/Base/BaseDataTable.vue';
import BaseSelect from '@/Components/Base/BaseSelect.vue';
import BaseDatePicker from '@/Components/Base/BaseDatePicker.vue';
import Column from 'primevue/column';
import { usePermissions } from '@/Composables/usePermissions';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

const props = defineProps<{
    reports: { key: string; label: string }[];
    report: { key: string; title: string; description: string; columns: [string, string, string][]; rows: any[]; chart: any };
    filters: { report: string; from: string; to: string; grade_id?: number };
    grades: { id: number; name: string }[];
}>();

const { can } = usePermissions();
const form = ref({ ...props.filters, grade_id: props.filters.grade_id ?? null });
const load = (overrides: Record<string, any> = {}) => {
    const params = { ...form.value, ...overrides };
    router.get(route('quality.reports.hardened'), {
        report: params.report,
        from: params.from || undefined,
        to: params.to || undefined,
        grade_id: params.grade_id || undefined,
    }, { preserveScroll: true });
};
const exportUrl = computed(() => route('quality.reports.hardened.export', {
    report: props.filters.report, from: props.filters.from, to: props.filters.to,
    ...(props.filters.grade_id ? { grade_id: props.filters.grade_id } : {}),
}));
const datesIgnored = computed(() => ['due_overdue', 'calibration'].includes(props.report.key));
const tableFilters = ref({ global: { value: null, matchMode: 'contains' } });

// Status cells always pair colour with an icon and a text label.
const statusMeta: Record<string, { icon: string; cls: string }> = {
    pass: { icon: 'pi pi-check-circle', cls: 'text-emerald-700 dark:text-emerald-300' },
    valid: { icon: 'pi pi-check-circle', cls: 'text-emerald-700 dark:text-emerald-300' },
    in_range: { icon: 'pi pi-check-circle', cls: 'text-emerald-700 dark:text-emerald-300' },
    closed: { icon: 'pi pi-check-circle', cls: 'text-emerald-700 dark:text-emerald-300' },
    tested: { icon: 'pi pi-check-circle', cls: 'text-emerald-700 dark:text-emerald-300' },
    fail: { icon: 'pi pi-times-circle', cls: 'text-rose-700 dark:text-rose-300' },
    expired: { icon: 'pi pi-times-circle', cls: 'text-rose-700 dark:text-rose-300' },
    out_of_range: { icon: 'pi pi-exclamation-triangle', cls: 'text-rose-700 dark:text-rose-300' },
    overdue: { icon: 'pi pi-exclamation-triangle', cls: 'text-rose-700 dark:text-rose-300' },
    critical: { icon: 'pi pi-times-circle', cls: 'text-rose-700 dark:text-rose-300' },
    damaged: { icon: 'pi pi-ban', cls: 'text-rose-700 dark:text-rose-300' },
    discarded: { icon: 'pi pi-ban', cls: 'text-rose-700 dark:text-rose-300' },
    open: { icon: 'pi pi-exclamation-circle', cls: 'text-amber-700 dark:text-amber-300' },
    expiring: { icon: 'pi pi-clock', cls: 'text-amber-700 dark:text-amber-300' },
    due_today: { icon: 'pi pi-clock', cls: 'text-amber-700 dark:text-amber-300' },
    major: { icon: 'pi pi-exclamation-triangle', cls: 'text-amber-700 dark:text-amber-300' },
    investigating: { icon: 'pi pi-search', cls: 'text-amber-700 dark:text-amber-300' },
    partial: { icon: 'pi pi-exclamation-circle', cls: 'text-amber-700 dark:text-amber-300' },
    not_checked: { icon: 'pi pi-minus-circle', cls: 'text-slate-500 dark:text-slate-400' },
};
const statusText = (v: string | null) => (v ? v.replaceAll('_', ' ') : '—');
const fmtNumber = (v: any) => (v === null || v === undefined || v === '' ? '—' : Number.isInteger(Number(v)) ? String(v) : Number(v).toFixed(2));

// ---- Strength trend chart (single grade): 7-day vs 28-day monthly averages ----
const isDark = ref(document.documentElement.classList.contains('dark'));
const observer = new MutationObserver(() => { isDark.value = document.documentElement.classList.contains('dark'); });
observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
onUnmounted(() => observer.disconnect());

// Validated with the dataviz palette validator (slots 1 and 2, light and dark).
const chartColors = computed(() => isDark.value
    ? { a: '#3987e5', b: '#d95926', text: '#c3c2b7', grid: '#383835', ref: '#c3c2b7' }
    : { a: '#2a78d6', b: '#eb6834', text: '#52514e', grid: '#e7e6e2', ref: '#52514e' });
const chart = computed(() => props.report.chart);
const chartOptions = computed(() => {
    const c = chartColors.value;
    const last = (chart.value?.categories?.length ?? 1) - 1;
    return {
        chart: { type: 'line', toolbar: { show: false }, zoom: { enabled: false }, background: 'transparent', fontFamily: 'inherit', animations: { enabled: false } },
        theme: { mode: isDark.value ? 'dark' : 'light' },
        colors: [c.a, c.b],
        stroke: { width: 2, curve: 'straight' },
        markers: { size: 4, strokeWidth: 2, strokeColors: isDark.value ? '#1a1a19' : '#fcfcfb', hover: { size: 6 } },
        grid: { borderColor: c.grid, xaxis: { lines: { show: false } } },
        legend: { show: true, position: 'top', horizontalAlign: 'left', labels: { colors: c.text } },
        // Direct labels on the last point of each series (identity never relies on colour alone).
        dataLabels: {
            enabled: true,
            formatter: (v: number, opts: any) => (opts.dataPointIndex === last && v != null ? `${opts.w.globals.seriesNames[opts.seriesIndex]} ${v.toFixed(1)}` : ''),
            background: { enabled: false },
            style: { colors: [c.text], fontSize: '11px', fontWeight: 600 },
            offsetY: -8,
        },
        xaxis: { categories: chart.value?.categories ?? [], labels: { style: { colors: c.text } }, axisBorder: { color: c.grid }, axisTicks: { color: c.grid } },
        yaxis: { labels: { formatter: (v: number) => `${v.toFixed(0)} MPa`, style: { colors: c.text } } },
        annotations: chart.value?.reference ? {
            yaxis: [{ y: chart.value.reference.value, borderColor: c.ref, strokeDashArray: 4,
                label: { text: `fck ${chart.value.reference.value} MPa`, position: 'left', textAnchor: 'start', offsetX: 8, borderWidth: 0, style: { background: 'transparent', color: c.text, fontSize: '11px' } } }],
        } : {},
        tooltip: { theme: isDark.value ? 'dark' : 'light', shared: true, intersect: false, y: { formatter: (v: number) => (v == null ? '—' : `${v.toFixed(2)} MPa`) } },
    };
});
</script>

<template>
    <AppLayout title="Hardened Concrete Reports">
        <template #header>
            <ModuleSubTopNav />
        </template>
        <Head title="Hardened Concrete Reports" />

        <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8 space-y-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-gray-900 dark:text-gray-100">Hardened Concrete Reports</h1>
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ report.description }}</p>
                </div>
                <a v-if="can('QC_REPORT.EXPORT')" :href="exportUrl"
                    class="px-4 py-2 rounded-xl text-xs font-extrabold text-white bg-emerald-600 hover:bg-emerald-700">
                    <i class="pi pi-file-excel text-[10px] mr-1"></i>Export to Excel
                </a>
            </div>

            <div class="flex flex-wrap gap-1.5" role="tablist">
                <button v-for="r in reports" :key="r.key" type="button" role="tab" :aria-selected="report.key === r.key"
                    @click="form.report = r.key; load()"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold cursor-pointer"
                    :class="report.key === r.key ? 'bg-indigo-600 text-white' : 'bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-700'">
                    {{ r.label }}
                </button>
            </div>

            <!-- Filters: one row above the chart and table -->
            <div class="flex flex-wrap items-end gap-3">
                <BaseDatePicker v-model="form.from" label="From" class="w-44" :disabled="datesIgnored" @update:modelValue="load()" />
                <BaseDatePicker v-model="form.to" label="To" class="w-44" :disabled="datesIgnored" @update:modelValue="load()" />
                <BaseSelect v-if="report.key !== 'curing_log' && report.key !== 'calibration'" v-model="form.grade_id"
                    :options="grades" optionLabel="name" optionValue="id" label="Grade" showClear class="w-48"
                    @update:modelValue="load()" />
                <span class="ml-auto text-xs text-gray-500">{{ report.rows.length }} row(s)</span>
            </div>

            <div v-if="report.key === 'strength_trend'" class="rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-4">
                <template v-if="chart">
                    <h2 class="text-sm font-bold text-gray-900 dark:text-gray-100">Monthly average strength · {{ grades.find(g => g.id === filters.grade_id)?.name }}</h2>
                    <VueApexCharts type="line" height="280" :options="chartOptions" :series="chart.series" />
                </template>
                <p v-else class="py-6 text-center text-sm text-gray-500">Select a grade to see its 7-day and 28-day trend chart.</p>
            </div>

            <BaseDataTable
                :value="report.rows"
                showSearch
                :showAdvancedFilter="false"
                v-model:filters="tableFilters"
                :globalFilterFields="report.columns.filter(c => c[2] !== 'number').map(c => c[0])"
                :paginator="true"
                :rows="50"
                :rowsPerPageOptions="[50, 100, 200]"
                :heading="report.title"
                headingIcon="pi pi-table"
                class="rounded-2xl overflow-hidden border border-gray-200/80 dark:border-gray-800"
            >
                <template #empty><div class="text-center py-12 text-sm text-gray-500">No data for these filters.</div></template>
                <Column v-for="[key, label, type] in report.columns" :key="key" :field="key" :header="label" sortable>
                    <template #body="{ data }">
                        <span v-if="type === 'status'" class="inline-flex items-center gap-1 text-xs font-bold capitalize" :class="statusMeta[data[key]]?.cls ?? 'text-gray-700 dark:text-gray-300'">
                            <i v-if="statusMeta[data[key]]" :class="statusMeta[data[key]].icon" class="text-[10px]"></i>{{ statusText(data[key]) }}
                        </span>
                        <span v-else-if="type === 'number'" class="text-xs font-mono">{{ fmtNumber(data[key]) }}</span>
                        <span v-else-if="type === 'date'" class="text-xs font-mono whitespace-nowrap">{{ data[key] || '—' }}</span>
                        <span v-else class="text-xs">{{ data[key] ?? '—' }}</span>
                    </template>
                </Column>
            </BaseDataTable>
        </div>
    </AppLayout>
</template>
