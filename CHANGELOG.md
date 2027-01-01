# Changelog

# Unveröffentlicht

## Korrigiert

- Aktive Schaltflächen behalten bei automatischer Textkontrastkorrektur den Rahmen in der Akzentfarbe.
- Eigene Namen der Statusvariablen bleiben beim Übernehmen von Änderungen
  erhalten. Bei einer Bereichsumbenennung folgen nur die Standardnamen.
- Nach dem Austausch eines gelöschten Sensors oder Störungseingangs nennt die
  Entwarnung den ursprünglichen Melder in jedem betroffenen Alarmbereich.
- Störungsbeginn und -ende erscheinen im zugehörigen Alarmbereich. Bei
  einem gemeinsam überwachten Sensor wird der Ausfall in jedem betroffenen
  Bereich protokolliert. Die Störungsaktion läuft weiterhin nur einmal.
- Gespeicherte Signalgeber lassen sich auch bei deaktivierter Eskalationszeile
  ohne Auslösekategorie testen. Fehlt eine passende Aktion oder Rücksetzung,
  zeigt der Dialog einen Korrekturhinweis. Die Zeile bleibt deaktiviert.
- Die Sensorzähler im Diagnosekopf von Kachel und IPSView sind auf Tablets
  platzsparend als Symbol mit Zahl dargestellt. Rot hebt ausgelöste Sensoren
  hervor. Grau kennzeichnet deaktivierte Sensoren.

- Sensoren und Störungseingänge verwenden im Editor durchgängig Rohwerte.
  Symcon-Beschriftungen erscheinen als Vorschau zum eingegebenen Wert.
  Intervalldarstellungen können den eingetragenen Wert dadurch nicht mehr
  durch einen anderen Zustand ersetzen.

- Das IPSView-Dashboard nutzt bei vorgegebener Größe die volle Höhe der
  HTML-Box. Damit bleiben auch die unteren Bereiche des Dashboards erreichbar.

- Die IPSView-WebContent-Ausgabe übernimmt beim Einbetten nicht mehr die
  umgebende Oberfläche, etwa das klassische WebFront. Beim Abschalten der
  IPSView-Ausgabe wird das erzeugte HTML entfernt. Die WebContent-Variable und
  ihre Verknüpfungen bleiben erhalten.

- Normale Sensoren werden bei einem laufenden 24/7-Alarm ohne Scharfmodus
  fehlerfrei verarbeitet. Sie aktualisieren die Scharfschaltbereitschaft,
  ohne den Alarm zu verlängern. Freigegebene 24/7-Sensoren können den Alarm
  weiterhin erneut auslösen. Das gilt für `main` und Zusatzbereiche.

- Das Quittieren des Alarmgedächtnisses über `main` löscht nach einer
  gemeinsamen Vorprüfung alle Bereichsgedächtnisse atomar. Solange noch ein
  Bereich alarmiert oder ein Alarmausgang aktiv ist, bleibt die vollständige
  Quittierung ohne Teiländerung abgelehnt; die gezielte Quittierung eines
  Zusatzbereichs bleibt davon unabhängig.

- Das sichtbare Systemprotokoll von `main` fasst gleichartige Ereignisse
  desselben Zeitpunkts, derselben Quelle und unterschiedlicher Bereiche zu
  einer Gesamtanlagenmeldung mit Bereichsanzahl zusammen. Bereichsansichten,
  öffentliche Rohhistorie und Exporte behalten weiterhin jeden einzelnen
  Bereichseintrag. Persistenz und sichtbare Listen wurden von 100
  beziehungsweise 20 auf jeweils höchstens 200 Ereignisse erweitert.

- Die sechs bestehenden `OHA_Arm*()`-Befehle behalten wieder exakt ihre
  veröffentlichte Parameterzahl, sodass vorhandene Symcon-Skripte nach dem
  Quellen-Update unverändert weiterlaufen. Da Symcon Standardwerte öffentlicher
  PHP-Methoden nicht als optionale Wrapper-Parameter übernimmt, stehen für die
  Protokollquelle jetzt getrennte, eindeutig benannte `*WithSource()`-Befehle
  bereit. Die Befehlsreferenz nennt alle im Wrapper tatsächlich erforderlichen
  Parameter ausdrücklich.

- Über die Mehrfachsuche angelegte Störungseingänge übernehmen jetzt wie
  Sensoren den Namen ihres direkten Parent-Objekts und bleiben dadurch bei
  gleichnamigen Variablen ohne sichtbare Objekt-ID unterscheidbar.

- Die Wiederherstellung einer laufenden Ein- oder Ausgangsverzögerung durch
  `ApplyChanges()` aktualisiert Restzeit und Timer, führt dabei aber keine
  zusätzliche sekündliche Countdown-Aktion aus. Die nächste Aktion erfolgt
  regulär mit dem folgenden Timer-Takt.

- Bei einer über Kachel oder IPSView gestarteten Ausgangsverzögerung bleibt das
  Bediengerät jetzt bis zur abschließenden Scharfschaltung oder zum Abbruch
  zugeordnet. Die bereichsbezogene Zuordnung übersteht `ApplyChanges()` und
  Neustarts, wird danach entfernt und kann nicht in spätere Ereignisse geraten.

## Neu

- Bei vollständiger Designübernahme aus dem Visu Toolkit hat die Akzentfarbe
  für Auswahl und Fokus Vorrang. Die automatische Textkorrektur für die Auswahl
  lässt sich je Ausgabe einschalten und ist zunächst deaktiviert.

- **Farben aus Visu Toolkit** übernimmt mit je einer Auswahl für Kachel
  und IPSView bis zu sieben Farben. Unscharfe und scharfe Bereiche nutzen
  die Rollen Neutral und Erfolg. Die Farbzuordnung zeigt die wirksamen Werte.
  Bestehende Verknüpfungen und gespeicherte eigene Farben bleiben erhalten.

