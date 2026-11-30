<!--
Author: ragul-onemodo
Created: 2026-11-30 07:57:47 Asia/Calcutta (UTC+05:30)
-->
<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import BaseInput from '@/Components/Base/BaseInput.vue';
import BaseSelect from '@/Components/Base/BaseSelect.vue';
import BaseDatePicker from '@/Components/Base/BaseDatePicker.vue';

const props = defineProps<{
    equipment: any;
    canUpdate: boolean;
    canDelete: boolean;
}>();

const emit = defineEmits<{ (e: 'saved'): void }>();

const showForm = ref(props.canUpdate && !(props.equipment.calibrations?.length));
const fileInput = ref<HTMLInputElement | null>(null);

const results = [
    { value: 'pass', label: 'Pass' },
    { value: 'conditional', label: 'Conditional' },
    { value: 'fail', label: 'Fail' },
];

const form = useForm<{
    calibrated_on: string | null;
    valid_until: string | null;
    agency: string;
    certificate_no: string;
    result: string;
    remarks: string;
    certificate: File | null;
}>({
    calibrated_on: null,
    valid_until: null,
    agency: '',
    certificate_no: '',
    result: 'pass',
    remarks: '',
    certificate: null,
});

const onFile = (event: Event) => {
    form.certificate = (event.target as HTMLInputElement).files?.[0] ?? null;
};

const submit = () => {
    form.post(route('quality.config.lab-equipment.calibrations.store', props.equipment.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            form.reset();
            if (fileInput.value) fileInput.value.value = '';
            showForm.value = false;
            emit('saved');
        },
    });
};

const removeCalibration = (calibration: any) => {
    if (!window.confirm(`Remove calibration ${calibration.certificate_no || calibration.id}? This cannot be undone.`)) return;
    router.delete(route('quality.config.lab-equipment.calibrations.destroy', calibration.id), { preserveScroll: true });
};

const today = new Date().toISOString().slice(0, 10);
const rowState = (c: any) => {
    if (c.result === 'fail') return { label: 'Failed', cls: 'bg-rose-50 text-rose-700 border-rose-200' };
    if (c.valid_until < today) return { label: 'Expired', cls: 'bg-gray-100 text-gray-600 border-gray-200' };
    if (c.calibrated_on > today) return { label: 'Future', cls: 'bg-sky-50 text-sky-700 border-sky-200' };
    return { label: 'In force', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200' };
};
</script>

<template>
    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <div class="text-xs text-gray-500 dark:text-gray-400">
                Testing is blocked when the equipment has no passing calibration covering the testing date.
            </div>
            <button
                v-if="canUpdate"
                type="button"
                @click="showForm = !showForm"
                class="px-3 py-1.5 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 cursor-pointer whitespace-nowrap"
            >
                <i :class="showForm ? 'pi pi-times' : 'pi pi-plus'" class="text-[10px] mr-1"></i>{{ showForm ? 'Close' : 'Record Calibration' }}
            </button>
        </div>

        <form v-if="showForm" @submit.prevent="submit" class="p-4 rounded-2xl border border-indigo-100 dark:border-indigo-900/50 bg-indigo-50/40 dark:bg-indigo-950/20 space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <BaseDatePicker v-model="form.calibrated_on" label="Calibrated On" required :error="form.errors.calibrated_on" />
                <BaseDatePicker v-model="form.valid_until" label="Valid Until" required :error="form.errors.valid_until" />
                <BaseSelect v-model="form.result" :options="results" optionLabel="label" optionValue="value" label="Result" required :error="form.errors.result" />
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <BaseInput v-model="form.agency" label="Calibration Agency" placeholder="e.g. NABL accredited lab" :error="form.errors.agency" />
                <BaseInput v-model="form.certificate_no" label="Certificate No." :error="form.errors.certificate_no" />
            </div>
            <BaseInput v-model="form.remarks" label="Remarks" :error="form.errors.remarks" />
            <div>
                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">Certificate (PDF / image, max 10 MB)</label>
                <input
                    ref="fileInput"
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png"
                    @change="onFile"
                    class="block w-full text-xs text-gray-600 dark:text-gray-300 file:mr-3 file:px-3 file:py-1.5 file:rounded-lg file:border-0 file:bg-indigo-100 file:text-indigo-700 file:font-bold"
                />
                <p v-if="form.errors.certificate" class="text-xs text-rose-600 mt-1">{{ form.errors.certificate }}</p>
            </div>
            <div class="flex justify-end">
                <button type="submit" :disabled="form.processing" class="px-4 py-2 rounded-xl text-xs font-extrabold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 cursor-pointer">
                    <i class="pi pi-check text-[10px] mr-1"></i>Save Calibration
                </button>
            </div>
        </form>

        <div v-if="equipment.calibrations?.length" class="overflow-x-auto rounded-2xl border border-gray-200 dark:border-gray-800">
            <table class="min-w-full text-xs">
                <thead class="bg-gray-50 dark:bg-gray-800/60 text-gray-500 dark:text-gray-400 uppercase tracking-wider text-[10px]">
                    <tr>
                        <th class="px-3 py-2 text-left">Calibrated On</th>
                        <th class="px-3 py-2 text-left">Valid Until</th>
                        <th class="px-3 py-2 text-left">Certificate</th>
                        <th class="px-3 py-2 text-left">Agency</th>
                        <th class="px-3 py-2 text-left">State</th>
                        <th class="px-3 py-2 text-right"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    <tr v-for="c in equipment.calibrations" :key="c.id" class="text-gray-700 dark:text-gray-300">
                        <td class="px-3 py-2 font-mono">{{ c.calibrated_on }}</td>
                        <td class="px-3 py-2 font-mono font-bold">{{ c.valid_until }}</td>
                        <td class="px-3 py-2">
                            <a
                                v-if="c.has_certificate"
                                :href="route('quality.config.lab-equipment.calibrations.certificate', c.id)"
                                target="_blank"
                                class="text-indigo-600 dark:text-indigo-400 font-bold hover:underline"
                            >
                                <i class="pi pi-file-pdf text-[10px] mr-1"></i>{{ c.certificate_no || 'View' }}
                            </a>
                            <span v-else>{{ c.certificate_no || '—' }}</span>
                        </td>
                        <td class="px-3 py-2">{{ c.agency || '—' }}</td>
                        <td class="px-3 py-2">
                            <span class="px-2 py-0.5 rounded-lg border text-[10px] font-bold" :class="rowState(c).cls">{{ rowState(c).label }}</span>
                            <span v-if="c.result === 'conditional'" class="ml-1 text-[10px] text-amber-600 font-bold">Conditional</span>
                        </td>
                        <td class="px-3 py-2 text-right">
                            <button
                                v-if="canDelete"
                                type="button"
                                @click="removeCalibration(c)"
                                class="p-1 rounded-lg text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/50 cursor-pointer"
                                title="Remove calibration"
                            >
                                <i class="pi pi-trash text-[11px]"></i>
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-else-if="!showForm" class="text-center py-8 text-xs text-gray-500">No calibration recorded yet.</div>
    </div>
</template>
