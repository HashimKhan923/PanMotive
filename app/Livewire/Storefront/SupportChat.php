<?php

namespace App\Livewire\Storefront;

use App\Services\Support\SupportAssistant;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The help bubble on every shop page: an AI assistant for general questions, and a real hand-off to the
 * support mailbox when the shopper asks for a person (an email with the conversation + an admin alert).
 * The answers and the hand-off live in SupportAssistant, shared with the app's Help chat.
 */
class SupportChat extends Component
{
    /** Kept server-side only: the browser can't rewrite the conversation (that used to crash the page). */
    /** @var array<int, array{role: string, content: string}> */
    #[Locked]
    public array $messages = [];

    public string $input = '';

    #[Locked]
    public bool $thinking = false;

    /** Showing the "talk to a person" form. */
    #[Locked]
    public bool $handoff = false;

    #[Locked]
    public bool $handedOff = false;

    public string $email = '';

    /** True on the /help page: the app's full-screen Help chat instead of the floating bubble. */
    public bool $page = false;

    public const QUICK = ['Where is my order?', 'How do returns work?', 'Will this part fit my car?'];

    public function mount(): void
    {
        $this->email = (string) (auth()->user()?->email ?? '');
    }

    public function send(SupportAssistant $assistant): void
    {
        $text = Str::limit(trim($this->input), 1000, '');
        if ($text === '') {
            return;
        }

        // Cost guard: the AI call is a paid external request.
        $key = 'ai-chat:'.(auth()->id() ?: request()->ip());
        if (RateLimiter::tooManyAttempts($key, 20)) {
            $this->say('You\'re sending messages too quickly. Give it a minute.');

            return;
        }
        RateLimiter::hit($key, 60);

        $this->messages[] = ['role' => 'user', 'content' => $text];
        $this->input = '';

        if ($assistant->wantsPerson($text)) {
            $this->askForPerson();

            return;
        }

        $this->say($assistant->reply($this->messages));
    }

    /** One of the suggested questions on the Help page. */
    public function ask(int $i, SupportAssistant $assistant): void
    {
        if (isset(self::QUICK[$i])) {
            $this->input = self::QUICK[$i];
            $this->send($assistant);
        }
    }

    public function askForPerson(): void
    {
        if ($this->handedOff) {
            $this->say('Your request is already with our support team. They\'ll reply by email.');

            return;
        }
        $this->handoff = true;
        $this->say('Sure. Leave your email and our support team will reply there, usually within one business day.');
    }

    public function requestHuman(SupportAssistant $assistant): void
    {
        if ($this->handedOff) {
            return;
        }
        $this->validate(['email' => 'required|email:rfc|max:190'], ['email.required' => 'Add your email so we can reply.', 'email.email' => 'That email doesn\'t look right.']);

        $key = 'support-handoff:'.(auth()->id() ?: request()->ip());
        if (RateLimiter::tooManyAttempts($key, 3)) {
            $this->addError('email', 'We already have your request. Please wait for our reply.');

            return;
        }
        RateLimiter::hit($key, 3600);

        $assistant->handOff($this->email, $this->messages, auth()->user(), (string) request()->header('Referer', url()->previous()));

        $this->handoff = false;
        $this->handedOff = true;
        $this->say("Thanks. Our support team has your message and will reply to {$this->email}.");
    }

    private function say(string $text): void
    {
        $this->messages[] = ['role' => 'assistant', 'content' => $text];
        $this->messages = array_slice($this->messages, -40);
    }

    public function render()
    {
        return view($this->page ? 'livewire.storefront.support-chat-page' : 'livewire.storefront.support-chat');
    }
}
