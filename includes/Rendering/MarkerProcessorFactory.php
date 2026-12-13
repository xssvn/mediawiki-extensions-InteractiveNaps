<?php
namespace MediaWiki\Extension\InteractiveNaps\Rendering;

use MediaWiki\Extension\InteractiveNaps\Data\InteractiveNapSpec;
use MediaWiki\Extension\InteractiveNaps\ExtensionConfig;
use MediaWiki\Languages\LanguageConverterFactory;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserFactory;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Title\Title;
use Wikimedia\ObjectCache\MapCacheLRU;

final class MarkerProcessorFactory {
    public const SERVICE_NAME = 'InteractiveNaps.MarkerProcessorFactory';

    private const MAX_LRU_SIZE = 128;

    public function __construct(
        private readonly ParserFactory $parserFactory,
        private readonly LanguageConverterFactory $languageConverterFactory,
        private readonly ExtensionConfig $config,
    ) {
    }

    /**
     * Returns parser options for marker wikitext expansion.
     *
     * @param ParserOptions|null $originalOptions Options to use the current revision callback from.
     * @return ParserOptions
     */
    public function createParserOptions( ?ParserOptions $originalOptions = null ): ParserOptions {
        $result = ParserOptions::newFromAnon();
        $result->setAllowSpecialInclusion( false );
        $result->setExpensiveParserFunctionLimit( 5 );
        $result->setInterwikiMagic( false );
        $result->setMaxIncludeSize( $this->config->getParserExpansionLimit() );

        if ( $originalOptions ) {
            $result->setCurrentRevisionRecordCallback( $originalOptions->getCurrentRevisionRecordCallback() );
        }

        return $result;
    }

    /**
     * Creates a processor instance using the provided wikitext parser instance.
     *
     * @param Parser $parser Wikitext parser to use.
     * @param Title $title Page reference to the map.
     * @param InteractiveNapSpec $interactiveNap Map to process.
     * @param array|null $filter Layers to render.
     * @return MarkerProcessor
     */
    public function createUsingParser(
        Parser $parser,
        Title $title,
        InteractiveNapSpec $interactiveNap,
        ?array $filter
    ): MarkerProcessor {
        $lru = null;
        if ( $this->config->shouldCacheWikitextInProcess() ) {
            $lru = new MapCacheLRU( self::MAX_LRU_SIZE );
        }

        return new MarkerProcessor(
            $parser,
            $this->createParserOptions( $parser->getOptions() ),
            $this->config,
            $lru,
            $title,
            $interactiveNap,
            $filter,
            $this->languageConverterFactory->getLanguageConverter(),
        );
    }

    /**
     * Creates a processor instance with a parser instance acquired from the factory.
     *
     * @param Title $title Page reference to the map.
     * @param InteractiveNapSpec $interactiveNap Map to process.
     * @param array|null $filter Layers to render.
     * @return MarkerProcessor
     */
    public function create(
        Title $title,
        InteractiveNapSpec $interactiveNap,
        ?array $filter
    ): MarkerProcessor {
        return $this->createUsingParser(
            $this->parserFactory->create(),
            $title,
            $interactiveNap,
            $filter
        );
    }
}
