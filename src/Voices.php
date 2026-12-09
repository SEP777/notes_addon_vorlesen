<?php

namespace Addons\Vorlesen;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Die Sprecher der Gemini-Sprachausgabe, die Wahl pro Konto und die gespeicherten Hörproben. */
class Voices
{
    /** Name => Beschreibung (Charakter laut Google). */
    public const ALL = [
        'Puck' => 'beschwingt', 'Zephyr' => 'hell', 'Charon' => 'sachlich', 'Kore' => 'bestimmt',
        'Fenrir' => 'aufgedreht', 'Leda' => 'jugendlich', 'Orus' => 'fest', 'Aoede' => 'luftig',
        'Callirrhoe' => 'entspannt', 'Autonoe' => 'strahlend', 'Enceladus' => 'hauchig', 'Iapetus' => 'klar',
        'Umbriel' => 'locker', 'Algieba' => 'sanft', 'Despina' => 'weich', 'Erinome' => 'deutlich',
        'Algenib' => 'rau', 'Rasalgethi' => 'informativ', 'Laomedeia' => 'fröhlich', 'Achernar' => 'leise',
        'Alnilam' => 'kräftig', 'Schedar' => 'ausgeglichen', 'Gacrux' => 'reif', 'Pulcherrima' => 'direkt',
        'Achird' => 'freundlich', 'Zubenelgenubi' => 'lässig', 'Vindemiatrix' => 'behutsam', 'Sadachbia' => 'lebhaft',
        'Sadaltager' => 'kundig', 'Sulafat' => 'warm',
    ];

    public const SAMPLE = 'Na, auch mal wach? Ich bin %s. So klinge ich, wenn ich dir morgens dein Briefing vorlese. Kaffee steht hoffentlich schon bereit.';

    /** Gewählter Sprecher, sonst GEMINI_TTS_VOICE, sonst Gemini::VOICE. */
    public static function for(?User $user): string
    {
        $chosen = $user ? DB::table('vorlesen_settings')->where('user_id', $user->id)->value('voice') : null;
        $voice = is_string($chosen) && isset(self::ALL[$chosen]) ? $chosen : config('services.gemini.tts_voice');

        return is_string($voice) && $voice !== '' ? $voice : Gemini::VOICE;
    }

    public static function samplePath(string $voice): string
    {
        return 'vorlesen/proben/'.$voice.'.wav';
    }

    public static function hasSample(string $voice): bool
    {
        return Storage::disk('local')->exists(self::samplePath($voice));
    }
}
