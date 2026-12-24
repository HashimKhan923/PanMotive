import AsyncStorage from '@react-native-async-storage/async-storage';
import { useMutation } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Keyboard, KeyboardAvoidingView, Platform, ScrollView, StyleSheet, TextInput, View, type TextInputProps } from 'react-native';
import Animated, { FadeIn, FadeInDown, LinearTransition } from 'react-native-reanimated';
import { easeOut } from '@/theme/motion';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { ApiError, get, post } from '@/api/client';
import type { Cart } from '@/api/types';
import { forwardCut } from '@/motion/ForwardCut';
import { processing } from '@/motion/Processing';
import { waitUntilPaid } from '@/pay/confirm';
import { pay, type Payment } from '@/pay/pay';
import { useCart } from '@/state/cart';
import { useSession } from '@/state/session';
import { Button } from '@/ui/Button';
import { Icon } from '@/ui/Icon';
import { LazyImage } from '@/ui/LazyImage';
import { haptic, Press } from '@/ui/Press';
import { money } from '@/ui/Price';
import { GUTTER } from '@/ui/Section';
import { Text } from '@/ui/Text';
import { toast } from '@/ui/Toast';
import { useTheme } from '@/theme/theme';
import { formatUsPhone } from '@/ui/phone';
import { RowsSkeleton, Skeleton } from '@/ui/Skeleton';
import { useSoftLoading } from '@/ui/useSoftLoading';
import { font, palette, radius } from '@/theme/tokens';

type Address = { name: string; line1: string; line2: string; city: string; state: string; postal_code: string; phone: string; email: string };
const ADDRESS_KEY = 'pm-checkout-address';
const EMPTY: Address = { name: '', line1: '', line2: '', city: '', state: '', postal_code: '', phone: '', email: '' };

type Billing = { name: string; line1: string; line2: string; city: string; state: string; postal_code: string };
const EMPTY_BILLING: Billing = { name: '', line1: '', line2: '', city: '', state: '', postal_code: '' };

type Placed = { order: { number: string; total: number; status: string; access: string | null }; payment: Payment | null };

/**
 * Checkout: the shipping address, the billing address (same as shipping unless changed), discounts and credit, then pay with Apple Pay / Google Pay / card.
 * Uses the same rules as the website's checkout (shipping restrictions, tax, coupons, credit cap).
 */
