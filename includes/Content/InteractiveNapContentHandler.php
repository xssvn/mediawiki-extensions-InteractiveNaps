<?php
namespace MediaWiki\Extension\InteractiveNaps\Content;

use MediaWiki\Content\Content;
use MediaWiki\Content\JsonContentHandler;
use MediaWiki\Content\Renderer\ContentParseParams;
use MediaWiki\Content\ValidationParams;
use MediaWiki\Extension\InteractiveNaps\Constants;
use MediaWiki\Extension\InteractiveNaps\ExtensionConfig;
use MediaWiki\Extension\InteractiveNaps\Rendering\EmbedRenderOptions;
use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\Page\PageReference;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;
use stdClass;

class InteractiveNapContentHandler extends JsonContentHandler {
    public function __construct( $modelId = CONTENT_MODEL_INTERACTIVENAPS ) {
        parent::__construct( $modelId );
    }

    protected function getContentClass() {
        return InteractiveNapContent::class;
    }

    public function getActionOverrides() {
        return [
            'editmap' => EditMapAction::class,
        ];
    }

    public function makeEmptyContent() {
        /** @var SchemaProvider $schemaProvider */
        $schemaProvider = MediaWikiServices::getInstance()->getService( SchemaProvider::SERVICE_NAME );

        $raw = new stdClass();
        $raw->{'$schema'} = $schemaProvider->makePublicRecommendedUrl( true );
        return new InteractiveNapContent( InteractiveNapContent::toJSON( $raw ) );
    }

    /**
     * Only allow this content handler to be used in the configured data namespace
     * @inheritDoc
     */
    public function canBeUsedOn( Title $title ) {
        $config = MediaWikiServices::getInstance()->get( ExtensionConfig::SERVICE_NAME );

        if ( $title->getNamespace() !== $config->getNamespaceId() ) {
            return false;
        }

        return parent::canBeUsedOn( $title );
    }

    public function validateSave( Content $content, ValidationParams $validationParams ) {
        '@phan-var InteractiveNapContent $content';
        return $content->getValidationStatus();
    }

    public static function getDocPage( PageReference $page ) {
        $docPage = wfMessage( 'interactivenap-doc-page-suffix' )->inContentLanguage();
        return $docPage->isDisabled() ? null : Title::newFromPageReference( $page )->getSubpage( $docPage->plain() );
    }

    public function isParserCacheSupported() {
        return true;
    }

