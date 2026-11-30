<!--
Author: ragul-onemodo
Created: 2026-11-30 08:44:57 Asia/Calcutta (UTC+05:30)
-->
<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuleSubTopNav from '@/Navigation/ModuleSubTopNav.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import BaseDataTable from '@/Components/Base/BaseDataTable.vue';
import Column from 'primevue/column';
import { usePermissions } from '@/Composables/usePermissions';
import { entityLocaleDate } from '@/Utils/entityDateTime';

const props = defineProps<{
    rows: any[];
    truncated: boolean;
    today: string;
    lookaheadDays: number;
}>();

const { can } = usePermissions();
const canEnter = computed(() => can('QC_TEST.UPDATE'));

const bucketMeta: Record<string, { label: string; icon: string; cls: string }> = {
    overdue: { label: 'Overdue', icon: 'pi pi-exclamation-triangle', cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800' },
    today: { label: 'Due today', icon: 'pi pi-clock', cls: 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/50 dark:text-amber-200 dark:border-amber-800' },
    upcoming: { label: 'Upcoming', icon: 'pi pi-calendar', cls: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/50 dark:text-sky-300 dark:border-sky-800' },
};

const bucket = ref<'all' | 'overdue' | 'today' | 'upcoming'>(props.rows.some(r => r.bucket !== 'upcoming') ? 'all' : 'upcoming');
const counts = computed(() => ({
    all: props.rows.length,
    overdue: props.rows.filter(r => r.bucket === 'overdue').length,
    today: props.rows.filter(r => r.bucket === 'today').length,
    upcoming: props.rows.filter(r => r.bucket === 'upcoming').length,
}));
const filtered = computed(() => bucket.value === 'all' ? props.rows : props.rows.filter(r => r.bucket === bucket.value));
const tableFilters = ref({ global: { value: null, matchMode: 'contains' } });

const windowText = (hours: number | null) => {
    if (hours == null) return null;
    return hours >= 24 ? `± ${hours / 24} day${hours / 24 === 1 ? '' : 's'}` : `± ${hours} h`;
};
</script>

<template>
    <AppLayout title="Testing Due Board">
        <template #header>
            <ModuleSubTopNav />
        </template>
        <Head title="Testing Due Board" />

        <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8 space-y-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-gray-900 dark:text-gray-100">Testing Due Board</h1>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Cube sets to crush: overdue, due today and the next {{ lookaheadDays }} days. Test within the permitted window for each age (IS 516).
                    </p>
                </div>
                <Link :href="route('quality.hardened.curing.board')" class="text-sm font-bold text-indigo-600 dark:text-indigo-400 hover:underline">
                    <i class="pi pi-box text-xs mr-1"></i>Curing board
                </Link>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <button
                    v-for="key in (['overdue', 'today', 'upcoming'] as const)"
                    :key="key"
                    type="button"
                    @click="bucket = bucket === key ? 'all' : key"
                    class="text-left rounded-2xl border p-4 cursor-pointer transition-shadow"
                    :class="[bucket === key ? 'ring-2 ring-indigo-500' : '', 'border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900']"
                    :aria-pressed="bucket === key"
                >
                    <div class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                        <i :class="bucketMeta[key].icon" class="text-[10px]"></i>{{ bucketMeta[key].label }}
                    </div>
                    <div class="text-3xl font-black font-mono text-gray-900 dark:text-gray-100 mt-1">{{ counts[key] }}</div>
                    <div class="text-[11px] text-gray-500">cube set(s)</div>
                </button>
            </div>

            <p v-if="truncated" class="text-xs text-amber-700 dark:text-amber-300">
                <i class="pi pi-info-circle mr-1"></i>Showing the 500 earliest sets. Clear old overdue tests to see the rest.
            </p>

            <BaseDataTable
                :value="filtered"
                :dataKey="'test_id'"
                showSearch
                :showAdvancedFilter="false"
                v-model:filters="tableFilters"
                :globalFilterFields="['test_no', 'sample_no', 'grade', 'customer', 'site', 'structure_element']"
                :paginator="true"
                :rows="50"
                :rowsPerPageOptions="[50, 100, 200]"
                :heading="bucket === 'all' ? 'All due sets' : bucketMeta[bucket].label"
                headingIcon="pi pi-calendar"
                class="rounded-2xl overflow-hidden border border-gray-200/80 dark:border-gray-800"
            >
                <template #empty>
                    <div class="text-center py-12 text-sm text-gray-500">Nothing due in this view.</div>
                </template>

                <Column field="due_on" header="Due" sortable style="min-width: 11rem">
                    <template #body="{ data }">
                        <div class="text-sm font-bold font-mono text-gray-900 dark:text-gray-100">{{ entityLocaleDate(data.due_on) }}</div>
                        <span class="inline-flex items-center gap-1 mt-0.5 px-2 py-0.5 rounded-lg border text-[10px] font-bold" :class="bucketMeta[data.bucket].cls">
                            <i :class="bucketMeta[data.bucket].icon" class="text-[9px]"></i>
                            {{ data.bucket === 'overdue' ? `${data.days_overdue} day(s) overdue` : bucketMeta[data.bucket].label }}
                        </span>
                    </template>
                </Column>

                <Column field="age_days" header="Age" sortable style="min-width: 8rem">
                    <template #body="{ data }">
                        <div class="text-xs font-bold text-gray-800 dark:text-gray-200">{{ data.age_label }}</div>
                        <div v-if="windowText(data.window_hours)" class="text-[11px] text-gray-500">Window {{ windowText(data.window_hours) }}</div>
                        <div class="text-[11px] text-gray-500 font-mono">Cast {{ data.cast_on }}</div>
                    </template>
                </Column>

                <Column field="test_no" header="Test / Sample" sortable style="min-width: 13rem">
                    <template #body="{ data }">
                        <div class="text-xs font-mono font-bold text-gray-900 dark:text-gray-100">{{ data.test_no }}</div>
                        <div class="text-[11px] text-gray-500">{{ data.sample_no }}<template v-if="data.test_type"> · {{ data.test_type }}</template></div>
                    </template>
                </Column>

                <Column field="grade" header="Grade / Customer" sortable style="min-width: 13rem">
                    <template #body="{ data }">
                        <div class="text-xs font-bold text-gray-800 dark:text-gray-200">{{ data.grade || '—' }}</div>
                        <div class="text-[11px] text-gray-500">{{ data.customer || '—' }}<template v-if="data.site"> · {{ data.site }}</template></div>
                        <div v-if="data.structure_element" class="text-[11px] text-gray-500">{{ data.structure_element }}</div>
                    </template>
                </Column>

                <Column header="Cubes" style="min-width: 10rem">
                    <template #body="{ data }">
                        <template v-if="data.specimens">
                            <div class="text-xs font-bold text-gray-800 dark:text-gray-200">{{ data.ready }}/{{ data.specimens }} ready</div>
                            <div v-if="data.not_at_lab" class="text-[11px] font-bold text-amber-700 dark:text-amber-300">
                                <i class="pi pi-truck text-[9px] mr-0.5"></i>{{ data.not_at_lab }} not yet at lab / curing
                            </div>
                            <div v-if="data.excluded" class="text-[11px] font-bold text-rose-700 dark:text-rose-300">
                                <i class="pi pi-exclamation-triangle text-[9px] mr-0.5"></i>{{ data.excluded }} excluded
                            </div>
                        </template>
                        <span v-else class="text-[11px] text-gray-500">Cubes not registered</span>
                    </template>
                </Column>

                <Column header="" style="width: 9rem; text-align: right">
                    <template #body="{ data }">
                        <Link
                            v-if="canEnter"
                            :href="route('quality.tests.execute', data.test_id)"
                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700"
                        ><i class="pi pi-play text-[10px]"></i>Enter results</Link>
                        <Link
                            v-else
                            :href="route('quality.tests.execute', { test: data.test_id, view: 1 })"
                            class="text-xs font-bold text-indigo-600 hover:underline"
                        >View</Link>
                    </template>
                </Column>
            </BaseDataTable>
        </div>
    </AppLayout>
</template>
