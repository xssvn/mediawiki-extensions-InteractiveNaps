<?php
namespace MediaWiki\Extension\InteractiveNaps\Rendering;

use MediaWiki\Extension\InteractiveNaps\Data\InteractiveNapSpec;
use MediaWiki\Extension\InteractiveNaps\Data\MapBackgroundOverlaySpec;
use MediaWiki\Extension\InteractiveNaps\Data\MapBackgroundTileSpec;
use MediaWiki\Extension\InteractiveNaps\Data\MarkerGroupSpec;
use MediaWiki\Extension\InteractiveNaps\Data\MarkerSpec;
use MediaWiki\Extension\InteractiveNaps\Rendering\Utils\InteractiveNapFileUtils;
use MediaWiki\Html\Html;
use MediaWiki\Json\FormatJson;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Parser\Sanitizer;
use MediaWiki\Title\Title;
use OOUI\HtmlSnippet;
use OOUI\PanelLayout;

class EmbedRenderer {
    private bool $useInlineData;
    private bool $forVisualEditor;
    private bool $isINaps;

    /** @var MarkerProcessorFactory */
    private MarkerProcessorFactory $markerProcessorFactory;

    public function __construct(
        private readonly Title $title,
        private readonly InteractiveNapSpec $data,
        private readonly Parser $linkageParser,
        private readonly ParserOutput $parserOutput,
        array $options = []
    ) {
        $this->useInlineData = $options['inlineData'] ?? false;
        $this->forVisualEditor = $options['ve'] ?? false;
        $this->isINaps = $options['isINaps'] ?? false;
        $this->markerProcessorFactory = MediaWikiServices::getInstance()->getService(
            MarkerProcessorFactory::SERVICE_NAME );
    }

    public function getId(): int {
        return $this->title->getArticleID();
    }

    public function prepareOutput() {
        $this->enableOOUI();
        $this->addModules();
        $this->updateLinks();
    }

    public function enableOOUI(): void {
        $this->parserOutput->setEnableOOUI( true );
        \OOUI\Theme::setSingleton( new \OOUI\WikimediaUITheme() );
        \OOUI\Element::setDefaultDir( 'ltr' );
    }

    public function addModules(): void {
        $this->parserOutput->addModuleStyles( [
            'ext.interactivenaps.core.styles',
            // Wiki-provided CSS
            'ext.interactivenaps.site.styles'
        ] );
        $this->parserOutput->addModules( [
            // ext.interactivenaps.leaflet is loaded on demand (when a InteractiveNap is initialised) in a separate request to not delay the
            // site module
            'ext.interactivenaps.core',
            // Initialiser module to boot the maps
            'ext.interactivenaps.bootstrap',
            // Wiki-provided JS
            'ext.interactivenaps.site'
        ] );
    }

