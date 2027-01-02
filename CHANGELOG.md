# Changelog

## Unreleased

- Right-change durchgereicht zur kanonischen Quelle (2027-01-02): `PlanerPermissionChangeHandler` schreibt nicht mehr in einen app-lokalen Override-Store, sondern reicht Team-Zeilen an `AuthorizationChangeService` V1 in flz_organization durch (`plan.team.read` → `planer.team.read`, eigene Bearbeitung → `planer.team.manage-own`, EB-Teamrechte → `planer.team.manage-team`). `PlanerPermissionOverrideService` entfällt; Provider und `PlanerPermissionPolicy` lesen die kanonischen Scopes. Demo-/Admin-Zeilen bleiben read-only. Ohne V1-Vertrag kontrolliert abgelehnt (DomainException). 1 neuer l10n-Schlüssel. Tests angepasst — PHP-/JS-Suite grün.

- Admin-Vollzugriff: Lese- und Verwaltungsrecht serverseitig getrennt (2026-12-29, Simon) — `PlanerTemporaryAdminAccessManagerPolicy` implementiert zusätzlich `TemporaryAdminAccessHistoryViewerPolicy` (Historie einsehbar für denselben Personenkreis wie Verwaltung: DPO-Gruppe bzw. EB mit gültigem ASN-Team). Vendor-Bundle auf flz_shared PHP-Runtime 0.12.0 neu gebaut. PHP-/JS-Suiten grün.

- Berechtigungen einzeln getrennt (2026-12-29, Simon): Das Gruppen-Berechtigungsmodell V1 liefert 5 einzelne Zeilen — own lesen/schreiben und group lesen/schreiben/ausführen (je genau eine Operation) statt kombinierter Zeilen; Vendor-Bundle auf flz_shared PHP-Runtime 0.11.0 neu gebaut, 5 neue l10n-Schlüssel in allen 8 Katalogen. Test: PermissionProviderTest (5 Modell-Zeilen einzeln geprüft). PHP-/JS-Suiten und L10nCatalogContractTest grün.

- l10n nachgezogen (2026-12-29): Die 4 neuen Modell-Schlüssel aus dem Gruppen-Berechtigungsmodell V1 fehlten noch in `l10n/de.js`/`de_DE.js`; ergänzt (Identity). L10nCatalogContractTest und Parent-l10n-Gate grün.

- Gruppen-Berechtigungsmodell V1 geliefert (flz_shared 0.10.0, beauftragt 2026-12-29, Simon): `PlanerPermissionProvider` liefert zusaetzlich zum Regel-Set das serialisierte Modell (flz_shared `Permission\V1`) — own (eigene Eintraege im eigenen Team: read/write) und group (Team-Eintraege: read/write/execute); ohne Teamgruppen kein Modell (fail-closed null). Vendor-Bundle auf 0.10.0 neu gebaut, 4 neue l10n-Schlüssel in allen Katalogen. Test: `tests/Service/PermissionProviderTest.php` (Modell-Roundtrip via Vendor-`GroupPermissionModel::fromArray`, Negativfall ohne Teams). PHP-/JS-Suiten und L10nCatalogContractTest grün.

- Berechtigungsmatrix right-change (2026-12-31): Neuer `PlanerPermissionChangeHandler` (V1, `DetailedPermissionChangeHandler`) macht die Team- und Verwaltungszeilen schreibbar. Native Ablage: `PlanerPermissionOverrideService` (AppConfig `permission_group_overrides`, capability => Gruppen); `PlanerPermissionPolicy::forTeam()` vergibt Override-Capabilities innerhalb zugänglicher Teams, `PlanerPermissionProvider` projiziert die Overrides alternativ in die Zeilenbedingungen. Demo-Zeile bleibt read-only. 4 neue l10n-Schlüssel. Test: `tests/PermissionChangeHandlerTest.php` — PHP-/JS-Suite grün.

