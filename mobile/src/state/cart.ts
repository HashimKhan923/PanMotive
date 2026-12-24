import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query';

import { get } from '@/api/client';
import type { Cart } from '@/api/types';

export const CART_KEY = ['cart'] as const;

/** The cart, shared by every screen (tab badge, cart, checkout). */
export function useCart(params?: { coupon?: string | null; state?: string | null; speeds?: Record<number, string> }) {
  const speeds = params?.speeds && Object.keys(params.speeds).length ? params.speeds : null;
  return useQuery({
    queryKey: [...CART_KEY, params?.coupon ?? null, params?.state ?? null, ...(speeds ? [speeds] : [])],
    queryFn: ({ signal }) =>
      get<Cart>(
        '/cart',
        {
          coupon: params?.coupon ?? undefined,
          state: params?.state ?? undefined,
          // Delivery speed per store: speeds[<seller id>]=expedited
          ...Object.fromEntries(Object.entries(speeds ?? {}).map(([id, s]) => [`speeds[${id}]`, s])),
        },
        signal,
      ),
    staleTime: 15_000,
    // While a new state or coupon is priced, keep showing the last totals instead of $0.
    placeholderData: keepPreviousData,
  });
}

export function useCartCount(): number {
  return useCart().data?.count ?? 0;
}

/** After the server answers with a fresh cart (add / update / remove), show it everywhere at once. */
export function useSetCart() {
  const qc = useQueryClient();

  return (cart: Cart) => {
    qc.setQueryData([...CART_KEY, null, null], cart);
    void qc.invalidateQueries({ queryKey: CART_KEY, predicate: (q) => q.queryKey[1] !== null || q.queryKey[2] !== null || q.queryKey.length > 3 });
  };
}
