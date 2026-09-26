<?php

use MediaWiki\Config\ServiceOptions;
use MediaWiki\Extension\InteractiveNaps\ExtensionConfig;
use MediaWiki\Extension\InteractiveNaps\Compat\MapConverter;
use MediaWiki\Extension\InteractiveNaps\Rendering\MarkerProcessorFactory;
use MediaWiki\MediaWikiServices;

return [
    ExtensionConfig::SERVICE_NAME => static function (
        MediaWikiServices $services
    ): ExtensionConfig {
        return new ExtensionConfig(
            new ServiceOptions(
                ExtensionConfig::CONSTRUCTOR_OPTIONS,
                $services->getMainConfig()
            ),
        );
    },

    MapConverter::SERVICE_NAME => static function (): MapConverter {
        return new MapConverter();
    },

    MarkerProcessorFactory::SERVICE_NAME => static function (
        MediaWikiServices $services
    ): MarkerProcessorFactory {
        return new MarkerProcessorFactory(
            $services->getParserFactory(),
            $services->getLanguageConverterFactory(),
            $services->get( ExtensionConfig::SERVICE_NAME ),
        );
    },
];
