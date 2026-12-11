import { type ReactNode, useEffect, useMemo, useState } from 'react';
import { StyleSheet, View, useWindowDimensions } from 'react-native';
import Animated, {
  FadeInRight,
  useAnimatedScrollHandler,
  useAnimatedStyle,
  useSharedValue,
  withDelay,
  withRepeat,
  withSequence,
  withTiming,
} from 'react-native-reanimated';

import type { ProductCard as Card } from '@/api/types';
import { Icon } from '@/ui/Icon';
import { Press } from '@/ui/Press';
import { ProductCard } from '@/ui/ProductCard';
import { CardSkeleton } from '@/ui/Skeleton';
import { Text } from '@/ui/Text';
import { useTheme } from '@/theme/theme';
import { easeOut } from '@/theme/motion';
import { palette, radius, space } from '@/theme/tokens';

export const GUTTER = 16;

/** A section heading with the brand's short red forward-cut bar above it (website .pm-cut-bar). */
export function SectionTitle({ title, subtitle, action, onAction }: { title: string; subtitle?: string; action?: string; onAction?: () => void }) {
  return (
    <View style={styles.head}>
      <View style={{ flex: 1 }}>
        <View style={styles.cutBar} />
        <Text variant="h2">{title}</Text>
        {subtitle ? (
          <Text variant="small" tone="muted" style={{ marginTop: 2 }}>
            {subtitle}
          </Text>
        ) : null}
      </View>
      {action && onAction ? (
        <Press onPress={onAction} haptic="selection" style={styles.action} accessibilityLabel={action}>
          <Text variant="smallStrong" style={{ textDecorationLine: 'underline' }}>
            {action}
          </Text>
          <Icon name="arrow-right" size={16} />
        </Press>
      ) : null}
    </View>
  );
}

/** How many products a rail shows before its "Show more" card. */
export const RAIL_MAX = 10;
const RAIL_GAP = 12;

type RailItem = Card | { more: true };

/**
 * A one-row product slider: up to 10 cards that snap into place one by one, then a "Show more" card
 * that opens the full list. A thin progress bar under it follows the swipe.
 */
export function ProductRail({
  products,
  loading,
  onMore,
  moreLabel = 'Show more',
  moreHint,
}: {
  products?: Card[];
  loading?: boolean;
  onMore?: () => void;
  moreLabel?: string;
  moreHint?: string;
}) {
  const { width } = useWindowDimensions();
  const cardW = Math.min(200, Math.round((width - GUTTER * 2 - RAIL_GAP) / 2.2));
  const x = useSharedValue(0);
  const [viewW, setViewW] = useState(width);
  const [contentW, setContentW] = useState(width);
  const onScroll = useAnimatedScrollHandler((e) => {
    x.value = e.contentOffset.x;
  });

  const items = useMemo<RailItem[]>(() => {
    const list: RailItem[] = (products ?? []).slice(0, RAIL_MAX);
    return onMore && list.length ? [...list, { more: true }] : list;
  }, [products, onMore]);

  const track = Math.max(1, contentW - viewW);
  const thumbShare = Math.min(1, viewW / Math.max(contentW, 1));
  const thumb = useAnimatedStyle(() => {
    const p = Math.max(0, Math.min(1, x.value / track));
    return { width: `${thumbShare * 100}%`, transform: [{ translateX: p * (1 - thumbShare) * (viewW - GUTTER * 2) }] };
  });

  if (loading && !products) {
    return (
      <View style={{ flexDirection: 'row', gap: RAIL_GAP, paddingHorizontal: GUTTER, overflow: 'hidden' }}>
        <CardSkeleton width={cardW} />
        <CardSkeleton width={cardW} />
        <CardSkeleton width={cardW} />
      </View>
    );
  }
  if (!items.length) return null;

  return (
    <View>
      <Animated.FlatList
        horizontal
        data={items}
        keyExtractor={(it) => ('more' in it ? 'more' : String(it.id))}
        showsHorizontalScrollIndicator={false}
        contentContainerStyle={{ paddingHorizontal: GUTTER, gap: RAIL_GAP }}
        snapToInterval={cardW + RAIL_GAP}
        snapToAlignment="start"
        decelerationRate="fast"
        disableIntervalMomentum
        onScroll={onScroll}
        scrollEventThrottle={16}
        onLayout={(e) => setViewW(e.nativeEvent.layout.width)}
        onContentSizeChange={(w) => setContentW(w)}
        initialNumToRender={4}
        renderItem={({ item, index }) =>
          'more' in item ? (
            <MoreCard width={cardW} label={moreLabel} hint={moreHint ?? "See the full list"} onPress={onMore!} />
          ) : (
            <ProductCard product={item} width={cardW} index={index} />
          )
        }
      />
      {contentW > viewW + 4 ? (
        <View style={styles.progress}>
          <Animated.View style={[styles.progressThumb, thumb]} />
        </View>
      ) : null}
    </View>
  );
}

