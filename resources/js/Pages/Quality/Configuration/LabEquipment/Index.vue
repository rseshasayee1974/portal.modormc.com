<!--
Author: ragul-onemodo
Created: 2026-11-30 07:58:33 Asia/Calcutta (UTC+05:30)
-->
<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuleSubTopNav from '@/Navigation/ModuleSubTopNav.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import BaseDataTable from '@/Components/Base/BaseDataTable.vue';
import BaseDeleteButton from '@/Components/Base/BaseDeleteButton.vue';
import Column from 'primevue/column';
import Dialog from 'primevue/dialog';
import Toast from 'primevue/toast';
import ToggleSwitch from 'primevue/toggleswitch';
import { useToast } from 'primevue/usetoast';
import { usePermissions } from '@/Composables/usePermissions';
import EquipmentForm from './EquipmentForm.vue';
import CalibrationPanel from './CalibrationPanel.vue';

const props = defineProps<{
    equipment: any[];
    types: { value: string; label: string }[];
    reminderDays: number;
    defaultCuringRange?: { min: number; max: number };
}>();

const toast = useToast();
const page = usePage();
const { can } = usePermissions();

const canCreate = computed(() => can('QC_EQUIPMENT.CREATE'));
const canUpdate = computed(() => can('QC_EQUIPMENT.UPDATE'));
const canDelete = computed(() => can('QC_EQUIPMENT.DELETE'));

const showCreate = ref(false);
const editingId = ref<number | null>(null);
const calibrationId = ref<number | null>(null);
const selectedType = ref('all');

const editing = computed(() => props.equipment.find(e => e.id === editingId.value) ?? null);
const calibrating = computed(() => props.equipment.find(e => e.id === calibrationId.value) ?? null);
const showEdit = computed({ get: () => editing.value !== null, set: v => { if (!v) editingId.value = null; } });
const showCalibration = computed({ get: () => calibrating.value !== null, set: v => { if (!v) calibrationId.value = null; } });

const typeLabel = (value: string) => props.types.find(t => t.value === value)?.label ?? value;
const typeIcon: Record<string, string> = {
    CTM: 'pi pi-compress',
    FLEXURE: 'pi pi-minus',
    REBOUND_HAMMER: 'pi pi-hammer',
    UPV: 'pi pi-wave-pulse',
    CURING_TANK: 'pi pi-inbox',
    BALANCE: 'pi pi-box',
    PERMEABILITY: 'pi pi-filter',
    RCPT: 'pi pi-bolt',
};

