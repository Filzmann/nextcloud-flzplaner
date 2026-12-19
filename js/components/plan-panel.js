(function() {
    'use strict';
    const translate = typeof t === 'function' ? t : (_app, text, params) => Object.entries(params || {}).reduce((s, [k, v]) => s.split('{' + k + '}').join(String(v)), text)


    /** Zweck: Kapselt Paneldarstellung, lokale Schichtlistenaktionen und das Team-Einstellungsformular. */
    class PlanPanel {
        constructor(options) {
            Object.assign(this, options);
            this.panel = this.byId('flz-planer-panel');
            this.workloadOverlay = this.byId('flz-planer-workload-overlay');
            this.panel.addEventListener('click', event => this.handleClick(event));
            this.workloadOverlay?.addEventListener('click', event => this.handleClick(event));
            if (typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
                document.addEventListener('click', event => this.closeFloatingOnOutsideClick(event));
                document.addEventListener('keydown', event => {
                    if (event.key === 'Escape') this.closeFloatingSurfaces();
                });
            }
        }

        /** Schließt alle offenen Popups (Assignment-Picker, Notiz-Editoren), damit keine Aktion blockiert wird. */
        closeFloatingSurfaces() {
            for (const surface of [this.panel, this.workloadOverlay]) {
                if (!surface || typeof surface.querySelectorAll !== 'function') continue;
                surface.querySelectorAll('[data-assignment-picker]').forEach(picker => { picker.hidden = true; });
                surface.querySelectorAll('[data-assignment-trigger]').forEach(trigger => { trigger.setAttribute('aria-expanded', 'false'); });
                surface.querySelectorAll('.flz-planer-shift-note-editor').forEach(editor => { editor.hidden = true; });
                surface.querySelectorAll('.flz-planer-preference-panel').forEach(preferencePanel => { preferencePanel.hidden = true; });
            }
        }

        closeFloatingOnOutsideClick(event) {
            const target = event.target;
            if (target instanceof Element && typeof target.closest === 'function'
                && (target.closest('.flz-planer-assignment-control') || target.closest('.flz-planer-shift-note-editor') || target.closest('[data-candidate-note-entry]') || target.closest('[data-candidate-chip]'))) {
                return;
            }
            this.closeFloatingSurfaces();
        }

        render(state, team) {
            const workloadOpen = state.activeView === 'workload' && !!team?.canCoordinate;
            if (this.workloadOverlay) {
                this.workloadOverlay.hidden = !workloadOpen;
                this.workloadOverlay.innerHTML = workloadOpen
                    ? `<button type="button" class="flz-planer-overlay-close" aria-label="${translate('flzplaner', 'Auslastung schließen')}" title="${translate('flzplaner', 'Schließen')}" data-action="close-workload">&times;</button>${this.renderWorkload(state.monthPlan, state.currentUser)}`
                    : '';
            }
            if (state.loading) {
                this.panel.innerHTML = `<p class="flz-planer-loading">${translate('flzplaner', 'Lade...')}</p>`;
                return;
            }
            if (!state.selectedTeamCode) {
                this.panel.innerHTML = `<p>${translate('flzplaner', 'Keine Assistenznehmer-Gruppen.')}</p>`;
                return;
            }
            if (state.activeView === 'settings') {
                this.panel.innerHTML = this.renderSettings(team);
                this.bindSettingsForm();
                this.bindPersonalWorkloadForm();
                this.bindPersonalRegularShiftsForm();
                return;
            }
            if (workloadOpen) {
                this.panel.innerHTML = this.renderMonth(state.monthPlan, state.currentUser);
                return;
            }
            this.panel.innerHTML = this.renderMonth(state.monthPlan, state.currentUser);
        }

        async handleClick(event) {
            const target = event.target instanceof Element ? event.target : null;
            const button = target ? target.closest('button[data-action]') : null;
            if (!button && target) {
                // Klick auf den Chip-Körper schaltet dessen Aktions-Popup (Stern/Rettungsring/Info) um.
                const chip = target.closest('[data-candidate-chip]');
                if (chip) {
                    const preferencePanel = typeof chip.querySelector === 'function' ? chip.querySelector('.flz-planer-preference-panel') : null;
                    if (preferencePanel) preferencePanel.hidden = !preferencePanel.hidden;
                    return;
                }
                return;
            }
            if (!button) return;
            // Noch offene Fenster schließen, damit die Aktion nicht ins Leere läuft oder blockiert wird.
            this.closeFloatingSurfaces();
            if (button.dataset.action === 'open-candidate-note-editor') return this.setCandidateNoteEditor(button, true);
            if (button.dataset.action === 'close-candidate-note-editor') return this.setCandidateNoteEditor(button, false);
            if (button.dataset.action === 'add-shift-row') return this.addShiftRow();
            if (button.dataset.action === 'remove-shift-row') return this.removeShiftRow(button);
            if (button.dataset.action === 'open-assignment-picker') return this.openAssignmentPicker(button);
            await this.onAction(button);
        }

        setCandidateNoteEditor(button, open) {
            const selector = `[data-candidate-note-entry][data-slot-id="${CSS.escape(button.dataset.slotId || '')}"][data-target-uid="${CSS.escape(button.dataset.targetUid || '')}"]`;
            const closestEntry = button.closest(selector);
            const surface = button.closest('.flz-planer-mobile-plan, .flz-planer-desktop-plan');
            const surfaceEntry = surface && typeof surface.querySelector === 'function' ? surface.querySelector(selector) : null;
            const entry = closestEntry && typeof closestEntry.querySelector === 'function' ? closestEntry : (surfaceEntry || this.panel.querySelector(selector));
            const editor = entry?.querySelector('.flz-planer-shift-note-editor');
            if (!editor) return;
            editor.hidden = !open;
            if (open) editor.querySelector('[data-candidate-note]')?.focus();
        }

        bindSettingsForm() {
            const form = this.byId('settings-form');
            if (!form) return;
            form.addEventListener('submit', async event => {
                event.preventDefault();
                const data = new FormData(form);
                const shifts = this.collectShifts(form);
                await this.onSaveSettings({ displayName: data.get('displayName') || '', meetingDay: data.get('meetingDay') || '', shifts });
            });
        }

        bindPersonalWorkloadForm() {
            const form = this.byId('personal-workload-form');
            if (!form) return;
            form.addEventListener('submit', async event => {
                event.preventDefault();
                const data = new FormData(form);
                await this.onSavePersonalWorkload({
                    weeklyMin: data.get('weeklyMin') || '',
                    weeklyMax: data.get('weeklyMax') || '',
                    monthlyMin: data.get('monthlyMin') || '',
                    monthlyMax: data.get('monthlyMax') || '',
                });
            });
        }

        bindPersonalRegularShiftsForm() {
            const form = this.byId('personal-regular-shifts-form');
            if (!form) return;
            form.addEventListener('submit', async event => {
                event.preventDefault();
                const data = new FormData(form);
                const rules = data.getAll('regularShift').map(value => {
                    const [weekday, segmentKey] = String(value).split('|');
                    return { weekday: Number(weekday), segmentKey };
                });
                await this.onSavePersonalRegularShifts(rules);
            });
        }
    }

    window.FlzPlaner = window.FlzPlaner || {};
    window.FlzPlaner.PlanPanel = PlanPanel;
})();
