<!--
Author: ragul-onemodo
Created: 2026-11-30 08:28:27 Asia/Calcutta (UTC+05:30)
-->
<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuleSubTopNav from '@/Navigation/ModuleSubTopNav.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import BaseDataTable from '@/Components/Base/BaseDataTable.vue';
import BaseInput from '@/Components/Base/BaseInput.vue';
import BaseSelect from '@/Components/Base/BaseSelect.vue';
import BaseDatePicker from '@/Components/Base/BaseDatePicker.vue';
import Column from 'primevue/column';
import Toast from 'primevue/toast';
import { useToast } from 'primevue/usetoast';
import { usePermissions } from '@/Composables/usePermissions';

const props = defineProps<{
    specimens: any[];
    truncated: boolean;
    tanks: any[];
    conditions: string[];
    transitions: Record<string, string[]>;
}>();

const toast = useToast();
const page = usePage();
const { can } = usePermissions();
const canUpdate = computed(() => can('QC_CURING.UPDATE'));

const statusMeta: Record<string, { label: string; icon: string; cls: string }> = {
    cast: { label: 'Cast', icon: 'pi pi-box', cls: 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:border-slate-700' },
    demoulded: { label: 'Demoulded', icon: 'pi pi-clone', cls: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/50 dark:text-sky-300 dark:border-sky-800' },
    curing: { label: 'Curing', icon: 'pi pi-inbox', cls: 'bg-cyan-50 text-cyan-700 border-cyan-200 dark:bg-cyan-950/50 dark:text-cyan-300 dark:border-cyan-800' },
    in_transit: { label: 'In transit', icon: 'pi pi-truck', cls: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/50 dark:text-indigo-300 dark:border-indigo-800' },
    received: { label: 'Received at lab', icon: 'pi pi-download', cls: 'bg-violet-50 text-violet-700 border-violet-200 dark:bg-violet-950/50 dark:text-violet-300 dark:border-violet-800' },
    damaged: { label: 'Damaged', icon: 'pi pi-exclamation-triangle', cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800' },
};

const actions = [
    { event: 'demoulded', label: 'Demould', icon: 'pi pi-clone' },
    { event: 'to_curing', label: 'Place in tank', icon: 'pi pi-inbox' },
    { event: 'dispatched', label: 'Send to lab', icon: 'pi pi-truck' },
    { event: 'received', label: 'Receive at lab', icon: 'pi pi-download' },
    { event: 'damaged', label: 'Mark damaged', icon: 'pi pi-exclamation-triangle' },
    { event: 'discarded', label: 'Discard', icon: 'pi pi-trash' },
];

const statusFilter = ref('all');
const selected = ref<any[]>([]);
const activeAction = ref<string | null>(null);
const scanCode = ref('');
const tableFilters = ref({ global: { value: null, matchMode: 'contains' } });

const counts = computed(() => {
    const c: Record<string, number> = { all: props.specimens.length, overdue: 0 };
    props.specimens.forEach(s => {
        c[s.status] = (c[s.status] || 0) + 1;
        if (s.demould_overdue) c.overdue++;
    });
    return c;
});

const rows = computed(() => statusFilter.value === 'all'
    ? props.specimens
    : props.specimens.filter(s => s.status === statusFilter.value));

const allowedFor = (event: string) => selected.value.length > 0
    && selected.value.every(s => (props.transitions[event] || []).includes(s.status));

const form = useForm({
    event: '' as string,
    specimen_ids: [] as number[],
    event_at: '' as string,
    curing_tank_id: null as number | null,
    location: '',
    condition: 'good',
    remarks: '',
});

const nowLocal = () => {
    const d = new Date();
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const openAction = (event: string) => {
    activeAction.value = activeAction.value === event ? null : event;
    form.clearErrors();
    form.event_at = nowLocal();
    form.remarks = '';
    if (event === 'to_curing' && !form.curing_tank_id && props.tanks.length === 1) form.curing_tank_id = props.tanks[0].id;
};

const submitAction = () => {
    if (!activeAction.value) return;
    form.event = activeAction.value;
    form.specimen_ids = selected.value.map(s => s.id);
    form.post(route('quality.hardened.specimens.transition'), {
        preserveScroll: true,
        onSuccess: () => {
            selected.value = [];
            activeAction.value = null;
        },
    });
};

const actionError = computed(() => Object.values(form.errors)[0] as string | undefined);

const scan = () => {
    const code = scanCode.value.trim().toUpperCase();
    if (!code) return;
    const row = props.specimens.find(s => String(s.code).toUpperCase() === code);
    if (!row) {
        toast.add({ severity: 'warn', summary: 'Not on the board', detail: `${code} is not an active specimen of this plant.`, life: 3000 });
    } else if (!selected.value.some(s => s.id === row.id)) {
        selected.value = [...selected.value, row];
        toast.add({ severity: 'info', summary: 'Selected', detail: `${row.code} (${statusMeta[row.status]?.label ?? row.status})`, life: 1500 });
    }
    scanCode.value = '';
};

const tankHealth = (tank: any) => {
    if (!tank.last_reading) return { label: 'No reading', icon: 'pi pi-question-circle', cls: 'text-slate-500' };
    return tank.last_reading.within_range
        ? { label: 'In range', icon: 'pi pi-check-circle', cls: 'text-emerald-600 dark:text-emerald-400' }
        : { label: 'Out of range', icon: 'pi pi-exclamation-triangle', cls: 'text-rose-600 dark:text-rose-400' };
};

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
    <AppLayout title="Curing Board">
        <template #header>
            <ModuleSubTopNav />
        </template>
        <Head title="Curing Board" />
        <Toast />

        <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8 space-y-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-black text-gray-900 dark:text-gray-100">Curing Board</h1>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Track every cast cube from mould to testing: demoulding, curing tank, transport to the lab and condition on receipt.
                    </p>
                </div>
                <Link :href="route('quality.hardened.curing-logs.index')" class="text-sm font-bold text-indigo-600 dark:text-indigo-400 hover:underline">
                    <i class="pi pi-chart-line text-xs mr-1"></i>Curing tank logs
                </Link>
            </div>

            <!-- Tanks -->
            <div v-if="tanks.length" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <div v-for="tank in tanks" :key="tank.id" class="rounded-2xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-4">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="text-sm font-bold text-gray-900 dark:text-gray-100">{{ tank.name }}</div>
                            <div class="text-[11px] font-mono text-gray-500">{{ tank.code }} · {{ tank.min }}–{{ tank.max }} °C</div>
                        </div>
                        <span class="text-[11px] font-bold flex items-center gap-1" :class="tankHealth(tank).cls">
                            <i :class="tankHealth(tank).icon" class="text-[10px]"></i>{{ tankHealth(tank).label }}
                        </span>
                    </div>
                    <div class="mt-3 flex items-end justify-between">
                        <div>
                            <div class="text-2xl font-black font-mono text-gray-900 dark:text-gray-100">
                                {{ tank.last_reading ? tank.last_reading.water_temp_c.toFixed(1) + ' °C' : '—' }}
                            </div>
                            <div class="text-[11px] text-gray-500">{{ tank.last_reading?.logged_at ?? 'Never logged' }}</div>
                        </div>
                        <div class="text-right">
                            <div class="text-lg font-black font-mono text-gray-800 dark:text-gray-200">
                                {{ tank.specimens_count }}<span v-if="tank.capacity" class="text-xs text-gray-500">/{{ tank.capacity }}</span>
                            </div>
                            <div class="text-[11px] text-gray-500">cubes curing</div>
                        </div>
                    </div>
                </div>
            </div>
            <div v-else class="rounded-2xl border border-amber-200 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/30 px-4 py-3 text-sm text-amber-800 dark:text-amber-200">
                <i class="pi pi-info-circle mr-1"></i>No curing tank is set up for this plant.
                <Link :href="route('quality.config.lab-equipment.index')" class="font-bold underline">Add one under Lab Equipment</Link>
                to place cubes in curing.
            </div>

            <!-- Status filters -->
            <div class="flex flex-wrap items-center gap-1.5">
                <button
                    type="button"
                    @click="statusFilter = 'all'"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold cursor-pointer"
                    :class="statusFilter === 'all' ? 'bg-indigo-600 text-white' : 'bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-700'"
                >All active <span class="opacity-80">{{ counts.all }}</span></button>
                <button
                    v-for="(meta, key) in statusMeta"
                    v-show="counts[key]"
                    :key="key"
                    type="button"
                    @click="statusFilter = key"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold cursor-pointer flex items-center gap-1.5"
                    :class="statusFilter === key ? 'bg-indigo-600 text-white' : 'bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-700'"
                >
                    <i :class="meta.icon" class="text-[10px]"></i>{{ meta.label }} <span class="opacity-80">{{ counts[key] }}</span>
                </button>
                <span v-if="counts.overdue" class="ml-2 text-xs font-bold text-rose-600 dark:text-rose-400">
                    <i class="pi pi-clock text-[10px] mr-1"></i>{{ counts.overdue }} not demoulded after 48 h
                </span>
            </div>

            <!-- Scan + bulk actions -->
            <div v-if="canUpdate" class="rounded-2xl border border-indigo-100 dark:border-indigo-900/50 bg-indigo-50/50 dark:bg-indigo-950/20 p-4 space-y-3">
                <div class="flex flex-wrap items-end gap-3">
                    <form @submit.prevent="scan" class="w-full sm:w-72">
                        <BaseInput v-model="scanCode" label="Scan or type a cube code" placeholder="CB-261130-1542-28D-1" hint="Press Enter to add it to the selection" />
                    </form>
                    <div class="text-sm font-bold text-gray-700 dark:text-gray-200">{{ selected.length }} selected</div>
                    <button v-if="selected.length" type="button" @click="selected = []; activeAction = null" class="text-xs font-bold text-gray-500 hover:underline cursor-pointer">Clear</button>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="a in actions"
                        :key="a.event"
                        type="button"
                        :disabled="!allowedFor(a.event)"
                        @click="openAction(a.event)"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold border cursor-pointer disabled:cursor-not-allowed disabled:opacity-40"
                        :class="activeAction === a.event
                            ? 'bg-indigo-600 text-white border-indigo-600'
                            : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 border-gray-200 dark:border-gray-700'"
                        :title="allowedFor(a.event) ? '' : 'Select specimens whose current state allows this action'"
                    >
                        <i :class="a.icon" class="text-[10px] mr-1"></i>{{ a.label }}
                    </button>
                </div>

                <form v-if="activeAction" @submit.prevent="submitAction" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end pt-2 border-t border-indigo-100 dark:border-indigo-900/50">
                    <BaseDatePicker v-model="form.event_at" label="When" showTime required :error="form.errors.event_at" />
                    <BaseSelect
                        v-if="activeAction === 'to_curing'"
                        v-model="form.curing_tank_id"
                        :options="tanks"
                        optionLabel="label"
                        optionValue="id"
                        label="Curing tank"
                        required
                        :error="form.errors.curing_tank_id"
                    />
                    <BaseInput v-if="activeAction === 'dispatched'" v-model="form.location" label="Sent to" placeholder="e.g. Central lab" :error="form.errors.location" />
                    <BaseSelect
                        v-if="activeAction === 'received'"
                        v-model="form.condition"
                        :options="conditions.map(c => ({ label: c.replace('_', ' '), value: c }))"
                        optionLabel="label"
                        optionValue="value"
                        label="Condition on receipt"
                        required
                        :error="form.errors.condition"
                    />
                    <BaseInput
                        v-model="form.remarks"
                        :label="['damaged', 'discarded'].includes(activeAction) ? 'Reason (required)' : 'Remarks'"
                        :required="['damaged', 'discarded'].includes(activeAction)"
                        class="md:col-span-2"
                        :error="form.errors.remarks"
                    />
                    <div class="md:col-span-4 flex flex-wrap items-center justify-between gap-2">
                        <p v-if="['damaged', 'discarded'].includes(activeAction)" class="text-xs text-rose-700 dark:text-rose-300">
                            <i class="pi pi-info-circle mr-1"></i>These specimens will be excluded from strength results.
                        </p>
                        <p v-if="actionError" class="text-xs font-bold text-rose-600">{{ actionError }}</p>
                        <button type="submit" :disabled="form.processing" class="ml-auto px-4 py-2 rounded-xl text-xs font-extrabold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 cursor-pointer">
                            Apply to {{ selected.length }} specimen(s)
                        </button>
                    </div>
                </form>
            </div>

            <p v-if="truncated" class="text-xs text-amber-700 dark:text-amber-300">
                <i class="pi pi-info-circle mr-1"></i>Showing the first 1000 active specimens. Test or discard older cubes to see the rest.
            </p>

            <BaseDataTable
                :value="rows"
                v-model:selection="selected"
                dataKey="id"
                showSearch
                :showAdvancedFilter="false"
                v-model:filters="tableFilters"
                :globalFilterFields="['code', 'sample_no', 'grade', 'customer', 'site', 'tank']"
                :paginator="true"
                :rows="50"
                :rowsPerPageOptions="[50, 100, 200]"
                heading="Active specimens"
                headingIcon="pi pi-box"
                class="rounded-2xl overflow-hidden border border-gray-200/80 dark:border-gray-800"
            >
                <template #empty>
                    <div class="text-center py-12 text-sm text-gray-500">
                        No active specimens. Cubes appear here when a concrete sample is logged.
                    </div>
                </template>

                <Column v-if="canUpdate" selectionMode="multiple" headerStyle="width: 3rem" />

                <Column field="code" header="Specimen" sortable style="min-width: 14rem">
                    <template #body="{ data }">
                        <div class="font-mono text-xs font-bold text-gray-900 dark:text-gray-100">{{ data.code }}</div>
                        <div class="text-[11px] text-gray-500">{{ data.sample_no }} · {{ data.age_label }}</div>
                    </template>
                </Column>

                <Column field="status" header="State" sortable style="min-width: 10rem">
                    <template #body="{ data }">
                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-lg text-[11px] font-bold border" :class="statusMeta[data.status]?.cls">
                            <i :class="statusMeta[data.status]?.icon" class="text-[10px]"></i>{{ statusMeta[data.status]?.label ?? data.status }}
                        </span>
                        <div v-if="data.demould_overdue" class="text-[11px] font-bold text-rose-600 mt-0.5"><i class="pi pi-clock text-[9px] mr-0.5"></i>Demould overdue</div>
                        <div v-if="data.received_condition" class="text-[11px] text-gray-500 mt-0.5">Received: {{ data.received_condition.replace('_', ' ') }}</div>
                        <div v-if="data.exclusion_reason" class="text-[11px] text-rose-600 mt-0.5">{{ data.exclusion_reason }}</div>
                    </template>
                </Column>

                <Column field="grade" header="Grade / Customer" sortable style="min-width: 12rem">
                    <template #body="{ data }">
                        <div class="text-xs font-bold text-gray-800 dark:text-gray-200">{{ data.grade || '—' }}</div>
                        <div class="text-[11px] text-gray-500">{{ data.customer || '—' }}<template v-if="data.site"> · {{ data.site }}</template></div>
                        <div v-if="data.structure_element" class="text-[11px] text-gray-500">{{ data.structure_element }}</div>
                    </template>
                </Column>

                <Column field="cast_at" header="Cast / Demoulded" sortable style="min-width: 10rem">
                    <template #body="{ data }">
                        <div class="text-xs font-mono">{{ data.cast_at }}</div>
                        <div class="text-[11px] text-gray-500 font-mono">{{ data.demoulded_at || '—' }}</div>
                    </template>
                </Column>

                <Column field="tank" header="Tank" sortable style="min-width: 10rem">
                    <template #body="{ data }"><span class="text-xs">{{ data.tank || '—' }}</span></template>
                </Column>

                <Column field="due_date" header="Test due" sortable style="min-width: 8rem">
                    <template #body="{ data }"><span class="text-xs font-mono font-bold">{{ data.due_date || '—' }}</span></template>
                </Column>
            </BaseDataTable>
        </div>
    </AppLayout>
</template>
