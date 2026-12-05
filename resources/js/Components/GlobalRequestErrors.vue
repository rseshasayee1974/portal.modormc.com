<!--
Author: ragul-onemodo
Created: 2026-11-10 11:08:08 Asia/Calcutta (UTC+05:30)
-->
<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';

const props = defineProps({ initialPage: Object });
const messages = ref([]);
const removers = [];
let interceptor;
let failedRequest;

function flatten(value, path = []) {
    if (typeof value === 'string') {
        const field = path.flatMap(key => key.split('.')).map(key => /^\d+$/.test(key)
            ? String(Number(key) + 1)
            : key.replace(/_/g, ' ').replace(/([a-z])([A-Z])/g, '$1 $2')
                .replace(/^./, letter => letter.toUpperCase())).join(' ');
        return value.trim() ? [field ? field + ': ' + value : value] : [];
    }
    if (Array.isArray(value)) return value.flatMap(item => flatten(item, path));
    if (value && typeof value === 'object') return Object.entries(value)
        .flatMap(([key, item]) => flatten(item, [...path, key]));
    return [];
}

function show(value, config) {
    messages.value = [...new Set(flatten(value))];
    failedRequest = config;
}

function showResponse(response, config) {
    const status = response?.status;
    const data = response?.data;
    const errors = flatten(data?.errors);
    if (errors.length) return show(errors, config);
    // Prefer the API's message and keep raw HTML and debug exceptions out of the page.
    const detail = !data?.exception && !data?.trace &&
        [data?.message, data?.error].find(value => typeof value === 'string' && value.trim());
    let message = detail || (status >= 500 ? `The server could not complete the request (HTTP ${status}).`
        : status ? status + ' ' + (response.statusText || 'Request failed')
        : 'No response received. Check your connection and try again.');
    if (data?.error_reference) message += ' (Reference ' + data.error_reference + ')';
    show(message, config);
}

function showPageErrors(page) {
    show([page?.props?.errors, page?.props?.flash?.error]);
}

onMounted(() => {
    showPageErrors(props.initialPage);
    removers.push(
        router.on('start', () => show([])),
        router.on('error', event => show(event.detail.errors)),
        router.on('success', event => showPageErrors(event.detail.page)),
        router.on('httpException', event => {
            if (event.detail.response?.status >= 400) {
                event.preventDefault();
                showResponse(event.detail.response);
            }
        }),
    );
    interceptor = axios.interceptors.response.use(response => {
        if (failedRequest && failedRequest.method === response.config.method &&
            failedRequest.url === response.config.url) show([]);
        return response;
    }, error => {
        if (!axios.isCancel(error)) showResponse(error.response, error.config);
        return Promise.reject(error);
    });
});

onUnmounted(() => {
    removers.forEach(remove => remove());
    if (interceptor !== undefined) axios.interceptors.response.eject(interceptor);
});
</script>

<template>
    <Teleport to="body">
        <aside v-if="messages.length" aria-label="Request notification"
            class="fixed inset-x-3 bottom-4 z-[1200] flex items-start gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-xl sm:left-auto sm:right-5 sm:w-96 dark:border-slate-700 dark:bg-slate-900">
            <span aria-hidden="true" class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-300">
                <i class="pi pi-exclamation-circle"></i>
            </span>
            <div role="alert" class="min-w-0 flex-1 py-1">
                <p class="text-sm font-semibold text-slate-900 dark:text-white">Request failed</p>
                <ul class="mt-1 max-h-[40vh] space-y-1 overflow-y-auto break-words text-sm leading-5 text-slate-700 dark:text-slate-200">
                    <li v-for="message in messages" :key="message">{{ message }}</li>
                </ul>
            </div>
            <button type="button" aria-label="Dismiss error notification" @click="show([])"
                class="grid h-11 w-11 shrink-0 place-items-center rounded-lg text-slate-500 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600 dark:text-slate-300 dark:hover:bg-slate-800">
                <i aria-hidden="true" class="pi pi-times"></i>
            </button>
        </aside>
    </Teleport>
</template>
