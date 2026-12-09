<?php

declare(strict_types=1);

use Addons\Vorlesen\Gemini;
use Addons\Vorlesen\RenderAudio;
use Addons\Vorlesen\Speech;
use Addons\Vorlesen\Voices;
use Addons\Vorlesen\Wav;
use App\Models\Note;
use App\Models\User;
use App\Support\ReadAudio;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

// The addon's classes load with the addon. Switching it on runs its migrations
// through Artisan first, so the command is added to that running Artisan here.
beforeEach(function () {
    useAddon('vorlesen');
    Artisan::registerCommand(app(RenderAudio::class));
});

/** A tiny 16-bit mono WAV with the given samples. */
function vorlesenWav(string $pcm, int $rate = 24000): string
{
    $fmt = pack('vvVVvv', 1, 1, $rate, $rate * 2, 2, 16);

    return 'RIFF'.pack('V', 4 + 8 + 16 + 8 + strlen($pcm)).'WAVE'.'fmt '.pack('V', 16).$fmt.'data'.pack('V', strlen($pcm)).$pcm;
}

it('splits text into pieces of at most 300 characters at sentence ends', function () {
    $sentence = 'Na, auch mal wach? ';
    $chunks = Speech::chunks(str_repeat($sentence, 20)."\n\nNeuer Absatz.", 300);

    expect($chunks)->not->toBeEmpty()
        ->and(max(array_map('mb_strlen', $chunks)))->toBeLessThanOrEqual(300)
        ->and(end($chunks))->toEndWith("wach?\n\nNeuer Absatz.")
        ->and($chunks[0])->toEndWith('wach?')
        ->and(Speech::chunks("Eins.\n\nZwei.\n\n\nDrei."))->toBe(["Eins.\n\nZwei.\n\nDrei."]);

    $long = Speech::chunks(str_repeat('Wort ', 200), 300);
    expect(max(array_map('mb_strlen', $long)))->toBeLessThanOrEqual(300)
        ->and(Speech::chunks("  \n\n "))->toBe([]);
});

it('joins WAV pieces with a short pause', function () {
    $wav = Wav::join([vorlesenWav("\x01\x00\x02\x00"), vorlesenWav("\x03\x00")], 0.001);
    [$fmt, $pcm] = Wav::parse($wav);

    // 0.001 s at 48000 bytes/s = 48 bytes of silence between the pieces.
    expect($pcm)->toBe("\x01\x00\x02\x00".str_repeat("\0", 48)."\x03\x00")
        ->and(unpack('V', substr($wav, 4, 4))[1])->toBe(strlen($wav) - 8);

    expect(fn () => Wav::join([vorlesenWav('ab'), vorlesenWav('ab', 16000)]))->toThrow(RuntimeException::class);
    expect(fn () => Wav::parse('kein wav'))->toThrow(RuntimeException::class);
});

it('wraps Gemini PCM into a WAV file', function () {
    [$fmt, $pcm] = Wav::parse(Gemini::wav("\x01\x00\x02\x00", 24000));

    expect($pcm)->toBe("\x01\x00\x02\x00")
        ->and(unpack('Vrate', substr($fmt, 4, 4))['rate'])->toBe(24000);
});

it('keeps a WAV file that Gemini sends as is', function () {
    Http::fake([Gemini::API.'*' => Http::response(['candidates' => [['content' => ['parts' => [['inlineData' => [
        'mimeType' => 'audio/wav', 'data' => base64_encode(Gemini::wav("\x05\x00", 16000)),
    ]]]]]]])]);

    expect((new Gemini)->speak('Hallo'))->toBe(Gemini::wav("\x05\x00", 16000));
});

it('speaks notes with a read link for users who switched it on', function () {
    Storage::fake('local');
    config(['services.gemini.key' => 'g_test']);
    $user = User::factory()->create();
    $other = User::factory()->create();
    useAddon('vorlesen', $user);

    $note = Note::factory()->for($user)->create(['body' => '<p>Guten Morgen. Heute ist ein Termin.</p>']);
    $plain = Note::factory()->for($user)->create(['body' => '<p>Ohne Link</p>']);
    $foreign = Note::factory()->for($other)->create(['body' => '<p>Fremd, Addon aus</p>']);
    foreach ([$note, $foreign] as $n) {
        $n->timestamps = false;
        $n->forceFill(['read_token' => hash('sha256', (string) $n->id), 'read_token_at' => now()])->saveQuietly();
        $n->timestamps = true;
    }

    Http::fake([
        Gemini::API.'*' => Http::response(['candidates' => [['content' => ['parts' => [['inlineData' => [
            'mimeType' => 'audio/L16;codec=pcm;rate=24000', 'data' => base64_encode("\x01\x00"),
        ]]]]]]]),
    ]);

    // Fresh text waits until it stands still.
    $this->artisan('vorlesen:render')->assertSuccessful();
    expect(ReadAudio::fresh($note))->toBeNull();

    $this->travel(3)->minutes();
    $this->artisan('vorlesen:render')->assertSuccessful();

    expect(ReadAudio::fresh($note))->not->toBeNull()
        ->and(ReadAudio::fresh($plain))->toBeNull()
        ->and(ReadAudio::fresh($foreign))->toBeNull();
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->hasHeader('x-goog-api-key', 'g_test')
        && str_ends_with((string) $request->url(), Gemini::MODEL.':generateContent')
        && str_ends_with($request->data()['contents'][0]['parts'][0]['text'], 'Guten Morgen. Heute ist ein Termin.')
        && $request->data()['generationConfig']['responseModalities'] === ['AUDIO']);
});