- Geplante Belastung an flz_kapazitaet gemeldet (DPA-Kapazitäts-Abzug, Entscheidung Simon 2026-12-22): Neuer read-only `PlannedLoadQueryListener` beantwortet den öffentlichen flz_kapazitaet-V1-Vertrag `PlannedLoadQueryEvent` mit einer `PlannedLoadInterval` (Quelle „flzplaner“, Dauer in Hundertstel Stunden, Über-Nacht-Segmente auf den Folgetag) je aktiver EB-Zuweisung im Abfragezeitraum; Registrierung per class_exists-Guard (Standalone: ohne flz_kapazitaet unbeantwortet). Privacy-Katalog ergänzt (Empfänger „flz_kapazitaet“ unter `shift_planning_management`). Test: `tests/Listener/PlannedLoadQueryListenerTest.php` inkl. Provider-fehlt-Fall; PHP-/JS-Suiten grün.
- DPA-Angebots-Logging um Kapazitäts-Korrelation ergänzt: Jeder Logeintrag in `flz_planer_dpa_log` führt `capacity_check` (within/partial/outside/unknown) — geprüft gegen die deklarierten Arbeitskapazitäten der AS über den öffentlichen flz_kapazitaet-V1-Vertrag (CapacityQueryEvent, fail-closed: ohne Provider `unknown`) — sowie `capacity_hundredths` (deklarierte Absicherung aus dem additiv erweiterten dpa-d-marked-Payload). Migration `Version000011Date20261222` (additive Spalten); Privacy-Katalog aktualisiert.
- DPA-Angebotsdokumentation (D-Markierung): Fremde EB-Zuweisungen (`ScheduleService::addCandidate` mit targetUid != currentUid) und Absagen (`removeCandidate`) an D-markierte DPA-AS werden in der neuen Tabelle `flz_planer_dpa_log` mitgeloggt (Ereignisart offer, Kanal planer, Ergebnis null/declined, Zeitpunkt, EB-UID; keine Bemerkungsinhalte). Die D-Markierung wird fail-closed über den öffentlichen flz_dpa-V1-Vertrag `dpa-d-marked` gelesen (`DpaDMarkService` + `DpaOfferLogger`, DI-registriert; ohne kompatiblen Provider wird nichts geloggt). Migration `Version000010Date20261221`; Art.15-Projektion in `ShiftPlanRepository::personalDataForUid` + `PlanerPersonalDataProvider`; Privacy-Katalog um `planer_dpa_offer_log` ergänzt. Tests: `tests/Service/DpaDMarkServiceTest.php`, `tests/Service/ScheduleServiceDpaLogTest.php`.

- Optionaler flzrooms-Consumer für Direktbuchung (Cross-App-Sonderlauf, freigegeben Simon): neuer fail-closed `RoomBookingGateway` (Capability-Discovery via flz_organization V1 `ROOM_BOOKING_WRITE`, `class_exists`-Guards, kein Event ohne Provider) konsumiert den öffentlichen flzrooms-V1-Vertrag `RoomBookingRequestEvent`. `POST .../candidates` akzeptiert optional `roomId` (additiv): `ScheduleService::addCandidate` bucht den Raum vor dem Kandidateneintrag (Slot-Zeiten aus work_date + starts/ends, Über-Nacht-Segmente auf Folgetag), wirft bei Konflikt/Verweigerung `RoomBookingException` (HTTP 409/403/400), ohne roomId unverändertes Verhalten. Vertragstest `tests/Contract/RoomBookingGatewayContractTest.php` inkl. Drift-Check gegen die echte Provider-Datei, Konflikt ohne Orphan, Provider fehlt fail-closed, Über-Nacht-Slot; PHP-/JS-Suiten grün.

