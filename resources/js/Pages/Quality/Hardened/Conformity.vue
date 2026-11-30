<!--
Author: ragul-onemodo
Created: 2026-11-30 08:56:39 Asia/Calcutta (UTC+05:30)
-->
<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuleSubTopNav from '@/Navigation/ModuleSubTopNav.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, onUnmounted, ref } from 'vue';

const VueApexCharts = defineAsyncComponent(() => import('vue3-apexcharts'));

type Grade = {
    id: number; name: string; fck: number | null; results: number; mean: number | null; sd: number | null; sd_source: string;
    required_mean: number | null; required_min_individual: number | null; groups_pass: number; groups_fail: number; groups_open: number;
    latest_status: string | null; computed_at: string | null; open_results: number;
    limits: { sd_multiplier: number; statistical_mean: number; margin_mean: number; mean_margin: number; individual_margin: number } | null;
};

const props = defineProps<{
    grades: Grade[];
    groups: any[];
    selectedGradeId: number | null;
    acceptanceAge: number;
    groupSize: number;
    establishedAfter: number;
}>();

const selectGrade = (id: number) => {
    if (id === props.selectedGradeId) return;
    router.get(route('quality.hardened.conformity'), { grade_id: id }, { preserveScroll: true, preserveState: false });
};
const selectedGrade = computed(() => props.grades.find(g => g.id === props.selectedGradeId) ?? null);
const expanded = ref<number[]>(props.groups.filter(g => g.status === 'fail').map(g => g.id));
const toggle = (id: number) => {
    expanded.value = expanded.value.includes(id) ? expanded.value.filter(x => x !== id) : [...expanded.value, id];
};

