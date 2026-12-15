<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { TrashIcon } from '@heroicons/vue/24/outline';
import { apiError, t } from '../i18n';

const props = defineProps({
    category: { type: Object, required: true },
});
const emit = defineEmits(['error']);
const router = useRouter();
const deleting = ref(false);
const blocked = ref(false);

async function deleteCategory() {
    if (deleting.value || !window.confirm(t('categories.deleteConfirm', { name: props.category.name }))) {
        return;
    }

    deleting.value = true;
    emit('error', '');

    try {
        const { data } = await window.axios.delete(`/api/categories/${props.category.id}`);

        if (data.media_deleted === false) {
            window.alert(t('categories.mediaCleanupFailed'));
        }

        await router.replace({ name: 'categories' });
    } catch (exception) {
        blocked.value = exception.response?.status === 422;
        emit('error', apiError(exception, 'categories.deleteFailed'));
    } finally {
        deleting.value = false;
    }
}
</script>

<template>
    <button
        v-if="!blocked"
        class="inline-flex h-10 items-center gap-2 rounded-md border border-rose-200 px-3 text-sm font-bold text-rose-600 hover:bg-rose-50 disabled:opacity-50 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950/40"
        type="button"
        :disabled="deleting"
        @click="deleteCategory"
    >
        <TrashIcon class="h-5 w-5" aria-hidden="true" />
        {{ t('categories.delete') }}
    </button>
</template>
