import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { StyleSheet, View } from 'react-native';
import Animated, { FadeIn } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { get } from '@/api/client';
import { useMaintenance } from '@/state/maintenance';
import { Button } from '@/ui/Button';
import { Logo } from '@/ui/Logo';
import { Text } from '@/ui/Text';
import { useTheme } from '@/theme/theme';

/** Shown over the whole app while the admin has the shop closed for maintenance, instead of screens full of errors. */
export function MaintenanceScreen() {
  const message = useMaintenance((s) => s.message);
  const { c } = useTheme();
  const insets = useSafeAreaInsets();
  const qc = useQueryClient();
  const [checking, setChecking] = useState(false);

  if (!message) return null;

  const retry = async () => {
    setChecking(true);
    try {
      await get('/features'); // a normal answer clears the screen (see api/client)
      void qc.invalidateQueries();
    } catch {
      // still closed: stay on this screen
    } finally {
      setChecking(false);
    }
  };

  return (
    <Animated.View entering={FadeIn.duration(240)} style={[StyleSheet.absoluteFill, styles.wrap, { backgroundColor: c.bg, paddingTop: insets.top + 24, paddingBottom: insets.bottom + 24 }]}>
      <View style={styles.center}>
        <Logo variant="symbol" height={44} />
        <Text variant="h1" style={{ marginTop: 20, textAlign: 'center' }}>
          {message}
        </Text>
        <Text variant="body" tone="muted" style={{ marginTop: 8, textAlign: 'center', maxWidth: 300 }}>
          Panmotive is getting ready. Please check back soon.
        </Text>
      </View>
      <Button title="Try again" kind="outline" size="lg" block loading={checking} onPress={() => void retry()} />
    </Animated.View>
  );
}

const styles = StyleSheet.create({
  wrap: { paddingHorizontal: 24, zIndex: 50 },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
});
