<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import {
    EyeIcon,
    PencilSquareIcon,
    PlayIcon,
    PlusIcon,
} from '@heroicons/vue/24/outline';
import DeleteCategoryButton from '../components/DeleteCategoryButton.vue';
import StepEditorModal from '../components/StepEditorModal.vue';
import { apiError, t } from '../i18n';

const route = useRoute();
const loading = ref(true);
const saving = ref(false);
const error = ref('');
const modalOpen = ref(false);
const page = reactive({
    category: null,
    access: { steps: [] },
    summaries: [],
});
const introduceCount = ref(10);

const unintroduced = computed(() => page.summaries.find((summary) => summary.index === null));
const studySteps = computed(() => page.summaries.filter((summary) => summary.index !== null));

async function fetchCategory() {
    loading.value = true;
    error.value = '';

    try {
        const { data } = await window.axios.get(`/api/categories/${route.params.id}`);
        page.category = data.category;
        page.access = data.access;
        page.summaries = data.summaries;
    } catch (exception) {
        error.value = apiError(exception, 'categories.fetchInfoFailed');
    } finally {
        loading.value = false;
    }
}

async function introduce() {
    saving.value = true;
    error.value = '';

    try {
        const { data } = await window.axios.post(`/api/categories/${route.params.id}/introduce`, { count: introduceCount.value });
        page.summaries = data.summaries;
    } catch (exception) {
        error.value = apiError(exception, 'categories.introduceFailed');
    } finally {
        saving.value = false;
    }
}

async function saveSteps(steps) {
    saving.value = true;
    error.value = '';

    try {
        const { data } = await window.axios.put(`/api/categories/${route.params.id}/steps`, { steps });
        page.access = data.access;
        page.summaries = data.summaries;
        modalOpen.value = false;
    } catch (exception) {
        error.value = apiError(exception, 'steps.saveFailed');
    } finally {
        saving.value = false;
    }
}

function delayLabel(summary) {
    return summary.delay_days === 0 ? t('steps.unlimited') : t('steps.delayDays', { count: summary.delay_days });
}

onMounted(fetchCategory);
</script>