- Unter **Ansicht** sind die Designer für Kachel und IPSView einheitlich gegliedert. Beide Farbkarten zeigen die Informationsmarkierung im Systemprotokoll.

- Die Symcon-Referenzsuche findet gespeicherte Eingänge, Aktions- und
  Rücksetzziele, das Durchgangsskript und die Push-Visualisierung auch bei
  deaktivierten Zeilen und im Wartungsmodus.
- Kachel und IPSView unterscheiden die Ereignisarten im Systemprotokoll durch
  Farben und Symbole. Die Quelle von Alarmen und Störungen steht in einer
  eigenen Zeile und bleibt auch bei langen Namen vollständig lesbar.
- Kachel und IPSView zeigen im Systemprotokoll den Scharfmodus an, zum
  Beispiel **Garage: Anlage scharfgeschaltet (Nacht)**. Das gilt auch für
  ältere Einträge mit gespeichertem Scharfmodus und für eigene Modusnamen.
- Störungseingänge lassen sich mit aktuellem Rohwert, Vorgabe und Ergebnis
  prüfen. Sensorregeln können mit einem Testwert simuliert werden.
- Die Vorschau der automatischen Scharfschaltung zeigt die nächsten zehn
  Termine mit Wochentag, Uhrzeit und Scharfmodus in Serverzeit.
- Die Konfigurationsprüfung liefert Fehler, Warnungen und Hinweise im
  Instanzformular sowie als JSON über `OHA_ExportConfigurationCheck()`.
- Unter **Funktionstests und Inbetriebnahme** lässt sich eine gekennzeichnete
  Testnachricht über Symcon an die gewählte Kachelvisualisierung senden.
- Der zeitlich begrenzte Sensor-Geh-Test zeigt Auslösung und Rückkehr in
  den Normalzustand pro Bereich mit Uhrzeit, optionalem Push und JSON-Export.
- Die Eskalationssimulation zeigt den Zeitplan, Rücksetzungen und Gründe
  für ausgelassene Aktionen, ohne etwas zu schalten oder zu versenden.
- Gespeicherte Signalgeber lassen sich einzeln im Instanzformular testen.
  Nach fünf Sekunden oder mit **Test stoppen** folgt die konfigurierte
  Rücksetzaktion. Die Rücksetzung wird beim Wiederanlauf berücksichtigt,
  und ein echter Alarm übernimmt den Ausgang.

- Unter **Spenden / Schenkung** öffnet das PayPal-Logo in jeder Instanzkonfiguration die PayPal.Me-Seite des Autors.
- Die Eingangs-Editoren bieten bekannte Rohwerte mit ihrer
  Symcon-Beschriftung zur Übernahme an. Das Rohwertfeld lässt sich frei
  bearbeiten. Ein vorhandener Wert wird erst durch eine bewusste Auswahl
  geändert.
- Die Systemdiagnose zeigt im Kopf zusätzlich die Zahl der ausgelösten und
  der deaktivierten Sensoren in der aktuellen Bereichsansicht. Im
  Systemprotokoll enthalten Zeitstempel jetzt auch Sekunden. Beides gilt für
  Kachel und IPSView.

- Für Durchgangsfreigaben kann ein Symcon-Skript ausgewählt werden, das
  einmalig zum ursprünglichen Fristende startet, wenn der Türkontakt
  geschlossen ist. Es erhält die Variablen-ID und den Namen des Kontakts.
  Beim Schließen der Tür wird die Überwachung sofort wieder aktiv.

- Unter **Wartungsmodus** können Symcon-Administratoren eine vollständig
  unscharfe OpenHomeAlarm-Instanz für Wartungsarbeiten pausieren. Die Pause
  bleibt bei Neustarts erhalten, gilt auch für 24/7-Sensoren und wird in
  Kachel und IPSView angezeigt. Beim Fortsetzen prüft OpenHomeAlarm die
  aktuellen Eingänge. Beide Wechsel erscheinen im Ereignisprotokoll.

- Die neuen Scharfschaltfunktionen `OHA_ArmWithSource()`,
  `OHA_ArmHomeWithSource()`, `OHA_ArmAwayWithSource()`,
  `OHA_ArmNightWithSource()`, `OHA_ArmPartitionWithSource()` und
  `OHA_ArmPartitionsWithSource()` protokollieren eine ausdrücklich angegebene
  Quellenbezeichnung. Die Zuordnung bleibt während einer Ausgangsverzögerung
  bereichsbezogen und neustartsicher erhalten und wird nach Scharfschaltung
  oder Abbruch entfernt.

- Jeder Kachel- oder IPSView-Client kann lokal und instanzbezogen mit einem
  lesbaren Bediengerätenamen versehen werden. Die Kachel stellt die Einstellung
  über ein Zahnrad neben der Aktualisierung bereit, IPSView über die
  beschriftete Schaltfläche im Sicherheitsstatus. Durch eine Bedienaktion und
  deren verzögerten Scharfschaltabschluss erzeugte Ereignisse weisen den Namen
  getrennt von der fachlichen Quelle aus. Der selbst angegebene Name ist keine
  Berechtigung und ändert das bestehende CSV-Exportschema nicht.

- Eine herstellerneutrale externe Alarmereignis-Schnittstelle nimmt bestätigte
  Ereignisse eigenständiger Überwachungssoftware wie Frigate oder Blue Iris
  entgegen. Quellen werden eindeutig einem Alarmbereich und erlaubten
  Scharfmodi zugeordnet; die Schnittstelle kann weder scharf-/unscharfschalten
  noch die Konfiguration ändern. Lokale Module nutzen
  `OHA_TriggerExternalAlarmEvent()`, externe Systeme einen eigenen
  token-geschützten JSON-WebHook. Ein getrennt versionierter Vertrag,
  Zeitfensterprüfung und persistente Ereignis-IDs verhindern inkompatible,
  verspätete oder doppelte Auslösungen über `ApplyChanges()` und Neustarts.

