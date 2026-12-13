<?php
namespace MediaWiki\Extension\InteractiveNaps\Hooks;

use MediaWiki\Extension\InteractiveNaps\API\ApiQueryInteractiveNapEndpoint;
use MediaWiki\Extension\InteractiveNaps\ExtensionConfig;
use MediaWiki\Page\Hook\ArticlePurgeHook;
use MediaWiki\Page\WikiPage;

final class ArticleMapCacheManagingHooks implements
    ArticlePurgeHook
{
    public function __construct(
        private readonly ExtensionConfig $config
    ) {
    }

    /**
     * Purge processed map cache for the latest revision on action=purge.
     *
     * @param WikiPage $wikiPage WikiPage to purge
     * @return bool|void True or no return value to continue or false to abort
     */
    public function onArticlePurge( $wikiPage ) {
        $title = $wikiPage->getTitle();
        if ( $title->getNamespace() !== $this->config->getNamespaceId() ) {
            return;
        }

        $revision = $wikiPage->getRevisionRecord();
        if ( $revision === null || $revision->getId() === null ) {
            return;
        }

        // responses are cached per language
        // deleting one key would miss the rest
        ApiQueryInteractiveNapEndpoint::bumpPurgeGeneration( $title );
    }
}
