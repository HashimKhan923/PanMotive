import { useQuery, useQueryClient } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import Animated, { FadeInUp, useAnimatedStyle, useSharedValue, withDelay, withTiming, FadeIn } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { get } from '@/api/client';
import type { Order } from '@/app/order/[number]';
import { useSession } from '@/state/session';
import { Button } from '@/ui/Button';
import { Icon } from '@/ui/Icon';
import { LazyImage } from '@/ui/LazyImage';
import { haptic } from '@/ui/Press';
import { formatUsPhone } from '@/ui/phone';
import { money } from '@/ui/Price';
import { Text } from '@/ui/Text';
import { easeOut, timing } from '@/theme/motion';
import { useTheme } from '@/theme/theme';
import { palette, radius } from '@/theme/tokens';
import { RowsSkeleton } from '@/ui/Skeleton';

type Status = { number: string; status: string; paid: boolean; total: number };

const NEXT = [
  { icon: 'check', title: 'Sellers confirm', body: 'Each seller confirms your items, usually within a day.' },
  { icon: 'truck', title: 'Items ship', body: 'You get a notification with tracking as each package ships.' },
  { icon: 'shield', title: 'Payment held until delivery', body: 'Sellers are paid only after your order arrives.' },
] as const;

/**
 * "Order placed!" — a big red tick that fades in, and the receipt sliding up. While Stripe
 * confirms the payment (a few seconds) it checks the order and switches to "Paid" when it lands.
 */
