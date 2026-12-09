<?php

namespace Addons\Vorlesen;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Spricht Text mit der Sprachausgabe der Gemini API (Google AI Studio). Ein
 * Aufruf nimmt das ganze Briefing; der Stil steht als Anweisung davor.
 */
class Gemini
{
    public const API = 'https://generativelanguage.googleapis.com/v1beta/models/';

    /** Überschreibbar per GEMINI_TTS_MODEL / GEMINI_TTS_VOICE in der .env. */
    public const MODEL = 'gemini-3.8-flash-tts';

    public const VOICE = 'Puck';

    /** Hörproben nur bis zu so vielen Anfragen am Tag – der Rest des Gratis-Kontingents bleibt fürs Briefing. */
    public const SAMPLE_BUDGET = 6;

    public const STYLE = 'Lies den folgenden deutschen Text vor wie ein gut gelaunter, leicht sarkastischer Kumpel am frühen Morgen: locker, lebendig, mit Witz und Wärme, natürliche Pausen, nicht übertrieben. Lies nur den Text, nicht diese Anweisung:';

    /** @return string WAV-Datei */
    public function speak(string $text, ?string $voice = null): string
    {
        $model = (string) (config('services.gemini.tts_model') ?: self::MODEL);
        if (! preg_match('/^[a-z0-9.\-]+$/', $model)) {
            throw new RuntimeException('GEMINI_TTS_MODEL ist ungültig.');
        }

        // Google counts the daily quota in Pacific time.
        Cache::add(self::usedKey(), 0, now()->addDays(2));
        Cache::increment(self::usedKey());

        $response = Http::withHeaders(['x-goog-api-key' => (string) config('services.gemini.key')])
            ->connectTimeout(15)->timeout(300)
            ->post(self::API.$model.':generateContent', [
                'contents' => [['parts' => [['text' => self::STYLE."\n\n".$text]]]],
                'generationConfig' => [
                    'responseModalities' => ['AUDIO'],
                    'speechConfig' => ['voiceConfig' => ['prebuiltVoiceConfig' => [
                        'voiceName' => $voice ?? (string) (config('services.gemini.tts_voice') ?: self::VOICE),
                    ]]],
                ],
            ]);
        if ($response->failed()) {
            // Google's message says why (quota, unknown model, bad key) – never the text.
            throw new RuntimeException("Gemini antwortet mit {$response->status()}: ".mb_substr((string) $response->json('error.message'), 0, 200));
        }

        $audio = $response->json('candidates.0.content.parts.0.inlineData');
        $pcm = is_array($audio) ? base64_decode((string) ($audio['data'] ?? ''), true) : false;
        if ($pcm === false || $pcm === '') {
            throw new RuntimeException('Gemini hat keine Audiodaten geliefert.');
        }
        // Newer models send a WAV file, older ones raw 16-bit mono PCM ("audio/L16;codec=pcm;rate=24000").
        if (str_starts_with($pcm, 'RIFF')) {
            return $pcm;
        }
        $rate = preg_match('/rate=(\d+)/', (string) ($audio['mimeType'] ?? ''), $m) ? (int) $m[1] : 24000;

        return self::wav($pcm, $rate);
    }

    /** Anfragen an Gemini heute (Tageskontingent). */
    public static function used(): int
    {
        return (int) Cache::get(self::usedKey(), 0);
    }

    private static function usedKey(): string
    {
        return 'vorlesen.gemini.'.now('America/Los_Angeles')->toDateString();
    }

    public static function wav(string $pcm, int $rate): string
    {
        return 'RIFF'.pack('V', 36 + strlen($pcm)).'WAVE'
            .'fmt '.pack('VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16)
            .'data'.pack('V', strlen($pcm)).$pcm;
    }
}
