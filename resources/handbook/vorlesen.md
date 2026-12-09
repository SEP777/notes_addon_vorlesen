# Vorlesen

Das Addon **Vorlesen** macht aus Notizen mit **Vorlese-Link** (Notiz-Menü **… → Vorlese-Link …**) eine Audiodatei. Gesprochen wird mit der Sprachausgabe von **Gemini** (Google): eine natürliche KI-Stimme, die locker und gut gelaunt vorliest.

## So funktioniert es

- Schalte das Addon unter **Einstellungen → Erweiterungen** ein.
- Alle fünf Minuten prüft Notes, ob sich der Text einer Notiz mit Vorlese-Link geändert hat. Steht er seit zwei Minuten still, wird er vertont – meist in einem Stück.
- Die Audiodatei holst du über deinen Vorlese-Link mit **`.wav`** statt `.txt` am Ende, auch mit `?heute=1`.
- Solange es zum aktuellen Text noch keine Audiodatei gibt, antwortet die Adresse mit „nicht gefunden“. Dein Handy kann dann den Text über `.txt` vorlesen.
- Schlägt das Vertonen fehl (Kontingent aufgebraucht, Dienst gestört), versucht Notes es nach 15 Minuten noch einmal.

## Sprecher wählen

Unter **Einstellungen → Vorlesen** suchst du dir aus rund 30 Sprechern aus, wer dir vorliest – jeder mit kurzer Beschreibung (z. B. *Puck – beschwingt*, *Sulafat – warm*). Antippen wählt ihn; deine Notizen mit Vorlese-Link werden danach beim nächsten Durchlauf mit der neuen Stimme neu vertont.

Mit **▶** hörst du eine kurze Probe. Jede Probe wird nur einmal erzeugt und dann gespeichert – danach kannst du sie beliebig oft hören. Neue Proben kosten Anfragen aus dem kleinen Tageskontingent; darum sind pro Tag nur wenige möglich, damit genug für dein Briefing übrig bleibt.

## Handy (MacroDroid)

1. Aktion **HTTP-Anfrage** (GET) auf die `.wav`-Adresse mit `?heute=1`, Antwortcode in eine Zahl-Variable, Antwort als Datei speichern, z. B. `Download/briefing.wav`.
2. **Wenn** der Antwortcode 200 ist: **Sound abspielen** mit dieser Datei.
3. **Sonst**: die `.txt`-Adresse in eine Text-Variable holen und mit **Text ansagen** vorlesen.

## Gut zu wissen

- Für den Server braucht der Admin einen kostenlosen API-Schlüssel aus Google AI Studio in der `.env`: `GEMINI_API_KEY=…`. Ohne Schlüssel passiert nichts. Optional: `GEMINI_TTS_MODEL` (Sprachmodell) und `GEMINI_TTS_VOICE` (Standard-Sprecher für alle, die selbst keinen gewählt haben; sonst „Puck“).
- Der Text der Notiz geht dafür an Google. Im kostenlosen Tarif darf Google ihn zur Verbesserung seiner Dienste nutzen. Vertont werden nur Notizen, für die du selbst einen Vorlese-Link erzeugt hast.
- Das Gratis-Kontingent erlaubt nur wenige Anfragen am Tag. Sehr lange Texte (über etwa 12.000 Zeichen) werden darum abgeschnitten.
