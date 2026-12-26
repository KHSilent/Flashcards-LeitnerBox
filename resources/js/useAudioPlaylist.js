import { onBeforeUnmount, onMounted, watch } from 'vue';

export function useAudioPlaylist(root, context, blocked = () => false) {
    let active = null;
    let removeListeners = () => {};
    let generation = 0;

    function stop() {
        generation += 1;
        removeListeners();
        active?.pause();
        active = null;
    }

    function playAll() {
        stop();
        const token = generation;
        const audios = Array.from(root.value?.querySelectorAll('audio[data-card-audio]') || []);
        audios.forEach((audio) => audio.pause());

        function play(index) {
            removeListeners();
            if (token !== generation || index >= audios.length) {
                active = null;
                return;
            }
            const audio = audios[index];
            active = audio;
            let advanced = false;
            const next = () => {
                if (advanced || token !== generation) return;
                advanced = true;
                play(index + 1);
            };
            audio.addEventListener('ended', next);
            audio.addEventListener('error', next);
            removeListeners = () => {
                audio.removeEventListener('ended', next);
                audio.removeEventListener('error', next);
            };
            audio.currentTime = 0;
            audio.play().catch(next);
        }

        play(0);
    }

    function shortcut(event) {
        if (event.key.toLowerCase() !== 'p' || event.defaultPrevented || event.repeat || event.ctrlKey || event.metaKey || event.altKey || blocked() || !root.value) return;
        const target = event.target;
        if (target?.closest?.('input, textarea, select, audio, video, [contenteditable="true"], [role="dialog"]') || document.querySelector('[data-card-dialog]')) return;
        event.preventDefault();
        playAll();
    }

    function manualPlay(event) {
        if (active && event.target !== active) stop();
    }

    watch(context, stop);
    watch(root, (element, previous) => {
        previous?.removeEventListener('play', manualPlay, true);
        element?.addEventListener('play', manualPlay, true);
    }, { flush: 'post' });
    onMounted(() => window.addEventListener('keydown', shortcut));
    onBeforeUnmount(() => {
        window.removeEventListener('keydown', shortcut);
        root.value?.removeEventListener('play', manualPlay, true);
        stop();
    });

    return { playAll, stop };
}
