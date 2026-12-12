<?php

namespace App\Services\Support;

use App\Models\AdminAlert;
use App\Models\User;
use App\Notifications\AccountNotice;
use App\Services\AI\AiClient;
use App\Support\MailSettings;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Customer support for shoppers, shared by the website's help bubble and the app's Help chat:
 * an AI assistant for general questions, and a real hand-off to the support mailbox (email with
 * the conversation + an admin alert) when the shopper asks for a person.
 */
class SupportAssistant
{
    public const SYSTEM_PROMPT = "You are Panmotive's customer support assistant for an automotive parts marketplace. "
        .'Help with order status, return policy (30-day returns, buyer-initiated via Order page), shipping questions, '
        ."and general fitment guidance. If asked something requiring account-specific data you don't have access to, "
        .'or anything about payments/disputes, tell the customer to tap "Talk to a person" and stop there. '
        .'Keep responses under 4 sentences.';

    public const FALLBACK = "I'm having trouble answering right now. Tap \"Talk to a person\" and our team will email you.";

    public function __construct(private AiClient $ai) {}

    /** True when the shopper is asking for a human, so we offer the hand-off instead of an AI answer. */
    public function wantsPerson(string $text): bool
    {
        return (bool) preg_match('/\b(human|person|agent|someone real|real person|representative)\b/i', $text);
    }

    /** @param  array<int, array{role: string, content: string}>  $messages */
    public function reply(array $messages): string
    {
        $history = collect($messages)->take(-12)->map(fn ($m) => "{$m['role']}: {$m['content']}")->implode("\n");

        return $this->ai->complete(self::SYSTEM_PROMPT, $history, maxTokens: 300) ?: self::FALLBACK;
    }

    /** @param  array<int, array{role: string, content: string}>  $messages */
    public function handOff(string $email, array $messages, ?User $who, string $page = ''): void
    {
        $transcript = collect($messages)
            ->map(fn ($m) => ($m['role'] === 'user' ? 'Shopper' : 'Assistant').': '.$m['content'])
            ->implode("\n\n");
        $body = "A shopper asked to talk to a person.\n\n"
            ."Reply to: {$email}".($who ? " (signed in as {$who->name}, user #{$who->id})" : ' (guest)')."\n"
            .'Page: '.Str::limit($page, 200)."\n\n"
            ."Conversation:\n\n".($transcript ?: '(no messages)');

        Notification::route('mail', MailSettings::supportEmail())
            ->notify(new AccountNotice('Support request from '.$email, $body));
        $lastAsk = (string) (collect($messages)->where('role', 'user')->last()['content'] ?? '');
        AdminAlert::create(['type' => 'support_request', 'message' => Str::limit('Support request from '.$email.': '.$lastAsk, 250)]);
    }
}
