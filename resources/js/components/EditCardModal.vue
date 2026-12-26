<script setup>
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { XMarkIcon } from '@heroicons/vue/24/outline';
import FlashcardFields from './FlashcardFields.vue';
import { cardFormData, editCardForm } from '../flashcardForm';
import { apiError, t } from '../i18n';

const props = defineProps({
    card: { type: Object, required: true },
    categoryId: { type: Number, required: true },
});
const emit = defineEmits(['close', 'saved']);
const form = reactive(editCardForm(props.card));
const saving = ref(false);
const error = ref('');
const dialog = ref(null);
const previousFocus = document.activeElement;

function close() {
    if (!saving.value) emit('close');
}

async function save() {
    if (saving.value) return;
    saving.value = true;
    error.value = '';
    try {
        const { data } = await window.axios.post(
            `/api/categories/${props.categoryId}/flashcards/${props.card.id}`,
            cardFormData(form, 'PUT'),
        );
        emit('saved', data.flashcard);
        emit('close');
        if (data.media_deleted === false) window.alert(t('cards.mediaCleanupFailed'));
    } catch (exception) {
        error.value = apiError(exception, 'cards.saveFailed');
    } finally {
        saving.value = false;
    }
}

function trapFocus(event) {
    const controls = Array.from(dialog.value.querySelectorAll('button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), audio'));
    const first = controls[0];
    const last = controls[controls.length - 1];
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last?.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first?.focus();
    }
}

onMounted(() => dialog.value.querySelector('input')?.focus());
onBeforeUnmount(() => previousFocus?.focus());
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-[80] grid place-items-center bg-black/70 px-4 py-6" data-card-dialog @keydown.esc.stop.prevent="close">
            <form ref="dialog" class="max-h-[90dvh] w-full max-w-2xl overflow-y-auto rounded-lg border border-slate-200 bg-white text-slate-950 shadow-xl dark:border-neutral-700 dark:bg-neutral-950 dark:text-neutral-100" role="dialog" aria-modal="true" :aria-label="t('cards.edit')" @submit.prevent="save" @keydown.tab="trapFocus">
                <header class="sticky top-0 z-10 flex items-center justify-between border-b border-slate-200 bg-white px-5 py-4 dark:border-neutral-800 dark:bg-neutral-950">
                    <h2 class="text-lg font-bold">{{ t('cards.edit') }}</h2>
                    <button class="grid h-10 w-10 place-items-center rounded-md hover:bg-slate-100 disabled:opacity-50 dark:hover:bg-neutral-900" type="button" :disabled="saving" :aria-label="t('common.close')" @click="close">
                        <XMarkIcon class="h-5 w-5" aria-hidden="true" />
                    </button>
                </header>
                <fieldset class="space-y-4 p-5" :disabled="saving">
                    <p class="text-xs text-slate-500 dark:text-neutral-400">{{ t('cards.removeMediaOnSave') }}</p>
                    <FlashcardFields :form="form" />
                    <p v-if="error" class="rounded-md bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950/40 dark:text-rose-200" role="alert">{{ error }}</p>
                </fieldset>
                <footer class="sticky bottom-0 flex justify-end gap-2 border-t border-slate-200 bg-white px-5 py-4 dark:border-neutral-800 dark:bg-neutral-950">
                    <button class="h-11 rounded-md border border-slate-200 px-4 text-sm font-semibold disabled:opacity-50 dark:border-neutral-700" type="button" :disabled="saving" @click="close">{{ t('common.cancel') }}</button>
                    <button class="h-11 rounded-md bg-primary-600 px-4 text-sm font-bold text-white hover:bg-primary-700 disabled:opacity-50" type="submit" :disabled="saving">{{ t(saving ? 'common.loading' : 'common.save') }}</button>
                </footer>
            </form>
        </div>
    </Teleport>
</template>
