# Vorlesen

Ein Addon für [Notes](https://notes.sep-7.de): Notizen mit Vorlese-Link werden mit der Sprachausgabe der Gemini API (Google AI Studio) vertont und sind unter `vorlesen/{token}.wav` abrufbar. Braucht Notes mit Addon-Schnittstelle 1.2 (Step 108). Eigenes Git-Repository; auf dem Server liegt es unter `addons/vorlesen`.

## Installieren

1. API-Schlüssel aus Google AI Studio in `/var/www/notes/.env` eintragen: `GEMINI_API_KEY=…` (optional `GEMINI_TTS_MODEL`, `GEMINI_TTS_VOICE`); braucht Notes ab Step 109
2. Addon holen (oder im Addon-Store installieren):

   ```bash
   sudo -u notes git clone https://github.com/SEP777/notes_addon_vorlesen /var/www/notes/addons/vorlesen
   ```

3. In Notes unter **System** aktualisieren, dann unter **System → Erweiterungen** einschalten und unter **Einstellungen → Erweiterungen** für das eigene Konto.

## Aufbau

- `src/RenderAudio.php` – Befehl `vorlesen:render`, läuft alle fünf Minuten über den Scheduler von Notes
- `src/Speech.php` – Text in Stücke (sehr lange Texte)
- `src/Voices.php`, `src/VoiceController.php`, `resources/js/pages/Index.vue`, `routes/web.php` – Einstellungen → Vorlesen: Sprecher wählen, Hörproben (Tabelle `vorlesen_settings`)
- `src/Gemini.php` – Sprachausgabe der Gemini API (`generateContent` mit Audio-Antwort)
- `src/Wav.php` – Stücke zu einer WAV-Datei zusammensetzen
- `tests/` – Pest-Tests, laufen in Notes mit `php artisan test`
