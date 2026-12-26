<script setup>
import { SpeakerWaveIcon } from '@heroicons/vue/24/outline';
import { t } from '../i18n';

defineProps({
    side: { type: Object, required: true },
});
</script>

<template>
    <div v-if="side.audios?.length" class="space-y-3">
        <div v-for="(audio, index) in side.audios" :key="audio + index" class="rounded-lg border border-slate-200 bg-white p-3 dark:border-neutral-800 dark:bg-neutral-950">
            <p class="mb-2 break-words text-sm font-semibold text-slate-700 dark:text-neutral-200" dir="auto">{{ side.audio_descriptions?.[index] || t('cards.audioNumber', { number: index + 1 }) }}</p>
            <audio class="w-full" controls :src="audio" preload="none" data-card-audio :aria-label="side.audio_descriptions?.[index] || t('cards.audioNumber', { number: index + 1 })" />
            <a :href="audio" target="_blank" rel="noreferrer" class="mt-2 inline-flex items-center gap-2 text-xs font-semibold text-primary-700 dark:text-primary-300">
                <SpeakerWaveIcon class="h-4 w-4" aria-hidden="true" />
                {{ t('common.audioFile') }}
            </a>
        </div>
    </div>
</template>
