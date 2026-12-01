<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuleSubTopNav from '@/Navigation/ModuleSubTopNav.vue';
import { usePermissions } from '@/Composables/usePermissions';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import Toast from 'primevue/toast';
import SampleForm from './SampleForm.vue';

defineProps<{
    directory: { page: number; total: number; entries: any[] };
    filters: { age?: number; status?: string; search?: string };
    supportedTestAges?: number[];
    additionalSamples?: any[];
    concreteGrades?: any[];
    materials?: any[];
    customers?: any[];
    dispatches?: any[];
    testTypes?: any[];
    salesOrders?: any[];
    batches?: any[];
    usedBatchIds?: number[];
    usedDispatchIds?: number[];
    personnels?: any[];
}>();

const { can } = usePermissions();
const formKey = ref(0);
const onSampleSaved = () => { formKey.value++; };
</script>

<template>
    <AppLayout title="Concrete Samples & Cube Casting">
        <template #header>
            <ModuleSubTopNav />
        </template>
        <Head title="Concrete Samples" />
        <Toast />

        <div class="samples-workspace w-full min-w-0 mx-auto px-3 py-3 sm:px-5">
            <Link v-if="can('QC_SAMPLE.CREATE') && can('QC_TEST.CREATE')" :href="route('quality.raw-material.create')"
                class="mb-3 inline-flex rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">New raw material sample</Link>
            <SampleForm :key="formKey" :directory="directory" :filters="filters" :supportedTestAges="supportedTestAges" embedded :concreteGrades="concreteGrades" :materials="materials"
                :customers="customers" :dispatches="dispatches" :batches="batches" :salesOrders="salesOrders"
                :usedBatchIds="usedBatchIds" :usedDispatchIds="usedDispatchIds" :testTypes="testTypes"
                :personnels="personnels" :additionalSamples="additionalSamples" @saved="onSampleSaved" />
        </div>
    </AppLayout>
</template>
