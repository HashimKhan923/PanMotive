import { useEffect, useRef, useState } from 'react';

/**
 * Whether to show the loading shapes. True while loading, and until the shapes have been up for a short
 * moment, so a fast answer fades in instead of flashing. Content already on the phone (going back to a
 * screen) shows straight away.
 */
export function useSoftLoading(loading: boolean, min = 450): boolean {
  const [held, setHeld] = useState(loading);
  const since = useRef(0);

  useEffect(() => {
    if (loading) {
      since.current = Date.now();
      setHeld(true);
      return;
    }
    const t = setTimeout(() => setHeld(false), Math.max(0, min - (Date.now() - since.current)));
    return () => clearTimeout(t);
  }, [loading, min]);

  return loading || held;
}
