import { FlashList } from '@shopify/flash-list';
import { useInfiniteQuery } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { ScrollView, StyleSheet, TextInput, View } from 'react-native';
import Animated, { FadeInDown } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { get } from '@/api/client';
import type { PageMeta } from '@/api/types';
import { Button } from '@/ui/Button';
import { Icon } from '@/ui/Icon';
import { LazyImage } from '@/ui/LazyImage';
import { Press } from '@/ui/Press';
import { money } from '@/ui/Price';
import { Empty, GUTTER } from '@/ui/Section';
import { Skeleton } from '@/ui/Skeleton';
import { Text } from '@/ui/Text';
import { STAGGER, easeOut } from '@/theme/motion';
import { useTheme } from '@/theme/theme';
import { font, palette, radius } from '@/theme/tokens';
import { useSoftLoading } from '@/ui/useSoftLoading';

export type OrderRow = { number: string; status: string; status_label: string; total: number; placed_at: string; items_count: number; summary?: string; images: string[]; progress: number };

const STEPS = ['Placed', 'Paid', 'Shipped', 'Delivered'];

// Same filters as the website's order list (Storefront\OrderController::FILTERS).
const FILTERS = [
  { key: 'all', label: 'All' },
  { key: 'open', label: 'In progress' },
  { key: 'delivered', label: 'Delivered' },
  { key: 'returns', label: 'Returns' },
  { key: 'cancelled', label: 'Cancelled' },
];

