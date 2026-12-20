(function() {
    'use strict';
    const translate = typeof t === 'function' ? t : (_app, text, params) => Object.entries(params || {}).reduce((s, [k, v]) => s.split('{' + k + '}').join(String(v)), text)

    const confirmation = document.getElementById('flz-planer-demo-confirm');
    const button = document.getElementById('flz-planer-demo-install');
    const notice = document.getElementById('flz-planer-demo-notice');
    if (!confirmation || !button || !notice) return;
    const cleanupConfirmation = document.getElementById('flz-planer-demo-cleanup-confirm');
    const cleanupButton = document.getElementById('flz-planer-demo-cleanup');
    const status = document.getElementById('flz-planer-demo-status');
    const client = new window.OCA.FlzPlaner.Shared.api.ApiClient({ appId: 'flzplaner' });

    function setStatus(text) {
        if (status) status.textContent = text;
    }

    function wireAction(confirmBox, actionButton, path, pendingText, successText, failureText, onSuccess) {
        if (!confirmBox || !actionButton) return;
        confirmBox.addEventListener('change', () => { actionButton.disabled = !confirmBox.checked; });
        actionButton.addEventListener('click', async () => {
            if (!confirmBox.checked || actionButton.disabled) return;
            actionButton.disabled = true;
            notice.hidden = false;
            notice.className = 'flz-planer-admin-notice';
            notice.textContent = pendingText;
            try {
                const response = await client.request(path, { method: 'POST', body: '{"confirmed":true}' });
                notice.classList.add('is-success');
                notice.textContent = successText(response);
                confirmBox.checked = false;
                if (onSuccess) onSuccess(response);
            } catch (error) {
                notice.classList.add('is-error');
                notice.textContent = error.message || failureText;
                actionButton.disabled = false;
            }
        });
    }

    wireAction(
        confirmation,
        button,
        '/api/admin/demo-pack/install',
        translate('flzplaner', 'Demo-Pack wird geprüft und installiert …'),
        (response) => `${response.result.teams.join(', ')} ${translate('flzplaner', 'wurden als Demoteams angelegt.')}`,
        translate('flzplaner', 'Das Demo-Pack konnte nicht installiert werden.'),
        () => setStatus(translate('flzplaner', 'Demo-Pack ist aktiv.'))
    );
    wireAction(
        cleanupConfirmation,
        cleanupButton,
        '/api/admin/demo-pack/cleanup',
        translate('flzplaner', 'Demo-Pack wird entfernt …'),
        (response) => `${response.result.teams.join(', ')} ${translate('flzplaner', 'wurden als Demoteams entfernt.')}`,
        translate('flzplaner', 'Das Demo-Pack konnte nicht entfernt werden.'),
        () => setStatus(translate('flzplaner', 'Demo-Pack ist nicht aktiv.'))
    );

}());
