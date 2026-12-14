<?php

namespace App\Livewire\Storefront;

use App\Livewire\Actions\Logout;
use App\Models\AppPushToken;
use App\Services\Auth\SocialAccountService;
use Illuminate\Support\Facades\Hash;
use Livewire\Component;

/**
 * Delete account = the app's (mobile/src/app/delete-account.tsx), same rules as the app's API:
 * password (or typing DELETE for Google/Apple sign-ins), and only shopper-only accounts.
 */
class PhoneDeleteAccount extends Component
{
    public string $password = '';

    public string $confirm = '';

    public function delete(Logout $logout): void
    {
        $user = auth()->user();
        $social = $this->social();

        $ok = ($this->password !== '' && Hash::check($this->password, (string) $user->password))
            || ($social && strtoupper(trim($this->confirm)) === 'DELETE');
        if (! $ok) {
            $this->addError($social && $this->password === '' ? 'confirm' : 'password', $social && $this->password === '' ? 'Type DELETE to confirm.' : 'That password isn\'t right.');

            return;
        }
        if ($user->hasAnyRole(SocialAccountService::STAFF) || $user->sellerProfile) {
            $this->addError('password', 'This account also runs a store or staff access. Please contact support to close it.');

            return;
        }

        $user->tokens()->delete();
        AppPushToken::where('user_id', $user->id)->delete();
        $logout();
        $user->delete();

        session()->flash('status', 'Your account has been deleted.');
        $this->redirect('/');
    }

    private function social(): bool
    {
        $u = auth()->user();

        return filled($u->google_id) || filled($u->apple_id);
    }

    public function render()
    {
        return view('livewire.storefront.phone.delete-account', ['social' => $this->social()]);
    }
}
