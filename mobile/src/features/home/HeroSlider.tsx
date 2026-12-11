import { Image } from 'expo-image';
import { LinearGradient } from 'expo-linear-gradient';
import { useEffect, useRef, useState } from 'react';
import { StyleSheet, View, useWindowDimensions } from 'react-native';
import { Gesture, GestureDetector } from 'react-native-gesture-handler';
import Animated, {
  Easing,
  interpolate,
  runOnJS,
  useAnimatedStyle,
  useReducedMotion,
  useSharedValue,
  withRepeat,
  withSequence,
  withTiming,
} from 'react-native-reanimated';

import type { Banner, Home } from '@/api/types';
import { openLink } from '@/nav/links';
import { haptic, Press } from '@/ui/Press';
import { GUTTER } from '@/ui/Section';
import { Text } from '@/ui/Text';
import { palette, radius } from '@/theme/tokens';

type Effect = 'cut' | 'zoom' | 'slide';
const EASE = Easing.bezier(0.65, 0, 0.35, 1);

/**
 * The homepage hero photos (Admin → Content → Homepage → hero slides), same as the website's right
 * half: the photo drifts slowly, changes on its own every few seconds with the admin's effect
 * (forward cut, fade and zoom, slide with depth, or a mix), and pauses while a finger is on it.
 */