    protected function fillParserOutput( Content $content, ContentParseParams $cpoParams, ParserOutput &$parserOutput ) {
        /** @var InteractiveNapContent $content */

        $pageRef = $cpoParams->getPage();
        $parserOptions = $cpoParams->getParserOptions();
        $parserOutput = new ParserOutput();
        $generateHtml = $cpoParams->getGenerateHtml();
        $parser = MediaWikiServices::getInstance()->getParser();
        $html = '';

        // Render the prelude box
        if ( $generateHtml ) {
            $html .= Html::noticeBox( wfMessage( 'interactivenap-mapsrcinfo-internal-page' )->inContentLanguage(), [] );
        }

        // Generate the validation info box
        $info = $this->getSourceValidationInfo( $content );
        $isGood = $info['method'] !== 'errorBox';
        if ( $generateHtml ) {
            $boxText = implode( '', array_map( static fn ( $value ) => "<p>$value</p>", $info['messages'] ) );
            // Methods used here:
            // - successBox
            // - warningBox
            // - errorBox
            $html .= Html::{$info['method']}( $boxText );
        }

        if ( !$isGood ) {
            MediaWikiServices::getInstance()->getTrackingCategories()
                ->addTrackingCategory( $parserOutput, 'interactivenap-category-maps-failing-validation', $pageRef );
        }

        // If this is a fragment, record so in the page properties. This branch must also not run if the JSON is not
        // valid.
        if ( $content->getData()->isGood() && $content->isFragment() ) {
            $parserOutput->setPageProperty( Constants::PAGEPROP_IS_MIXIN, '' );
            $parserOutput->setPageProperty( Constants::PAGEPROP_DISABLE_VE, '' );
        }

        // Render documentation. We retain the parser output for later - per GH#145 we'll add the metadata after
        // rendering the map, so primary background is listed before anything else.
        $docOutput = null;
        $docTitle = self::getDocPage( $pageRef );
        $docMsg = $docTitle ? wfMessage(
            $docTitle->exists() ? 'interactivenap-doc-page-show' : 'interactivenap-doc-page-does-not-exist',
            $docTitle->getPrefixedText()
        )->inContentLanguage() : null;
        if ( $docMsg && !$docMsg->isDisabled() ) {
            if ( $parserOptions->getTargetLanguage() === null ) {
                $parserOptions->setTargetLanguage( $docTitle->getPageLanguage() );
            }
            $docOutput = $parser->parse( $docMsg->plain(), $pageRef, $parserOptions, true, true, $cpoParams->getRevId() );
            if ( $generateHtml ) {
                $html .= $docOutput->getContentHolderText();
            }
        }

        if ( $docTitle ) {
            // Mark the doc page as a transclusion, so we get purged when it changes
            $parserOutput->addTemplate( $docTitle, $docTitle->getArticleID(), $docTitle->getLatestRevID() );
        }

        // Render the map if this is not a fragment
        if ( $isGood && !$content->isFragment() ) {
            $title = Title::castFromPageReference( $pageRef );
            $embed = $content->getEmbedRenderer( $title, $parser, $parserOutput, [
                'inlineData' => $parserOptions->getIsPreview(),
            ] );
            $embed->prepareOutput();
            if ( $generateHtml ) {
                $html .= $embed->getHtml( new EmbedRenderOptions() );
            }
        }

        // Add documentation page metadata (GH#145)
        if ( $docOutput ) {
            $parserOutput->mergeHtmlMetaDataFrom( $docOutput );
            $parserOutput->mergeInternalMetaDataFrom( $docOutput );
            $parserOutput->mergeTrackingMetaDataFrom( $docOutput );
        }
        $parserOutput->setContentHolderText( $html );
    }

    /**
     * Packs validation results into a human-readable form.
     *
     * @param InteractiveNapContent $content
     * @return array 'method' (successBox, warningBox, errorBox) and 'messages'
     */
    private function getSourceValidationInfo( InteractiveNapContent $content ): array {
        $validationStatus = $content->getValidationStatus();
        [ $errors, $warnings ] = $validationStatus->splitByErrorType();

        $msgs = [
            '',
        ];

        // Render errors
        if ( $errors->getErrors() ) {
            $msgs[] = $errors->getMessage( false, 'interactivenap-mapsrcinfo-heading-errors' )->parse();
        }

        // Render warnings
        if ( $warnings->getErrors() ) {
            $msgs[] = $warnings->getMessage( false, 'interactivenap-mapsrcinfo-heading-warnings' )->parse();
        }

        // Determine box type
        $method = 'successBox';
        $leadMessage = 'interactivenap-mapsrcinfo-status-ok';
        if ( $errors->getErrors() ) {
            $method = 'errorBox';
            $leadMessage = 'interactivenap-mapsrcinfo-status-errors';
        } elseif ( $warnings->getErrors() ) {
            $method = 'warningBox';
            $leadMessage = 'interactivenap-mapsrcinfo-status-meh';
        }

        // Fill in the lead message
        $msgs[0] = wfMessage( $leadMessage )->inContentLanguage();

        // Add a message inviting to check out the documentation if there were issues
        if ( $method !== 'successBox' ) {
            $msgs[] = wfMessage(
                'interactivenap-mapsrcinfo-docslink',
                Constants::DOCUMENTATION_LINK,
                Constants::ISSUE_TRACKER_LINK
            )->inContentLanguage();
        }

        return [
            'method' => $method,
            'messages' => $msgs,
        ];
    }
}
