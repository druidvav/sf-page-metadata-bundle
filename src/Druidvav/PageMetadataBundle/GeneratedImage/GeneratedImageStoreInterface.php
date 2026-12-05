<?php
namespace Druidvav\PageMetadataBundle\GeneratedImage;

interface GeneratedImageStoreInterface
{
    public function save(string $hash, array $recipe): void;

    public function find(string $hash): ?array;
}
