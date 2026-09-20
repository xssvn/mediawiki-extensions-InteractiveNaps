<?php
namespace MediaWiki\Extension\InteractiveNaps;

use MediaWiki\Config\Config;
use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\InteractiveNaps\Content\SchemaRevision;
use MediaWiki\Extension\InteractiveNaps\Rendering\MarkerProcessor;
use MediaWiki\MainConfigNames;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Title\Title;
use MediaWiki\User\User;

// @phpcs:disable MediaWiki.NamingConventions.LowerCamelFunctionsName.FunctionName

final class HookHandler implements
    \MediaWiki\Hook\ParserFirstCallInitHook,
    \MediaWiki\Preferences\Hook\GetPreferencesHook,
    \MediaWiki\User\Hook\UserGetDefaultOptionsHook,
    \MediaWiki\Hook\SkinTemplateNavigation__UniversalHook,
    \MediaWiki\ChangeTags\Hook\ChangeTagsListActiveHook,
    \MediaWiki\ChangeTags\Hook\ListDefinedTagsHook,
    \MediaWiki\Hook\RecentChange_saveHook,
    \MediaWiki\Storage\Hook\RevisionDataUpdatesHook
{
    public function __construct(
        private readonly ExtensionConfig $config
    ) {
    }

    /**
     * Registers parser functions when a parser is initialised.
     *
     * @param Parser $parser
     * @return void
     */
    public function onParserFirstCallInit( $parser ) {
        $parser->setFunctionHook(
            'displayinteractivenap', [ ParserFunctions\EmbedMapFunction::class, 'run' ],
            Parser::SFH_NO_HASH | Parser::SFH_OBJECT_ARGS
        );
        if ( $this->config->isTransclusionAliasEnabled() ) {
            $parser->setFunctionHook(
                'displayinteractivenap_short', [ ParserFunctions\EmbedMapFunction::class, 'run' ],
                Parser::SFH_NO_HASH | Parser::SFH_OBJECT_ARGS
            );
        }
        $parser->setFunctionHook(
            'interactivenaplink', [ ParserFunctions\MapLinkFunction::class, 'run' ],
            Parser::SFH_OBJECT_ARGS
        );
        if ( $this->config->isInteractiveNapsEnabled() ) {
            $parser->setHook( 'interactive-map', [
                Compat\InteractiveMapTag::class,
                'render'
            ] );
        }
    }

    /**
     * Defines our tags.
     *
     * @param string[] &$tags
     * @return void
     */
    public function onListDefinedTags( &$tags ) {
        $tags[] = 'interactivenaps-visualeditor';
    }

    /**
     * Registers our currently used tags.
     *
     * @param string[] &$tags
     * @return void
     */
    public function onChangeTagsListActive( &$tags ) {
        $tags[] = 'interactivenaps-visualeditor';
    }

    /**
     * Adds the "edited with visual map editor" tag to edits done over API [likely] by our visual editor.
     *
     * @param RecentChange $rc The new RC entry.
     * @return void
     */
    public function onRecentChange_save( $rc ) {
        $request = RequestContext::getMain()->getRequest();
        if ( $request->getBool( 'isinteractivenapsve' ) ) {
            $rc->addTags( 'interactivenaps-visualeditor' );
        }
    }

    /**
     * Returns available user preferences related to the visual editor.
     *
     * @param User $user
     * @param array &$preferences
     * @return void
     */
    public function onGetPreferences( $user, &$preferences ) {
        if ( $this->config->isVisualEditorEnabled() ) {
            $preferences[Constants::PREFERENCE_ENABLE_VE__FUTURE] = [
                'type' => 'toggle',
                'label-message' => 'interactivenap-userpref-enable-ve',
                'section' => 'editing/editor'
            ];
            $preferences[Constants::PREFERENCE_ENABLE_VE] = [
                'type' => 'toggle',
                'label-message' => 'interactivenap-userpref-enable-ve-beta',
                'section' => 'editing/editor'
            ];
        }
        $preferences[Constants::PREFERENCE_LOAD_MAP_BY_DEFAULT] = [
            'type' => $this->config->isLoadMapButtonEnabled()
                ? 'select'
                : 'hidden',
            'label-message' => 'interactivenap-userpref-load-map',
            'options-messages' => [
                'interactivenap-userpref-load-map-always' => 'always',
                'interactivenap-userpref-load-map-auto' => 'auto',
                'interactivenap-userpref-load-map-never' => 'never'
            ],
            // The following message is generated upstrem:
            // * prefs-interactivenaps
            'section' => 'rendering/interactivenaps',
        ];
    }

    public function onUserGetDefaultOptions( &$defaultOptions ) {
        $defaultOptions[Constants::PREFERENCE_LOAD_MAP_BY_DEFAULT] = $this->config->isLoadMapButtonEnabled()
            ? 'auto'
            : 'always';
    }

    /**
     * @internal
     */
    public static function canUseVE( ?User $user, Title $title ): bool {
        $prefsLookup = MediaWikiServices::getInstance()->getUserOptionsLookup();
        $pageProps = MediaWikiServices::getInstance()->getPageProps();
        $config = MediaWikiServices::getInstance()->get( ExtensionConfig::SERVICE_NAME );

        if (
            $title->getNamespace() !== $config->getNamespaceId()
            || !$title->exists()
            || ( $user !== null && !$prefsLookup->getBoolOption( $user, Constants::PREFERENCE_ENABLE_VE ) )
            || count( $pageProps->getProperties( $title, Constants::PAGEPROP_DISABLE_VE ) ) > 0
        ) {
            return false;
        }

        if ( $config->isVisualEditorEnabled() && $title->hasContentModel( CONTENT_MODEL_INTERACTIVENAPS ) ) {
            return true;
        }

        return $config->isInteractiveNapsEnabled()
            && $title->hasContentModel( CONTENT_MODEL_INTERACTIVENAPS_FANDOM_COMPAT );
    }

    private function canCreateMapWithGui( Title $title ): bool {
        $isNative = $this->config->isCreateMapEnabled()
            && $title->hasContentModel( CONTENT_MODEL_INTERACTIVENAPS );
        $isInteractiveNaps = $this->config->isInteractiveNapsEnabled()
            && $title->hasContentModel( CONTENT_MODEL_INTERACTIVENAPS_FANDOM_COMPAT );

        return ( $isNative || $isInteractiveNaps )
            && $title->getNamespace() === $this->config->getNamespaceId()
            && !$title->exists();
    }

    /**
     * Configures article navigation links for maps:
     *
     * - Non-existent maps that can be created: "Create Map" wizard lazy-loader is scheduled;
     * - Existing maps that can be edited: the "Edit" link is hijacked to use the visual editor.
     *
     * @param SkinTemplate $skinTemplate
     * @param array &$links
     * @return void
     */
    public function onSkinTemplateNavigation__Universal( $skinTemplate, &$links ): void {
        if ( !isset( $links['views']['edit'] ) ) {
            return;
        }

        $title = $skinTemplate->getRelevantTitle();

        // If this page does not exist yet and we can use the visual map creation workflow, offer it.
        //
        // Otherwise if the page exists, the instance has visual editor enabled, and the user is opted into it, inject
        // the visual=1 query parameter into the "Edit" link, and add an "Edit source" link right after it.
        if ( self::canCreateMapWithGui( $title ) ) {
            $skinTemplate->getOutput()->addModules( [
                'ext.interactivenaps.createMapLazy'
            ] );
        } elseif ( self::canUseVE( $skinTemplate->getAuthority()->getUser(), $title ) ) {
            $editAction = $title->hasContentModel( CONTENT_MODEL_INTERACTIVENAPS_FANDOM_COMPAT )
                ? 'mapedit'
                : 'editmap';
            $links['views']['edit']['href'] = $title->getLocalURL( [ 'action' => $editAction ] + $skinTemplate->editUrlOptions() );
            $links['views'] = array_slice( $links['views'], 0, 2, true ) + [
                'editsource' => [
                    'text' => wfMessage( 'interactivenap-ve-edit-source-action' )->text(),
                    'href' => $title->getLocalURL( $skinTemplate->editUrlOptions() )
                ]
            ] + array_slice( $links['views'], 2, null, true );
        }
    }

    /**
     * On maps, expands ParserOutput's metadata to include markers, as a way of deferring parsing those markers. This
     * is expensive as many parse calls will be invoked.
     *
     * @param Title $title
     * @param RenderedRevision $renderedRevision
     * @param DeferrableUpdate[] &$updates
     * @return void
     */
    public function onRevisionDataUpdates( $title, $renderedRevision, &$updates ) {
        if ( $this->config->shouldLinksUpdatesUseMarkers()
            && $title->getNamespace() === $this->config->getNamespaceId()
            && $title->hasContentModel( CONTENT_MODEL_INTERACTIVENAPS ) ) {
            foreach ( $updates as &$updater ) {
                if ( $updater instanceof \MediaWiki\Deferred\LinksUpdate\LinksUpdate ) {
                    $parserOutput = $updater->getParserOutput();
                    $revision = $renderedRevision->getRevision();
                    $content = $revision->getContent( SlotRecord::MAIN, RevisionRecord::FOR_PUBLIC, null );
                    // Cast content to a data model
                    $interactiveNap = $content->asModel();
                    // Prepare a parser
                    $parser = MediaWikiServices::getInstance()->getParser();
                    $parserOptions = \ParserOptions::newFromAnon();
                    $parser->setOptions( $parserOptions );
                    $parser->parse( '', $title, $parserOptions, false, true );
                    // Creating a marker model backed by an empty object, as it will later get reassigned to actual data to avoid
                    // creating thousands of small, very short-lived (only one at a time) objects
                    $marker = new Data\MarkerSpec( new \stdclass() );
                    // The budget controls remaining time we may spend on parsing wikitext in the markers
                    $budget = $this->config->getLinksUpdateBudget();

                    $interactiveNap->iterateRawMarkerMap( static function ( string $_, array $rawCollection )
                        use ( &$parser, &$title, &$parserOptions, &$marker, &$budget, &$startTime ) {
                        // Parse labels and descriptions of each marker, and drop the text. We only care about the metadata here.
                        foreach ( $rawCollection as &$rawMarker ) {
                            $startTime = microtime( true );
                            $marker->reassignTo( $rawMarker );
                            if ( $marker->getLabel() !== null
                                && MarkerProcessor::shouldParseString( $marker, $marker->getLabel() ) ) {
                                $parser->parse( $marker->getLabel(), $title, $parserOptions, false, false );
                            }
                            if ( $marker->getDescription() !== null
                                && MarkerProcessor::shouldParseString( $marker, $marker->getDescription() ) ) {
                                $parser->parse( $marker->getDescription(), $title, $parserOptions, false, false );
                            }
                            $parser->getOutput()->setText( '' );

                            // Subtract the budget and stop iteration
                            $budget -= microtime( true ) - $startTime;
                            if ( $budget <= 0 ) {
                                return false;
                            }
                        }
                    } );

                    // Merge the metadata gathered after parsing all the markers
                    $parserOutput->mergeTrackingMetaDataFrom( $parser->getOutput() );
                    break;
                }
            }
        }
    }

    public static function getJsConfig( \MediaWiki\ResourceLoader\Context $context, Config $config ): array {
        $extConfig = MediaWikiServices::getInstance()->get( ExtensionConfig::SERVICE_NAME );
        return [
            'IsBleedingEdge' => $extConfig->hasExperimentalFeatures(),
            'IsVisualEditorEnabled' => $extConfig->isVisualEditorEnabled(),
            'IsMapLazyLoadingEnabled' => $extConfig->isMapLazyLoadingEnabled(),
            'TabberNeueModule' => 'ext.tabberNeue',
            // TODO: not the brightest way
            'CanAnonsEdit' => array_key_exists( 'edit', $config->get( MainConfigNames::GroupPermissions )[ '*' ] )
        ];
    }

    public static function getCreateMapConfig( \MediaWiki\ResourceLoader\Context $context, Config $config ): array {
        return [
            'PREFERRED_SCHEMA_VERSION' => SchemaRevision::RECOMMENDED_REVISION
        ];
    }
}
