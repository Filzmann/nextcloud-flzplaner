# FlzPlaner

Monatliche Wunschdienstplanung für Assistenzteams. Urlaubsplanung liegt ausschließlich in der separaten App `flzurlaub`.

## Staging-Kompatibilität

- Nextcloud 33 bis 35
- PHP 8.3 oder neuer innerhalb des von der jeweiligen Nextcloud-Version unterstützten Bereichs
- Organisations- und Integrationsverträge: kompatibles, aktiviertes `flz_organization` V1; `orgsuite` ist ab zwei FLZ-Fachprodukten optional aktiv
- App-ID und Installationsordner: `flzplaner`

Der deklarierte Bereich wurde mit einer frischen Installation auf Nextcloud
33.0.7 und einem anschließenden Upgrade mit synthetischen Bestandsdaten auf
34.0.2 geprüft. Dabei waren Datenbankmigration, Kommandoauflösung,
Rollen-/Negativpfade, Privacy- und Permission-Provider, Assets sowie die
sichtbare mobile Oberfläche grün.

## Installation

Für Staging und Auslieferung das Produktbundle `flz-product-flzplaner-<release>.tar.gz` und dessen enthaltenes `install.sh` verwenden. Vor Auslieferung muss der Installer die erforderliche kompatible Organisations-App nachweisen; ab dem zweiten FLZ-Fachprodukt aktiviert er OrgSuite. LocalBase wird nicht mehr installiert.

Die zustandslosen Browserprimitives werden als reproduzierbares,
app-lokal isoliertes `flz_shared`-0.1.0-Artefakt unter
`window.OCA.FlzPlaner.Shared` mitgeliefert. Dafür werden zur Laufzeit weder
private LocalBase-Browserassets noch ein benachbartes Quellrepository geladen;
die getrennten Kategorie-B-Verträge von `flz_organization` bleiben hiervon unberührt.

Serverseitig konsumiert FlzPlaner das zentrale PHP-Modul `SuiteNavigation`
(`SuiteMenuReader` + `StandaloneNavigationListener`) aus dem app-lokal
g Bündelten `flz_shared`-PHP-Runtime 0.5.0: Ohne aktive OrgSuite erscheint der
eigene Navigationseintrag „Assistenzplanung" (order 81); bei aktiver OrgSuite
richtet sich der Eintrag nach der öffentlichen orgsuite-SuiteMenuCapability
inkl. menu_apps-Fallback (SuiteMenu-Vertrag 2026-12-01).

FlzPlaner funktioniert einzeln; optionale Abwesenheits- oder Kalenderhinweise entfallen ohne die jeweilige Fachapp, ohne den Monatsplan zu blockieren.

Assistenzteams werden aus den zentral konfigurierten Nextcloud-Gruppen abgeleitet. Teambezogene Schichtkonfigurationen werden durch berechtigte Einsatzbegleitungen gepflegt.

Lesen und eigene Wünsche, Präferenzen, Belastungsgrenzen sowie regelmäßige
Schichten sind auf das eigene Assistenzteam begrenzt. Fremdzuweisungen,
Team-Schichtkonfiguration, Statuswechsel, Team-Auslastung und
Festschichtkonflikte sind getrennte Rechte und werden standardmäßig nur aus
der Kombination von Teammitgliedschaft und EB-Rolle erteilt. Eine EB kann im
Planer genau einem Büro zugeordnet sein; eine Büro- oder Büroleitungsrolle
allein erteilt keine Planungsrechte.

Die zuständige Einsatzbegleitung führt Monatspläne kontrolliert von `draft` über `planned` nach `approved`. Genehmigte Pläne sind bis zu einer ausdrücklichen Rücknahme gegen Wünsche, Zuweisungen und Bemerkungsänderungen gesperrt. Optionale Urlaubs- und Kalenderprovider liefern ausschließlich datensparsame, schreibgeschützte Planungshinweise.

Ist Filzmann Kalender aktiv, blockieren dortige Dienste über den versionierten
V1-Konfliktvertrag von `flz_organization` überlappende Assistenzzuweisungen und erscheinen im
Plan als `Dienst/Büro`. Umgekehrt veröffentlicht FlzPlaner belegte
Assistenzschichten als read-only `Assistenz`-Konflikte. Ohne die jeweils andere
App bleiben beide Produkte eigenständig nutzbar.

