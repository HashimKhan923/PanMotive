/**
 * US phone numbers only (we deliver inside the US). Typing is reduced to digits and shown as
 * (555) 123-4567; the server checks the same rule (CheckoutService::isUsPhone).
 */
export function formatUsPhone(value: string | null | undefined): string {
  let d = String(value ?? '').replace(/\D/g, '');
  if (d.length > 10 && d[0] === '1') d = d.slice(1);
  d = d.slice(0, 10);
  if (d.length < 4) return d.length ? `(${d}` : '';
  if (d.length < 7) return `(${d.slice(0, 3)}) ${d.slice(3)}`;
  return `(${d.slice(0, 3)}) ${d.slice(3, 6)}-${d.slice(6)}`;
}
