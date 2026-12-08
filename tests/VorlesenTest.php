<?php

declare(strict_types=1);

use Addons\Vorlesen\Kartoffelbox;
use Addons\Vorlesen\Speech;
use Addons\Vorlesen\Wav;
use App\Models\Note;
use App\Models\User;
use App\Support\ReadAudio;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

// The addon's classes load with the addon.
beforeEach(fn () => useAddon('vorlesen'));

/** A tiny 16-bit mono WAV with the given samples. */
function vorlesenWav(string $pcm, int $rate = 24000): string
{
    $fmt = pack('vvVVvv', 1, 1, $rate, $rate * 2, 2, 16);

    return 'RIFF'.pack('V', 4 + 8 + 16 + 8 + strlen($pcm)).'WAVE'.'fmt '.pack('V', 16).$fmt.'data'.pack('V', strlen($pcm)).$pcm;
}

it('splits text into pieces of at most 300 characters at sentence ends', function () {
    $sentence = 'Na, auch mal wach? ';
    $chunks = Speech::chunks(str_repeat($sentence, 40)."\n\nNeuer Absatz.");

    expect($chunks)->not->toBeEmpty()
        ->and(max(array_map('mb_strlen', $chunks)))->toBeLessThanOrEqual(300)
        ->and(end($chunks))->toBe('Neuer Absatz.')
        ->and($chunks[0])->toEndWith('wach?');

    $long = Speech::chunks(str_repeat('Wort ', 200));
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

it('takes only files from the Space itself', function () {
    $ok = "event: complete\ndata: [{\"path\": \"/tmp/a.wav\", \"url\": \"".Kartoffelbox::SPACE."/gradio_api/file=/tmp/a.wav\"}]\n";
    expect(Kartoffelbox::fileUrl($ok))->toBe(Kartoffelbox::SPACE.'/gradio_api/file=/tmp/a.wav');

    expect(fn () => Kartoffelbox::fileUrl("event: complete\ndata: [{\"url\": \"http://169.254.169.254/x\"}]"))->toThrow(RuntimeException::class);
    expect(fn () => Kartoffelbox::fileUrl("event: error\ndata: \"GPU quota\""))->toThrow(RuntimeException::class);
});

it('speaks notes with a read link for users who switched it on', function () {
    Storage::fake('local');
    config(['services.huggingface.token' => 'hf_test']);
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
        Kartoffelbox::SPACE.'/gradio_api/call/generate_tts_audio' => Http::response(['event_id' => 'e1']),
        Kartoffelbox::SPACE.'/gradio_api/call/generate_tts_audio/e1' => Http::response("event: complete\ndata: [{\"url\": \"".Kartoffelbox::SPACE."/gradio_api/file=/tmp/a.wav\"}]\n"),
        Kartoffelbox::SPACE.'/gradio_api/file=/tmp/a.wav' => Http::response(vorlesenWav("\x01\x00")),
    ]);

    // Fresh text waits until it stands still.
    $this->artisan('vorlesen:render')->assertSuccessful();
    expect(ReadAudio::fresh($note))->toBeNull();

    $this->travel(3)->minutes();
    $this->artisan('vorlesen:render')->assertSuccessful();

    expect(ReadAudio::fresh($note))->not->toBeNull()
        ->and(ReadAudio::fresh($plain))->toBeNull()
        ->and(ReadAudio::fresh($foreign))->toBeNull();
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer hf_test')
        && ($request->data()['data'][0] ?? null) === 'Guten Morgen. Heute ist ein Termin.');
});

it('waits and tries again later when the Space fails', function () {
    Storage::fake('local');
    config(['services.huggingface.token' => 'hf_test']);
    $user = User::factory()->create();
    useAddon('vorlesen', $user);
    $note = Note::factory()->for($user)->create(['body' => '<p>Text</p>']);
    $note->timestamps = false;
    $note->forceFill(['read_token' => hash('sha256', 'x'), 'read_token_at' => now()])->saveQuietly();
    $note->timestamps = true;
    $this->travel(3)->minutes();

    Http::fake(['*' => Http::response('busy', 503)]);
    $this->artisan('vorlesen:render')->assertSuccessful();
    $this->artisan('vorlesen:render')->assertSuccessful();

    Http::assertSentCount(1);
    expect(ReadAudio::fresh($note))->toBeNull();
});
