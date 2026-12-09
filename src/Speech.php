<?php

namespace Addons\Vorlesen;

/** Zerlegt Text in Stücke, die Gemini auf einmal spricht. */
class Speech
{
    public const MAX = 4000;

    /** Schutz für das kleine Gratis-Kontingent (Anfragen pro Tag): längere Texte werden nach so vielen Stücken abgeschnitten. */
    public const MAX_CHUNKS = 3;

    /** @return list<string> */
    public static function chunks(string $text, int $max = self::MAX): array
    {
        // Paragraphs share a piece while it fits (keeps the pauses), so a briefing is one call.
        $chunks = [];
        $current = '';
        foreach (preg_split('/\n\s*\n/u', $text) ?: [] as $paragraph) {
            $paragraph = trim((string) preg_replace('/\s+/u', ' ', $paragraph));
            $glue = "\n\n";
            foreach ($paragraph === '' ? [] : self::pieces($paragraph, $max) as $piece) {
                if ($current !== '' && mb_strlen($current.$glue.$piece) > $max) {
                    $chunks[] = $current;
                    $current = '';
                }
                $current = $current === '' ? $piece : $current.$glue.$piece;
                $glue = ' ';
            }
        }
        if ($current !== '') {
            $chunks[] = $current;
        }

        return array_slice($chunks, 0, self::MAX_CHUNKS);
    }

    /**
     * Sätze; zu lange Sätze an Wörtern, überlange Wörter hart geteilt.
     *
     * @return list<string>
     */
    private static function pieces(string $text, int $max): array
    {
        $out = [];
        foreach (preg_split('/(?<=[.!?…:;])\s+/u', $text) ?: [] as $sentence) {
            if (mb_strlen($sentence) <= $max) {
                $out[] = $sentence;

                continue;
            }
            foreach (preg_split('/\s+/u', $sentence) ?: [] as $word) {
                $last = count($out) - 1;
                if ($last >= 0 && ! preg_match('/[.!?…:;]$/u', $out[$last]) && mb_strlen($out[$last].' '.$word) <= $max) {
                    $out[$last] .= ' '.$word;
                } else {
                    array_push($out, ...mb_str_split($word, $max));
                }
            }
        }

        return $out;
    }
}
