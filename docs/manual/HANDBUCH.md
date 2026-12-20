# Filzmann Assistenzplanung

Die Assistenzplanung verwaltet monatliche Wunschdienstpläne für Assistenzteams auf
Basis dynamischer Nextcloud-Gruppen (Assistenzteams). Urlaubsplanung liegt
ausschließlich in der separaten App `flzurlaub`.

## Für Anwenderinnen und Anwender

### Wunschplan (Hauptansicht)

Der Wunschplan zeigt den gewählten Monat eines Assistenzteams als Tabelle: Zeilen
sind die Tage, Spalten die Schichtarten (z. B. Früh, Spät, Nacht). In jeder Zelle
tragen Sie sich per „+ ich“ selbst ein oder sehen die Belegung durch andere
Assistenzen — auch eine von zwei Personen geteilte Schicht ist sichtbar. Der Status
(z. B. „Entwurf“) und die EB-Aktionen (z. B. „Als geplant festschreiben“) zeigt die
EB-Ansicht.

![Wunschplan mit synthetischen Demo-Daten](screenshots/hauptansicht.png)

### Eigene Wünsche eintragen (Bedienung)

Als Assistenz sehen Sie dieselbe Monatsansicht mit „+ ich“-Buttons; Ihre eigenen
Einträge sind hervorgehoben und mit Präferenz (Stern) undRemarkung versehbar. Team
und Monat wählen Sie oben in den Filtern.

![Bedienung aus Assistenz-Sicht mit synthetischen Demo-Daten](screenshots/bedienung.png)

### Auslastung

Der Auslastungstab zeigt die Monats- und Kalenderwochen-Auslastung jeder Assistenz
im Team und schlägt bei Über- oder Unterschreitung des Pensums entsprechende Dienste
vor.

![Auslastung mit synthetischen Demo-Daten](screenshots/auslastung.png)

## Für Administratorinnen und Administratoren

### Team-Einstellungen

Im Einstellungen-Tab (EB-Rechte erforderlich) konfigurieren Sie Anzeigename,
Assistentinnentreffen und die Schichtarten (Name, Von/Bis, aktiv) pro Team.

![Einstellungen des Teams mit synthetischen Demo-Daten](screenshots/einstellungen.png)

### Einrichtung und Berechtigungen

Aktivieren Sie die App; Teams entstehen dynamisch aus Nextcloud-Gruppen mit Präfix
`ASN-`. EB-Koordination und Team-Einstellungen benötigen die entsprechende
serverseitige Berechtigung. Der Admin-Bereich verwaltet Teams, Büro-Zuordnungen und
Demo-Content.

![Admin-Bereich mit synthetischen Demo-Daten](screenshots/admin.png)

### Demo-Content

`occ flzplaner:demo:seed` erzeugt die Teams A/B/C mit synthetischen Demokonten,
`occ flzplaner:demo:cleanup` räumt auf; zentral (de-)aktivierbar über
`flz_organization`.

### Querverträge zu anderen Apps

- **flzurlaub** liefert genehmigte Urlaube als blockierende Abwesenheit in den
  Wunschplan (U-Spalte) — deshalb ist es ratsam, Assistenzplanung und Urlaubsplanung
  zusammen zu betreiben.
- **flz_akut** konsumiert den Katalog akuter Schichten (`AcuteShiftCatalogProvider`,
  V1); **flz_prognose** konsumiert `PlannedShiftQueryEvent` (Soll) dieser App;
  **flzroom** bucht Räume kollisionsfrei über `RoomBookingRequestEvent`.
- **flz_kapazitaet** liefert Ist-Kapazitäten; **flz_data_protection** und
  **flz_permission_matrix** bündeln Auskunft und Berechtigungen.

## Anhang für Entwicklerinnen und Entwickler: offene Verträge (V1)

Öffentliche V1-Grenze (kanonisch: `lib/PublicApi/V1/Contract.php`, Vertragsdoku
`docs/public-api-v1.md` in der App):

- Provider: `PlannedShiftQueryEvent` / `PlannedShiftSummary` (Soll-Dienste),
  `AcuteShiftCatalogProvider` / `AcuteShiftTeam`.
- `ProductFamilyCapability` (Version 1.0), Produktfamilie `flz`.
- Consumer von `IntegrationCapabilityQueryEvent` (flz_organization) und
  Raumbuchungs-Events (flzroom) — fail-closed ohne Provider (Raumbuchung nur bei
  verfügbarem Dienst, sonst kontrolliert ohne Buchung).
- Export eigener Einsätze: `GET /api/export/json|csv|pdf` (Art. 20 DSGVO / EU Data
  Act), serverseitig auf die eigene Sitzung geprüft.
- Demo-Content-Vertrag DC-01: `flzplaner:demo:seed` / `:demo:cleanup`.

Alle Screenshots in diesem Handbuch zeigen ausschließlich synthetische Demo-Daten.
