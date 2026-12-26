<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { XMarkIcon } from '@heroicons/vue/24/outline';
import FlashcardFields from './FlashcardFields.vue';
import { blankSide, cardFormData } from '../flashcardForm';
import { apiError, t } from '../i18n';

const props = defineProps({
    text: { type: String, required: true },
});
const emit = defineEmits(['close', 'created']);
const categories = ref([]);
const categoryId = ref('');
const loading = ref(true);
const saving = ref(false);
const error = ref('');
const categorySelect = ref(null);
const dialog = ref(null);
const previousFocus = document.activeElement;
const form = reactive({ title: '', type: 'other', sides: [blankSide(props.text)] });

const editableCategories = computed(() => {
    const byId = new Map(categories.value.map((category) => [category.id, category]));
    return categories.value.filter((category) => category.access?.can_edit).map((category) => {
        const names = [category.name];
        let parent = byId.get(category.parent_id);
        while (parent) {
            names.unshift(parent.name);
            parent = byId.get(parent.parent_id);
        }
        return { id: category.id, path: names.join(' / ') };
    });
});

async function fetchCategories() {
    loading.value = true;
    error.value = '';
    try {
        const { data } = await window.axios.get('/api/categories');
        categories.value = data.categories;
    } catch (exception) {
        error.value = apiError(exception, 'categories.fetchFailed');
    } finally {
        loading.value = false;
        await nextTick();
        categorySelect.value?.focus();
    }
}

async function save() {
    if (!categoryId.value || saving.value) return;
    saving.value = true;
    error.value = '';
    try {
        const { data } = await window.axios.post(`/api/categories/${categoryId.value}/flashcards`, cardFormData(form));
        emit('created', { card: data.flashcard, categoryId: Number(categoryId.value) });
        emit('close');
    } catch (exception) {
        error.value = apiError(exception, 'cards.saveFailed');
    } finally {
        saving.value = false;
    }
}

function close() {
    if (!saving.value) emit('close');
}

function trapFocus(event) {
    const controls = Array.from(dialog.value.querySelectorAll('button:not(:disabled), select:not(:disabled), input:not(:disabled), textarea:not(:disabled)'));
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

onMounted(fetchCategories);
onBeforeUnmount(() => previousFocus?.focus());
</script>

<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-[80] grid place-items-center bg-black/70 px-4 py-6" data-card-dialog @keydown.esc.stop.prevent="close">
            <form ref="dialog" class="max-h-[90dvh] w-full max-w-2xl overflow-y-auto rounded-lg border border-slate-200 bg-white text-slate-950 shadow-xl dark:border-neutral-700 dark:bg-neutral-950 dark:text-neutral-100" role="dialog" aria-modal="true" :aria-label="t('cards.fromSelection')" @submit.prevent="save" @keydown.tab="trapFocus">
                <header class="sticky top-0 z-10 flex items-center justify-between border-b border-slate-200 bg-white px-5 py-4 dark:border-neutral-800 dark:bg-neutral-950">
                    <h2 class="text-lg font-bold">{{ t('cards.fromSelection') }}</h2>
                    <button class="grid h-10 w-10 place-items-center rounded-md hover:bg-slate-100 disabled:opacity-50 dark:hover:bg-neutral-900" type="button" :disabled="saving" :aria-label="t('common.close')" @click="close">
                        <XMarkIcon class="h-5 w-5" aria-hidden="true" />
                    </button>
                </header>
                <fieldset class="space-y-4 p-5" :disabled="saving">
                    <label class="block">
                        <span class="mb-1 block text-sm font-semibold">{{ t('categories.name') }}</span>
                        <select ref="categorySelect" v-model="categoryId" class="h-11 w-full rounded-md border border-slate-200 bg-white px-3 outline-none focus:border-primary-500 disabled:opacity-50 dark:border-neutral-700 dark:bg-black" required :disabled="loading">
                            <option value="" disabled>{{ t('cards.chooseCategory') }}</option>
                            <option v-for="category in editableCategories" :key="category.id" :value="category.id">{{ category.path }}</option>
                        </select>
                    </label>
                    <p v-if="loading" class="text-sm text-slate-500 dark:text-neutral-400">{{ t('categories.loading') }}</p>
                    <p v-else-if="!editableCategories.length && !error" class="text-sm text-slate-500 dark:text-neutral-400">{{ t('cards.noEditableCategories') }}</p>
                    <button v-if="error && !categories.length" class="text-sm font-semibold text-primary-700 dark:text-primary-300" type="button" @click="fetchCategories">{{ t('common.refresh') }}</button>
                    <FlashcardFields :form="form" />
                    <p v-if="error" class="rounded-md bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950/40 dark:text-rose-200" role="alert">{{ error }}</p>
                </fieldset>
                <footer class="sticky bottom-0 flex justify-end gap-2 border-t border-slate-200 bg-white px-5 py-4 dark:border-neutral-800 dark:bg-neutral-950">
                    <button class="h-11 rounded-md border border-slate-200 px-4 text-sm font-semibold disabled:opacity-50 dark:border-neutral-700" type="button" :disabled="saving" @click="close">{{ t('common.cancel') }}</button>
                    <button class="h-11 rounded-md bg-primary-600 px-4 text-sm font-bold text-white hover:bg-primary-700 disabled:opacity-50" type="submit" :disabled="saving || !categoryId || loading">{{ t(saving ? 'common.loading' : 'common.save') }}</button>
                </footer>
            </form>
        </div>
    </Teleport>
</template>
