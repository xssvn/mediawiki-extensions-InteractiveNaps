<?php
namespace MediaWiki\Extension\InteractiveNaps;

// phpcs:disable Generic.NamingConventions.UpperCaseConstantName.ClassConstantNotUpperCase

/**
 * A class containing constants representing the names of InteractiveNaps' configuration variables. These constants can be used
 * with ServiceOptions or via ExtensionConfig to protect against typos.
 *
 * @since 0.16.7
 */
class ConfigNames {
    /**
     * Name constant. For use in ExtensionConfig.
     */
    public const NamespaceId = 'InteractiveNapsNamespaceId';

    /**
     * Name constant. For use in ExtensionConfig.
     */
    public const ApiCacheSettings = 'InteractiveNapsApiCaching';

    /**
     * Name constant. For use in ExtensionConfig.
     */
    public const ReportTimingInfo = 'InteractiveNapsReportTimingInfo';

    /**
     * Name constant. For use in ExtensionConfig.
     */
    public const DefaultApiMarkerBatchSize = 'InteractiveNapsDefaultApiMarkerBatch';

    /**
     * Name constant. For use in ExtensionConfig.
     */
    public const MaxApiMarkerBatchSize = 'InteractiveNapsMaxApiMarkerBatch';

    /**
     * Name constant. For use in ExtensionConfig.
     */
    public const ParserExpansionLimit = 'InteractiveNapsMarkerParserExpansionLimit';

    /**
     * Name constant. For use in ExtensionConfig.
     *
     * TODO: in v0.17, rename to InteractiveNapsParserCacheInProcess
     */
    public const UseInProcessParserCache = 'InteractiveNapsUseInProcessParserCache';

    /**
     * Name constant. For use in ExtensionConfig.
     *
     * TODO: in v0.17, rename to InteractiveNapsLinksUpdateBudget
     */
    public const LinksUpdateBudget = 'InteractiveNapsFullLinksUpdateBudget';

    /**
     * Name constant. For use in ExtensionConfig.
     */
    public const EnableTransclusionAlias = 'InteractiveNapsEnableTransclusionAlias';

    /**
     * Name constant. For use in ExtensionConfig.
     */
    public const EnableMapLazyLoading = 'InteractiveNapsEnableMapLazyLoading';

    /**
     * Name constant. For use in ExtensionConfig.
     */
    public const EnableLoadMapButton = 'InteractiveNapsEnableLoadMapButton';

    /**
     * Name constant. For use in ExtensionConfig.
     */
    public const UseCodeEditor = 'InteractiveNapsUseCodeEditor';

    /**
     * Name constant. For use in ExtensionConfig.
     */
    public const UseCodeMirror = 'InteractiveNapsUseCodeMirror';
}
