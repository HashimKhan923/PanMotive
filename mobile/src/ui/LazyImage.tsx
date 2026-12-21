import { Image, type ImageProps } from 'expo-image';
import { useState } from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';

import { Skeleton } from '@/ui/Skeleton';

type Props = Omit<ImageProps, 'source' | 'style'> & { source: string | null | undefined; style?: StyleProp<ViewStyle> };

/** A photo that shows the shimmering placeholder until it has loaded, then fades in. */
export function LazyImage({ source, style, transition = 260, ...rest }: Props) {
  const [loaded, setLoaded] = useState<string | null>(null);
  const done = () => setLoaded(source ?? null);

  return (
    <View style={[{ overflow: 'hidden' }, style]}>
      {source && loaded !== source ? <Skeleton height="100%" radius={0} style={StyleSheet.absoluteFill} /> : null}
      <Image {...rest} source={source} style={StyleSheet.absoluteFill} transition={transition} onLoad={done} onError={done} />
    </View>
  );
}
