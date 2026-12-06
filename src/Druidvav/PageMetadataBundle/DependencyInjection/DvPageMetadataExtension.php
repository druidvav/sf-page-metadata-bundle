<?php
namespace Druidvav\PageMetadataBundle\DependencyInjection;

use Druidvav\PageMetadataBundle\GeneratedImage\CacheGeneratedImageStore;
use Druidvav\PageMetadataBundle\GeneratedImage\GeneratedImageService;
use Druidvav\PageMetadataBundle\PageMetadata;
use Druidvav\PageMetadataBundle\Twig\Extension\PageMetadataExtension;
use InvalidArgumentException;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class DvPageMetadataExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $this->loadConfiguration($configs, $container);
    }

    protected function loadConfiguration(array $configs, ContainerBuilder $container)
    {
        $config = $this->processConfiguration(new DvPageMetadataConfiguration(), $configs);
        $container->setParameter('page_metadata.options', $config);

        $optionDef = new Definition(PageMetadata::class);
        $optionDef->addArgument(new Reference('router'));
        $optionDef->addArgument(new Reference('translator'));
        if (isset($config['generated_image'])) {
            $generatedImage = $config['generated_image'];
            $directory = $generatedImage['storage_directory'] ?? ($container->hasParameter('kernel.share_dir')
                ? '%kernel.share_dir%/page-metadata/generated-image'
                : '%kernel.project_dir%/var/share/%kernel.environment%/page-metadata/generated-image');
            if ($generatedImage['store'] === null) {
                $container->setDefinition('page_metadata.generated_image.recipes', new Definition(FilesystemAdapter::class, [
                    'page_metadata_generated_image_recipes', 0, $directory,
                ]));
                $container->setDefinition('page_metadata.generated_image.store', new Definition(CacheGeneratedImageStore::class, [
                    new Reference('page_metadata.generated_image.recipes'),
                ]));
            }
            if ($generatedImage['cache'] === null) {
                $container->setDefinition('page_metadata.generated_image.cache', new Definition(FilesystemAdapter::class, [
                    'page_metadata_generated_image_jpeg', 0, $directory,
                ]));
            }
            $container->setDefinition(GeneratedImageService::class, new Definition(GeneratedImageService::class, [
                new Reference($generatedImage['store'] ?? 'page_metadata.generated_image.store'),
                new Reference($generatedImage['renderer']),
                new Reference($generatedImage['cache'] ?? 'page_metadata.generated_image.cache'),
            ]));
            $optionDef->addArgument(new Reference(GeneratedImageService::class));
            $optionDef->addArgument($generatedImage['route']);
            $optionDef->addArgument(new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE));
        }
        $optionDef->addMethodCall('setBaseUrl', [ $config['base_url'] ]);
        $optionDef->addMethodCall('setCanonicalAlternateLocales', [ $config['canonical']['alternate_locales'] ]);
        $optionDef->addMethodCall('setCanonicalXDefaultLocale', [ $config['canonical']['x_default_locale'] ]);
        if (!empty($config['title']['default'])) {
            $optionDef->addMethodCall('setPageTitle', [ $config['title']['default'] ]);
        }
        $optionDef->addMethodCall('setTitleDelimiter', [ $config['title']['delimiter'] ]);
        if (!empty($config['meta']['description'])) {
            $optionDef->addMethodCall('setMetaDescription', [ $config['meta']['description'] ]);
        }
        if (!empty($config['meta']['keywords'])) {
            $optionDef->addMethodCall('setMetaKeywords', [ $config['meta']['keywords'] ]);
        }
        if (!empty($config['meta']['max_image_preview'])) {
            $optionDef->addMethodCall('setMaxImagePreview', [ $config['meta']['max_image_preview'] ]);
        }
        if (!empty($config['opengraph']['type'])) {
            $optionDef->addMethodCall('setOgType', [ $config['opengraph']['type'] ]);
        }
        if (!empty($config['opengraph']['site_name'])) {
            $optionDef->addMethodCall('setOgSiteName', [ $config['opengraph']['site_name'] ]);
        }
        if (!empty($config['opengraph']['image'])) {
            $optionDef->addMethodCall('setOgImage', [ $config['opengraph']['image'] ]);
        }
        if (!empty($config['opengraph']['twitter_image'])) {
            $optionDef->addMethodCall('setOgTwitterImage', [ $config['opengraph']['twitter_image'] ]);
        }
        if (!empty($config['opengraph']['twitter_site'])) {
            $optionDef->addMethodCall('setOgTwitterSite', [ $config['opengraph']['twitter_site'] ]);
        }
        if (!empty($config['opengraph']['twitter_card'])) {
            $optionDef->addMethodCall('setOgTwitterCard', [ $config['opengraph']['twitter_card'] ]);
        }
        foreach ($config['structured_data']['nodes'] as $name => $node) {
            if (!is_array($node)) {
                throw new InvalidArgumentException(sprintf('Structured data node "%s" must be an array.', $name));
            }
            $optionDef->addMethodCall('setStructuredData', [ (string) $name, $node ]);
        }
        $optionDef->setPublic(true);
        $container->setDefinition(PageMetadata::class, $optionDef);
        $container->setAlias('page_metadata', PageMetadata::class)->setPublic(true);

        $twigDef = new Definition(PageMetadataExtension::class);
        $twigDef->addArgument(new Reference('page_metadata'));
        $twigDef->addArgument(new Reference('twig'));
        $twigDef->addArgument($config);
        $twigDef->addArgument(new Reference('router'));
        $twigDef->addTag('twig.extension');
        $container->setDefinition(PageMetadataExtension::class, $twigDef);
    }
}
