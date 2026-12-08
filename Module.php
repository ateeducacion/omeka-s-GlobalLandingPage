<?php
declare(strict_types=1);

namespace GlobalLandingPage;

use GlobalLandingPage\Settings\ConfigSettings;
use Laminas\Http\Request as HttpRequest;
use Laminas\Mvc\Controller\AbstractController;
use Laminas\Mvc\MvcEvent;
use Laminas\ServiceManager\ServiceLocatorInterface;
use Laminas\View\Renderer\PhpRenderer;
use Laminas\View\Resolver\TemplateMapResolver;
use Laminas\View\Resolver\TemplatePathStack;
use Omeka\Module\AbstractModule;
use Omeka\Api\Manager as ApiManager;
use Omeka\HtmlPurifier;
use Omeka\Settings\Settings;
use Omeka\Stdlib\Message;

class Module extends AbstractModule
{
    public const SETTING_USE_CUSTOM = 'globallandingpage_use_custom';
    public const SETTING_FEATURED_SITES = 'globallandingpage_featured_sites';
    public const SETTING_BASE_SITE = 'globallandingpage_base_site';
    public const SETTING_NAV_PAGES = 'globallandingpage_nav_pages';
    public const SETTING_FOOTER_HTML = 'globallandingpage_footer_html';
    public const SETTING_PRIMARY_COLOR = 'globallandingpage_primary_color';
    public const SETTING_SECONDARY_COLOR = 'globallandingpage_secondary_color';
    public const SETTING_ACCENT_COLOR = 'globallandingpage_accent_color';
    public const SETTING_LOGOS = 'globallandingpage_logos';
    public const SETTING_SHOW_TOP_BAR = 'globallandingpage_show_top_bar';
    public const SETTING_TOP_BAR_LOGO = 'globallandingpage_top_bar_logo';
    public const DEFAULT_LOGOS = [
        'default_logo.svg',
    ];
    public const DEFAULT_COLORS = [
        self::SETTING_PRIMARY_COLOR => '#e77f11',
        self::SETTING_SECONDARY_COLOR => '#394f68',
        self::SETTING_ACCENT_COLOR => '#394f68',
    ];
    public const MAX_LOGO_FILES = 3;
    private const TEMPLATE_ALIAS = 'omeka/index/index';
    private const TEMPLATE_PATH = __DIR__ . '/view/omeka/index/index.phtml';

    public function getConfig()
    {
        return include __DIR__ . '/config/module.config.php';
    }

    /**
     * Omeka S does not autoload an inactive module's src/, and install() needs ConfigSettings.
     */
    public function getAutoloaderConfig()
    {
        return [
            'Laminas\Loader\StandardAutoloader' => [
                'namespaces' => [
                    __NAMESPACE__ => __DIR__ . '/src',
                ],
            ],
        ];
    }

    public function install(ServiceLocatorInterface $serviceLocator)
    {
        /** @var Settings $settings */
        $settings = $serviceLocator->get('Omeka\Settings');
        ConfigSettings::save($settings, ConfigSettings::DEFAULTS);
    }

    public function uninstall(ServiceLocatorInterface $serviceLocator)
    {
        if (!$serviceLocator->has('Omeka\Settings')) {
            return;
        }

        /** @var Settings $settings */
        $settings = $serviceLocator->get('Omeka\Settings');
        foreach (array_keys(ConfigSettings::DEFAULTS) as $key) {
            $settings->delete($key);
        }
    }