// Status is never conveyed by colour alone: every badge carries an icon and a label.
const statusMeta: Record<string, { label: string; icon: string; cls: string; dot: string }> = {
    pass: { label: 'Conforms', icon: 'pi pi-check-circle', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800', dot: 'bg-emerald-500' },
    fail: { label: 'Does not conform', icon: 'pi pi-times-circle', cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800', dot: 'bg-rose-500' },
    open: { label: 'Collecting results', icon: 'pi pi-hourglass', cls: 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700', dot: 'bg-slate-400' },
};
const fmt = (v: number | null | undefined, d = 2) => (v == null ? '—' : Number(v).toFixed(d));

// ---- Headline numbers across all grades ----
const totals = computed(() => {
    const pass = props.grades.reduce((n, g) => n + g.groups_pass, 0);
    const fail = props.grades.reduce((n, g) => n + g.groups_fail, 0);
    return {
        grades: props.grades.length,
        results: props.grades.reduce((n, g) => n + g.results, 0),
        evaluated: pass + fail,
        fail,
        rate: pass + fail ? Math.round((pass / (pass + fail)) * 1000) / 10 : null,
    };
});

// Progress of the selected grade towards its next group and towards an established SD.
const openSlots = computed(() => selectedGrade.value?.open_results ?? 0);
const sdProgress = computed(() => Math.min(100, Math.round(((selectedGrade.value?.results ?? 0) / props.establishedAfter) * 100)));
const governingRule = computed(() => {
    const l = selectedGrade.value?.limits;
    if (!l) return null;
    return l.statistical_mean >= l.margin_mean ? 'statistical' : 'margin';
});

// ---- Chart: evaluated group means against the required mean (single series, no legend) ----
const isDark = ref(document.documentElement.classList.contains('dark'));
const observer = new MutationObserver(() => { isDark.value = document.documentElement.classList.contains('dark'); });
observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
onUnmounted(() => observer.disconnect());

// Validated with the dataviz palette validator (series blue + critical red, light and dark).
const colors = computed(() => isDark.value
    ? { series: '#3987e5', critical: '#d03b3b', text: '#c3c2b7', grid: '#383835', ref: '#c3c2b7' }
    : { series: '#2a78d6', critical: '#d03b3b', text: '#52514e', grid: '#e7e6e2', ref: '#52514e' });

const evaluated = computed(() => [...props.groups].filter(g => g.status !== 'open').sort((a, b) => a.group_no - b.group_no));
const chartSeries = computed(() => [{
    name: 'Group mean',
    data: evaluated.value.map(g => ({ x: `G${g.group_no}`, y: g.actual_mean, fillColor: g.status === 'fail' ? colors.value.critical : colors.value.series })),
}]);
const chartOptions = computed(() => {
    const c = colors.value;
    const latest = evaluated.value[evaluated.value.length - 1];
    const ys = evaluated.value.flatMap(g => [g.actual_mean, g.required_mean, g.required_min_individual]).filter((v: any) => v != null);
    return {
        chart: { type: 'bar', toolbar: { show: false }, background: 'transparent', fontFamily: 'inherit', animations: { enabled: false } },
        theme: { mode: isDark.value ? 'dark' : 'light' },
        plotOptions: { bar: { columnWidth: '45%', borderRadius: 4, borderRadiusApplication: 'end' } },
        colors: [c.series],
        stroke: { show: true, width: 2, colors: ['transparent'] },
        grid: { borderColor: c.grid, xaxis: { lines: { show: false } } },
        dataLabels: { enabled: false },
        legend: { show: false },
        xaxis: { labels: { style: { colors: c.text } }, axisBorder: { color: c.grid }, axisTicks: { color: c.grid } },
        yaxis: {
            min: Math.floor(Math.min(...ys, 0)),
            max: Math.ceil(Math.max(...ys) + 2),
            labels: { formatter: (v: number) => `${v.toFixed(0)} MPa`, style: { colors: c.text } },
        },
        annotations: latest ? {
            yaxis: [{
                y: latest.required_mean, borderColor: c.ref, strokeDashArray: 4,
                label: { text: `Required mean ${fmt(latest.required_mean, 1)} MPa`, position: 'left', textAnchor: 'start', offsetX: 8, borderWidth: 0, style: { background: 'transparent', color: c.text, fontSize: '11px' } },
            }],
        } : {},
        tooltip: {
            theme: isDark.value ? 'dark' : 'light',
            y: { formatter: (v: number, opts: any) => {
                const g = evaluated.value[opts?.dataPointIndex];
                return g ? `${v.toFixed(2)} MPa (required ${fmt(g.required_mean)}) — ${statusMeta[g.status].label}` : `${v} MPa`;
            } },
        },
    };
});
</script>

<template>
    <AppLayout title="IS 456 Conformity">
        <template #header>
            <ModuleSubTopNav />
        </template>
        <Head title="IS 456 Conformity" />

        <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8 space-y-6">
            <!-- Hero with headline numbers -->
            <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-indigo-900 via-indigo-950 to-slate-900 text-white p-6 sm:p-8 shadow-xl border border-indigo-800/40">
                <div class="absolute -right-10 -bottom-10 w-72 h-72 bg-indigo-500/10 rounded-full blur-3xl pointer-events-none"></div>
                <div class="relative z-10 flex flex-col lg:flex-row lg:items-end lg:justify-between gap-4">
                    <div class="space-y-2 max-w-2xl">
                        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-indigo-500/20 text-indigo-300 border border-indigo-400/20 text-xs font-bold uppercase tracking-wider">
                            <i class="pi pi-shield text-[11px]"></i><span>IS 456 · Table 11</span>
                        </div>
                        <h1 class="text-2xl sm:text-3xl font-black tracking-tight">Strength Conformity</h1>
                        <p class="text-xs sm:text-sm text-indigo-200/80 leading-relaxed">
                            {{ acceptanceAge }}-day results are taken in casting order and checked {{ groupSize }} at a time. A group conforms when its
                            mean and every individual result meet the limits for the grade.
                        </p>
                    </div>
                    <Link :href="route('quality.hardened.due')" class="self-start lg:self-auto inline-flex items-center gap-2 px-4 py-2 rounded-2xl text-xs font-extrabold bg-white/10 hover:bg-white/20 border border-white/20">
                        <i class="pi pi-calendar text-xs"></i>Testing due board
                    </Link>
                </div>

                <div class="relative z-10 grid grid-cols-2 sm:grid-cols-4 gap-3.5 mt-6 pt-6 border-t border-indigo-800/60">
                    <div class="bg-white/5 rounded-2xl p-3.5 border border-white/10">
                        <div class="text-[11px] font-bold text-indigo-300 uppercase tracking-wider">Grades tracked</div>
                        <div class="text-2xl font-black font-mono">{{ totals.grades }}</div>
                    </div>
                    <div class="bg-white/5 rounded-2xl p-3.5 border border-white/10">
                        <div class="text-[11px] font-bold text-cyan-300 uppercase tracking-wider">{{ acceptanceAge }}-day results</div>
                        <div class="text-2xl font-black font-mono text-cyan-200">{{ totals.results }}</div>
                    </div>
                    <div class="bg-white/5 rounded-2xl p-3.5 border border-white/10">
                        <div class="text-[11px] font-bold text-emerald-300 uppercase tracking-wider">Groups conforming</div>
                        <div class="text-2xl font-black font-mono text-emerald-200">{{ totals.rate !== null ? totals.rate + '%' : '—' }}</div>
                        <div class="text-[10px] text-emerald-200/60">{{ totals.evaluated }} group(s) evaluated</div>
                    </div>
                    <div class="bg-white/5 rounded-2xl p-3.5 border border-white/10">
                        <div class="text-[11px] font-bold text-rose-300 uppercase tracking-wider">Non-conforming</div>
                        <div class="text-2xl font-black font-mono text-rose-200">{{ totals.fail }}</div>
                        <div class="text-[10px] text-rose-200/60">each raises an NCR</div>
                    </div>
                </div>
            </div>

            <!-- Nothing at all yet -->
            <div v-if="!grades.length" class="rounded-3xl border border-dashed border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 p-10 text-center space-y-3">
                <div class="w-14 h-14 rounded-2xl bg-indigo-50 dark:bg-indigo-950/50 text-indigo-600 dark:text-indigo-300 flex items-center justify-center mx-auto">
                    <i class="pi pi-chart-bar text-2xl"></i>
                </div>
                <h2 class="text-base font-bold text-gray-900 dark:text-gray-100">No {{ acceptanceAge }}-day results yet</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400 max-w-md mx-auto">
                    Conformity appears here once {{ acceptanceAge }}-day cube sets are tested. The first group is checked after {{ groupSize }} results of the same grade.
                </p>
            </div>

            <template v-else>
                <!-- Grade cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4" role="listbox" aria-label="Grades">
                    <button
                        v-for="g in grades"
                        :key="g.id"
                        type="button"
                        role="option"
                        :aria-selected="g.id === selectedGradeId"
                        @click="selectGrade(g.id)"
                        class="text-left rounded-2xl border bg-white dark:bg-gray-900 p-4 transition-all cursor-pointer hover:shadow-md"
                        :class="g.id === selectedGradeId ? 'border-indigo-500 ring-2 ring-indigo-500/30' : 'border-gray-200 dark:border-gray-800'"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="text-xl font-black text-gray-900 dark:text-gray-100">{{ g.name }}</div>
                                <div class="text-xs text-gray-500">
                                    <template v-if="g.fck != null">fck {{ fmt(g.fck, 0) }} MPa</template>
                                    <span v-else class="font-bold text-amber-700 dark:text-amber-300"><i class="pi pi-exclamation-triangle text-[10px] mr-0.5"></i>fck not set</span>
                                </div>
                            </div>
                            <span v-if="g.latest_status" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg border text-[10px] font-bold" :class="statusMeta[g.latest_status].cls">
                                <i :class="statusMeta[g.latest_status].icon" class="text-[9px]"></i>{{ statusMeta[g.latest_status].label }}
                            </span>
                            <span v-else class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg border text-[10px] font-bold" :class="statusMeta.open.cls">
                                <i class="pi pi-hourglass text-[9px]"></i>Not evaluated
                            </span>
                        </div>
                        <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
                            <div class="rounded-xl bg-gray-50 dark:bg-gray-800/60 py-2">
                                <dt class="text-[10px] uppercase tracking-wider text-gray-500">Results</dt>
                                <dd class="text-sm font-black font-mono text-gray-900 dark:text-gray-100">{{ g.results }}</dd>
                            </div>
                            <div class="rounded-xl bg-gray-50 dark:bg-gray-800/60 py-2">
                                <dt class="text-[10px] uppercase tracking-wider text-gray-500">Mean</dt>
                                <dd class="text-sm font-black font-mono text-gray-900 dark:text-gray-100">{{ fmt(g.mean, 1) }}</dd>
                            </div>
                            <div class="rounded-xl bg-gray-50 dark:bg-gray-800/60 py-2">
                                <dt class="text-[10px] uppercase tracking-wider text-gray-500">SD</dt>
                                <dd class="text-sm font-black font-mono text-gray-900 dark:text-gray-100">{{ fmt(g.sd, 1) }}</dd>
                            </div>
                        </dl>
                        <div class="mt-3 flex items-center gap-3 text-[11px]">
                            <span class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-300 font-bold"><i class="pi pi-check-circle text-[10px]"></i>{{ g.groups_pass }}</span>
                            <span class="inline-flex items-center gap-1 text-rose-700 dark:text-rose-300 font-bold"><i class="pi pi-times-circle text-[10px]"></i>{{ g.groups_fail }}</span>
                            <span class="ml-auto text-gray-500">{{ g.open_results }}/{{ groupSize }} toward next group</span>
                        </div>
                    </button>
                </div>

                <template v-if="selectedGrade">
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                        <!-- Acceptance limits -->
                        <div class="lg:col-span-2 rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5">
                            <div class="flex items-center justify-between gap-2">
                                <h2 class="text-sm font-bold text-gray-900 dark:text-gray-100">Acceptance limits · {{ selectedGrade.name }}</h2>
                                <span class="text-[11px] px-2 py-0.5 rounded-lg font-bold"
                                    :class="selectedGrade.sd_source === 'established' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-200'">
                                    SD {{ selectedGrade.sd_source }}
                                </span>
                            </div>

                            <div v-if="selectedGrade.limits" class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="rounded-2xl bg-indigo-50/70 dark:bg-indigo-950/30 border border-indigo-100 dark:border-indigo-900/50 p-4">
                                    <div class="text-[11px] font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-300">Group mean must reach</div>
                                    <div class="text-3xl font-black font-mono text-gray-900 dark:text-gray-100 mt-1">{{ fmt(selectedGrade.required_mean, 1) }} <span class="text-sm font-bold text-gray-500">MPa</span></div>
                                    <ul class="mt-3 space-y-1 text-xs text-gray-600 dark:text-gray-300">
                                        <li class="flex items-center justify-between gap-2" :class="governingRule === 'statistical' ? 'font-bold text-gray-900 dark:text-gray-100' : ''">
                                            <span>fck + {{ selectedGrade.limits.sd_multiplier }} × SD ({{ fmt(selectedGrade.sd, 2) }}), to nearest 0.5</span>
                                            <span class="font-mono">{{ fmt(selectedGrade.limits.statistical_mean, 1) }}</span>
                                        </li>
                                        <li class="flex items-center justify-between gap-2" :class="governingRule === 'margin' ? 'font-bold text-gray-900 dark:text-gray-100' : ''">
                                            <span>fck + {{ selectedGrade.limits.mean_margin }}</span>
                                            <span class="font-mono">{{ fmt(selectedGrade.limits.margin_mean, 1) }}</span>
                                        </li>
                                    </ul>
                                    <p class="mt-2 text-[11px] text-gray-500">The greater value applies (shown in bold).</p>
                                </div>
                                <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/40 border border-slate-200 dark:border-slate-700 p-4">
                                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">Every result must reach</div>
                                    <div class="text-3xl font-black font-mono text-gray-900 dark:text-gray-100 mt-1">{{ fmt(selectedGrade.required_min_individual, 1) }} <span class="text-sm font-bold text-gray-500">MPa</span></div>
                                    <p class="mt-3 text-xs text-gray-600 dark:text-gray-300">fck − {{ selectedGrade.limits.individual_margin }} for {{ selectedGrade.name }}. One result below this makes the whole group non-conforming.</p>
                                </div>
                            </div>
                            <p v-else class="mt-4 text-sm text-amber-800 dark:text-amber-200 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 px-4 py-3">
                                <i class="pi pi-exclamation-triangle text-xs mr-1"></i>Set the characteristic strength (fck) on this grade to evaluate conformity.
                            </p>
                        </div>

                        <!-- Progress -->
                        <div class="rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 space-y-5">
                            <div>
                                <h2 class="text-sm font-bold text-gray-900 dark:text-gray-100">Next group</h2>
                                <p class="text-xs text-gray-500 mt-0.5">{{ openSlots }} of {{ groupSize }} results collected</p>
                                <div class="mt-3 grid gap-2" :style="{ gridTemplateColumns: `repeat(${groupSize}, minmax(0, 1fr))` }" :aria-label="`${openSlots} of ${groupSize} results collected`">
                                    <div v-for="n in groupSize" :key="n" class="h-10 rounded-xl border-2 flex items-center justify-center text-xs font-bold"
                                        :class="n <= openSlots ? 'border-indigo-500 bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300' : 'border-dashed border-gray-300 dark:border-gray-700 text-gray-400'">
                                        <i v-if="n <= openSlots" class="pi pi-check text-[11px]"></i><span v-else>{{ n }}</span>
                                    </div>
                                </div>
                            </div>
                            <div>
                                <h2 class="text-sm font-bold text-gray-900 dark:text-gray-100">Standard deviation</h2>
                                <p class="text-xs text-gray-500 mt-0.5">
                                    <template v-if="selectedGrade.sd_source === 'established'">Established from the latest {{ establishedAfter }} results.</template>
                                    <template v-else>Assumed until {{ establishedAfter }} results — {{ selectedGrade.results }} so far.</template>
                                </p>
                                <div class="mt-3 h-2.5 rounded-full bg-gray-100 dark:bg-gray-800 overflow-hidden" role="progressbar" :aria-valuenow="sdProgress" aria-valuemin="0" aria-valuemax="100">
                                    <div class="h-full rounded-full bg-indigo-500" :style="{ width: sdProgress + '%' }"></div>
                                </div>
                                <div class="mt-1 text-[11px] text-gray-500 text-right font-mono">{{ selectedGrade.results }}/{{ establishedAfter }}</div>
                            </div>
                        </div>
                    </div>

                    <!-- Chart -->
                    <div v-if="evaluated.length" class="rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5">
                        <h2 class="text-sm font-bold text-gray-900 dark:text-gray-100">Group mean strength · {{ selectedGrade.name }}</h2>
                        <p class="text-xs text-gray-500 mb-2">Dashed line = required mean of the latest group; red bars do not conform (details below).</p>
                        <VueApexCharts type="bar" height="260" :options="chartOptions" :series="chartSeries" />
                    </div>

                    <!-- Groups -->
                    <div class="space-y-3">
                        <h2 class="text-sm font-bold text-gray-900 dark:text-gray-100">Groups · {{ selectedGrade.name }}</h2>

                        <div v-if="!groups.length" class="rounded-2xl border border-dashed border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 p-8 text-center space-y-2">
                            <div class="w-12 h-12 rounded-2xl bg-gray-100 dark:bg-gray-800 text-gray-400 flex items-center justify-center mx-auto"><i class="pi pi-inbox text-xl"></i></div>
                            <p class="text-sm font-bold text-gray-800 dark:text-gray-200">No {{ acceptanceAge }}-day results for {{ selectedGrade.name }} yet</p>
                            <p class="text-xs text-gray-500 max-w-sm mx-auto">The first group is checked after {{ groupSize }} results. Enter {{ acceptanceAge }}-day cube results from the testing due board.</p>
                        </div>

                        <div v-for="group in groups" :key="group.id" class="rounded-2xl border bg-white dark:bg-gray-900 overflow-hidden"
                            :class="group.status === 'fail' ? 'border-rose-200 dark:border-rose-900/60' : 'border-gray-200 dark:border-gray-800'">
                            <button type="button" @click="toggle(group.id)" class="w-full flex flex-wrap items-center gap-x-5 gap-y-2 px-5 py-4 text-left cursor-pointer hover:bg-gray-50/70 dark:hover:bg-gray-800/40" :aria-expanded="expanded.includes(group.id)">
                                <span class="w-9 h-9 rounded-xl bg-gray-100 dark:bg-gray-800 flex items-center justify-center font-black font-mono text-gray-800 dark:text-gray-200">{{ group.group_no }}</span>
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg border text-[11px] font-bold" :class="statusMeta[group.status].cls">
                                    <i :class="statusMeta[group.status].icon" class="text-[10px]"></i>{{ statusMeta[group.status].label }}
                                </span>
                                <span class="text-xs">
                                    <span class="text-gray-500">Mean</span>
                                    <span class="font-mono font-bold text-gray-900 dark:text-gray-100 ml-1">{{ fmt(group.actual_mean) }}</span>
                                    <span class="text-gray-400"> / {{ fmt(group.required_mean) }}</span>
                                </span>
                                <span class="text-xs">
                                    <span class="text-gray-500">Lowest</span>
                                    <span class="font-mono font-bold text-gray-900 dark:text-gray-100 ml-1">{{ fmt(group.actual_min) }}</span>
                                    <span class="text-gray-400"> / {{ fmt(group.required_min_individual) }}</span>
                                </span>
                                <!-- One chip per result: tick or cross plus the value -->
                                <span class="flex flex-wrap gap-1">
                                    <span v-for="item in group.items" :key="item.sequence_no"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[10px] font-mono font-bold border"
                                        :class="item.individual_ok ? 'border-emerald-200 text-emerald-700 dark:border-emerald-800 dark:text-emerald-300' : 'border-rose-300 text-rose-700 dark:border-rose-800 dark:text-rose-300'">
                                        <i :class="item.individual_ok ? 'pi pi-check' : 'pi pi-times'" class="text-[8px]"></i>{{ fmt(item.strength, 1) }}
                                    </span>
                                </span>
                                <i class="ml-auto pi text-xs text-gray-400" :class="expanded.includes(group.id) ? 'pi-chevron-up' : 'pi-chevron-down'"></i>
                            </button>
                            <div v-if="expanded.includes(group.id)" class="border-t border-gray-100 dark:border-gray-800 overflow-x-auto">
                                <table class="min-w-full text-xs">
                                    <thead class="text-[10px] uppercase tracking-wider text-gray-500 bg-gray-50/70 dark:bg-gray-800/40">
                                        <tr>
                                            <th class="px-5 py-2 text-left">#</th>
                                            <th class="px-5 py-2 text-left">Test</th>
                                            <th class="px-5 py-2 text-left">Cast</th>
                                            <th class="px-5 py-2 text-left">Customer / site</th>
                                            <th class="px-5 py-2 text-right">Result (MPa)</th>
                                            <th class="px-5 py-2 text-left">Individual</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                        <tr v-for="item in group.items" :key="item.sequence_no">
                                            <td class="px-5 py-2 font-mono">{{ item.sequence_no }}</td>
                                            <td class="px-5 py-2">
                                                <Link v-if="item.test_id" :href="route('quality.tests.execute', { test: item.test_id, view: 1 })" class="font-mono font-bold text-indigo-600 dark:text-indigo-400 hover:underline">{{ item.test_no }}</Link>
                                                <div class="text-[11px] text-gray-500">{{ item.sample_no }}</div>
                                            </td>
                                            <td class="px-5 py-2 font-mono">{{ item.cast_on }}</td>
                                            <td class="px-5 py-2">{{ item.customer || '—' }}<template v-if="item.site"> · {{ item.site }}</template></td>
                                            <td class="px-5 py-2 text-right font-mono font-bold">{{ fmt(item.strength) }}</td>
                                            <td class="px-5 py-2">
                                                <span v-if="item.individual_ok" class="font-bold text-emerald-700 dark:text-emerald-300"><i class="pi pi-check text-[10px] mr-1"></i>OK</span>
                                                <span v-else class="font-bold text-rose-700 dark:text-rose-300"><i class="pi pi-times text-[10px] mr-1"></i>Below minimum</span>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                                <p class="px-5 py-2 text-[11px] text-gray-500 border-t border-gray-100 dark:border-gray-800">
                                    SD used {{ fmt(group.sd_used) }} MPa ({{ group.sd_source }})<template v-if="group.evaluated_at"> · evaluated {{ group.evaluated_at }}</template>
                                </p>
                            </div>
                        </div>
                    </div>
                </template>
            </template>
        </div>
    </AppLayout>
</template>
