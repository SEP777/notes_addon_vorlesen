<?php

namespace Addons\Vorlesen;

use RuntimeException;

/** Setzt WAV-Dateien gleichen Formats zu einer zusammen, mit kurzer Pause dazwischen. */
class Wav
{
    /** @param  list<string>  $files */
    public static function join(array $files, float $pause = 0.35): string
    {
        $format = null;
        $data = '';
        foreach ($files as $i => $file) {
            [$fmt, $pcm] = self::parse($file);
            if ($format === null) {
                $format = $fmt;
            } elseif ($fmt !== $format) {
                throw new RuntimeException('Die Audio-Stücke haben verschiedene Formate.');
            }
            if ($i > 0) {
                $data .= self::silence($format, $pause);
            }
            $data .= $pcm;
        }
        if ($format === null) {
            throw new RuntimeException('Keine Audio-Stücke.');
        }

        return 'RIFF'.pack('V', 4 + 8 + strlen($format) + 8 + strlen($data)).'WAVE'
            .'fmt '.pack('V', strlen($format)).$format
            .'data'.pack('V', strlen($data)).$data;
    }

    /** @return array{string, string} fmt-Block und Audiodaten */
    public static function parse(string $wav): array
    {
        if (strlen($wav) < 12 || ! str_starts_with($wav, 'RIFF') || substr($wav, 8, 4) !== 'WAVE') {
            throw new RuntimeException('Keine WAV-Datei.');
        }
        $fmt = null;
        for ($at = 12; $at + 8 <= strlen($wav);) {
            $id = substr($wav, $at, 4);
            $size = (int) unpack('V', substr($wav, $at + 4, 4))[1];
            if ($id === 'fmt ') {
                $fmt = substr($wav, $at + 8, $size);
            } elseif ($id === 'data' && $fmt !== null && strlen($fmt) >= 16) {
                // Streams sometimes leave the size open: then the rest is audio.
                return [$fmt, substr($wav, $at + 8, min($size, strlen($wav) - $at - 8))];
            }
            $at += 8 + $size + ($size % 2);
        }

        throw new RuntimeException('WAV-Datei ohne Audiodaten.');
    }

    private static function silence(string $fmt, float $seconds): string
    {
        $values = unpack('vformat/vchannels/Vrate/Vbytes/vblock/vbits', $fmt);
        $block = max(1, (int) $values['block']);
        $length = intdiv((int) round($values['bytes'] * $seconds), $block) * $block;

        // 8-bit PCM is unsigned: its silence is 0x80, everything else 0.
        return str_repeat($values['bits'] === 8 ? "\x80" : "\0", $length);
    }
}
