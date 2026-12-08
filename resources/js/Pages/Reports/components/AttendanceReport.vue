<!--
Author: Cipher
Created: 2026-10-27 15:37:34 Asia/Calcutta (UTC+05:30)
-->
<script setup>
import { computed } from 'vue';
import BaseDataTable from '@/Components/Base/BaseDataTable.vue';
import Column from 'primevue/column';
const props = defineProps({ reportData: { type: Object, required: true } });
const columns = computed(() => Object.entries(props.reportData.columns || {}));
const summaries = computed(() => [
    ['Employees', props.reportData.total_employees], ['Attendance Records', props.reportData.total_records],
    ...columns.value.filter(([field]) => field.endsWith('_hours'))
        .map(([field, label]) => [label, formatDuration(props.reportData.totals?.[field])]),
]);
const format = value => typeof value === 'number' ? value.toLocaleString('en-IN', { maximumFractionDigits: 2 }) : value ?? '—';
function formatDuration(hours) {
    if (hours == null || hours === '' || !Number.isFinite(Number(hours))) return '—';
    const minutes = Math.round(Math.abs(Number(hours)) * 60);
    const sign = hours < 0 && minutes > 0 ? '-' : '';
    return sign + String(Math.floor(minutes / 60)).padStart(2, '0') + ':' + String(minutes % 60).padStart(2, '0');
}
const formatCell = (field, value) => field.endsWith('_hours') ? formatDuration(value) : format(value);
</script>

<template>
    <div class="space-y-4">
        <img :src="reportData.logo" alt="Report logo" class="h-auto max-h-12 max-w-48 object-contain" />
        <section v-if="reportData.period_summary">
            <h3 class="mb-2 font-semibold">Consolidated attendance</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead><tr><th v-for="(label, field) in reportData.period_summary.columns" :key="field" class="p-2">{{ label }}</th></tr></thead>
                    <tbody><tr><td v-for="(_, field) in reportData.period_summary.columns" :key="field" class="p-2 tabular-nums">{{ formatCell(field, reportData.period_summary.values[field]) }}</td></tr></tbody>
                </table>
            </div>
        </section>
        <div v-else class="grid grid-cols-2 gap-3 lg:grid-cols-5">
            <div v-for="[label, value] in summaries" :key="label" class="rounded border border-slate-200 bg-white p-4">
                <p class="text-xs text-slate-500">{{ label }}</p>
                <p class="mt-1 text-lg font-bold text-slate-800">{{ format(value) }}</p>
            </div>
        </div>
        <h3 v-if="reportData.period_summary" class="font-semibold">Daily attendance</h3>
        <BaseDataTable :value="reportData.transactions || []" dataKey="id" paginator :rows="25" :showSerial="true">
            <Column v-for="[field, label] in columns" :key="field" :field="field" :header="label" sortable>
                <template #body="{ data }"><span
                        :class="field.endsWith('_hours') ? 'block text-right tabular-nums' : ''">{{ formatCell(field, data[field])
                        }}</span></template>
                <template #footer>{{ field in (reportData.totals || {}) ? formatCell(field, reportData.totals[field]) : ''
                    }}</template>
            </Column>
            <template #empty>No attendance records match the selected filters.</template>
        </BaseDataTable>
        <footer class="bg-slate-100 px-3 py-2 text-center text-[10px] text-slate-700">{{ reportData.footer }}</footer>
    </div>
</template>
