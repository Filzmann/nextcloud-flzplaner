    <div id="flz-planer-admin-access-overlay" class="flz-shared-overlay" hidden>
        <div class="flz-shared-overlay__panel" role="dialog" aria-modal="true" aria-labelledby="flz-planer-admin-access-overlay-title">
            <div class="flz-shared-overlay__head">
                <h2 id="flz-planer-admin-access-overlay-title">Zeitlich begrenzter Admin-Vollzugriff</h2>
                <button type="button" id="flz-planer-admin-access-overlay-close" class="flz-planer-icon-button" aria-label="Schließen" title="Schließen">×</button>
            </div>
            <div class="flz-shared-overlay__content">
                <?php if ($_['showMissingAdminGrant'] ?? false): ?>
                    <div class="flz-shared-overlay__warning">
                        <strong>Kein fachlicher Admin-Vollzugriff aktiv.</strong>
                        <p>Native Nextcloud-Administration erteilt keinen fachlichen Vollzugriff. Datenschutzbeauftragte und zuständige Einsatzbegleitungen können eine app-lokale Freigabe von höchstens 24 Stunden erteilen.</p>
                    </div>
                <?php endif; ?>
                <?php if ($_['canManageAdminAccess'] ?? false): ?>
                    <section id="flz-planer-full-access" class="flz-planer-admin-access" aria-labelledby="flz-planer-full-access-heading">
                        <h2 id="flz-planer-full-access-heading">Freigabesteuerung</h2>
                        <p>Datenschutzbeauftragte und zuständige Einsatzbegleitungen dürfen einem aktuellen Nextcloud-Administrationskonto fachlichen Vollzugriff erteilen oder ihn widerrufen. Zuständig ist eine Einsatzbegleitung nur mit aktueller Mitgliedschaft in mindestens einem Assistenzteam. Maximal 24 Stunden sind zulässig.</p>
                        <form id="flz-planer-full-access-form">
                            <label>Admin-Benutzerkennung <input name="targetUid" required maxlength="64" autocomplete="off"></label>
                            <label>Dauer
                                <select name="durationMinutes" required>
                                    <option value="60">1 Stunde</option>
                                    <option value="240">4 Stunden</option>
                                    <option value="480">8 Stunden</option>
                                    <option value="1440">24 Stunden</option>
                                </select>
                            </label>
                            <label><input id="flz-planer-full-access-enabled" name="enabled" type="checkbox" required> Vollzugriff für diesen Zeitraum aktivieren</label>
                            <button type="submit" class="primary">Freigabe aktivieren</button>
                        </form>
                        <p id="flz-planer-full-access-status" role="status" aria-live="polite"></p>
                        <div class="flz-planer-table-wrap">
                            <table class="flz-planer-table">
                                <caption>Protokollierte Admin-Vollzugriffszeiträume</caption>
                                <thead><tr><th>Ziel-Admin</th><th>Freigegeben von</th><th>Von</th><th>Geplant bis</th><th>Tatsächlich bis / Status</th><th>Aktion</th></tr></thead>
                                <tbody id="flz-planer-full-access-history"><tr><td colspan="6">Freigaben werden geladen.</td></tr></tbody>
                            </table>
                        </div>
                    </section>
                <?php endif; ?>
            </div>
        </div>
    </div>
