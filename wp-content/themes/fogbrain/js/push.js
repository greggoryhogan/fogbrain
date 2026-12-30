(() => {
    const panel = document.getElementById('push-panel');
    if (!panel) return;
    const status = panel.querySelector('[role=status]');
    const toggle = document.getElementById('push-toggle');
    const test = document.getElementById('push-test');
    let registration, subscription, enabled = false;

    async function request(operation) {
        const response = await fetch(site_js.ajax_url, {
            method: 'POST',
            credentials: 'same-origin',
            body: new URLSearchParams({
                action: 'fogbrain_device', nonce: site_js.profile_nonce,
                operation, subscription: JSON.stringify(subscription)
            })
        });
        const result = await response.json();
        if (!response.ok || !result.success) throw Error(result.data || 'Refresh your profile and try again.');
        return result.data;
    }

    function render(active) {
        enabled = active;
        toggle.hidden = false;
        toggle.textContent = active ? 'Disable on this device' : 'Enable notifications';
        test.hidden = !active;
        status.textContent = active ? 'Notifications enabled on this device.' : 'Notifications off on this device.';
    }

    async function initialize() {
        if (!window.isSecureContext || !navigator.serviceWorker || !window.PushManager || !window.Notification) {
            status.textContent = 'On iPhone, add Fog Brain to your Home Screen and open it there (iOS 16.4 or later). Use HTTPS and a browser that supports Web Push.';
            return;
        }
        if (Notification.permission === 'denied') {
            status.textContent = 'Notifications are blocked. Allow them in your device settings and reopen Fog Brain.';
            return;
        }
        const timeout = new Promise((_,reject) => setTimeout(() => reject(Error('Push support is not active. Reopen the app after refreshing SuperPWA and clearing the site cache.')), 10000));
        registration = await Promise.race([navigator.serviceWorker.ready, timeout]);
        const channel = new MessageChannel();
        const ready = new Promise(resolve => { channel.port1.onmessage = resolve; });
        registration.active.postMessage('fogbrain:ready', [channel.port2]);
        await Promise.race([ready, timeout]);
        subscription = await registration.pushManager.getSubscription();
        render(subscription ? await request('status') : false);
    }

    async function busy(operation) {
        toggle.disabled = test.disabled = true;
        try { await operation(); }
        catch (error) { status.textContent = error.message || 'Please reopen Fog Brain and try again.'; }
        finally { toggle.disabled = test.disabled = false; }
    }

    toggle.onclick = () => busy(async () => {
        if (enabled) {
            await request('disable');
            render(false);
            await subscription.unsubscribe();
            subscription = null;
            return;
        }
        if (await Notification.requestPermission() !== 'granted') {
            throw Error('Allow notifications in device settings to enable push.');
        }
        // Replace a stale subscription rather than connecting another account to it.
        if (subscription && !await subscription.unsubscribe()) throw Error('Please reopen the app to reconnect.');
        const base64 = panel.dataset.key.replace(/-/g,'+').replace(/_/g,'/');
        subscription = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: Uint8Array.from(atob(base64), c => c.charCodeAt(0))
        });
        render(await request('enable'));
    });
    test.onclick = () => busy(async () => {
        status.textContent = 'Sending test…';
        await request('test');
        status.textContent = 'Test accepted by the push service. Check this device.';
    });
    busy(initialize);
})();