export function HeroSlider({ slides, settings }: { slides: Banner[]; settings?: Home['hero']['slider'] }) {
  const { width } = useWindowDimensions();
  const reduced = useReducedMotion();
  const w = width - GUTTER * 2;
  const h = Math.round(w * 0.72);
  const ms = Math.max(3, Math.min(20, settings?.seconds ?? 6)) * 1000;
  const many = slides.length > 1;

  const [index, setIndex] = useState(0);
  const [prev, setPrev] = useState<number | null>(null);
  const [effect, setEffect] = useState<Effect>('cut');
  const [dir, setDir] = useState(1);
  const [paused, setPaused] = useState(false);
  const busy = useRef(false);
  const t = useSharedValue(1); // zoom/slide: 0 → 1 brings the new photo in
  const sweep = useSharedValue(0); // cut: 0 off left, 1 covering, 2 off right
  const fill = useSharedValue(0);
  const turn = useRef(0);

  const done = () => {
    busy.current = false;
    setPrev(null);
  };
  const go = (next: number, d = 1) => {
    if (busy.current || !many) return;
    const to = (next + slides.length) % slides.length;
    if (reduced) return setIndex(to);
    const mode = settings?.effect ?? 'cut';
    const fx: Effect = mode === 'mix' ? (['cut', 'zoom', 'slide'] as const)[turn.current++ % 3] : (mode as Effect);
    busy.current = true;
    setEffect(fx);
    setDir(d);
    if (fx === 'cut') {
      sweep.value = 0;
      sweep.value = withSequence(
        withTiming(1, { duration: 420, easing: EASE }, (f) => f && runOnJS(setIndex)(to)),
        withTiming(2, { duration: 460, easing: EASE }, (f) => f && runOnJS(done)()),
      );
      return;
    }
    setPrev(index);
    setIndex(to);
    t.value = 0;
    t.value = withTiming(1, { duration: fx === 'zoom' ? 900 : 760, easing: EASE }, (f) => f && runOnJS(done)());
  };

  // Autoplay: the active bar fills, then the next photo comes in.
  useEffect(() => {
    if (!many || paused || reduced) return;
    fill.value = 0;
    fill.value = withTiming(1, { duration: ms, easing: Easing.linear });
    const timer = setTimeout(() => go(index + 1), ms);
    return () => clearTimeout(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [index, paused, many, reduced, ms]);

  const swipe = Gesture.Pan()
    .activeOffsetX([-18, 18])
    .failOffsetY([-12, 12])
    .onBegin(() => runOnJS(setPaused)(true))
    .onEnd((e) => {
      if (Math.abs(e.translationX) > 44) {
        runOnJS(haptic)('selection');
        runOnJS(go)(e.translationX < 0 ? index + 1 : index - 1, e.translationX < 0 ? 1 : -1);
      }
    })
    .onFinalize(() => runOnJS(setPaused)(false));

  // The incoming photo (zoom / slide) and the one leaving.
  const incoming = useAnimatedStyle(() => {
    if (prev === null) return { opacity: 1, transform: [{ translateX: 0 }, { scale: 1 }] };
    return effect === 'zoom'
      ? { opacity: t.value, transform: [{ translateX: 0 }, { scale: interpolate(t.value, [0, 1], [1.12, 1]) }] }
      : { opacity: 1, transform: [{ translateX: (1 - t.value) * w * dir }, { scale: 1 }] };
  });
  const leaving = useAnimatedStyle(() =>
    effect === 'slide'
      ? { opacity: 1 - t.value * 0.6, transform: [{ translateX: -t.value * w * 0.3 * dir }, { scale: 1 - t.value * 0.08 }] }
      : { opacity: 1, transform: [{ translateX: 0 }, { scale: 1 }] },
  );

  // Forward-cut bands (16° lean), red leading charcoal — same as the website.
  const lean = Math.tan((16 * Math.PI) / 180) * (h / 2);
  const bandW = w + lean * 2 + 20;
  const cover = w / 2 - bandW / 2;
  const bandX = (p: number) => {
    'worklet';
    const q = Math.max(0, Math.min(2, p));
    return q <= 1 ? -bandW - lean + (bandW + lean + cover) * q : cover + (w + lean - cover) * (q - 1);
  };
  const charcoal = useAnimatedStyle(() => ({ transform: [{ translateX: sweep.value <= 0 || sweep.value >= 2 ? -9999 : bandX(sweep.value) }, { skewX: '-16deg' }] }));
  const red = useAnimatedStyle(() => ({ transform: [{ translateX: sweep.value <= 0 || sweep.value >= 2 ? -9999 : bandX(sweep.value + 0.12) }, { skewX: '-16deg' }] }));
  const fillStyle = useAnimatedStyle(() => ({ transform: [{ scaleX: fill.value }] }));

  if (!slides.length) return null;
  const s = slides[index];
  const link = s.button?.link ?? null;

  return (
    <GestureDetector gesture={swipe}>
      <View style={[styles.frame, { width: w, height: h, marginHorizontal: GUTTER }]} accessibilityRole="adjustable" accessibilityLabel={`Featured photos, ${index + 1} of ${slides.length}`}>
        {prev !== null && (
          <Animated.View style={[StyleSheet.absoluteFill, leaving]}>
            <Photo slide={slides[prev]} />
          </Animated.View>
        )}
        <Animated.View key={s.id} style={[StyleSheet.absoluteFill, incoming]}>
          <Press onPress={link ? () => openLink(link) : undefined} disabled={!link} scaleTo={0.99} haptic={false} style={StyleSheet.absoluteFill} accessibilityRole={link ? 'link' : 'image'} accessibilityLabel={s.title || 'Featured photo'}>
            <Photo slide={s} drift />
            {settings?.captions !== false && (s.title || s.subtitle) ? (
              <>
                <LinearGradient colors={['transparent', 'rgba(10,12,15,0.86)']} style={[StyleSheet.absoluteFill, { top: '40%' }]} />
                <View style={[styles.caption, { paddingBottom: many ? 40 : 18 }]}>
                  {s.eyebrow ? (
                    <Text variant="tiny" style={{ color: 'rgba(255,255,255,0.85)' }}>
                      {s.eyebrow}
                    </Text>
                  ) : null}
                  {s.title ? (
                    <Text variant="h2" style={{ color: '#fff' }} numberOfLines={2}>
                      {s.title}
                    </Text>
                  ) : null}
                  {s.subtitle ? (
                    <Text variant="small" style={{ color: 'rgba(255,255,255,0.82)' }} numberOfLines={2}>
                      {s.subtitle}
                    </Text>
                  ) : null}
                </View>
              </>
            ) : null}
          </Press>
        </Animated.View>

        {/* Angled red edge on the left, like the website hero's cut. */}
        <View pointerEvents="none" style={[styles.edge, { height: h * 1.2 }]} />

        <Animated.View pointerEvents="none" style={[styles.band, { width: bandW, height: h * 1.2, backgroundColor: palette.red }, red]} />
        <Animated.View pointerEvents="none" style={[styles.band, { width: bandW, height: h * 1.2, backgroundColor: palette.charcoal }, charcoal]} />

        {many && (
          <View style={styles.controls} pointerEvents="none">
            {slides.map((x, i) => (
              <View key={x.id} style={[styles.bar, { width: i === index ? 34 : 14 }]}>
                {i === index && <Animated.View style={[styles.barFill, fillStyle]} />}
              </View>
            ))}
            <Text variant="smallStrong" style={{ color: '#fff', fontSize: 11, marginLeft: 6 }}>
              {String(index + 1).padStart(2, '0')} / {String(slides.length).padStart(2, '0')}
            </Text>
          </View>
        )}
      </View>
    </GestureDetector>
  );
}

function Photo({ slide, drift }: { slide: Banner; drift?: boolean }) {
  const reduced = useReducedMotion();
  const zoom = useSharedValue(1);
  useEffect(() => {
    if (drift && !reduced) zoom.value = withRepeat(withTiming(1.1, { duration: 14000, easing: Easing.inOut(Easing.quad) }), -1, true);
  }, [drift, reduced, zoom]);
  const kenBurns = useAnimatedStyle(() => ({ transform: [{ scale: zoom.value }] }));

  return (
    <View style={[StyleSheet.absoluteFill, { backgroundColor: palette.charcoal, overflow: 'hidden' }]}>
      {slide.image ? (
        <Animated.View style={[StyleSheet.absoluteFill, kenBurns]}>
          <Image source={slide.image} style={StyleSheet.absoluteFill} contentFit="cover" transition={200} recyclingKey={String(slide.id)} />
        </Animated.View>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  frame: { borderRadius: radius.xl, overflow: 'hidden', backgroundColor: palette.charcoal },
  edge: { position: 'absolute', top: '-10%', left: -18, width: 26, backgroundColor: palette.red, transform: [{ skewX: '-12deg' }] },
  band: { position: 'absolute', top: '-10%', left: 0 },
  caption: { position: 'absolute', left: 20, right: 20, bottom: 0, gap: 4 },
  controls: {
    position: 'absolute',
    bottom: 12,
    right: 12,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 5,
    backgroundColor: 'rgba(0,0,0,0.42)',
    borderRadius: 999,
    paddingHorizontal: 11,
    paddingVertical: 7,
  },
  bar: { height: 4, borderRadius: 2, backgroundColor: 'rgba(255,255,255,0.3)', overflow: 'hidden' },
  barFill: { position: 'absolute', top: 0, left: 0, right: 0, bottom: 0, backgroundColor: '#fff', transformOrigin: 'left' },
});
