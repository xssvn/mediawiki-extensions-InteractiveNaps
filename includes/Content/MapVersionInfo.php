<?php
namespace MediaWiki\Extension\InteractiveNaps\Content;

final class MapVersionInfo {
    public function __construct(
        public readonly string $revision,
        public readonly bool $isFragment
    ) {
    }
}
