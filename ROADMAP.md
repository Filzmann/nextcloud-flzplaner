# Roadmap – FlzPlaner

Diese Datei enthält ausschließlich offene Arbeit, zurückgestellte Vorhaben
und Freigabegates. Der aktuelle Funktionsumfang steht in `README.md`,
erledigte Änderungen in `CHANGELOG.md` und geltende Architektur in
`docs/architecture.md`.

## Aktueller Fokus

- Den umgesetzten temporären Admin-Vollzugriff einschließlich DPO-/zuständiger
  EB-Steuerung, Rollenmatrix, CSRF und Tastaturbedienung in DDEV und auf
  Staging abnehmen.
- Produktive Rechte- und Datenschutzprüfung der Wunschdienstplanung.
- Monatsplan, variable Schichten, EB-Koordination und Standalone-Betrieb auf
  einem realitätsnahen Staging fachlich erneut abnehmen. Dabei die seit
  `0.4.0-rc.1` automatisiert belegten früheren Abweichungen zu Planstatus,
  optionalen Hinweisen, direkter Fremdänderung, Navigation, Scrollen,
  Bemerkungen, Mitarbeiterauswahl und exklusiver Desktop-/Mobilprojektion am
  aktuell bereitgestellten Stand bestätigen.
- Die mobile Tagesliste für Assistenz und EB in realen Smartphone-Browsern
  mit langen Beschriftungen, Tastatur/Fokus, 200-Prozent-Zoom, Touchzielen
  und vertikalem Scrollen abnehmen.

## Geplante Erweiterungen

- Persönliche Monatsansicht „Alle meine Einsätze“ mit PDF-Export und optionaler Verbindung zu gängigen Kalendern.
- Benachrichtigungen für relevante Planungs- und Statusänderungen.
- Teambezogene Konfigurierbarkeit nur dort erweitern, wo konkrete Teams unterschiedliche Regeln benötigen.

## Vor der Umsetzung zu klären

- Exportformate, Zielsysteme und Datenschutzumfang.
- Benachrichtigungskanäle, Empfänger*innen und auslösende Ereignisse.

## Bewusst zurückgestellt – niedrigste Priorität

### FLZP-L10N – app-lokaler Umsetzungsschnitt

Status seit 17. September 2026: Die Umsetzung beginnt erst nach allen höher
priorisierten Roadmap-Aufgaben und einer erneuten ausdrücklichen Freigabe des
Root-Vorhabens `ZM-06`. Neue Funktionen und Codeänderungen berücksichtigen
die spätere Lokalisierbarkeit an den jeweils berührten Stellen, lösen aber
keine flächige Umstellung oder Übersetzungsimplementierung aus.

Bei der späteren Umsetzung werden sichtbare Texte sowie Monats- und
Wochentagsnamen auf Nextcloud-l10n umgestellt. ISO-Daten, Monatsnummern,
Schichtzeiten, Statuswerte, Teamcodes und API-Schlüssel bleiben
sprachneutral; Deutsch, eine weitere Locale, Fallback, Plural, Platzhalter
und Escaping werden app-lokal getestet.

## Marktanalyse 2026-12-06 (Quelle: Parent docs/market-analysis/, siehe roadmap-empfehlungen.md, produkte/flzplaner.md, review-2026-12-06.md)

### MKT-PLAN-01 – Store-RC weiterentwickeln, Positionierung ausschließlich als Suite-Teil

Den Store-RC weiterentwickeln und flzplaner ausschließlich als Suite-Teil positionieren — Mehrwert durch Konflikt-Events mit flzcalendar und Urlaubs-Hinweise von flzurlaub —, nicht als Einzelprodukt gegen Aplano/M365 Shifts. Begründung: Gegen WFM-SaaS ist nur der Suite-Kontext mit Konflikt-Events und DSGVO-Argument konkurrenzfähig (Parent `docs/market-analysis/roadmap-empfehlungen.md` §1 P1 und §4, `docs/market-analysis/produkte/flzplaner.md`).
Status: offen.

### MKT-PLAN-02 – PDF-Export „Alle meine Einsätze" und maschinenlesbaren Export umsetzen

Den bereits geplanten PDF-Export „Alle meine Einsätze" umsetzen sowie einen allgemeinen maschinenlesbaren Export (Art. 20 DSGVO / Data Act). Begründung: Export-/Portabilitätslücken sind P0-Lücken, die vor der Vermarktung geschlossen werden müssen (Parent `docs/market-analysis/roadmap-empfehlungen.md` §1 und §3, `docs/market-analysis/produkte/flzplaner.md`).
Status: offen. Teilstand 2026-12-07: maschinenlesbarer Export per `GET /api/export/{json|csv}` (alle eigenen aktiven Einsätze, serverseitig auf die angemeldete UID begrenzt) ist ausgerollt — TDD via `tests/Controller/ApiControllerExportTest.php` (Red→Green), Routen-Vertrag in `tests/RouteContractTest.php`, l10n-Kataloge, privacy-processing.json (`exports_and_reports`), HANDBUCH. Verbleibend offen: PDF-Export „Alle meine Einsätze" (Dokumenterzeugung, braucht gesonderte Freigabe).
