<?php
namespace Druidvav\PageMetadataBundle\DependencyInjection;

use Druidvav\PageMetadataBundle\PageMetadata;
use Druidvav\PageMetadataBundle\Twig\Extension\PageMetadataExtension;
use InvalidArgumentException;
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
        $optionDef->addMethodCall('setBaseUrl', [ $config['base_url'] ]);
        $optionDef->addMethodCall('setCanonicalAlternateLocales', [ $config['canonical']['alternate_locales'] ]);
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
