<?php
namespace MediaWiki\Extension\InteractiveNaps\ParserFunctions;

use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\PPFrame;
use MediaWiki\Title\Title;

final class MapLinkFunction {
    private const DEFAULT_PARAMS = [
        'marker' => null
    ];

    /**
     * Renders a link to a page with a map.
     *
     * {{#MapLink:Location maps#Arbury-0|marker=100}}
     *
     * @param Parser $parser
     * @param PPFrame $frame
     * @param PPNode[] $args
     * @return string
     */
    public static function run( Parser $parser, PPFrame $frame, array $args ): array {
        $expandedArgs = CommonUtilities::getArguments( $frame, $args, self::DEFAULT_PARAMS );

        return self::runWithParams( $expandedArgs );
    }

    public static function runWithStrings( array $args ): array {
        $expandedArgs = CommonUtilities::getArgumentsFromStrings( $args, self::DEFAULT_PARAMS );

        return self::runWithParams( $expandedArgs );
    }

    public static function runWithParams( array $expandedArgs ): array {
        $linkRenderer = MediaWikiServices::getInstance()->getLinkRenderer();

        $target = Title::newFromText( $expandedArgs[0] );

        return [
            $linkRenderer->makeLink(
                $target,
                $expandedArgs[1] ?? null,
                [],
                [
                    'marker' => $expandedArgs['marker']
                ]
            ),
            'noparse' => true,
            'isHTML' => true
        ];
    }
}