    public function updateLinks(): void {
        // Mix-ins
        $fragments = $this->data->getRequiredFragments();
        if ( $fragments !== null ) {
            foreach ( $fragments as &$fragment ) {
                $this->parserOutput->addTemplate( $fragment, $fragment->getArticleId(),
                    $this->linkageParser->fetchCurrentRevisionRecordOfTitle( $fragment )->getId() );
            }
        }

        // Backgrounds
        foreach ( $this->data->getBackgrounds() as &$background ) {
            // Main image
            if ( !$background->hasTiles() ) {
                InteractiveNapFileUtils::registerImageDependency( $this->parserOutput, $background->getImageName() );
            }
            // Tiles
            if ( $background->hasTiles() ) {
                $background->iterateTiles( function ( MapBackgroundTileSpec $spec ) {
                    InteractiveNapFileUtils::registerImageDependency( $this->parserOutput, $spec->getImageName() );
                } );
            }
            // Image overlays
            if ( $background->hasOverlays() ) {
                $background->iterateOverlays( function ( MapBackgroundOverlaySpec $spec ) {
                    if ( $spec->getImageName() != null ) {
                        InteractiveNapFileUtils::registerImageDependency( $this->parserOutput, $spec->getImageName() );
                    }
                } );
            }
        }

        // Groups
        $this->data->iterateGroups( function ( MarkerGroupSpec $spec ) {
            // Icon
            if ( $spec->getIcon() !== null ) {
                InteractiveNapFileUtils::registerImageDependency( $this->parserOutput, $spec->getIcon() );
            }
            // Article link
            if ( $spec->getSharedRelatedArticle() !== null ) {
                $linkTarget = Title::newFromText( $spec->getSharedRelatedArticleTarget() );
                if ( $linkTarget ) {
                    $this->parserOutput->addLink( $linkTarget );
                }
            }
        } );

        // Markers
        $images = [];
        $articles = [];
        $marker = new MarkerSpec( new \stdclass() );
        $this->data->iterateRawMarkerMap( static function ( string $layers, array $rawCollection )
            use ( &$marker, &$images, &$articles ) {
            foreach ( $rawCollection as &$rawMarker ) {
                $marker->reassignTo( $rawMarker );
                // Popup image
                $images[] = $marker->getPopupImage();
                // Icon overrides
                $images[] = $marker->getCustomIcon();
                // Article link
                $articles[] = $marker->getRelatedArticleTarget();
            }
        } );
        foreach ( array_unique( array_filter( $images ) ) as $image ) {
            InteractiveNapFileUtils::registerImageDependency( $this->parserOutput, $image );
        }
        $links = array_filter( array_map( Title::newFromText( ... ), array_unique( array_filter( $articles ) ) ) );
        MediaWikiServices::getInstance()->getLinkBatchFactory()
            ->newLinkBatch( array_filter( $links, static fn ( $link ) => !$link->isExternal() ) )->execute();
        foreach ( $links as $link ) {
            $this->parserOutput->addLink( $link );
        }
    }

    private function makeEmbedConfig( EmbedRenderOptions $options ): string {
        $data = [
            'id' => $this->getId(),
            'presentationFlags' => 0,
        ];

        if ( $options->markerIdToCentreOn || $options->markerIdToOpen ) {
            $data['focusedMarker'] = $options->markerIdToCentreOn ?? $options->markerIdToOpen;
            $data['presentationFlags'] |= $options->markerIdToCentreOn ? 1 << 30 : 0;
        }

        return FormatJson::encode( $data, false, FormatJson::UTF8_OK );
    }

