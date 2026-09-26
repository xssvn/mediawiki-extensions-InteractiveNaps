<?php
namespace MediaWiki\Extension\InteractiveNaps;

use MediaWiki\Config\ServiceOptions;

class ExtensionConfig {
    public const SERVICE_NAME = 'InteractiveNaps.Config';

    /**
     * @internal Use only in ServiceWiring
     */
    public const CONSTRUCTOR_OPTIONS = [
        // InteractiveNaps
        ConfigNames::NamespaceId,
        ConfigNames::ApiCacheSettings,
        ConfigNames::ReportTimingInfo,
        ConfigNames::DefaultApiMarkerBatchSize,
        ConfigNames::MaxApiMarkerBatchSize,
        ConfigNames::ParserExpansionLimit,
        ConfigNames::UseInProcessParserCache,
        ConfigNames::LinksUpdateBudget,
        ConfigNames::EnableMapLazyLoading,
        ConfigNames::EnableTransclusionAlias,
        ConfigNames::EnableLoadMapButton,
        ConfigNames::UseCodeEditor,
        ConfigNames::UseCodeMirror,
    ];

    public function __construct(
        private readonly ServiceOptions $options
    ) {
        $this->options->assertRequiredOptions( self::CONSTRUCTOR_OPTIONS );
    }

    public function getParserExpansionLimit(): int {
        return $this->options->get( ConfigNames::ParserExpansionLimit );
    }

    public function isNamespaceManaged(): bool {
        return $this->options->get( ConfigNames::NamespaceId ) === 'managed';
    }

    public function getNamespaceId(): int {
        if ( $this->isNamespaceManaged() ) {
            return NS_MAP;
        }
        return $this->options->get( ConfigNames::NamespaceId );
    }

    public function getApiCacheSettings() {
        return $this->options->get( ConfigNames::ApiCacheSettings );
    }

    public function getApiCacheType() {
        return $this->getApiCacheSettings()['type'];
    }

    public function getApiCacheTTL(): int {
        return $this->getApiCacheSettings()['ttl'];
    }

    public function shouldExtendApiCacheTTL(): bool {
        $settings = $this->getApiCacheSettings();
        return $settings['ttlExtensionThreshold'] === false || $settings['ttlExtensionValue'] === false;
    }

    public function getApiCacheTTLExtensionThreshold(): int {
        return $this->getApiCacheSettings()['ttlExtensionThreshold'];
    }

    public function getApiCacheTTLExtensionValue(): int {
        return $this->getApiCacheSettings()['ttlExtensionValue'];
    }

    public function shouldApiReturnProcessingTime(): bool {
        return $this->options->get( ConfigNames::ReportTimingInfo );
    }

    public function getApiDefaultMarkerLimit(): int {
        return $this->options->get( ConfigNames::DefaultApiMarkerBatchSize );
    }

    public function getApiMaxMarkerLimit(): int {
        return $this->options->get( ConfigNames::MaxApiMarkerBatchSize );
    }

    public function shouldCacheWikitextInProcess(): bool {
        return $this->options->get( ConfigNames::UseInProcessParserCache );
    }

    public function shouldLinksUpdatesUseMarkers() {
        return $this->getLinksUpdateBudget() > 0;
    }

    public function getLinksUpdateBudget() {
        return $this->options->get( ConfigNames::LinksUpdateBudget );
    }

    public function isTransclusionAliasEnabled(): bool {
        return $this->options->get( ConfigNames::EnableTransclusionAlias );
    }

    public function isMapLazyLoadingEnabled(): bool {
        return $this->options->get( ConfigNames::EnableMapLazyLoading );
    }

    public function isLoadMapButtonEnabled(): bool {
        return $this->isMapLazyLoadingEnabled() && $this->options->get( ConfigNames::EnableLoadMapButton );
    }

    public function shouldUseCodeEditor(): bool {
        return $this->options->get( ConfigNames::UseCodeEditor );
    }

    public function shouldUseCodeMirror(): bool {
        return !$this->shouldUseCodeEditor() && $this->options->get( ConfigNames::UseCodeMirror );
    }
}
