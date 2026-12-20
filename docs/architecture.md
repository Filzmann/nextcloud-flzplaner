# Architektur – FlzPlaner

## Verantwortung

FlzPlaner ist die kanonische Quelle für teambezogene Wunschdienstplanung,
Schichtdefinitionen, Monatspläne, Zuweisungen und Planungsstatus. Filzmann Urlaubsplanung
bleibt die einzige schreibende Urlaubsquelle; Filzmann Kalender und weitere Apps
werden ausschließlich über optionale read-only Verträge angebunden.
Die zuständige Einsatzbegleitung ist fachlicher Owner der Planung im
jeweiligen Assistenzteam; `Datenschutzbeauftragte` verantwortet davon
getrennt Retention-Policies, zweckgebundene Sperren und die
Adminfreigabehistorie.

FlzPlaner stellt belegte Schichten über den versionierten
`ScheduleConflictQueryEvent` als `Assistenz` bereit und konsumiert
Kalenderdienste derselben API als `Dienst/Büro`. Requester- und Source-App-ID
verhindern Eigenmeldungen. Halboffene Intervalle erlauben direkte Übergaben,
echte Überlappungen blockieren Planvorschlag, Festschichten und Zuweisungen.
Fehlende Provider sind ein gültiger Standalone-Zustand; Providerfehler werden
bei schreibenden Prüfungen nicht als Konfliktfreiheit behauptet.

## Frontend und gebündelte Browserbibliothek

API-Zugriffe, Modelle, Repository-Basis und sichtbare Statusmeldungen verwenden
die app-lokal gebündelten Kategorie-A-Verträge `ApiClient`, `Model`,
`Repository` und `Notice` aus `flz_shared`. Das reproduzierbare
Browserartefakt liegt vollständig unter `js/shared`, besitzt einen eigenen
Paket-Lock und stellt seine Laufzeittypen ausschließlich unter
`window.OCA.FlzPlaner.Shared` bereit. Es lädt weder die entsprechenden
privaten LocalBase-Browserassets noch Dateien aus einem benachbarten
Workspace-Repository.

Das Bundle besitzt keinen eigenen Nextcloud-Lebenszyklus: Installation,
Update, Deinstallation und Rückbau erfolgen ausschließlich mit der jeweiligen
FlzPlaner-Version. Ein Shared-Update benötigt deshalb ein neues
FlzPlaner-Artefakt; der Rückbau auf die vorherige Appversion stellt zugleich
deren gesperrte Bundleversion wieder her. Persistente Daten oder Migrationen
sind mit diesem Browserpaket nicht verbunden.

Die weiterhin verwendeten Organisations-, Kalender-, Event-, Navigations-
und Demo-Provisionierungsverträge sind nicht Bestandteil dieses zustandslosen
Kategorie-A-Pakets. Sie bleiben bis zu ihren jeweils getrennten
Kategorie-B-Migrationsschritten unverändert; aus dem Browserbundle entsteht
keine zweite Organisations-, Rechte- oder Planungsquelle.

## Suite-Navigation (serverseitig, flz_shared 0.5.0)

Die Standalone-/Suite-Navigation liegt im zentralen PHP-Modul
`SuiteNavigation` des app-lokal gebündelten `flz_shared`-PHP-Runtime 0.5.0
(`OCA\FlzPlaner\Vendor\Filzmann\Shared\SuiteNavigation\StandaloneNavigationListener`
und `SuiteMenuReader`). `lib/Listener/StandaloneNavigationListener.php` ist
darauf eine dünne Subklasse; app-lokal bleiben nur App-ID (`flzplaner`),
Suite (`flz`) und der eigene Navigationseintrag (id `flzplaner`, order 81,
Name „Assistenzplanung“, Route `flzplaner.page.index`, Icon `app.svg`).
Die orgsuite-SuiteMenuCapability wird ausschließlich über die öffentliche
`OCP\Capabilities\ICapabilitiesManager`-API gelesen (korrekte
NC-Schnittstelle `OCP\INavigationManager`, `TYPE_APPS === 'link'`).
Consumer-Regel (verbindlicher SuiteMenu-Vertrag 2026-12-01): eigener
Hauptnavigationseintrag, wenn orgsuite nicht aktiv ist ODER `menu_enabled === false`
ODER `menu_apps` der Suite `flz` existiert und `flzplaner` darin fehlt;
fehlende/fehlerhafte Capability bedeutet bei aktiver OrgSuite kein eigener
Eintrag. Navigation erteilt keine Rechte.

## Fach- und Datenmodell

- Assistenzteams, EB-Rolle und Organisationsschlüssel stammen aus der
  gemeinsamen Organisationsdefinition von `flz_organization` (öffentlicher V1-Vertrag).
- Teambezogene Schichtkonfiguration ist ein FlzPlaner-Fachvertrag und wird
  durch die zuständige EB gepflegt.
- Eigene Wünsche und fremde Zuweisungen besitzen getrennte serverseitige
  Rechte; EB-Konten sind nicht selbst schichtfähig.
- Teambezogene Fremdzuweisung, Schichtkonfiguration, Statuswechsel,
  Auslastungslesezugriff und Festschichtkonfliktlösung sind getrennte
  Berechtigungen. Standardmäßig erhält sie ausschließlich die Schnittmenge
  aus aktueller Teammitgliedschaft und EB-Rolle.