export default function CheckoutScreen() {
  const { c } = useTheme();
  const insets = useSafeAreaInsets();
  const user = useSession((s) => s.user);
  const remember = useSession((s) => s.rememberGuestOrder);
  const [a, setA] = useState<Address>(EMPTY);
  const [same, setSame] = useState(true);
  const [b, setB] = useState<Billing>(EMPTY_BILLING);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [coupon, setCoupon] = useState('');
  const params = useLocalSearchParams<{ coupon?: string }>();
  // An accepted offer arrives with its code already applied.
  const [applied, setApplied] = useState<string | null>(params.coupon ?? null);
  const [useCredits, setUseCredits] = useState(false);
  const [paying, setPaying] = useState(false);

  // The cart re-prices for the state (shipping restrictions) and the coupon as they change.
  // Delivery speed the buyer picked per store (only stores that offer faster ones show a choice).
  const [speeds, setSpeeds] = useState<Record<number, string>>({});
  const cart = useCart({ coupon: applied, state: a.state.length === 2 ? a.state : null, speeds });
  const d = cart.data;
  const loading = useSoftLoading(cart.isLoading);
  const scroll = useRef<React.ComponentRef<typeof ScrollView>>(null);
  const billingY = useRef(0);

  // Start with the address used last on this phone; else where the last order went (like the website).
  useEffect(() => {
    void AsyncStorage.getItem(ADDRESS_KEY).then(async (raw) => {
      let saved = raw ? ({ ...EMPTY, ...JSON.parse(raw) } as Address) : EMPTY;
      if (!saved.line1 && user) {
        const last = await get<{ address: Partial<Address> }>('/checkout/address').catch(() => null);
        if (last?.address.line1) saved = { ...EMPTY, ...last.address };
      }
      setA((typed) => typed.line1 ? typed : { ...saved, name: saved.name || user?.name || '', phone: formatUsPhone(saved.phone || user?.phone || ''), email: saved.email || user?.email || '' });
    });
  }, [user]);

  const field = (k: keyof Address) => ({
    value: a[k],
    onChangeText: (v: string) => {
      setA((old) => ({ ...old, [k]: k === 'state' ? v.toUpperCase().slice(0, 2) : k === 'phone' ? formatUsPhone(v) : v }));
      if (errors[k]) setErrors((e) => ({ ...e, [k]: '' }));
    },
    error: errors[k],
  });

  const billing = (k: keyof Billing) => ({
    value: b[k],
    onChangeText: (v: string) => {
      setB((old) => ({ ...old, [k]: k === 'state' ? v.toUpperCase().slice(0, 2) : v }));
      if (errors[`billing.${k}`]) setErrors((e) => ({ ...e, [`billing.${k}`]: '' }));
    },
    error: errors[`billing.${k}`],
  });

  const checkCoupon = useMutation({
    mutationFn: (code: string) => post<{ valid: boolean; code: string; discount: number; message: string }>('/cart/coupon', { code }),
    onSuccess: (r) => {
      setApplied(r.code);
      toast(`${r.code}: −${money(r.discount)}`);
    },
    onError: (e) => toast(e instanceof ApiError ? e.message : 'That code didn\'t work.', 'error'),
  });

  const place = async () => {
    Keyboard.dismiss();
    setPaying(true);
    setErrors({});
    processing.start('Placing your order', total > 0 ? ['Saving your order', 'Opening secure payment', 'Confirming your payment'] : ['Saving your order', 'Confirming your order']);
    try {
      await AsyncStorage.setItem(ADDRESS_KEY, JSON.stringify({ ...a, email: user ? '' : a.email }));
      const res = await post<Placed>('/checkout', {
        name: a.name, line1: a.line1, line2: a.line2 || undefined, city: a.city, state: a.state, postal_code: a.postal_code,
        country: 'US', phone: a.phone, email: user ? undefined : a.email, coupon: applied ?? undefined, use_credits: useCredits,
        billing_same: same ? 1 : 0, billing: same ? undefined : { ...b, line2: b.line2 || undefined, country: 'US' },
        speeds: Object.keys(speeds).length ? speeds : undefined,
      });
      if (res.order.access) remember(res.order.number, res.order.access);

      if (res.payment) {
        await processing.next();
        const r = await pay(res.payment, { billing: same ? a : b, orderNumber: res.order.number, onReady: processing.next });
        if (r !== 'paid') processing.hide();
        if (r === 'cancelled') {
          toast('Payment not finished — you can pay from your order any time.', 'info');
          router.replace({ pathname: '/order/[number]', params: { number: res.order.number } });
          return;
        }
        if (typeof r === 'object') {
          toast(r.error, 'error');
          router.replace({ pathname: '/order/[number]', params: { number: res.order.number } });
          return;
        }
        await waitUntilPaid(res.order.number, res.order.access);
      } else await processing.next();
      await processing.finish();
      haptic('success');
      forwardCut(() => {
        processing.hide();
        router.replace({ pathname: '/confirmation/[number]', params: { number: res.order.number } });
      });
    } catch (e) {
      await processing.stop();
      if (e instanceof ApiError) {
        setErrors(Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v[0]])));
        toast(e.message, 'error');
        // Back up to the address that needs fixing.
        const wrong = Object.keys(e.errors);
        if (wrong.length) scroll.current?.scrollTo({ y: wrong.every((k) => k.startsWith('billing')) ? billingY.current : 0, animated: true });
      } else toast('Something went wrong. Please try again.', 'error');
    } finally {
      setPaying(false);
    }
  };

  const discount = (d?.coupon_discount ?? 0) + (d?.bundle_savings ?? 0);
  const credits = useCredits ? Math.min(d?.credits_available ?? 0, d?.estimated_total ?? 0) : 0;
  const total = Math.max(0, (d?.estimated_total ?? 0) - credits);

  return (
    <KeyboardAvoidingView style={{ flex: 1, backgroundColor: c.bg }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <View style={[styles.top, { paddingTop: insets.top + 4 }]}>
        <Press onPress={() => router.back()} style={styles.iconBtn} accessibilityLabel="Back">
          <Icon name="arrow-left" size={22} />
        </Press>
        <Text variant="h3">Checkout</Text>
        <View style={styles.iconBtn}>
          <Icon name="shield" size={20} color={c.muted} />
        </View>
      </View>

      <ScrollView ref={scroll} keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: GUTTER, paddingBottom: 160 + insets.bottom }}>
        {!user ? (
          <Animated.View entering={FadeIn} style={[styles.card, { borderColor: c.line, backgroundColor: c.surface, flexDirection: 'row', alignItems: 'center', gap: 10 }]}>
            <Icon name="user" size={20} />
            <Text variant="small" style={{ flex: 1 }}>
              Checking out as a guest. Sign in to use your wallet and cashback.
            </Text>
            <Button title="Sign in" size="sm" kind="outline" onPress={() => router.push('/sign-in')} />
          </Animated.View>
        ) : null}

        <Section title="Shipping address" icon="location" delay={0}>
          <Field label="Full name" textContentType="name" autoComplete="name" {...field('name')} />
          <Field label="Street address" textContentType="streetAddressLine1" autoComplete="street-address" {...field('line1')} />
          <Field label="Apt, suite (optional)" textContentType="streetAddressLine2" {...field('line2')} />
          <View style={{ flexDirection: 'row', gap: 10 }}>
            <View style={{ flex: 1.4 }}>
              <Field label="City" textContentType="addressCity" {...field('city')} />
            </View>
            <View style={{ flex: 0.7 }}>
              <Field label="State" placeholder="TX" autoCapitalize="characters" maxLength={2} textContentType="addressState" {...field('state')} />
            </View>
            <View style={{ flex: 1 }}>
              <Field label="ZIP" keyboardType="number-pad" textContentType="postalCode" autoComplete="postal-code" maxLength={10} {...field('postal_code')} />
            </View>
          </View>
          <Field label="Country" value="United States" editable={false} selectTextOnFocus={false} style={{ opacity: 0.6 }} />
          <Field label="US phone (for the carrier)" placeholder="(555) 123-4567" keyboardType="phone-pad" textContentType="telephoneNumber" autoComplete="tel" maxLength={14} {...field('phone')} />
          {!user ? <Field label="Email (for your receipt and tracking)" keyboardType="email-address" autoCapitalize="none" textContentType="emailAddress" autoComplete="email" {...field('email')} /> : null}
          {d?.blocked.length ? (
            <Text variant="small" tone="error">
              These can't be shipped to {a.state}: {d.blocked.join(', ')}. Remove them or use another address.
            </Text>
          ) : null}
        </Section>

        <View onLayout={(e) => { billingY.current = e.nativeEvent.layout.y; }}>
        <Section title="Billing address" subtitle="The address linked to your card or payment method." icon="dollar" delay={40}>
          <Press
            onPress={() => setSame(!same)}
            haptic="selection"
            accessibilityRole="checkbox"
            accessibilityLabel="Same as shipping address"
            accessibilityState={{ checked: same }}
            style={[styles.creditRow, { borderColor: same ? palette.red : c.line }]}>
            <View style={[styles.check, { backgroundColor: same ? palette.red : 'transparent', borderColor: same ? palette.red : c.line }]}>
              {same ? <Icon name="check" size={14} color="#fff" strokeWidth={3} /> : null}
            </View>
            <Text variant="smallStrong" style={{ flex: 1 }}>
              Same as shipping address
            </Text>
          </Press>
          {!same ? (
            <Animated.View entering={FadeIn.duration(240).easing(easeOut)} style={{ gap: 10 }}>
              <Field label="Name on card" textContentType="name" autoComplete="name" {...billing('name')} />
              <Field label="Street address" textContentType="streetAddressLine1" autoComplete="street-address" {...billing('line1')} />
              <Field label="Apt, suite (optional)" textContentType="streetAddressLine2" {...billing('line2')} />
              <View style={{ flexDirection: 'row', gap: 10 }}>
                <View style={{ flex: 1.4 }}>
                  <Field label="City" textContentType="addressCity" {...billing('city')} />
                </View>
                <View style={{ flex: 0.7 }}>
                  <Field label="State" placeholder="TX" autoCapitalize="characters" maxLength={2} textContentType="addressState" {...billing('state')} />
                </View>
                <View style={{ flex: 1 }}>
                  <Field label="ZIP" keyboardType="number-pad" textContentType="postalCode" autoComplete="postal-code" maxLength={10} {...billing('postal_code')} />
                </View>
              </View>
              <Field label="Country" value="United States" editable={false} selectTextOnFocus={false} style={{ opacity: 0.6 }} />
            </Animated.View>
          ) : null}
        </Section>
        </View>

        <Section title="Discounts" icon="tag" delay={80}>
          {applied ? (
            <View style={[styles.applied, { backgroundColor: c.successBg }]}>
              <Icon name="check" size={18} color={c.success} />
              <Text variant="smallStrong" style={{ flex: 1, color: c.success }}>
                {applied} applied {d?.coupon_discount ? `(−${money(d.coupon_discount)})` : ''}
              </Text>
              <Press onPress={() => setApplied(null)} accessibilityLabel="Remove coupon">
                <Icon name="x" size={18} color={c.success} />
              </Press>
            </View>
          ) : (
            <View style={{ flexDirection: 'row', gap: 10 }}>
              <TextInput
                value={coupon}
                onChangeText={(t) => setCoupon(t.toUpperCase())}
                placeholder="Coupon code"
                placeholderTextColor={c.muted}
                autoCapitalize="characters"
                style={[styles.input, { flex: 1, color: c.fg, borderColor: c.line, backgroundColor: c.surface }]}
              />
              <Button title="Apply" kind="outline" onPress={() => coupon.trim() && checkCoupon.mutate(coupon.trim())} loading={checkCoupon.isPending} />
            </View>
          )}
          {user && (d?.credits_available ?? 0) > 0 ? (
            <Press onPress={() => setUseCredits(!useCredits)} haptic="selection" style={[styles.creditRow, { borderColor: useCredits ? palette.red : c.line }]}>
              <View style={[styles.check, { backgroundColor: useCredits ? palette.red : 'transparent', borderColor: useCredits ? palette.red : c.line }]}>
                {useCredits ? <Icon name="check" size={14} color="#fff" strokeWidth={3} /> : null}
              </View>
              <View style={{ flex: 1 }}>
                <Text variant="smallStrong">Use {money(d!.credits_available)} wallet credit</Text>
                <Text variant="small" tone="muted">
                  Credit can pay up to half of the parts.
                </Text>
              </View>
            </Press>
          ) : null}
        </Section>

        {loading ? (
          <RowsSkeleton rows={2} />
        ) : d && d.count > 0 ? (
          <Section title={`Your items (${d.count})`} icon="package" delay={120} action={{ label: 'Edit', onPress: () => router.back() }}>
            {d.groups.map((g, gi) => (
              <View key={g.seller?.slug ?? gi} style={gi > 0 ? { borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: c.line, paddingTop: 10 } : undefined}>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between', marginBottom: 6 }}>
                  <Text variant="small" tone="muted" numberOfLines={1} style={{ flex: 1 }}>
                    Sold by <Text variant="smallStrong">{g.seller?.name ?? 'Panmotive seller'}</Text>
                  </Text>
                  <Text variant="small" tone="muted">
                    {g.shipping > 0 ? `${money(g.shipping)} shipping` : 'Free shipping'}
                  </Text>
                </View>
                {(g.speed_options?.length ?? 0) > 1 && g.seller_id ? (
                  <View accessibilityRole="radiogroup" accessibilityLabel={`Delivery from ${g.seller?.name ?? 'this store'}`} style={{ gap: 6, marginBottom: 8 }}>
                    {g.speed_options!.map((o) => {
                      const on = (g.speed ?? 'standard') === o.key;
                      return (
                        <Press
                          key={o.key}
                          accessibilityRole="radio"
                          accessibilityState={{ checked: on }}
                          accessibilityLabel={`${o.label}, ${o.days}, ${o.price > 0 ? money(o.price) : 'free'}`}
                          onPress={() => {
                            if (on) return;
                            haptic('selection');
                            setSpeeds((old) => ({ ...old, [g.seller_id!]: o.key }));
                          }}
                          style={[styles.speed, { borderColor: on ? c.fg : c.line, backgroundColor: c.surface }]}
                        >
                          <View style={[styles.radio, { borderColor: on ? c.fg : c.line }]}>{on ? <View style={[styles.radioDot, { backgroundColor: c.fg }]} /> : null}</View>
                          <Text variant="smallStrong" style={{ flex: 1 }}>
                            {o.label} <Text variant="small" tone="muted">· {o.days}</Text>
                          </Text>
                          <Text variant="smallStrong">{o.price > 0 ? money(o.price) : 'Free'}</Text>
                        </Press>
                      );
                    })}
                  </View>
                ) : null}
                {g.lines.map((l) => (
                  <View key={`${l.product_id}-${l.variant_id ?? 0}`} style={styles.line}>
                    {l.image ? (
                      <LazyImage source={l.image} style={[styles.thumb, { backgroundColor: c.surface2 }]} contentFit="cover" />
                    ) : (
                      <View style={[styles.thumb, { backgroundColor: c.surface2, alignItems: 'center', justifyContent: 'center' }]}>
                        <Icon name="package" size={18} color={c.muted} />
                      </View>
                    )}
                    <View style={{ flex: 1, minWidth: 0 }}>
                      <Text variant="small" numberOfLines={2}>
                        {l.title}
                      </Text>
                      <Text variant="small" tone="muted" style={{ fontSize: 12 }}>
                        {[l.variant, `Qty ${l.quantity} × ${money(l.unit_price)}`].filter(Boolean).join(' · ')}
                      </Text>
                    </View>
                    <Text variant="smallStrong">{money(l.line_total)}</Text>
                  </View>
                ))}
              </View>
            ))}
          </Section>
        ) : null}

        <View style={{ height: loading ? 14 : 0 }} />
        {loading ? (
          <View style={[styles.card, { borderColor: c.line, backgroundColor: c.surface, gap: 12 }]} accessibilityLabel="Loading">
            <Skeleton width="40%" height={18} />
            <Skeleton height={14} />
            <Skeleton height={14} />
            <Skeleton width="60%" height={22} />
          </View>
        ) : (
        <Section title="Summary" icon="list" delay={160}>
          <Row label={`Items (${d?.count ?? 0})`} value={money(d?.subtotal ?? 0)} />
          <Row label="Shipping" value={d?.shipping ? money(d.shipping) : 'Free'} />
          {discount > 0 ? <Row label="Discounts" value={`−${money(discount)}`} good /> : null}
          {credits > 0 ? <Row label="Wallet credit" value={`−${money(credits)}`} good /> : null}
          {d?.tax_note ? <Row label="Sales tax" value="Added at payment" muted /> : null}
          <View style={[styles.divider, { backgroundColor: c.line }]} />
          <Row label="Total" value={money(total)} strong />
          {d?.fit.vehicle && d.fit.covered > 0 ? (
            <View style={[styles.applied, { backgroundColor: c.successBg, marginTop: 10 }]}>
              <Icon name="shield" size={18} color={c.success} />
              <Text variant="small" style={{ flex: 1, color: c.success }}>
                {d.fit.covered} {d.fit.covered === 1 ? 'item is' : 'items are'} covered by the Fit Guarantee for your {d.fit.vehicle}.
              </Text>
            </View>
          ) : null}
        </Section>
        )}
      </ScrollView>

      <View style={[styles.payBar, { paddingBottom: insets.bottom + 12, backgroundColor: c.bg, borderTopColor: c.line }]}>
        <Button
          title={`Pay ${money(total)}`}
          icon="shield"
          size="lg"
          block
          loading={paying || loading || cart.isPlaceholderData}
          disabled={!d || d.count === 0 || (d.blocked.length > 0)}
          onPress={() => void place()}
        />
        <Text variant="small" tone="muted" center style={{ marginTop: 8, fontSize: 11 }}>
          Payment is held until delivery. Apple Pay, Google Pay and cards by Stripe.
        </Text>
      </View>
    </KeyboardAvoidingView>
  );
}

