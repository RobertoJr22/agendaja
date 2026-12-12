/**
 * App instalável e notificações no telemóvel (Web Push).
 *
 * - Regista o service worker (/sw.js) em todas as páginas: o AgendaJá pode ser
 *   adicionado ao ecrã principal e recebe notificações com o app fechado.
 * - pushToggle(): o botão «Ligar/Desligar» da página Notificações.
 */
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}

// Sem rede: uma faixa discreta avisa que é a cópia guardada (some quando a rede volta).
function offlineBanner() {
    let el = document.getElementById('offline-banner');

    if (navigator.onLine) {
        el?.remove();
        return;
    }

    if (el) return;
    el = document.createElement('div');
    el.id = 'offline-banner';
    el.setAttribute('role', 'status');
    el.textContent = 'Sem internet: está a ver a última cópia guardada.';
    el.style.cssText = 'position:fixed;left:50%;bottom:16px;transform:translateX(-50%);z-index:9999;max-width:calc(100% - 32px);'
        + 'padding:10px 16px;border-radius:12px;background:#18181b;color:#fff;font-size:14px;font-weight:600;box-shadow:0 8px 24px rgb(0 0 0/.25)';
    document.body.appendChild(el);
}

window.addEventListener('online', offlineBanner);
window.addEventListener('offline', offlineBanner);
document.addEventListener('DOMContentLoaded', offlineBanner);
document.addEventListener('livewire:navigated', offlineBanner);

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content
    ?? decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');

function urlBase64ToUint8Array(base64) {
    const padding = '='.repeat((4 - (base64.length % 4)) % 4);
    const raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));

    return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
}

async function post(url, body) {
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-XSRF-TOKEN': csrf() },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });

    if (!res.ok) throw new Error('HTTP ' + res.status);
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('pushToggle', (publicKey, subscribeUrl, unsubscribeUrl) => ({
        state: 'off', // on | off | denied | ios | unsupported
        busy: false,
        error: null,

        async init() {
            const ios = /iphone|ipad|ipod/i.test(navigator.userAgent);
            const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;

            if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
                this.state = ios && !standalone ? 'ios' : 'unsupported';
                return;
            }

            if (Notification.permission === 'denied') {
                this.state = 'denied';
                return;
            }

            const reg = await navigator.serviceWorker.ready;
            const sub = await reg.pushManager.getSubscription();
            this.state = sub && Notification.permission === 'granted' ? 'on' : 'off';

            // Mantém o servidor a par (ex.: depois de limpar dados).
            if (sub && this.state === 'on') post(subscribeUrl, sub.toJSON()).catch(() => {});
        },

        async enable() {
            this.busy = true;
            this.error = null;

            try {
                const permission = await Notification.requestPermission();

                if (permission !== 'granted') {
                    this.state = permission === 'denied' ? 'denied' : 'off';
                    return;
                }

                const reg = await navigator.serviceWorker.ready;
                const sub = (await reg.pushManager.getSubscription())
                    ?? await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(publicKey) });

                await post(subscribeUrl, sub.toJSON());
                this.state = 'on';
            } catch (e) {
                this.error = 'Não foi possível ligar as notificações. Tente de novo.';
            } finally {
                this.busy = false;
            }
        },

        async disable() {
            this.busy = true;

            try {
                const reg = await navigator.serviceWorker.ready;
                const sub = await reg.pushManager.getSubscription();

                if (sub) {
                    await post(unsubscribeUrl, { endpoint: sub.endpoint });
                    await sub.unsubscribe();
                }

                this.state = 'off';
            } catch (e) {
                this.error = 'Não foi possível desligar. Tente de novo.';
            } finally {
                this.busy = false;
            }
        },
    }));
});