<template>
    <section class="mx-auto max-w-6xl px-4 py-8">
        <RouterLink :to="{ name: 'categories' }" class="mb-4 inline-flex text-sm font-semibold text-primary-700 hover:text-primary-800 dark:text-primary-300">
            {{ t('categories.back') }}
        </RouterLink>

        <div v-if="loading" class="rounded-lg border border-slate-200 bg-white p-6 text-sm text-slate-500 dark:border-neutral-800 dark:bg-neutral-950">
            {{ t('categories.loadingInfo') }}
        </div>

        <template v-else>
            <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p v-if="page.category?.parent_name" class="mb-1 text-sm text-slate-500 dark:text-neutral-400">{{ page.category.parent_name }}</p>
                    <div class="flex items-center gap-2">
                        <h1 class="text-2xl font-bold">{{ page.category?.name }}</h1>
                        <RouterLink
                            v-if="page.access.can_edit"
                            :to="{ name: 'category-cards', params: { id: page.category.id } }"
                            class="grid h-9 w-9 place-items-center rounded-md text-slate-500 hover:bg-slate-100 hover:text-primary-700 dark:text-neutral-400 dark:hover:bg-neutral-900 dark:hover:text-primary-300"
                            :title="t('categories.editCards')"
                            :aria-label="t('categories.editCards')"
                        >
                            <PencilSquareIcon class="h-5 w-5" />
                        </RouterLink>
                    </div>
                </div>

                <div class="flex flex-wrap gap-2">
                    <button
                        class="inline-flex h-10 items-center gap-2 rounded-md border border-slate-200 px-3 text-sm font-semibold hover:border-primary-400 hover:text-primary-700 dark:border-neutral-700"
                        type="button"
                        @click="modalOpen = true"
                    >
                        <PencilSquareIcon class="h-5 w-5" />
                        {{ t('categories.editSteps') }}
                    </button>

                    <DeleteCategoryButton
                        v-if="page.category?.can_delete"
                        :category="page.category"
                        @error="error = $event"
                    />
                </div>
            </div>

            <p v-if="error" class="mb-4 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200">
                {{ error }}
            </p>

            <section v-if="unintroduced?.total_count > 0" class="mb-6 rounded-lg border border-primary-200 bg-primary-50 p-4 dark:border-neutral-800 dark:bg-neutral-950">
                <div class="grid gap-4 md:grid-cols-[1fr_auto] md:items-end">
                    <div>
                        <h2 class="text-base font-bold text-primary-900 dark:text-neutral-100">{{ t('categories.noStepCards') }}</h2>
                        <p class="mt-1 text-sm text-primary-800/80 dark:text-neutral-400">
                            {{ t('categories.unintroducedCount', { count: unintroduced?.total_count || 0 }) }}
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <input
                            v-model.number="introduceCount"
                            class="h-10 w-24 shrink-0 rounded-md border border-primary-200 bg-white px-3 text-left outline-none focus:border-primary-500 dark:border-neutral-700 dark:bg-black"
                            dir="ltr"
                            type="number"
                            min="1"
                            max="100"
                            :aria-label="t('categories.introduceCount')"
                        >
                        <button
                            class="inline-flex h-10 shrink-0 items-center gap-2 whitespace-nowrap rounded-md bg-primary-600 px-4 text-sm font-bold text-white hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50"
                            type="button"
                            :disabled="saving || !unintroduced?.total_count"
                            @click="introduce"
                        >
                            <PlusIcon class="h-5 w-5" />
                            {{ t('categories.introduce') }}
                        </button>
                    </div>
                </div>
            </section>

            <section :aria-label="t('categories.stepStatus')">
                <div class="hidden grid-cols-[minmax(0,1fr)_minmax(15rem,1fr)_14rem] items-center gap-4 pb-3 text-xs font-medium text-slate-500 dark:text-neutral-400 md:grid" aria-hidden="true">
                    <span>{{ t('categories.stepInterval') }}</span>
                    <div class="grid grid-cols-3 text-center">
                        <span>{{ t('categories.totalCards') }}</span>
                        <span>{{ t('categories.ready') }}</span>
                        <span>{{ t('categories.waiting') }}</span>
                    </div>
                </div>

                <article
                    v-for="summary in studySteps"
                    :key="summary.index"
                    class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-3 border-t border-slate-200 py-4 dark:border-neutral-800 md:min-h-20 md:grid-cols-[minmax(0,1fr)_minmax(15rem,1fr)_14rem] md:gap-4"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <h3
                            class="grid h-9 w-9 shrink-0 place-items-center rounded-md border text-base font-bold tabular-nums"
                            :class="summary.due_count > 0
                                ? 'border-primary-600 bg-primary-600 text-white'
                                : 'border-primary-200 text-primary-700 dark:border-primary-900 dark:text-primary-400'"
                            :aria-label="t('common.step', { number: summary.index })"
                        >
                            {{ summary.index }}
                        </h3>
                        <p class="text-xs font-medium text-slate-600 dark:text-neutral-400 sm:text-sm">{{ delayLabel(summary) }}</p>
                    </div>

                    <dl class="col-span-2 row-start-2 grid grid-cols-3 text-start text-sm tabular-nums md:col-span-1 md:col-start-2 md:row-start-1 md:text-center">
                        <div class="flex flex-wrap items-baseline gap-x-1.5 gap-y-0.5 md:block">
                            <dt class="text-[11px] text-slate-500 dark:text-neutral-400 md:sr-only">{{ t('categories.totalCards') }}</dt>
                            <dd
                                class="font-semibold"
                                :class="summary.total_count > 0 ? 'text-slate-900 dark:text-neutral-100' : 'text-slate-500 dark:text-neutral-400'"
                            >
                                {{ summary.total_count }}
                            </dd>
                        </div>
                        <div class="flex flex-wrap items-baseline gap-x-1.5 gap-y-0.5 md:block">
                            <dt class="text-[11px] text-slate-500 dark:text-neutral-400 md:sr-only">{{ t('categories.ready') }}</dt>
                            <dd
                                class="font-semibold"
                                :class="summary.due_count > 0 ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-500 dark:text-neutral-400'"
                            >
                                {{ summary.due_count }}
                            </dd>
                        </div>
                        <div class="flex flex-wrap items-baseline gap-x-1.5 gap-y-0.5 md:block">
                            <dt class="text-[11px] text-slate-500 dark:text-neutral-400 md:sr-only">{{ t('categories.waiting') }}</dt>
                            <dd
                                class="font-semibold"
                                :class="summary.locked_count > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-slate-500 dark:text-neutral-400'"
                            >
                                {{ summary.locked_count }}
                            </dd>
                        </div>
                    </dl>

                    <div class="flex items-center justify-end gap-2 md:col-start-3">
                        <RouterLink
                            v-if="summary.total_count > 0"
                            :to="{ name: 'step-cards', params: { id: page.category.id, step: summary.index } }"
                            class="grid h-11 w-11 shrink-0 place-items-center rounded-md border border-slate-200 text-primary-700 hover:border-primary-400 hover:bg-primary-50 dark:border-neutral-800 dark:text-primary-300 dark:hover:border-primary-700 dark:hover:bg-neutral-900"
                            :title="t('categories.viewStepCards')"
                            :aria-label="t('categories.viewStepCards')"
                        >
                            <EyeIcon class="h-4 w-4" aria-hidden="true" />
                        </RouterLink>

                        <RouterLink
                            v-if="summary.due_count > 0"
                            :to="{ name: 'study', params: { id: page.category.id, step: summary.index } }"
                            class="inline-flex h-11 shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-md bg-primary-600 px-3 text-xs font-semibold text-white hover:bg-primary-700 sm:text-sm"
                            :title="t('categories.startStudy')"
                            :aria-label="t('categories.startStudy')"
                        >
                            <PlayIcon class="h-4 w-4" aria-hidden="true" />
                            <span class="hidden min-[400px]:inline">{{ t('categories.startStudy') }}</span>
                        </RouterLink>
                    </div>
                </article>
            </section>
        </template>

        <StepEditorModal
            :open="modalOpen"
            :steps="page.access.steps"
            :summaries="page.summaries"
            @close="modalOpen = false"
            @save="saveSteps"
        />
    </section>
</template>