- Datenexport „Alle meine Einsätze" (Art. 20 DSGVO / EU Data Act, additiv; MKT-PLAN-02 vollständig): `GET /api/export/{json|csv|pdf}` liefert alle eigenen aktiven Schichtzuweisungen als Download (nur angemeldete UID, serverseitig erzwungen; 403 ohne Session, 400 bei ungültigem Format). JSON/CSV über `ShiftPlanRepository::findAssignmentsByAssistantUid` + `ScheduleService::export` + `ApiController::export`; PDF über neuen dependency-freien `PdfExportWriter` (PDF 1.4, Helvetica/WinAnsi, automatische Paginierung). TDD: `tests/Controller/ApiControllerExportTest.php` (Red→Green, inkl. CSV-Escaping, PDF-Gerüst, Fremddaten-Ausschluss) und `tests/Service/PdfExportWriterTest.php` (Header/xref/EOF, Escaping, Paginierung); Routen-Vertrag `json|csv|pdf`. PHP-/JS-Suiten grün; l10n-Kataloge, `resources/privacy-processing.json` und HANDBUCH aktualisiert.
- info.xml: Marketing-Positionierung (DSGVO/Self-Hosted/AGPL, Filzmann-Brand) in name/summary/description; l10n-Kataloge synchronisiert.
- `PlanerPermissionProvider` projiziert Team-Regeln nicht mehr pro Team (bisher
  10 Regeln × N Teams), sondern eine Regel pro Berechtigung mit Objekt
  „Eigenes Assistenzteam“ und Scope `team:own`: Bedingung `any(all team groups)`,
  eigene Regeln `all([any(teams), self()])`, EB-Regeln `all([any(teams), group(eb)])`.
  Die Berechtigungsmatrix zeigt dadurch 13 statt 63 Zeilen; das fachliche
  Berechtigungsverhalten ist unverändert (TDD: `tests/Service/PermissionProviderTest.php`
  red→green umgeschrieben, PHP-/JS-Suiten grün).
- Standalone-Navigation auf das zentrale Modul `SuiteNavigation` aus
  `flz_shared` 0.5.0 umgestellt: `lib/Listener/StandaloneNavigationListener.php`
  ist eine dünne Subklasse des Vendor-Listeners (`SuiteMenuReader` +
  `StandaloneNavigationListener` unter
  `OCA\FlzPlaner\Vendor\Filzmann\Shared\SuiteNavigation`); der
  orgsuite-SuiteMenuCapability-Vertrag wird ausschließlich über die öffentliche
  `OCP\Capabilities\ICapabilitiesManager`-API gelesen. App-lokal bleiben App-ID,
  Suite (`flz`) und der byte-identische Navigationseintrag (id `flzplaner`,
  order 81, Name „Assistenzplanung“, Route `flzplaner.page.index`). Der
  menu_apps-Fallback (eigener Eintrag, wenn die eigene App-ID im Suite-Menü
  fehlt) gilt nun verbindlich (SuiteMenu-Vertrag 2026-12-01). Vendor-Bundle auf
  flz-shared 0.5.0 aktualisiert.
- 2026-11-29: Die lokale Abnahmevorlage geleert. Der historische Entwurfsstand
  vom 02.08.2026 hatte A1–A4 als erfolgreich markiert, 0 fehlgeschlagene und
  19 nicht geprüfte Fälle; er nannte fehlende Planstatus/Änderungssperre,
  read-only Integrationshinweise und den direkten Fremdänderungs-Deny sowie
  Abweichungen bei Monatsnavigation, Scrollleiste, Kommentar-Speichern,
  Mitarbeiterauswahl und doppelter Schichtdarstellung. Die Wiederholungsabnahme
  blieb offen; dieser Vermerk ist keine Freigabe-Evidence.

- Installations- und Integrationshinweise auf die heutigen
  `flz_organization`-V1-Verträge ohne LocalBase-Laufzeitabhängigkeit berichtigt.

- L10N-Migration (ZM-06): sichtbare Texte über Nextcloud-l10n (deutsche Quelltexte, Kataloge `l10n/en.*` + `l10n/en_GB.*`), inkl. `tests/Ui/L10nCatalogContractTest.php` und `docs/l10n-inventory.md`.

- Der Category-A-Browser-Smoke ordnet ausgeführte Bundle-Dateien über ihre
  absoluten Quellpfade zuverlässig der JavaScript-Coverage zu.
- Die zustandslosen Browserprimitives aus `flz_shared` 0.1.0 reproduzierbar
  unter `window.OCA.FlzPlaner.Shared` gebündelt und private LocalBase-
  Browserassets aus den Planer-Templates entfernt; Kategorie-B-Verträge
  bleiben unverändert.
- Organigrammrollen und Planerrechte getrennt: eigene Teamrechte sowie die
  fünf EB-Teamrechte für Fremdzuweisung, Teamkonfiguration, Status,
  Auslastung und Festschichtkonflikte werden serverseitig einzeln geprüft.
