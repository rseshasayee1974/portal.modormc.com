<!--
Author: ragul-onemodo
Created: 2026-12-01 15:26:57 Asia/Calcutta (UTC+05:30)
-->
<script setup lang="ts">
import { computed, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuleSubTopNav from '@/Navigation/ModuleSubTopNav.vue';
import BaseInput from '@/Components/Base/BaseInput.vue';
import BaseSelect from '@/Components/Base/BaseSelect.vue';
import BaseButton from '@/Components/Base/BaseButton.vue';
import { entityToday } from '@/Utils/entityDateTime';

const props = defineProps<{
    products: { id: number; title: string }[];
    testTypes: { id: number; name: string; product_ids: number[]; material_name: string }[];
}>();
const form = useForm({
    material_id: null as number | null, lot_reference: '', sample_date: entityToday(),
    test_type_ids: [] as number[], remarks: '',
});
const tests = computed(() => {
    const product = props.products.find(item => item.id === form.material_id);
    if (!product) return [];
    return props.testTypes.filter(test => test.product_ids.includes(product.id)
        || (!test.product_ids.length && test.material_name === product.title));
});
watch(() => form.material_id, () => {
    form.test_type_ids = tests.value.map(test => test.id);
    form.clearErrors('test_type_ids');
});
</script>
<template>
    <AppLayout title="Raw material sample">
        <template #header><ModuleSubTopNav /></template>
        <form class="mx-auto my-5 max-w-3xl space-y-5 rounded-xl border bg-white p-5 dark:bg-slate-900"
            @submit.prevent="form.post(route('quality.raw-material.store'))">
            <h1 class="text-xl font-semibold">Register raw material sample</h1>
            <BaseSelect v-model="form.material_id" label="Material product" required filter :options="products"
                optionLabel="title" optionValue="id" :error="form.errors.material_id" />
            <div class="grid gap-4 sm:grid-cols-2">
                <BaseInput v-model="form.lot_reference" label="Supplier lot or water source" required maxlength="150" :error="form.errors.lot_reference" />
                <BaseInput v-model="form.sample_date" type="date" label="Sample date" required :error="form.errors.sample_date" />
            </div>
            <fieldset v-if="form.material_id" class="space-y-2">
                <legend class="mb-2 font-semibold">Tests for this sample</legend>
                <label v-for="test in tests" :key="test.id" class="flex items-center gap-3">
                    <input v-model="form.test_type_ids" type="checkbox" :value="test.id" />{{ test.name }}
                </label>
                <p v-if="!tests.length">Configure a raw material test type for this product or assign an existing test in Material Mapping.</p>
                <p v-if="form.errors.test_type_ids" role="alert" class="text-red-600">{{ form.errors.test_type_ids }}</p>
            </fieldset>
            <BaseInput v-model="form.remarks" label="Remarks" :maxlength="2000" :error="form.errors.remarks" />
            <div class="flex items-center gap-4">
                <BaseButton type="submit" label="Save & enter results" :disabled="form.processing || !form.test_type_ids.length" />
                <Link :href="route('quality.samples.index')">Cancel</Link>
            </div>
        </form>
    </AppLayout>
</template>