export default function ConfirmationScreen() {
  const { number } = useLocalSearchParams<{ number: string }>();
  const { c } = useTheme();
  const insets = useSafeAreaInsets();
  const qc = useQueryClient();
  const access = useSession((s) => s.guestOrders[number]);
  const signedIn = !!useSession((s) => s.token);

  const status = useQuery({
    queryKey: ['order-status', number],
    queryFn: () => get<Status>(`/orders/${number}/status`, access ? { access } : undefined),
    refetchInterval: (q) => (q.state.data?.paid ? false : 2500),
  });
  const paid = !!status.data?.paid;
  // The full order (items, costs, address) — the same data as the order page.
  const detail = useQuery({
    queryKey: ['order', number],
    queryFn: () => get<{ order: Order }>(`/orders/${number}`, access ? { access } : undefined).then((r) => r.order),
  });
  const o = detail.data;

  useEffect(() => {
    haptic('success');
    void qc.invalidateQueries({ queryKey: ['cart'] });
    void qc.invalidateQueries({ queryKey: ['orders'] });
  }, [qc]);

  const tick = useSharedValue(0);
  useEffect(() => {
    tick.value = withDelay(250, withTiming(1, timing.base));
  }, [tick]);
  const tickStyle = useAnimatedStyle(() => ({ opacity: tick.value, transform: [{ translateY: (1 - tick.value) * 8 }] }));

  return (
    <ScrollView style={{ flex: 1, backgroundColor: c.bg }} contentContainerStyle={{ paddingTop: insets.top + 40, paddingHorizontal: 24, paddingBottom: insets.bottom + 40 }}>
      <View style={{ alignItems: 'center' }}>
        <Animated.View style={[styles.tick, tickStyle]}>
          <Icon name="check" size={48} color="#fff" strokeWidth={3} />
        </Animated.View>
        <Animated.View entering={FadeInUp.delay(350).duration(320).easing(easeOut)}>
          <Text variant="h1" center style={{ marginTop: 22 }}>
            Order placed!
          </Text>
          <Text variant="body" tone="muted" center style={{ marginTop: 6 }}>
            Thanks for shopping with Panmotive. {paid ? "We've emailed your receipt." : "We'll email your receipt when the payment clears."}
          </Text>
        </Animated.View>
      </View>

      <Animated.View entering={FadeInUp.delay(550).duration(320).easing(easeOut)} style={[styles.receipt, { backgroundColor: c.surface, borderColor: c.line }]}>
        <View style={styles.row}>
          <Text variant="small" tone="muted">
            Order
          </Text>
          <Text variant="bodyStrong">{number}</Text>
        </View>
        <View style={styles.row}>
          <Text variant="small" tone="muted">
            Total
          </Text>
          <Text variant="bodyStrong">{status.data ? money(status.data.total) : '—'}</Text>
        </View>
        <View style={styles.row}>
          <Text variant="small" tone="muted">
            Payment
          </Text>
          <Animated.View key={String(paid)} entering={FadeIn.duration(320).easing(easeOut)} style={[styles.pill, { backgroundColor: paid ? c.successBg : c.surface2 }]}>
            <Text variant="smallStrong" style={{ color: paid ? c.success : c.muted, fontSize: 12 }}>
              {paid ? 'Paid' : 'Confirming…'}
            </Text>
          </Animated.View>
        </View>
        <View style={[styles.note, { backgroundColor: c.surface2 }]}>
          <Icon name="shield" size={16} />
          <Text variant="small" style={{ flex: 1 }}>
            Your payment is held until you receive your parts. We'll notify you when they ship.
          </Text>
        </View>
      </Animated.View>

      <Animated.View entering={FadeInUp.delay(650).duration(320).easing(easeOut)} style={[styles.card, { backgroundColor: c.surface, borderColor: c.line }]}>
        <Text variant="h3" style={{ marginBottom: 10 }}>
          What happens next
        </Text>
        {NEXT.map((n, i) => (
          <View key={n.title} style={[styles.step, i > 0 && { marginTop: 12 }]}>
            <View style={[styles.stepIcon, { backgroundColor: c.surface2 }]}>
              <Icon name={n.icon} size={16} />
            </View>
            <View style={{ flex: 1 }}>
              <Text variant="smallStrong">
                {i + 1}. {n.title}
              </Text>
              <Text variant="small" tone="muted">
                {n.body}
              </Text>
            </View>
          </View>
        ))}
      </Animated.View>

      {detail.isLoading ? <RowsSkeleton rows={2} /> : null}
      {o ? (
        <Animated.View entering={FadeIn.duration(320).easing(easeOut)}>
          <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.line }]}>
            <Text variant="h3" style={{ marginBottom: 6 }}>
              Your items
            </Text>
            {o.items.map((it, i) => (
              <View key={it.id} style={[styles.item, i > 0 && { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: c.line }]}>
                {it.image ? (
                  <LazyImage source={it.image} style={[styles.img, { backgroundColor: c.surface2 }]} contentFit="cover" />
                ) : (
                  <View style={[styles.img, { backgroundColor: c.surface2, alignItems: 'center', justifyContent: 'center' }]}>
                    <Icon name="package" size={22} color={c.muted} />
                  </View>
                )}
                <View style={{ flex: 1, minWidth: 0 }}>
                  <Text variant="smallStrong" numberOfLines={2}>
                    {it.title}
                  </Text>
                  <Text variant="small" tone="muted" numberOfLines={1}>
                    {[it.variant, `Qty ${it.quantity}`, it.seller ? `Sold by ${it.seller.name}` : null].filter(Boolean).join(' · ')}
                  </Text>
                  {it.fit?.guaranteed ? (
                    <Text variant="small" tone="success" numberOfLines={1}>
                      Fit Guarantee: fits your {it.fit.vehicle}
                    </Text>
                  ) : null}
                </View>
                <Text variant="smallStrong">{money(it.line_total)}</Text>
              </View>
            ))}
          </View>

          <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.line }]}>
            <Text variant="h3" style={{ marginBottom: 6 }}>
              Summary
            </Text>
            {(
              [
                ['Items', o.totals.subtotal],
                ['Shipping', o.totals.shipping],
                ['Tax', o.totals.tax],
                ['Discounts', -o.totals.discount],
                ['Wallet credit', -o.totals.credits],
              ] as [string, number][]
            )
              .filter(([, v], i) => i < 2 || v !== 0)
              .map(([k, v]) => (
                <View key={k} style={styles.sumRow}>
                  <Text variant="small" tone="muted">
                    {k}
                  </Text>
                  <Text variant="smallStrong" tone={v < 0 ? 'success' : undefined}>
                    {k === 'Shipping' && v === 0 ? 'Free' : v < 0 ? `−${money(-v)}` : money(v)}
                  </Text>
                </View>
              ))}
            <View style={[styles.sumRow, { marginTop: 6 }]}>
              <Text variant="bodyStrong">Total</Text>
              <Text variant="price">{money(o.totals.total)}</Text>
            </View>
          </View>

          {o.ship_to?.line1 ? (
            <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.line }]}>
              <Text variant="h3" style={{ marginBottom: 6 }}>
                Shipping to
              </Text>
              <Text variant="smallStrong">{o.ship_to.name}</Text>
              <Text variant="small">{[o.ship_to.line1, o.ship_to.line2].filter(Boolean).join(', ')}</Text>
              <Text variant="small">
                {o.ship_to.city}
                {o.ship_to.state ? `, ${o.ship_to.state}` : ''} {o.ship_to.postal_code}
              </Text>
              <Text variant="small">United States</Text>
              {o.ship_to.phone ? (
                <Text variant="small" tone="muted">
                  {formatUsPhone(o.ship_to.phone)}
                </Text>
              ) : null}
            </View>
          ) : null}
        </Animated.View>
      ) : null}

      <Animated.View entering={FadeInUp.delay(750).duration(320).easing(easeOut)} style={{ gap: 10, marginTop: 20 }}>
        <Button title="Track this order" size="lg" icon="truck" onPress={() => router.replace({ pathname: '/order/[number]', params: { number } })} />
        <Button title="Keep shopping" kind="outline" size="lg" onPress={() => router.replace('/')} />
        {!signedIn ? (
          <Button title="Create an account to track orders easily" kind="ghost" onPress={() => router.push('/sign-in')} />
        ) : null}
      </Animated.View>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  tick: {
    width: 96,
    height: 96,
    borderRadius: 48,
    backgroundColor: palette.red,
    alignItems: 'center',
    justifyContent: 'center',
    shadowColor: palette.red,
    shadowOpacity: 0.5,
    shadowRadius: 24,
    shadowOffset: { width: 0, height: 10 },
    elevation: 12,
  },
  receipt: { marginTop: 28, borderWidth: 1, borderRadius: radius.lg, padding: 16, gap: 12 },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  pill: { borderRadius: 999, paddingHorizontal: 10, paddingVertical: 3 },
  note: { flexDirection: 'row', gap: 8, borderRadius: radius.md, padding: 10, alignItems: 'center' },
  card: { marginTop: 16, borderWidth: 1, borderRadius: radius.lg, padding: 16 },
  step: { flexDirection: 'row', gap: 12, alignItems: 'flex-start' },
  stepIcon: { width: 32, height: 32, borderRadius: 16, alignItems: 'center', justifyContent: 'center' },
  item: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 10 },
  img: { width: 56, height: 56, borderRadius: 12 },
  sumRow: { flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 3 },
});
