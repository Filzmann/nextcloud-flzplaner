# Filzmann Assistenzplanung

Wunschdienstplanung für Assistenzteams.

## Für Anwenderinnen und Anwender

Sie öffnen die App über das App-Menü oben in Nextcloud. Verwaltet monatliche Wunschdienstpläne für Assistenzteams auf Basis dynamischer Nextcloud-Gruppen.

![Hauptansicht mit synthetischen Demo-Daten](screenshots/hauptansicht.png)

Die wichtigsten Bedienschritte im Überblick:

![Bedienung mit synthetischen Demo-Daten](screenshots/bedienung.png)

![Auslastung des Assistenzteams mit synthetischen Demo-Daten](screenshots/auslastung.png)

![Einstellungen des Assistenzteams mit synthetischen Demo-Daten](screenshots/einstellungen.png)

**Datenexport „Alle meine Einsätze" (Art. 20 DSGVO / EU Data Act):** Über
`GET /api/export/json`, `GET /api/export/csv` oder `GET /api/export/pdf`
laden Sie alle Ihre eigenen Schichtzuweisungen als maschinenlesbare Datei
herunter (JSON bzw. CSV mit den Spalten `slot_id`, `team_code`,
`plan_month`, `work_date`, `segment_key`, `label`, `starts_at`, `ends_at`,
`assignment_source`, `preference`, `candidate_note`; PDF als lesbare
Tabelle). Der Export enthält ausschließlich Ihre eigenen aktiven
Zuweisungen; die Prüfung erfolgt serverseitig an der angemeldeten Sitzung.

## Für Administratorinnen und Administratoren

Die App wird in der App-Verwaltung von Nextcloud aktiviert und im eigenen
Admin-Bereich der App eingerichtet und konfiguriert.

![Admin-Bereich mit synthetischen Demo-Daten](screenshots/admin.png)

Alle Screenshots in diesem Handbuch zeigen ausschließlich synthetische Demo-Daten.
