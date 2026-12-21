import { useQuery } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';
import { Share, ScrollView, StyleSheet, View, useWindowDimensions } from 'react-native';
import RenderHtml from 'react-native-render-html';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { get } from '@/api/client';
import type { ProductCard } from '@/api/types';
import type { GuideCard } from '@/app/guides';
import { Icon } from '@/ui/Icon';
import { LazyImage } from '@/ui/LazyImage';
import { Press } from '@/ui/Press';
import { GUTTER, ProductRail, SectionTitle } from '@/ui/Section';
import { Skeleton } from '@/ui/Skeleton';
import { Text } from '@/ui/Text';
import { useTheme } from '@/theme/theme';
import { font, radius } from '@/theme/tokens';

type Guide = GuideCard & { body_html: string; toc: { id: string; text: string }[]; url: string; parts: ProductCard[]; related: GuideCard[] };

/** One buying guide: the article (same safe HTML as the website), the parts it recommends, more guides. */
export default function GuideScreen() {
  const { slug } = useLocalSearchParams<{ slug: string }>();
  const { c } = useTheme();
  const { width } = useWindowDimensions();
  const insets = useSafeAreaInsets();
  const q = useQuery({ queryKey: ['guide', slug], queryFn: () => get<{ guide: Guide }>(`/guides/${slug}`).then((r) => r.guide) });
  const g = q.data;

  return (
    <View style={{ flex: 1, backgroundColor: c.bg, paddingTop: insets.top }}>
      <View style={styles.top}>
        <Press onPress={() => router.back()} style={styles.iconBtn} accessibilityLabel="Back">
          <Icon name="arrow-left" size={22} />
        </Press>
        <Text variant="h3" numberOfLines={1} style={{ flex: 1, textAlign: 'center' }}>
          Guide
        </Text>
        <Press onPress={() => g && void Share.share({ message: `${g.title} ${g.url}` })} style={styles.iconBtn} accessibilityLabel="Share">
          <Icon name="external" size={20} />
        </Press>
      </View>
      <ScrollView contentContainerStyle={{ paddingBottom: insets.bottom + 40 }}>
        {!g ? (
          <View style={{ padding: GUTTER, gap: 12 }}>
            <Skeleton height={200} radius={radius.lg} />
            <Skeleton height={28} />
            <Skeleton height={300} />
          </View>
        ) : (
          <>
            {g.cover ? <LazyImage source={g.cover} style={{ width: '100%', aspectRatio: 16 / 9, backgroundColor: c.surface2 }} contentFit="cover" /> : null}
            <View style={{ paddingHorizontal: GUTTER, paddingTop: 18 }}>
              <Text variant="tiny" tone="muted">
                {g.minutes} min read
              </Text>
              <Text variant="h1" style={{ marginTop: 6 }}>
                {g.title}
              </Text>
              {g.excerpt ? (
                <Text variant="body" tone="muted" style={{ marginTop: 8 }}>
                  {g.excerpt}
                </Text>
              ) : null}
              {g.toc.length > 1 ? (
                <View style={[styles.toc, { borderColor: c.line, backgroundColor: c.surface }]}>
                  <Text variant="smallStrong">In this guide</Text>
                  {g.toc.map((t) => (
                    <Text key={t.id} variant="small" tone="muted">
                      · {t.text}
                    </Text>
                  ))}
                </View>
              ) : null}
              <RenderHtml
                contentWidth={width - GUTTER * 2}
                source={{ html: g.body_html }}
                baseStyle={{ color: c.fg, fontFamily: font.regular, fontSize: 16, lineHeight: 25 }}
                systemFonts={[font.regular, font.semibold, font.bold]}
                tagsStyles={{
                  strong: { fontFamily: font.bold },
                  b: { fontFamily: font.bold },
                  h2: { fontFamily: font.bold, fontSize: 20, marginTop: 20 },
                  h3: { fontFamily: font.bold, fontSize: 17, marginTop: 14 },
                  a: { color: c.fg, textDecorationLine: 'underline' },
                  blockquote: { borderLeftWidth: 3, borderLeftColor: c.line, paddingLeft: 12, color: c.muted, fontStyle: 'italic' },
                  li: { marginBottom: 4 },
                }}
              />
            </View>
            {g.parts.length ? (
              <View style={{ marginTop: 24 }}>
                <SectionTitle title="Parts for this job" />
                <ProductRail products={g.parts} />
              </View>
            ) : null}
            {g.related.length ? (
              <View style={{ marginTop: 24, paddingHorizontal: GUTTER, gap: 10 }}>
                <Text variant="h3">More guides</Text>
                {g.related.map((r) => (
                  <Press key={r.slug} onPress={() => router.push({ pathname: '/guide/[slug]', params: { slug: r.slug } })} style={[styles.related, { borderColor: c.line, backgroundColor: c.surface }]}>
                    <Text variant="bodyStrong" numberOfLines={2} style={{ flex: 1 }}>
                      {r.title}
                    </Text>
                    <Icon name="chevron-right" size={18} color={c.muted} />
                  </Press>
                ))}
              </View>
            ) : null}
          </>
        )}
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  top: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 8, height: 52 },
  iconBtn: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  toc: { borderWidth: 1, borderRadius: radius.lg, padding: 14, gap: 6, marginVertical: 16 },
  related: { flexDirection: 'row', alignItems: 'center', gap: 10, borderWidth: 1, borderRadius: radius.lg, padding: 14 },
});
