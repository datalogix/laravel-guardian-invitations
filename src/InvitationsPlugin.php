<?php

namespace Datalogix\GuardianInvitations;

use BackedEnum;
use Closure;
use Datalogix\Guardian\AbstractPlugin;
use Datalogix\Guardian\Enums\Framework;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianInvitations\Features\AcceptInvitationFeature;
use Datalogix\GuardianInvitations\Framework\Inertia\Controllers\AcceptInvitationController;
use Datalogix\GuardianInvitations\Framework\Livewire\Pages\AcceptInvitation;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Datalogix\GuardianInvitations\Support\Prunables\InvitationsPrunable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Accounts made by the application, like an admin's, whose users choose the password from an e-mailed
 * link, for a fortress: one instance each, made with `InvitationsPlugin::make(...)`.
 */
class InvitationsPlugin extends AbstractPlugin
{
    protected int $linkExpireHours = 72;

    protected int|false $pruneDays = false;

    protected int|false $acceptInvitationResendMaxAttempts = 3;

    public function getId(): string
    {
        return 'invitations';
    }

    /**
     * While its page is on.
     */
    public function isEnabled(): bool
    {
        return $this->getAcceptInvitationFeature()->isEnabled();
    }

    protected function setUp(Fortress $fortress): void
    {
        Guardian::registerPages(Framework::Livewire, ['accept-invitation' => AcceptInvitation::class]);
        Guardian::registerPages(Framework::Inertia, ['accept-invitation' => AcceptInvitationController::class]);

        $fortress->feature(AcceptInvitationFeature::class);
        $this->getAcceptInvitationFeature()->configure();

        $fortress
            ->migration(dirname(__DIR__).'/database/migrations/2026_01_01_000600_add_invited_at_column_to_users_table.php', fn (): bool => $this->isEnabled())
            ->prunable('invitations', InvitationsPrunable::class, fn (): bool => $this->isEnabled() && $this->pruneDays !== false)
            ->sendsEmailsWhen('invitations', fn (): bool => $this->isEnabled());
    }

    /**
     * Only what is passed changes: calling it again keeps the rest. The link works for `linkExpireHours`:
     * see `invite()`. `pruneAfterDays` deletes, with `guardian:prune`, the accounts whose invitation
     * was not accepted within that many days. `acceptInvitationResendMaxAttempts` is how many new links an
     * expired one may ask for in an hour.
     *
     * @param  string|Closure|array<int, string>|false|null  $acceptInvitationRouteAction
     * @param  list<string>|null  $acceptInvitationAliases
     */
    public function configure(
        ?bool $acceptInvitation = null,
        string|Closure|array|false|null $acceptInvitationRouteAction = null,
        ?string $acceptInvitationRouteSlug = null,
        ?string $acceptInvitationRouteName = null,
        string|Closure|null $acceptInvitationResponse = null,
        int|false|null $acceptInvitationMaxAttempts = null,
        BackedEnum|string|null $acceptInvitationLayout = null,
        ?array $acceptInvitationAliases = null,
        int|false|null $acceptInvitationResendMaxAttempts = null,
        ?int $linkExpireHours = null,
        int|false|null $pruneAfterDays = null,
    ): static {
        $this->configureFeature($this->getAcceptInvitationFeature(), $acceptInvitation, $acceptInvitationRouteAction, $acceptInvitationRouteSlug, $acceptInvitationRouteName, $acceptInvitationResponse, $acceptInvitationMaxAttempts, $acceptInvitationLayout, $acceptInvitationAliases);

        $this->linkExpireHours = max(1, $linkExpireHours ?? $this->linkExpireHours);
        $this->acceptInvitationResendMaxAttempts = $acceptInvitationResendMaxAttempts ?? $this->acceptInvitationResendMaxAttempts;

        if ($pruneAfterDays !== null) {
            $this->pruneDays = $pruneAfterDays === false ? false : max(1, $pruneAfterDays);
        }

        return $this;
    }

    public function getAcceptInvitationFeature(): AcceptInvitationFeature
    {
        return $this->fortress->getFeature(AcceptInvitationFeature::class);
    }

    public function getAcceptInvitationResendMaxAttempts(): int|false
    {
        return $this->acceptInvitationResendMaxAttempts;
    }

    /**
     * Makes the account (`['name' => ..., 'email' => ...]`), or takes a pending one to invite again, and e-mails the link.
     *
     * @param  array<string, mixed>|(Model&Authenticatable)  $user
     * @return Model&Authenticatable
     */
    public function invite(array|Model $user): Model
    {
        return app(Invitations::class)->invite($this->fortress, $user);
    }

    /**
     * @return Builder<Model&Authenticatable>
     */
    public function pendingInvitations(): Builder
    {
        return app(Invitations::class)->pending($this->fortress);
    }

    /**
     * @param  Model&Authenticatable  $user
     */
    public function isInvitationPending(Model $user): bool
    {
        return app(Invitations::class)->isPending($this->fortress, $user);
    }

    /**
     * @param  Model&Authenticatable  $user
     */
    public function revokeInvitation(Model $user): void
    {
        app(Invitations::class)->revoke($this->fortress, $user);
    }

    public function getColumn(): string
    {
        return Invitations::column();
    }

    public function getPruneAfterDays(): int|false
    {
        return $this->pruneDays;
    }

    public function getLinkExpireHours(): int
    {
        return $this->linkExpireHours;
    }
}
