<!--
Author: ragul-onemodo
Created: 2026-12-03 17:21:11 Asia/Calcutta (UTC+05:30)
-->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import BaseCreatableSelect from '@/Components/Base/BaseCreatableSelect.vue';
import { usePermissions } from '@/Composables/usePermissions';

type Site = { id: number; name: string; site_address_1?: string; site_address_2?: string; city?: string; state?: string; zipcode?: string; country?: string };
type Billing = { name: string; address: string; city: string; state: string; pin: string; gstin: string };
const props = defineProps<{ patronId: number | string | null; savedSite?: Site | null; error?: string }>();
const siteId = defineModel<number | null>();
const { can } = usePermissions();
const sites = ref<Site[]>([]);
const billing = ref<Billing | null>(null);
const plantId = ref<number | null>(null);
const saving = ref(false);
const failure = ref('');
const options = computed(() => {
    const saved = props.savedSite;
    return saved && saved.id === siteId.value && !sites.value.some(site => site.id === saved.id)
        ? [saved, ...sites.value] : sites.value;
});
const selectedSite = computed(() => options.value.find(site => Number(site.id) === Number(siteId.value)));

watch(() => props.patronId, async (id, previous, onCleanup) => {
    if (previous !== undefined) siteId.value = null;
    sites.value = [];
    billing.value = null;
    plantId.value = null;
    failure.value = '';
    if (!id) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    try {
        const { data } = await axios.get(route('invoices.patron-destination'), {
            params: { partner_id: id }, signal: controller.signal,
        });
        if (controller.signal.aborted) return;
        sites.value = data.sites;
        billing.value = data.billing;
        plantId.value = data.plant_id;
    } catch {
        if (!controller.signal.aborted) failure.value = 'Could not load the patron address and unload sites.';
    }
}, { immediate: true });

async function addSite(name: string) {
    const patron = props.patronId;
    if (!name || !patron || !plantId.value || saving.value) return;
    saving.value = true;
    failure.value = '';
    try {
        const { data } = await axios.post(route('sites.store'), {
            name, plant_id: plantId.value, patron_id: [Number(patron)], type: 'unloading',
        }, { headers: { Accept: 'application/json' } });
        if (patron === props.patronId) {
            sites.value.push({ id: data.site.id, name: data.site.name });
            siteId.value = data.site.id;
        }
    } catch (e: any) {
        if (patron === props.patronId) failure.value = e.response?.data?.errors?.name?.[0] ?? 'Could not add the unload site.';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div class="grid grid-cols-1 gap-x-4 gap-y-3 px-1 md:grid-cols-2 lg:grid-cols-4">
        <div class="min-w-0"><slot /></div>
        <div class="min-w-0">
            <BaseCreatableSelect v-model="siteId" label="Unload Site" :options="options" optionLabel="name" optionValue="id"
                :placeholder="patronId ? 'Select unload site' : 'Select a party first'" showClear :canCreate="can('SITE.CREATE') || can('SITES.CREATE')"
                :creating="saving" :disabled="!plantId || saving" :error="failure || error" @create="addSite" />
        </div>
        <slot name="dates" />
        <div v-if="billing" class="grid gap-4 md:col-span-full md:grid-cols-2">
            <section class="min-w-0 break-words rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm leading-5 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                <h3 class="mb-2 text-xs font-semibold text-slate-600 dark:text-slate-300">Billing address</h3>
                <p class="font-semibold text-slate-900 dark:text-white">{{ billing.name }}</p>
                <p>{{ billing.address }}</p>
                <p>{{ [billing.city, billing.state, billing.pin].filter(Boolean).join(' ') }}</p>
                <p v-if="!billing.address && !billing.city && !billing.state && !billing.pin">No address on file</p>
                <p v-if="billing.gstin" class="mt-2 text-xs">GSTIN: {{ billing.gstin }}</p>
            </section>
            <section class="min-w-0 break-words rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm leading-5 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                <h3 class="mb-2 text-xs font-semibold text-slate-600 dark:text-slate-300">Shipping address</h3>
                <template v-if="selectedSite">
                    <p class="font-semibold text-slate-900 dark:text-white">{{ selectedSite.name }}</p>
                    <p>{{ [selectedSite.site_address_1, selectedSite.site_address_2].filter(Boolean).join(', ') }}</p>
                    <p>{{ [selectedSite.city, selectedSite.state, selectedSite.zipcode, selectedSite.country].filter(Boolean).join(' ') }}</p>
                </template>
                <p v-else>Select an unload site</p>
            </section>
        </div>
    </div>
</template>
