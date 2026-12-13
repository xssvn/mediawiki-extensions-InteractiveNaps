<?php
namespace MediaWiki\Extension\InteractiveNaps\Hooks;

use MediaWiki\Extension\InteractiveNaps\ExtensionConfig;
use MediaWiki\Revision\Hook\ContentHandlerDefaultModelForHook;
use MediaWiki\Title\Title;

// @phpcs:disable MediaWiki.NamingConventions.LowerCamelFunctionsName.FunctionName

final class ContentModelHooks implements
    ContentHandlerDefaultModelForHook
{
    public function __construct(
        private readonly ExtensionConfig $config
    ) {
    }

    public static function onRegistration(): bool {
        define( 'CONTENT_MODEL_INTERACTIVENAPS', 'interactivemap' );

        return true;
    }

    private static function isDocPage( Title $title ) {
        $docPage = wfMessage( 'interactivenap-doc-page-suffix' )->inContentLanguage();
        return !$docPage->isDisabled() && str_ends_with( $title->getPrefixedText(), $docPage->plain() );
    }

    /**
     * Promotes the Fandom map content model as default for pages in the Map namespace.
     *
     * @param Title $title
     * @param string &$model
     * @return void
     */
    public function onContentHandlerDefaultModelFor( $title, &$model ) {
        if ( $title->getNamespace() !== $this->config->getNamespaceId() ) {
            return;
        }
        $model = self::isDocPage( $title )
            ? CONTENT_MODEL_WIKITEXT
            : CONTENT_MODEL_INTERACTIVENAPS;
    }

    /**
     * Informs Extension:CodeEditor that map pages should use JSON highlighting.
     *
     * @param Title $title
     * @param string &$languageCode
     * @return bool
     */
    public function onCodeEditorGetPageLanguage( Title $title, &$languageCode ) {
        if ( $this->config->shouldUseCodeEditor()
            && $title->getContentModel() === CONTENT_MODEL_INTERACTIVENAPS ) {
            $languageCode = 'json';
            return false;
        }

        return true;
    }

    /**
     * Informs Extension:CodeMirror that map pages should use JSON highlighting.
     */
    public function onCodeMirrorGetMode( Title $title, ?string &$mode, string $model ): bool {
        if ( $this->config->shouldUseCodeMirror() && $model === CONTENT_MODEL_INTERACTIVENAPS ) {
            $mode = 'json';
            return false;
        }

        return true;
    }
}
