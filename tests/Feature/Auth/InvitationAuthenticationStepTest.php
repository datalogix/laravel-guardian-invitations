<?php

namespace Datalogix\GuardianInvitations\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\AuthenticationFlowResult;
use Datalogix\Guardian\Support\PostAuthenticationFlow;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianInvitations\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Fixtures\Steps\AcceptTermsStep;
use Illuminate\Support\Facades\Notification;

class InvitationAuthenticationStepTest extends TestCase
{
    protected function fortresses(): array
    {
        return [
            Fortress::make()->admin()->default()->plugin(InvitationsPlugin::make())->authenticationStep('terms', AcceptTermsStep::class),
            Fortress::make()->basic()->id('shop')->path('shop'),
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_signing_in_another_way_accepts_the_invitation_only_once_the_steps_are_passed(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Needs Terms', 'email' => 'jane@example.com']);
        $flow = app(PostAuthenticationFlow::class);

        $this->assertEquals(AuthenticationFlowResult::pending('terms'), $flow->handle($user, method: 'passkey'));
        $this->assertNotNull($user->fresh()->invited_at);

        $flow->finalize($user->fresh(), details: ['terms' => 'accepted']);

        $this->assertNull($user->fresh()->invited_at);
    }

    public function test_signing_in_to_a_fortress_without_invitations_accepts_it_too(): void
    {
        $user = InvitationsPlugin::get()->invite(['name' => 'Jane', 'email' => 'jane@example.com']);
        Guardian::setCurrentFortress(Guardian::getFortress('shop'));

        app(PostAuthenticationFlow::class)->handle($user->fresh());

        $this->assertNull($user->fresh()->invited_at);
    }
}