    public function onBootstrap(MvcEvent $event): void
    {
        parent::onBootstrap($event);

        $application = $event->getApplication();
        $services = $application->getServiceManager();

        if (!$services->has('Omeka\Settings')) {
            return;
        }

        /** @var Settings $settings */
        $settings = $services->get('Omeka\Settings');
        $enabled = (bool) $settings->get(self::SETTING_USE_CUSTOM, false);

        if ($services->has('Omeka\Acl')) {
            $acl = $services->get('Omeka\Acl');

            if (!$acl->hasResource(Controller\LandingController::class)) {
                $acl->addResource(Controller\LandingController::class);
            }

            if (!$acl->hasResource(Controller\SiteController::class)) {
                $acl->addResource(Controller\SiteController::class);
            }

            if (!$acl->hasResource(Controller\StaticPageController::class)) {
                $acl->addResource(Controller\StaticPageController::class);
            }

            $acl->allow(
                null,
                Controller\LandingController::class,
                'index'
            );
            $acl->allow(
                null,
                Controller\SiteController::class,
                'explore'
            );
            $acl->allow(
                null,
                Controller\StaticPageController::class,
                'show'
            );
        }

        $resolver = $services->has('ViewTemplateMapResolver')
            ? $services->get('ViewTemplateMapResolver')
            : null;
        $this->configureTemplateOverride($resolver, $enabled);
        $templatePathStack = $services->has('ViewTemplatePathStack')
            ? $services->get('ViewTemplatePathStack')
            : null;
        $this->configureTemplatePathStack($templatePathStack, $enabled);

        if (!$enabled) {
            return;
        }

        $eventManager = $application->getEventManager();
        $eventManager->attach(
            MvcEvent::EVENT_ROUTE,
            function (MvcEvent $routeEvent): void {

                $request = $routeEvent->getRequest();
                if (!$request instanceof HttpRequest) {
                    return;
                }

                $path = (string) $request->getUri()->getPath();
                if ($path !== '/' && $path !== '') {
                    return;
                }

                $routeMatch = $routeEvent->getRouteMatch();
                if ($routeMatch === null) {
                    return;
                }

                $controllerParam = (string) $routeMatch->getParam('controller', '');
                $actionParam = (string) $routeMatch->getParam('action', '');
                $normalizedController = ltrim($controllerParam, '\\');

                $isDefaultController = $normalizedController === 'Omeka\Controller\Index'
                    || $normalizedController === 'Omeka\Controller\IndexController'
                    || $normalizedController === 'index';

                if (!$isDefaultController || $actionParam !== 'index') {
                    return;
                }

                $routeMatch->setMatchedRouteName('globallandingpage');
                $routeMatch->setParam('controller', Controller\LandingController::class);
                $routeMatch->setParam('action', 'index');
                $routeMatch->setParam('__NAMESPACE__', __NAMESPACE__ . '\Controller');
                $routeMatch->setParam('module', __NAMESPACE__);
                $routeMatch->setParam('__CONTROLLER__', 'landing');
                $routeMatch->setParam('globallandingpage_active', true);

                $routeEvent->stopPropagation(true);
            },
            -100
        );
    }