it('waits and tries again later when Gemini fails', function () {
    Storage::fake('local');
    config(['services.gemini.key' => 'g_test']);
    $user = User::factory()->create();
    useAddon('vorlesen', $user);
    $note = Note::factory()->for($user)->create(['body' => '<p>Text</p>']);
    $note->timestamps = false;
    $note->forceFill(['read_token' => hash('sha256', 'x'), 'read_token_at' => now()])->saveQuietly();
    $note->timestamps = true;
    $this->travel(3)->minutes();

    Http::fake(['*' => Http::response(['error' => ['message' => 'Quota exceeded']], 429)]);
    $this->artisan('vorlesen:render')->assertSuccessful();
    $this->artisan('vorlesen:render')->assertSuccessful();

    Http::assertSentCount(1);
    expect(ReadAudio::fresh($note))->toBeNull();
});

/** A Gemini answer with one PCM sample. */
function vorlesenGemini(): void
{
    Http::fake([Gemini::API.'*' => Http::response(['candidates' => [['content' => ['parts' => [['inlineData' => [
        'mimeType' => 'audio/L16;codec=pcm;rate=24000', 'data' => base64_encode("\x01\x00"),
    ]]]]]]])]);
}

it('lets users pick a voice, which the next rendering uses', function () {
    Storage::fake('local');
    config(['services.gemini.key' => 'g_test']);
    $user = User::factory()->create();
    $other = User::factory()->create();
    useAddon('vorlesen', $user);

    $this->actingAs($user)->get('/vorlesen')->assertInertia(fn ($page) => $page->component('vorlesen::Index', false)
        ->where('current', Gemini::VOICE)->has('voices', count(Voices::ALL)));
    $this->actingAs($other)->get('/vorlesen')->assertNotFound();

    $this->actingAs($user)->patch('/vorlesen/stimme', ['voice' => 'Nobody'])->assertSessionHasErrors('voice');

    $note = Note::factory()->for($user)->create(['body' => '<p>Guten Morgen.</p>']);
    $note->timestamps = false;
    $note->forceFill(['read_token' => hash('sha256', 'v'), 'read_token_at' => now()])->saveQuietly();
    $note->timestamps = true;
    ReadAudio::put($note, Gemini::wav("\x01\x00", 24000));
    $this->travel(3)->minutes();

    $this->actingAs($user)->patch('/vorlesen/stimme', ['voice' => 'Sulafat'])->assertRedirect();
    expect(Voices::for($user))->toBe('Sulafat')
        ->and(Voices::for($other))->toBe(Gemini::VOICE)
        ->and(ReadAudio::fresh($note))->toBeNull();

    vorlesenGemini();
    $this->artisan('vorlesen:render')->assertSuccessful();
    expect(ReadAudio::fresh($note))->not->toBeNull();
    Http::assertSent(fn ($request) => $request->data()['generationConfig']['speechConfig']['voiceConfig']['prebuiltVoiceConfig']['voiceName'] === 'Sulafat');
});

it('makes a sample once, keeps it and stops when the daily budget is used', function () {
    Storage::fake('local');
    config(['services.gemini.key' => 'g_test']);
    $user = User::factory()->create();
    useAddon('vorlesen', $user);
    vorlesenGemini();

    $this->actingAs($user)->get('/vorlesen/probe/Kore.wav')->assertNotFound();
    $this->actingAs($user)->post('/vorlesen/probe/Kore')->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($user)->post('/vorlesen/probe/Kore')->assertRedirect();
    Http::assertSentCount(1);
    $this->actingAs($user)->get('/vorlesen/probe/Kore.wav')->assertOk()->assertHeader('Content-Type', 'audio/wav');
    $this->actingAs($user)->post('/vorlesen/probe/Nobody')->assertNotFound();

    while (Gemini::used() < Gemini::SAMPLE_BUDGET) {
        (new Gemini)->speak('x');
    }
    $this->actingAs($user)->post('/vorlesen/probe/Puck')->assertSessionHasErrors('sample');
    expect(Voices::hasSample('Puck'))->toBeFalse();
});
