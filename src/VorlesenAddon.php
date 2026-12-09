<?php

namespace Addons\Vorlesen;

use App\Actions\Help\LoadHandbook;
use App\Addons\Addon;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Vertont Notizen mit Vorlese-Link: alle fünf Minuten prüft `vorlesen:render`,
 * ob ein Text neuer ist als seine Audiodatei, und lässt ihn von der
 * Sprachausgabe der Gemini API sprechen. Notes liefert die Datei unter `….wav` aus.
 */
class VorlesenAddon extends Addon
{
    public function boot(): void
    {
        $this->commands([RenderAudio::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('vorlesen:render')->everyFiveMinutes()->withoutOverlapping(60)->runInBackground();
        });

        $this->slot('settings', ['label' => 'Vorlesen', 'href' => '/vorlesen']);

        LoadHandbook::register('vorlesen', 'Vorlesen', 'Vorlese-Links als Audio mit einer KI-Stimme (Gemini)', $this->manifest->path.'/resources/handbook/vorlesen.md');
        $this->feature('Vorlesen', 'Notizen mit Vorlese-Link gibt es auch als Audio – mit einer ausdrucksstarken KI-Stimme.');
    }
}
