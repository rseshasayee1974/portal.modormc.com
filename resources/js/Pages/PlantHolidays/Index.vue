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

defineProps({ holidays: Array });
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
        <main class="mx-auto max-w-5xl space-y-5 p-6">
            <header class="flex items-center justify-between">
                <h1 class="text-xl font-semibold">Holiday Setup</h1>
                <Link v-if="can('ATTENDANCE.VIEW')" :href="route('attendances.index')" class="text-indigo-700">Attendance</Link>
            </header>
            <form v-if="editing ? can('HOLIDAY.UPDATE') : can('HOLIDAY.CREATE')" class="rounded-lg border bg-white p-4" @submit.prevent="save">
                <div class="grid gap-4 sm:grid-cols-3">
                    <label>Date<input v-model="form.holiday_date" type="date" required class="block w-full rounded border p-2" /></label>
                    <label>Holiday name<input v-model="form.name" required maxlength="150" class="block w-full rounded border p-2" /></label>
                    <label>Category<select v-model="form.category" class="block w-full rounded border p-2">
                        <option value="government">Government holiday</option><option value="other">Other holiday</option>
                    </select></label>
                </div>
                <p v-for="error in form.errors" :key="error" role="alert" class="text-sm text-red-700">{{ error }}</p>
                <button :disabled="form.processing" class="mt-4 rounded bg-indigo-700 px-4 py-2 text-white">{{ editing ? 'Save changes' : 'Add holiday' }}</button>
                <button v-if="editing" type="button" class="ml-3" @click="clear">Cancel</button>
            </form>
            <table class="w-full bg-white text-left text-sm">
                <thead class="bg-slate-100"><tr><th class="p-3">Date</th><th>Holiday name</th><th>Category</th><th>Actions</th></tr></thead>
                <tbody><tr v-for="holiday in holidays" :key="holiday.id" class="border-b">
                    <td class="p-3">{{ holiday.holiday_date }}</td><td>{{ holiday.name }}</td>
                    <td>{{ holiday.category === 'government' ? 'Government holiday' : 'Other holiday' }}</td>
                    <td><button v-if="can('HOLIDAY.UPDATE')" class="mr-3 text-indigo-700" @click="edit(holiday)">Edit</button>
                        <button v-if="can('HOLIDAY.DELETE')" class="text-red-700" @click="remove(holiday)">Remove</button></td>
                </tr><tr v-if="!holidays.length"><td colspan="4" class="p-3">No holidays defined for this plant.</td></tr></tbody>
            </table>
        </main>
    </AppLayout>
</template>
