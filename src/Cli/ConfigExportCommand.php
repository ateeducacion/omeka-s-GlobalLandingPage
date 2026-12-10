<?php
declare(strict_types=1);

namespace GlobalLandingPage\Cli;

use GlobalLandingPage\Settings\ConfigSettings;
use OSC\Extension\Command;
use OSC\Extension\Context;
use OSC\Extension\Definition;
use OSC\Extension\Input;

/**
 * global-landing:config-export for omeka-s-cli.
 *
 * The classes in this namespace are loaded only by omeka-s-cli, which provides the OSC\Extension
 * interfaces (omeka-s-contrib/omeka-s-cli-extension) and requires PHP 8.1; the web never loads them.
 */
final class ConfigExportCommand implements Command
{
    public function configure(Definition $definition): void
    {
        $definition
            ->name('global-landing:config-export')
            ->description('Export the global landing page settings as a JSON document')
            ->option('-o --output <file>', 'Write the export to this file instead of standard output')
            ->usage('global-landing:config-export > landing.json')
            ->usage('global-landing:config-export --output landing.json');
    }

    public function execute(Input $input, Context $context): int
    {
        $settings = $context->omeka()->getServiceManager()->get('Omeka\Settings');
        $json = json_encode(
            ConfigSettings::export($settings),
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ) . PHP_EOL;

        $file = $input->value('output');
        if ($file === null) {
            $context->output()->raw($json);
            return 0;
        }
        if (@file_put_contents($file, $json) === false) {
            throw new \RuntimeException("Failed to write the settings to '{$file}'.");
        }
        $context->reporter()->success("Global landing page settings written to '{$file}'.");
        return 0;
    }
}
