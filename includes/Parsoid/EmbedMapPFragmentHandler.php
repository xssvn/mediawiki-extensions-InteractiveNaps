<?php
namespace MediaWiki\Extension\InteractiveNaps\Parsoid;

use MediaWiki\Extension\InteractiveNaps\ParserFunctions\EmbedMapFunction;
use Wikimedia\Parsoid\Ext\Arguments;
use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;
use Wikimedia\Parsoid\Ext\PFragmentHandler;
use Wikimedia\Parsoid\Fragments\HtmlPFragment;

final class EmbedMapPFragmentHandler extends PFragmentHandler {
    public function sourceToFragment(
        ParsoidExtensionAPI $extApi,
        Arguments $arguments,
        bool $tagSyntax
    ) {
        $parser = LegacyBridge::newParser( $extApi );
        $result = EmbedMapFunction::runWithStrings(
            $parser,
            LegacyBridge::expandArgs( $extApi, $arguments->getOrderedArgs( $extApi, false ) )
        );
        LegacyBridge::collect( $parser, $extApi );
        $extApi->addTrackingCategory( 'interactivenap-category-pages-including-maps' );
        if ( !( $result['error'] ?? false ) ) {
            LegacyBridge::addEmbedModules( $extApi );
        }

        return HtmlPFragment::newFromHtmlString( $result[0], null );
    }
}
