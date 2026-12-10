<?php
declare(strict_types=1);

namespace GlobalLandingPage\Settings;

use GlobalLandingPage\Form\ConfigForm;
use GlobalLandingPage\Module;
use Laminas\Form\FormInterface;
use Omeka\Api\Manager as ApiManager;
use Omeka\Settings\Settings;

/**
 * Validation and normalisation of the module settings, shared by the configuration form
 * (Module::handleConfigForm) and the global-landing:config-* commands of omeka-s-cli.
 */
final class ConfigSettings
{
    public const FORMAT = 'omeka-s-global-landing-page';
    public const VERSION = 1;

    /** Every module setting, with its value after install. */
    public const DEFAULTS = [
        Module::SETTING_USE_CUSTOM => false,
        Module::SETTING_FEATURED_SITES => [],
        Module::SETTING_BASE_SITE => '',
        Module::SETTING_NAV_PAGES => [],
        Module::SETTING_FOOTER_HTML => '',
        Module::SETTING_PRIMARY_COLOR => Module::DEFAULT_COLORS[Module::SETTING_PRIMARY_COLOR],
        Module::SETTING_SECONDARY_COLOR => Module::DEFAULT_COLORS[Module::SETTING_SECONDARY_COLOR],
        Module::SETTING_ACCENT_COLOR => Module::DEFAULT_COLORS[Module::SETTING_ACCENT_COLOR],
        Module::SETTING_LOGOS => [],
        Module::SETTING_SHOW_TOP_BAR => true,
        Module::SETTING_TOP_BAR_LOGO => '',
    ];

    public static function form(Settings $settings, ApiManager $apiManager): ConfigForm
    {
        $form = new ConfigForm();
        $form->setSettings($settings);
        $form->setOption('api_manager', $apiManager);
        $form->init();

        return $form;
    }

    /**
     * Validate the configuration form data and normalise it to the values to store.
     *
     * @param array<string,mixed> $data
     * @param \Omeka\HtmlPurifier $purifier
     * @return array<string,mixed>|null Values keyed by setting name; null when the form rejects the data.
     */
    public static function fromFormData(ConfigForm $form, array $data, ApiManager $apiManager, $purifier): ?array
    {
        $form->setData($data);
        if (!$form->isValid()) {
            return null;
        }
        $data = $form->getData(FormInterface::VALUES_AS_ARRAY);

        $baseSiteId = self::normalizeSiteIdentifier($data[Module::SETTING_BASE_SITE] ?? null, $apiManager);
        $baseSiteSlug = $baseSiteId !== null
            ? (string) self::findSiteSlugById($apiManager, $baseSiteId)
            : '';

        $navOptions = $form->has(Module::SETTING_NAV_PAGES)
            ? $form->get(Module::SETTING_NAV_PAGES)->getValueOptions()
            : [];
        $navPages = [];
        foreach (self::normalizeStringArray($data[Module::SETTING_NAV_PAGES] ?? []) as $slug) {
            $label = '';
            if (is_array($navOptions) && isset($navOptions[$slug])) {
                $label = (string) $navOptions[$slug];
            }
            $navPages[$slug] = $label !== '' ? $label : $slug;
        }

        $selectedLogos = [];
        for ($index = 1; $index <= Module::MAX_LOGO_FILES; ++$index) {
            $logoId = self::normalizeAssetIdentifier($data[sprintf('globallandingpage_logo_%d', $index)] ?? null);
            if ($logoId !== null) {
                $selectedLogos[] = $logoId;
            }
        }

        $values = [
            Module::SETTING_USE_CUSTOM => self::normalizeCheckbox($data[Module::SETTING_USE_CUSTOM] ?? null),
            Module::SETTING_FEATURED_SITES => self::filterPositiveIntegers($data[Module::SETTING_FEATURED_SITES] ?? []),
            Module::SETTING_BASE_SITE => $baseSiteSlug,
            Module::SETTING_NAV_PAGES => $navPages,
            Module::SETTING_FOOTER_HTML => $purifier->purify((string) ($data[Module::SETTING_FOOTER_HTML] ?? '')),
        ];
        foreach (Module::DEFAULT_COLORS as $key => $default) {
            $values[$key] = self::normalizeColor($data[$key] ?? null, $default);
        }
        $values[Module::SETTING_SHOW_TOP_BAR] = self::normalizeCheckbox($data[Module::SETTING_SHOW_TOP_BAR] ?? null);
        $values[Module::SETTING_TOP_BAR_LOGO] = self::normalizeAssetIdentifier(
            $data[Module::SETTING_TOP_BAR_LOGO] ?? null
        ) ?? '';
        $values[Module::SETTING_LOGOS] = array_values(array_unique($selectedLogos));

        return $values;
    }

