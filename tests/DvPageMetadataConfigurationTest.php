<?php

namespace Druidvav\PageMetadataBundle\Tests;

use Druidvav\PageMetadataBundle\DependencyInjection\DvPageMetadataConfiguration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;

class DvPageMetadataConfigurationTest extends TestCase
{
    public function testStructuredDataDefaults(): void
    {
        $config = (new Processor())->processConfiguration(new DvPageMetadataConfiguration(), [
            [ 'base_url' => 'https://example.com' ],
        ]);

        self::assertSame('https://example.com', $config['base_url']);
        self::assertSame([ ], $config['canonical']['alternate_locales']);
        self::assertNull($config['canonical']['x_default_locale']);
        self::assertSame([
            'enabled' => true,
            'breadcrumbs' => true,
            'nodes' => [ ],
        ], $config['structured_data']);
    }

    public function testItPreservesCanonicalAlternateLocalesAndXDefault(): void
    {
        $config = (new Processor())->processConfiguration(new DvPageMetadataConfiguration(), [
            [
                'base_url' => 'https://example.com',
                'canonical' => [
                    'alternate_locales' => [ 'hy', 'ru', 'en' ],
                    'x_default_locale' => 'ru',
                ],
            ],
        ]);

        self::assertSame([ 'hy', 'ru', 'en' ], $config['canonical']['alternate_locales']);
        self::assertSame('ru', $config['canonical']['x_default_locale']);
    }

    public function testItPreservesTwitterCard(): void
    {
        $config = (new Processor())->processConfiguration(new DvPageMetadataConfiguration(), [
            [
                'base_url' => 'https://example.com',
                'opengraph' => [ 'twitter_card' => 'summary' ],
            ],
        ]);

        self::assertSame('summary', $config['opengraph']['twitter_card']);
    }

    public function testMaxImagePreviewIsOptional(): void
    {
        foreach ([ [ ], [ 'max_image_preview' => null ] ] as $meta) {
            $config = (new Processor())->processConfiguration(new DvPageMetadataConfiguration(), [
                [ 'base_url' => 'https://example.com', 'meta' => $meta ],
            ]);

            self::assertNull($config['meta']['max_image_preview']);
        }
    }

    public function testItPreservesMaxImagePreview(): void
    {
        foreach ([ 'none', 'standard', 'large' ] as $value) {
            $config = (new Processor())->processConfiguration(new DvPageMetadataConfiguration(), [
                [ 'base_url' => 'https://example.com', 'meta' => [ 'max_image_preview' => $value ] ],
            ]);

            self::assertSame($value, $config['meta']['max_image_preview']);
        }
    }

    public function testItRejectsInvalidMaxImagePreview(): void
    {
        $this->expectException(\Symfony\Component\Config\Definition\Exception\InvalidConfigurationException::class);

        (new Processor())->processConfiguration(new DvPageMetadataConfiguration(), [
            [ 'base_url' => 'https://example.com', 'meta' => [ 'max_image_preview' => 'invalid' ] ],
        ]);
    }

    public function testItPreservesConfiguredNodes(): void
    {
        $nodes = [
            'organization' => [
                '@type' => 'Organization',
                'name' => 'AirQuality.am',
                'sameAs' => [ 'https://t.me/armeniaAirQuality' ],
            ],
        ];

        $config = (new Processor())->processConfiguration(new DvPageMetadataConfiguration(), [
            [
                'base_url' => 'https://example.com',
                'structured_data' => [ 'nodes' => $nodes ],
            ],
        ]);

        self::assertSame($nodes, $config['structured_data']['nodes']);
    }

    public function testItRejectsAnEmptyBaseUrl(): void
    {
        $this->expectException(\Symfony\Component\Config\Definition\Exception\InvalidConfigurationException::class);

        (new Processor())->processConfiguration(new DvPageMetadataConfiguration(), [
            [ 'base_url' => '' ],
        ]);
    }

    public function testItRequiresABaseUrl(): void
    {
        $this->expectException(\Symfony\Component\Config\Definition\Exception\InvalidConfigurationException::class);

        (new Processor())->processConfiguration(new DvPageMetadataConfiguration(), [ [ ] ]);
    }
}
