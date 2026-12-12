<?php

declare(strict_types=1);

namespace Tito10047\AltchaBundle\Tests\Unit\Validator;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\SolveChallengeOptions;
use DateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Tito10047\AltchaBundle\Service\DriverKeyProviderInterface;
use Tito10047\AltchaBundle\Validator\Altcha as AltchaConstraint;
use Tito10047\AltchaBundle\Validator\AltchaSentinel;
use Tito10047\AltchaBundle\Validator\AltchaSentinelValidator;
use Tito10047\AltchaBundle\Validator\AltchaValidator;

/**
 * A malformed altcha value must end as a form violation, never as an uncaught exception (HTTP 500).
 */
class AltchaMalformedPayloadTest extends TestCase
{
    private function driverKeyProvider(): DriverKeyProviderInterface
    {
        $driverKeyProvider = $this->createMock(DriverKeyProviderInterface::class);
        $driverKeyProvider->method('getAlgorithm')->willReturn(new Pbkdf2());

        return $driverKeyProvider;
    }

    private function altchaValidator(): AltchaValidator
    {
        return new AltchaValidator(true, 'key', 'key-sig', new RequestStack(), $this->driverKeyProvider());
    }

    /**
     * Sentinel server down (503): the validator falls back to local validation.
     */
    private function sentinelValidatorWithServerDown(): AltchaSentinelValidator
    {
        $httpClient = new MockHttpClient(static fn () => new MockResponse('', ['http_code' => 503]));

        return new AltchaSentinelValidator(true, 'api-key', 'https://sentinel.example/verify', $httpClient,
            new RequestStack(), 'key', 'key-sig', $this->driverKeyProvider());
    }

    private function solvedPayload(): string
    {
        $algorithm = new Pbkdf2();
        $altcha = new Altcha('key', 'key-sig');
        $challenge = $altcha->createChallenge(new CreateChallengeOptions(
            algorithm: $algorithm,
            cost: 100,
            counter: 12345,
            expiresAt: (new DateTime())->modify('+1 day'),
        ));
        $solution = $altcha->solveChallenge(new SolveChallengeOptions(algorithm: $algorithm, challenge: $challenge));

        return base64_encode(json_encode(['challenge' => $challenge, 'solution' => $solution]));
    }

    private function assertViolations(ConstraintValidator $validator, Constraint $constraint, string $value, int $count): void
    {
        $context = $this->createMock(ExecutionContextInterface::class);
        $context->expects($this->exactly($count))->method('buildViolation')->with($constraint->message);
        $validator->initialize($context);

        $validator->validate($value, $constraint);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedPayloads(): iterable
    {
        yield 'parameters is a string' => [base64_encode('{"challenge":{"parameters":"x"}}')];
        yield 'parameters is a number' => [base64_encode('{"challenge":{"parameters":1}}')];
        yield 'parameters is true' => [base64_encode('{"challenge":{"parameters":true}}')];
    }

    /**
     * Payloads that already gave a violation before the fix, and still must.
     *
     * @return iterable<string, array{string}>
     */
    public static function rejectedPayloads(): iterable
    {
        yield 'parameters is an empty object' => [base64_encode('{"challenge":{"parameters":{}}}')];
        yield 'parameters is null' => [base64_encode('{"challenge":{"parameters":null}}')];
        yield 'no parameters' => [base64_encode('{"challenge":{}}')];
        yield 'challenge is a string' => [base64_encode('{"challenge":"x"}')];
        yield 'payload is a number' => [base64_encode('1')];
    }

    #[DataProvider('malformedPayloads')]
    #[DataProvider('rejectedPayloads')]
    public function testMalformedPayloadIsAViolation(string $value): void
    {
        $this->assertViolations($this->altchaValidator(), new AltchaConstraint(), $value, 1);
    }

    #[DataProvider('malformedPayloads')]
    #[DataProvider('rejectedPayloads')]
    public function testMalformedPayloadIsAViolationInSentinelFallback(string $value): void
    {
        $this->assertViolations($this->sentinelValidatorWithServerDown(), new AltchaSentinel(), $value, 1);
    }

    public function testInvalidJsonIsAViolationInSentinelFallback(): void
    {
        $this->assertViolations($this->sentinelValidatorWithServerDown(), new AltchaSentinel(), base64_encode('not json'), 1);
    }

    public function testSolvedChallengeIsAccepted(): void
    {
        $this->assertViolations($this->altchaValidator(), new AltchaConstraint(), $this->solvedPayload(), 0);
    }

    public function testSolvedChallengeIsAcceptedInSentinelFallback(): void
    {
        $this->assertViolations($this->sentinelValidatorWithServerDown(), new AltchaSentinel(), $this->solvedPayload(), 0);
    }
}
