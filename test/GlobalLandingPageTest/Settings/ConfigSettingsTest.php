<?php
declare(strict_types=1);

namespace GlobalLandingPageTest\Settings;

use GlobalLandingPage\Module;
use GlobalLandingPage\Settings\ConfigSettings;
use GlobalLandingPageTest\Support\Fixtures;
use Omeka\Api\Manager;
use PHPUnit\Framework\TestCase;

class ConfigSettingsTest extends TestCase
{
    use Fixtures;

    /** A Manager double that knows one site, "seven" (#7), with one page, "about". */
    public function api(): Manager
    {
        $api = $this->methods(['search', 'read'], Manager::class);
        $site = $this->record(['id' => 7, 'title' => 'Site seven', 'slug' => 'seven']);
        $page = $this->record(['slug' => 'about', 'title' => 'About']);
        $api->method('search')->willReturnCallback(function ($resource, $query) use ($site, $page) {
            if ($resource === 'site_pages') {
                return $this->response([$page]);
            }
            $known = !isset($query['slug']) || $query['slug'] === 'seven';
            return $this->response($known ? [$site] : []);
        });
        $api->method('read')->willReturnCallback(function () use ($site) {
            return $this->response($site);
        });
        return $api;
    }

    public function purifier()
    {
        $purifier = $this->methods(['purify']);
        $purifier->method('purify')->willReturnCallback(function ($html) {
            return strip_tags($html, '<p>');
        });
        return $purifier;
    }

    private static function document(array $settings): array
    {
        return ['format' => 'omeka-s-global-landing-page', 'version' => 1, 'settings' => $settings];
    }

    public function testExportListsEverySettingWithInstallDefaults(): void
    {
        $settings = $this->settings([Module::SETTING_PRIMARY_COLOR => '#abcdef', 'other' => 'ignored']);
        $document = ConfigSettings::export($settings);

        $this->assertSame('omeka-s-global-landing-page', $document['format']);
        $this->assertSame(1, $document['version']);
        $this->assertSame([
            Module::SETTING_USE_CUSTOM => false,
            Module::SETTING_FEATURED_SITES => [],
            Module::SETTING_BASE_SITE => '',
            Module::SETTING_NAV_PAGES => [],
            Module::SETTING_FOOTER_HTML => '',
            Module::SETTING_PRIMARY_COLOR => '#abcdef',
            Module::SETTING_SECONDARY_COLOR => '#394f68',
            Module::SETTING_ACCENT_COLOR => '#394f68',
            Module::SETTING_LOGOS => [],
            Module::SETTING_SHOW_TOP_BAR => true,
            Module::SETTING_TOP_BAR_LOGO => '',
        ], $document['settings']);
    }

    public function testImportNormalisesLikeTheConfigForm(): void
    {
        $settings = $this->settings();
        $saved = ConfigSettings::import(self::document([
            Module::SETTING_USE_CUSTOM => true,
            Module::SETTING_FEATURED_SITES => [7, 8, 7],
            Module::SETTING_BASE_SITE => 'seven',
            Module::SETTING_NAV_PAGES => ['about' => 'Old label', 'gone' => 'Gone'],
            Module::SETTING_FOOTER_HTML => '<p>Footer</p><img src=x>',
            Module::SETTING_PRIMARY_COLOR => ' #ABC ',
            Module::SETTING_SECONDARY_COLOR => '',
            Module::SETTING_LOGOS => [2, 3, 2],
            Module::SETTING_SHOW_TOP_BAR => false,
            Module::SETTING_TOP_BAR_LOGO => 4,
        ]), $settings, $this->api(), $this->purifier());

        $expected = [
            Module::SETTING_USE_CUSTOM => true,
            Module::SETTING_FEATURED_SITES => [7, 8],
            Module::SETTING_BASE_SITE => 'seven',
            Module::SETTING_NAV_PAGES => ['about' => 'About', 'gone' => 'gone'],
            Module::SETTING_FOOTER_HTML => '<p>Footer</p>',
            Module::SETTING_PRIMARY_COLOR => '#abc',
            Module::SETTING_SECONDARY_COLOR => '#394f68',
            Module::SETTING_ACCENT_COLOR => '#394f68',
            Module::SETTING_SHOW_TOP_BAR => false,
            Module::SETTING_TOP_BAR_LOGO => 4,
            Module::SETTING_LOGOS => [2, 3],
        ];
        $this->assertSame($expected, $saved);
        $this->assertSame($expected, $settings->values);
    }

