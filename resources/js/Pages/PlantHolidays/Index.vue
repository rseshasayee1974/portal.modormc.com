<!--
Author: ragul-onemodo
Created: 2026-12-08 17:33:24 Asia/Calcutta (UTC+05:30)
-->
<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuleSubTopNav from '@/Navigation/ModuleSubTopNav.vue';
import { usePermissions } from '@/Composables/usePermissions';

import BaseCard from '@/Components/Base/BaseCard.vue';
import BaseInput from '@/Components/Base/BaseInput.vue';
import BaseDatePicker from '@/Components/Base/BaseDatePicker.vue';
import BaseSelect from '@/Components/Base/BaseSelect.vue';
import BaseFormActions from '@/Components/Base/BaseFormActions.vue';
import BaseDataTable from '@/Components/Base/BaseDataTable.vue';
import BaseButton from '@/Components/Base/BaseButton.vue';
import Column from 'primevue/column';

defineProps({ holidays: Array });
const categories = [
    { label: 'Government holiday', value: 'government' },
    { label: 'Other holiday', value: 'other' },
];
const { can } = usePermissions();
const editing = ref(null);
const form = useForm({ holiday_date: '', name: '', category: 'government' });
function clear() {
    editing.value = null;
    form.reset();
    form.clearErrors();
}
function edit(holiday) {
    clear();
    editing.value = holiday.id;
    form.holiday_date = holiday.holiday_date;
    form.name = holiday.name;
    form.category = holiday.category;
}
function save() {
    const options = { preserveScroll: true, onSuccess: clear };
    if (editing.value) form.put(route('holidays.update', editing.value), options);
    else form.post(route('holidays.store'), options);
}
function remove(holiday) {
    if (window.confirm(`Remove ${holiday.name} on ${holiday.holiday_date}?`)) {
        router.delete(route('holidays.destroy', holiday.id), { onSuccess: () => { if (editing.value === holiday.id) clear(); } });
    }
}
</script>

<template>
    <AppLayout title="Holiday Setup">
        <template #header><ModuleSubTopNav /></template>
        <main class="py-6">
            <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                <BaseCard v-if="editing ? can('HOLIDAY.UPDATE') : can('HOLIDAY.CREATE')" class="text-sm">
                    <template #header>
                        <h2 class="font-semibold uppercase text-gray-800 dark:text-gray-100">
                            {{ editing ? 'Edit holiday' : 'Add holiday' }}
                        </h2>
                    </template>
                    <form class="space-y-6" @submit.prevent="save">
                        <div class="grid grid-cols-1 gap-6 md:grid-cols-3">
                            <BaseDatePicker v-model="form.holiday_date" label="Holiday date"
                                placeholder="Select holiday date" required :auto-fill-on-submit="false"
                                :error="form.errors.holiday_date" />
                            <BaseInput v-model="form.name" label="Holiday name" maxlength="150"
                                required :error="form.errors.name" />
                            <BaseSelect v-model="form.category" label="Category" :options="categories"
                                option-label="label" option-value="value" :filter="false" required :error="form.errors.category" />
                        </div>
                        <BaseFormActions :mode="editing ? 'update' : 'add'" :label="editing ? 'Update holiday' : 'Add holiday'"
                            :cancel-label="editing ? 'Cancel' : 'Reset'" :loading="form.processing" @cancel="clear" />
                    </form>
                </BaseCard>
                <BaseDataTable :value="holidays" data-key="id" heading="Holiday Setup" heading-icon="pi pi-calendar"
                    show-search show-serial striped-rows paginator :rows="30" :global-filter-fields="['holiday_date', 'name', 'category']">
                    <template #toolbar>
                        <Link v-if="can('ATTENDANCE.VIEW')" :href="route('attendances.index')"
                            class="inline-flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50">
                            <i class="pi pi-calendar" aria-hidden="true"></i> Attendance
                        </Link>
                    </template>
                    <Column field="holiday_date" header="Date" sortable />
                    <Column field="name" header="Holiday name" sortable />
                    <Column field="category" header="Category" sortable>
                        <template #body="{ data }">
                            {{ data.category === 'government' ? 'Government holiday' : 'Other holiday' }}
                        </template>
                    </Column>
                    <Column v-if="can('HOLIDAY.UPDATE') || can('HOLIDAY.DELETE')" header="Actions">
                        <template #body="{ data }">
                            <div class="flex gap-2">
                                <BaseButton v-if="can('HOLIDAY.UPDATE')" icon="pi pi-pencil" severity="info" text rounded
                                    :aria-label="'Edit ' + data.name" @click="edit(data)" />
                                <BaseButton v-if="can('HOLIDAY.DELETE')" icon="pi pi-trash" severity="danger" text rounded
                                    :aria-label="'Remove ' + data.name" @click="remove(data)" />
                            </div>
                        </template>
                    </Column>
                    <template #empty>
                        {{ holidays.length ? 'No matching holidays.' : 'No holidays defined for this plant.' }}
                    </template>
                </BaseDataTable>
            </div>
        </main>
    </AppLayout>
</template>
