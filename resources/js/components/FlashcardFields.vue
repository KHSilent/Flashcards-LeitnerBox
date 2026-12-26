<script setup>
import { PlusIcon, TrashIcon } from '@heroicons/vue/24/outline';
import { blankSide, linesToArray, mediaUrl, typeOptions } from '../flashcardForm';
import { t } from '../i18n';

const props = defineProps({
    form: { type: Object, required: true },
});

function addSide() {
    const nextNumber = Math.max(0, ...props.form.sides.map((side) => Number(side.side_number) || 0)) + 1;
    props.form.sides.push(blankSide('', nextNumber));
}

function removeSide(index) {
    if (props.form.sides.length > 1) {
        props.form.sides.splice(index, 1);
    }
}

function setFiles(side, key, event) {
    const files = Array.from(event.target.files || []);
    side[key].push(...files);
    if (key === 'audio_files') {
        side.audio_file_descriptions.push(...files.map(() => ''));
    }
    event.target.value = '';
}

function removeMedia(side, key, index) {
    const values = linesToArray(side[key]);
    values.splice(index, 1);
    side[key] = values.join('\n');
}

function removeUpload(side, key, index) {
    side[key].splice(index, 1);
    if (key === 'audio_files') side.audio_file_descriptions.splice(index, 1);
}
</script>