- Unter **Ansicht → Sichtbare Bedienelemente** lassen sich Systemprotokoll,
  Systemdiagnose, Auswahl der Alarmierungsart und automatische Überbrückung
  gemeinsam für Kachel und IPSView ausblenden. Ausgeblendete Schaltoptionen
  verwenden weiterhin ausschließlich die konfigurierte Bereichsvorgabe und
  aktivieren keine unsichtbare Überbrückung.

- Kachel und IPSView merken den zuletzt angezeigten Alarmbereich lokal und
  instanzbezogen auf dem jeweiligen Client. Unscharfschaltcodes und der
  Bedienzustand werden weiterhin nicht im Browser gespeichert.

- Die IPSView-HTML-Box lädt das eigentliche Dashboard jetzt über eine stabile,
  token-geschützte WebHook-Adresse. Dadurch bleibt die lokale Bereichsauswahl
  auch nach einem IPSView-Seitenwechsel oder einem Neustart der App erhalten.
  Die Hook-Adresse wird aus der tatsächlichen Symcon-HTTP-Herkunft ermittelt,
  damit die Ansicht auch aus isolierten WebContent-Dokumenten der nativen App
  und Verwaltungskonsole zuverlässig lädt; Auflösungsfehler werden sichtbar
  gemeldet statt als leere Fläche dargestellt. Die Dashboard-Dateien werden
  auch im synthetischen Symcon-WebHook-Kontext aus ihrem festen Modulpfad
  geladen, sodass der authentifizierte GET-Aufruf nicht leer bleibt. Die native
  IPSView-App öffnet das HTTP-Dashboard als oberstes Dokument statt in einem
  inneren Fremd-Frame. Dadurch bleibt der zuletzt angezeigte Alarmbereich auch
  dort nach einem Seitenwechsel erhalten.

- Das Systemprotokoll kennzeichnet vorhandene Quellen jetzt ausdrücklich mit
  **Quelle**. Bei `main` bleibt die vollständige Anlagenhistorie sichtbar;
  bei einem zusätzlichen Alarmbereich zeigt die Ansicht nur dessen Ereignisse.

- Kachel und IPSView zeigen laufende Ein- und Ausgangsverzögerungen zusätzlicher
  Alarmbereiche direkt im jeweiligen Bereichsbutton: Eine kompakte Restzeit
  wird von einem gelben Lauflicht umrahmt. Mehrere Bereichs-Countdowns bleiben
  gleichzeitig sichtbar; bei reduzierter Bewegung erscheint ein statischer
  Warnrahmen.

- Jeder zusätzlich konfigurierte Alarmbereich erhält vier eigene flache
  Statusvariablen für Modus, Zustand, verbleibende Verzögerung und
  Verzögerungsquelle. Die bisherigen Variablen werden eindeutig als Zustand
  der Gesamtanlage bezeichnet. Umbenennungen behalten Idents und Objekt-IDs;
  nach dem Entfernen eines Bereichs bleiben seine neutralisierten Variablen bis
  zu einer ausdrücklich bestätigten Bereinigung im Instanzformular erhalten.

- Kachel- und IPSView-Farbdesigner enthalten nun jeweils eine responsive,
  modulspezifische Beispielgrafik mit nummerierter Legende. Die Legenden
  verwenden die exakten lokalisierten Feldnamen, erklären die sichtbare
  Zuordnung im Alarm-Dashboard und kennzeichnen derzeit reservierte Farbrollen.

- Ein neues Zustandsdiagramm in Root- und Modul-Anleitung erklärt den Ablauf
  eines einzelnen Alarmbereichs von Unscharf über Ein-/Ausgangsverzögerung bis
  zum Alarm. Es zeigt zusätzlich kontrollierte Abbrüche, 24/7-Auslösungen,
  automatische Wiederbewaffnung, Sensorüberbrückungen, Durchgangsfreigaben und
  das vom Alarmzustand getrennte Alarmgedächtnis.

- Zwei dokumentierte Beispielskripte bilden Kameraerkennungen wahlweise als
  reine Push-Vorwarnung oder nach einer zweiten passenden Erkennung als
  bestätigten Boolean-Alarmsensor ab. Die Bestätigung kann mit beliebigen,
  gleichen oder unterschiedlichen Kameras innerhalb eines einstellbaren
  Zeitfensters erfolgen, ohne Kameralogik in das Alarmmodul zu verlagern.

- Bei aktiven Alarmbereichen warnt das Konfigurationsformular ausdrücklich vor Updates über Module Control oder den Symcon Module Store: Zuerst alle Bereiche unscharf schalten.

- Alte Sicherheits-Snapshots ohne `FullyDisarmedAction` werden gezielt um den deaktivierten Standard ergänzt. Die Konfigurationssperre für aktive Alarmbereiche bleibt unverändert. Updates über Module Control und Module Store dürfen ausschließlich bei vollständig unscharfer Anlage erfolgen.

- Gemeinsame Mausrad-, Scroll- und Frame-Unterstützung aus Symcon_ModuleHelper eingebunden; IPSView-Ereignisse mit umadressiertem Ziel werden zentral behandelt.

- Störungseingänge können jetzt wahlweise beim ausgewählten Störwert oder bei
  jeder Abweichung von einem festgelegten Normalwert auslösen. Bestehende
  Einträge behalten automatisch ihre bisherige exakte Auswertung. Variablenpfade
  erhalten im Editor mehr Platz; die Mehrfachsuche übernimmt die gemeinsame
  Regel und den Vergleichswert.
- Konfigurationssicherungen lassen sich im Instanzformular auswählen, bewusst
  bestätigen, vollständig validieren und wiederherstellen. Die vorhandenen
  Schutzregeln für scharfe Bereiche, inkompatible Daten und Rollback bleiben
  dabei unverändert wirksam.
