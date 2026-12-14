import * as Crypto from 'expo-crypto';
import * as WebBrowser from 'expo-web-browser';

import { API_URL } from '@/api/client';

const RETURN = 'panmotive://auth';

export type GoogleResult = { code: string; verifier: string } | { error: string } | null;

/**
 * "Continue with Google": runs the website's Google sign-in in a secure browser window. It ends at
 * panmotive://auth?code=…, and only this phone holds the secret needed to swap that code for a
 * sign-in (POST /auth/google/exchange). Returns null when the shopper closes the window.
 */
export async function googleBrowserSignIn(): Promise<GoogleResult> {
  const verifier = `${Crypto.randomUUID()}${Crypto.randomUUID()}`.replace(/-/g, '');
  const challenge = await Crypto.digestStringAsync(Crypto.CryptoDigestAlgorithm.SHA256, verifier);
  const site = API_URL.replace(/\/api\/shop\/v1\/?$/, '');

  const r = await WebBrowser.openAuthSessionAsync(`${site}/auth/google?app=1&challenge=${challenge}`, RETURN);
  if (r.type !== 'success') return null;

  const q = new URLSearchParams(r.url.split('?')[1] ?? '');
  const code = q.get('code');
  if (code) return { code, verifier };

  return { error: q.get('error') || 'Google sign-in was cancelled.' };
}
