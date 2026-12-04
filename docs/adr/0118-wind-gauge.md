# 0118 – Windrose für aktuelle Windmesswerte

## Entscheidung

Eine eigene Geräteinstanz `EChartsGaugeWind` mit dem Präfix `ECWI` bezieht
die aktuelle Windrichtung und optional die Windgeschwindigkeit über das
vorhandene Gateway. Die Richtung ist ein zyklischer Winkel: 0° liegt im
Norden, 90° im Osten. Der Zeiger weist in die Richtung, aus der der Wind
kommt. Messwerte außerhalb einer Umdrehung werden auf den Kreis abgebildet.
Die Geschwindigkeit ist ein separater nichtnegativer Messwert. Die Einheit
beschriftet ihren Originalwert. Eine fehlende Quelle bleibt von gemessener
Windstille unterscheidbar.

Die Windrose benötigt acht Himmelsrichtungen, einen geschlossenen
360°-Maßstab und eine unabhängige Animation der Windgeschwindigkeit. Sie
erhält deshalb einen eigenen Renderer und nutzt dieselbe lokal ausgelieferte
Gauge-Laufzeit wie die bestehenden Instrumente. Das Rotorblatt verwendet die
ECharts-Grafikkomponente mit einer wiederholten Drehung. Die Drehzahl dient
als qualitative Anzeige. Sie erzeugt keine Messwerte oder Symcon-Timer.

Kachel und IPSView nutzen dasselbe Datenmodell und denselben Renderer.
Beide Designer verwenden die vorhandenen Theme-, Farb- und Vorschaukonventionen.
Die Designoption `RotateCompass` belässt standardmäßig Norden oben. Aktiviert
dreht sie Skala und Beschriftungen entsprechend der gemeldeten Richtung unter
den oben fixierten Zeiger. Die Geschwindigkeit kann dabei null sein oder fehlen.
Für IPSView gilt die übliche Designvererbung mit eigenem `IPSViewRotateCompass`.
Die Formularvorschauen zeigen die Windrose als Standbild. Bei
deaktivierter Animation oder reduzierter Bewegung folgt die Windrose der
gemeldeten Richtung unmittelbar und der Geschwindigkeitsrotor ruht.

Die optionalen String-Properties `CompassSvg` und `IPSViewCompassSvg`
verwenden dieselbe Formularvererbung und Entwurfskopie wie die Farben.
Leere Werte ergeben die native Skala. Das gemeinsame SVG-Bildimportmodul
validiert eigene Windrosen mit einem eigenen statischen Profil für Text,
lokale Ausschnitte und einfache Schlagschatten. Für dieses Profil gelten
256 KiB, maximal 576 Elemente und 32 Verschachtelungsebenen ab der Wurzel.
Die Kupferstichvariante benötigt 556 Elemente. Der Canvas-Renderer und
beide SVG-Vorschauen zentrieren das Bild unter Zeiger und Nabe. Bei festem
Zeiger nutzt das Bild denselben interpolierten Richtungswinkel wie die Skala.

`CompassPreset` und `IPSViewCompassPreset` wählen je Designer zwischen
`auto` (bestehender Dateiupload oder native Skala), `standard` (native Skala)
und einer stabilen Motiv-ID aus dem mitgelieferten Katalog. Nur das gewählte
Motiv durchläuft denselben Import- und Renderpfad wie ein eigener Upload.
Ein Motivwechsel erhält den gespeicherten Upload. Neue Properties verwenden
`auto`, sodass vorhandene Instanzen ihre bisherige Darstellung behalten.

`RotorPosition` wählt `inside` (bisheriger Standard), `left` oder `right`
für den über `ShowRotor` eingeblendeten Rotor. Bei seitlicher Anordnung
steht der formatierte Originalwert unter dem Rotor. Bei zu schmaler Ausgabe
werden Rotor und Wert als Block unter die Windrose gesetzt. Bei fehlender
Geschwindigkeitsquelle fällt nur der Wert weg.