- Die neue vertrauenswürdige Automationsfunktion
  `OHA_DisarmWithSource()` kann nach einer externen Berechtigungsprüfung die
  Gesamtanlage unscharf schalten und eine verständliche Quelle im
  Ereignisprotokoll hinterlegen.
- Die Debug-Ausgaben erklären Modulaufrufe, Sensorwerte, Statusänderungen, Aktionen und Schnittstellenkommunikation einheitlich auf Deutsch. Funktions- und Zeilenangaben, Vorgangskennungen sowie Start und Ende mit Ergebnis erleichtern die Nachverfolgung; Codes und Zugangsdaten bleiben geschützt.

- Die erweiterten IPSView-Farbeinstellungen blenden die ausschließlich für native Kalendersteuerungen vorgesehene Farbfamilie in OpenHomeAlarm aus.
- Der zentrale `IPSViewHTMLPageHelper` stellt nun auch in OpenHomeAlarm den Button zur manuellen IPSView-HTML-Neugenerierung bereit und verarbeitet gemeinsame IPSView-Formularaktionen.

Alle wesentlichen Änderungen an OpenHomeAlarm werden in diesem Dokument
festgehalten. Die Library-Version folgt dem Format `Hauptversion.Nebenstand`
aus `library.json`; der dazugehörige Git-Tag ergänzt für SemVer eine Patchstelle,
beispielsweise `v1.109.0`.

## Unreleased

- Lange Titel und Texte nativer Symcon-Push-Nachrichten werden jetzt
  UTF-8-sicher auf die von Symcon akzeptierten Byte-Grenzen gekürzt. Das
  mehrbyteige Auslassungszeichen kann dadurch die zulässigen 32 beziehungsweise
  256 Bytes nicht mehr überschreiten und den Versand abbrechen.
- Die Liste der Manipulations- und Störungseingänge zeigt Alarmbereiche jetzt
  wie die Sensorliste mit ihrem frei vergebenen Namen statt mit der technischen
  Bereichs-ID an. Gespeichert und von Skripten verwendet wird weiterhin die
  unveränderte eindeutige ID.
- Die Variablenauswahl nutzt beim Bearbeiten von Sensoren und Störungseingängen
  die verfügbare Dialogbreite, damit lange Objektpfade besser lesbar bleiben.
- Die Download-Schaltflächen für JSON und CSV des Ereignisprotokolls übergeben
  nun sämtliche Pflichtparameter an den von Symcon erzeugten Funktionswrapper.
  Dadurch funktionieren die Downloads auch in Installationen, die optionale
  PHP-Standardparameter in generierten Wrappern nicht übernehmen.

- Kachel und IPSView zeigen im Systemprotokoll jetzt die neuesten 20 statt nur
  6 Meldungen. Intern bleiben weiterhin bis zu 100 Ereignisse gespeichert und
  vollständig über JSON, CSV und die öffentliche API verfügbar. Die Downloads
  für Ereignishistorie, Diagnose und Konfigurationssicherung befinden sich nun
  gebündelt im Instanzformular statt in Kachel oder IPSView. Die Anleitung
  stellt außerdem klar, dass diese Downloads und der von der Backup-API
  zurückgegebene JSON-Text nicht automatisch als Moduldateien auf dem
  Symcon-Server abgelegt werden.

- Die Spalte **Bereiche** der Sensorliste wird unmittelbar nach dem Bestätigen
  des Sensor-Editors aus den gewählten Bereichs-Checkboxen aktualisiert. Sie
  zeigt nicht mehr bis zum nächsten **Änderungen übernehmen** den vorherigen
  beziehungsweise standardmäßigen Hauptbereich an.

- Neue Alarmbereichszeilen erhalten keine pauschale Bereichs-ID `area` mehr.
  Doppelt vergebene Bereichs-IDs werden weiterhin sicher abgewiesen; Status 201
  nennt jetzt die konkrete doppelte ID und den erforderlichen Korrekturschritt.
  Formular und Anleitung weisen ausdrücklich darauf hin, dass jede technische
  Bereichs-ID innerhalb der Instanz eindeutig sein muss.

- Eine ungültige doppelte Sensor- oder Störungszuordnung lässt die zyklische
  Bedienabfrage nicht mehr mit einer Exception abbrechen. Kachel und IPSView
  bleiben erreichbar, sperren sicherheitshalber alle Scharfschaltaktionen und
  nennen den konkreten Korrekturschritt als Blockiergrund und Diagnoseproblem.

- Die sichtbaren Bezeichnungen der Scharfmodi Zuhause, Abwesend und Nacht
  können für Kachel und IPSView gemeinsam geändert und einzelne Moduskarten
  ausgeblendet werden. Technische Modusnamen und öffentliche APIs bleiben
  unverändert kompatibel.

- Erfolgreich ausgeführte Alarm-Eskalationsaktionen sowie versandte Symcon- und
  Pushover-Alarmbenachrichtigungen erscheinen jetzt mit ihrem Namen im
  persistenten Systemprotokoll. Fehlgeschlagene Ausführungen werden nicht als
  Erfolg protokolliert.

- Deaktivierte Diagnoseeingänge verwenden in Kachel und IPSView nun die
  neutrale graue Inaktiv-Rolle statt einer grün wirkenden Oberfläche.

- Die mobile native Kachel berechnet die Höhe des mehrzeiligen
  Alarmbereichsrahmens aus den tatsächlich sichtbaren Teilbereichen. Dadurch
  überlagert die Legende der Mehrfachauswahl auch in der Symcon-App keine
  Bereichsbuttons mehr.

