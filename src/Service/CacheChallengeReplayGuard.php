<?php

declare(strict_types=1);

namespace Tito10047\AltchaBundle\Service;

use Psr\Cache\CacheItemPoolInterface;

/**
 * Remembers used challenges in a PSR-6 cache pool (cache.app by default) until they expire,
 * so one solved challenge cannot be submitted again.
 *
 * Without a cache pool (no FrameworkBundle cache) the guard is a no-op.
 */
class CacheChallengeReplayGuard implements ChallengeReplayGuardInterface
{
    private const KEY_PREFIX = 'altcha_used_';

    public function __construct(
        private readonly ?CacheItemPoolInterface $cache,
    ) {
    }

    public function markUsed(string $challengeSignature, int|float|null $expiresAt): bool
    {
        if (null === $this->cache) {
            return true;
        }

        $item = $this->cache->getItem(self::KEY_PREFIX.hash('sha256', $challengeSignature));
        if ($item->isHit()) {
            return false;
        }

        $item->set(true);
        if (null !== $expiresAt) {
            $item->expiresAfter(max(1, (int) ceil($expiresAt - time())));
        }
        $this->cache->save($item);

        return true;
    }
}
