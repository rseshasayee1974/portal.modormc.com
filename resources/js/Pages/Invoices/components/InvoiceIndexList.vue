<script setup lang="ts">
import { APP_LOCALE } from '@/Utils/locale';
import { entityLocaleDate } from '@/Utils/entityDateTime';
import { ref, computed, watch, onBeforeUnmount } from 'vue';
import axios from 'axios';
import Popover from 'primevue/popover';
import { router, usePage } from '@inertiajs/vue3';
import BaseDataTable from '@/Components/Base/BaseDataTable.vue';
import Column from 'primevue/column';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import Dialog from 'primevue/dialog';
import Swal from 'sweetalert2';
import {
    ListBulletIcon,
    TruckIcon,
    ExclamationCircleIcon,
    CheckCircleIcon
} from '@heroicons/vue/24/outline';
import InvoiceEditForm from './InvoiceEditForm.vue';
import InvoiceNoteActions from '@/Components/InvoiceNoteActions.vue';
import InvoiceStatusIcons from '@/Components/InvoiceStatusIcons.vue';
import BaseExpansionPanel from '@/Components/Base/BaseExpansionPanel.vue';
import { usePermissions } from '@/Composables/usePermissions';
import { hasActiveEInvoice, useEInvoiceCancellation } from '@/Composables/useEInvoiceGeneration';

const props = defineProps<{
    invoices: any[];
    pagination: { total: number; page: number; per_page: number };
    registryFilters: any;
    patrons: any[];
    taxes: any[];
    accounts: any[];
    mixdesign: any[];
    units: any[];
    machines: any[];
}>();

const actionsPopover = ref();
const selectedRow = ref<any>(null);

const toggleActions = (event: any, row: any) => {
    selectedRow.value = row;
    actionsPopover.value.toggle(event);
};

const { canCancel, cancelEInvoice, cancellingEInvoice } = useEInvoiceCancellation();
const { can } = usePermissions();
const page = usePage();
const canChooseInvoiceCopy = computed(() => page.props.can_choose_invoice_copy === true);

const expandedRows = ref<Record<number, boolean>>({});
const filters = ref({
    global: { value: props.registryFilters.search, matchMode: 'contains' },
});

const dateFrom = ref(props.registryFilters.start_date);
const dateTo = ref(props.registryFilters.end_date);
const listLoading = ref(false);
const sortField = ref(props.registryFilters.sort);
const sortDirection = ref(props.registryFilters.direction);
let filterTimer: ReturnType<typeof setTimeout> | undefined;
let cancelVisit: (() => void) | undefined;
const loadPage = (pageNumber = 1) => {
    clearTimeout(filterTimer);
    cancelVisit?.();
    expandedRows.value = {};
    actionsPopover.value?.hide();
    router.get(route('invoices.index'), {
        page: pageNumber, search: filters.value.global.value || undefined,
        start_date: dateFrom.value || undefined, end_date: dateTo.value || undefined,
        sort: sortField.value, direction: sortDirection.value,
    }, {
        only: ['invoices', 'pagination', 'registryFilters'],
        preserveState: true, preserveScroll: true, replace: true,
        onCancelToken: token => { cancelVisit = () => token.cancel(); },
        onStart: () => { listLoading.value = true; },
        onFinish: () => { listLoading.value = false; },
        onError: errors => Swal.fire('Unable to filter invoices', String(Object.values(errors)[0] || 'Please check the filters.'), 'error'),
    });
};
watch([() => filters.value.global.value, dateFrom, dateTo], () => {
    clearTimeout(filterTimer);
    filterTimer = setTimeout(() => loadPage(1), 350);
});
const sortRows = (event: any) => {
    sortField.value = event.sortField || 'created_at';
    sortDirection.value = event.sortOrder === 1 ? 'asc' : 'desc';
    loadPage(1);
};
onBeforeUnmount(() => { clearTimeout(filterTimer); cancelVisit?.(); });


const getStatusSeverity = (status: string) => {
    switch (status) {
        case 'draft': return 'secondary';
        case 'approved': return 'info';
        case 'paid': return 'success';
        case 'cancelled': return 'danger';
        default: return 'secondary';
    }
};

