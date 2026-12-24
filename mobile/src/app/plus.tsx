import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { LinearGradient } from 'expo-linear-gradient';
import { router } from 'expo-router';
import { Alert, StyleSheet, View } from 'react-native';
import Animated, { FadeInDown, FadeInRight } from 'react-native-reanimated';
import { easeOut } from '@/theme/motion';

import { ApiError, get, post } from '@/api/client';
import { pay, type Payment } from '@/pay/pay';
import { useSession } from '@/state/session';
import { Button } from '@/ui/Button';
import { FormScreen } from '@/ui/FormScreen';
import { Icon } from '@/ui/Icon';
import { Logo } from '@/ui/Logo';
import { money } from '@/ui/Price';
import { Empty } from '@/ui/Section';
import { Text } from '@/ui/Text';
import { toast } from '@/ui/Toast';
import { useTheme } from '@/theme/theme';
import { radius } from '@/theme/tokens';
import { useSoftLoading } from '@/ui/useSoftLoading';
import { processing } from '@/motion/Processing';

type Plus = { enabled?: boolean; price: number; term_months: number; perks: string[]; active: boolean; until: string | null; auto_renew: boolean; wallet_balance: number | null; wallet_covers?: boolean; card?: { brand: string | null; last4: string } | null };

/** Panmotive Plus: extra cashback on every order (shipping is always the seller's own price). Paid by card (saved for renewal) or wallet credit. Hidden while the admin has Plus switched off. */
export default function PlusScreen() {
  const { c } = useTheme();
  const qc = useQueryClient();
  const signedIn = !!useSession((s) => s.token);
  const q = useQuery({ queryKey: ['plus'], queryFn: () => get<Plus>('/plus') });
  const loading = useSoftLoading(q.isLoading);
  const p = q.data;

  // Card: Stripe's pay sheet, then switch membership on straight away (the webhook is the backup).
  const payCard = useMutation({
    mutationFn: async () => {
      processing.start('Joining Panmotive Plus', ['Opening secure payment', 'Confirming your payment', 'Starting your membership']);
      const r = await post<{ payment: Payment; payment_intent: string }>('/plus/payment', { auto_renew: true });
      const res = await pay(r.payment, { onReady: processing.next });
      if (res === 'cancelled') return null;
      if (typeof res === 'object') throw new Error(res.error);
      await processing.next();
      const joined = await post<{ message: string }>('/plus/paid', { payment_intent: r.payment_intent });
      await processing.finish();
      return joined;
    },
    onSettled: processing.hide,
    onSuccess: (r) => {
      if (!r) return;
      toast(r.message);
      void qc.invalidateQueries();
    },
    onError: (e) => toast(e instanceof Error ? e.message : 'Couldn\'t take the payment.', 'error'),
  });
  const join = useMutation({
    mutationFn: () => post<{ message: string }>('/plus/join', { auto_renew: true, method: 'wallet' }),
    onSuccess: (r) => {
      toast(r.message);
      void qc.invalidateQueries();
    },
    onError: (e) => toast(e instanceof ApiError ? e.message : 'Couldn\'t join right now.', 'error'),
  });
  const cancel = useMutation({
    mutationFn: () => post<{ message: string }>('/plus/cancel'),
    onSuccess: (r) => {
      toast(r.message, 'info');
      void qc.invalidateQueries({ queryKey: ['plus'] });
    },
  });

  const perks = p?.perks.length ? p.perks : ['2% extra cashback on all purchases'];

  if (p && p.enabled === false && !p.active) {
    return (
      <FormScreen title="Panmotive Plus">
        <Empty icon="sparkles" title="Panmotive Plus isn't available right now" body="Cashback on delivered orders still goes to your wallet." />
      </FormScreen>
    );
  }

  return (
    <View style={{ flex: 1 }}>
      <FormScreen
        title="Panmotive Plus"
        footer={
          p?.active ? (
            p.auto_renew ? (
              <Button
                title="Turn off auto-renew"
                kind="outline"
                block
                onPress={() => Alert.alert('Turn off auto-renew?', 'Your membership stays active until it ends.', [{ text: 'Keep it', style: 'cancel' }, { text: 'Turn off', style: 'destructive', onPress: () => cancel.mutate() }])}
              />
            ) : null
          ) : (
            <View style={{ gap: 8 }}>
              <Button title={signedIn ? `Join for ${money(p?.price ?? 0)}/year` : 'Sign in to join'} size="lg" block loading={payCard.isPending || loading} onPress={() => (signedIn ? payCard.mutate() : router.push('/sign-in'))} />
              {signedIn && p?.wallet_covers ? <Button title="Pay with Panmotive credit" kind="outline" block loading={join.isPending} onPress={() => join.mutate()} /> : null}
            </View>
          )
        }>
        <Animated.View entering={FadeInDown.duration(320).easing(easeOut)} style={styles.hero}>
          <LinearGradient colors={['#15191E', '#2B323C']} style={StyleSheet.absoluteFill} />
          <View style={styles.cut} />
          <Logo variant="symbol" height={36} />
          <Text variant="h1" style={{ color: '#fff', marginTop: 14 }}>
            {p?.active ? 'You\'re a Plus member' : 'Extra cashback on every order.'}
          </Text>
          <Text variant="body" style={{ color: 'rgba(255,255,255,0.8)', marginTop: 4 }}>
            {p?.active && p.until
              ? `Active through ${new Date(p.until).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })}${p.auto_renew ? ', renews automatically' : ''}.`
              : `${money(p?.price ?? 59)}/year by card or Panmotive credit.`}
          </Text>
        </Animated.View>
        {perks.map((perk, i) => (
          <Animated.View key={perk} entering={FadeInRight.delay(120 + i * 80).duration(320).easing(easeOut)} style={[styles.perk, { backgroundColor: c.surface, borderColor: c.line }]}>
            <View style={styles.tick}>
              <Icon name="check" size={16} color="#fff" strokeWidth={3} />
            </View>
            <Text variant="bodyStrong" style={{ flex: 1 }}>
              {perk}
            </Text>
          </Animated.View>
        ))}
        {!p?.active && p?.wallet_balance != null ? (
          <Text variant="small" tone="muted">
            Your wallet: {money(p.wallet_balance)}. Membership fees are non-refundable.
          </Text>
        ) : null}
      </FormScreen>
    </View>
  );
}

const styles = StyleSheet.create({
  hero: { borderRadius: radius.xl, padding: 22, overflow: 'hidden' },
  cut: { position: 'absolute', right: -30, top: -30, bottom: -30, width: 70, backgroundColor: '#E51B2B', transform: [{ skewX: '-16deg' }] },
  perk: { flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1, borderRadius: radius.lg, padding: 14 },
  tick: { width: 28, height: 28, borderRadius: 14, backgroundColor: '#E51B2B', alignItems: 'center', justifyContent: 'center' },
});
