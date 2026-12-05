<?php
namespace Druidvav\PageMetadataBundle\GeneratedImage;

interface GeneratedImageRendererInterface
{
    public function prepareRecipe(string $title, ?string $background): array;

    public function getHash(array $recipe): string;

    public function render(array $recipe): string;
}
