<?php
// Admin-Access-Overlay als shared UI-Element (flz_shared php-runtime, ADR 0004).
// Texte und Klassen bleiben app-spezifisch und werden hier als Config uebergeben.
echo \OCA\FlzPlaner\Vendor\Filzmann\Shared\Ui\AdminAccessOverlay::render([
    'id_prefix' => 'flz-planer',
    'close_button_class' => 'flz-icon-btn flz-planer-icon-button',
    'section_class' => 'flz-planer-admin-access',
    'table_wrap_class' => 'flz-planer-table-wrap flz-table-wrap',
    'table_class' => 'flz-planer-table flz-table',
    'warning_html' => '<strong>Kein fachlicher Admin-Vollzugriff aktiv.</strong><p>Native Nextcloud-Administration erteilt keinen fachlichen Vollzugriff. Datenschutzbeauftragte und zuständige Einsatzbegleitungen können eine app-lokale Freigabe von höchstens 24 Stunden erteilen.</p>',
    'manage_heading' => 'Freigabesteuerung',
    'manage_text' => 'Datenschutzbeauftragte und zuständige Einsatzbegleitungen dürfen einem aktuellen Nextcloud-Administrationskonto fachlichen Vollzugriff erteilen oder ihn widerrufen. Zuständig ist eine Einsatzbegleitung nur mit aktueller Mitgliedschaft in mindestens einem Assistenzteam. Maximal 24 Stunden sind zulässig.',
    'field_uid_label' => 'Admin-Benutzerkennung',
    'field_duration_label' => 'Dauer',
    'field_enabled_label' => 'Vollzugriff für diesen Zeitraum aktivieren',
    'submit_label' => 'Freigabe aktivieren',
    'table_caption' => 'Protokollierte Admin-Vollzugriffszeiträume',
    'table_headers' => ['Ziel-Admin', 'Freigegeben von', 'Von', 'Geplant bis', 'Tatsächlich bis / Status', 'Aktion'],
    'table_loading' => 'Freigaben werden geladen.',
], (bool)($_['showMissingAdminGrant'] ?? false), (bool)($_['canManageAdminAccess'] ?? false));
