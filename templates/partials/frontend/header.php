<div id="flzplaner-app" class="flz-app-shell">
    <div class="orgsuite-host" data-orgsuite data-suite="flz" data-current-app="flzplaner"></div>
    <header class="flz-planer-head">
        <div class="flz-planer-title-row">
            <h1>Assistenzplanung</h1>
            <?php if ($_['showMissingAdminGrant'] ?? false): ?>
                <button type="button" id="flz-planer-admin-access-warning" class="flz-shared-warn-trigger" aria-haspopup="dialog" aria-expanded="false" aria-controls="flz-planer-admin-access-overlay" aria-label="Fehlender fachlicher Admin-Vollzugriff: Freigabesteuerung im Overlay öffnen"><span aria-hidden="true">⚠</span></button>
            <?php endif; ?>
        </div>
        <div class="flz-planer-controls">
            <label>
                Assistenznehmer
                <select id="team-select"></select>
            </label>
            <label>
                Monat
                <span class="flz-planer-month-control">
                    <button type="button" id="month-prev" class="flz-icon-btn flz-planer-icon-button icon icon-arrow-previous" aria-label="Vorheriger Monat"></button>
                    <input id="month-input" type="month" min="2000-01" max="2100-12" required>
                    <button type="button" id="month-next" class="flz-icon-btn flz-planer-icon-button icon icon-arrow-next" aria-label="Nächster Monat"></button>
                </span>
            </label>
        </div>
    </header>