function Section({ title, subtitle, icon, delay, action, children }: { title: string; subtitle?: string; icon: string; delay: number; action?: { label: string; onPress: () => void }; children: React.ReactNode }) {
  const { c } = useTheme();
  return (
    <Animated.View entering={FadeInDown.delay(delay).duration(320).easing(easeOut)} layout={LinearTransition.duration(240).easing(easeOut)} style={[styles.card, { borderColor: c.line, backgroundColor: c.surface }]}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 12 }}>
        <Icon name={icon} size={18} />
        <Text variant="h3" style={{ flex: 1 }}>
          {title}
        </Text>
        {action ? (
          <Press onPress={action.onPress} accessibilityLabel={`${action.label} ${title}`} style={{ paddingVertical: 4, paddingHorizontal: 6 }}>
            <Text variant="smallStrong" style={{ textDecorationLine: 'underline' }}>
              {action.label}
            </Text>
          </Press>
        ) : null}
      </View>
      {subtitle ? (
        <Text variant="small" tone="muted" style={{ marginTop: -8, marginBottom: 12 }}>
          {subtitle}
        </Text>
      ) : null}
      <View style={{ gap: 10 }}>{children}</View>
    </Animated.View>
  );
}

function Field({ label, error, ...rest }: TextInputProps & { label: string; error?: string }) {
  const { c } = useTheme();
  const [focus, setFocus] = useState(false);
  return (
    <View>
      <Text variant="small" tone="muted" style={{ marginBottom: 4, fontSize: 12 }}>
        {label}
      </Text>
      <TextInput
        {...rest}
        onFocus={() => setFocus(true)}
        onBlur={() => setFocus(false)}
        placeholderTextColor={c.muted}
        style={[styles.input, { color: c.fg, backgroundColor: c.bg, borderColor: error ? palette.red : focus ? c.fg : c.line }]}
      />
      {error ? (
        <Animated.View entering={FadeIn}>
          <Text variant="small" tone="error" style={{ marginTop: 4, fontSize: 12 }}>
            {error}
          </Text>
        </Animated.View>
      ) : null}
    </View>
  );
}

