<?php
namespace MediaWiki\Extension\InteractiveNaps;

class Constants {
    public const PREFERENCE_ENABLE_VE__FUTURE = 'interactivenaps-enable-visual-editor';
    public const PREFERENCE_ENABLE_VE = 'interactivenaps-opt-in-visual-editor-beta';
    public const PREFERENCE_LOAD_MAP_BY_DEFAULT = 'interactivenaps-load-map';
    public const PAGEPROP_DISABLE_VE = 'ext.interactivenaps.isIneligibleForVE';
    public const PAGEPROP_IS_MIXIN = 'ext.interactivenaps.isMapMixin';
    // TODO: Documentation should be made independent
    public const DOCUMENTATION_LINK = 'https://support.wiki.gg/wiki/DataMaps/Data_format';
    public const ISSUE_TRACKER_LINK = 'https://github.com/wiki-gg-oss/mediawiki-extensions-DataMaps/issues';
}
