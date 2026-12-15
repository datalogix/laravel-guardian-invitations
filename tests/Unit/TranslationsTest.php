<?php

namespace Datalogix\GuardianInvitations\Tests\Unit;

use Datalogix\Guardian\Testing\Concerns\ChecksPageTranslations;
use PHPUnit\Framework\TestCase;

class TranslationsTest extends TestCase
{
    use ChecksPageTranslations;

    protected static function packagePath(): string
    {
        return dirname(__DIR__, 2);
    }

    protected static function knownPageLines(): array
    {
        return ['This invitation has expired'];
    }

    protected static function knownViewLines(): array
    {
        return ['This invitation has expired'];
    }

    protected static function knownPhpLines(): array
    {
        return ['Logged in with the invitation link'];
    }
}
