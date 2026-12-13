<?php
namespace MediaWiki\Extension\InteractiveNaps\Parsoid;

use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Title\Title;
use Wikimedia\Parsoid\Core\ContentMetadataCollectorStringSets;
use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;

final class LegacyBridge {
    public static function newParser( ParsoidExtensionAPI $extApi ): Parser {
        $parser = MediaWikiServices::getInstance()->getParserFactory()->create();
        $target = $extApi->getPageConfig()->getLinkTarget();
        $title = Title::makeTitleSafe( $target->getNamespace(), $target->getDBkey() );
        $parser->startExternalParse(
            $title,
            ParserOptions::newFromAnon(),
            Parser::OT_HTML
        );
        return $parser;
    }

    public static function collect( Parser $parser, ParsoidExtensionAPI $extApi ): void {
        $parser->getOutput()->collectMetadata( $extApi->getMetadata() );
    }

    // EmbedRenderer::addModules() writes to the throwaway parser
    // its modules would be lost without this
    public static function addEmbedModules( ParsoidExtensionAPI $extApi ): void {
        $metadata = $extApi->getMetadata();
        $metadata->appendOutputStrings(
            ContentMetadataCollectorStringSets::MODULE,
            [
                'ext.interactivenaps.core',
                'ext.interactivenaps.bootstrap',
                'ext.interactivenaps.site'
            ]
        );
        $metadata->appendOutputStrings(
            ContentMetadataCollectorStringSets::MODULE_STYLE,
            [
                'ext.interactivenaps.core.styles',
                'ext.interactivenaps.site.styles'
            ]
        );
    }

    public static function expandArgs( ParsoidExtensionAPI $extApi, array $args ): array {
        $strings = [];
        foreach ( $args as $arg ) {
            $strings[] = trim( $arg->expand( $extApi )->killMarkers() );
        }
        return $strings;
    }
}
