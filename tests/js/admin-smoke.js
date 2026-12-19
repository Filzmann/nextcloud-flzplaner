const assert = require('assert');

function element() {
    return {
        checked: false,
        disabled: false,
        hidden: true,
        className: '',
        textContent: '',
        listeners: {},
        classList: { add() {} },
        addEventListener(type, listener) { this.listeners[type] = listener; }
    };
}

const confirmation = element();
const button = element();
button.disabled = true;
const notice = element();
const cleanupConfirmation = element();
const cleanupButton = element();
cleanupButton.disabled = true;
const status = element();
const requests = [];
let resolveRequest;
let pendingResponse = new Promise(resolve => { resolveRequest = resolve; });

function nextResponse() {
    pendingResponse = new Promise(resolve => { resolveRequest = resolve; });
}

global.document = {
    getElementById(id) {
        return {
            'flz-planer-demo-confirm': confirmation,
            'flz-planer-demo-install': button,
            'flz-planer-demo-notice': notice,
            'flz-planer-demo-cleanup-confirm': cleanupConfirmation,
            'flz-planer-demo-cleanup': cleanupButton,
            'flz-planer-demo-status': status,
        }[id] || null;
    }
};
global.window = {
    OCA: {
        FlzPlaner: {
            Shared: {
                api: {
                    ApiClient: class {
                        async request(path, options) {
                            requests.push({ path, options });
                            return pendingResponse;
                        }
                    }
                }
            }
        }
    },
};

require('../../js/admin.js');

(async () => {
    confirmation.checked = true;
    confirmation.listeners.change();
    assert.strictEqual(button.disabled, false);
    const firstClick = button.listeners.click();
    const secondClick = button.listeners.click();
    assert.deepStrictEqual(requests, [{
        path: '/api/admin/demo-pack/install',
        options: { method: 'POST', body: '{"confirmed":true}' }
    }]);
    resolveRequest({ result: { teams: ['A', 'B', 'C'] } });
    await Promise.all([firstClick, secondClick]);
    assert.strictEqual(confirmation.checked, false);
    assert.strictEqual(button.disabled, true);

    cleanupConfirmation.checked = true;
    cleanupConfirmation.listeners.change();
    assert.strictEqual(cleanupButton.disabled, false);
    const cleanupClick = cleanupButton.listeners.click();
    assert.deepStrictEqual(requests[1], {
        path: '/api/admin/demo-pack/cleanup',
        options: { method: 'POST', body: '{"confirmed":true}' }
    });
    nextResponse();
    resolveRequest({ result: { teams: ['A', 'B', 'C'], deletedUsers: 9, deletedGroups: 4, keptGroups: [] } });
    await cleanupClick;
    assert.strictEqual(cleanupConfirmation.checked, false);
    assert.strictEqual(cleanupButton.disabled, true);
    assert.ok(status.textContent.length > 0, 'Nach dem Cleanup muss eine Statusanzeige gefuellt sein.');
    console.log('FlzPlaner admin smoke test passed.');
})().catch(error => {
    console.error(error);
    process.exit(1);
});