    public function getConfigForm(PhpRenderer $renderer)
    {
        $services = $this->getServiceLocator();
        /** @var Settings $settings */
        $settings = $services->get('Omeka\Settings');
        /** @var HtmlPurifier|null $purifier */
        /** @var ApiManager $apiManager */
        $apiManager = $services->get('Omeka\ApiManager');

        $form = ConfigSettings::form($settings, $apiManager);

        $baseSiteSlug = (string) $settings->get(self::SETTING_BASE_SITE, '');
        $baseSiteId = $baseSiteSlug !== ''
            ? ConfigSettings::findSiteIdBySlug($apiManager, $baseSiteSlug)
            : null;

        $navPagesSetting = $settings->get(self::SETTING_NAV_PAGES, []);
        if (!is_array($navPagesSetting)) {
            $navPagesSetting = [];
        }
        $navPageSlugs = array_keys($navPagesSetting);

        $logoIds = $settings->get(self::SETTING_LOGOS, []);
        if (!is_array($logoIds)) {
            $logoIds = [];
        }
        $logoIds = array_values($logoIds);
        $topBarLogoSetting = $settings->get(self::SETTING_TOP_BAR_LOGO, '');

        $form->setData([
            self::SETTING_USE_CUSTOM => $settings->get(self::SETTING_USE_CUSTOM, false) ? '1' : '0',
            self::SETTING_FEATURED_SITES => $settings->get(self::SETTING_FEATURED_SITES, []),
            self::SETTING_BASE_SITE => $baseSiteId,
            self::SETTING_NAV_PAGES => $navPageSlugs,
            self::SETTING_FOOTER_HTML => $settings->get(self::SETTING_FOOTER_HTML, ''),
            self::SETTING_PRIMARY_COLOR => $settings->get(
                self::SETTING_PRIMARY_COLOR,
                self::DEFAULT_COLORS[self::SETTING_PRIMARY_COLOR]
            ),
            self::SETTING_SECONDARY_COLOR => $settings->get(
                self::SETTING_SECONDARY_COLOR,
                self::DEFAULT_COLORS[self::SETTING_SECONDARY_COLOR]
            ),
            self::SETTING_ACCENT_COLOR => $settings->get(
                self::SETTING_ACCENT_COLOR,
                self::DEFAULT_COLORS[self::SETTING_ACCENT_COLOR]
            ),
            'globallandingpage_show_top_bar' => $settings->get(self::SETTING_SHOW_TOP_BAR, true) ? '1' : '0',
            'globallandingpage_top_bar_logo' => $topBarLogoSetting,
            'globallandingpage_logo_1' => $logoIds[0] ?? '',
            'globallandingpage_logo_2' => $logoIds[1] ?? '',
            'globallandingpage_logo_3' => $logoIds[2] ?? '',
        ]);
        if ($form->has(self::SETTING_NAV_PAGES)) {
            $navPagesElement = $form->get(self::SETTING_NAV_PAGES);
            $navPagesElement->setAttribute('data-selected-values', implode(',', $navPageSlugs));
            $navPagesElement->setAttribute(
                'data-api-endpoint',
                $renderer->url('api/default', ['resource' => 'site_pages'], ['force_canonical' => true])
            );
            $navPagesElement->setAttribute('data-loading-label', $renderer->translate('Loading...'));
            $navPagesElement->setAttribute(
                'data-empty-label',
                $renderer->translate('Select a site to load pages.')
            );
        }

        $renderer->headLink()->appendStylesheet(
            'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css'
        );
        $renderer->headLink()->appendStylesheet(
            $renderer->assetUrl('css/admin.css', 'GlobalLandingPage')
        );
        $renderer->headScript()->appendFile(
            'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js'
        );
        $renderer->headScript()->appendFile(
            $renderer->assetUrl('js/admin-init.js', 'GlobalLandingPage')
        );

        $selectedLogos = $this->prepareLogoData(
            $settings->get(self::SETTING_LOGOS, []),
            $apiManager
        );

        if ($selectedLogos === []) {
            $selectedLogos = $this->prepareDefaultLogoData($renderer);
        }

        return $renderer->render('global-landing-page/config-form', [
            'form' => $form,
            'selectedLogos' => $selectedLogos,
        ]);
    }

    public function handleConfigForm(AbstractController $controller)
    {
        $services = $this->getServiceLocator();
        /** @var Settings $settings */
        $settings = $services->get('Omeka\Settings');
        /** @var ApiManager $apiManager */
        $apiManager = $services->get('Omeka\ApiManager');

        /** @var \Omeka\HtmlPurifier $purifier */
        $purifier = $services->get('Omeka\HtmlPurifier');

        $postData = $controller->params()->fromPost();
        $fileData = $controller->params()->fromFiles();
        $values = ConfigSettings::fromFormData(
            ConfigSettings::form($settings, $apiManager),
            array_replace_recursive($postData, $fileData),
            $apiManager,
            $purifier
        );

        if ($values === null) {
            $controller->messenger()->addError(
                new Message('Unable to save settings: submitted data is invalid.') // @translate
            );
            return false;
        }

        ConfigSettings::save($settings, $values);
        $useCustom = $values[self::SETTING_USE_CUSTOM];

        $resolver = $services->has('ViewTemplateMapResolver')
            ? $services->get('ViewTemplateMapResolver')
            : null;
        $this->configureTemplateOverride($resolver, $useCustom);
        $templatePathStack = $services->has('ViewTemplatePathStack')
            ? $services->get('ViewTemplatePathStack')
            : null;
        $this->configureTemplatePathStack($templatePathStack, $useCustom);

        $controller->messenger()->addSuccess(new Message('Global landing page settings saved.')); // @translate

        return true;
    }