    /**
     * @param array<string,mixed> $values
     */
    public static function save(Settings $settings, array $values): void
    {
        foreach ($values as $key => $value) {
            $settings->set($key, $value);
        }
    }

    /**
     * The stored settings as a portable document for import().
     *
     * @return array{format: string, version: int, settings: array<string,mixed>}
     */
    public static function export(Settings $settings): array
    {
        $values = [];
        foreach (self::DEFAULTS as $key => $default) {
            $values[$key] = $settings->get($key, $default);
        }

        return ['format' => self::FORMAT, 'version' => self::VERSION, 'settings' => $values];
    }

    /**
     * Save a document of export() after validating it and normalising it as the configuration form does.
     *
     * Settings left out of the document keep their current value. Nothing is saved when the document
     * has an unknown setting or an invalid value.
     *
     * @param array<mixed> $document
     * @param \Omeka\HtmlPurifier $purifier
     * @return array<string,mixed> The saved values, keyed by setting name.
     * @throws \InvalidArgumentException Naming the first problem found.
     */
    public static function import(array $document, Settings $settings, ApiManager $apiManager, $purifier): array
    {
        if (($document['format'] ?? null) !== self::FORMAT || ($document['version'] ?? null) !== self::VERSION) {
            throw new \InvalidArgumentException(sprintf(
                'Not a "%s" document of version %d.',
                self::FORMAT,
                self::VERSION
            ));
        }
        $given = $document['settings'] ?? null;
        if (!is_array($given)) {
            throw new \InvalidArgumentException('The document has no "settings" object.');
        }
        $unknown = array_diff(array_keys($given), array_keys(self::DEFAULTS));
        if ($unknown !== []) {
            throw new \InvalidArgumentException('Unknown settings: ' . implode(', ', $unknown) . '.');
        }
        foreach ($given as $key => $value) {
            self::check($key, $value, $apiManager);
        }

        $values = array_replace(self::export($settings)['settings'], $given);
        $logos = is_array($values[Module::SETTING_LOGOS]) ? array_values($values[Module::SETTING_LOGOS]) : [];
        $navPages = is_array($values[Module::SETTING_NAV_PAGES]) ? $values[Module::SETTING_NAV_PAGES] : [];
        $formData = [
            Module::SETTING_NAV_PAGES => self::navSlugs($navPages),
            'globallandingpage_logo_1' => $logos[0] ?? '',
            'globallandingpage_logo_2' => $logos[1] ?? '',
            'globallandingpage_logo_3' => $logos[2] ?? '',
        ] + $values;
        unset($formData[Module::SETTING_LOGOS]);
        // Submit strings, as a browser does: checkboxes as '1'/'0', IDs as digits.
        array_walk_recursive($formData, function (&$value): void {
            if (is_bool($value)) {
                $value = $value ? '1' : '0';
            } elseif (is_int($value)) {
                $value = (string) $value;
            }
        });

        $result = self::fromFormData(self::form($settings, $apiManager), $formData, $apiManager, $purifier);
        if ($result === null) {
            throw new \InvalidArgumentException('The configuration form rejected the settings.');
        }
        self::save($settings, $result);

        return $result;
    }

    /**
     * Reject a value that the configuration form would drop or replace silently.
     *
     * @param mixed $value
     */
    private static function check(string $key, $value, ApiManager $apiManager): void
    {
        $positiveInt = function ($id): bool {
            return is_int($id) && $id > 0;
        };
        switch ($key) {
            case Module::SETTING_USE_CUSTOM:
            case Module::SETTING_SHOW_TOP_BAR:
                $valid = is_bool($value);
                $expected = 'true or false';
                break;
            case Module::SETTING_FEATURED_SITES:
                $valid = is_array($value) && self::isList($value)
                    && count(array_filter($value, $positiveInt)) === count($value);
                $expected = 'a list of site IDs';
                break;
            case Module::SETTING_BASE_SITE:
                $valid = $value === ''
                    || (is_string($value) && self::findSiteIdBySlug($apiManager, $value) !== null);
                $expected = 'an empty string or the slug of an existing site';
                break;
            case Module::SETTING_NAV_PAGES:
                $valid = is_array($value) && count(array_filter(self::navSlugs($value), function ($slug): bool {
                    return is_string($slug) && trim($slug) !== '';
                })) === count($value);
                $expected = 'a list of page slugs, or an object keyed by page slug';
                break;
            case Module::SETTING_FOOTER_HTML:
                $valid = is_string($value);
                $expected = 'an HTML string';
                break;
            case Module::SETTING_LOGOS:
                $valid = is_array($value) && self::isList($value) && count($value) <= Module::MAX_LOGO_FILES
                    && count(array_filter($value, $positiveInt)) === count($value);
                $expected = sprintf('a list of up to %d asset IDs', Module::MAX_LOGO_FILES);
                break;
            case Module::SETTING_TOP_BAR_LOGO:
                $valid = $value === '' || $positiveInt($value);
                $expected = 'an empty string or an asset ID';
                break;
            default:
                $valid = is_string($value) && (trim($value) === '' || self::normalizeColor($value, '') !== '');
                $expected = 'an empty string or a hex color such as #004488';
        }
        if (!$valid) {
            throw new \InvalidArgumentException(sprintf('Invalid value for "%s": expected %s.', $key, $expected));
        }
    }