- Ungültige Konfigurationen werden nicht mehr pauschal als Sensor- oder
  Störungsfehler gemeldet. Eigene Statusmeldungen unterscheiden jetzt
  Alarmbereiche, Sensoren/Störungen, automatische Scharfschaltzeitpläne,
  Alarmaktionen und beschädigte Laufzeitdaten. Bei einer fehlerhaften
  Alarmaktion nennt die Statusmeldung jetzt zusätzlich den Namen der betroffenen
  Zeile, die widersprüchliche Einstellung und die konkreten Schritte zur
  Korrektur, etwa die beiden zulässigen Rücksetzarten eines Signalgebers.

- Die Alarmbereichsbuttons brechen in schmalen Kachel- und IPSView-Ansichten
  nun automatisch auf mehrere Zeilen um. Der Bereichsrahmen berücksichtigt
  dabei auch die eingeblendete Mehrfachauswahl vollständig. Die Schalter für
  Alarmierungsart und automatische Überbrückung bleiben platzsparend am
  rechten Rand ihrer jeweiligen Zeile ausgerichtet.

- Über die Mehrfachsuche hinzugefügte Sensoren erhalten automatisch den Namen
  **Variablenname (Parentname)**. Nach erfolgreicher Übernahme schließt das
  jeweilige Sensor- oder Störungssuchfenster unmittelbar; bei einem Fehler
  bleibt es zur Korrektur geöffnet. Die Übernahmeschaltfläche der
  Störungssuche steht nun konsistent in der Fußleiste neben **Abbrechen**.
  Der gewählte Auslöse- beziehungsweise Störwert ist außerdem bereits vor dem
  Speichern beim Bearbeiten einer neuen Sensor- oder Störungszeile verfügbar.

- Die Variablensuche verarbeitet jetzt auch sehr große Symcon-Objektbäume mit
  bis zu 100 Ebenen, 100.000 besuchten Objekten und 10.000 Treffern pro Lauf.
  Unter **Systemüberwachung** können mehrere Manipulations- und
  Störungseingänge gesucht und mit gemeinsamen Einstellungen angelegt werden.

- Doppelt verwendete Variablen-IDs in den Störungseingängen erzeugen beim
  Anwenden keinen PHP-Fatal-Error mehr. Die Instanz meldet stattdessen eine
  kontrolliert ungültige Konfiguration, sodass das sichtbare Duplikat entfernt
  werden kann.

- Funktional identische Sensorzeilen werden ebenfalls kontrolliert als
  ungültige Konfiguration gemeldet. Dieselbe Variable darf weiterhin mehrfach
  verwendet werden, wenn sich Alarmbereiche, Auswertung, Scharfmodi,
  Verzögerungen oder Sonderoptionen tatsächlich unterscheiden.

- In breiten Kachel- und IPSView-Darstellungen wird der zusätzliche
  Deaktivierungsbutton ausgeblendet, sobald das fest eingeblendete Codepad
  dessen Funktion übernimmt. In schmalen Ansichten bleibt der Button als
  Auslöser für das Popup-Codepad erhalten.

- Die Sensorliste verwendet kompaktere Spaltenbreiten und kurze, eindeutige
  Überschriften. Dadurch bleiben Bearbeiten und Löschen auf üblichen
  Bildschirmbreiten ohne horizontales Hin- und Herscrollen erreichbar.

- Die Konfiguration kann vorhandene Symcon-Variablen jetzt nach Name und Typ
  suchen, mehrere Treffer auswählen und mit gemeinsamen Sensor-, Bereichs-,
  Scharfmodus- und Sondereinstellungen als einzeln nachbearbeitbare Entwürfe
  in die Sensorliste übernehmen.

- Alarm-Eskalationsaktionen lassen sich zusätzlich zur Alarmierungsart gezielt
  den Auslösekategorien **Zuhause**, **Abwesend**, **Nacht** und **24/7**
  zuordnen. Bestehende Aktionen gelten weiterhin für alle Kategorien. Mehrere
  gleichzeitig aktive Alarmursachen werden paarweise ausgewertet und führen
  keine bereits ausgeführte Aktion ein zweites Mal aus.

- Unter **Unscharfschalten** kann jetzt eine optionale Aktion hinterlegt werden,
  die genau einmal nach dem erfolgreichen Übergang des letzten aktiven Bereichs
  zur vollständig unscharfen Anlage ausgeführt wird. Teilweises oder wiederholtes
  Unscharfschalten vervielfacht die Aktion nicht.

- Nach dem Löschen oder Deaktivieren eines noch zugeordneten Alarmbereichs zeigt
  der Sensor-Editor die verwaiste Zuordnung weiterhin als markierte Checkbox an.
  Sie kann dadurch direkt entfernt werden, ohne den Bereich erneut anzulegen.

- Konfigurierte Countdown-Aktionen laufen jetzt auch bei einzeln oder gemeinsam
  geschalteten Zusatzbereichen. Eine neue optionale Startaktion ermöglicht einen
  einmaligen Signalton oder Hinweis; gemeinsam gestartete Bereiche führen Start-,
  Sekunden- und Endaktionen jeweils nur einmal aus. Das Formular trennt
  diese drei Zeitpunkte jetzt eindeutig und zeigt den jeweiligen Hilfetext direkt
  vor der zugehörigen Aktionsliste.

- Native Kachelaktionen veröffentlichen nach ihrer vollständigen Verarbeitung
  immer noch einmal den aktuellen Bedienzustand. Dadurch erscheinen insbesondere
  abgelehnte Schaltversuche sofort im Systemprotokoll statt erst nach der
  nächsten Bedienaktion.

- Das Systemprotokoll zeigt unabhängig vom ausgewählten Alarmbereich die
  neuesten Ereignisse aller Bereiche und kennzeichnet auch den Hauptbereich
  mit seinem konfigurierten Namen. Systemweit ausgeführte Alarmaktionen und
  Benachrichtigungen werden nicht mehr fälschlich `main` zugeordnet;
  identische Namen von Eskalationsstufe und Aktion erscheinen nur einmal.