<template>
    <div class="space-y-4">
        <div class="grid gap-3 md:grid-cols-[minmax(0,1fr)_13rem]">
            <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-700 dark:text-neutral-200">{{ t('common.title') }}</span>
                <input v-model="form.title" class="h-11 w-full rounded-md border border-slate-200 bg-white px-3 outline-none focus:border-primary-500 dark:border-neutral-700 dark:bg-black">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-700 dark:text-neutral-200">{{ t('common.type') }}</span>
                <select v-model="form.type" class="h-11 w-full rounded-md border border-slate-200 bg-white px-3 outline-none focus:border-primary-500 dark:border-neutral-700 dark:bg-black">
                    <option v-for="option in typeOptions" :key="option.value" :value="option.value">
                        {{ t(option.labelKey) }}
                    </option>
                </select>
            </label>
        </div>

        <section
            v-for="(side, index) in form.sides"
            :key="index"
            class="rounded-lg border border-slate-200 p-4 dark:border-neutral-800"
        >
            <div class="mb-3 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <h3 class="font-bold">{{ t('cards.side') }}</h3>
                    <input
                        v-model.number="side.side_number"
                        class="h-9 w-20 rounded-md border border-slate-200 bg-white px-3 text-left outline-none focus:border-primary-500 dark:border-neutral-700 dark:bg-black"
                        dir="ltr"
                        type="number"
                        min="1"
                        required
                    >
                </div>
                <button
                    class="h-9 rounded-md border border-rose-200 px-3 text-sm font-semibold text-rose-600 disabled:opacity-40 dark:border-rose-900 dark:text-rose-300"
                    type="button"
                    :disabled="form.sides.length <= 1"
                    @click="removeSide(index)"
                >
                    {{ t('cards.removeSide') }}
                </button>
            </div>

            <label class="mb-3 block">
                <span class="mb-1 block text-sm font-semibold text-slate-700 dark:text-neutral-200">{{ t('cards.text') }}</span>
                <textarea v-model="side.content" class="min-h-28 w-full rounded-md border border-slate-200 bg-white px-3 py-2 leading-7 outline-none focus:border-primary-500 dark:border-neutral-700 dark:bg-black" dir="auto" required />
            </label>

            <div class="grid gap-3 md:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-sm font-semibold text-slate-700 dark:text-neutral-200">{{ t('cards.imageLinks') }}</span>
                    <textarea v-model="side.images_text" class="min-h-20 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-left text-sm leading-6 outline-none focus:border-primary-500 dark:border-neutral-700 dark:bg-black" dir="ltr" />
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-semibold text-slate-700 dark:text-neutral-200">{{ t('cards.audioLinks') }}</span>
                    <textarea v-model="side.audios_text" class="min-h-20 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-left text-sm leading-6 outline-none focus:border-primary-500 dark:border-neutral-700 dark:bg-black" dir="ltr" />
                </label>
            </div>

            <div v-if="linesToArray(side.images_text).length" class="mt-3 grid gap-3 sm:grid-cols-2">
                <div v-for="(image, imageIndex) in linesToArray(side.images_text)" :key="imageIndex" class="min-w-0 rounded-md border border-slate-200 p-3 dark:border-neutral-700">
                    <img :src="side.image_urls?.[image] || mediaUrl(image)" :alt="t('cards.imageNumber', { number: imageIndex + 1 })" class="mb-2 h-28 w-full object-contain" loading="lazy">
                    <div class="flex items-center justify-between gap-2">
                        <span class="min-w-0 break-all text-xs text-slate-500 dark:text-neutral-400" dir="auto">{{ t('cards.imageNumber', { number: imageIndex + 1 }) }}</span>
                        <button class="grid h-10 w-10 shrink-0 place-items-center rounded-md border border-rose-200 text-rose-600 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950/40" type="button" :aria-label="t('cards.removeImage', { number: imageIndex + 1 })" @click="removeMedia(side, 'images_text', imageIndex)">
                            <TrashIcon class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>
                </div>
            </div>

            <div class="mt-3 grid gap-3 md:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-sm font-semibold text-slate-700 dark:text-neutral-200">{{ t('cards.imageFile') }}</span>
                    <input
                        class="block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm dark:border-neutral-700 dark:bg-black"
                        type="file"
                        accept="image/*"
                        multiple
                        @change="setFiles(side, 'image_files', $event)"
                    >
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-semibold text-slate-700 dark:text-neutral-200">{{ t('cards.voiceFile') }}</span>
                    <input
                        class="block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm dark:border-neutral-700 dark:bg-black"
                        type="file"
                        accept="audio/*"
                        multiple
                        @change="setFiles(side, 'audio_files', $event)"
                    >
                </label>
            </div>

            <div class="mt-3 space-y-3">
                <div v-for="(audio, audioIndex) in linesToArray(side.audios_text)" :key="audioIndex" class="min-w-0 rounded-md border border-slate-200 p-3 dark:border-neutral-700">
                    <div class="mb-2 flex items-start gap-2">
                        <label class="min-w-0 flex-1">
                            <span class="mb-1 block text-sm font-semibold text-slate-700 dark:text-neutral-200">{{ t('cards.audioDescription', { number: audioIndex + 1 }) }}</span>
                            <input v-model="side.audio_descriptions[audio]" :title="audio" class="h-11 w-full rounded-md border border-slate-200 bg-white px-3 outline-none focus:border-primary-500 dark:border-neutral-700 dark:bg-black" dir="auto" maxlength="1000">
                        </label>
                        <button class="mt-7 grid h-11 w-11 shrink-0 place-items-center rounded-md border border-rose-200 text-rose-600 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950/40" type="button" :aria-label="t('cards.removeAudio', { number: audioIndex + 1 })" @click="removeMedia(side, 'audios_text', audioIndex)">
                            <TrashIcon class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>
                    <audio class="w-full" controls :src="side.audio_urls?.[audio] || mediaUrl(audio)" preload="none" :aria-label="side.audio_descriptions[audio] || t('cards.audioNumber', { number: audioIndex + 1 })" />
                </div>
                <div v-for="(file, imageIndex) in side.image_files" :key="'image-' + imageIndex" class="flex min-w-0 items-center justify-between gap-3">
                    <span class="min-w-0 break-all text-xs text-slate-600 dark:text-neutral-300" dir="auto">{{ file.name }}</span>
                    <button class="grid h-10 w-10 shrink-0 place-items-center rounded-md border border-rose-200 text-rose-600 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950/40" type="button" :aria-label="t('cards.removeImage', { number: imageIndex + 1 })" @click="removeUpload(side, 'image_files', imageIndex)">
                        <TrashIcon class="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>
                <div v-for="(file, audioIndex) in side.audio_files" :key="'audio-' + audioIndex" class="flex min-w-0 items-end gap-2">
                    <label class="min-w-0 flex-1">
                        <span class="mb-1 block break-words text-sm font-semibold text-slate-700 dark:text-neutral-200">{{ t('cards.audioDescription', { number: linesToArray(side.audios_text).length + audioIndex + 1 }) }} · {{ file.name }}</span>
                        <input v-model="side.audio_file_descriptions[audioIndex]" class="h-11 w-full rounded-md border border-slate-200 bg-white px-3 outline-none focus:border-primary-500 dark:border-neutral-700 dark:bg-black" dir="auto" maxlength="1000">
                    </label>
                    <button class="grid h-11 w-11 shrink-0 place-items-center rounded-md border border-rose-200 text-rose-600 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-300 dark:hover:bg-rose-950/40" type="button" :aria-label="t('cards.removeAudio', { number: linesToArray(side.audios_text).length + audioIndex + 1 })" @click="removeUpload(side, 'audio_files', audioIndex)">
                        <TrashIcon class="h-4 w-4" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </section>

        <button
            class="inline-flex h-10 items-center gap-2 rounded-md border border-dashed border-primary-300 px-3 text-sm font-semibold text-primary-700 hover:bg-primary-50 dark:border-neutral-700 dark:text-primary-300 dark:hover:bg-neutral-900"
            type="button"
            @click="addSide"
        >
            <PlusIcon class="h-5 w-5" />
            {{ t('cards.addSide') }}
        </button>
    </div>
</template>
