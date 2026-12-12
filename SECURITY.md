# Security Policy

## Schwachstellen melden

Bitte sicherheitsrelevante Probleme nicht zuerst in einem öffentlichen Issue veröffentlichen. Verwende nach Möglichkeit eine private GitHub Security Advisory für dieses Repository oder kontaktiere den Repository-Inhaber direkt. Beschreibe die betroffene Version, die notwendigen Voraussetzungen, die Auswirkung und einen reproduzierbaren Testfall. Zugangsdaten, Unscharfschaltcodes und private Symcon-Adressen dürfen nicht mitgesendet werden.

## Sicherheitsgrenzen

OpenHomeAlarm verarbeitet Sensorzustände und Konfiguration grundsätzlich innerhalb
der jeweiligen Symcon-Installation. Eine externe Netzwerkverbindung baut das
Modul ausgehend ausschließlich auf, wenn die optionale direkte Pushover-Benachrichtigung
ausdrücklich konfiguriert und aktiviert wurde. Dabei werden Anwendungs-Token,
Benutzer- oder Gruppen-Key, optional der Gerätename sowie Titel und Text der
Alarmmeldung per HTTPS an `api.pushover.net` übertragen. Ohne aktivierte direkte
Pushover-Benachrichtigung findet keine modulinterne Kommunikation mit externen
Diensten statt. Weitere externe Wirkungen entstehen nur durch ausdrücklich
konfigurierte native Symcon-Aktionen oder durch autorisierte Bedienbefehle der
bereitgestellten Visualisierungen.

Die optionale externe Alarmereignis-Schnittstelle stellt einen eingehenden,
instanzbezogenen JSON-WebHook bereit. Sie ist standardmäßig deaktiviert und
kann ausschließlich einen bereits scharfen, für die jeweilige Quelle und den
aktiven Modus ausdrücklich freigegebenen Bereich in Alarm versetzen. Scharf-
und Unscharfschaltung, Konfigurationsänderungen, Eingangsverzögerungen und
24/7-Sonderrechte sind über diese Schnittstelle nicht erreichbar. Der WebHook
verlangt einen zufälligen 256-Bit-Zugangsschlüssel und `application/json`.
Quelle, Ereignis-ID, Ereignisart und ein enges Zeitfenster werden validiert;
verarbeitete Ereignis-IDs werden als Hash persistent gespeichert, damit eine
wiederholte Zustellung nach `ApplyChanges()` oder Neustart keine zweite
Alarmaktion ausführt. Ereignisse, die bei unscharfem Bereich oder in einem
nicht freigegebenen Modus eintreffen, werden ebenfalls als verbraucht
markiert und können später nicht nachzünden. Das Token wird nicht
protokolliert, nicht über die öffentliche Informationsabfrage ausgegeben und
nicht in der Konfigurationssicherung gespeichert. Es ist im geschützten
Instanzformular sichtbar und muss bei externer Nutzung ausschließlich über
HTTPS beziehungsweise Symcon Connect übertragen werden. Die lokale Funktion
`OHA_TriggerExternalAlarmEvent()` benötigt keinen WebHook-Schlüssel und ist
deshalb ausschließlich für bereits vertrauenswürdige Symcon-Module und
Skripte bestimmt; alle fachlichen Quellen- und Zustandsprüfungen bleiben auch
dort aktiv.

