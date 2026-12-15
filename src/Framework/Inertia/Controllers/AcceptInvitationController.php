<?php

namespace Datalogix\GuardianInvitations\Framework\Inertia\Controllers;

use Datalogix\Guardian\Framework\Inertia\Controllers\PageController;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\Guardian\Support\Status;
use Datalogix\GuardianInvitations\Actions\AcceptInvitation as AcceptInvitationAction;
use Datalogix\GuardianInvitations\Actions\RequestNewInvitation;
use Datalogix\GuardianInvitations\Exceptions\InvitationException;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class AcceptInvitationController extends PageController
{
    protected static function page(): string
    {
        return 'accept-invitation';
    }

    public static function endpoints(): array
    {
        return [
            'submit' => ['post', '', 'submit'],
            'resend' => ['post', '/resend', 'resend'],
        ];
    }

    protected function props(Request $request): array
    {
        [$state, $user] = app(Invitations::class)->linkState($request);
        $feature = InvitationsPlugin::get()->getAcceptInvitationFeature();

        return [
            'state' => $state,
            'email' => $user === null ? null : UserAttributes::get($user, 'email'),
            'loginUrl' => Guardian::getLoginUrl(),
            // Posted with the query of the link, so its signature still covers the token.
            'endpoints' => [
                'submit' => $feature->getEndpointUrl('submit').'?'.$request->getQueryString(),
                'resend' => $feature->getEndpointUrl('resend').'?'.$request->getQueryString(),
            ],
        ];
    }

    /**
     * @return mixed
     */
    public function submit(Request $request)
    {
        if (! URL::hasCorrectSignature($request)) {
            abort(403);
        }

        // Opened before the link expired: back to the page, which offers to send a new one.
        if (! URL::signatureHasNotExpired($request)) {
            return redirect()->to(InvitationsPlugin::get()->getAcceptInvitationFeature()->getUrl().'?'.$request->getQueryString());
        }

        $action = app(AcceptInvitationAction::class);
        $data = $request->validate($action::rules());

        $result = $action((string) $request->query('user'), (string) $request->query('token'), $data);

        return $this->respond($result->toResponse(InvitationsPlugin::get()->getAcceptInvitationFeature()->getResponse()), $request);
    }

    /**
     * @return mixed
     */
    public function resend(Request $request)
    {
        // Signed for the page of the link, not this endpoint: checked against it, expired or not.
        $link = Request::create(InvitationsPlugin::get()->getAcceptInvitationFeature()->getUrl().'?'.$request->getQueryString());

        if (! URL::hasCorrectSignature($link)) {
            abort(403);
        }

        // A new link would end the one that still works.
        if (app(Invitations::class)->linkState($link)[0] !== 'expired') {
            return back();
        }

        try {
            app(RequestNewInvitation::class)((string) $request->query('user'), (string) $request->query('token'));
        } catch (InvitationException $exception) {
            return back()->withErrors($exception->errors());
        }

        Status::flash('We sent you a new link. Check your e-mail.', 'success');

        return back();
    }
}
