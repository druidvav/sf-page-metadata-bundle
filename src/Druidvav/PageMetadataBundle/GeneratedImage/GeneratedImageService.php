<?php
namespace Druidvav\PageMetadataBundle\GeneratedImage;

use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class GeneratedImageService
{
    private GeneratedImageStoreInterface $store;
    private GeneratedImageRendererInterface $renderer;
    private CacheInterface $cache;

    public function __construct(GeneratedImageStoreInterface $store, GeneratedImageRendererInterface $renderer, CacheInterface $cache)
    {
        $this->store = $store;
        $this->renderer = $renderer;
        $this->cache = $cache;
    }

    public function register(string $title, ?string $background = null): string
    {
        $recipe = $this->renderer->prepareRecipe($title, $background);
        $hash = $this->renderer->getHash($recipe);
        $this->store->save($hash, $recipe);

        return $hash;
    }

    public function getResponse(Request $request, string $hash): ?Response
    {
        $jpeg = $this->cache->get('image.' . $hash, function (ItemInterface $item, bool &$save) use ($hash): ?string {
            $recipe = $this->store->find($hash);
            if ($recipe === null) {
                $save = false;
                return null;
            }
            if (!hash_equals($hash, $this->renderer->getHash($recipe))) {
                throw new RuntimeException('Generated image recipe does not match its hash.');
            }

            return $this->renderer->render($recipe);
        }, 0.0);
        if ($jpeg === null) {
            return null;
        }

        $response = new Response($jpeg, Response::HTTP_OK, [ 'Content-Type' => 'image/jpeg' ]);
        $response->setPublic();
        $response->setMaxAge(86400);
        $response->setSharedMaxAge(86400);
        $response->setEtag(hash('sha256', $jpeg));
        if (!$response->isNotModified($request) && $request->isMethod('HEAD')) {
            $response->headers->set('Content-Length', (string) strlen($jpeg));
            $response->setContent('');
        }

        return $response;
    }
}
