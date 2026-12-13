<?php
namespace MediaWiki\Extension\InteractiveNaps\Parsoid;

use MediaWiki\Extension\InteractiveNaps\Compat\InteractiveMapTag;
use Wikimedia\Parsoid\Ext\ExtensionTagHandler;
use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;

final class InteractiveMapTagHandler extends ExtensionTagHandler {
    public function sourceToDom(
        ParsoidExtensionAPI $extApi, string $content, array $args
    ) {
        $parser = LegacyBridge::newParser( $extApi );
        $frame = $parser->getPreprocessor()->newFrame();
        $html = InteractiveMapTag::render(
            $content,
            $extApi->extArgsToArray( $args ),
            $parser,
            $frame
        );
        LegacyBridge::collect( $parser, $extApi );
        $extApi->addTrackingCategory( 'interactivenap-category-pages-including-maps' );
        LegacyBridge::addEmbedModules( $extApi );

        return $extApi->htmlToDom( $html );
    }
}
