<?php

namespace Datalogix\GuardianInvitations\Tests\Concerns;

use Datalogix\GuardianInvitations\Notifications\InvitationNotification;
use Illuminate\Support\Facades\Notification;

/**
 * The link of the invitation e-mail, sent while notifications are faked.
 */
trait ReadsInvitationLinks
{
    protected function linkSentTo($user): string
    {
        $url = null;

        Notification::assertSentTo($user, InvitationNotification::class, function (InvitationNotification $notification) use (&$url): true {
            $url = $notification->url;

            return true;
        });

        return $url;
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function userAndToken(string $link): array
    {
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        return [$query['user'], $query['token']];
    }
}
