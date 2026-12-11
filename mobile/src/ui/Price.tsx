import { StyleSheet, View } from 'react-native';

import { Text } from '@/ui/Text';
import { useTheme } from '@/theme/theme';

export const money = (n: number) => '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

type Props = {
  price: number;
  sale?: number | null;
  basis?: string;
  size?: 'md' | 'lg';
  showOff?: boolean;
  /** Cards: the crossed-out price always gets its own line (empty when no deal) so every card is the same height. */
  stacked?: boolean;
};

/** Price + basis ("each", "pair", "set") + struck-through list price when a live deal is on — like the website. */
export function Price({ price, sale, basis = 'each', size = 'md', showOff = false, stacked = false }: Props) {
  const { c } = useTheme();
  const onSale = sale != null && sale < price;
  const off = onSale ? Math.round((1 - sale! / Math.max(price, 0.01)) * 100) : 0;

  if (stacked) {
    return (
      <View>
        <View style={[styles.row, { flexWrap: 'nowrap' }]}>
          <Text variant={size === 'lg' ? 'priceLarge' : 'price'} numberOfLines={1}>
            {money(onSale ? sale! : price)}
          </Text>
          <Text variant="small" tone="muted" numberOfLines={1} style={{ flexShrink: 1 }}>
            {basis}
          </Text>
        </View>
        <Text variant="small" tone="muted" numberOfLines={1} style={onSale ? { textDecorationLine: 'line-through' } : undefined}>
          {onSale ? money(price) : ' '}
        </Text>
      </View>
    );
  }

  return (
    <View style={styles.row}>
      <Text variant={size === 'lg' ? 'priceLarge' : 'price'}>{money(onSale ? sale! : price)}</Text>
      <Text variant="small" tone="muted">
        {basis}
      </Text>
      {onSale && (
        <Text variant="small" tone="muted" style={{ textDecorationLine: 'line-through' }}>
          {money(price)}
        </Text>
      )}
      {onSale && showOff && (
        <View style={[styles.off, { backgroundColor: c.accent }]}>
          <Text variant="smallStrong" style={{ color: '#fff' }}>
            −{off}%
          </Text>
        </View>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'baseline', flexWrap: 'wrap', columnGap: 6 },
  off: { borderRadius: 999, paddingHorizontal: 8, paddingVertical: 2, alignSelf: 'center' },
});
