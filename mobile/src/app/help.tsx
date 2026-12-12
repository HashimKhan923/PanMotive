import { useMutation } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useRef, useState } from 'react';
import { FlatList, KeyboardAvoidingView, Platform, StyleSheet, TextInput, View } from 'react-native';
import Animated, { FadeIn } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { ApiError, post } from '@/api/client';
import { useSession } from '@/state/session';
import { Button } from '@/ui/Button';
import { Icon } from '@/ui/Icon';
import { haptic, Press } from '@/ui/Press';
import { Text } from '@/ui/Text';
import { toast } from '@/ui/Toast';
import { easeOut } from '@/theme/motion';
import { useTheme } from '@/theme/theme';
import { font, palette, radius } from '@/theme/tokens';

type Msg = { role: 'user' | 'assistant'; content: string };

const GREETING: Msg = {
  role: 'assistant',
  content: "Hi, I'm Panmotive's help assistant. Ask about orders, shipping, returns or fitment. For anything else, tap Talk to a person.",
};
const QUICK = ['Where is my order?', 'How do returns work?', 'Will this part fit my car?'];

/**
 * Help: the same assistant as the website's help bubble, and a real hand-off to the support team
 * (they reply by email). The conversation lives on the phone; the server checks and caps it.
 */
export default function HelpScreen() {
  const { c } = useTheme();
  const insets = useSafeAreaInsets();
  const user = useSession((s) => s.user);
  const [messages, setMessages] = useState<Msg[]>([GREETING]);
  const [text, setText] = useState('');
  const [handoff, setHandoff] = useState(false);
  const [handedOff, setHandedOff] = useState(false);
  const [email, setEmail] = useState(user?.email ?? '');
  const list = useRef<FlatList<Msg>>(null);

  // Only real turns go to the server (not the local greeting).
  const turns = (all: Msg[]) => all.filter((m) => m !== GREETING).slice(-20);

  const ask = useMutation({
    mutationFn: (all: Msg[]) => post<{ reply: string; handoff: boolean }>('/support/chat', { messages: turns(all) }),
    onSuccess: (r) => {
      setMessages((m) => [...m, { role: 'assistant', content: r.reply }]);
      if (r.handoff && !handedOff) setHandoff(true);
    },
    onError: (e) =>
      setMessages((m) => [...m, { role: 'assistant', content: e instanceof ApiError ? e.message : "I couldn't reach the help desk. Check your connection and try again." }]),
  });

  const request = useMutation({
    mutationFn: () => post<{ message: string }>('/support/request', { email: email.trim(), messages: turns(messages).length ? turns(messages) : undefined }),
    onSuccess: (r) => {
      haptic('success');
      setHandoff(false);
      setHandedOff(true);
      setMessages((m) => [...m, { role: 'assistant', content: r.message }]);
    },
    onError: (e) => toast(e instanceof ApiError ? e.message : 'Not sent. Try again.', 'error'),
  });

  const send = (value: string) => {
    const q = value.trim().slice(0, 1000);
    if (!q || ask.isPending) return;
    const next: Msg[] = [...messages, { role: 'user', content: q }];
    setMessages(next);
    setText('');
    ask.mutate(next);
  };

  const talkToPerson = () => {
    if (handedOff) return toast('Our support team already has your request. They will reply by email.', 'info');
    setHandoff(true);
    setMessages((m) => [...m, { role: 'assistant', content: 'Sure. Leave your email and our support team will reply there, usually within one business day.' }]);
  };

  return (
    <KeyboardAvoidingView style={{ flex: 1, backgroundColor: c.bg }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <View style={[styles.top, { paddingTop: insets.top + 4, borderBottomColor: c.line }]}>
        <Press onPress={() => router.back()} style={styles.iconBtn} accessibilityLabel="Back">
          <Icon name="arrow-left" size={22} />
        </Press>
        <View style={[styles.avatar, { backgroundColor: palette.charcoal }]}>
          <Icon name="help" size={20} color="#fff" />
        </View>
        <View style={{ flex: 1 }}>
          <Text variant="bodyStrong">Help</Text>
          <Text variant="small" tone="muted" style={{ fontSize: 11 }}>
            Answers right away · a person replies by email
          </Text>
        </View>
      </View>

      <FlatList
        ref={list}
        data={messages}
        keyExtractor={(_, i) => String(i)}
        contentContainerStyle={{ padding: 16, gap: 8 }}
        onContentSizeChange={() => list.current?.scrollToEnd({ animated: true })}
        renderItem={({ item: m }) => {
          const mine = m.role === 'user';
          return (
            <Animated.View entering={FadeIn.duration(240).easing(easeOut)} style={{ alignItems: mine ? 'flex-end' : 'flex-start' }}>
              <View style={[styles.bubble, mine ? { backgroundColor: palette.red, borderBottomRightRadius: 6 } : { backgroundColor: c.surface2, borderBottomLeftRadius: 6 }]}>
                <Text variant="body" style={{ color: mine ? '#fff' : c.fg }}>
                  {m.content}
                </Text>
              </View>
            </Animated.View>
          );
        }}
        ListFooterComponent={
          <View style={{ gap: 10, marginTop: 4 }}>
            {ask.isPending ? (
              <Text variant="small" tone="muted">
                Typing…
              </Text>
            ) : null}
            {messages.length === 1 ? (
              <View style={styles.quick}>
                {QUICK.map((q) => (
                  <Press key={q} onPress={() => send(q)} haptic="selection" style={[styles.chip, { borderColor: c.line, backgroundColor: c.surface }]}>
                    <Text variant="small">{q}</Text>
                  </Press>
                ))}
              </View>
            ) : null}
            {handoff ? (
              <Animated.View entering={FadeIn.duration(240).easing(easeOut)} style={[styles.handoff, { borderColor: c.line, backgroundColor: c.surface }]}>
                <Text variant="smallStrong">Your email</Text>
                <TextInput
                  value={email}
                  onChangeText={setEmail}
                  placeholder="you@example.com"
                  placeholderTextColor={c.muted}
                  keyboardType="email-address"
                  autoCapitalize="none"
                  autoComplete="email"
                  style={[styles.field, { color: c.fg, borderColor: c.line, backgroundColor: c.bg }]}
                />
                <Button title="Send to support" kind="accent" block loading={request.isPending} onPress={() => request.mutate()} />
              </Animated.View>
            ) : null}
          </View>
        }
      />

      <View style={[styles.composer, { paddingBottom: insets.bottom + 8, borderTopColor: c.line, backgroundColor: c.bg }]}>
        {!handoff && !handedOff ? (
          <Press onPress={talkToPerson} haptic="selection" style={styles.person} accessibilityRole="button">
            <Icon name="user" size={16} color={c.muted} />
            <Text variant="small" tone="muted" style={{ textDecorationLine: 'underline' }}>
              Talk to a person
            </Text>
          </Press>
        ) : null}
        <View style={{ flexDirection: 'row', alignItems: 'flex-end', gap: 8 }}>
          <TextInput
            value={text}
            onChangeText={setText}
            placeholder="Ask a question"
            placeholderTextColor={c.muted}
            multiline
            maxLength={1000}
            style={[styles.input, { color: c.fg, backgroundColor: c.surface, borderColor: c.line }]}
          />
          <Press onPress={() => send(text)} style={[styles.circle, { backgroundColor: text.trim() ? palette.red : c.surface2 }]} accessibilityLabel="Send">
            <Icon name="arrow-right" size={20} color={text.trim() ? '#fff' : c.muted} />
          </Press>
        </View>
      </View>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  top: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingHorizontal: 8, paddingBottom: 8, borderBottomWidth: StyleSheet.hairlineWidth },
  iconBtn: { width: 44, height: 44, alignItems: 'center', justifyContent: 'center' },
  avatar: { width: 38, height: 38, borderRadius: 11, alignItems: 'center', justifyContent: 'center' },
  bubble: { maxWidth: '84%', borderRadius: 18, paddingHorizontal: 14, paddingVertical: 10 },
  quick: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: { borderWidth: 1, borderRadius: radius.pill, paddingHorizontal: 12, paddingVertical: 8 },
  handoff: { borderWidth: 1, borderRadius: radius.lg, padding: 14, gap: 10 },
  field: { borderWidth: 1, borderRadius: radius.md, paddingHorizontal: 12, minHeight: 44, fontFamily: font.regular, fontSize: 15 },
  composer: { borderTopWidth: StyleSheet.hairlineWidth, paddingHorizontal: 12, paddingTop: 8, gap: 8 },
  person: { flexDirection: 'row', alignItems: 'center', gap: 6, alignSelf: 'flex-start' },
  input: { flex: 1, minHeight: 44, maxHeight: 120, borderWidth: 1, borderRadius: 22, paddingHorizontal: 16, paddingTop: 11, paddingBottom: 11, fontFamily: font.regular, fontSize: 15 },
  circle: { width: 44, height: 44, borderRadius: 22, alignItems: 'center', justifyContent: 'center' },
});
