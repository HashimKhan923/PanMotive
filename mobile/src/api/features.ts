import { useQuery } from '@tanstack/react-query';

import { get } from '@/api/client';

/** Which parts of the shop the admin has switched on (GET /features). */
export type Features = { checkout: boolean; plus: boolean; guides: boolean; seller_signups: boolean };

/** Until the answer arrives everything counts as on, so nothing flickers away on a slow connection. */
export function useFeatures(): Features {
  const q = useQuery({ queryKey: ['features'], queryFn: () => get<Features>('/features'), staleTime: 5 * 60_000 });
  return q.data ?? { checkout: true, plus: true, guides: true, seller_signups: true };
}
