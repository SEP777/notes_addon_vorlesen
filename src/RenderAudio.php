<?php

namespace Addons\Vorlesen;

use App\Addons\Addons;
use App\Models\Note;
use App\Support\ReadAudio;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Vertont jede Notiz mit Vorlese-Link, deren Text neuer ist als ihre Audiodatei. */
class RenderAudio extends Command
{
    protected $signature = 'vorlesen:render';

    protected $description = 'Vertont Notizen mit Vorlese-Link (Sprachausgabe der Gemini API).';

    /** Erst vertonen, wenn der Text so lange still steht (Claude oder Tippen ist fertig). */
    public const SETTLE_MINUTES = 2;

    /** Nach einem Fehler so lange warten, bevor derselbe Text noch einmal versucht wird. */
    public const RETRY_MINUTES = 15;

    public function handle(Addons $addons, Gemini $voice): int
    {
        if (! config('services.gemini.key')) {
            $this->warn('GEMINI_API_KEY fehlt in der .env – nichts zu tun.');

            return self::SUCCESS;
        }

        $notes = Note::query()->whereNotNull('read_token')
            ->where('updated_at', '<=', now()->subMinutes(self::SETTLE_MINUTES))
            ->with('user')->get();

        foreach ($notes as $note) {
            if ($note->user === null || ! $addons->enabledFor($note->user, 'vorlesen') || ReadAudio::fresh($note) !== null) {
                continue;
            }
            $chunks = Speech::chunks($note->body_text);
            $retry = 'vorlesen.failed.'.$note->id.'.'.$note->updated_at?->getTimestamp();
            if ($chunks === [] || Cache::has($retry)) {
                continue;
            }
            try {
                $speaker = Voices::for($note->user);
                $wav = Wav::join(array_map(fn (string $chunk) => $voice->speak($chunk, $speaker), $chunks));
                // Changed meanwhile: the next run speaks the new text.
                if ($note->fresh()?->updated_at?->eq($note->updated_at)) {
                    ReadAudio::put($note, $wav);
                }
                $this->info("Notiz {$note->id}: ".count($chunks).' Abschnitte vertont.');
            } catch (Throwable $e) {
                Cache::put($retry, true, now()->addMinutes(self::RETRY_MINUTES));
                // Never the note text in the log.
                Log::warning('vorlesen: Vertonung fehlgeschlagen', ['note' => $note->id, 'error' => $e->getMessage()]);
                $this->error("Notiz {$note->id}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