Der optionale Unscharfschaltcode wird als lokale Instanzeigenschaft gespeichert und im Konfigurationsformular verdeckt dargestellt. Er wird weder in Statusvariablen noch im Bedienzustand, Debug-Log oder Ereignisprotokoll ausgegeben. Der Zugriff auf die Symcon-Konfiguration, Sicherungen und JSON-RPC-Schnittstellen muss trotzdem angemessen geschützt werden. `OHA_Disarm()`, `OHA_DisarmWithSource()`, `OHA_DisarmPartition()` und `OHA_DisarmPartitions()` sind bewusst vertrauenswürdige Automationsschnittstellen ohne Code-Prüfung; benutzerseitige Oberflächen müssen `OHA_DisarmWithCode()` beziehungsweise die codegeschützte Kachelaktion verwenden. Bei `OHA_DisarmWithSource()` dient die Quelle ausschließlich der Protokollzuordnung und stellt keine Authentifizierung dar. Die aufrufende Automation muss die Berechtigung vorher selbst sicher prüfen. Auch `OHA_GrantPassage()`, `OHA_GrantPassagePartition()` und `OHA_GrantPassagePartitions()` sind ausschließlich für vertrauenswürdige Automationen vorgesehen: Die aufrufende Logik muss ein berechtigtes Öffnen sicher erkennen, bevor sie einen dafür ausdrücklich konfigurierten Sensor zeitlich begrenzt freigibt.

Der Signalgebertest ist eine Administratoraktion im Instanzformular. Er
verwendet ausschließlich die gespeicherte Kombination aus Signalgeberaktion
und gültiger Rücksetzung. Auch eine deaktivierte Zeile ohne Auslösekategorie
kann so einzeln getestet werden. Der Test ändert die Zuordnung für den
Alarmbetrieb nicht. Er erfordert eine vollständig unscharfe Anlage mit
zurückgesetzten Alarmausgängen und ausgeschaltetem Wartungsmodus.
Die Rücksetzaktion wird vor dem Teststart gespeichert und bei Fristablauf,
manuellem Stopp oder Wiederanlauf ausgeführt. Eine echte Alarmeskalation
beendet den Test vor dem Schalten ihrer Ausgänge und übernimmt anschließend
deren Steuerung.

Das optionale Durchgangsfrist-Skript wird vom Anwender im Instanzformular
ausgewählt. Es kann nach einem freigegebenen Durchgang nur für einen
geschlossenen Öffnungskontakt in weiterhin scharfen Bereichen gestartet
werden. Ein Skript, das ein Schloss steuert, prüft den Kontakt unmittelbar
vor dem Schlossbefehl erneut.

Die ausdrücklich mit `WithSource` benannten öffentlichen
Scharfschaltfunktionen akzeptieren eine selbst angegebene Quellenbezeichnung.
Die bisherigen Scharfschaltbefehle bleiben davon getrennt und behalten ihre
veröffentlichte Parameterzahl. Eine Quelle wird auf höchstens 80 Zeichen und
Steuerzeichen geprüft, ausschließlich zur Protokollzuordnung verwendet und
gewährt keine Berechtigung. Während einer Ausgangsverzögerung hält das Modul
die Quelle bereichsbezogen bis zum Abschluss oder Abbruch vor und entfernt sie
anschließend. Eine ungültige Quelle lehnt den Scharfschaltauftrag ab, bevor ein
Alarmbereich seinen Zustand ändert.

Die optionale IPSView-Oberfläche verwendet einen instanzbezogenen WebHook mit einem zufälligen, persistenten Zugriffstoken. Der WebHook akzeptiert ausschließlich eine feste Liste von Visualisierungsaktionen per POST und ist bei deaktivierter IPSView-Ausgabe nicht nutzbar. Das Token ist Bestandteil der WebContent-Seite und deshalb wie die IPSView-/Symcon-Verbindung selbst zu schützen. Der Unscharfschaltcode wird nur im POST-Body übertragen und nicht in URLs oder Statusvariablen geschrieben. Bei Zugriff außerhalb eines vertrauenswürdigen lokalen Netzes ist eine verschlüsselte HTTPS-/Symcon-Connect-Verbindung erforderlich.

