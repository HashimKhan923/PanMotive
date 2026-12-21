import { get } from '@/api/client';

/**
 * Stripe has taken the payment; our server hears about it a moment later. Waits for that (up to `max`
 * ms) so the buyer lands on a confirmation that already says "Paid". Returns false if it's still on its
 * way: the confirmation screen keeps checking.
 */
export async function waitUntilPaid(number: string, access?: string | null, max = 8000): Promise<boolean> {
  const until = Date.now() + max;
  while (Date.now() < until) {
    try {
      const s = await get<{ paid: boolean }>(`/orders/${number}/status`, access ? { access } : undefined);
      if (s.paid) return true;
    } catch {
      // A dropped connection here must not look like a failed payment: try again.
    }
    await new Promise((r) => setTimeout(r, 1200));
  }
  return false;
}