- Eine EB gehört für den Planer genau einem Bürobereich an. Die
  Team-Bürozuordnung darf nur die EB setzen, die zugleich dem Team und genau
  diesem einen Bürobereich zugeordnet ist; Büroleitungen erhalten daraus kein
  Planerrecht.
- Planungsstatus und Konflikte werden über zuständige Services verändert oder
  abgefragt. Optionale Provider dürfen einen Standalone-Monatsplan nicht
  blockieren.

## Schichten und Oberfläche

Controller bleiben dünn; Persistenz liegt in Repositorys, Fachentscheidungen
in Services und Browserlogik in getrennten Modulen und Komponenten. Der
Monatsplan verwendet den App-Root als vertikalen Scrollcontainer und leitet
Rechte niemals aus Sichtbarkeit oder Navigation ab.

Die Desktopmatrix und die bis 700 Pixel eingeblendete mobile Tagesliste sind
zwei Darstellungen desselben bereits serverseitig autorisierten Planpayloads.
Beide verwenden dieselben Komponenten und Aktionskennungen für Wünsche,
Zuweisungen, Präferenzen, Notizen, Konflikte und Status. Verdeckte
Desktop-Bedienelemente nehmen mobil weder an Fokusreihenfolge noch
Interaktion teil; mehrfach dargestellte Zuteilungsdialoge besitzen eindeutige
IDs. Zuteilungsdialoge und Schichtnotiz-Editoren werden relativ zur Oberfläche
ihres auslösenden Steuerelements geöffnet. Der App-Root bleibt der einzige
vertikale Seiten-Scroller.

## Datenschutz und Administration

PersonalDataProvider und PermissionProvider bilden Schichtbezüge,
Bearbeitungsreferenzen und die app-lokale temporäre Adminfreigabe ab. Native
Nextcloud-Administration allein erteilt keinen fachlichen Vollzugriff.

Der temporäre fachliche Admin-Vollzugriff wird von Mitgliedern der kanonischen
Nextcloud-Gruppe `Datenschutzbeauftragte` oder von zuständigen
Einsatzbegleitungen mit aktueller Assistenzteam-Mitgliedschaft erteilt und
widerrufen. Nativer Adminstatus allein erteilt weder Vollzugriff noch Zugriff
auf Freigabehistorie oder -steuerung. Ziel ist immer ein aktuell von
Nextcloud bestätigtes Administrationskonto; die app-lokale Freigabe gilt
höchstens 24 Stunden und wird bei Ablauf, Widerruf, Verlust des nativen
Adminstatus oder Prüffehlern deny by default unwirksam. Die Steuerung liegt
rollenabhängig in der Hauptoberfläche. Der Eintrittshinweis erscheint nur für
native Administrationskonten ohne aktive Freigabe; ein Direktlink wird nur
bei eigener Berechtigung zur Freigabeverwaltung gerendert. Der technische,
ausschließlich synthetische Demo-Pack ist hiervon getrennt und darf nach
Bestätigung von jedem nativen Nextcloud-Admin installiert werden.

Die Planer-Ausnahme für Einsatzbegleitungen setzt bei jedem Historienzugriff
und jeder Mutation die aktuelle Schnittmenge aus der kanonischen EB-Rolle und
mindestens einer aktuell ermittelten Assistenzteam-Gruppe voraus. Reine
Rollen- oder Teammitgliedschaft, unbekannte beziehungsweise manipulierte
Teamgruppen und Fehler der Organisations- oder Gruppenquelle bleiben ohne
Zugriff und ohne Mutation. Der Verlust einer der beiden Mitgliedschaften
entzieht die Verwaltungsberechtigung sofort, beendet aber keine zuvor
wirksam erteilte Freigabe des Ziel-Admins rückwirkend; diese endet durch
Ablauf, Verlust des nativen Adminstatus oder den Widerruf einer zu diesem
Zeitpunkt berechtigten Person. Die Ausnahme umfasst ausschließlich
`plan.admin-grant.manage` und erzeugt weder ein eigenes fachliches Vollrecht
der EB noch weitere teamübergreifende Planerrechte.

Der zusätzliche `ProcessingMetadataProvider` veröffentlicht den app-eigenen
Katalog `resources/privacy-processing.json` lazy über den öffentlichen
Standalone-V1-Vertrag des Datenschutz-Centers. Der Katalog ist die kanonische
Policyquelle für die Verarbeitungen `shift_planning_management` und
`temporary_admin_full_access`, enthält keine personenbezogenen Laufzeitdaten
und enthält die beschlossenen klassenspezifischen Fristen: zwölf Monate für
Monatsplanung und Konfliktnachweise, 30 Tage nach Monatsende für freie
Tagesnotizen sowie sechs Monate ab tatsächlichem Ende für die
Adminfreigabehistorie. Persönliche Präferenzen, Belastungsgrenzen und
regelmäßige Schichten enden fachlich mit der Planungsaktivität; mangels
belastbarer Lifecyclequelle wird daraus noch keine automatische Maßnahme.
Rechtsgrundlage, betriebliche Backupgrenze und der getestete app-lokale
Ausführungs-/Restorevertrag bleiben offen.
