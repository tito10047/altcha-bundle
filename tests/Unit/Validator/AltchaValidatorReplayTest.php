<?php

declare(strict_types=1);

namespace Tito10047\AltchaBundle\Tests\Unit\Validator;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\SolveChallengeOptions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Tito10047\AltchaBundle\Service\CacheChallengeReplayGuard;
use Tito10047\AltchaBundle\Service\DriverKeyProviderInterface;
use Tito10047\AltchaBundle\Validator\Altcha as AltchaConstraint;
use Tito10047\AltchaBundle\Validator\AltchaSentinel;
use Tito10047\AltchaBundle\Validator\AltchaSentinelValidator;
use Tito10047\AltchaBundle\Validator\AltchaValidator;

class AltchaValidatorReplayTest extends TestCase
{
    private Pbkdf2 $algorithm;

    protected function setUp(): void
    {
        $this->algorithm = new Pbkdf2();
    }

    private function solvedPayload(): string
    {
        $altcha = new Altcha('key', 'key-sig');
        $challenge = $altcha->createChallenge(new CreateChallengeOptions(
            algorithm: $this->algorithm,
            cost: 100,
            counter: random_int(100, 200),
            expiresAt: (new \DateTime())->modify('+1 day'),
        ));
        $solution = $altcha->solveChallenge(new SolveChallengeOptions(
            algorithm: $this->algorithm,
            challenge: $challenge,
        ));

        return base64_encode(json_encode(['challenge' => $challenge, 'solution' => $solution]));
    }

    private function driverKeyProvider(): DriverKeyProviderInterface
    {
        $driverKeyProvider = $this->createMock(DriverKeyProviderInterface::class);
        $driverKeyProvider->method('getAlgorithm')->willReturn($this->algorithm);

        return $driverKeyProvider;
    }

    private function createValidator(CacheChallengeReplayGuard $guard): AltchaValidator
    {
        return new AltchaValidator(
            true,
            'key',
            'key-sig',
            $this->createMock(RequestStack::class),
            $this->driverKeyProvider(),
            $guard,
        );
    }

    public function testSolvedChallengeIsAcceptedOnlyOnce(): void
    {
        $validator = $this->createValidator(new CacheChallengeReplayGuard(new ArrayAdapter()));
        $context = $this->createMock(ExecutionContextInterface::class);
        $validator->initialize($context);
        $payload = $this->solvedPayload();

        // first submission passes, the replay of the same payload is refused
        $context->expects($this->once())->method('buildViolation');

        $validator->validate($payload, new AltchaConstraint());
        $validator->validate($payload, new AltchaConstraint());
    }

    public function testEachNewChallengeIsAccepted(): void
    {
        $validator = $this->createValidator(new CacheChallengeReplayGuard(new ArrayAdapter()));
        $context = $this->createMock(ExecutionContextInterface::class);
        $validator->initialize($context);

        $context->expects($this->never())->method('buildViolation');

        $validator->validate($this->solvedPayload(), new AltchaConstraint());
        $validator->validate($this->solvedPayload(), new AltchaConstraint());
    }

    public function testInvalidPayloadDoesNotUseUpTheChallenge(): void
    {
        $cache = new ArrayAdapter();
        $validator = $this->createValidator(new CacheChallengeReplayGuard($cache));
        $context = $this->createMock(ExecutionContextInterface::class);
        $validator->initialize($context);

        $payload = json_decode(base64_decode($this->solvedPayload()), true);
        $wrong = $payload;
        $wrong['solution']['derivedKey'] = str_repeat('0', strlen((string) $payload['solution']['derivedKey']));

        // the wrong solution is refused, the right one for the same challenge still passes
        $context->expects($this->once())->method('buildViolation');

        $validator->validate(base64_encode(json_encode($wrong)), new AltchaConstraint());
        $validator->validate(base64_encode(json_encode($payload)), new AltchaConstraint());
    }

    public function testSentinelLocalFallbackRefusesReplay(): void
    {
        // the Sentinel server is unreachable (HTTP 500), so the validator falls back to local verification
        $httpClient = new MockHttpClient(static fn () => new MockResponse('', ['http_code' => 500]));
        $validator = new AltchaSentinelValidator(
            true,
            'api-key',
            '/v1/verify/signature',
            $httpClient,
            $this->createMock(RequestStack::class),
            'key',
            'key-sig',
            $this->driverKeyProvider(),
            new CacheChallengeReplayGuard(new ArrayAdapter()),
        );
        $context = $this->createMock(ExecutionContextInterface::class);
        $validator->initialize($context);
        $payload = $this->solvedPayload();

        $context->expects($this->once())->method('buildViolation');

        $validator->validate($payload, new AltchaSentinel());
        $validator->validate($payload, new AltchaSentinel());
    }
}
