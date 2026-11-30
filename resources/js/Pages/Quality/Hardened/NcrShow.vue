<!--
Author: ragul-onemodo
Created: 2026-11-30 09:04:25 Asia/Calcutta (UTC+05:30)
-->
<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuleSubTopNav from '@/Navigation/ModuleSubTopNav.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import BaseInput from '@/Components/Base/BaseInput.vue';
import BaseSelect from '@/Components/Base/BaseSelect.vue';
import BaseDatePicker from '@/Components/Base/BaseDatePicker.vue';
import MultiSelect from 'primevue/multiselect';
import Toast from 'primevue/toast';
import { useToast } from 'primevue/usetoast';
import { usePermissions } from '@/Composables/usePermissions';
import { entityToday } from '@/Utils/entityDateTime';
import { ncrDecisionLabels, ncrSeverityMeta, ncrSourceLabel, ncrStatusMeta } from '@/Utils/qcNcrMeta';

const props = defineProps<{
    ncr: any;
    investigationTypes: { id: number; name: string; test_family: string | null }[];
    investigationMethods: string[];
    decisions: string[];
    severities: string[];
}>();

const toast = useToast();
const page = usePage();
const { can } = usePermissions();
const isClosed = computed(() => props.ncr.status === 'closed');
const canUpdate = computed(() => !isClosed.value && can('QC_NCR.UPDATE'));
const canClose = computed(() => !isClosed.value && can('QC_NCR.CLOSE'));

const capa = useForm({
    severity: props.ncr.severity,
    description: props.ncr.description ?? '',
    root_cause: props.ncr.root_cause ?? '',
    corrective_action: props.ncr.corrective_action ?? '',
    preventive_action: props.ncr.preventive_action ?? '',
    investigation_method: props.ncr.investigation_method ?? 'none',
});
const saveCapa = () => capa.put(route('quality.hardened.ncr.update', props.ncr.id), { preserveScroll: true });

const methodLabels: Record<string, string> = { none: 'None', core: 'Core test', rebound: 'Rebound hammer', upv: 'Ultrasonic pulse velocity', load_test: 'Load test' };
const familyHint = (family: string | null) => (family && ['core', 'rebound', 'upv'].includes(family) ? ` (${methodLabels[family]})` : '');
const investigation = useForm({
    investigation_method: (props.ncr.investigation_method && props.ncr.investigation_method !== 'none') ? props.ncr.investigation_method : 'core',
    sample_date: entityToday(),
    structure_element: props.ncr.test?.structure_element ?? '',
    test_type_ids: [] as number[],
    remarks: '',
});
const createInvestigation = () => investigation.post(route('quality.hardened.ncr.investigation-sample', props.ncr.id), {
    preserveScroll: true,
    onSuccess: () => investigation.reset('test_type_ids', 'remarks'),
});

const closing = useForm({ decision: 'accepted', closure_remarks: '' });
const closeNcr = () => closing
    .transform(data => ({
        ...data,
        root_cause: capa.root_cause,
        corrective_action: capa.corrective_action,
        preventive_action: capa.preventive_action,
    }))
    .post(route('quality.hardened.ncr.close', props.ncr.id), { preserveScroll: true });

const fmt = (v: number | null | undefined, d = 2) => (v == null ? '—' : Number(v).toFixed(d));
const textareaCls = 'w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2 text-sm text-gray-800 dark:text-gray-200 focus:ring-2 focus:ring-indigo-500 disabled:opacity-70';

watch(
    () => (page.props as any).flash,
    (flash: any) => {
        if (flash?.success) toast.add({ severity: 'success', summary: 'Done', detail: flash.success, life: 2500 });
        if (flash?.error) toast.add({ severity: 'error', summary: 'Error', detail: flash.error, life: 4000 });
    },
    { immediate: true, deep: true }
);
</script>