- Team-Bürozuordnungen auf die zuständige, genau einem Büro zugeordnete EB
  begrenzt; Büroleitungen erhalten daraus kein Planerrecht.
- Den ausschließlich synthetischen Demo-Pack für native Admins von der
  fachlichen Vollzugriffsfreigabe getrennt. Temporäre fachliche
  Adminfreigaben können nun Datenschutzbeauftragte oder zuständige
  Einsatzbegleitungen verwalten.
- Den früheren Staging-Follow-up gegen den vorhandenen Status-, Rechte-,
  Integrations- und UI-Vertrag abgeglichen und die Browserabnahme um den
  expliziten Ausschluss einer doppelten Desktop-/Mobilprojektion ergänzt.
- Nextcloud 35.0.1 durch Fresh Install, Upgrade 34→35 sowie Provider-,
  Berechtigungs-, Runtime-, UI-/API- und Asset-Smokes nachgewiesen und den
  unterstützten Bereich auf die lückenlosen Hauptversionen 33 bis 35
  erweitert. Nextcloud 36 bleibt ungeprüft.
- Temporären fachlichen Admin-Vollzugriff auf höchstens 24 Stunden begrenzt;
  native Administration allein bleibt ohne fachlichen Vollzugriff.
- Einen app-eigenen Processing-Metadata-Katalog für Wunschdienstplanung und
  temporäre Adminfreigaben über den öffentlichen V1-Vertrag des
  Datenschutz-Centers veröffentlicht.
- Den unterstützten Nextcloud-Bereich nach grüner Neuinstallation auf 33.0.7
  und grünem Upgrade mit synthetischen Bestandsdaten auf 34.0.2 auf die
  lückenlosen Hauptversionen 33 bis 34 erweitert.
- Permission-Provider-Listener an den Nextcloud-EventListener-Vertrag
  angepasst.
- Die mobile Schichtnotizbearbeitung an die sichtbare Tageslistenprojektion
  gebunden.
- Den Monatsplan auf Smartphone-Viewports als semantische Tagesliste mit
  Schichtzeiten, Status, Hinweisen, Anmerkungen und den bestehenden
  rollenabhängigen Assistenz-/EB-Aktionen umgesetzt.
- Kompakte Tab-Navigation, mindestens 44 Pixel hohe Touchziele und eindeutig
  zugeordnete Zuteilungsdialoge für die mobile Bedienung ergänzt; genehmigte
  und unbekannte Status bleiben auch dort fail-closed.
- Dokumentations- und Steuerungsstruktur vereinheitlicht.
- Belegte Assistenzschichten als versionierte read-only Planungskonflikte
  veröffentlicht; Kalenderdienste blockieren Planvorschlag, Festschichten und
  manuelle Zuweisungen und erscheinen datensparsam als `Dienst/Büro`.

## 0.7.0-rc.3 (2026-12-01)

