<?php /** @noinspection PhpUnused */

namespace Druidvav\PageMetadataBundle;

use DateTimeInterface;
use Druidvav\PageMetadataBundle\GeneratedImage\GeneratedImageService;
use InvalidArgumentException;
use LogicException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class PageMetadata
{
    private ?string $transDomain = null;

    private RouterInterface $router;
    private TranslatorInterface $translator;

    private ?string $titleDelimiter = null;

    public const DEFAULT_NAMESPACE = "default";
    private array $breadcrumbs = [
        self::DEFAULT_NAMESPACE => [ ]
    ];

    public const MODE_SET = 'set';
    public const MODE_PREPEND = 'prepend';
    public const MODE_APPEND = 'append';

    private array $pageTitle = [ ];
    private ?string $metaDescription = null;
    private ?string $metaKeywords = null;
    private ?string $maxImagePreview = null;
    private bool $noIndex = false;

    private ?string $linkCanonical = null;
    private ?string $linkCanonicalLang = null;
    private ?Request $canonicalRequest = null;
    /** @var string[] */
    private array $canonicalParameters = [ ];
    /** @var string[] */
    private array $canonicalAlternateLocales = [ ];
    private ?string $canonicalXDefaultLocale = null;

    private ?string $ogType = null;
    private ?string $ogSiteName = null;
    private array $ogTitle = [ ];
    private ?string $ogDescription = null;
    private ?string $ogImage = null;
    private ?string $ogUrl = null;
    private ?string $ogTwitterImage = null;
    private ?string $ogTwitterSite = null;
    private ?string $ogTwitterCard = null;

    /** @var array<string, array<int|string, mixed>> */
    private array $structuredData = [ ];
    private ?string $baseUrl = null;

    private ?GeneratedImageService $generatedImageService;
    private ?string $generatedImageRoute;
    private ?LoggerInterface $logger;

    public function __construct(RouterInterface $router, TranslatorInterface $translator, ?GeneratedImageService $generatedImageService = null, ?string $generatedImageRoute = null, ?LoggerInterface $logger = null)
    {
        $this->router = $router;
        $this->translator = $translator;
        $this->generatedImageService = $generatedImageService;
        $this->generatedImageRoute = $generatedImageRoute;
        $this->logger = $logger;
    }

    public function setTransDomain(?string $domain): void
    {
        $this->transDomain = $domain;
    }

    public function setTitleDelimiter(?string $titleDelimiter): void
    {
        $this->titleDelimiter = $titleDelimiter;
    }

    protected function addBreadcrumb(Breadcrumb $bc): self
    {
        return $this->addBreadcrumbToNs(self::DEFAULT_NAMESPACE, $bc);
    }

    protected function addBreadcrumbToNs(string $namespace, Breadcrumb $bc): self
    {
        $this->breadcrumbs[$namespace][] = $bc;
        return $this;
    }

    /**
     * @param string $namespace
     * @return Breadcrumb[]
     */
    public function getNsBreadcrumbs(string $namespace = self::DEFAULT_NAMESPACE): array
    {
        if (!isset($this->breadcrumbs[$namespace])) {
            throw new InvalidArgumentException(sprintf(
                'The breadcrumb namespace "%s" does not exist', $namespace
            ));
        }
        return $this->breadcrumbs[$namespace];
    }

    public function addRouteItem($id, string $route, array $parameters = [ ], ?int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH, array $translationParameters = [ ]): self
    {
        if ($referenceType === null) {
            $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH;
        }

        $bc = new Breadcrumb($this->router);
        $bc
            ->setRawText($this->transIfId($id, $translationParameters, $this->transDomain))
            ->setUrl($this->router->generate($route, $parameters, $referenceType));
        $this->addBreadcrumb($bc);
        return $this;
    }

    public function setTitle($text, array $parameters = [ ]): self
    {
        return $this->addPageTitle($text, $parameters, self::MODE_SET)->addOgTitle($text, $parameters, self::MODE_SET);
    }

    public function setTitleAutotext($title, array $parameters = [ ], ?string $autotextId = null): self
    {
        $this->ensureAutotextAvailable();
        $title = $this->transIfId($title, $parameters, $this->transDomain);
        $textGeneratorOptions = [ \TextGenerator\Part::OPTION_GENERATE_HASH => $autotextId ];
        $title = \TextGenerator\TextGenerator::factory(' ' . $title, $textGeneratorOptions)->generate();
        $title = trim(preg_replace('#\s+#si', ' ', $title));
        return $this->addPageTitle($title, $parameters, self::MODE_SET)->addOgTitle($title, $parameters, self::MODE_SET);
    }

    public function addTitle($text, array $parameters = [ ], string $mode = self::MODE_PREPEND): self
    {
        return $this->addPageTitle($text, $parameters, $mode)->addOgTitle($text, $parameters, $mode);
    }

    public function setImage(?string $ogImage): self
    {
        return $this->setOgImage($ogImage)->setOgTwitterImage($ogImage);
    }

    public function setGeneratedImage(?string $background = null, ?string $text = null): self
    {
        $title = trim($text ?? $this->getOgTitleAsString());
        $siteName = $this->getOgSiteName();
        $suffix = ' | ' . $siteName;
        if ($text === null && $siteName && substr($title, -strlen($suffix)) === $suffix) {
            $title = substr($title, 0, -strlen($suffix));
        }
        if ($title === '') {
            return $this;
        }
        if ($this->generatedImageService === null || $this->generatedImageRoute === null) {
            throw new LogicException('Configure dv_page_metadata.generated_image before generating images.');
        }

        try {
            $hash = $this->generatedImageService->register($title, $background);
        } catch (\Exception $exception) {
            if ($this->logger !== null) {
                $this->logger->warning('Unable to register a generated social image.', [ 'exception' => $exception ]);
            }
            return $this;
        }

        return $this->setImage($this->router->generate($this->generatedImageRoute, [ 'hash' => $hash ]));
    }

    public function setDescription(?string $description, array $parameters = [ ], ?string $transDomain = null): self
    {
        return $this->setMetaDescription($description, $parameters, $transDomain)->setOgDescription($description, $parameters, $transDomain);
    }

    public function setPageTitle($text, array $parameters = [ ]): self
    {
        return $this->addPageTitle($text, $parameters, self::MODE_SET);
    }

    public function addPageTitle($text, array $parameters = [ ], string $mode = self::MODE_PREPEND): self
    {
        $translated = $this->transIfId($text, $parameters, $this->transDomain);
        switch ($mode) {
            case self::MODE_SET:
                $this->pageTitle = [ $translated ];
                break;
            case self::MODE_APPEND:
                $this->pageTitle[] = $translated;
                break;
            case self::MODE_PREPEND:
                array_unshift($this->pageTitle, $translated);
                break;
        }
        return $this;
    }

    public function getPageTitleAsString(): string
    {
        return implode($this->titleDelimiter ?? '', $this->pageTitle);
    }

    public function setMetaDescription($metaDescription, array $parameters = [ ], ?string $transDomain = null): self
    {
        $metaDescription = $this->transIfId($metaDescription, $parameters, $transDomain ?: $this->transDomain);
        $this->metaDescription = $metaDescription;
        return $this;
    }

    public function setMetaDescriptionAutotext($metaDescription, array $parameters = [ ], ?string $autotextId = null): self
    {
        $this->ensureAutotextAvailable();
        $metaDescription = $this->transIfId($metaDescription, $parameters, $this->transDomain);
        $textGeneratorOptions = [ \TextGenerator\Part::OPTION_GENERATE_HASH => $autotextId ];
        $metaDescription = \TextGenerator\TextGenerator::factory(' ' . $metaDescription, $textGeneratorOptions)->generate();
        $metaDescription = trim(preg_replace('#\s+#si', ' ', $metaDescription));
        $this->metaDescription = $metaDescription;
        return $this;
    }

    public function getMetaDescription(): ?string
    {
        return $this->metaDescription;
    }

    public function setMetaKeywords($metaKeywords, array $parameters = [ ]): self
    {
        $metaKeywords = $this->transIfId($metaKeywords, $parameters, $this->transDomain);
        $metaKeywordsArray = array_map('trim', explode(',', $metaKeywords));
        $metaKeywordsArray = array_unique($metaKeywordsArray);
        $this->metaKeywords = implode(', ', $metaKeywordsArray);
        return $this;
    }

    public function setNoIndex(bool $noIndex = true): self
    {
        $this->noIndex = $noIndex;
        return $this;
    }

    /** @return string[] */
    public function getRobotsDirectives(): array
    {
        $directives = $this->noIndex ? [ 'noindex', 'follow' ] : [ ];
        $maxImagePreview = $this->getMaxImagePreview();
        if ($maxImagePreview !== null) {
            $directives[] = 'max-image-preview:' . $maxImagePreview;
        }

        return $directives;
    }

    public const MAX_IMAGE_PREVIEW_NONE = 'none';
    public const MAX_IMAGE_PREVIEW_STANDARD = 'standard';
    public const MAX_IMAGE_PREVIEW_LARGE = 'large';

    public function getMaxImagePreview(): ?string
    {
        return $this->maxImagePreview;
    }

    public function setMaxImagePreview(?string $maxImagePreview): self
    {
        if ($maxImagePreview !== null && !in_array($maxImagePreview, [
            self::MAX_IMAGE_PREVIEW_NONE,
            self::MAX_IMAGE_PREVIEW_STANDARD,
            self::MAX_IMAGE_PREVIEW_LARGE,
        ], true)) {
            throw new InvalidArgumentException('Max image preview must be none, standard, large, or null.');
        }

        $this->maxImagePreview = $maxImagePreview;
        return $this;
    }

    public function setMetaKeywordsAutotext($metaKeywords, array $parameters = [ ], ?string $autotextId = null): self
    {
        $this->ensureAutotextAvailable();
        $metaKeywords = $this->transIfId($metaKeywords, $parameters, $this->transDomain);
        $textGeneratorOptions = [ \TextGenerator\Part::OPTION_GENERATE_HASH => $autotextId ];
        $this->metaKeywords = trim(\TextGenerator\TextGenerator::factory(' ' . $metaKeywords, $textGeneratorOptions)->generate());
        return $this;
    }

    public function getMetaKeywords(): ?string
    {
        return $this->metaKeywords;
    }

    protected function transIfId($text, array $parameters = [ ], ?string $domain = null)
    {
        if (preg_match('/^[a-z0-9_\-.]+$/', $text) || strpos($text, '%') !== false) {
            return $this->translator->trans($text, $parameters, $domain ?: $this->transDomain);
        }
        return $text;
    }

    private function ensureAutotextAvailable(): void
    {
        if (!class_exists(\TextGenerator\TextGenerator::class) || !class_exists(\TextGenerator\Part::class)) {
            throw new LogicException(
                'Autotext metadata methods require the optional "meniam/autotext" package. '
                . 'Install it with "composer require meniam/autotext".'
            );
        }
    }

    public function getOgType(): ?string
    {
        return $this->ogType;
    }

    public function setOgType(?string $ogType): self
    {
        $this->ogType = $ogType;
        return $this;
    }

    public function getOgSiteName(): ?string
    {
        return $this->ogSiteName;
    }

    public function setOgSiteName(?string $ogSiteName, array $parameters = [ ]): self
    {
        $this->ogSiteName = $this->transIfId($ogSiteName, $parameters, $this->transDomain);
        return $this;
    }

    public function getOgImage(): ?string
    {
        return $this->ogImage;
    }

    public function setOgImage(?string $ogImage): self
    {
        $this->ogImage = $ogImage === null ? null : $this->getAbsoluteUrl($ogImage);
        return $this;
    }

    public function getOgTwitterImage(): ?string
    {
        return $this->ogTwitterImage;
    }

    public function setOgTwitterImage(?string $ogTwitterImage): self
    {
        $this->ogTwitterImage = $ogTwitterImage === null ? null : $this->getAbsoluteUrl($ogTwitterImage);
        return $this;
    }

    public function getOgTwitterSite(): ?string
    {
        return $this->ogTwitterSite;
    }

    public function setOgTwitterSite(?string $ogTwitterSite): self
    {
        $this->ogTwitterSite = $ogTwitterSite;
        return $this;
    }

    public function getOgTitle(): array
    {
        return $this->ogTitle;
    }

    public function getOgTitleAsString(): string
    {
        return implode($this->titleDelimiter ?? '', $this->ogTitle);
    }

    public function setOgTitle($text, array $parameters = [ ]): self
    {
        return $this->addOgTitle($text, $parameters, self::MODE_SET);
    }

    public function addOgTitle($text, array $parameters = [ ], string $mode = self::MODE_PREPEND): self
    {
        $translated = $this->transIfId($text, $parameters, $this->transDomain);
        switch ($mode) {
            case self::MODE_SET:
                $this->ogTitle = [ $translated ];
                break;
            case self::MODE_APPEND:
                $this->ogTitle[] = $translated;
                break;
            case self::MODE_PREPEND:
                array_unshift($this->ogTitle, $translated);
                break;
        }
        return $this;
    }

    public function getOgDescription(): ?string
    {
        return $this->ogDescription;
    }

    public function setOgDescription(?string $ogDescription, array $parameters = [ ], ?string $transDomain = null): self
    {
        $this->ogDescription = $this->transIfId($ogDescription, $parameters, $transDomain ?: $this->transDomain);
        return $this;
    }

    const TWITTER_CARD_SUMMARY = 'summary';
    const TWITTER_CARD_SUMMARY_LARGE_IMAGE = 'summary_large_image';

    public function getOgTwitterCard(): ?string
    {
        return $this->ogTwitterCard;
    }

    public function setOgTwitterCard(?string $ogTwitterCard): self
    {
        $this->ogTwitterCard = $ogTwitterCard;
        return $this;
    }

    public function getOgUrl(): ?string
    {
        return $this->ogUrl ?? $this->getLinkCanonical();
    }

    public function setOgUrl(?string $ogUrl): self
    {
        $this->ogUrl = $ogUrl === null ? null : $this->getAbsoluteUrl($ogUrl);
        return $this;
    }

    public function getLinkCanonical(): ?string
    {
        if ($this->canonicalRequest !== null) {
            return $this->generateCanonicalUrl($this->canonicalRequest->getLocale());
        }

        return $this->linkCanonical;
    }

    public function setLinkCanonical(?string $linkCanonical): self
    {
        $this->canonicalRequest = null;
        $this->linkCanonical = $linkCanonical === null ? null : $this->getAbsoluteUrl($linkCanonical);
        return $this;
    }

    public function setCanonicalFromRequest(Request $request): self
    {
        $this->canonicalRequest = $request;
        $this->linkCanonical = null;
        return $this;
    }

    public function addCanonicalParameter(string $name): self
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('The canonical parameter name must not be empty.');
        }

        if (!in_array($name, $this->canonicalParameters, true)) {
            $this->canonicalParameters[] = $name;
        }
        return $this;
    }

    /** @param string[] $locales */
    public function setCanonicalAlternateLocales(array $locales): self
    {
        $this->canonicalAlternateLocales = array_values(array_unique($locales));
        return $this;
    }

    public function setCanonicalXDefaultLocale(?string $locale): self
    {
        $this->canonicalXDefaultLocale = $locale;
        return $this;
    }

    /** @return array<string, string> */
    public function getCanonicalAlternates(): array
    {
        if ($this->noIndex || $this->canonicalRequest === null) {
            return [ ];
        }

        $routeParameters = $this->canonicalRequest->attributes->get('_route_params', [ ]);
        if (!is_array($routeParameters) || !array_key_exists('_locale', $routeParameters)) {
            return [ ];
        }

        $alternates = [ ];
        foreach ($this->canonicalAlternateLocales as $locale) {
            $alternates[$locale] = $this->generateCanonicalUrl($locale);
        }

        if ($this->canonicalXDefaultLocale !== null && isset($alternates[$this->canonicalXDefaultLocale])) {
            $alternates['x-default'] = $alternates[$this->canonicalXDefaultLocale];
        }

        return $alternates;
    }

    public function getLinkCanonicalLang(): ?string
    {
        if ($this->canonicalRequest !== null) {
            return $this->canonicalRequest->getLocale();
        }

        return $this->linkCanonicalLang;
    }

    public function setLinkCanonicalLang(?string $linkCanonicalLang): self
    {
        $this->linkCanonicalLang = $linkCanonicalLang;
        return $this;
    }

    private function generateCanonicalUrl(string $locale): string
    {
        $request = $this->canonicalRequest;
        if ($request === null) {
            throw new LogicException('A canonical request is required to generate a canonical URL.');
        }

        $route = $request->attributes->get('_route');
        if (!is_string($route) || $route === '') {
            throw new LogicException('A route is required to generate a canonical URL.');
        }

        $parameters = $request->attributes->get('_route_params', [ ]);
        if (!is_array($parameters)) {
            $parameters = [ ];
        }
        if (array_key_exists('_locale', $parameters)) {
            $parameters['_locale'] = $locale;
        }

        $query = $request->query->all();
        foreach ($this->canonicalParameters as $name) {
            if (array_key_exists($name, $query)) {
                $parameters[$name] = $query[$name];
            }
        }

        return $this->router->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** @param array<int|string, mixed> $data */
    public function setStructuredData(string $name, array $data): self
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('The structured data name must not be empty.');
        }

        unset($data['@context']);
        if ($data === [ ]) {
            throw new InvalidArgumentException(sprintf('The structured data node "%s" must not be empty.', $name));
        }

        $this->structuredData[$name] = $this->normalizeStructuredDataValue($data, $name);
        return $this;
    }

    public function setBaseUrl(string $baseUrl): self
    {
        if ($baseUrl === '') {
            throw new InvalidArgumentException('The page metadata base URL must not be empty.');
        }

        if (trim($baseUrl, '/') === '') {
            throw new InvalidArgumentException('The page metadata base URL must contain more than slashes.');
        }

        $this->baseUrl = rtrim($baseUrl, '/');
        return $this;
    }

    public function removeStructuredData(string $name): self
    {
        unset($this->structuredData[$name]);
        return $this;
    }

    public function clearStructuredData(): self
    {
        $this->structuredData = [ ];
        return $this;
    }

    /** @return array<string, array<int|string, mixed>> */
    public function getStructuredData(): array
    {
        return $this->structuredData;
    }

    /** @return array<int, array<int|string, mixed>> */
    public function getStructuredDataGraph(bool $includeBreadcrumbs = true): array
    {
        $graph = array_values($this->structuredData);
        if ($includeBreadcrumbs) {
            $breadcrumbs = $this->getBreadcrumbStructuredData();
            if ($breadcrumbs !== null) {
                $graph[] = $breadcrumbs;
            }
        }

        return $graph;
    }

    /** @return array<string, mixed>|null */
    private function getBreadcrumbStructuredData(): ?array
    {
        $breadcrumbs = $this->getNsBreadcrumbs();
        if (count($breadcrumbs) < 2) {
            return null;
        }

        $items = [ ];
        foreach ($breadcrumbs as $position => $breadcrumb) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $position + 1,
                'name' => $breadcrumb->getText(),
                'item' => $this->getAbsoluteUrl($breadcrumb->getUrl()),
            ];
        }

        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    private function getAbsoluteUrl(string $url): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) || str_starts_with($url, '//')) {
            return $url;
        }

        if ($this->baseUrl === null) {
            throw new LogicException('The page metadata base URL must be configured to make relative URLs absolute.');
        }

        return $this->baseUrl . '/' . ltrim($url, '/');
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private function normalizeStructuredDataValue($value, string $path)
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        if (is_string($value) && (str_starts_with($value, '/') || str_starts_with($value, '#'))) {
            return $this->getAbsoluteUrl($value);
        }

        if (is_array($value)) {
            $normalized = [ ];
            foreach ($value as $key => $item) {
                $normalized[$key] = $this->normalizeStructuredDataValue($item, $path . '.' . $key);
            }
            return $normalized;
        }

        if ($value === null || is_scalar($value)) {
            return $value;
        }

        throw new InvalidArgumentException(sprintf(
            'The structured data value at "%s" must be scalar, null, an array, or an instance of DateTimeInterface; %s given.',
            $path,
            is_object($value) ? get_class($value) : gettype($value)
        ));
    }
}
