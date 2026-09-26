<?php
namespace MediaWiki\Extension\InteractiveNaps\Hooks;

use MediaWiki\Extension\InteractiveNaps\ExtensionConfig;
use MediaWiki\Extension\InteractiveNaps\Compat\MapContentHandler;
use MediaWiki\Title\Title;

// @phpcs:disable MediaWiki.NamingConventions.LowerCamelFunctionsName.FunctionName

final class ContentModelHooks implements
    \MediaWiki\Revision\Hook\ContentHandlerDefaultModelForHook
{
    public function __construct(
        private readonly ExtensionConfig $config
    ) {
    }

    public static function onRegistration(): bool {
        define( 'CONTENT_MODEL_INTERACTIVENAPS', 'datamap' );
        define( 'CONTENT_MODEL_INTERACTIVENAPS_FANDOM_COMPAT', 'interactivemap' );

        global $wgContentHandlers, $wgInteractiveNapsEnableInteractiveNaps;
        if ( $wgInteractiveNapsEnableInteractiveNaps ) {
            $wgContentHandlers[CONTENT_MODEL_INTERACTIVENAPS_FANDOM_COMPAT] = MapContentHandler::class;
        }

        return true;
    }

    private static function isDocPage( Title $title ) {
        $docPage = wfMessage( 'interactivenap-doc-page-suffix' )->inContentLanguage();
        return !$docPage->isDisabled() && str_ends_with( $title->getPrefixedText(), $docPage->plain() );
    }

    /**
     * Promotes map content model as default for pages in the Map namespace, optionally checking if the title prefix is
     * satisfied.
     *
     * @param Title $title
     * @param string &$model
     * @return void
     */
    public function onContentHandlerDefaultModelFor( $title, &$model ) {
        if ( $title->getNamespace() !== $this->config->getNamespaceId() || self::isDocPage( $title ) ) {
            return;
        }

        $prefix = wfMessage( 'interactivenap-standard-title-prefix' )->inContentLanguage()->plain();
        $matchesPrefix = $prefix !== '-' && str_starts_with( $title->getText(), $prefix );

        if ( $this->config->isInteractiveNapsEnabled() ) {
            // an empty prefix matches every title
            $model = ( $prefix !== '' && $matchesPrefix )
                ? CONTENT_MODEL_INTERACTIVENAPS
                : CONTENT_MODEL_INTERACTIVENAPS_FANDOM_COMPAT;
        } elseif ( $matchesPrefix ) {
            $model = CONTENT_MODEL_INTERACTIVENAPS;
        }
    }

    /**
     * Informs Extension:CodeEditor that map pages should use JSON highlighting.
     *
     * @param Title $title
     * @param string &$languageCode
     * @return bool
     */
    public function onCodeEditorGetPageLanguage( Title $title, &$languageCode ) {
        if ( $this->config->shouldUseCodeEditor() && in_array(
            $title->getContentModel(),
            [ CONTENT_MODEL_INTERACTIVENAPS, CONTENT_MODEL_INTERACTIVENAPS_FANDOM_COMPAT ],
            true
        ) ) {
            $languageCode = 'json';
            return false;
        }

        return true;
    }

    /**
     * Informs Extension:CodeMirror that map pages should use JSON highlighting.
     */
    public function onCodeMirrorGetMode( Title $title, ?string &$mode, string $model ): bool {
        if ( $this->config->shouldUseCodeMirror() && in_array(
            $model,
            [ CONTENT_MODEL_INTERACTIVENAPS, CONTENT_MODEL_INTERACTIVENAPS_FANDOM_COMPAT ],
            true
        ) ) {
            $mode = 'json';
            return false;
        }

        return true;
    }
}