- Auf schmalen Kachel- und IPSView-Darstellungen stehen Diagnosezähler sowie
  JSON- und CSV-Export in einer eigenen umbrechenden Aktionszeile und werden
  nicht mehr am rechten Rand abgeschnitten.

- Kachel und IPSView berechnen den sichtbaren Countdown einer Eingangs- oder Ausgangsverzögerung nun
  zwischen den Backend-Aktualisierungen aus der veröffentlichten Frist. Das
  verhindert insbesondere in iOS-WebViews stockende Sekundenanzeigen, ohne die
  sicherheitsrelevante Zeitsteuerung aus dem Modul zu verlagern.

- Sind nur einzelne Alarmbereiche scharf, kann über den ausgewählten
  Hauptbereich jetzt mit einer einzigen Aktion und gegebenenfalls einer
  einzigen Code-Eingabe die gesamte Anlage deaktiviert werden. Die gezielte
  Deaktivierung eines einzelnen ausgewählten Bereichs bleibt erhalten.

- In der zusammengefassten Bereitschaftsanzeige des Hauptbereichs erscheint
  ein physischer Sensor nur noch einmal, auch wenn er mehreren ausgewählten
  Alarmbereichen zugeordnet ist. Die Sicherheitsprüfung jedes Bereichs bleibt
  davon unberührt.

- Die Systemdiagnose von Kachel und IPSView beschreibt ihren Problemzähler nun
  als „Keine Probleme“, „1 Problem“ oder „n Probleme“. Die bereichsbezogene
  Anzeige zählt ausgelöste Störungseingänge jetzt ebenso wie das zentrale
  Diagnosemodell.

- Die ausführliche Modulanleitung zeigt die zentralen Konfigurationsschritte,
  die Kachelbedienung und das Sicherheits-Ereignisprotokoll jetzt zusätzlich
  anhand geprüfter Screenshots aus einer Symcon-9-Testinstallation.

- Beim gemeinsamen Scharfschalten einer Teilmenge folgt die Detailanzeige nun
  einem beteiligten Bereich, sodass Ausgangsverzögerung und Countdown sichtbar
  bleiben. Auch eine einzelne Markierung wird zuverlässig an den tatsächlich
  gewählten statt an den zuvor angezeigten Bereich gesendet.

- Die Bereichsbuttons von Kachel und IPSView vereinen Detailauswahl und
  Mehrbereichs-Scharfschaltung platzsparend in einer Zeile, kennzeichnen beide
  Zustände jedoch getrennt durch Außenrahmen und Auswahlhaken. Alarmierungsart
  und optionale Sensorüberbrückung stehen auf breiten Ansichten nebeneinander.

- Kachel und IPSView zeigen bei einem bereits geschalteten Bereich wieder die
  tatsächliche Sensorbereitschaft statt pauschal „Nicht bereit“. Die nur zum
  Scharfschalten bestimmte Mehrbereichsauswahl wird währenddessen ausgeblendet.

- Kachel und IPSView brechen den Aufbau des Scharfmodus-Bereichs nach der
  Einführung der Mehrbereichsauswahl nicht mehr wegen eines ungültigen
  JavaScript-Hilfsfunktionsaufrufs ab.

- Mehrere frei gewählte Alarmbereiche können über die neue atomare API und die
  gemeinsame Kachel-/IPSView-Auswahl zusammen scharfgeschaltet werden. Ein
  Blocker oder eine ungültige Bereichs-ID verhindert den gesamten Auftrag;
  `main` bleibt die bewusste Auswahl der Gesamtanlage.

- Kachel und IPSView bieten beim Scharfschalten die einmalige automatische
  Überbrückung nur für Sensoren an, die dafür ausdrücklich freigegeben sind.
  Nicht verfügbare und 24/7-Sensoren sowie Störungen bleiben unverändert
  blockierend.

- Ein Sensor kann mit `OHA_GrantPassagePartitions()` atomar in mehreren
  gleichzeitig scharfen Bereichen für denselben Durchgang freigegeben werden.
  Die Anleitung beschreibt zusätzlich die eingeschränkte Verwendung eines
  Nuki-Verriegelungszustands, wenn kein separater Türkontakt vorhanden ist.

- Neben der Aktion für jeden positiven Countdown-Schritt kann eine getrennte
  Endaktion konfiguriert werden. Sie läuft nach regulärem Ende oder
  kontrolliertem Abbruch eines begonnenen Countdowns genau einmal und eignet
  sich zum ausdrücklichen Ausschalten von Ton, Licht oder Statusausgaben.

- Normale Sensoren können einzeln für eine vertrauenswürdige, zeitlich begrenzte
  Durchgangsfreigabe zugelassen werden. Die neuen PHP-Funktionen geben genau
  einen Öffnen-/Schließen-Zyklus frei, lassen den Bereich scharf und beenden
  eine passende Eingangsverzögerung. Andere und 24/7-Sensoren bleiben aktiv;
  eine bei Fristablauf noch offene Freigabe löst Alarm aus. Laufzeit und
  Restfrist sind neustartsicher im Bedienzustand der API-Version 3 enthalten.

- Gleichnamige Sensoren und Störungseingänge bleiben in Blockierungs-, Störungs-
  und Überbrückungslisten intern anhand ihrer Variablen-IDs getrennt. Sichtbar
  bleiben konfigurierte oder aktuelle Symcon-Namen ohne ID-Zusatz.

- Sensoren können weiterhin auf einen einzelnen Auslösewert oder neu auf jede
  Abweichung von einem festgelegten Normalwert reagieren. Dadurch lassen sich
  mehrwertige Zustandsvariablen etwa von Fenstergriffen, Türschlössern oder
  Wassermeldern ohne mehrfachen Sensoreintrag auswerten.

