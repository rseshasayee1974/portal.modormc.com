<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ModuleSubTopNav from '@/Navigation/ModuleSubTopNav.vue';
import RoleCreateForm from './RoleCreateForm.vue';
import RoleEditForm from './RoleEditForm.vue';
import RoleList from './RoleList.vue';
import BaseButton from '@/Components/Base/BaseButton.vue';
import { usePermissions } from '@/Composables/usePermissions';

const props = defineProps<{
    roles: any;
    groupedPermissions?: Record<string, any[]>;
    filters: { search?: string };
}>();

const editingRoleId = ref<number | null>(null);
const showEditModal = ref(false);
const { can } = usePermissions();
const showCreate = ref(false);
const createOpened = ref(false);
const toggleCreate = () => withPermissions(() => {
    createOpened.value = true;
    showCreate.value = !showCreate.value;
});
const loadingPermissions = ref(false);

const withPermissions = (open: () => void) => {
    if (props.groupedPermissions) return open();
    if (loadingPermissions.value) return;
    loadingPermissions.value = true;
    router.reload({
        only: ['groupedPermissions'],
        onSuccess: open,
        onFinish: () => { loadingPermissions.value = false; },
    });
};

const onCreated = () => {
    router.reload({ only: ['roles'] });
};

const onUpdated = () => {
    router.reload({ only: ['roles'] });
};

const openEditModal = (role: any) => {
    withPermissions(() => {
        editingRoleId.value = role.id;
        showEditModal.value = true;
    });
};
</script>

<template>
    <AppLayout title="Roles Management">
        <template #header>
            <ModuleSubTopNav />
        </template>

        <div class="p-6 flex flex-col gap-6">
            <!-- Create Form -->
            <BaseButton v-if="can('role.create') || can('roles.create')" class="self-start"
                :label="showCreate ? 'Hide new role form' : 'New role'"
                @click="toggleCreate" />
            <p v-if="loadingPermissions" role="status">Loading permissions…</p>
            <RoleCreateForm v-if="createOpened && groupedPermissions" v-show="showCreate"
                :groupedPermissions="groupedPermissions"
                @created="onCreated"
            />

            <!-- List Table -->
            <RoleList 
                :roles="roles"
                :filters="filters"
                @edit="openEditModal"
            />

            <!-- Edit Modal -->
            <RoleEditForm 
                v-model:visible="showEditModal"
                :roleId="editingRoleId"
                :groupedPermissions="groupedPermissions ?? {}"
                @updated="onUpdated"
            />
        </div>
    </AppLayout>
</template>
