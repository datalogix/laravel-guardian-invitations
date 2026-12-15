<div>
    @if ($state === 'expired')
        <x-guardian::card
            page="accept-invitation"
            :title="__('This invitation has expired')"
            :description="__('We can send a new link to :email.', ['email' => $email ?? ''])"
        >
            <x-guardian::form wire:submit="resend">
                <x-guardian::button type="submit" full>{{ __('Send me a new link') }}</x-guardian::button>
            </x-guardian::form>
        </x-guardian::card>
    @elseif ($state !== 'valid')
        <x-guardian::card
            page="accept-invitation"
            :title="$state === 'used' ? __('This invitation was already accepted') : __('This invitation link is not valid')"
            :description="$state === 'used' ? __('Log in with the password you chose.') : __('Ask for another invitation.')"
        >
            @if ($state === 'used' && ($loginUrl = guardian()->getLoginUrl()))
                <x-guardian::link :href="$loginUrl" class="block text-center">{{ __('Log in') }}</x-guardian::link>
            @endif
        </x-guardian::card>
    @else
        <x-guardian::card
            page="accept-invitation"
            :title="__('Welcome')"
            :description="$email ? __('Choose a password for :email to start using your account.', ['email' => $email]) : __('Choose a password to start using your account.')"
        >
            <x-guardian::form wire:submit="submit">
                <x-guardian::field
                    :label="__('New password')"
                    name="password"
                    type="password"
                    autocomplete="new-password"
                    autofocus
                />

                <x-guardian::field
                    :label="__('Confirm new password')"
                    name="password_confirmation"
                    type="password"
                    autocomplete="new-password"
                />

                <x-guardian::button type="submit" full>{{ __('Choose my password') }}</x-guardian::button>
            </x-guardian::form>
        </x-guardian::card>
    @endif
</div>
