<?php
declare(strict_types=1);

namespace GlobalLandingPageTest\Cli;

use GlobalLandingPage\Cli\ConfigExportCommand;
use GlobalLandingPage\Cli\ConfigImportCommand;
use GlobalLandingPage\Module;
use GlobalLandingPageTest\Support\CliHarness;
use GlobalLandingPageTest\Support\Fixtures;
use PHPUnit\Framework\TestCase;

/**
 * The OSC\Extension interfaces use an enum (PHP 8.1); omeka-s-cli itself requires PHP 8.1.
 *
 * @requires PHP 8.1
 */
class ConfigCommandTest extends TestCase
{
    use Fixtures;

    private const DOCUMENT = '{"format": "omeka-s-global-landing-page", "version": 1,'
        . ' "settings": {"globallandingpage_use_custom": true, "globallandingpage_primary_color": "#ABCDEF"}}';

    /** @var \Omeka\Settings\Settings */
    private $store;

    /** @var CliHarness */
    private $cli;

    /** @var string[] */
    private $files = [];

    protected function setUp(): void
    {
        $this->store = $this->settings();
        $this->cli = new CliHarness([
            'Omeka\Settings' => $this->store,
            'Omeka\ApiManager' => $this->siteApi(),
            'Omeka\HtmlPurifier' => $this->purifier(),
        ]);
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->files, 'is_file'));
    }

    private function tempFile(string $contents = ''): string
    {
        $file = tempnam(sys_get_temp_dir(), 'landing');
        file_put_contents($file, $contents);
        return $this->files[] = $file;
    }

    public function testExportPrintsTheSettingsDocument(): void
    {
        $this->store->set(Module::SETTING_BASE_SITE, 'seven');
        $this->assertSame(0, $this->cli->run(new ConfigExportCommand()));

        $document = json_decode($this->cli->stdout, true);
        $this->assertSame('omeka-s-global-landing-page', $document['format']);
        $this->assertSame('seven', $document['settings'][Module::SETTING_BASE_SITE]);
        $this->assertCount(11, $document['settings']);
        $this->assertSame([], $this->cli->messages);
    }

    public function testExportWritesToFile(): void
    {
        $file = $this->tempFile();
        $this->assertSame(0, $this->cli->run(new ConfigExportCommand(), ['output' => $file]));
        $this->assertSame(1, json_decode(file_get_contents($file), true)['version']);
        $this->assertSame('', $this->cli->stdout);
        $this->assertSame([['success', "Global landing page settings written to '{$file}'."]], $this->cli->messages);
    }

    public function testExportFailsOnUnwritableFile(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->cli->run(new ConfigExportCommand(), ['output' => sys_get_temp_dir() . '/missing-dir/landing.json']);
    }

    public function testImportFromFileSavesNormalisedSettings(): void
    {
        $this->assertSame(0, $this->cli->run(new ConfigImportCommand(), ['source' => $this->tempFile(self::DOCUMENT)]));
        $this->assertTrue($this->store->get(Module::SETTING_USE_CUSTOM));
        $this->assertSame('#abcdef', $this->store->get(Module::SETTING_PRIMARY_COLOR));
        $this->assertSame([['success', 'Global landing page settings saved.']], $this->cli->messages);
    }

    public function testImportReadsStandardInput(): void
    {
        $command = new class extends ConfigImportCommand {
            protected function readStdin()
            {
                return '{"format": "omeka-s-global-landing-page", "version": 1, "settings": {}}';
            }
        };
        $this->assertSame(0, $this->cli->run($command, ['source' => '-']));
        $this->assertCount(11, $this->store->values);
    }

    /** @dataProvider invalidSources */
    public function testImportFailsAndSavesNothing(?string $contents, string $exception, string $message): void
    {
        $source = $contents === null ? sys_get_temp_dir() . '/missing-landing.json' : $this->tempFile($contents);
        try {
            $this->cli->run(new ConfigImportCommand(), ['source' => $source]);
            $this->fail('The import succeeded.');
        } catch (\Exception $e) {
            $this->assertInstanceOf($exception, $e);
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertSame([], $this->store->values);
    }

    public function invalidSources(): array
    {
        return [
            'missing file' => [null, \RuntimeException::class, 'Cannot read'],
            'not JSON' => ['{', \InvalidArgumentException::class, 'not valid JSON'],
            'not an object' => ['"text"', \InvalidArgumentException::class, 'not a JSON object'],
            'invalid value' => [
                str_replace('"#ABCDEF"', '"red"', self::DOCUMENT),
                \InvalidArgumentException::class,
                'globallandingpage_primary_color',
            ],
        ];
    }
}
