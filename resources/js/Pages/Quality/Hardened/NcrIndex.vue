<!--
Author: ragul-onemodo
Created: 2026-11-30 09:03:27 Asia/Calcutta (UTC+05:30)
-->
<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuleSubTopNav from '@/Navigation/ModuleSubTopNav.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import BaseDataTable from '@/Components/Base/BaseDataTable.vue';
import BaseInput from '@/Components/Base/BaseInput.vue';
import BaseSelect from '@/Components/Base/BaseSelect.vue';
import Column from 'primevue/column';
import Dialog from 'primevue/dialog';
import Toast from 'primevue/toast';
import { useToast } from 'primevue/usetoast';
import { usePermissions } from '@/Composables/usePermissions';
import { ncrSeverityMeta, ncrSourceLabel, ncrStatusMeta } from '@/Utils/qcNcrMeta';

const props = defineProps<{
    ncrs: any[];
    status: string;
    counts: { open: number; investigating: number; closed: number };
    grades: { id: number; name: string }[];
    severities: string[];
}>();

const toast = useToast();
const page = usePage();
const { can } = usePermissions();

const setStatus = (status: string) => router.get(route('quality.hardened.ncr.index'), { status }, { preserveScroll: true });
const tableFilters = ref({ global: { value: null, matchMode: 'contains' } });

const showCreate = ref(false);
const form = useForm({ severity: 'major', description: '', concrete_grade_id: null as number | null });
const submit = () => form.post(route('quality.hardened.ncr.store'), { onSuccess: () => { showCreate.value = false; form.reset(); } });

const tabs = computed(() => [
    { key: 'active', label: 'Open & investigating', count: props.counts.open + props.counts.investigating },
    { key: 'open', label: 'Open', count: props.counts.open },
    { key: 'investigating', label: 'Investigating', count: props.counts.investigating },
    { key: 'closed', label: 'Closed', count: props.counts.closed },
    { key: 'all', label: 'All', count: props.counts.open + props.counts.investigating + props.counts.closed },
]);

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
    <AppLayout title="Non-conformance Reports">
        <template #header>
            <ModuleSubTopNav />
        </template>
        <Head title="Non-conformance Reports" />
        <Toast />

        <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8 space-y-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-gray-900 dark:text-gray-100">Non-conformance Reports</h1>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Raised automatically for failed or invalid cube sets, non-conforming IS 456 groups and overdue tests. Investigate, record the corrective action and close with a decision.
                    </p>
                </div>
                <button
                    v-if="can('QC_NCR.CREATE')"
                    type="button"
                    @click="showCreate = true"
                    class="px-4 py-2 rounded-xl text-xs font-extrabold text-white bg-indigo-600 hover:bg-indigo-700 cursor-pointer"
                >
                    <i class="pi pi-plus text-[10px] mr-1"></i>Raise NCR
                </button>
            </div>

            <div class="flex flex-wrap gap-1.5" role="tablist">
                <button
                    v-for="tab in tabs"
                    :key="tab.key"
                    type="button"
                    role="tab"
                    :aria-selected="status === tab.key"
                    @click="setStatus(tab.key)"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold cursor-pointer"
                    :class="status === tab.key ? 'bg-indigo-600 text-white' : 'bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-700'"
                >
                    {{ tab.label }} <span class="opacity-80">{{ tab.count }}</span>
                </button>
            </div>

            <BaseDataTable
                :value="ncrs"
                dataKey="id"
                showSearch
                :showAdvancedFilter="false"
                v-model:filters="tableFilters"
                :globalFilterFields="['ncr_no', 'description', 'grade', 'customer', 'test_no']"
                :paginator="true"
                :rows="50"
                heading="Register"
                headingIcon="pi pi-file"
                class="rounded-2xl overflow-hidden border border-gray-200/80 dark:border-gray-800"
            >
                <template #empty><div class="text-center py-12 text-sm text-gray-500">No reports in this view.</div></template>

                <Column field="ncr_no" header="NCR" sortable style="min-width: 11rem">
                    <template #body="{ data }">
                        <Link :href="route('quality.hardened.ncr.show', data.id)" class="font-mono text-xs font-bold text-indigo-600 dark:text-indigo-400 hover:underline">{{ data.ncr_no }}</Link>
                        <div class="text-[11px] text-gray-500">{{ data.raised_on }}<template v-if="data.raised_by"> · {{ data.raised_by }}</template></div>
                    </template>
                </Column>
                <Column field="status" header="Status" sortable style="min-width: 9rem">
                    <template #body="{ data }">
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg border text-[11px] font-bold" :class="ncrStatusMeta[data.status]?.cls">
                            <i :class="ncrStatusMeta[data.status]?.icon" class="text-[10px]"></i>{{ ncrStatusMeta[data.status]?.label ?? data.status }}
                        </span>
                        <div v-if="data.decision" class="text-[11px] text-gray-500 mt-0.5">{{ data.decision.replaceAll('_', ' ') }}</div>
                    </template>
                </Column>
                <Column field="severity" header="Severity" sortable style="min-width: 8rem">
                    <template #body="{ data }">
                        <span class="inline-flex items-center gap-1 text-xs font-bold" :class="ncrSeverityMeta[data.severity]?.cls">
                            <i :class="ncrSeverityMeta[data.severity]?.icon" class="text-[10px]"></i>{{ ncrSeverityMeta[data.severity]?.label ?? data.severity }}
                        </span>
                    </template>
                </Column>
                <Column field="source_type" header="Source" sortable style="min-width: 10rem">
                    <template #body="{ data }">
                        <div class="text-xs">{{ ncrSourceLabel(data.source_type) }}</div>
                        <div v-if="data.test_no" class="text-[11px] font-mono text-gray-500">{{ data.test_no }}</div>
                    </template>
                </Column>
                <Column field="description" header="Description" style="min-width: 22rem">
                    <template #body="{ data }">
                        <div class="text-xs text-gray-700 dark:text-gray-300 line-clamp-2">{{ data.description }}</div>
                        <div class="text-[11px] text-gray-500">{{ data.grade || '' }}<template v-if="data.customer"> · {{ data.customer }}</template></div>
                    </template>
                </Column>
            </BaseDataTable>
        </div>

        <Dialog v-model:visible="showCreate" modal header="Raise a non-conformance report" :style="{ width: '560px' }">
            <form @submit.prevent="submit" class="space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <BaseSelect v-model="form.severity" :options="severities.map(s => ({ label: s, value: s }))" optionLabel="label" optionValue="value" label="Severity" required :error="form.errors.severity" />
                    <BaseSelect v-model="form.concrete_grade_id" :options="grades" optionLabel="name" optionValue="id" label="Grade" showClear :error="form.errors.concrete_grade_id" />
                </div>
                <BaseInput v-model="form.description" label="What was found" required placeholder="e.g. Honeycombing observed at column C4 after deshuttering" :error="form.errors.description" />
                <div class="flex justify-end gap-2">
                    <button type="button" @click="showCreate = false" class="px-4 py-2 rounded-xl text-xs font-bold bg-gray-100 dark:bg-gray-800 cursor-pointer">Cancel</button>
                    <button type="submit" :disabled="form.processing" class="px-4 py-2 rounded-xl text-xs font-extrabold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 cursor-pointer">Raise NCR</button>
                </div>
            </form>
        </Dialog>
    </AppLayout>
</template>
