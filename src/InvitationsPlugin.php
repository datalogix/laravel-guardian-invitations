<?php

namespace Datalogix\GuardianInvitations;

use BackedEnum;
use Closure;
use Datalogix\Guardian\Enums\Framework;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianInvitations\Features\InvitationFeature;
use Datalogix\GuardianInvitations\Framework\Inertia\Controllers\AcceptInvitationController;
use Datalogix\GuardianInvitations\Framework\Livewire\Pages\AcceptInvitation;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Datalogix\GuardianInvitations\Support\Prunables\InvitationsPrunable;
use Datalogix\GuardianPluginKit\AbstractPlugin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Accounts made by the application, like an admin's, whose users choose the password from an e-mailed
 * link, for a fortress: one instance each, made with `InvitationsPlugin::make(...)`.
 */
class InvitationsPlugin extends AbstractPlugin
{
    protected Fortress $fortress;

    /**
     * @var array<string, mixed>
     */
    protected array $options;

    protected int $expireHours = 72;

    protected int|false $pruneDays = false;

    protected int|false $resendMaxAttempts = 3;

    /**
     * Takes what `configure()` takes.
     */
    public function __construct(
        string|Closure|array|false|null $routeAction = null,
        ?string $routeSlug = null,
        ?string $routeName = null,
        string|Closure|null $response = null,
        int|false|null $maxAttempts = null,
        BackedEnum|string|null $layout = null,
        ?int $expireHours = null,
        int|false|null $pruneAfterDays = null,
        int|false|null $resendMaxAttempts = null,
    ) {
        $this->options = array_filter(get_defined_vars(), fn ($value) => $value !== null);
    }

    public function getId(): string
    {
        return 'invitations';
    }

    public static function for(Fortress $fortress): static
    {
        return $fortress->getPlugin(static::class);
    }

    /**
     * Whether the fortress has the plugin, with its page on.
     */
    public static function enabledFor(Fortress $fortress): bool
    {
        return $fortress->hasPlugin(static::class) && static::for($fortress)->getInvitationFeature()->hasFeature();
    }

    public function register(Fortress $fortress): void
    {
        $this->fortress = $fortress;

        Guardian::registerPages(Framework::Livewire, ['accept-invitation' => AcceptInvitation::class]);
        Guardian::registerPages(Framework::Inertia, ['accept-invitation' => AcceptInvitationController::class]);

        $fortress->feature(InvitationFeature::class);

        $this->configure(...$this->options);

        $fortress
            ->migration(
                dirname(__DIR__).'/database/migrations/2026_01_01_000007_add_invited_at_column_to_users_table.php',
                fn () => $this->getInvitationFeature()->hasFeature(),
            )
            ->prunable('invitations', InvitationsPrunable::class, fn () => $this->getInvitationFeature()->hasFeature() && $this->pruneDays !== false)
            ->sendsEmailsWhen('invitations', fn () => $this->getInvitationFeature()->hasFeature());
    }

    /**
     * Only what is passed changes: calling it again keeps the rest. The link works for `expireHours`:
     * see `invite()`. `pruneAfterDays` deletes, with `guardian:prune`, the accounts whose invitation
     * was not accepted within that many days. `resendMaxAttempts` is how many new links an expired
     * one may ask for in an hour.
     */
    public function configure(
        string|Closure|array|false|null $routeAction = null,
        ?string $routeSlug = null,
        ?string $routeName = null,
        string|Closure|null $response = null,
        int|false|null $maxAttempts = null,
        BackedEnum|string|null $layout = null,
        ?int $expireHours = null,
        int|false|null $pruneAfterDays = null,
        int|false|null $resendMaxAttempts = null,
    ): static {
        $this->getInvitationFeature()->configure($routeAction, $routeSlug, $routeName, $response, $maxAttempts, $layout);

        $this->expireHours = max(1, $expireHours ?? $this->expireHours);
        $this->resendMaxAttempts = $resendMaxAttempts ?? $this->resendMaxAttempts;

        if ($pruneAfterDays !== null) {
            $this->pruneDays = $pruneAfterDays === false ? false : max(1, $pruneAfterDays);
        }

        return $this;
    }

    public function getFortress(): Fortress
    {
        return $this->fortress;
    }

    public function getInvitationFeature(): InvitationFeature
    {
        return $this->fortress->getFeature(InvitationFeature::class);
    }

    public function getInvitationResendMaxAttempts(): int|false
    {
        return $this->resendMaxAttempts;
    }

    /**
     * Makes the account (`['name' => ..., 'email' => ...]`), or takes a pending one to invite again, and e-mails the link.
     *
     * @param  array<string, mixed>|Model  $user
     */
    public function invite(array|Model $user): Model
    {
        return app(Invitations::class)->invite($this->fortress, $user);
    }

    public function pendingInvitations(): Builder
    {
        return app(Invitations::class)->pending($this->fortress);
    }

    public function isInvitationPending(Model $user): bool
    {
        return app(Invitations::class)->isPending($this->fortress, $user);
    }

    public function revokeInvitation(Model $user): void
    {
        app(Invitations::class)->revoke($this->fortress, $user);
    }

    public function getInvitationColumn(): string
    {
        return Invitations::column();
    }

    public function getInvitationPruneDays(): int|false
    {
        return $this->pruneDays;
    }

    public function getInvitationExpireHours(): int
    {
        return $this->expireHours;
    }
}
