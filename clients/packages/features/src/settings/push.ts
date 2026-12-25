import { useCallback, useEffect, useState } from 'react';

export type PushState = 'unsupported' | 'ios-install' | 'blocked' | 'off' | 'on' | 'busy';

const xsrf = async (): Promise<string> => {
  const read = () => document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1];
  if (!read()) await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
  return decodeURIComponent(read() ?? '');
};

const send = async (method: 'POST' | 'DELETE', body: unknown) => {
  const r = await fetch('/push/subscriptions', {
    method,
    credentials: 'include',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': await xsrf() },
    body: JSON.stringify(body),
  });
  if (!r.ok) throw new Error('push');
};

const keyBytes = (base64: string) => {
  const pad = '='.repeat((4 - (base64.length % 4)) % 4);
  const raw = atob((base64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
  return Uint8Array.from(raw, (c) => c.charCodeAt(0));
};

const supported = () => typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
const iosBrowser = () => /iP(hone|ad|od)/.test(navigator.userAgent) && !(window.matchMedia?.('(display-mode: standalone)').matches);

/** Web push for this device, using the same worker and endpoint as the original app. */
export function usePush(publicKey: string | null | undefined) {
  const [state, setState] = useState<PushState>('busy');

  const refresh = useCallback(async () => {
    if (!supported() || !publicKey) return setState(iosBrowser() ? 'ios-install' : 'unsupported');
    if (Notification.permission === 'denied') return setState('blocked');
    const reg = await navigator.serviceWorker.getRegistration('/');
    const sub = reg ? await reg.pushManager.getSubscription() : null;
    setState(sub ? 'on' : 'off');
  }, [publicKey]);

  useEffect(() => {
    void refresh();
  }, [refresh]);

  /** @returns whether it is on now */
  const enable = useCallback(async (): Promise<boolean> => {
    if (!publicKey) return false;
    setState('busy');
    try {
      if ((await Notification.requestPermission()) !== 'granted') {
        await refresh();
        return false;
      }
      await navigator.serviceWorker.register('/push-sw.js', { scope: '/' });
      const reg = await navigator.serviceWorker.ready;
      const sub = (await reg.pushManager.getSubscription()) ?? (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(publicKey) }));
      const json = sub.toJSON();
      await send('POST', { endpoint: json.endpoint, keys: json.keys, content_encoding: (PushManager as unknown as { supportedContentEncodings?: string[] }).supportedContentEncodings?.[0] ?? 'aes128gcm' });
      setState('on');
      return true;
    } catch {
      await refresh();
      return false;
    }
  }, [publicKey, refresh]);

  const disable = useCallback(async () => {
    setState('busy');
    try {
      const reg = await navigator.serviceWorker.getRegistration('/');
      const sub = reg ? await reg.pushManager.getSubscription() : null;
      if (sub) {
        await send('DELETE', { endpoint: sub.endpoint });
        await sub.unsubscribe();
      }
    } finally {
      await refresh();
    }
  }, [refresh]);

  return { state, enable, disable };
}
