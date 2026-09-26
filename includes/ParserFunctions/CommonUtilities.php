<?php
namespace MediaWiki\Extension\InteractiveNaps\ParserFunctions;

use MediaWiki\Parser\PPFrame;

final class CommonUtilities {
    /**
     * Wraps a parsed interface message as an HTML error.
     *
     * @param string $message
     * @param mixed ...$params
     * @return array
     */
    public static function wrapError( string $message, ...$params ): array {
        return [
            '<strong class="error">' . wfMessage( $message )->inContentLanguage()->params( $params )->parse() . '</strong>',
            'noparse' => true,
            'isHTML' => true,
            'error' => true,
        ];
    }

    /**
     * Expands all argument nodes and parses named parameters.
     *
     * @param PPFrame $frame
     * @param PPNode[] $argNodes
     * @param ?array $defaults
     * @return array
     */
    public static function getArguments( PPFrame $frame, array $argNodes, ?array $defaults = null ) {
        $expanded = $defaults ?? [];

        foreach ( $argNodes as $argNode ) {
            $arg = $frame->expand( $argNode );

            $pair = explode( '=', $arg, 2 );
            if ( count( $pair ) === 2 ) {
                $pair = array_map( 'trim', $pair );
                $expanded[$pair[0]] = $pair[1];
            } else {
                $expanded[] = $arg;
            }
        }

        return $expanded;
    }
}
