<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ArrowPathIcon, PlusIcon, SpeakerWaveIcon } from '@heroicons/vue/24/outline';
import AutoDirContent from './AutoDirContent.vue';
import QuickCardModal from './QuickCardModal.vue';
import { apiError, isRtl, t } from '../i18n';

const props = defineProps({
    side: { type: Object, required: true },
    cardId: { type: Number, required: true },
    categoryId: { type: Number, required: true },
    canEdit: { type: Boolean, default: false },
    lineClass: { type: String, default: '' },
});
const emit = defineEmits(['audio-added', 'created', 'modal-change']);
const root = ref(null);
const selectedText = ref('');
const modalText = ref(null);
const position = ref({ left: 0, top: 0 });
const generating = ref(false);
const error = ref('');
const message = ref('');
let requestController = null;
let disposed = false;
const pronunciationDisabled = computed(() => !props.canEdit || generating.value || selectedText.value.length > 1000);
const pronunciationLabel = computed(() => {
    if (!props.canEdit) return t('errors.forbidden');
    if (selectedText.value.length > 1000) return t('cards.pronunciationTooLong');
    return t(generating.value ? 'cards.generatingPronunciation' : 'cards.pronounceSelection');
});

function updateSelection() {
    if (modalText.value !== null) return;
    const selection = window.getSelection();
    if (!selection || selection.isCollapsed || !selection.rangeCount) {
        selectedText.value = '';
        return;
    }
    const range = selection.getRangeAt(0);
    if (!root.value?.contains(range.startContainer) || !root.value.contains(range.endContainer)) {
        selectedText.value = '';
        return;
    }
    const text = selection.toString().trim();
    const rect = range.getBoundingClientRect();
    if (!text || text.length > 60000 || rect.bottom < 0 || rect.top > window.innerHeight) {
        selectedText.value = '';
        return;
    }
    const viewport = window.visualViewport;
    const leftEdge = (viewport?.offsetLeft || 0) + 8;
    const rightEdge = leftEdge + (viewport?.width || window.innerWidth) - 112;
    position.value = {
        left: Math.max(leftEdge, Math.min(rect.left + rect.width / 2 - 48, rightEdge)),
        top: Math.max((viewport?.offsetTop || 0) + 8, rect.top >= 60 ? rect.top - 56 : rect.bottom + 8),
    };
    selectedText.value = text;
}

function hideToolbar() {
    selectedText.value = '';
}

function openCreate() {
    modalText.value = selectedText.value;
    hideToolbar();
    emit('modal-change', true);
}

function closeCreate() {
    modalText.value = null;
    window.getSelection()?.removeAllRanges();
    emit('modal-change', false);
}

function created(result) {
    message.value = t('cards.created');
    emit('created', result);
}

async function pronounce() {
    if (pronunciationDisabled.value || !selectedText.value) return;
    const text = selectedText.value;
    const { categoryId, cardId, side } = props;
    generating.value = true;
    error.value = '';
    message.value = '';
    requestController = new AbortController();
    try {
        const { data } = await window.axios.post(
            `/api/categories/${categoryId}/flashcards/${cardId}/sides/${side.id}/pronunciation`,
            { text },
            { signal: requestController.signal },
        );
        if (!disposed) {
            emit('audio-added', data.side);
            message.value = t('cards.pronunciationAdded');
            hideToolbar();
            window.getSelection()?.removeAllRanges();
        }
    } catch (exception) {
        if (!disposed && exception.code !== 'ERR_CANCELED') {
            error.value = apiError(exception, 'cards.pronunciationFailed');
        }
    } finally {
        generating.value = false;
    }
}

watch(() => props.side.id, () => {
    hideToolbar();
    closeCreate();
    error.value = '';
    message.value = '';
});

onMounted(() => {
    document.addEventListener('selectionchange', updateSelection);
    window.addEventListener('resize', hideToolbar);
    document.addEventListener('scroll', hideToolbar, true);
});
onBeforeUnmount(() => {
    disposed = true;
    requestController?.abort();
    document.removeEventListener('selectionchange', updateSelection);
    window.removeEventListener('resize', hideToolbar);
    document.removeEventListener('scroll', hideToolbar, true);
    emit('modal-change', false);
});
</script>

<template>
    <div>
        <div ref="root">
            <AutoDirContent :text="side.content" :line-class="lineClass" />
        </div>
        <p v-if="generating" class="mt-2 text-xs text-slate-500 dark:text-neutral-400" role="status">{{ t('cards.generatingPronunciation') }}</p>
        <p v-if="message" class="mt-2 text-xs text-emerald-700 dark:text-emerald-300" role="status">{{ message }}</p>
        <p v-if="error" class="mt-2 text-sm text-rose-700 dark:text-rose-300" role="alert">{{ error }}</p>
        <Teleport to="body">
            <div
                v-if="selectedText && modalText === null"
                class="fixed z-[75] flex gap-1 rounded-lg border border-slate-200 bg-white p-1 shadow-lg dark:border-neutral-700 dark:bg-neutral-950"
                role="toolbar"
                :aria-label="t('cards.selectionTools')"
                :dir="isRtl ? 'rtl' : 'ltr'"
                :style="{ left: position.left + 'px', top: position.top + 'px' }"
                @pointerdown.prevent
            >
                <button class="grid h-10 w-10 place-items-center rounded-md text-primary-700 hover:bg-primary-50 dark:text-primary-300 dark:hover:bg-neutral-900" type="button" :title="t('cards.fromSelection')" :aria-label="t('cards.fromSelection')" @click="openCreate">
                    <PlusIcon class="h-5 w-5" aria-hidden="true" />
                </button>
                <button class="grid h-10 w-10 place-items-center rounded-md text-primary-700 hover:bg-primary-50 disabled:opacity-40 dark:text-primary-300 dark:hover:bg-neutral-900" type="button" :disabled="pronunciationDisabled" :title="pronunciationLabel" :aria-label="pronunciationLabel" @click="pronounce">
                    <ArrowPathIcon v-if="generating" class="h-5 w-5 animate-spin" aria-hidden="true" />
                    <SpeakerWaveIcon v-else class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>
        </Teleport>
        <QuickCardModal v-if="modalText !== null" :text="modalText" @close="closeCreate" @created="created" />
    </div>
</template>
