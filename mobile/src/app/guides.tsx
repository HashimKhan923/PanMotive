import { FlashList } from '@shopify/flash-list';
import { useInfiniteQuery } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useMemo } from 'react';
import { StyleSheet, View } from 'react-native';
import Animated, { FadeInDown } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { get } from '@/api/client';
import type { PageMeta } from '@/api/types';
import { Icon } from '@/ui/Icon';
import { LazyImage } from '@/ui/LazyImage';
import { Press } from '@/ui/Press';
import { Empty, GUTTER } from '@/ui/Section';
import { Skeleton } from '@/ui/Skeleton';
import { Text } from '@/ui/Text';
import { STAGGER, easeOut } from '@/theme/motion';
import { useTheme } from '@/theme/theme';
import { radius } from '@/theme/tokens';
import { useSoftLoading } from '@/ui/useSoftLoading';

export type GuideCard = { slug: string; title: string; excerpt: string | null; cover: string | null; minutes: number; published_at: string | null };

/** Buying guides: the same how-to articles as panmotive.com/guides. */
export default function GuidesScreen() {
  const { c } = useTheme();
  const insets = useSafeAreaInsets();
  const q = useInfiniteQuery({
    queryKey: ['guides'],
    initialPageParam: 1,
    queryFn: ({ pageParam }) => get<{ guides: GuideCard[]; meta: PageMeta }>('/guides', { page: pageParam }),
    getNextPageParam: (last) => (last.meta.page < last.meta.last_page ? last.meta.page + 1 : undefined),
  });
  const loading = useSoftLoading(q.isLoading);
  const guides = useMemo(() => q.data?.pages.flatMap((p) => p.guides) ?? [], [q.data]);

  return (
    <View style={{ flex: 1, backgroundColor: c.bg, paddingTop: insets.top }}>
      <View style={styles.top}>
        <Press onPress={() => router.back()} style={styles.iconBtn} accessibilityLabel="Back">
          <Icon name="arrow-left" size={22} />
        </Press>
        <Text variant="h3">Buying guides</Text>
        <View style={styles.iconBtn} />
      </View>
      {loading ? (
        <View style={{ padding: GUTTER, gap: 12 }}>
          {[0, 1, 2].map((i) => (
            <Skeleton key={i} height={240} radius={radius.lg} />
          ))}
        </View>
      ) : (
        <FlashList
          data={guides}
          keyExtractor={(g) => g.slug}
          contentContainerStyle={{ padding: GUTTER, paddingBottom: insets.bottom + 40 }}
          onEndReached={() => q.hasNextPage && void q.fetchNextPage()}
          onRefresh={() => void q.refetch()}
          refreshing={q.isRefetching}
          ListEmptyComponent={<Empty icon="list" title="No guides yet" body="How-to guides for choosing and fitting parts will appear here." />}
          renderItem={({ item: g, index }) => (
            <Animated.View entering={FadeInDown.delay(Math.min(index, 8) * STAGGER).duration(320).easing(easeOut)} style={{ marginBottom: 14 }}>
              <Press onPress={() => router.push({ pathname: '/guide/[slug]', params: { slug: g.slug } })} scaleTo={0.99} style={[styles.card, { backgroundColor: c.surface, borderColor: c.line }]}>
                {g.cover ? <LazyImage source={g.cover} style={[styles.cover, { backgroundColor: c.surface2 }]} contentFit="cover" /> : null}
                <View style={{ padding: 14, gap: 6 }}>
                  <Text variant="tiny" tone="muted">
                    {g.minutes} min read
                  </Text>
                  <Text variant="bodyStrong" numberOfLines={2}>
                    {g.title}
                  </Text>
                  {g.excerpt ? (
                    <Text variant="small" tone="muted" numberOfLines={2}>
                      {g.excerpt}
                    </Text>
                  ) : null}
                </View>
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
  card: { borderWidth: 1, borderRadius: radius.lg, overflow: 'hidden' },
  cover: { width: '100%', aspectRatio: 16 / 9 },
});