Ein Kachel- oder IPSView-Client kann sich für die Ereigniszuordnung einen frei
gewählten Bediengerätenamen geben. Die dauerhafte Einstellung wird
ausschließlich lokal im jeweiligen Client gespeichert und bei Bedienaktionen
als selbst angegebene, nicht vertrauenswürdige Zusatzinformation übertragen.
Die Kachel verwendet dafür einen versionierten internen
HTML-SDK-Aktionsumschlag, IPSView einen zusätzlichen POST-Parameter des
bestehenden token-geschützten WebHooks. Während einer gestarteten
Ausgangsverzögerung hält das Modul den normalisierten Namen bereichsbezogen bis
zur abschließenden Scharfschaltung oder zum Abbruch vor und entfernt diese
temporäre Zuordnung anschließend. Das Ereignisprotokoll bewahrt die jeweils
protokollierte Angabe wie jeden anderen Ereignisbestandteil auf. Der Name ist
weder eine stabile technische Gerätekennung noch ein Authentifizierungs- oder
Berechtigungsmerkmal und darf Codeschutz, HTML-SDK-Aktionsweg oder
WebHook-Token niemals ersetzen. Ein fehlender oder ungültiger Name blockiert
keine Bedienaktion.

Das Ereignisprotokoll dient Bedienung und Diagnose. Es ist kein manipulationssicheres Audit-Log. Die Gesamtansicht darf gleichartige, gleichzeitig in mehreren Alarmbereichen entstandene Ereignisse ausschließlich für die Anzeige zusammenfassen; die persistente Historie und Exporte behalten die bereichsbezogenen Originaleinträge.

Eine Quittierung des Alarmgedächtnisses über den Hauptbereich `main` löscht die Speicher aller Alarmbereiche nur als gemeinsamen, vorab geprüften Vorgang. Alarmiert noch ein Bereich oder ist dort ein Alarmausgang aktiv, wird die Quittierung vollständig abgelehnt. Sie beendet weder einen Alarm noch schaltet sie einen Bereich unscharf. Die Quittierung eines ausdrücklich gewählten Zusatzbereichs bleibt auf dessen Alarmgedächtnis beschränkt.

## Funktionstests in der Verwaltungskonsole

Start, Stopp, Export und Simulation erfordern Administratorrechte.
Die Prüfung der Störungseingänge und die Simulation einer Sensorregel
zeigen Rohwerte ausschließlich im Instanzformular. Diese Prüfungen, die
Terminvorschau und die Konfigurationsprüfung verändern weder Eingänge
noch Alarmzustände oder Schalttermine. Der Konfigurationsbericht wird
bei jedem Abruf neu erstellt. Er enthält keine Rohwerte, Aktionsparameter
oder Zugangsdaten. Die Namen der Bereiche, Eingänge und Aktionen können
Rückschlüsse auf die Installation erlauben.

Die Eskalationssimulation berechnet einen separaten Zeitplan und erhält
keinen Zugriff auf die Aktionsausführung. Der Geh-Test beobachtet die
bestehenden Sensormeldungen. Die Alarmverarbeitung hat Vorrang. Eingänge
mit 24/7- oder alarmierender Störungszuordnung werden anhand ihrer Variablen-ID
bereichsübergreifend von der Prüfliste ausgeschlossen.

Nur der ausdrücklich bestätigte Push-Test und die wahlweise beim Start
bestätigten Geh-Test-Meldungen versenden Testnachrichten. Empfänger sind
alle Geräte der konfigurierten Kachelvisualisierung. Geh-Test-Meldungen
enthalten den Meldernamen. Der lokale Prüfbericht enthält Bereichs- und
Meldernamen sowie die Prüfzeiten. Der JSON-Export enthält weder Rohwerte
noch Zugangsdaten. Beim nächsten Test wird der letzte Bericht ersetzt.

## Einsatzgrenze

OpenHomeAlarm ist eine Automationslösung und keine zertifizierte Einbruch-, Brand- oder Gefahrenmeldeanlage. Für Personen- oder Sachschutz mit normativen, behördlichen oder versicherungsrechtlichen Anforderungen ist geeignete zertifizierte Sicherheitstechnik einzusetzen.