function Row({ label, value, strong, good, muted }: { label: string; value: string; strong?: boolean; good?: boolean; muted?: boolean }) {
  return (
    <View style={{ flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 2 }}>
      <Text variant={strong ? 'bodyStrong' : 'small'} tone={muted ? 'muted' : 'fg'}>
        {label}
      </Text>
      <Text variant={strong ? 'price' : 'smallStrong'} tone={good ? 'success' : muted ? 'muted' : 'fg'}>
        {value}
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  top: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 8, paddingBottom: 4 },
  iconBtn: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  card: { borderWidth: 1, borderRadius: radius.lg, padding: 16, marginBottom: 14 },
  input: { height: 48, borderWidth: 1, borderRadius: radius.md, paddingHorizontal: 14, fontFamily: font.regular, fontSize: 15 },
  applied: { flexDirection: 'row', alignItems: 'center', gap: 8, borderRadius: radius.md, padding: 12 },
  creditRow: { flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1.5, borderRadius: radius.md, padding: 12 },
  check: { width: 22, height: 22, borderRadius: 6, borderWidth: 1.5, alignItems: 'center', justifyContent: 'center' },
  line: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 4 },
  thumb: { width: 44, height: 44, borderRadius: 10 },
  speed: { flexDirection: 'row', alignItems: 'center', gap: 10, borderWidth: 1.5, borderRadius: radius.md, paddingHorizontal: 12, paddingVertical: 10 },
  radio: { width: 18, height: 18, borderRadius: 9, borderWidth: 1.5, alignItems: 'center', justifyContent: 'center' },
  radioDot: { width: 8, height: 8, borderRadius: 4 },
  divider: { height: StyleSheet.hairlineWidth, marginVertical: 8 },
  payBar: { borderTopWidth: StyleSheet.hairlineWidth, paddingHorizontal: GUTTER, paddingTop: 12 },
});