    /**
     * @param array<string,mixed>|null $files
     * @return string[]
     */
    private function prepareLogoData($logoIds, ApiManager $apiManager): array
    {
        $rawValues = [];
        if (is_array($logoIds)) {
            $rawValues = $logoIds;
        } elseif ($logoIds !== null && $logoIds !== '') {
            $rawValues = [$logoIds];
        }

        $ids = [];
        foreach ($rawValues as $value) {
            $normalized = ConfigSettings::normalizeAssetIdentifier($value);
            if ($normalized !== null) {
                $ids[] = $normalized;
            }
        }

        if ($ids === []) {
            return [];
        }

        $prepared = [];
        foreach (array_slice(array_values(array_unique($ids)), 0, self::MAX_LOGO_FILES) as $id) {
            try {
                $asset = $apiManager->read('assets', $id)->getContent();
            } catch (\Exception $exception) {
                continue;
            }

            $src = '';
            $alt = '';
            $label = '';
            $serialized = null;

            if (is_object($asset)) {
                if (method_exists($asset, 'assetUrl')) {
                    $src = (string) $asset->assetUrl();
                } elseif (method_exists($asset, 'originalUrl')) {
                    $src = (string) $asset->originalUrl();
                } elseif (method_exists($asset, 'thumbnailDisplayUrl')) {
                    $src = (string) $asset->thumbnailDisplayUrl('large');
                } elseif (method_exists($asset, 'thumbnailUrl')) {
                    $src = (string) $asset->thumbnailUrl('large');
                }

                if (method_exists($asset, 'altText')) {
                    $alt = (string) $asset->altText();
                }

                if (method_exists($asset, 'displayTitle')) {
                    $label = (string) $asset->displayTitle();
                } elseif (method_exists($asset, 'title')) {
                    $label = (string) $asset->title();
                }

                if (method_exists($asset, 'jsonSerialize')) {
                    $serialized = $asset->jsonSerialize();
                }
            } elseif (is_array($asset)) {
                $serialized = $asset;
            }

            if (is_array($serialized)) {
                $src = $this->resolveAssetSource($src, $serialized);
                if ($alt === '' && isset($serialized['o:alt_text']) && is_string($serialized['o:alt_text'])) {
                    $alt = (string) $serialized['o:alt_text'];
                }
                if ($label === '' && isset($serialized['o:name']) && is_string($serialized['o:name'])) {
                    $label = (string) $serialized['o:name'];
                }
            }

            if ($src === '') {
                continue;
            }

            $prepared[] = [
                'id' => $id,
                'src' => $src,
                'alt' => $alt,
                'label' => $label !== '' ? $label : null,
                'is_default' => false,
            ];
        }

        return $prepared;
    }

    private function resolveAssetSource(string $current, array $asset): string
    {
        if ($current !== '') {
            return $current;
        }

        if (isset($asset['o:original_url']) && is_string($asset['o:original_url'])) {
            return $asset['o:original_url'];
        }

        if (isset($asset['o:thumbnail_urls']) && is_array($asset['o:thumbnail_urls'])) {
            foreach (['large', 'medium', 'square', 'original'] as $key) {
                if (isset($asset['o:thumbnail_urls'][$key]) && is_string($asset['o:thumbnail_urls'][$key])) {
                    return $asset['o:thumbnail_urls'][$key];
                }
            }
        }

        if (isset($asset['@id']) && is_string($asset['@id'])) {
            return $asset['@id'];
        }

        if (isset($asset['@value']) && is_string($asset['@value'])) {
            return $asset['@value'];
        }

        return '';
    }

    /**
     * @return array<int,array{id: ?int, src: string, alt: string, label: ?string, is_default: bool}>
     */
    private function prepareDefaultLogoData(PhpRenderer $renderer): array
    {
        $defaults = [];
        foreach (self::DEFAULT_LOGOS as $filename) {
            $src = $renderer->assetUrl('img/' . ltrim($filename, '/'), 'GlobalLandingPage');
            $basename = pathinfo($filename, PATHINFO_FILENAME);
            $label = ucwords(str_replace(['-', '_'], ' ', $basename));
            $defaults[] = [
                'id' => null,
                'src' => $src,
                'alt' => $label,
                'label' => $label,
                'is_default' => true,
            ];
        }

        return $defaults;
    }

