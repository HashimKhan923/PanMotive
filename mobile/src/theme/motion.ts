import { Easing, ReduceMotion, type WithTimingConfig } from 'react-native-reanimated';

/**
 * One calm motion language for the whole app (owner, 2026-12-12: no bouncing, popping, spinning or
 * confetti; it should feel like a professional parts store). Everything is ease-out timing with no
 * overshoot: short fades and small slides only. Reduce Motion (phone setting) is respected everywhere:
 * ReduceMotion.System makes Reanimated jump straight to the end. Don't add springs back.
 */
/** The website's signature ease: cubic-bezier(.22, 1, .36, 1) (expo-out-like). */
export const easeOut = Easing.bezier(0.22, 1, 0.36, 1);
export const easeInOut = Easing.bezier(0.65, 0, 0.35, 1);

export const timing = {
  fast: { duration: 180, easing: easeOut, reduceMotion: ReduceMotion.System } satisfies WithTimingConfig,
  base: { duration: 320, easing: easeOut, reduceMotion: ReduceMotion.System } satisfies WithTimingConfig,
  slow: { duration: 560, easing: easeOut, reduceMotion: ReduceMotion.System } satisfies WithTimingConfig,
  cut: { duration: 620, easing: easeInOut, reduceMotion: ReduceMotion.System } satisfies WithTimingConfig,
};

/** Stagger between items appearing in a list or grid (ms). */
export const STAGGER = 55;