- Die Kachel- und IPSView-Oberfläche zeigen den Sicherheitsstatus zuerst. Die
  Bereichsauswahl erhält einen eigenen Rahmen; Scharfmodi-Überschrift,
  Alarmierungsart und Moduskarten stehen gemeinsam in einem zweiten Rahmen.
  Kacheln bemessen die Rasterzeilen nach Inhalt, damit sich die Rahmen nicht
  überlappen.

- 24/7-Sensoren lösen nun stets einen normalen Alarm aus, auch in still
  geschalteten Bereichen. Scharfmodus- und Verzögerungsfelder werden bei 24/7
  deaktiviert; vorhandene Werte dafür bleiben ohne Wirkung.

- Symcon-Push und Pushover können unabhängig voneinander nur bei normalen,
  nur bei stillen oder bei beiden Alarmierungsarten benachrichtigen. Bestehende
  Konfigurationen bleiben bei beiden Arten aktiv.

- Die Eskalationsmaske benennt die Alarmierungsarten eindeutig als **Nur normal**,
  **Nur still** und **Normal und still**. Bei Signalgebern wird die redundante
  Auswahl ausgeblendet und ihre Beschränkung auf normale Alarme erklärt;
  bestehende Einstellungen bleiben wirksam.

- Die Alarmierungsart wird in Kachel und IPSView über einen gestalteten Switch
  statt über ein im eingebetteten Browser unzuverlässiges Dropdown gewählt.

- Stiller Alarm je Bereich: konfigurierbare Vorgabe und einmalige Auswahl beim
  Scharfschalten per API, Kachel oder IPSView. Eskalationsaktionen können für
  normale, stille oder beide Alarmierungsarten ausgeführt werden; Signalgeber
  bleiben bei ausschließlich stillen Alarmbereichen aus.

### Fixed

- Die konfigurierte Entstörungsaktion wird bei mehreren gleichzeitigen
  Störungen erst ausgeführt, nachdem die letzte Störung behoben wurde. Einzelne
  Behebungen bleiben im Ereignisprotokoll sichtbar, lösen aber keine vorzeitige
  Entwarnung mehr aus.
- Das Ziel nativer Symcon-Push-Nachrichten wird als Kachel-Visualisierung direkt
  aus dem Instanzbaum gewählt, statt eine fehleranfällige numerische ID zu
  verlangen.
- Die Ausnahme für aktive Ausgangswegsensoren gilt nur noch beim Scharfmodus
  **Abwesend**. Bei **Zuhause** und **Nacht** werden dieselben Sensoren sofort als
  Blocker angezeigt und verhindern die Scharfschaltung.
- Das Konfigurationsformular bleibt bei einem fehlenden oder deaktivierten
  Hauptbereich `main` erreichbar, damit die ungültige Bereichskonfiguration
  direkt korrigiert werden kann.
- Drei gleichzeitig sichtbare Detailbereiche bleiben in Kachel und IPSView bis
  zum direkten Wechsel auf die einspaltige Mobilansicht gleich breit.
- Auf schmalen IPSView-Flächen scrollt die vollständige Seite statt einzelner
  Detaillisten, damit insbesondere die Systemdiagnose jederzeit wieder bis zu
  ihrem Kopfbereich zurückgescrollt werden kann.
- Verwaiste Sensor- oder Störungszuordnungen zu einem fehlenden bzw. deaktivierten
  Alarmbereich führen beim Anwenden oder Neustart nicht mehr zu einem PHP-Fatal.
  Die Instanz meldet stattdessen einen verständlichen Konfigurationsstatus, und
  betroffene Einträge bleiben im Editor sichtbar und korrigierbar. Erkennt ein
  späteres Modulupdate gleichzeitig eine solche Teilrücksetzung, stellt es die
  zuletzt erfolgreich angewendeten Sicherheitsdaten einschließlich Alarmbereichen
  und Eskalationsstufen wieder her; neu hinzugekommene Einstellungen bleiben erhalten.
- Der Zustand ausgeführter Signalgeber wird über die sichtbare Boolean-Variable
  `SignalGeneratorActive` geführt. Alarmierte Areas erhalten dadurch zuverlässig
  die separate Aktion **Signalgeber stoppen**, ohne andere Alarmaktionen zurückzusetzen.
- Das von der Symcon-Konsole gespeicherte flache Format der Eskalationsaktionen
  übernimmt `ResetMode`, `ResetAction` und `SignalGenerator` nun vollständig;
  zuvor ging insbesondere die Signalgeber-Markierung beim Einlesen verloren.
- Ausgangsweg-Bewegungsmelder dürfen am Ende der Ausgangsverzögerung noch ihren
  nachlaufenden Auslösewert melden, ohne die Scharfschaltung abzubrechen; Kontakte,
  normale, fehlende oder unlesbare Sensoren und blockierende Störungen bleiben strikt.

### Added

- Tiles and custom IPSView styles can inherit Visu Core status colors independently. Local overrides take priority.

- Direkter Pushover-Versand ohne zusätzliches Symcon-Modul mit optionalem
  Empfängergerät, Sound, Priorität und verzögerter Alarm-Eskalation. Notfall-
  Wiederholungen werden beim Ende des Alarmausgangs über den gespeicherten
  Pushover-Beleg beendet.
- Eskalationsaktionen unterstützen neben der automatischen Boolean-Umkehrung
  eine explizite native Rücksetzaktion für Rollläden, Dimmer, Szenen und andere
  mehrwertige Ziele.
- Sensoren können mehreren Alarmbereichen gleichzeitig zugeordnet werden;
  temporäre Überbrückungen bleiben dabei je Sensor und Bereich getrennt.
- Unabhängig bedienbare Alarmbereiche mit bereichsbezogenen Zuständen,
  Alarmgedächtnissen und Ausgängen.