    /**
     * Ensure the index template map reflects the current override state.
     *
     * @param object|null $resolver
     */
    private function configureTemplateOverride($resolver, bool $enabled): void
    {
        if (!$resolver instanceof TemplateMapResolver) {
            return;
        }

        $map = $resolver->getMap();
        if (!is_array($map)) {
            $map = [];
        }

        if ($enabled) {
            $map[self::TEMPLATE_ALIAS] = self::TEMPLATE_PATH;
        } elseif (isset($map[self::TEMPLATE_ALIAS])) {
            $currentPath = $map[self::TEMPLATE_ALIAS];
            if (is_string($currentPath) && realpath($currentPath) === realpath(self::TEMPLATE_PATH)) {
                unset($map[self::TEMPLATE_ALIAS]);
            }
        }

        $resolver->setMap($map);
    }

    /**
     * Ensure the template path stack includes the module's view path when enabled.
     *
     * @param object|null $templatePathStack
     */
    private function configureTemplatePathStack($templatePathStack, bool $enabled): void
    {
        if (!$templatePathStack instanceof TemplatePathStack) {
            return;
        }

        $moduleViewPath = realpath(__DIR__ . '/view') ?: __DIR__ . '/view';
        $normalizedTarget = realpath($moduleViewPath) ?: rtrim($moduleViewPath, DIRECTORY_SEPARATOR);
        $existingPaths = $this->collectTemplatePaths($templatePathStack);

        if ($enabled) {
            foreach ($existingPaths as $existingPath) {
                $normalizedExisting = realpath($existingPath) ?: rtrim($existingPath, DIRECTORY_SEPARATOR);
                if ($normalizedExisting === $normalizedTarget) {
                    return;
                }
            }

            $templatePathStack->addPath($moduleViewPath);
            return;
        }

        if ($existingPaths === []) {
            return;
        }

        $filteredPaths = [];
        $modified = false;

        foreach ($existingPaths as $existingPath) {
            $normalizedExisting = realpath($existingPath) ?: rtrim($existingPath, DIRECTORY_SEPARATOR);
            if ($normalizedExisting === $normalizedTarget) {
                $modified = true;
                continue;
            }
            $filteredPaths[] = $existingPath;
        }

        if (!$modified) {
            return;
        }

        if (method_exists($templatePathStack, 'setPaths')) {
            $templatePathStack->setPaths($filteredPaths);
            return;
        }

        if (method_exists($templatePathStack, 'clearPaths')) {
            $templatePathStack->clearPaths();
            foreach ($filteredPaths as $path) {
                $templatePathStack->addPath($path);
            }
        }
    }

    /**
     * @return string[]
     */
    private function collectTemplatePaths(TemplatePathStack $templatePathStack): array
    {
        if (method_exists($templatePathStack, 'getPaths')) {
            $paths = $templatePathStack->getPaths();
            return $this->normalizeTemplatePaths($paths);
        }

        if ($templatePathStack instanceof \Traversable) {
            return $this->normalizeTemplatePaths($templatePathStack);
        }

        return [];
    }

    /**
     * @param iterable<string|mixed>|array<string|mixed> $paths
     * @return string[]
     */
    private function normalizeTemplatePaths($paths): array
    {
        if (is_array($paths)) {
            $iterable = $paths;
        } elseif ($paths instanceof \Traversable) {
            $iterable = $paths;
            if ($paths instanceof \SplPriorityQueue) {
                $clone = clone $paths;
                $clone->setExtractFlags(\SplPriorityQueue::EXTR_DATA);
                $iterable = $clone;
            }
        } else {
            return [];
        }

        $normalized = [];
        foreach ($iterable as $key => $value) {
            if (is_string($value) && $value !== '') {
                $normalized[] = $value;
                continue;
            }

            if (is_string($key) && $key !== '') {
                $normalized[] = $key;
            }
        }

        return array_values(array_unique($normalized));
    }
}