export default function OrdersScreen() {
  const { c } = useTheme();
  const insets = useSafeAreaInsets();
  const [filter, setFilter] = useState('all');
  const [text, setText] = useState('');
  const [term, setTerm] = useState('');
  // Search as you type, but wait for a short pause first.
  useEffect(() => {
    const t = setTimeout(() => setTerm(text.trim()), 350);
    return () => clearTimeout(t);
  }, [text]);
  const narrowed = filter !== 'all' || term !== '';
  const q = useInfiniteQuery({
    queryKey: ['orders', filter, term],
    initialPageParam: 1,
    queryFn: ({ pageParam }) => get<{ orders: OrderRow[]; meta: PageMeta }>('/orders', { page: pageParam, ...(filter !== 'all' ? { filter } : {}), ...(term ? { q: term } : {}) }),
    getNextPageParam: (last) => (last.meta.page < last.meta.last_page ? last.meta.page + 1 : undefined),
  });
  const loading = useSoftLoading(q.isLoading);
  const orders = useMemo(() => q.data?.pages.flatMap((p) => p.orders) ?? [], [q.data]);

  return (
    <View style={{ flex: 1, backgroundColor: c.bg, paddingTop: insets.top }}>
      <View style={styles.top}>
        <Press onPress={() => router.back()} style={styles.iconBtn} accessibilityLabel="Back">
          <Icon name="arrow-left" size={22} />
        </Press>
        <Text variant="h3">Orders</Text>
        <View style={styles.iconBtn} />
      </View>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ flexGrow: 0 }} contentContainerStyle={styles.chips}>
        {FILTERS.map((f) => {
          const on = filter === f.key;
          return (
            <Press key={f.key} onPress={() => setFilter(f.key)} style={[styles.chip, { borderColor: on ? c.fg : c.line, backgroundColor: on ? c.fg : 'transparent' }]} accessibilityState={{ selected: on }}>
              <Text variant="smallStrong" style={{ color: on ? c.bg : c.fg }}>
                {f.label}
              </Text>
            </Press>
          );
        })}
      </ScrollView>
      <View style={{ paddingHorizontal: GUTTER, paddingBottom: 4 }}>
        <View style={[styles.search, { backgroundColor: c.surface, borderColor: text ? palette.red : c.line }]}>
          <Icon name="search" size={18} color={c.muted} />
          <TextInput
            value={text}
            onChangeText={setText}
            returnKeyType="search"
            placeholder="Order number or part"
            placeholderTextColor={c.muted}
            autoCorrect={false}
            autoCapitalize="none"
            accessibilityLabel="Search orders"
            style={{ flex: 1, color: c.fg, fontFamily: font.regular, fontSize: 16, outlineStyle: 'none' } as object}
          />
          {text ? (
            <Press onPress={() => setText('')} style={{ padding: 4 }} accessibilityLabel="Clear search">
              <Icon name="x" size={16} color={c.muted} />
            </Press>
          ) : null}
        </View>
      </View>
      {loading ? (
        <View style={{ padding: GUTTER, gap: 12 }}>
          {[0, 1, 2].map((i) => (
            <Skeleton key={i} height={140} radius={radius.lg} />
          ))}
        </View>
      ) : (
        <FlashList
          data={orders}
          keyExtractor={(o) => o.number}
          contentContainerStyle={{ padding: GUTTER, paddingBottom: insets.bottom + 40 }}
          onEndReached={() => q.hasNextPage && void q.fetchNextPage()}
          onRefresh={() => void q.refetch()}
          refreshing={q.isRefetching}
          keyboardShouldPersistTaps="handled"
          ListEmptyComponent={
            narrowed ? (
              <Empty icon="search" title="No matching orders" body="Try another filter or search.">
                <Button
                  title="Show all orders"
                  kind="outline"
                  onPress={() => {
                    setFilter('all');
                    setText('');
                  }}
                />
              </Empty>
            ) : (
              <Empty icon="package" title="No orders yet" body="When you buy a part, you can follow it here from payment to your door.">
                <Button title="Start shopping" onPress={() => router.navigate('/shop')} />
              </Empty>
            )
          }
          renderItem={({ item: o, index }) => (
            <Animated.View entering={FadeInDown.delay(Math.min(index, 8) * STAGGER).duration(320).easing(easeOut)} style={{ marginBottom: 12 }}>
              <Press onPress={() => router.push({ pathname: '/order/[number]', params: { number: o.number } })} scaleTo={0.98} style={[styles.card, { backgroundColor: c.surface, borderColor: c.line }]}>
                <View style={styles.head}>
                  <View style={{ flex: 1, minWidth: 0 }}>
                    <Text variant="bodyStrong">{o.number}</Text>
                    <Text variant="small" tone="muted">
                      {new Date(o.placed_at).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })} · {o.items_count} {o.items_count === 1 ? 'item' : 'items'}
                    </Text>
                    {o.summary ? (
                      <Text variant="small" numberOfLines={1} style={{ marginTop: 2 }}>
                        {o.summary}
                      </Text>
                    ) : null}
                  </View>
                  <View style={{ alignItems: 'flex-end', gap: 4 }}>
                    <Text variant="bodyStrong">{money(o.total)}</Text>
                    <View style={[styles.status, { backgroundColor: o.status === 'placed' ? 'rgba(229,27,43,0.12)' : c.surface2 }]}>
                      <Text variant="smallStrong" style={{ fontSize: 12 }}>
                        {o.status_label}
                      </Text>
                    </View>
                  </View>
                </View>
                <View style={{ flexDirection: 'row', gap: 6, marginTop: 12 }}>
                  {o.images.map((u, i) => (
                    <LazyImage key={i} source={u} style={[styles.thumb, { backgroundColor: c.surface2 }]} contentFit="cover" />
                  ))}
                </View>
                {o.status === 'cancelled' ? null : (
                <View style={styles.steps}>
                  {STEPS.map((s, i) => {
                    const done = o.progress > i;
                    return (
                      <View key={s} style={{ flex: 1 }}>
                        <View style={[styles.seg, { backgroundColor: done ? palette.red : c.surface2 }]} />
                        <Text variant="small" style={{ fontSize: 10.5, marginTop: 4, color: done ? c.fg : c.muted }}>
                          {s}
                        </Text>
                      </View>
                    );
                  })}
                </View>
                )}
              </Press>
            </Animated.View>
          )}
        />
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  top: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 8, height: 52 },
  iconBtn: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  card: { borderWidth: 1, borderRadius: radius.lg, padding: 14 },
  head: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-start', gap: 12 },
  chips: { gap: 8, paddingHorizontal: GUTTER, paddingVertical: 8 },
  chip: { flexDirection: 'row', alignItems: 'center', borderWidth: 1.5, borderRadius: radius.pill, paddingHorizontal: 12, height: 34 },
  search: { flexDirection: 'row', alignItems: 'center', gap: 8, borderWidth: 1, borderRadius: radius.md, paddingHorizontal: 12, height: 44 },
  thumb: { width: 48, height: 48, borderRadius: 10 },
  steps: { flexDirection: 'row', gap: 4, marginTop: 14 },
  seg: { height: 4, borderRadius: 2, transform: [{ skewX: '-16deg' }] },
  status: { borderRadius: 999, paddingHorizontal: 10, paddingVertical: 3 },
});
