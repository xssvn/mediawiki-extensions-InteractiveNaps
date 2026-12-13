<?php
namespace MediaWiki\Extension\InteractiveNaps\ParserFunctions;

use MediaWiki\Extension\InteractiveNaps\ExtensionConfig;
use MediaWiki\Extension\InteractiveNaps\Rendering\EmbedRenderOptions;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\PPFrame;
use MediaWiki\Title\Title;

final class EmbedMapFunction {
    private const DEFAULT_PARAMS = [
        'filter' => null,
        'max-width' => null,
        'class' => null,
        'layout' => 'full',
        'marker' => null,
        'over-marker' => null,
        'open-marker' => null,
    ];

    /**
     * Embeds a map.
     *
     * {{InteractiveNap:Arbury Interactive Map}}
     * {{Map:Arbury Interactive Map|filter=activities|max-width=300}}
     *
     * @param Parser $parser
     * @param PPFrame $frame
     * @param PPNode[] $args
     * @return string
     */
    public static function run( Parser $parser, PPFrame $frame, array $args ): array {
        $params = CommonUtilities::getArguments( $frame, $args, self::DEFAULT_PARAMS );

        return self::runWithParams( $parser, $params );
    }

    public static function runWithStrings( Parser $parser, array $args ): array {
        $params = CommonUtilities::getArgumentsFromStrings( $args, self::DEFAULT_PARAMS );

        return self::runWithParams( $parser, $params );
    }

    public static function runWithParams( Parser $parser, array $params ): array {
        $config = MediaWikiServices::getInstance()->get( ExtensionConfig::SERVICE_NAME );

        $title = Title::makeTitleSafe( $config->getNamespaceId(), $params[0] );
        if ( !$title ) {
            return CommonUtilities::wrapError( 'interactivenap-error-pf-invalid-title' );
        }

        // Retrieve and validate options
        $options = self::getRenderOptions( $params );
        if ( is_string( $options ) ) {
            return CommonUtilities::wrapError( $options );
        }

        return MapEmbedder::render( $parser, $title, $options );
    }

    /**
     * Extracts and validates options given to this parser function into an EmbedRenderOptions object.
     *
     * @param array $params
     * @return EmbedRenderOptions|string
     */
    private static function getRenderOptions( array $params ) {
        $result = new EmbedRenderOptions();

        if ( $params['filter'] ) {
            $result->displayGroups = explode( ',', $params['filter'] );
        }

        if ( $params['max-width'] ) {
            $result->maxWidthPx = intval( $params['max-width'] );
            if ( $result->maxWidthPx <= 0 ) {
                return 'interactivenap-error-pf-max-width-invalid';
            }
        }

        if ( $params['class'] ) {
            $result->classes = explode( ' ', $params['class'] );
        }

        if ( $params['layout'] === 'mini' ) {
            $result->miniStyle = true;
        }

        if ( $params['marker'] ) {
            $params['open-marker'] = $params['marker'];
        }

        if ( $params['open-marker'] ) {
            $result->markerIdToOpen = $params['open-marker'];
        }

        if ( $params['over-marker'] ) {
            $result->markerIdToCentreOn = $params['over-marker'];
        }

        return $result;
    }
}
