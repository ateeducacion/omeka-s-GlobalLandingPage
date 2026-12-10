<?php
declare(strict_types=1);

namespace GlobalLandingPage\Cli;

use GlobalLandingPage\Settings\ConfigSettings;
use OSC\Extension\Command;
use OSC\Extension\Context;
use OSC\Extension\Definition;
use OSC\Extension\Input;

/**
 * global-landing:config-import for omeka-s-cli; see ConfigExportCommand.
 */
class ConfigImportCommand implements Command
{
    public function configure(Definition $definition): void
    {
        $definition
            ->name('global-landing:config-import')
            ->description('Validate and save the global landing page settings of a config-export document;'
                . ' nothing is saved if a value is invalid')
            ->argument('<source>', 'Document to read, or - for standard input')
            ->usage('global-landing:config-import landing.json')
            ->usage('cat landing.json | omeka-s-cli global-landing:config-import -');
    }

    public function execute(Input $input, Context $context): int
    {
        $source = $input->value('source');
        $json = $source === '-' ? $this->readStdin() : @file_get_contents($source);
        if ($json === false) {
            throw new \RuntimeException("Cannot read '{$source}'.");
        }
        try {
            $document = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException("'{$source}' is not valid JSON: {$e->getMessage()}.");
        }
        if (!is_array($document)) {
            throw new \InvalidArgumentException("'{$source}' is not a JSON object.");
        }

        $services = $context->omeka()->getServiceManager();
        ConfigSettings::import(
            $document,
            $services->get('Omeka\Settings'),
            $services->get('Omeka\ApiManager'),
            $services->get('Omeka\HtmlPurifier')
        );
        $context->reporter()->success('Global landing page settings saved.');
        return 0;
    }

    /** @return string|false */
    protected function readStdin()
    {
        return stream_get_contents(STDIN);
    }
}
