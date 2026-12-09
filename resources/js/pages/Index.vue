<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Check, LoaderCircle, Play, Square } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';

type Voice = { name: string; label: string; sample: boolean };

const props = defineProps<{
    voices: Voice[];
    current: string;
    samplesLeft: number;
    hasKey: boolean;
}>();

const page = usePage();
const error = computed(() => page.props.errors?.sample as string | undefined);
const saving = ref<string | null>(null);
const loading = ref<string | null>(null);
const playing = ref<string | null>(null);
const audio = new Audio();
audio.addEventListener('ended', () => (playing.value = null));
onBeforeUnmount(() => audio.pause());

function choose(voice: string) {
    if (voice === props.current) {
        return;
    }
    saving.value = voice;
    router.patch(
        '/vorlesen/stimme',
        { voice },
        { preserveScroll: true, onFinish: () => (saving.value = null) },
    );
}

function play(voice: string) {
    audio.src = `/vorlesen/probe/${voice}.wav?v=${Date.now()}`;
    void audio.play();
    playing.value = voice;
}

function sample(voice: Voice) {
    if (playing.value === voice.name) {
        audio.pause();
        playing.value = null;

        return;
    }
    if (voice.sample) {
        play(voice.name);

        return;
    }
    loading.value = voice.name;
    router.post(
        `/vorlesen/probe/${voice.name}`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                if (props.voices.find((v) => v.name === voice.name)?.sample) {
                    play(voice.name);
                }
            },
            onFinish: () => (loading.value = null),
        },
    );
}
</script>

<template>
    <Head title="Vorlesen" />

    <div class="mx-auto grid w-full max-w-3xl gap-6 p-4">
        <Heading
            title="Vorlesen"
            description="Wähle, wer dir deine Notizen vorliest. Tippe auf ▶ für eine Hörprobe."
            help="vorlesen"
        />

        <p
            v-if="!hasKey"
            class="rounded-lg border border-amber-500/40 bg-amber-500/10 p-3 text-sm"
        >
            Auf dem Server fehlt noch der Gemini-Schlüssel. Ohne ihn wird nichts
            vertont.
        </p>

        <p class="text-sm text-muted-foreground">
            Neue Hörproben heute noch: {{ samplesLeft }}. Schon erzeugte Proben
            kannst du beliebig oft hören.
        </p>
        <InputError :message="error" />

        <ul class="divide-y rounded-xl border">
            <li
                v-for="voice in voices"
                :key="voice.name"
                class="flex items-center gap-2 px-2 py-1"
            >
                <button
                    type="button"
                    class="flex min-h-11 flex-1 items-center gap-3 rounded-lg px-2 text-left hover:bg-muted focus-visible:outline-2"
                    :aria-pressed="voice.name === current"
                    @click="choose(voice.name)"
                >
                    <span
                        class="flex size-5 shrink-0 items-center justify-center rounded-full border"
                        :class="
                            voice.name === current
                                ? 'border-amber-500 bg-amber-500 text-white'
                                : ''
                        "
                    >
                        <LoaderCircle
                            v-if="saving === voice.name"
                            class="size-3 animate-spin"
                        />
                        <Check
                            v-else-if="voice.name === current"
                            class="size-3"
                        />
                    </span>
                    <span class="font-medium">{{ voice.name }}</span>
                    <span class="text-sm text-muted-foreground">{{
                        voice.label
                    }}</span>
                </button>
                <Button
                    variant="ghost"
                    size="icon"
                    class="size-11"
                    :disabled="
                        loading !== null ||
                        (!voice.sample && (samplesLeft === 0 || !hasKey))
                    "
                    :aria-label="
                        playing === voice.name
                            ? `Probe von ${voice.name} stoppen`
                            : `Probe von ${voice.name} anhören`
                    "
                    @click="sample(voice)"
                >
                    <LoaderCircle
                        v-if="loading === voice.name"
                        class="size-4 animate-spin"
                    />
                    <Square v-else-if="playing === voice.name" class="size-4" />
                    <Play v-else class="size-4" />
                </Button>
            </li>
        </ul>
    </div>
</template>
