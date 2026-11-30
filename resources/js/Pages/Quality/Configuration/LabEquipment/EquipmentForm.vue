<!--
Author: ragul-onemodo
Created: 2026-11-30 07:57:23 Asia/Calcutta (UTC+05:30)
-->
<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import BaseInput from '@/Components/Base/BaseInput.vue';
import BaseSelect from '@/Components/Base/BaseSelect.vue';
import ToggleSwitch from 'primevue/toggleswitch';

const props = defineProps<{
    equipment?: any;
    types: { value: string; label: string }[];
    defaultCuringRange?: { min: number; max: number };
}>();

const emit = defineEmits<{
    (e: 'saved'): void;
    (e: 'cancel'): void;
}>();

const isEditing = computed(() => Boolean(props.equipment?.id));

const form = useForm({
    code: props.equipment?.code ?? '',
    name: props.equipment?.name ?? '',
    equipment_type: props.equipment?.equipment_type ?? 'CTM',
    make_model: props.equipment?.make_model ?? '',
    serial_no: props.equipment?.serial_no ?? '',
    capacity: props.equipment?.capacity ?? '',
    capacity_unit: props.equipment?.capacity_unit ?? '',
    target_temp_min_c: props.equipment?.target_temp_min_c ?? '',
    target_temp_max_c: props.equipment?.target_temp_max_c ?? '',
    location: props.equipment?.location ?? '',
    is_active: props.equipment ? Boolean(props.equipment.is_active) : true,
    remarks: props.equipment?.remarks ?? '',
});

const isCuringTank = computed(() => form.equipment_type === 'CURING_TANK');

const capacityUnitHint: Record<string, string> = {
    CTM: 'kN',
    FLEXURE: 'kN',
    CURING_TANK: 'cubes',
    BALANCE: 'kg',
};

const onTypeChange = () => {
    if (!form.capacity_unit && capacityUnitHint[form.equipment_type]) {
        form.capacity_unit = capacityUnitHint[form.equipment_type];
    }
    if (isCuringTank.value && form.target_temp_min_c === '' && props.defaultCuringRange) {
        form.target_temp_min_c = props.defaultCuringRange.min;
        form.target_temp_max_c = props.defaultCuringRange.max;
    }
};

const submit = () => {
    form.transform((data) => ({
        ...data,
        code: String(data.code || '').toUpperCase().trim(),
        capacity: data.capacity === '' ? null : data.capacity,
        target_temp_min_c: data.target_temp_min_c === '' ? null : data.target_temp_min_c,
        target_temp_max_c: data.target_temp_max_c === '' ? null : data.target_temp_max_c,
    }));

    const options = { preserveScroll: true, onSuccess: () => emit('saved') };
    if (isEditing.value) {
        form.put(route('quality.config.lab-equipment.update', props.equipment.id), options);
    } else {
        form.post(route('quality.config.lab-equipment.store'), options);
    }
};
</script>

<template>
    <form @submit.prevent="submit" class="bg-white dark:bg-gray-900 rounded-2xl border border-gray-200/80 dark:border-gray-800 shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 dark:border-gray-800 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-indigo-500 to-indigo-700 text-white flex items-center justify-center">
                    <i class="pi pi-wrench text-base"></i>
                </div>
                <div>
                    <h3 class="text-sm font-extrabold text-gray-900 dark:text-gray-100">
                        {{ isEditing ? 'Edit Lab Equipment' : 'Add Lab Equipment' }}
                    </h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        Testing machines, curing tanks and NDT instruments used for hardened concrete testing.
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2 px-3 py-1.5 rounded-xl bg-gray-100/80 dark:bg-gray-800 border border-gray-200/60 dark:border-gray-700">
                <ToggleSwitch v-model="form.is_active" class="scale-90" />
                <span class="text-xs font-bold" :class="form.is_active ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-400'">
                    {{ form.is_active ? 'Active' : 'Inactive' }}
                </span>
            </div>
        </div>

        <div class="p-6 space-y-5">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <BaseSelect
                    v-model="form.equipment_type"
                    :options="types"
                    optionLabel="label"
                    optionValue="value"
                    label="Equipment Type"
                    required
                    :error="form.errors.equipment_type"
                    @update:modelValue="onTypeChange"
                />
                <BaseInput v-model="form.code" label="Code" required placeholder="e.g. CTM-01" :error="form.errors.code" />
                <BaseInput v-model="form.name" label="Name" required placeholder="e.g. CTM 2000 kN (Digital)" :error="form.errors.name" />
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-5">
                <BaseInput v-model="form.make_model" label="Make / Model" :error="form.errors.make_model" />
                <BaseInput v-model="form.serial_no" label="Serial No." :error="form.errors.serial_no" />
                <BaseInput v-model="form.capacity" type="number" min="0" label="Capacity" :error="form.errors.capacity" />
                <BaseInput v-model="form.capacity_unit" label="Capacity Unit" placeholder="kN / kg / cubes" :error="form.errors.capacity_unit" />
            </div>

            <div v-if="isCuringTank" class="grid grid-cols-1 md:grid-cols-2 gap-5 p-4 rounded-xl bg-cyan-50/60 dark:bg-cyan-950/20 border border-cyan-100 dark:border-cyan-900/40">
                <BaseInput
                    v-model="form.target_temp_min_c"
                    type="number"
                    step="0.1"
                    label="Water Temperature Min (°C)"
                    hint="Readings below this raise a curing alert"
                    :error="form.errors.target_temp_min_c"
                />
                <BaseInput
                    v-model="form.target_temp_max_c"
                    type="number"
                    step="0.1"
                    label="Water Temperature Max (°C)"
                    hint="Readings above this raise a curing alert"
                    :error="form.errors.target_temp_max_c"
                />
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <BaseInput v-model="form.location" label="Location" placeholder="e.g. Plant lab, Bay 2" :error="form.errors.location" />
                <BaseInput v-model="form.remarks" label="Remarks" :error="form.errors.remarks" />
            </div>
        </div>

        <div class="px-6 py-3 border-t border-gray-100 dark:border-gray-800 flex justify-end gap-2">
            <button
                type="button"
                @click="emit('cancel')"
                class="px-4 py-2 rounded-xl text-xs font-bold text-gray-600 dark:text-gray-300 bg-gray-100 dark:bg-gray-800 hover:bg-gray-200 dark:hover:bg-gray-700 cursor-pointer"
            >
                Cancel
            </button>
            <button
                type="submit"
                :disabled="form.processing"
                class="px-4 py-2 rounded-xl text-xs font-extrabold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 cursor-pointer"
            >
                <i class="pi pi-check text-[10px] mr-1"></i>{{ isEditing ? 'Save Changes' : 'Add Equipment' }}
            </button>
        </div>
    </form>
</template>
