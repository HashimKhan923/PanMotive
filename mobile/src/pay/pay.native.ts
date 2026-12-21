import { initPaymentSheet, initStripe, presentPaymentSheet } from '@stripe/stripe-react-native';

export type Payment = { client_secret: string; publishable_key: string; merchant_name: string; amount: number };
export type PayResult = 'paid' | 'cancelled' | { error: string };
export type Billing = { name: string; line1: string; line2?: string; city: string; state: string; postal_code: string };
/** onReady runs just before the payment sheet opens. */
export type PayOptions = { billing?: Billing; orderNumber?: string; onReady?: () => Promise<void> };

let initialisedWith: string | null = null;

/**
 * Takes the payment with Stripe's native payment sheet: saved cards, Apple Pay on iPhone and Google Pay
 * on Android. The order is only marked paid when Stripe tells our server (webhook); the app then waits
 * for that on the confirmation screen.
 */
export async function pay(payment: Payment, { billing, onReady }: PayOptions = {}): Promise<PayResult> {
  if (initialisedWith !== payment.publishable_key) {
    await initStripe({ publishableKey: payment.publishable_key, merchantIdentifier: 'merchant.com.panmotive.app', urlScheme: 'panmotive' });
    initialisedWith = payment.publishable_key;
  }

  const init = await initPaymentSheet({
    paymentIntentClientSecret: payment.client_secret,
    merchantDisplayName: payment.merchant_name || 'Panmotive',
    returnURL: 'panmotive://stripe-redirect',
    applePay: { merchantCountryCode: 'US' },
    googlePay: { merchantCountryCode: 'US', currencyCode: 'USD', testEnv: payment.publishable_key.startsWith('pk_test') },
    // The billing address from checkout, so it isn't typed twice.
    defaultBillingDetails: billing
      ? { name: billing.name, address: { line1: billing.line1, line2: billing.line2 || undefined, city: billing.city, state: billing.state, postalCode: billing.postal_code, country: 'US' } }
      : undefined,
    appearance: {
      colors: { primary: '#E51B2B', background: '#15191E', componentBackground: '#222830', componentBorder: '#3E4652', componentDivider: '#3E4652', primaryText: '#FFFFFF', secondaryText: '#C6CBD2', componentText: '#FFFFFF', placeholderText: '#7D8798', icon: '#C6CBD2' },
      shapes: { borderRadius: 12 },
      primaryButton: { colors: { background: '#E51B2B', text: '#FFFFFF' }, shapes: { borderRadius: 12 } },
    },
  });
  if (init.error) return { error: init.error.message };

  await onReady?.();
  const result = await presentPaymentSheet();
  if (result.error) return result.error.code === 'Canceled' ? 'cancelled' : { error: result.error.message };

  return 'paid';
}
