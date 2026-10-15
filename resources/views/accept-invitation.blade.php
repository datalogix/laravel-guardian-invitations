<tk:page.auth.accept-invitation
    :$email
    :status="$state === 'valid' ? null : $state"
    :login-url="guardian()->loginUrl() ?: false"
    new-password-confirmation:label="Confirm new password"
/>
