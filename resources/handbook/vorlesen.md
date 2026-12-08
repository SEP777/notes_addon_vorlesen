# Vorlesen

Das Addon **Vorlesen** macht aus Notizen mit **Vorlese-Link** (Notiz-Menü **… → Vorlese-Link …**) eine Audiodatei. Gesprochen wird mit **Kartoffelbox**, einer ausdrucksstarken deutschen KI-Stimme auf Hugging Face.

## So funktioniert es

- Schalte das Addon unter **Einstellungen → Erweiterungen** ein.
- Alle fünf Minuten prüft Notes, ob sich der Text einer Notiz mit Vorlese-Link geändert hat. Steht er seit zwei Minuten still, wird er vertont – Abschnitt für Abschnitt (je höchstens 300 Zeichen) und zu einer Datei zusammengesetzt.
- Die Audiodatei holst du über deinen Vorlese-Link mit **`.wav`** statt `.txt` am Ende, auch mit `?heute=1`.
- Solange es zum aktuellen Text noch keine Audiodatei gibt, antwortet die Adresse mit „nicht gefunden“. Dein Handy kann dann den Text über `.txt` vorlesen.
- Schlägt das Vertonen fehl (Hugging Face ausgelastet, Kontingent aufgebraucht), versucht Notes es nach 15 Minuten noch einmal.

## Handy (MacroDroid)

1. Aktion **HTTP-Anfrage** (GET) auf die `.wav`-Adresse mit `?heute=1`, Antwort als Datei speichern, z. B. `Download/briefing.wav`.
2. Aktion **Sound abspielen** bzw. **Mediendatei abspielen** mit dieser Datei.
3. Als Rückfall: Ist die Anfrage fehlgeschlagen (Antwortcode nicht 200), die `.txt`-Adresse holen und mit **Text ansagen** vorlesen.

## Gut zu wissen

- Für den Server braucht der Admin einen Hugging-Face-Token (Typ „Read“) in der `.env`: `HUGGINGFACE_TOKEN=hf_…`. Ohne Token passiert nichts.
- Der Text der Notiz geht dafür an Hugging Face. Vertont werden nur Notizen, für die du selbst einen Vorlese-Link erzeugt hast.
- Sehr lange Texte werden nach etwa 30 Abschnitten abgeschnitten, damit das kostenlose Kontingent reicht.
