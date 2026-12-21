import { useEffect } from 'react';
import { ActivityIndicator, BackHandler, StyleSheet, View } from 'react-native';
import Animated, { FadeIn, FadeOut, useAnimatedStyle, useSharedValue, withTiming } from 'react-native-reanimated';
import { create } from 'zustand';

import { easeOut, timing } from '@/theme/motion';
import { useTheme } from '@/theme/theme';
import { palette } from '@/theme/tokens';
import { Icon } from '@/ui/Icon';
import { Logo } from '@/ui/Logo';
import { Text } from '@/ui/Text';

/**
 * The full-screen "we're working on it" screen for placing an order and paying. It lists the real steps
 * and ticks each one off when it has actually finished. A step stays up long enough to be read, so a
 * fast connection doesn't make a payment feel like nothing happened.
 */
type State = { visible: boolean; title: string; steps: string[]; current: number; since: number };

const useProcessing = create<State>(() => ({ visible: false, title: '', steps: [], current: 0, since: 0 }));

/** The least time a step stays on screen (ms). */
const STEP_MS = 900;
const sleep = (ms: number) => new Promise<void>((done) => setTimeout(done, ms));
const settle = () => sleep(Math.max(0, STEP_MS - (Date.now() - useProcessing.getState().since)));

export const processing = {
  start(title: string, steps: string[]) {
    useProcessing.setState({ visible: true, title, steps, current: 0, since: Date.now() });
  },
  /** The current step is done: tick it and move to the next. */
  async next() {
    await settle();
    useProcessing.setState((s) => ({ current: s.current + 1, since: Date.now() }));
  },
  /** Everything is done: tick the last step and leave a moment to see it. */
  async finish() {
    await settle();
    useProcessing.setState((s) => ({ current: s.steps.length, since: Date.now() }));
    await sleep(500);
  },
  /** Something needs the buyer's attention: close, but never as a split-second flash. */
  async stop() {
    await settle();
    useProcessing.setState({ visible: false });
  },
  hide() {
    useProcessing.setState({ visible: false });
  },
};

export function ProcessingOverlay() {
  const { c } = useTheme();
  const { visible, title, steps, current } = useProcessing();
  const p = useSharedValue(0);

  // Leaving halfway through a payment only causes confusion: the back button waits until we're done.
  useEffect(() => {
    if (!visible) return;
    const sub = BackHandler.addEventListener('hardwareBackPress', () => true);
    return () => sub.remove();
  }, [visible]);

  useEffect(() => {
    if (!visible) {
      p.value = 0;
      return;
    }
    p.value = withTiming(Math.min(1, (current + (current < steps.length ? 0.5 : 0)) / Math.max(1, steps.length)), timing.slow);
  }, [visible, current, steps.length, p]);
  const bar = useAnimatedStyle(() => ({ width: `${p.value * 100}%` }));

  if (!visible) return null;

  return (
    <Animated.View
      entering={FadeIn.duration(220).easing(easeOut)}
      exiting={FadeOut.duration(220).easing(easeOut)}
      style={[StyleSheet.absoluteFill, styles.screen, { backgroundColor: c.bg }]}
      accessibilityViewIsModal
      accessibilityLiveRegion="polite">
      <Logo variant="symbol" height={40} />
      <Text variant="h2" center style={{ marginTop: 24 }}>
        {title}
      </Text>
      <Text variant="small" tone="muted" center style={{ marginTop: 4 }}>
        Please keep the app open.
      </Text>
      <View style={[styles.track, { backgroundColor: c.surface2 }]}>
        <Animated.View style={[styles.fill, bar]} />
      </View>
      <View style={styles.steps}>
        {steps.map((s, i) => (
          <View key={s} style={styles.step}>
            <View style={[styles.dot, { borderColor: i < current ? palette.red : c.line, backgroundColor: i < current ? palette.red : 'transparent' }]}>
              {i < current ? (
                <Animated.View entering={FadeIn.duration(220)}>
                  <Icon name="check" size={14} color="#fff" strokeWidth={3} />
                </Animated.View>
              ) : i === current ? (
                <ActivityIndicator size="small" color={c.fg} style={{ transform: [{ scale: 0.75 }] }} />
              ) : null}
            </View>
            <Text variant={i === current ? 'bodyStrong' : 'body'} tone={i > current ? 'muted' : 'fg'}>
              {s}
            </Text>
          </View>
        ))}
      </View>
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  screen: { alignItems: 'center', justifyContent: 'center', padding: 32 },
  track: { width: 260, height: 4, borderRadius: 2, overflow: 'hidden', marginTop: 24, marginBottom: 28 },
  fill: { height: 4, borderRadius: 2, backgroundColor: palette.red },
  steps: { width: 260, gap: 16 },
  step: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  dot: { width: 26, height: 26, borderRadius: 13, borderWidth: 1.5, alignItems: 'center', justifyContent: 'center' },
});