const getTypeSeverity = (type: string) => {
    switch (type.toLowerCase()) {
        case 'invoice':
        case 'sales': return 'success';
        case 'bill':
        case 'purchase': return 'warn';
        default: return 'info';
    }
};

const deleteInvoice = (invoice: any) => {
    Swal.fire({
        title: 'Void Invoice?',
        text: `Are you sure you want to void ${invoice.invoice_number}? This will reverse accounting entries.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        confirmButtonText: 'Yes, Void',
        cancelButtonText: 'No, Keep'
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(route('invoices.destroy', { invoice: invoice.encrypted_id }), {
                onSuccess: () => {
                    Swal.fire({
                        title: 'Voided!',
                        text: 'Invoice has been voided successfully.',
                        icon: 'success',
                        timer: 2000,
                        showConfirmButton: false
                    });
                },
                onError: (errors: any) => {
                    Swal.fire('Error', errors.error || 'Failed to void invoice. Please check permissions.', 'error');
                }
            });
        }
    });
};

const loadingRows = ref<Record<number, boolean>>({});
const invoiceDetails = ref<Record<number, any>>({});

const openInvoiceCancellation = (invoice: any) => {
    actionsPopover.value?.hide();
    return cancelEInvoice(invoice, () => {
        delete invoiceDetails.value[invoice.id];
        expandedRows.value = {};
    });
};

const fetchInvoiceDetails = async (data: any) => {
    const id = data.id;
    const encryptedId = data.encrypted_id;
    if (loadingRows.value[id] || invoiceDetails.value[id]) return;

    loadingRows.value[id] = true;
    try {
        const response = await axios.get(route('invoices.show', encryptedId));
        invoiceDetails.value[id] = response.data;
    } catch (error) {
        console.error('Failed to fetch invoice details', error);
    } finally {
        loadingRows.value[id] = false;
    }
};
const toggleEdit = async (data: any) => {
    const id = data.id;
    const isExpanded = !!expandedRows.value[id];

    if (!isExpanded) {
        await fetchInvoiceDetails(data);
    }

    // Reset all expanded rows to ensure only one is open at a time
    const nextExpanded = {};
    if (!isExpanded) {
        nextExpanded[id] = true;
    }

    expandedRows.value = nextExpanded;
};

const onRowExpand = (event: any) => {
    fetchInvoiceDetails(event.data);
};

const showPreviewModal = ref(false);
const previewUrl = ref('');

const printInvoice = (data: any) => {
    window.open(route('print.document', { module: 'invoices', id: data.encrypted_id, action: 'view' }), '_blank');
};

const printOriginal = (data: any) => {
    window.open(route('print.document', { module: 'invoices', id: data.encrypted_id, action: 'view', force: 'original' }), '_blank');
};

const printDuplicate = (data: any) => {
    window.open(route('print.document', { module: 'invoices', id: data.encrypted_id, action: 'view', force: 'duplicate' }), '_blank');
};

const showShareModal = ref(false);
const selectedShareInvoice = ref<any>(null);
const shareExpiry = ref('7');
const shareLink = ref('');
const isGeneratingLink = ref(false);

const openShareInvoice = (invoice: any) => {
    selectedShareInvoice.value = invoice;
    shareExpiry.value = '7';
    shareLink.value = '';
    showShareModal.value = true;
};

// console.log('invoice ',props.invoices);
// console.table(props.invoices, ['is_duplicate']);

const generateShareLink = async () => {
    if (!selectedShareInvoice.value) return;

    isGeneratingLink.value = true;
    try {
        const response = await axios.post(route('invoices.share', { id: selectedShareInvoice.value.encrypted_id }), {
            document_type: 'invoice',
            document_id: selectedShareInvoice.value.id,
            expiry: shareExpiry.value
        });

        if (response.data && response.data.url) {
            shareLink.value = response.data.url;
        } else {
            Swal.fire('Error', 'Failed to generate share link.', 'error');
        }
    } catch (error: any) {
        console.error('Error sharing invoice:', error);
        Swal.fire('Error', error.response?.data?.message || 'An error occurred while generating the link.', 'error');
    } finally {
        isGeneratingLink.value = false;
    }
};

const copyShareLink = async () => {
    try {
        await navigator.clipboard.writeText(shareLink.value);
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: 'Share link copied to clipboard!',
            showConfirmButton: false,
            timer: 2000
        });
    } catch (err) {
        console.error('Failed to copy text: ', err);
    }
};

const shareWhatsApp = () => {
    const text = encodeURIComponent(`Here is the link to view the invoice: ${shareLink.value}`);
    window.open(`https://api.whatsapp.com/send?text=${text}`, '_blank');
};

const shareEmail = () => {
    const subject = encodeURIComponent(`Invoice #${selectedShareInvoice.value?.full_number || ''}`);
    const body = encodeURIComponent(`Dear Customer,\n\nPlease find the secure link to view your invoice online:\n\n${shareLink.value}\n\nThank you.`);
    window.open(`mailto:?subject=${subject}&body=${body}`, '_blank');
};

const formatDate = (dateString: string) => {
    if (!dateString) return '';
    const date = new Date(dateString);
    return isNaN(date.getTime()) ? dateString : entityLocaleDate(dateString, APP_LOCALE);
};

</script>

<template>
    <div
        class="bg-white dark:bg-slate-800 shadow-xl rounded-lg border border-slate-200 dark:border-slate-700 transition-all duration-300">
        <BaseDataTable :value="invoices" v-model:expandedRows="expandedRows" v-model:filters="filters" dataKey="id"
            lazy :loading="listLoading" :totalRecords="pagination.total" :first="(pagination.page - 1) * 30"
            :rowsPerPageOptions="[30]" v-model:dateFrom="dateFrom" v-model:dateTo="dateTo"
            @page="loadPage($event.page + 1)" @sort="sortRows"
            paginator :rows="30" stripedRows class="p-datatable-sm" showSearch showSerial @rowExpand="onRowExpand"
            @row-click="toggleEdit($event.data)" heading="Invoice Directory" headingIcon="DocumentTextIcon" showExport
            exportFilename="invoice-directory-report">
            <Column field="invoice_number" header="Invoice #" sortable>
                <template #body="slotProps">
                    <div class="flex flex-col">
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-semibold text-indigo-800 hover:underline">
                                {{ slotProps.data.full_number }}
                            </span>
                            <!-- <Tag v-if="slotProps.data.is_duplicate" value="DUPE" severity="danger" class="!text-[7px] !px-1" /> -->
                        </div>
                        <div class="flex items-center gap-1.5 mt-1">
                            <Tag :severity="getTypeSeverity(String(slotProps.data.invoice_label).toLowerCase())"
                                :value="slotProps.data.invoice_label"
                                class="!text-[8px] !font-black !uppercase !tracking-widest !rounded !px-1.5" />
                            <span class="text-[9px] font-bold text-slate-400 uppercase tracking-tighter">{{
                                entityLocaleDate(slotProps.data.invoice_date, APP_LOCALE) }}</span>
                            <span v-if="slotProps.data.period" class="text-[9px] font-bold text-slate-300 ml-1">({{
                                slotProps.data.period }})</span>
                        </div>
                    </div>
                </template>
            </Column>
            <Column field="partner.legal_name" header="Patron" sortable>
                <template #body="slotProps">
                    <span
                        class="text-sm font-bold text-slate-700 dark:text-slate-200 uppercase tracking-tight block truncate max-w-[200px]">{{
                            slotProps.data.partner?.legal_name }}</span>
                    <div class="flex items-center gap-2 mt-0.5">
                        <div v-if="slotProps.data.truck" class="flex items-center gap-1">
                            <TruckIcon class="w-3 h-3 text-slate-400" />
                            <span class="text-[10px] font-bold text-indigo-500 uppercase">{{
                                slotProps.data.truck?.registration }}</span>
                        </div>
                        <p v-if="slotProps.data.account"
                            class="text-[10px] font-bold text-slate-400 uppercase tracking-tighter">Acc: {{
                                slotProps.data.account?.title }}</p>
                    </div>
                </template>
            </Column>

            <Column field="total_amount" header="Total Amount" sortable class="text-right font-black">
                <template #body="slotProps">
                    <div class="flex flex-col items-end">
                        <span class="text-sm text-slate-800">₹ {{
                            Number(slotProps.data.total_amount).toLocaleString(APP_LOCALE, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                        }}</span>
                        <div class="flex gap-1 mt-1">
                            <Tag v-if="Number(slotProps.data.shipping_charges) > 0"
                                :value="`Ship: ₹ ${Number(slotProps.data.shipping_charges).toLocaleString(APP_LOCALE, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`"
                                class="!bg-slate-50 !text-slate-500 !text-[8px] font-black" />
                            <Tag v-if="slotProps.data.tax_amount > 0" :value="`GST Incl.`"
                                class="!bg-emerald-50 !text-emerald-600 !text-[8px] font-black" />
                        </div>
                    </div>
                </template>
            </Column>

            <Column field="invoice_date" header="Invoice Date" sortable>
                <template #body="slotProps">
                    <span
                        class="text-sm font-bold text-slate-700 dark:text-slate-200 uppercase tracking-tight block truncate max-w-[200px]">{{
                            formatDate(slotProps.data.invoice_date) }}</span>
                </template>
            </Column>

            <Column field="status" header="Status" align="center">
                <template #body="{ data }">
                    <InvoiceStatusIcons :document="data" />
                </template>
            </Column>

            <Column header="Actions" class="text-right w-24">
                <template #body="slotProps">
                    <Button icon="pi pi-ellipsis-v" text rounded severity="secondary"
                        @click.stop="toggleActions($event, slotProps.data)" title="Actions" />
                </template>
            </Column>

            <template #expansion="slotProps">
                <div class="">
                    <div class="max-w-6xl mx-auto">
                        <div v-if="loadingRows[slotProps.data.id]"
                            class="flex flex-col items-center justify-center py-12 gap-4">
                            <div
                                class="w-12 h-12 border-4 border-indigo-200 border-t-indigo-600 rounded-full animate-spin">
                            </div>
                            <p class="text-xs font-bold text-slate-400 uppercase tracking-widest animate-pulse">
                                Retrieving Document Details...</p>
                        </div>
                        <InvoiceEditForm v-else-if="invoiceDetails[slotProps.data.id]" :key="slotProps.data.id"
                            :invoice="invoiceDetails[slotProps.data.id]" :patrons="patrons" :taxes="taxes"
                            :accounts="accounts" :mixdesign="mixdesign" :units="units" :machines="machines"
                            @saved="expandedRows = {}" @cancel="expandedRows = {}" />
                    </div>
                </div>
            </template>
        </BaseDataTable>

        <!-- Share Invoice Dialog -->
        <Dialog v-model:visible="showShareModal" modal header="Share Invoice Link"
            :style="{ width: '90vw', maxWidth: '500px' }">
            <div class="space-y-6 pt-4">
                <div class="flex flex-col items-center justify-center space-y-4">
                    <div class="w-16 h-16 bg-indigo-50 rounded-full flex items-center justify-center">
                        <svg class="w-8 h-8 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z" />
                        </svg>
                    </div>
                    <div class="text-center">
                        <h3 class="text-lg font-bold text-slate-800">Share Public Link</h3>
                        <p class="text-sm text-slate-500 mt-1">Generate a secure link to share this invoice.</p>
                    </div>
                </div>

                <div v-if="!shareLink" class="space-y-4">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 uppercase mb-2 tracking-wider">Link
                            Expiry</label>
                        <div class="grid grid-cols-4 gap-2">
                            <button v-for="opt in [
                                { label: '1 Day', value: '1' },
                                { label: '7 Days', value: '7' },
                                { label: '30 Days', value: '30' },
                                { label: 'Never', value: '0' }
                            ]" :key="opt.value" type="button" @click="shareExpiry = opt.value"
                                class="px-2 py-2 text-xs font-semibold rounded-lg border text-center transition-all"
                                :class="[
                                    shareExpiry === opt.value
                                        ? 'bg-indigo-50 border-indigo-500 text-indigo-700'
                                        : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100'
                                ]">
                                {{ opt.label }}
                            </button>
                        </div>
                    </div>
                    <Button label="Generate Link" icon="pi pi-link" class="w-full" severity="primary"
                        :loading="isGeneratingLink" @click="generateShareLink" />
                </div>

                <div v-else class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-2">Secure Link
                            Generated</label>
                        <div class="flex relative">
                            <input type="text" :value="shareLink" readonly
                                class="w-full text-sm border-slate-200 rounded-l-xl bg-slate-50 text-slate-600 focus:ring-0 pr-10" />
                            <Button icon="pi pi-copy" class="rounded-l-none" @click="copyShareLink" />
                        </div>
                    </div>
                    <!-- Social Share Action Buttons -->
                    <div class="pt-4 border-t border-slate-100 dark:border-slate-700 flex gap-2">
                        <button @click="shareWhatsApp"
                            class="flex-1 py-2 px-3 bg-emerald-500 hover:bg-emerald-600 text-white font-bold rounded-lg text-xs flex items-center justify-center gap-1.5 transition-all shadow-sm">
                            <i class="pi pi-whatsapp text-sm"></i>
                            WhatsApp
                        </button>
                        <button @click="shareEmail"
                            class="flex-1 py-2 px-3 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-lg text-xs flex items-center justify-center gap-1.5 transition-all shadow-sm">
                            <i class="pi pi-envelope text-sm"></i>
                            Email
                        </button>
                    </div>
                </div>
            </div>
        </Dialog>

        <!-- Actions Popover (Appends to body to bypass overflow-hidden boundaries) -->
        <Popover ref="actionsPopover" class="!shadow-xl !border !border-slate-200 !rounded-xl overflow-hidden">
            <div class="flex flex-col w-48 py-1" v-if="selectedRow">
                <InvoiceNoteActions :document="invoices.find(row => row.id === selectedRow.id) || selectedRow" />
                <!-- Edit -->
                <button @click="toggleEdit(selectedRow); actionsPopover.hide()"
                    :disabled="selectedRow.status !== 'draft'"
                    class="w-full text-left px-4 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50 flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed">
                    <span class="pi pi-pencil text-indigo-500"></span>
                    Edit Invoice
                </button>

                <!-- Share -->
                <button @click="openShareInvoice(selectedRow); actionsPopover.hide()"
                    class="w-full text-left px-4 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50 flex items-center gap-2">
                    <span class="pi pi-share-alt text-cyan-500"></span>
                    Share Invoice
                </button>

                <!-- Divider -->
                <div class="border-t border-slate-100 dark:border-slate-700 my-1"></div>

                <!-- Print Options -->
                <button v-if="hasActiveEInvoice(selectedRow)" type="button"
                    @click="printInvoice(selectedRow); actionsPopover.hide()"
                    class="w-full text-left px-4 py-2 text-xs font-semibold text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-950/20 flex items-center gap-2">
                    <span class="pi pi-print" aria-hidden="true"></span>
                    E-Invoice Print
                </button>
                <template v-else-if="canChooseInvoiceCopy">
                    <button @click="printOriginal(selectedRow); actionsPopover.hide()"
                        class="w-full text-left px-4 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50 flex items-center gap-2">
                        <span class="pi pi-file text-slate-500"></span>
                        Print Original
                    </button>
                    <button @click="printDuplicate(selectedRow); actionsPopover.hide()"
                        class="w-full text-left px-4 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50 flex items-center gap-2">
                        <span class="pi pi-copy text-slate-500"></span>
                        Print Duplicate
                    </button>
                </template>
                <button v-else @click="printInvoice(selectedRow); actionsPopover.hide()"
                    class="w-full text-left px-4 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50 flex items-center gap-2">
                    <span class="pi pi-print text-slate-500"></span>
                    Print Invoice
                </button>

                <!-- Divider -->
                <div class="border-t border-slate-100 dark:border-slate-700 my-1"></div>

                <!-- Void/Delete -->
                <button v-if="canCancel(selectedRow)" type="button" :disabled="cancellingEInvoice"
                    @click="openInvoiceCancellation(selectedRow)"
                    class="w-full text-left px-4 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/20 flex items-center gap-2">
                    <span class="pi pi-ban" aria-hidden="true"></span>
                    Cancel E-Invoice
                </button>
                <button @click="deleteInvoice(selectedRow); actionsPopover.hide()"
                    class="w-full text-left px-4 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/20 flex items-center gap-2">
                    <span class="pi pi-trash text-rose-500"></span>
                    Void Invoice
                </button>
            </div>
        </Popover>
    </div>
</template>
