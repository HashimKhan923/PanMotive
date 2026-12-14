<?php

namespace App\Livewire\Storefront;

use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

/** Profile & password on phones = the app's (mobile/src/app/profile.tsx): name, phone, change password. */
class PhoneProfile extends Component
{
    public string $name = '';

    public string $phone = '';

    public string $current_password = '';

    public string $password = '';

    public function mount(): void
    {
        $this->name = (string) auth()->user()->name;
        $this->phone = \App\Rules\UsPhone::display(auth()->user()->phone);
    }

    public function saveProfile(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', new \App\Rules\UsPhone],
        ]);
        auth()->user()->forceFill(['name' => trim($data['name']), 'phone' => \App\Rules\UsPhone::clean($data['phone'] ?? null)])->save();
        $this->dispatch('toast', message: 'Profile saved');
    }

    public function savePassword(): void
    {
        $this->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', Password::defaults(), 'different:current_password'],
        ]);
        $user = auth()->user();
        $user->forceFill(['password' => Hash::make($this->password)])->save();
        // Like the app: changing the password signs the account out of the shopping app on every phone.
        $user->tokens()->delete();
        $this->reset('current_password', 'password');
        $this->dispatch('toast', message: 'Password changed. The app was signed out on your phones.');
    }

    public function render()
    {
        $u = auth()->user();

        return view('livewire.storefront.phone.profile', [
            'email' => $u->email,
            'linked' => array_values(array_filter([filled($u->google_id) ? 'Google' : null, filled($u->apple_id) ? 'Apple' : null])),
        ]);
    }
}
