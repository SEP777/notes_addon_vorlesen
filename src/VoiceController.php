<?php

namespace Addons\Vorlesen;

use App\Models\Note;
use App\Support\ReadAudio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** Einstellungen → Vorlesen: Sprecher wählen und Probe hören. */
class VoiceController
{
    public function index(Request $request): Response
    {
        return Inertia::render('vorlesen::Index', [
            'voices' => collect(Voices::ALL)->map(fn (string $label, string $name) => [
                'name' => $name, 'label' => $label, 'sample' => Voices::hasSample($name),
            ])->values(),
            'current' => Voices::for($request->user()),
            'samplesLeft' => max(0, Gemini::SAMPLE_BUDGET - Gemini::used()),
            'hasKey' => (bool) config('services.gemini.key'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $voice = $request->validate(['voice' => ['required', 'string', Rule::in(array_keys(Voices::ALL))]])['voice'];
        $user = $request->user();
        DB::table('vorlesen_settings')->updateOrInsert(['user_id' => $user->id], ['voice' => $voice, 'updated_at' => now(), 'created_at' => now()]);

        // The next run speaks the own notes again with the new voice.
        Note::query()->where('user_id', $user->id)->whereNotNull('read_token')->get()->each(fn (Note $note) => ReadAudio::forget($note));

        return back();
    }

    public function sample(string $voice): BinaryFileResponse
    {
        abort_unless(isset(Voices::ALL[$voice]) && Voices::hasSample($voice), 404);

        return response()->file(Storage::disk('local')->path(Voices::samplePath($voice)), [
            'Content-Type' => 'audio/wav', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function makeSample(string $voice, Gemini $gemini): RedirectResponse
    {
        abort_unless(isset(Voices::ALL[$voice]), 404);
        if (! Voices::hasSample($voice)) {
            if (! config('services.gemini.key') || Gemini::used() >= Gemini::SAMPLE_BUDGET) {
                throw ValidationException::withMessages(['sample' => 'Für heute sind keine Hörproben mehr frei – das Kontingent bleibt für dein Briefing. Morgen geht es weiter.']);
            }
            try {
                Storage::disk('local')->put(Voices::samplePath($voice), $gemini->speak(sprintf(Voices::SAMPLE, $voice), $voice));
            } catch (Throwable $e) {
                report($e);
                throw ValidationException::withMessages(['sample' => 'Die Hörprobe hat nicht geklappt. Versuch es später noch einmal.']);
            }
        }

        return back();
    }
}
