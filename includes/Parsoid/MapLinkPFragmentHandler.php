<?php
namespace MediaWiki\Extension\InteractiveNaps\Parsoid;

use MediaWiki\Extension\InteractiveNaps\ParserFunctions\MapLinkFunction;
use Wikimedia\Parsoid\Ext\Arguments;
use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;
use Wikimedia\Parsoid\Ext\PFragmentHandler;
use Wikimedia\Parsoid\Fragments\HtmlPFragment;

final class MapLinkPFragmentHandler extends PFragmentHandler {
    public function sourceToFragment(
        ParsoidExtensionAPI $extApi,
        Arguments $arguments,
        bool $tagSyntax
    ) {
        $result = MapLinkFunction::runWithStrings(
            LegacyBridge::expandArgs( $extApi, $arguments->getOrderedArgs( $extApi, false ) )
        );

        return HtmlPFragment::newFromHtmlString( $result[0], null );
    }
}