    public function getHtml( EmbedRenderOptions $options ): string {
        $services = MediaWikiServices::getInstance();
        $titleFormatter = $services->getTitleFormatter();
        $languageConverter = $services->getLanguageConverterFactory()->getLanguageConverter();

        // Primary slots
        $containerMain = new PanelLayout( [
            'classes' => [
                'ext-interactivenaps-container',
                Sanitizer::escapeClass( 'map-' . $titleFormatter->getText( $this->title ) ),
            ],
            'framed' => true,
            'expanded' => false,
            'padded' => false
        ] );
        $containerTop = new PanelLayout( [
            'classes' => [ 'ext-interactivenaps-container-top' ],
            'framed' => false,
            'expanded' => false,
            'padded' => false
        ] );
        $containerContent = new PanelLayout( [
            'classes' => [ 'ext-interactivenaps-container-content' ],
            'framed' => false,
            'expanded' => false,
            'padded' => false
        ] );
        $containerBottom = new PanelLayout( [
            'classes' => [ 'ext-interactivenaps-container-bottom' ],
            'framed' => false,
            'expanded' => false,
            'padded' => false
        ] );

        // Push page ID onto the container, and mark the element as generated by the server
        $containerMain->setAttributes( [
            'data-interactivenap-id' => $this->getId(),
            'data-mw-interactivenaps' => 'map',
            'data-mw-interactivenaps-configure' => $this->makeEmbedConfig( $options ),
        ] );

        // Set width CSS
        if ( $options->maxWidthPx !== null ) {
            $containerMain->setAttributes( [
                'style' => 'max-width: ' . $options->maxWidthPx . 'px'
            ] );
        }

        // Add custom classes
        if ( $options->classes !== null ) {
            $containerMain->addClasses( $options->classes );
        }

        // Set up the 'mini' layout
        if ( $options->miniStyle ) {
            $containerMain->addClasses( [ 'ext-interactivenaps-mini-layout' ] );
        }

        // Pass the focused marker ID to the client
        if ( $options->markerIdToCentreOn || $options->markerIdToOpen ) {
            $containerMain->setAttributes( [
                'data-focused-marker' => $options->markerIdToCentreOn ?? $options->markerIdToOpen,
            ] );
        }

        // Stack the containers
        $containerMain->appendContent( $containerTop );
        $containerMain->appendContent( $containerContent );
        $containerMain->appendContent( $containerBottom );

        // Add legend to the output if it's enabled
        if ( $this->data->getSettings()->isLegendDisabled() && !$this->forVisualEditor ) {
            $containerMain->addClasses( [ 'ext-interactivenaps-legend-is-hidden' ] );
        }

        // Set data attribute with filters if they are specified
        if ( $options !== null && $options->displayGroups != null ) {
            $containerMain->setAttributes( [ 'data-filter-groups' => implode( '|', $options->displayGroups ) ] );
        }

        // Leaflet area
        $containerContent->appendContent( new HtmlSnippet( $this->getLeafletContainerHtml() ) );

        // Deliver map configuration via a <script> tag. Prior to v0.13.0 this was delivered via mw.config, but that has the
        // downside of slowing down the page load (config is delivered via head, but not actually used until the script is
        // loaded), and can no longer be done in MW 1.39 without heavily polluting the store.
        // This configuration is used to set up the map before any data sets are downloaded. It allows for environment to be
        // prepared.
        // TODO: possibly deliver some of this stuff via API? tho dunno if there's any real benefits to that
        $config = new EmbedConfigGenerator( $this->title, $this->data, [
            'inlineData' => $this->useInlineData,
            've' => $this->forVisualEditor,
            'isINaps' => $this->isINaps,
            'layers' => $options ? $options->displayGroups : null
        ], $languageConverter );
        $containerMain->appendContent( new HtmlSnippet( $config->makeElement() ) );

        if ( $this->useInlineData ) {
            $processor = $this->markerProcessorFactory->create( $this->title, $this->data, null );
            $containerMain->appendContent( new HtmlSnippet( Html::element(
                'script',
                [
                    'type' => 'application/interactivenap+json',
                    'data-purpose' => 'markers'
                ],
                FormatJson::encode( $processor->processAll(), false, FormatJson::UTF8_OK )
            ) ) );
        }

        $containerMain->prependContent( new HtmlSnippet( Html::rawElement(
            'noscript',
            [],
            ( new \OOUI\MessageWidget( [
                'type' => 'error',
                'label' => wfMessage( 'interactivenap-javascript-required' )->inContentLanguage()
            ] ) )->toString() . Html::rawElement(
                'style',
                [
                    'type' => 'text/css'
                ],
                '.ext-interactivenaps-container{display:none}'
            )
        ) ) );

        return $containerMain->toString();
    }

    public function getLeafletContainerHtml(): string {
        return Html::rawElement(
            'div',
            [
                'class' => 'ext-interactivenaps-container-leaflet'
            ],
            Html::rawElement(
                'div',
                [
                    'class' => 'ext-interactivenaps-container-status'
                ],
                ( new \OOUI\ProgressBarWidget( [
                    'progress' => false,
                    'infusable' => true
                ] ) )->toString() . Html::rawElement(
                    'div',
                    [],
                    wfMessage( 'interactivenap-loading-js' )->inContentLanguage()
                )
            )
        );
    }
}