    /**
     * The slugs of navigation pages stored as slug => label, or given as a list of slugs.
     *
     * @param array<mixed> $navPages
     * @return array<mixed>
     */
    private static function navSlugs(array $navPages): array
    {
        return self::isList($navPages) ? $navPages : array_map('strval', array_keys($navPages));
    }

    /**
     * @param array<mixed> $array
     */
    private static function isList(array $array): bool
    {
        return $array === [] || array_keys($array) === range(0, count($array) - 1);
    }

    /**
     * Normalize checkbox-style values to a boolean.
     *
     * @param mixed $value
     */
    private static function normalizeCheckbox($value): bool
    {
        if (is_array($value)) {
            $value = array_pop($value);
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value === 1;
        }

        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            return $normalized === '1' || $normalized === 'true' || $normalized === 'yes';
        }

        return false;
    }

    /**
     * @param mixed $values
     * @return int[]
     */
    private static function filterPositiveIntegers($values): array
    {
        if (!is_array($values)) {
            return [];
        }

        $result = [];
        foreach ($values as $value) {
            if (is_array($value)) {
                $value = array_shift($value);
            }
            $intValue = (int) $value;
            if ($intValue > 0) {
                $result[$intValue] = $intValue;
            }
        }

        return array_values($result);
    }

    /**
     * @param mixed $values
     * @return string[]
     */
    private static function normalizeStringArray($values): array
    {
        if (!is_array($values)) {
            return [];
        }

        $normalized = [];
        foreach ($values as $value) {
            if (is_array($value)) {
                $value = array_shift($value);
            }
            if (!is_string($value)) {
                continue;
            }
            $value = trim($value);
            if ($value === '') {
                continue;
            }
            $normalized[$value] = $value;
        }

        return array_values($normalized);
    }

    /**
     * @param mixed $identifier
     */
    private static function normalizeSiteIdentifier($identifier, ApiManager $apiManager): ?int
    {
        if ($identifier === null) {
            return null;
        }

        if (is_numeric($identifier)) {
            $siteId = (int) $identifier;
            return $siteId > 0 ? $siteId : null;
        }

        if (!is_string($identifier)) {
            return null;
        }

        $slug = trim($identifier);
        if ($slug === '') {
            return null;
        }

        return self::findSiteIdBySlug($apiManager, $slug);
    }

    public static function findSiteIdBySlug(ApiManager $apiManager, string $slug): ?int
    {
        try {
            $response = $apiManager->search('sites', ['slug' => $slug, 'limit' => 1]);
            $sites = $response->getContent();
            $site = $sites[0] ?? null;
            if ($site === null) {
                return null;
            }
            if (is_object($site) && method_exists($site, 'id')) {
                return (int) $site->id();
            }
            if (is_array($site) && isset($site['o:id'])) {
                return (int) $site['o:id'];
            }
        } catch (\Exception $exception) {
            return null;
        }

        return null;
    }

    private static function findSiteSlugById(ApiManager $apiManager, int $siteId): ?string
    {
        if ($siteId <= 0) {
            return null;
        }

        try {
            $site = $apiManager->read('sites', $siteId)->getContent();
        } catch (\Exception $exception) {
            return null;
        }

        if (is_object($site) && method_exists($site, 'slug')) {
            return (string) $site->slug();
        }

        if (is_array($site) && isset($site['o:slug'])) {
            return (string) $site['o:slug'];
        }

        return null;
    }

    /**
     * @param mixed $value
     */
    public static function normalizeAssetIdentifier($value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (is_numeric($value)) {
            $id = (int) $value;
            return $id > 0 ? $id : null;
        }

        if (!is_array($value)) {
            return null;
        }

        $candidates = [
            $value['o:id'] ?? null,
            $value['id'] ?? null,
            $value['asset']['o:id'] ?? null,
            $value['asset']['id'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_numeric($candidate)) {
                $id = (int) $candidate;
                if ($id > 0) {
                    return $id;
                }
            }
        }

        return null;
    }

    /**
     * @param mixed $value
     */
    private static function normalizeColor($value, string $default): string
    {
        if (!is_string($value)) {
            return $default;
        }

        $candidate = trim($value);
        if ($candidate === '') {
            return $default;
        }

        if (!preg_match('/^#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?$/', $candidate)) {
            return $default;
        }

        return strtolower($candidate);
    }
}