Genehmigte Pläne frieren die damaligen Schichtdefinitionen ein, speichern aber keine zusätzlichen historischen Personenstammdaten. Zuweisungen werden weiterhin nur für aktuell schichtfähige Mitglieder des jeweiligen Assistenzteams angezeigt.

Schichtfähige Teammitglieder können eigene Wünsche als Lieblingsschicht oder
„nur im Notfall“ kennzeichnen und eine für das Team sichtbare kurze Anmerkung
hinterlegen. Persönliche Mindest- und Höchstwerte pro Kalenderwoche und Monat
werden im Einstellungstab gepflegt. Die eigene Auslastung ist einblendbar;
die zuständige EB sieht die Teamübersicht und erkennt Unter- beziehungsweise
Überschreitungen zusätzlich zu ihrer visuellen Markierung immer auch als Text.

Auf Smartphone-Viewports wird derselbe Monatsplan als semantische Tagesliste
mit Schichtzeiten, Zuständigkeiten, Status, Hinweisen und Anmerkungen
dargestellt. Assistenz und EB verwenden dort dieselben rollenabhängigen
Aktionen wie in der Desktopmatrix; genehmigte und unbekannte Planstatus
bleiben auch mobil ohne fachliche Mutationsangebote.

Native Nextcloud-Administration erteilt keinen automatischen Zugriff auf reale
fachliche Planungsdaten. Mitglieder der kanonischen Nextcloud-Gruppe
`Datenschutzbeauftragte` sowie zuständige Einsatzbegleitungen mit aktueller
Assistenzteam-Mitgliedschaft können in der Hauptoberfläche ein aktuelles
Administrationskonto app-lokal für höchstens 24 Stunden freigeben oder die
Freigabe widerrufen; nativer Adminstatus allein genügt dafür nicht.
Beginn, geplantes Ende und Widerruf bleiben auditierbar. Der sichere
Eintrittshinweis erscheint nur für betroffene native Administrationskonten und
verlinkt die Steuerung nur bei eigener Berechtigung zur Freigabeverwaltung.
Der ausdrücklich bestätigte Demo-Pack bleibt davon getrennt und ist als rein
technische, ausschließlich synthetische Funktion für native Admins verfügbar.
PermissionProvider und PersonalDataProvider bilden die kombinierte
Adminbedingung beziehungsweise den eigenen Freigabebezug ab, ohne andere
Admin-Kennungen in der Selbstauskunft offenzulegen.

Der app-eigene Processing-Katalog beschreibt Wunschdienstplanung und
temporäre Adminfreigaben über den öffentlichen V1-Vertrag des
Datenschutz-Centers. Er enthält ausschließlich Policy-Metadaten; offene
Rechtsgrundlagen, Aufbewahrungs-, Backup- und Betroffenenrechtsentscheidungen
sind ausdrücklich als `PRIVACY-DECISION-REQUIRED` gekennzeichnet.

## Roadmap

Geplante Erweiterungen und offene Produktentscheidungen stehen in der [Roadmap](ROADMAP.md).

Für die fachliche, visuelle und sicherheitsbezogene Staging-Prüfung steht ein
ausfüllbares [manuelles Abnahmeformular](docs/manual-acceptance.md) bereit.
Zugangsdaten und personenbezogene Echtdaten werden darin nicht dokumentiert.

Installations-, Betriebs- und Abnahmeunterlagen stehen im öffentlichen [Filzmann Nextcloud Plugins-Projekt](https://github.com/Filzmann/flz-full-suite).

## Dokumentation

- [Architektur](docs/architecture.md)
- [Lokalisierungsinventar](docs/l10n-inventory.md)
- [Manuelle Abnahme](docs/manual-acceptance.md)
- [Handbuch](docs/manual/HANDBUCH.md)
- [Roadmap](ROADMAP.md)
- [Changelog](CHANGELOG.md)
- [Arbeitsregeln](AGENTS.md)
