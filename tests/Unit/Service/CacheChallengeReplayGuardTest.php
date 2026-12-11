<?php

declare(strict_types=1);

namespace Tito10047\AltchaBundle\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Tito10047\AltchaBundle\Service\CacheChallengeReplayGuard;

class CacheChallengeReplayGuardTest extends TestCase
{
    public function testFirstUseIsAllowedSecondIsNot(): void
    {
        $guard = new CacheChallengeReplayGuard(new ArrayAdapter());

        $this->assertTrue($guard->markUsed('signature-a', time() + 600));
        $this->assertFalse($guard->markUsed('signature-a', time() + 600));
        $this->assertTrue($guard->markUsed('signature-b', time() + 600));
    }

    public function testChallengeWithoutExpiryIsRemembered(): void
    {
        $guard = new CacheChallengeReplayGuard(new ArrayAdapter());

        $this->assertTrue($guard->markUsed('signature-a', null));
        $this->assertFalse($guard->markUsed('signature-a', null));
    }

    public function testWithoutCacheTheGuardIsANoOp(): void
    {
        $guard = new CacheChallengeReplayGuard(null);

        $this->assertTrue($guard->markUsed('signature-a', time() + 600));
        $this->assertTrue($guard->markUsed('signature-a', time() + 600));
    }
}
