<div class="space-y-6">
    <x-guardian::slot place="accept-invitation.top" />

    @if ($state === 'expired')
        <tk:form.section
            title:level="1"
            :toast="false"
            :title="__('This invitation has expired')"
            :subtitle="__('We can send a new link to :email.', ['email' => $email])"
            action="resend"
        >
            <x-guardian::slot place="accept-invitation.before" />

            <tk:submit :label="__('Send me a new link')" class="w-full" variant="accent" />
        </tk:form.section>
    @elseif ($state !== 'valid')
        <tk:section
            title:level="1"
            :title="$state === 'used'
                ? __('This invitation was already accepted')
                : __('This invitation link is not valid')"
            :subtitle="$state === 'used'
                ? __('Log in with the password you chose.')
                : __('Ask for another invitation.')"
            :separator="false"
        >
            <x-guardian::slot place="accept-invitation.before" />

            @if ($state === 'used' && ($loginUrl = guardian()->getLoginUrl()))
                <tk:button :label="__('Log in')" class="w-full" :href="$loginUrl" variant="accent" />
            @endif
        </tk:section>
    @else
        <tk:form.section
            title:level="1"
            :toast="false"
            :title="__('Welcome')"
            :subtitle="$email ? __('Choose a password for :email to start using your account.', ['email' => $email]) : __('Choose a password to start using your account.')"
        >
            <x-guardian::slot place="accept-invitation.before" />

            <tk:password
                :label="__('New password')"
                placeholder
                name="password"
                required
                autocomplete="new-password"
                autofocus
            />

            <tk:password
                :label="__('Confirm new password')"
                placeholder
                name="password_confirmation"
                required
                autocomplete="new-password"
            />

            <tk:submit :label="__('Choose my password')" class="w-full" variant="accent" />
        </tk:form.section>
    @endif

    <x-guardian::slot place="accept-invitation.after" />
</div>