const statusMeta: Record<string, { label: string; cls: string; icon: string }> = {
    valid: { label: 'Calibrated', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800', icon: 'pi pi-check-circle' },
    expiring: { label: 'Due soon', cls: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-800', icon: 'pi pi-clock' },
    expired: { label: 'Expired', cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800', icon: 'pi pi-exclamation-triangle' },
    none: { label: 'Not calibrated', cls: 'bg-gray-100 text-gray-600 border-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700', icon: 'pi pi-question-circle' },
};

const metrics = computed(() => {
    const all = props.equipment;
    const count = (s: string) => all.filter(e => e.is_active && e.calibration_status === s).length;
    return {
        total: all.length,
        active: all.filter(e => e.is_active).length,
        valid: count('valid'),
        attention: count('expiring') + count('expired') + count('none'),
    };
});

const typeCounts = computed(() => {
    const counts: Record<string, number> = { all: props.equipment.length };
    props.equipment.forEach(e => { counts[e.equipment_type] = (counts[e.equipment_type] || 0) + 1; });
    return counts;
});

const filtered = computed(() => selectedType.value === 'all'
    ? props.equipment
    : props.equipment.filter(e => e.equipment_type === selectedType.value));

const tableFilters = ref({ global: { value: null, matchMode: 'contains' } });

const toggleStatus = (row: any) => {
    router.post(route('quality.config.lab-equipment.toggle', row.id), {}, { preserveScroll: true });
};

const onSaved = () => {
    showCreate.value = false;
    editingId.value = null;
};

watch(
    () => (page.props as any).flash,
    (flash: any) => {
        if (flash?.success) toast.add({ severity: 'success', summary: 'Success', detail: flash.success, life: 2500 });
        if (flash?.error) toast.add({ severity: 'error', summary: 'Error', detail: flash.error, life: 4000 });
    },
    { immediate: true, deep: true }
);
</script>

<template>
    <AppLayout title="Lab Equipment">
        <template #header>
            <ModuleSubTopNav />
        </template>
        <Head title="Lab Equipment & Calibration" />
        <Toast />

        <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-indigo-900 via-indigo-950 to-slate-900 text-white p-6 sm:p-8 shadow-xl border border-indigo-800/40">
                <div class="relative z-10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
                    <div class="space-y-2 max-w-2xl">
                        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-indigo-500/20 text-indigo-300 border border-indigo-400/20 text-xs font-bold uppercase tracking-wider">
                            <i class="pi pi-wrench text-[11px]"></i>
                            <span>Hardened Concrete Testing</span>
                        </div>
                        <h1 class="text-2xl sm:text-3xl font-black tracking-tight">Lab Equipment &amp; Calibration</h1>
                        <p class="text-xs sm:text-sm text-indigo-200/80 leading-relaxed">
                            Compression testing machines, curing tanks and NDT instruments. A machine can only be used for
                            testing while it holds a passing calibration; you are warned {{ reminderDays }} days before expiry.
                        </p>
                    </div>
                    <button
                        v-if="canCreate"
                        type="button"
                        @click="showCreate = !showCreate"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-2xl text-xs font-extrabold shadow-lg cursor-pointer"
                        :class="showCreate ? 'bg-white/10 hover:bg-white/20 border border-white/20' : 'bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-600 hover:to-teal-700'"
                    >
                        <i :class="showCreate ? 'pi pi-times' : 'pi pi-plus'" class="text-xs"></i>
                        <span>{{ showCreate ? 'Close Form' : 'Add Equipment' }}</span>
                    </button>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3.5 mt-6 pt-6 border-t border-indigo-800/60">
                    <div class="bg-white/5 rounded-2xl p-3.5 border border-white/10">
                        <div class="text-[11px] font-bold text-indigo-300 uppercase tracking-wider">Total</div>
                        <div class="text-2xl font-black font-mono">{{ metrics.total }}</div>
                    </div>
                    <div class="bg-white/5 rounded-2xl p-3.5 border border-white/10">
                        <div class="text-[11px] font-bold text-cyan-300 uppercase tracking-wider">Active</div>
                        <div class="text-2xl font-black text-cyan-200 font-mono">{{ metrics.active }}</div>
                    </div>
                    <div class="bg-white/5 rounded-2xl p-3.5 border border-white/10">
                        <div class="text-[11px] font-bold text-emerald-400 uppercase tracking-wider">Calibrated</div>
                        <div class="text-2xl font-black text-emerald-300 font-mono">{{ metrics.valid }}</div>
                    </div>
                    <div class="bg-white/5 rounded-2xl p-3.5 border border-white/10">
                        <div class="text-[11px] font-bold text-amber-300 uppercase tracking-wider">Needs Attention</div>
                        <div class="text-2xl font-black text-amber-200 font-mono">{{ metrics.attention }}</div>
                        <div class="text-[10px] text-amber-200/60">Due soon, expired or never calibrated</div>
                    </div>
                </div>
            </div>

            <EquipmentForm
                v-if="showCreate"
                :types="types"
                :defaultCuringRange="defaultCuringRange"
                @saved="onSaved"
                @cancel="showCreate = false"
            />

            <div class="flex items-center gap-1.5 overflow-x-auto pb-1">
                <button
                    type="button"
                    @click="selectedType = 'all'"
                    class="px-3.5 py-1.5 rounded-xl text-xs font-bold whitespace-nowrap cursor-pointer"
                    :class="selectedType === 'all' ? 'bg-indigo-600 text-white' : 'bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-700'"
                >
                    All <span class="ml-1 opacity-80">{{ typeCounts.all }}</span>
                </button>
                <button
                    v-for="t in types"
                    v-show="typeCounts[t.value]"
                    :key="t.value"
                    type="button"
                    @click="selectedType = t.value"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold whitespace-nowrap cursor-pointer flex items-center gap-1.5"
                    :class="selectedType === t.value ? 'bg-indigo-600 text-white' : 'bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-700'"
                >
                    <i :class="typeIcon[t.value]" class="text-[11px]"></i>{{ t.label }}
                    <span class="opacity-80">{{ typeCounts[t.value] }}</span>
                </button>
            </div>

            <BaseDataTable
                :value="filtered"
                dataKey="id"
                showSerial
                showSearch
                :showAdvancedFilter="false"
                v-model:filters="tableFilters"
                :globalFilterFields="['code', 'name', 'make_model', 'serial_no', 'location']"
                :paginator="true"
                :rows="25"
                :rowsPerPageOptions="[25, 50, 100]"
                heading="Equipment Register"
                headingIcon="pi pi-wrench"
                class="rounded-2xl overflow-hidden border border-gray-200/80 dark:border-gray-800"
            >
                <template #empty>
                    <div class="text-center py-12 text-sm text-gray-500">
                        No lab equipment yet. Add your compression testing machine and curing tanks to start.
                    </div>
                </template>

                <Column field="code" header="Equipment" sortable style="min-width: 15rem">
                    <template #body="{ data }">
                        <div class="font-bold text-sm text-gray-900 dark:text-gray-100">{{ data.name }}</div>
                        <div class="flex items-center gap-2 mt-0.5 text-[11px] text-gray-500">
                            <span class="font-mono font-bold px-1.5 py-0.5 rounded bg-gray-100 dark:bg-gray-800">{{ data.code }}</span>
                            <span v-if="data.location">{{ data.location }}</span>
                        </div>
                    </template>
                </Column>

                <Column field="equipment_type" header="Type" sortable style="min-width: 12rem">
                    <template #body="{ data }">
                        <span class="inline-flex items-center gap-1.5 text-xs font-bold text-gray-700 dark:text-gray-300">
                            <i :class="typeIcon[data.equipment_type]" class="text-[11px] text-indigo-500"></i>{{ typeLabel(data.equipment_type) }}
                        </span>
                        <div v-if="data.equipment_type === 'CURING_TANK' && data.target_temp_min_c !== null" class="text-[11px] text-cyan-600 mt-0.5">
                            {{ data.target_temp_min_c }}–{{ data.target_temp_max_c }} °C
                        </div>
                    </template>
                </Column>

                <Column header="Make / Serial / Capacity" style="min-width: 12rem">
                    <template #body="{ data }">
                        <div class="text-xs text-gray-700 dark:text-gray-300">{{ data.make_model || '—' }}</div>
                        <div class="text-[11px] text-gray-500">
                            <span v-if="data.serial_no">S/N {{ data.serial_no }}</span>
                            <span v-if="data.capacity"> · {{ Number(data.capacity) }} {{ data.capacity_unit }}</span>
                        </div>
                    </template>
                </Column>

                <Column field="calibration_status" header="Calibration" sortable style="min-width: 12rem">
                    <template #body="{ data }">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold border" :class="statusMeta[data.calibration_status].cls">
                            <i :class="statusMeta[data.calibration_status].icon" class="text-[10px]"></i>{{ statusMeta[data.calibration_status].label }}
                        </span>
                        <div class="text-[11px] text-gray-500 mt-0.5 font-mono">
                            <template v-if="data.current_calibration">until {{ data.current_calibration.valid_until }}</template>
                            <template v-else-if="data.latest_valid_until">ended {{ data.latest_valid_until }}</template>
                        </div>
                    </template>
                </Column>

                <Column field="is_active" header="Status" sortable style="width: 8rem; text-align: center">
                    <template #body="{ data }">
                        <div class="flex items-center justify-center gap-2">
                            <ToggleSwitch :modelValue="Boolean(data.is_active)" :disabled="!canUpdate" @update:modelValue="toggleStatus(data)" class="scale-85" />
                            <span class="text-[11px] font-bold" :class="data.is_active ? 'text-emerald-600' : 'text-gray-400'">{{ data.is_active ? 'Active' : 'Off' }}</span>
                        </div>
                    </template>
                </Column>

                <Column header="Actions" alignFrozen="right" freezeRight style="width: 10rem; text-align: right">
                    <template #body="{ data }">
                        <div class="flex items-center justify-end gap-1.5">
                            <button
                                type="button"
                                @click="calibrationId = data.id"
                                class="px-2 py-1 rounded-lg text-[11px] font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/50 dark:text-emerald-300 cursor-pointer"
                                title="Calibrations"
                            >
                                <i class="pi pi-verified text-[10px] mr-1"></i>{{ data.calibrations.length }}
                            </button>
                            <button
                                v-if="canUpdate"
                                type="button"
                                @click="editingId = data.id"
                                class="p-1.5 rounded-lg text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-950/60 cursor-pointer"
                                title="Edit"
                            >
                                <i class="pi pi-pencil text-xs"></i>
                            </button>
                            <BaseDeleteButton
                                v-if="canDelete"
                                :url="route('quality.config.lab-equipment.destroy', data.id)"
                                class="p-1.5 text-rose-600 hover:bg-rose-50 rounded-lg cursor-pointer"
                            />
                        </div>
                    </template>
                </Column>
            </BaseDataTable>
        </div>

        <Dialog v-model:visible="showEdit" modal :header="`Edit: ${editing?.name ?? ''}`" :style="{ width: '760px' }">
            <EquipmentForm
                v-if="editing"
                :key="editing.id"
                :equipment="editing"
                :types="types"
                :defaultCuringRange="defaultCuringRange"
                @saved="onSaved"
                @cancel="editingId = null"
            />
        </Dialog>

        <Dialog v-model:visible="showCalibration" modal :header="`Calibrations: ${calibrating?.name ?? ''} (${calibrating?.code ?? ''})`" :style="{ width: '820px' }">
            <CalibrationPanel
                v-if="calibrating"
                :key="calibrating.id"
                :equipment="calibrating"
                :canUpdate="canUpdate"
                :canDelete="canDelete"
            />
        </Dialog>
    </AppLayout>
</template>
