<?php
namespace Druidvav\PageMetadataBundle\Tests;

use Druidvav\PageMetadataBundle\DependencyInjection\DvPageMetadataExtension;
use Druidvav\PageMetadataBundle\GeneratedImage\CacheGeneratedImageStore;
use Druidvav\PageMetadataBundle\GeneratedImage\GeneratedImageRendererInterface;
use Druidvav\PageMetadataBundle\GeneratedImage\GeneratedImageService;
use Druidvav\PageMetadataBundle\GeneratedImage\GeneratedImageStoreInterface;
use Druidvav\PageMetadataBundle\PageMetadata;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class GeneratedImageTest extends TestCase
{
    public function testRegistrationAndHttpResponsesUseSeparateCache(): void
    {
        $renderer = $this->createMock(GeneratedImageRendererInterface::class);
        $renderer->expects(self::once())->method('prepareRecipe')->with('Title', '/cover.jpg')->willReturn([ 'title' => 'Title' ]);
        $renderer->method('getHash')->willReturn('hash');
        $renderer->expects(self::once())->method('render')->with([ 'title' => 'Title' ])->willReturn('jpeg bytes');
        $recipes = new CacheGeneratedImageStore(new ArrayAdapter());
        $cache = new ArrayAdapter();
        $service = new GeneratedImageService($recipes, $renderer, $cache);

        self::assertSame('hash', $service->register('Title', '/cover.jpg'));
        $response = $service->getResponse(Request::create('/image/hash'), 'hash');
        self::assertSame('jpeg bytes', $response->getContent());
        self::assertSame('image/jpeg', $response->headers->get('Content-Type'));
        self::assertSame(86400, $response->getMaxAge());
        self::assertSame(86400, $response->getTtl());
        self::assertTrue($response->headers->hasCacheControlDirective('public'));
        self::assertTrue($cache->hasItem('image.hash'));

        $head = $service->getResponse(Request::create('/image/hash', 'HEAD'), 'hash');
        self::assertSame('', $head->getContent());
        self::assertSame('10', $head->headers->get('Content-Length'));
        $conditional = Request::create('/image/hash');
        $conditional->headers->set('If-None-Match', $response->getEtag());
        $notModified = $service->getResponse($conditional, 'hash');
        self::assertSame(304, $notModified->getStatusCode());
        self::assertSame('', $notModified->getContent());
    }

    public function testMissingRecipeIsNotCachedAndCanBeRegisteredLater(): void
    {
        $renderer = $this->createMock(GeneratedImageRendererInterface::class);
        $renderer->method('prepareRecipe')->willReturn([ 'title' => 'Title' ]);
        $renderer->method('getHash')->willReturn('hash');
        $renderer->method('render')->willReturn('jpeg');
        $cache = new ArrayAdapter();
        $service = new GeneratedImageService(new CacheGeneratedImageStore(new ArrayAdapter()), $renderer, $cache);
        self::assertNull($service->getResponse(Request::create('/'), 'hash'));
        self::assertFalse($cache->hasItem('image.hash'));
        $service->register('Title');
        self::assertSame('jpeg', $service->getResponse(Request::create('/'), 'hash')->getContent());
    }

    public function testItRejectsRecipeHashMismatch(): void
    {
        $store = $this->createMock(GeneratedImageStoreInterface::class);
        $store->method('find')->willReturn([ 'title' => 'changed' ]);
        $renderer = $this->createMock(GeneratedImageRendererInterface::class);
        $renderer->method('getHash')->willReturn('other');
        $renderer->expects(self::never())->method('render');
        $service = new GeneratedImageService($store, $renderer, new ArrayAdapter());
        $this->expectException(\RuntimeException::class);
        $service->getResponse(Request::create('/'), 'hash');
    }

    public function testDefaultStoreSurvivesAdapterRecreationAndSkipsDuplicateWrites(): void
    {
        $directory = sys_get_temp_dir() . '/page-metadata-test-' . uniqid('', true);
        $cache = new FilesystemAdapter('recipes', 0, $directory);
        $store = new CacheGeneratedImageStore($cache);
        try {
            $store->save('hash', [ 'title' => 'Title' ]);
            $restored = new CacheGeneratedImageStore(new FilesystemAdapter('recipes', 0, $directory));
            self::assertSame([ 'title' => 'Title' ], $restored->find('hash'));
            self::assertNull($restored->find('missing'));
        } finally {
            $cache->clear();
            (new \Symfony\Component\Filesystem\Filesystem())->remove($directory);
        }

        $pool = $this->createMock(\Psr\Cache\CacheItemPoolInterface::class);
        $item = (new ArrayAdapter())->getItem('hash');
        $item->set([ 'title' => 'Title' ]);
        $array = new ArrayAdapter();
        $array->save($item);
        $pool->method('getItem')->willReturn($array->getItem('hash'));
        $pool->expects(self::never())->method('save');
        (new CacheGeneratedImageStore($pool))->save('hash', [ 'title' => 'Title' ]);
    }

    public function testMetadataStripsOnlyInferredBrandSuffixAndSetsBothTags(): void
    {
        foreach ([ null, 'Title | Brand', '  ' ] as $text) {
            $service = $this->createMock(GeneratedImageService::class);
            if ($text === '  ') {
                $service->expects(self::never())->method('register');
            } else {
                $service->expects(self::once())->method('register')->with($text === null ? 'Title' : 'Title | Brand', '/cover')->willReturn('hash');
            }
            $router = $this->createMock(RouterInterface::class);
            $router->method('generate')->with('image', [ 'hash' => 'hash' ])->willReturn('/image/hash');
            $page = new PageMetadata($router, $this->createMock(TranslatorInterface::class), $service, 'image');
            $page->setBaseUrl('https://example.com')->setOgTitle('Title | Brand')->setOgSiteName('Brand')->setImage('/fallback');
            self::assertSame($page, $page->setGeneratedImage('/cover', $text));
            self::assertSame('https://example.com/' . ($text === '  ' ? 'fallback' : 'image/hash'), $page->getOgImage());
            self::assertSame($page->getOgImage(), $page->getOgTwitterImage());
        }
    }

    public function testRegistrationFailurePreservesFallbackAndLogsException(): void
    {
        $exception = new \RuntimeException('storage failure');
        $service = $this->createMock(GeneratedImageService::class);
        $service->method('register')->willThrowException($exception);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with('Unable to register a generated social image.', [ 'exception' => $exception ]);
        $page = new PageMetadata($this->createMock(RouterInterface::class), $this->createMock(TranslatorInterface::class), $service, 'image', $logger);
        $page->setBaseUrl('https://example.com')->setImage('/fallback')->setOgTitle('Title');
        $page->setGeneratedImage();
        self::assertSame('https://example.com/fallback', $page->getOgImage());
        self::assertSame($page->getOgImage(), $page->getOgTwitterImage());
    }

    public function testOptInWiringAndPersistentDirectoryDefaults(): void
    {
        foreach ([ false, true ] as $shared) {
            $container = new ContainerBuilder();
            if ($shared) {
                $container->setParameter('kernel.share_dir', '/shared');
            }
            (new DvPageMetadataExtension())->load([[ 'base_url' => 'https://example.com', 'title' => [], 'generated_image' => [ 'renderer' => 'renderer', 'route' => 'image' ] ]], $container);
            self::assertSame($shared ? '%kernel.share_dir%/page-metadata/generated-image' : '%kernel.project_dir%/var/share/%kernel.environment%/page-metadata/generated-image', $container->getDefinition('page_metadata.generated_image.recipes')->getArgument(2));
            self::assertSame(0, $container->getDefinition('page_metadata.generated_image.recipes')->getArgument(1));
            self::assertSame(GeneratedImageService::class, (string) $container->getDefinition(PageMetadata::class)->getArgument(2));
        }
    }

    public function testCustomStoreAndCacheAvoidDefaultPools(): void
    {
        $container = new ContainerBuilder();
        (new DvPageMetadataExtension())->load([[ 'base_url' => 'https://example.com', 'title' => [], 'generated_image' => [ 'renderer' => 'renderer', 'route' => 'image', 'store' => 'custom.store', 'cache' => 'custom.cache' ] ]], $container);
        self::assertFalse($container->hasDefinition('page_metadata.generated_image.recipes'));
        self::assertFalse($container->hasDefinition('page_metadata.generated_image.cache'));
        $definition = $container->getDefinition(GeneratedImageService::class);
        self::assertSame('custom.store', (string) $definition->getArgument(0));
        self::assertSame('custom.cache', (string) $definition->getArgument(2));
    }

    public function testConfiguredServiceCanBeInjectedWithoutALogger(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', '/project');
        $container->setParameter('kernel.environment', 'test');
        $container->set('router', $this->createMock(RouterInterface::class));
        $container->set('translator', $this->createMock(TranslatorInterface::class));
        $container->set('renderer', $this->createMock(GeneratedImageRendererInterface::class));
        (new DvPageMetadataExtension())->load([[ 'base_url' => 'https://example.com', 'title' => [], 'generated_image' => [ 'renderer' => 'renderer', 'route' => 'image' ] ]], $container);
        self::assertInstanceOf(PageMetadata::class, $container->get(PageMetadata::class));
        self::assertInstanceOf(GeneratedImageService::class, $container->get(GeneratedImageService::class));
    }

    public function testDisabledFeatureLeavesExistingConstructorSupported(): void
    {
        $container = new ContainerBuilder();
        (new DvPageMetadataExtension())->load([[ 'base_url' => 'https://example.com', 'title' => [] ]], $container);
        self::assertFalse($container->hasDefinition(GeneratedImageService::class));
        $page = new PageMetadata($this->createMock(RouterInterface::class), $this->createMock(TranslatorInterface::class));
        self::assertSame($page, $page->setGeneratedImage(null, '  '));
        $this->expectException(\LogicException::class);
        $page->setGeneratedImage(null, 'Title');
    }

    public function testGeneratedImageConfigurationRequiresRendererAndRoute(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        (new DvPageMetadataExtension())->load([[ 'base_url' => 'https://example.com', 'generated_image' => [ 'renderer' => 'renderer' ] ]], new ContainerBuilder());
    }
}