`RotorShape=leaf|three-blade|custom` ergänzt die Motivwahl für beide
Designer. `leaf` verwendet dieselbe native Darstellung und Animation wie
bisher. Die beiden SVG-Formen teilen das jeweilige Bild zwischen
Live-Vorschau, Kachel und IPSView. Der eigene Upload in `RotorSvg` verwendet
die bestehende Prüfung für passive SVG-Grafiken mit einem Limit von
12 KiB. Der vollständige Bildausschnitt passt in den Drehkreis und dreht
sich um die Mitte der `viewBox`. Eine gesetzte `RotorColor` ersetzt bei
eigenen SVGs die sichtbaren Farben unter Erhalt des Alphakanals.
`RotorColor=-1` erhält die Originalfarben des Uploads und zeigt die
mitgelieferten Motive in Mintgrün. Ein Upload wird ausgewertet, wenn der
Rotor sichtbar ist und die Form `custom` gewählt wurde. Die
Designvererbung und Kopierfunktion gelten auch für die neuen Felder.
Bei großen Windrosen betten die Designer-Vorschauen die geprüfte Geometrie
mit eigenen IDs direkt ein. So passen beide Vorschauen auch mit maximalen
SVG-Uploads für Rose und Rotor in den Symcon-Ausgabepuffer.

`TwoTonePointer` (Standard aus) ergänzt eine zweite Nadelhälfte gegenüber
der Zeigerspitze. `PointerColor` bleibt die Farbe des richtungsanzeigenden
Endes. `PointerTailColor` steuert die Farbe des Gegenendes. Der native Zeiger
dreht beide Hälften als einen Pfad. `PointerColorTransition` bietet die scharfe
Trennung an der Nabe (`hard`, Standard) und einen stufenlosen Verlauf von
Spitze zu Gegenende (`smooth`).
Im Modus mit drehender Rose bleibt die Nadel fixiert. Beide Optionen
folgen der Designvererbung und sind in den beiden SVG-Vorschauen verfügbar.

`PointerShape=flat|faceted` wird für Kachel und IPSView getrennt gespeichert.
`flat` ist der kompatible Standard und folgt `TwoTonePointer`. Die facettierte
Form hat zwei Enden mit jeweils heller und dunkler Fläche sowie einen
leichten Schatten. Beide Endfarben und die Art des Farbübergangs werden
weiterhin im jeweiligen Designer gewählt. SVG-Vorschau und nativer Zeiger
beziehen dasselbe lokal erzeugte SVG mit mittigem Drehpunkt. Sein
Bildrahmen enthält den Schatten. Zeigerbewegung und fixierte Spitze
verwenden denselben nativen Winkelpfad wie bei der flachen Form.

## Prüfnachweis für Rotorposition und Nadel

Am 04.12.2026 wurden die erzeugten Kachel- und IPSView-Seiten in lokal
verschachtelten Browserframes bei 490 × 260 und 155 × 260 Pixeln geprüft.
Canvas zeichnet die eingestellten Farben bei scharfer Trennung und
stufenlosem Verlauf. Beim Umschalten bleiben Position und Ausrichtung
der Zeigerspitze und des Gegenendes erhalten.
Je Ausgabe erreichten zwölf echte Mausradaktionen über Rose, Rotor und
Messwert den inneren Frame. Die umgebende Seite scrollte in beide Richtungen
bei stabiler Nadelstellung. Die Prüfung in der nativen Symcon-Kachel und
in der IPSView-App steht für diese Erweiterung noch aus.

Die facettierte Form wurde ebenfalls in beiden verschachtelten
Browserausgaben bei 490 × 260 und 155 × 260 Pixeln geprüft. Die
Bildprüfung bestätigt auf beiden Enden die Helligkeitsunterschiede
der Facetten und den transparenten Schatten. Der Zeigerdrehpunkt
lag in beiden Größen an der Nabe. Je Ausgabe scrollten zwölf echte
Mausradaktionen die umgebende Seite bei stabiler Nadelstellung.
Die native Prüfung dieser Form in Symcon und IPSView steht aus.

## Prüfnachweis für die Rotorformen

Am 04.12.2026 wurden der Dreiflügler in der Kachelausgabe und ein
eingefärbtes, rechteckiges Rotor-SVG in der IPSView-Ausgabe in lokal
verschachtelten Browserframes geprüft. Bei 490 × 260 Pixeln standen die
Rotoren rechts beziehungsweise links neben der Rose. Bei 155 × 260 Pixeln
standen sie jeweils unter der Rose. Der Geschwindigkeitswert blieb
darunter. Beide Bilder drehten sich um ihre Mitte. Die Rasterung des
SVG-Uploads bestätigte eingefärbte Flächen mit voller und halber Deckkraft
sowie vollständig transparente Bereiche.
Je Ausgabe erreichten zwölf echte Mausradaktionen über Rose, Rotor und
Messwert den inneren Frame. Die umgebende Seite scrollte in beide
Richtungen bei unveränderter Position der Rose und des Rotordrehpunkts.
Die native Prüfung der neuen Rotorformen in Symcon und IPSView steht aus.