- Version bump, damit `occ upgrade` die Migration Version000009Date202610270001
  (Spalte `bureau_key` in `oc_flz_planer_team_settings`) auf Bestandsinstanzen
  ausfuehrt, die 0.7.0-rc.2 bereits installiert hatten (Provider-Missing-Guards
  aus PR #16 sind versionierungsneutral und bereits in rc.2 enthalten).

## 0.7.0-rc.2

- Persönliche regelmäßige Festschichten werden wöchentlich materialisiert; bestätigte Einzel-Löschungen bleiben als Ausnahme bestehen.
- Mehrfache feste Belegungen desselben Slots können an die EB eskaliert und vor der Genehmigung aufgelöst werden.
- Die Auslastung öffnet aus dem Tab-Menü als Overlay; Kalenderwochen sind im Plan sichtbar und zählen vollständig über Monatsgrenzen hinweg.

## 0.6.0-rc.1

- Eigene Schichtwünsche können als Lieblingsschicht oder „nur im Notfall“ gekennzeichnet und mit einer teamweit sichtbaren Anmerkung versehen werden.
- Neutrale Schichtchips zeigen nur Name und Löschaktion; Favorit, „nur wenn sonst niemand kann“ und Anmerkungsaktion liegen in einem per Hover oder Tastaturfokus erreichbaren Overlay mit Tooltips. Schichtanmerkungen erscheinen mit Nutzer- und Schichtbezug unter den EB-Bemerkungen und sind dort für den Ersteller bearbeitbar und löschbar.
- Persönliche Wochen- und Monatsgrenzen für gewünschte Schichten sowie eigene und EB-weite Auslastungsübersichten ergänzt.
- Die Auslastung besitzt einen eigenen Tab mit kompakten Mindest-/Maximalwerten; für die EB wird daraus ein unverbindlicher Planvorschlag mit festen Zuteilungen, Lieblings-, neutralen und Notfallwünschen abgeleitet.
- Schichten unter Minimum werden kräftig und textlich, Schichten über Maximum blasser und textlich markiert; Kalenderwochen werden auch über Monatsgrenzen korrekt gezählt.
- Berechtigungs- und Datenschutzprovider, additive Migration sowie selbstbereinigende Integrationsverträge um die neuen Datenklassen erweitert.

## 0.5.0-rc.1

- Subjectgebundene persönliche Datenauskunft für Schichtwünsche, Schichtzuweisungen und eigene Bearbeitungsreferenzen ergänzt.
- Fremde Personenkennungen und potenziell drittpersonenbezogene freie Tagesnotiztexte aus der Self-Service-Auskunft ausgeschlossen.

## 0.4.0-rc.2

- Monatsplanänderungen und Statuswechsel gegen konkurrierende Freigaben serialisiert; genehmigte Schichtdefinitionen bleiben als unveränderlicher Planstand erhalten.
- Strikte Monats-, Datums-, UTF-8-, Längen-, Boolean- und Schichtlistenvalidierung ergänzt.
- Teameinstellungen, Tagesbemerkungen und Zuweisungen beim konkurrierenden erstmaligen Speichern gegen Unique-Constraint-Konflikte abgesichert.
- Geleerte Tagesbemerkungen samt Bearbeitungsmetadaten entfernt; öffentliche Team- und Hinweisantworten auf aktuell schichtfähige Personen und benötigte Anzeigenamen reduziert.
- Technische Monats-Locks von personenbezogenen Änderungsmetadaten getrennt und interne Demo-Fehler ohne Detailleck als Serverfehler beantwortet.
- Fehler optionaler Hinweisprovider isoliert und öffentliche Planpayloads um interne Erstellerkennungen sowie teamfremde Hinweise bereinigt.
- Lade-, Speicher- und Zuteilungsoberfläche gegen veraltete Antworten, Doppelstarts, unklare Nachladefehler sowie Tastatur-, Tabellen- und Fokusprobleme stabilisiert.

## 0.4.0-rc.1

- Kontrollierte Monatsplanstatus `draft`, `planned` und `approved` ergänzt; nur die zuständige Einsatzbegleitung darf wechseln und genehmigte Pläne sind gegen Änderungen gesperrt.
- Optionale, datensparsame Urlaubs- und Kalenderhinweise über die öffentlichen LocalBase-Verträge eingebunden; fehlende Provider bleiben ein gültiger Standalone-Zustand.
- Direkte Navigation zum vorherigen und nächsten Monat sowie sichtbarer Tabellen-Scrollbereich und fixierte Bemerkungsspalte ergänzt.
- Additive Monatsplanstatus-Migration sowie automatisierte Service-, UI-, Migrations-, Datenbank- und DDEV-Rechteprüfungen ergänzt.

## 0.3.0-rc.1

- Eigenständige Navigation ohne OrgSuite ergänzt.
- Assistenzplanfähigkeit über den optionalen LocalBase-Integrationsvertrag veröffentlicht.
- Ungültige harte App-Abhängigkeiten aus den Nextcloud-Metadaten entfernt.

## 0.2.9-rc.1

- Öffentliche Projekt-, Quellcode- und Fehlerkanäle ergänzt.
- Neutrale Assistenzteams Team A, Team B und Team C in Beispielen und Tests.

## 0.2.8-rc.1

- Erster reproduzierbarer Staging-Releasekandidat für Nextcloud 34 und PHP ab 8.3.
- Dynamische Assistenzteams und variable Schichtkonfiguration.
- Gemeinsame Suite-Navigation und barrierefrei bedienbare Plan-/Einstellungstabs.
- Authentifizierter DOM-, CSRF- und API-Smoke.
