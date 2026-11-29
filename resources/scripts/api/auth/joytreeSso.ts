import http from '@/api/http';
import { LoginResponse } from '@/api/auth/login';

/**
 * Joytree: asks the Joytree website (through its hidden sign-in page) for a one-time ticket. The website only answers
 * if this browser is signed in there, and only to this panel's address.
 */
const requestTicket = (siteUrl: string): Promise<string> =>
    new Promise((resolve, reject) => {
        const origin = new URL(siteUrl).origin;
        const nonce = Math.random().toString(36).slice(2) + Date.now().toString(36);
        const frame = document.createElement('iframe');
        frame.style.display = 'none';
        frame.src = `${origin}/sso-bridge.html`;

        const done = (fn: () => void) => {
            window.removeEventListener('message', onMessage);
            window.clearTimeout(timer);
            frame.remove();
            fn();
        };

        const onMessage = (event: MessageEvent) => {
            if (event.origin !== origin || !event.data || event.data.type !== 'jt-sso-response') return;
            if (event.data.nonce !== nonce) return;

            if (event.data.ok && /^[a-f0-9]{64}$/.test(event.data.ticket)) {
                done(() => resolve(event.data.ticket));
            } else if (event.data.reason === 'logged_out') {
                done(() => reject(new Error('You are not signed in on Joytree. Sign in there first, then come back.')));
            } else {
                done(() => reject(new Error('Joytree could not confirm your sign-in. Please try again.')));
            }
        };

        const timer = window.setTimeout(
            () => done(() => reject(new Error('Joytree did not answer. Please try again.'))),
            10000
        );

        window.addEventListener('message', onMessage);
        frame.onload = () => frame.contentWindow?.postMessage({ type: 'jt-sso-request', nonce }, origin);
        document.body.appendChild(frame);
    });

export default async (siteUrl: string): Promise<LoginResponse> => {
    const ticket = await requestTicket(siteUrl);
    await http.get('/sanctum/csrf-cookie');
    const { data } = await http.post('/auth/sso', { ticket });

    return { complete: data.data.complete, intended: data.data.intended || undefined };
};