- Benutzerbezogene Unscharfschaltcodes mit gemeinsamer, wiederanlaufsicherer
  Fehlversuchs- und Sperrzeitbehandlung.
- Wöchentliche automatische Scharfschaltung über die regulären
  Bereitschaftsprüfungen.
- Optionale Countdown-Aktion für Eingangs- und Ausgangsverzögerungen sowie
  zeitgesteuerte Alarm-Eskalationsstufen.
- JSON- und CSV-Export für Ereignishistorie und Systemdiagnose.
- Gemeinsame Diagnoseansicht für HTML-SDK-Kachel und IPSView mit Sensor-,
  Störungs- und Aktualitätsinformationen.
- Versionierter Export und validierte Wiederherstellung der vollständigen
  Modulkonfiguration.

### Changed

- Kachel und IPSView stellen Alarmbereiche, Diagnose und Exportfunktionen über
  denselben Bedienzustand bereit.
- Der zentrale `IPSViewStyleHelper` wurde bis Version 1.6.4 aktualisiert.
- Die IPSView-Konfiguration verwendet nun dieselbe gemeinsame Bearbeitungsmaske
  wie OpenCalendar, einschließlich optionaler gruppierter Überschreibungen für
  native IPSView-Farben.
- Das HTML-Dokument von Kachel und IPSView kennzeichnet die aktive
  Symcon-Sprache nun auch im standardkonformen `lang`-Attribut.

### Fixed

- Die native Auswahl einer eigenen Eskalations-Rücksetzaktion wird nur noch im
  entsprechenden Rücksetzmodus erzeugt und blockiert Boolean-Aktionen nicht
  mehr mit „Keine Aktion ausgewählt“.
- Bereits konfigurierte optionale Aktionen behalten ihren Wert in der
  dynamischen Konfigurationsmaske und blockieren dadurch keine unabhängigen
  Änderungen mehr mit „Keine Aktion ausgewählt“.

### Security

- Konfigurationssicherungen sind ausdrücklich als vertraulich gekennzeichnet,
  weil sie Unscharfschaltcodes, Pushover-Zugangsdaten und IPSView-Zugriffstoken
  enthalten können.
- Wiederherstellungen sind nur bei vollständig unscharfer Anlage zulässig und
  weisen fremde, unbekannte oder typwidrige Sicherungsdaten ab.

### Verified

- Die automatisierten Tests und die praktische Einzelprüfung der neuen
  Funktionen wurden während der Entwicklung bestanden.
- Export, Wiederherstellung, Ablehnung einer fremden Modul-ID und unveränderte
  Rückkehr zur Ausgangskonfiguration wurden auf der Symcon-Testinstanz geprüft.
- Die vollständige Release-Abnahme des exakten Kandidaten-Commits steht noch aus.

## 1.122 – 2026-08-24

### Changed

- Der Alarmkern wurde in klar getrennte, unabhängig testbare Komponenten für
  Zustandsübergänge, wiederanlaufsichere Timer, Sensorüberwachung,
  Störungsauswertung und Aktionsausführung aufgeteilt.
- Bedien-API und Visualisierungskommandos werden nun über eigene Adapter
  aufbereitet und validiert, während die öffentliche `OHA_*`-API vollständig
  kompatibel bleibt.
- Der zentrale `IPSViewStyleHelper` wurde auf Version 1.4.2 aktualisiert.

### Verified

- Alle extrahierten Komponenten, die vollständige Repository-Testsuite sowie
  PHP-, JSON- und Release-Reproduzierbarkeitsprüfungen sind bestanden.
- Auf dem Symcon-Testsystem wurden `ApplyChanges()`, Control API, IPSView sowie
  ein vollständiger Scharf-/Unscharf-Zyklus erfolgreich geprüft.
- Alle 33 öffentlichen Modulmethoden des vorherigen Releases bleiben erhalten.

## 1.109 – 2026-08-24

### Added

- Scharfmodi Zuhause, Abwesend und Nacht mit wiederanlaufsicheren Ein- und
  Ausgangsverzögerungen.
- Modusabhängige, verzögerte, 24/7- und Ausgangswegsensoren für Boolean-,
  Integer-, Float- und Stringvariablen.
- Temporäre Sensor-Bypässe, technische Störungen und Manipulationskontakte.
- Alarmaktionen, Alarmdauer, Alarmgedächtnis und persistente Ereignishistorie.
- Optionaler Unscharfschaltcode mit Fehlversuchszähler und Sperrzeit.
- Versionierte öffentliche `OHA_*`-API, responsive HTML-SDK-Kachel und
  token-geschützte IPSView-WebContent-Oberfläche.
- Deutsche und englische Modultexte.

### Fixed

- Fehlende oder gelöschte Sensor- und Störungsvariablen werden sichtbar und
  sicherheitsgerichtet behandelt, ohne ungültige Symcon-Metadatenzugriffe.
- Zustände, Fristen, Sperrzeit und Alarmausgang werden nach `ApplyChanges()`
  und einem Symcon-Neustart korrekt wiederhergestellt.

### Verified

- Alle automatisierten Repository-Prüfungen sind lokal bestanden.
- Die reale Symcon-9.1-Abnahme ist mit 49 von 49 Pflichtfällen bestanden.
- Desktop- und Mobilbedienung, IPSView, Update von Baseline 1.102 sowie
  Sicherungswiederherstellung wurden praktisch geprüft.

### Security

- OpenHomeAlarm ist eine Automationslösung und keine zertifizierte Einbruch-,
  Brand- oder Gefahrenmeldeanlage. Die verbindlichen Einsatzgrenzen stehen in
  [SECURITY.md](SECURITY.md).

### License

- OpenHomeAlarm steht unter der PolyForm Noncommercial License 1.0.0 mit dem
  Required Notice `Copyright 2026 Burkhard Kneiseler. OpenHomeAlarm.`
