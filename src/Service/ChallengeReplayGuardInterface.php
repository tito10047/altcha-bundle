<?php

declare(strict_types=1);

namespace Tito10047\AltchaBundle\Service;

interface ChallengeReplayGuardInterface
{
    /**
     * Records a verified challenge as used.
     *
     * @param string         $challengeSignature the HMAC signature of the challenge (unique per issued challenge)
     * @param int|float|null $expiresAt          unix timestamp the challenge expires at, null when it never expires
     *
     * @return bool true on first use, false when the challenge was already used
     */
    public function markUsed(string $challengeSignature, int|float|null $expiresAt): bool;
}
