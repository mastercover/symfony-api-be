<?php
namespace App\Security;

use Psr\Cache\CacheItemPoolInterface;

class TokenBlacklist
{
    private CacheItemPoolInterface $cache;
    private string $prefix;

    public function __construct(CacheItemPoolInterface $cache, string $prefix = 'jwt_bl_')
    {
        $this->cache = $cache;
        $this->prefix = $prefix;
    }

    public function revoke(string $jti, int $ttl): void
    {
        $item = $this->cache->getItem($this->prefix.$jti);
        $item->set(true);
        $item->expiresAfter($ttl);
        $this->cache->save($item);
    }

    public function isRevoked(string $jti): bool
    {
        return $this->cache->hasItem($this->prefix.$jti);
    }
}
