<?php
namespace Druidvav\PageMetadataBundle\GeneratedImage;

use Psr\Cache\CacheItemPoolInterface;
use RuntimeException;

class CacheGeneratedImageStore implements GeneratedImageStoreInterface
{
    private CacheItemPoolInterface $cache;

    public function __construct(CacheItemPoolInterface $cache)
    {
        $this->cache = $cache;
    }

    public function save(string $hash, array $recipe): void
    {
        $item = $this->cache->getItem($hash);
        if ($item->isHit() && $item->get() === $recipe) {
            return;
        }

        $item->set($recipe)->expiresAfter(null);
        if (!$this->cache->save($item)) {
            throw new RuntimeException('Unable to store a generated image recipe.');
        }
    }

    public function find(string $hash): ?array
    {
        $item = $this->cache->getItem($hash);
        return $item->isHit() ? $item->get() : null;
    }
}
