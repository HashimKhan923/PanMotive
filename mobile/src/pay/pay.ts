import * as WebBrowser from 'expo-web-browser';

export type Payment = { client_secret: string; publishable_key: string; merchant_name: string; amount: number };
export type PayResult = 'paid' | 'cancelled' | { error: string };
export type Billing = { name: string; line1: string; line2?: string; city: string; state: string; postal_code: string };
/** onReady runs just before the payment sheet opens. */
export type PayOptions = { billing?: Billing; orderNumber?: string; onReady?: () => Promise<void> };

/**
 * Web preview only (the phone apps use pay.native.ts with Stripe's native sheet). There's no native
 * payment sheet in a browser, so the order is finished on the website.
 */
export async function pay(_payment: Payment, { orderNumber }: PayOptions = {}): Promise<PayResult> {
  if (orderNumber) {
    await WebBrowser.openBrowserAsync(`https://panmotive.com/orders/${orderNumber}/pay`);
    return 'cancelled';
  }
  return { error: 'Payments run in the Panmotive app on your phone.' };
}