<template>
    <AppLayout :title="ncr.ncr_no">
        <template #header>
            <ModuleSubTopNav />
        </template>
        <Head :title="`NCR ${ncr.ncr_no}`" />
        <Toast />

        <div class="max-w-6xl mx-auto py-6 px-4 sm:px-6 lg:px-8 space-y-5">
            <Link :href="route('quality.hardened.ncr.index')" class="text-xs font-bold text-indigo-600 dark:text-indigo-400 hover:underline">
                <i class="pi pi-arrow-left text-[10px] mr-1"></i>Non-conformance register
            </Link>

            <!-- Header -->
            <div class="rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 space-y-3">
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-xl font-black font-mono text-gray-900 dark:text-gray-100">{{ ncr.ncr_no }}</h1>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg border text-[11px] font-bold" :class="ncrStatusMeta[ncr.status]?.cls">
                        <i :class="ncrStatusMeta[ncr.status]?.icon" class="text-[10px]"></i>{{ ncrStatusMeta[ncr.status]?.label }}
                    </span>
                    <span class="inline-flex items-center gap-1 text-xs font-bold" :class="ncrSeverityMeta[ncr.severity]?.cls">
                        <i :class="ncrSeverityMeta[ncr.severity]?.icon" class="text-[10px]"></i>{{ ncrSeverityMeta[ncr.severity]?.label }}
                    </span>
                    <span class="text-xs text-gray-500">{{ ncrSourceLabel(ncr.source_type) }}</span>
                </div>
                <p class="text-sm text-gray-800 dark:text-gray-200">{{ ncr.description }}</p>
                <dl class="grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-2 text-xs">
                    <div><dt class="text-gray-500">Grade</dt><dd class="font-bold text-gray-800 dark:text-gray-200">{{ ncr.grade || '—' }}</dd></div>
                    <div><dt class="text-gray-500">Customer</dt><dd class="font-bold text-gray-800 dark:text-gray-200">{{ ncr.customer || '—' }}</dd></div>
                    <div><dt class="text-gray-500">Dispatch</dt><dd class="font-bold text-gray-800 dark:text-gray-200">{{ ncr.dispatch_no || '—' }}</dd></div>
                    <div><dt class="text-gray-500">Raised</dt><dd class="font-bold text-gray-800 dark:text-gray-200">{{ ncr.raised_at }}<template v-if="ncr.raised_by"> · {{ ncr.raised_by }}</template></dd></div>
                    <div v-if="ncr.test" class="col-span-2">
                        <dt class="text-gray-500">Test</dt>
                        <dd class="font-bold">
                            <Link :href="route('quality.tests.execute', { test: ncr.test.id, view: 1 })" class="font-mono text-indigo-600 dark:text-indigo-400 hover:underline">{{ ncr.test.test_no }}</Link>
                            <span class="text-gray-600 dark:text-gray-300 font-normal"> · {{ ncr.test.sample_no }} · {{ ncr.test.age_days }} days<template v-if="ncr.test.structure_element"> · {{ ncr.test.structure_element }}</template></span>
                        </dd>
                    </div>
                    <div v-if="isClosed" class="col-span-2">
                        <dt class="text-gray-500">Closed</dt>
                        <dd class="font-bold text-gray-800 dark:text-gray-200">{{ ncr.closed_at }} · {{ ncr.closed_by }} · {{ ncrDecisionLabels[ncr.decision] ?? ncr.decision }}</dd>
                    </div>
                </dl>
                <p v-if="isClosed && ncr.closure_remarks" class="text-xs text-gray-600 dark:text-gray-300"><span class="font-bold">Closure remarks:</span> {{ ncr.closure_remarks }}</p>
            </div>

            <!-- Source evidence -->
            <div v-if="ncr.set" class="rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-800 flex flex-wrap gap-x-6 gap-y-1 text-xs">
                    <span class="font-bold text-gray-900 dark:text-gray-100">Cube set · {{ ncr.set.age_label }}</span>
                    <span>Cast {{ ncr.set.cast_on }} · tested {{ ncr.set.tested_on || '—' }}</span>
                    <span class="font-mono">Average {{ fmt(ncr.set.average) }} / minimum {{ fmt(ncr.set.minimum) }} MPa</span>
                    <span v-if="ncr.set.ctm_calibration_ref" class="text-gray-500">CTM calibration {{ ncr.set.ctm_calibration_ref }}</span>
                </div>
                <p v-if="ncr.set.error_reason" class="px-5 pt-3 text-xs font-bold text-amber-700 dark:text-amber-300"><i class="pi pi-info-circle text-[10px] mr-1"></i>{{ ncr.set.error_reason }}</p>
                <table class="min-w-full text-xs">
                    <thead class="text-[10px] uppercase tracking-wider text-gray-500"><tr>
                        <th class="px-5 py-2 text-left">Specimen</th><th class="px-5 py-2 text-right">Load (kN)</th><th class="px-5 py-2 text-right">Strength (MPa)</th><th class="px-5 py-2 text-left">Fracture</th><th class="px-5 py-2 text-left">Note</th>
                    </tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        <tr v-for="(s, i) in ncr.set.specimens" :key="i" :class="s.excluded ? 'opacity-60' : ''">
                            <td class="px-5 py-2"><span class="font-mono font-bold">{{ s.code || s.mark }}</span></td>
                            <td class="px-5 py-2 text-right font-mono">{{ fmt(s.load_kn) }}</td>
                            <td class="px-5 py-2 text-right font-mono font-bold">{{ fmt(s.strength) }}</td>
                            <td class="px-5 py-2">{{ s.failure_type || '—' }}</td>
                            <td class="px-5 py-2"><span v-if="s.excluded" class="font-bold text-rose-700 dark:text-rose-300"><i class="pi pi-ban text-[9px] mr-0.5"></i>Excluded: {{ s.exclusion_reason }}</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="ncr.group" class="rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 dark:border-gray-800 text-xs flex flex-wrap gap-x-6">
                    <span class="font-bold text-gray-900 dark:text-gray-100">IS 456 group {{ ncr.group.group_no }}</span>
                    <span class="font-mono">Mean {{ fmt(ncr.group.mean) }} / required {{ fmt(ncr.group.required_mean) }} MPa</span>
                    <span class="font-mono">Lowest {{ fmt(ncr.group.min) }} / minimum {{ fmt(ncr.group.required_min) }} MPa</span>
                </div>
                <table class="min-w-full text-xs">
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        <tr v-for="item in ncr.group.items" :key="item.sequence_no">
                            <td class="px-5 py-2 font-mono">#{{ item.sequence_no }}</td>
                            <td class="px-5 py-2"><Link v-if="item.test_id" :href="route('quality.tests.execute', { test: item.test_id, view: 1 })" class="font-mono text-indigo-600 dark:text-indigo-400 hover:underline">{{ item.test_no }}</Link></td>
                            <td class="px-5 py-2 text-right font-mono font-bold">{{ fmt(item.strength) }} MPa</td>
                            <td class="px-5 py-2">
                                <span v-if="item.ok" class="font-bold text-emerald-700 dark:text-emerald-300"><i class="pi pi-check text-[10px] mr-1"></i>OK</span>
                                <span v-else class="font-bold text-rose-700 dark:text-rose-300"><i class="pi pi-times text-[10px] mr-1"></i>Below minimum</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- CAPA -->
            <form @submit.prevent="saveCapa" class="rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 space-y-4">
                <h2 class="text-sm font-bold text-gray-900 dark:text-gray-100">Root cause &amp; corrective action</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <BaseSelect v-model="capa.severity" :options="severities.map(s => ({ label: ncrSeverityMeta[s]?.label ?? s, value: s }))" optionLabel="label" optionValue="value" label="Severity" :disabled="!canUpdate" :error="capa.errors.severity" />
                    <BaseSelect v-model="capa.investigation_method" :options="investigationMethods.map(m => ({ label: methodLabels[m] ?? m, value: m }))" optionLabel="label" optionValue="value" label="Investigation" :disabled="!canUpdate" :error="capa.errors.investigation_method" />
                </div>
                <div v-for="field in [
                    { key: 'root_cause', label: 'Root cause' },
                    { key: 'corrective_action', label: 'Corrective action' },
                    { key: 'preventive_action', label: 'Preventive action' },
                ]" :key="field.key">
                    <label :for="field.key" class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">{{ field.label }}</label>
                    <textarea :id="field.key" v-model="(capa as any)[field.key]" rows="2" :disabled="!canUpdate" :class="textareaCls"></textarea>
                    <p v-if="(capa.errors as any)[field.key]" class="text-xs text-rose-600 mt-1">{{ (capa.errors as any)[field.key] }}</p>
                </div>
                <div v-if="canUpdate" class="flex justify-end">
                    <button type="submit" :disabled="capa.processing" class="px-4 py-2 rounded-xl text-xs font-extrabold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 cursor-pointer">Save</button>
                </div>
            </form>

            <!-- Investigation -->
            <div class="rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 space-y-4">
                <h2 class="text-sm font-bold text-gray-900 dark:text-gray-100">In-situ investigation</h2>
                <div v-if="ncr.investigation_samples.length" class="space-y-2">
                    <div v-for="s in ncr.investigation_samples" :key="s.id" class="rounded-xl border border-gray-100 dark:border-gray-800 p-3">
                        <div class="text-xs font-bold text-gray-900 dark:text-gray-100">{{ s.sample_no }} <span class="font-normal text-gray-500">· {{ s.sample_date }}<template v-if="s.structure_element"> · {{ s.structure_element }}</template></span></div>
                        <ul class="mt-1 space-y-1">
                            <li v-for="t in s.tests" :key="t.id" class="text-xs flex flex-wrap items-center gap-2">
                                <Link :href="route('quality.tests.execute', t.id)" class="font-mono text-indigo-600 dark:text-indigo-400 hover:underline">{{ t.test_no }}</Link>
                                <span>{{ t.type }}</span>
                                <span class="font-bold" :class="['pending', 'retest'].includes(t.status) ? 'text-amber-700 dark:text-amber-300' : 'text-emerald-700 dark:text-emerald-300'">{{ t.status }}</span>
                            </li>
                        </ul>
                    </div>
                </div>
                <p v-else class="text-xs text-gray-500">No investigation sample yet.</p>

                <form v-if="canUpdate" @submit.prevent="createInvestigation" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end pt-3 border-t border-gray-100 dark:border-gray-800">
                    <BaseSelect v-model="investigation.investigation_method" :options="investigationMethods.filter(m => m !== 'none').map(m => ({ label: methodLabels[m] ?? m, value: m }))" optionLabel="label" optionValue="value" label="Method" required :error="investigation.errors.investigation_method" />
                    <BaseDatePicker v-model="investigation.sample_date" label="Investigation date" required :error="investigation.errors.sample_date" />
                    <BaseInput v-model="investigation.structure_element" label="Location / structure element" :error="investigation.errors.structure_element" />
                    <div class="md:col-span-2">
                        <label for="investigation-tests" class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">Tests to schedule</label>
                        <MultiSelect
                            inputId="investigation-tests"
                            v-model="investigation.test_type_ids"
                            :options="investigationTypes.map(t => ({ label: t.name + familyHint(t.test_family), value: t.id }))"
                            optionLabel="label"
                            optionValue="value"
                            filter
                            display="chip"
                            placeholder="Select test types"
                            class="w-full"
                        />
                        <p v-if="investigation.errors.test_type_ids" class="text-xs text-rose-600 mt-1">{{ investigation.errors.test_type_ids }}</p>
                    </div>
                    <button type="submit" :disabled="investigation.processing" class="h-10 px-4 rounded-xl text-xs font-extrabold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 cursor-pointer">
                        <i class="pi pi-plus text-[10px] mr-1"></i>Create investigation sample
                    </button>
                </form>
            </div>

            <!-- Close -->
            <form v-if="canClose" @submit.prevent="closeNcr" class="rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 space-y-4">
                <h2 class="text-sm font-bold text-gray-900 dark:text-gray-100">Close with a decision</h2>
                <p class="text-xs text-gray-500">Major and critical NCRs need a root cause and corrective action; any investigation tests must be completed first.</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
                    <BaseSelect v-model="closing.decision" :options="decisions.map(d => ({ label: ncrDecisionLabels[d] ?? d, value: d }))" optionLabel="label" optionValue="value" label="Decision" required :error="closing.errors.decision" />
                    <BaseInput v-model="closing.closure_remarks" label="Closure remarks" class="md:col-span-2" :error="closing.errors.closure_remarks" />
                </div>
                <p v-if="closing.errors.root_cause" class="text-xs font-bold text-rose-600">{{ closing.errors.root_cause }}</p>
                <div class="flex justify-end">
                    <button type="submit" :disabled="closing.processing" class="px-4 py-2 rounded-xl text-xs font-extrabold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 cursor-pointer">
                        <i class="pi pi-check text-[10px] mr-1"></i>Close NCR
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