/** The last card of a rail: charcoal with the brand's red forward cut, an arrow that nudges forward. */
function MoreCard({ width, label, hint, onPress }: { width: number; label: string; hint: string; onPress: () => void }) {
  const nudge = useSharedValue(0);
  useEffect(() => {
    nudge.value = withRepeat(withSequence(withTiming(1, { duration: 650, easing: easeOut }), withTiming(0, { duration: 650, easing: easeOut }), withDelay(900, withTiming(0, { duration: 0 }))), -1);
  }, [nudge]);
  const arrow = useAnimatedStyle(() => ({ transform: [{ translateX: nudge.value * 6 }] }));

  return (
    <Animated.View entering={FadeInRight.delay(260).springify().damping(18)} style={{ width, flex: 1 }}>
      <Press onPress={onPress} scaleTo={0.96} haptic="selection" accessibilityRole="button" accessibilityLabel={label} style={{ flex: 1 }}>
        <View style={styles.more}>
          <View style={styles.moreCut} />
          <View style={styles.moreCut2} />
          <View style={{ flex: 1, justifyContent: 'space-between', padding: 16, paddingTop: 18 }}>
            <View style={styles.moreBtn}>
              <Animated.View style={arrow}>
                <Icon name="arrow-right" size={24} color="#fff" />
              </Animated.View>
            </View>
            <View style={{ gap: 4 }}>
              <View style={styles.moreBar} />
              <Text variant="h3" style={{ color: '#fff' }}>
                {label}
              </Text>
              <Text variant="small" style={{ color: 'rgba(255,255,255,0.72)' }} numberOfLines={3}>
                {hint}
              </Text>
            </View>
          </View>
        </View>
      </Press>
    </Animated.View>
  );
}

/** A two-column grid of product cards (inside a ScrollView). */
export function ProductGrid({ products, loading, count = 4 }: { products?: Card[]; loading?: boolean; count?: number }) {
  const { width } = useWindowDimensions();
  const cardW = Math.floor((width - GUTTER * 2 - 12) / 2);

  return (
    <View style={styles.grid}>
      {loading && !products
        ? Array.from({ length: count }).map((_, i) => <CardSkeleton key={i} width={cardW} />)
        : products?.map((p, i) => <ProductCard key={p.id} product={p} width={cardW} index={i} />)}
    </View>
  );
}

/** Space between sections, and the padding that keeps content clear of the floating tab bar. */
export function Gap({ size = space.xxxl }: { size?: number }) {
  return <View style={{ height: size }} />;
}

export function Empty({ icon, title, body, children }: { icon: string; title: string; body?: string; children?: ReactNode }) {
  const { c } = useTheme();

  return (
    <View style={styles.empty}>
      <View style={[styles.emptyIcon, { backgroundColor: c.surface2 }]}>
        <Icon name={icon} size={32} color={c.muted} />
      </View>
      <Text variant="h3" center>
        {title}
      </Text>
      {body ? (
        <Text variant="small" tone="muted" center style={{ maxWidth: 280 }}>
          {body}
        </Text>
      ) : null}
      {children}
    </View>
  );
}

const styles = StyleSheet.create({
  head: { flexDirection: 'row', alignItems: 'flex-end', paddingHorizontal: GUTTER, marginBottom: 14 },
  cutBar: { width: 44, height: 6, backgroundColor: palette.red, transform: [{ skewX: '-16deg' }], marginBottom: 10, marginLeft: 2 },
  action: { flexDirection: 'row', alignItems: 'center', gap: 4, paddingVertical: 6 },
  progress: { height: 3, borderRadius: 2, marginHorizontal: GUTTER, marginTop: 14, backgroundColor: 'rgba(127,134,146,0.22)', overflow: 'hidden' },
  progressThumb: { height: 3, borderRadius: 2, backgroundColor: palette.red },
  more: { flex: 1, minHeight: 220, borderRadius: radius.lg, overflow: 'hidden', backgroundColor: palette.charcoal, borderWidth: 1, borderColor: '#3E4652' },
  moreCut: { position: 'absolute', top: -30, right: -34, width: 64, height: 150, backgroundColor: palette.red, transform: [{ skewX: '-16deg' }] },
  moreCut2: { position: 'absolute', top: -30, right: 40, width: 9, height: 120, backgroundColor: palette.red, opacity: 0.5, transform: [{ skewX: '-16deg' }] },
  moreBar: { width: 28, height: 4, backgroundColor: palette.red, transform: [{ skewX: '-16deg' }], marginBottom: 8, marginLeft: 1 },
  moreBtn: { width: 56, height: 56, borderRadius: 28, backgroundColor: palette.red, alignItems: 'center', justifyContent: 'center' },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 12, paddingHorizontal: GUTTER },
  empty: { alignItems: 'center', gap: 10, paddingVertical: 48, paddingHorizontal: 24 },
  emptyIcon: { width: 72, height: 72, borderRadius: 36, alignItems: 'center', justifyContent: 'center', marginBottom: 6 },
});
