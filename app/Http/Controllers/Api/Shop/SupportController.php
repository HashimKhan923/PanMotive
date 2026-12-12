<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Controllers\Controller;
use App\Services\Support\SupportAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The app's Help chat, the same assistant as the website's help bubble (SupportAssistant).
 * The app keeps the conversation on the phone and sends the last messages with each turn;
 * they are cleaned and capped here, so nothing the phone sends can grow the AI prompt.
 */
class SupportController extends Controller
{
    /** @return array<int, array{role: string, content: string}> */
    private function conversation(Request $request): array
    {
        $request->validate([
            'messages' => 'required|array|min:1|max:40',
            'messages.*.role' => 'required|in:user,assistant',
            'messages.*.content' => 'required|string|max:2000',
        ]);

        return collect($request->input('messages'))->take(-20)
            ->map(fn ($m) => ['role' => $m['role'], 'content' => Str::limit(trim((string) $m['content']), 1000, '')])
            ->filter(fn ($m) => $m['content'] !== '')->values()->all();
    }

    private function who(Request $request): string
    {
        return (string) ($request->user()?->id ?: $request->header('X-Device-Id') ?: $request->ip());
    }

    public function chat(Request $request, SupportAssistant $assistant): JsonResponse
    {
        $messages = $this->conversation($request);
        $last = collect($messages)->last();
        abort_unless($last && $last['role'] === 'user', 422, 'Type a question first.');

        // Cost guard: the AI call is a paid external request (same limit as the website).
        $key = 'ai-chat:'.$this->who($request);
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return response()->json(['reply' => "You're sending messages too quickly. Give it a minute.", 'handoff' => false]);
        }
        RateLimiter::hit($key, 60);

        if ($assistant->wantsPerson($last['content'])) {
            return response()->json(['reply' => 'Sure. Leave your email and our support team will reply there, usually within one business day.', 'handoff' => true]);
        }

        return response()->json(['reply' => $assistant->reply($messages), 'handoff' => false]);
    }

    public function handOff(Request $request, SupportAssistant $assistant): JsonResponse
    {
        $data = $request->validate(['email' => 'required|email:rfc|max:190'], [
            'email.required' => 'Add your email so we can reply.', 'email.email' => "That email doesn't look right.",
        ]);
        $messages = $request->has('messages') ? $this->conversation($request) : [];

        $key = 'support-handoff:'.$this->who($request);
        abort_if(RateLimiter::tooManyAttempts($key, 3), 429, 'We already have your request. Please wait for our reply.');
        RateLimiter::hit($key, 3600);

        $assistant->handOff($data['email'], $messages, $request->user(), 'Panmotive app');

        return response()->json(['message' => "Thanks. Our support team has your message and will reply to {$data['email']}."]);
    }
}
