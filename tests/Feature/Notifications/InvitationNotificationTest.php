<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Notifications;

use Datalogix\GuardianInvitations\Notifications\InvitationNotification;

test('the e-mail links to the page and tells when the link expires', function () {
    $mail = (new InvitationNotification('https://example.com/invitation', 72))->toMail($this->createUser());

    expect($mail->subject)->toBe('You are invited to Guardian Tests');
    expect($mail->actionUrl)->toBe('https://example.com/invitation');
    expect($mail->outroLines)->toContain('This link expires in 72 hours.');
});
