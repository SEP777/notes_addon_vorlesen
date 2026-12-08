# Vorlesen

Ein Addon für [Notes](https://notes.sep-7.de): Notizen mit Vorlese-Link werden mit der Stimme [Kartoffelbox](https://huggingface.co/SebastianBodza/Kartoffelbox-v0.1) (Hugging Face Space) vertont und sind unter `vorlesen/{token}.wav` abrufbar. Braucht Notes mit Addon-Schnittstelle 1.2 (Step 108). Eigenes Git-Repository; auf dem Server liegt es unter `addons/vorlesen`.

## Installieren

1. Hugging-Face-Token (Typ „Read“) in `/var/www/notes/.env` eintragen: `HUGGINGFACE_TOKEN=hf_…`
2. Addon holen (privates Repository – mit Zugang zu GitHub):

   ```bash
   sudo -u notes git clone https://github.com/SEP777/notes_addon_vorlesen /var/www/notes/addons/vorlesen
   ```

3. In Notes unter **System** aktualisieren, dann unter **System → Erweiterungen** einschalten und unter **Einstellungen → Erweiterungen** für das eigene Konto.

## Aufbau

- `src/RenderAudio.php` – Befehl `vorlesen:render`, läuft alle fünf Minuten über den Scheduler von Notes
- `src/Speech.php` – Text in Stücke bis 300 Zeichen (Grenze des Space)
- `src/Kartoffelbox.php` – Gradio-API des Space (`/generate_tts_audio`)
- `src/Wav.php` – Stücke zu einer WAV-Datei zusammensetzen
- `tests/` – Pest-Tests, laufen in Notes mit `php artisan test`