    public function testImportKeepsTheCurrentValueOfSettingsLeftOut(): void
    {
        $settings = $this->settings([
            Module::SETTING_USE_CUSTOM => true,
            Module::SETTING_BASE_SITE => 'seven',
            Module::SETTING_NAV_PAGES => ['about' => 'About'],
            Module::SETTING_LOGOS => [5],
        ]);
        $document = self::document([Module::SETTING_ACCENT_COLOR => '#123456']);
        ConfigSettings::import($document, $settings, $this->api(), $this->purifier());

        $this->assertTrue($settings->get(Module::SETTING_USE_CUSTOM));
        $this->assertSame('seven', $settings->get(Module::SETTING_BASE_SITE));
        $this->assertSame(['about' => 'About'], $settings->get(Module::SETTING_NAV_PAGES));
        $this->assertSame([5], $settings->get(Module::SETTING_LOGOS));
        $this->assertSame('#123456', $settings->get(Module::SETTING_ACCENT_COLOR));
        $this->assertSame(true, $settings->get(Module::SETTING_SHOW_TOP_BAR));
    }

    public function testImportAcceptsItsOwnExport(): void
    {
        $source = $this->settings([
            Module::SETTING_BASE_SITE => 'seven', Module::SETTING_NAV_PAGES => ['about' => 'About'],
            Module::SETTING_LOGOS => [1, 2], Module::SETTING_TOP_BAR_LOGO => 2]);
        $document = json_decode(json_encode(ConfigSettings::export($source)), true);
        $target = $this->settings();
        ConfigSettings::import($document, $target, $this->api(), $this->purifier());
        $this->assertSame(ConfigSettings::export($source), ConfigSettings::export($target));
    }

    /** @dataProvider invalidDocuments */
    public function testImportRejectsInvalidDocumentsAndSavesNothing(array $document, string $message): void
    {
        $settings = $this->settings(['other' => 'kept']);
        try {
            ConfigSettings::import($document, $settings, $this->api(), $this->purifier());
            $this->fail('The document was accepted.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertSame(['other' => 'kept'], $settings->values);
    }

    public function invalidDocuments(): array
    {
        $invalid = function (string $key, $value): array {
            return [self::document([Module::SETTING_USE_CUSTOM => true, $key => $value]), '"' . $key . '"'];
        };
        return [
            'wrong format' => [['format' => 'other', 'version' => 1, 'settings' => []], 'omeka-s-global-landing-page'],
            'wrong version' => [
                ['format' => 'omeka-s-global-landing-page', 'version' => 2, 'settings' => []],
                'version 1',
            ],
            'no settings' => [['format' => 'omeka-s-global-landing-page', 'version' => 1], '"settings"'],
            'unknown key' => [self::document(['globallandingpage_typo' => 1]), 'globallandingpage_typo'],
            'checkbox string' => $invalid(Module::SETTING_USE_CUSTOM, 'yes'),
            'show top bar int' => $invalid(Module::SETTING_SHOW_TOP_BAR, 1),
            'featured not list' => $invalid(Module::SETTING_FEATURED_SITES, 7),
            'featured zero' => $invalid(Module::SETTING_FEATURED_SITES, [7, 0]),
            'featured string' => $invalid(Module::SETTING_FEATURED_SITES, ['7']),
            'unknown base site' => $invalid(Module::SETTING_BASE_SITE, 'missing'),
            'base site id' => $invalid(Module::SETTING_BASE_SITE, 7),
            'nav pages string' => $invalid(Module::SETTING_NAV_PAGES, 'about'),
            'nav page empty' => $invalid(Module::SETTING_NAV_PAGES, ['about', ' ']),
            'nav page not string' => $invalid(Module::SETTING_NAV_PAGES, [5]),
            'footer not string' => $invalid(Module::SETTING_FOOTER_HTML, ['<p>']),
            'invalid color' => $invalid(Module::SETTING_PRIMARY_COLOR, 'red'),
            'color not string' => $invalid(Module::SETTING_ACCENT_COLOR, null),
            'too many logos' => $invalid(Module::SETTING_LOGOS, [1, 2, 3, 4]),
            'logo not positive' => $invalid(Module::SETTING_LOGOS, [-1]),
            'top bar logo string' => $invalid(Module::SETTING_TOP_BAR_LOGO, '2'),
        ];
    }

    public function testImportFailsWhenTheConfigFormRejectsTheData(): void
    {
        \Laminas\Form\Form::$valid = false;
        $settings = $this->settings();
        try {
            ConfigSettings::import(self::document([]), $settings, $this->api(), $this->purifier());
            $this->fail('The document was accepted.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('rejected', $e->getMessage());
        } finally {
            \Laminas\Form\Form::$valid = true;
        }
        $this->assertSame([], $settings->values);
    }
}
