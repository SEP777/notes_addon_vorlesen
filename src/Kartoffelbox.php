<?php

namespace Addons\Vorlesen;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Spricht Text mit dem Hugging Face Space „SebastianBodza/Kartoffelbox“ über
 * dessen Gradio-API (`/generate_tts_audio`, höchstens 300 Zeichen je Aufruf).
 */
class Kartoffelbox
{
    public const SPACE = 'https://sebastianbodza-kartoffelbox.hf.space';

    public const ENDPOINT = 'generate_tts_audio';

    /** Standardwerte des Space: exaggeration, temperature, seed, cfg weight (fester Seed = gleiche Stimme in jedem Stück). */
    public const SETTINGS = [0.5, 0.6, 0, 0.3];

    /** @return string WAV-Datei */
    public function speak(string $text): string
    {
        $http = Http::withToken((string) config('services.huggingface.token'))->connectTimeout(15)->timeout(300);
        $call = self::SPACE.'/gradio_api/call/'.self::ENDPOINT;

        // Text, keine Referenzstimme, dann die Regler.
        $id = $http->post($call, ['data' => [$text, null, ...self::SETTINGS]])->throw()->json('event_id');
        if (! is_string($id) || $id === '') {
            throw new RuntimeException('Kartoffelbox hat keinen Auftrag angenommen.');
        }

        return $http->get(self::fileUrl($http->get($call.'/'.$id)->throw()->body()))->throw()->body();
    }

    /** Adresse der fertigen Audiodatei aus dem Ereignis-Strom (Server-Sent Events) der Gradio-API. */
    public static function fileUrl(string $stream): string
    {
        $event = null;
        foreach (preg_split('/\r?\n/', $stream) ?: [] as $line) {
            if (str_starts_with($line, 'event:')) {
                $event = trim(substr($line, 6));
            } elseif (str_starts_with($line, 'data:') && $event === 'error') {
                throw new RuntimeException('Kartoffelbox meldet einen Fehler: '.mb_substr(trim(substr($line, 5)), 0, 200));
            } elseif (str_starts_with($line, 'data:') && $event === 'complete') {
                $out = json_decode(trim(substr($line, 5)), true)[0] ?? null;
                $url = is_array($out) ? ($out['url'] ?? (isset($out['path']) ? self::SPACE.'/gradio_api/file='.$out['path'] : null)) : null;
                // Only files from the Space itself – never a host the answer names.
                if (is_string($url) && str_starts_with($url, self::SPACE.'/')) {
                    return $url;
                }
                throw new RuntimeException('Kartoffelbox hat keine Audiodatei geliefert.');
            }
        }

        throw new RuntimeException('Kartoffelbox hat nicht fertig gerechnet (Warteschlange oder Kontingent).');
    }
}
