<?php

declare(strict_types=1);

namespace Tito10047\AltchaBundle\Tests\Functional;

use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\SolveChallengeOptions;
use Tito10047\AltchaBundle\Service\DriverKeyProviderInterface;
use Tito10047\AltchaBundle\Tests\App\KernelTestCase;
use Tito10047\AltchaBundle\Validator\Altcha as AltchaConstraint;

/**
 * Checks the service wiring: the validator built by the bundle's container
 * refuses a solved challenge the second time it is submitted.
 */
class ReplayGuardWiringTest extends KernelTestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();
        unset($_SERVER['APP_SECRET'], $_ENV['APP_SECRET']);
    }

    public function testContainerValidatorRefusesReusedChallenge(): void
    {
        // the Twig test app signs challenges with %env(APP_SECRET)%: give it a known value
        $_SERVER['APP_SECRET'] = $_ENV['APP_SECRET'] = 'replay-guard-test-secret';
        static::bootKernel(['configDir' => 'Twig/config']);
        $container = static::getContainer();

        // a challenge signed with the app's own keys, solved once (low cost keeps the test fast)
        $algorithm = $container->get(DriverKeyProviderInterface::class)->getAlgorithm();
        $altcha = new Altcha('replay-guard-test-secret');
        $challenge = $altcha->createChallenge(new CreateChallengeOptions(
            algorithm: $algorithm,
            cost: 100,
            counter: random_int(100, 200),
            expiresAt: (new \DateTime())->modify('+1 day'),
        ));
        $solution = $altcha->solveChallenge(new SolveChallengeOptions(
            algorithm: $algorithm,
            challenge: $challenge,
        ));
        $payload = base64_encode(json_encode(['challenge' => $challenge, 'solution' => $solution]));

        $validator = $container->get('validator');

        $first = $validator->validate($payload, new AltchaConstraint());
        $this->assertCount(0, $first, 'first submission must pass: '.$first);
        $this->assertCount(1, $validator->validate($payload, new AltchaConstraint()), 'the same solved challenge must be refused the second time');
    }
}
