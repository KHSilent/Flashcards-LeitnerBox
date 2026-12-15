<script setup>
import { computed, ref } from 'vue';
import { CalendarDaysIcon, ChartBarIcon, ChevronRightIcon, FolderIcon, InboxArrowDownIcon, LockClosedIcon } from '@heroicons/vue/24/outline';
import { isRtl, t } from '../i18n';

const summaryOpen = ref(false);

const props = defineProps({
    category: { type: Object, required: true },
    depth: { type: Number, required: true },
    collapsedIds: { type: Set, required: true },
});
const emit = defineEmits(['toggle']);
const expanded = computed(() => !props.collapsedIds.has(props.category.id));
const childrenId = computed(() => `category-children-${props.category.id}`);
</script>

<template>
    <div>
        <div
            class="relative flex items-center border-b border-slate-100 pe-4 dark:border-neutral-800"
            :style="{ paddingInlineStart: `${8 + depth * 24}px` }"
        >
            <button
                v-if="category.children.length"
                type="button"
                class="grid h-11 w-11 shrink-0 place-items-center rounded-md text-slate-500 hover:bg-slate-100 hover:text-primary-700 dark:text-neutral-400 dark:hover:bg-neutral-900 dark:hover:text-primary-300"
                :aria-expanded="expanded"
                :aria-controls="childrenId"
                :aria-label="t(expanded ? 'categories.collapse' : 'categories.expand', { name: category.name })"
                @click="emit('toggle', category.id)"
            >
                <ChevronRightIcon
                    class="h-4 w-4 transition-transform motion-reduce:transition-none"
                    :class="expanded ? 'rotate-90' : isRtl ? 'rotate-180' : ''"
                    aria-hidden="true"
                />
            </button>
            <span v-else class="w-11 shrink-0" aria-hidden="true" />

            <RouterLink
                v-if="category.access"
                :to="{ name: 'category', params: { id: category.id } }"
                class="grid min-h-16 min-w-0 flex-1 grid-cols-1 items-center gap-2 py-3 transition hover:bg-primary-50 dark:hover:bg-neutral-900 sm:grid-cols-[minmax(0,1fr)_auto] sm:gap-3"
            >
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-md bg-primary-100 text-primary-700 dark:bg-neutral-900 dark:text-primary-300">
                            <FolderIcon class="h-5 w-5" />
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-slate-900 dark:text-neutral-100">{{ category.name }}</p>
                            <p class="mt-0.5 text-xs text-slate-500 dark:text-neutral-400">{{ t('categories.directCards', { count: category.flashcards_count }) }}</p>
                        </div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-1.5" :class="isRtl ? 'justify-end' : 'justify-start'" dir="ltr">
                    <div
                        v-if="category.flashcards_count > 0"
                        class="group/progress inline-flex cursor-help items-center gap-1 rounded-md bg-primary-50 px-2 py-1 text-xs font-semibold tabular-nums text-primary-700 dark:bg-primary-950/40 dark:text-primary-300"
                        :aria-label="t('categories.progress', { percent: category.access.progress_percent })"
                        role="button"
                        tabindex="0"
                        @click.stop.prevent="summaryOpen = !summaryOpen"
                        @keydown.enter.stop.prevent="summaryOpen = !summaryOpen"
                        @keydown.space.stop.prevent="summaryOpen = !summaryOpen"
                    >
                        <ChartBarIcon class="h-4 w-4" aria-hidden="true" />
                        <span>{{ category.access.progress_percent }}%</span>
                        <div
                            class="pointer-events-none absolute inset-x-3 top-full z-30 mt-2 rounded-lg border border-slate-200 bg-white p-3 text-start shadow-xl transition group-hover/progress:visible group-hover/progress:translate-y-0 group-hover/progress:opacity-100 dark:border-neutral-700 dark:bg-neutral-950 sm:inset-x-auto sm:end-0 sm:w-56"
                            :dir="isRtl ? 'rtl' : 'ltr'"
                            :class="summaryOpen ? 'visible translate-y-0 opacity-100' : 'invisible translate-y-1 opacity-0'"
                        >
                            <p class="mb-2 text-xs font-bold text-slate-800 dark:text-neutral-100">{{ t('categories.stepStatus') }}</p>
                            <div class="space-y-1.5">
                                <div
                                    v-for="step in category.access.step_summary"
                                    :key="step.index"
                                    class="grid grid-cols-[1fr_auto] items-center gap-3 rounded-md bg-slate-50 px-2 py-1.5 text-[11px] dark:bg-neutral-900"
                                >
                                    <span class="font-semibold text-slate-700 dark:text-neutral-200">{{ t('common.step', { number: step.index }) }}</span>
                                    <span class="text-slate-500 dark:text-neutral-400">
                                        {{ t('common.cards', { count: step.total_count }) }}
                                        <template v-if="step.due_count > 0"> · {{ t('categories.due', { count: step.due_count }) }}</template>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <span
                        v-if="category.access.unintroduced_count > 0"
                        class="inline-flex items-center gap-1 rounded-md bg-amber-50 px-2 py-1 text-xs font-semibold tabular-nums text-amber-700 dark:bg-amber-950/40 dark:text-amber-300"
                        :title="t('categories.unintroducedTitle', { count: category.access.unintroduced_count })"
                        :aria-label="t('categories.unintroducedLabel', { count: category.access.unintroduced_count })"
                    >
                        <InboxArrowDownIcon class="h-4 w-4" aria-hidden="true" />
                        <span>{{ category.access.unintroduced_count }}</span>
                    </span>
                    <span
                        v-if="category.access.due_today_count > 0"
                        class="inline-flex items-center gap-1 rounded-md bg-emerald-50 px-2 py-1 text-xs font-semibold tabular-nums text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300"
                        :title="t('categories.dueTodayTitle', { count: category.access.due_today_count })"
                        :aria-label="t('categories.dueTodayLabel', { count: category.access.due_today_count })"
                    >
                        <CalendarDaysIcon class="h-4 w-4" aria-hidden="true" />
                        <span>{{ category.access.due_today_count }}</span>
                    </span>
                </div>
            </RouterLink>

            <div
                v-else
                class="grid min-h-16 min-w-0 flex-1 grid-cols-[minmax(0,1fr)_auto] items-center gap-3 py-3 text-slate-400"
            >
                <div class="flex items-center gap-2">
                    <span class="grid h-8 w-8 shrink-0 place-items-center rounded-md bg-slate-100 dark:bg-neutral-900">
                        <LockClosedIcon class="h-5 w-5" />
                    </span>
                    <p class="text-sm font-semibold">{{ category.name }}</p>
                </div>
                <span class="text-xs">{{ t('categories.noAccess') }}</span>
            </div>
        </div>

        <div v-if="category.children.length" v-show="expanded" :id="childrenId">
            <CategoryTreeNode
                v-for="child in category.children"
                :key="child.id"
                :category="child"
                :depth="depth + 1"
                :collapsed-ids="collapsedIds"
                @toggle="emit('toggle', $event)"
            />
        </div>
    </div>
</template>
