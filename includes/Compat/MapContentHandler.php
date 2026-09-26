<?php
namespace MediaWiki\Extension\InteractiveNaps\Compat;

use MediaWiki\Content\Content;
use MediaWiki\Content\JsonContentHandler;
use MediaWiki\Content\Renderer\ContentParseParams;
use MediaWiki\Content\ValidationParams;
use MediaWiki\Extension\InteractiveNaps\ExtensionConfig;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;

class MapContentHandler extends JsonContentHandler
{
	public function __construct($modelId = CONTENT_MODEL_INTERACTIVENAPS_FANDOM_COMPAT)
	{
		parent::__construct($modelId);
		// fandom dumps declare text/plain
		$this->mSupportedFormats[] = CONTENT_FORMAT_TEXT;
	}

	protected function getContentClass()
	{
		return MapContent::class;
	}

	public function getActionOverrides()
	{
		return [
			"mapedit" => MapEditAction::class,
		];
	}

	public function makeEmptyContent()
	{
		$data = (object) [
			"mapImage" => "example.jpg",
			"pageCategories" => [],
			"defaultSort" => "",
			"coordinateOrder" => "xy",
			"mapBounds" => [[0, 0], [100, 100]],
			"origin" => "bottom-left",
			"useMarkerClustering" => true,
			"categories" => [
				(object) [
					"id" => "1",
					"listId" => 1,
					"name" => "Example1",
					"color" => "#FA005A",
					"symbol" => "",
					"symbolColor" => "",
				],
				(object) [
					"id" => "2",
					"listId" => 2,
					"name" => "Example2",
					"color" => "#FFC500",
					"symbol" => "",
					"symbolColor" => "",
				],
			],
			"markers" => [],
			"markerProgress" => false,
		];
		return new MapContent(MapContent::toJSON($data));
	}

	public function canBeUsedOn(Title $title)
	{
		$config = MediaWikiServices::getInstance()->get(
			ExtensionConfig::SERVICE_NAME,
		);
		return $title->getNamespace() === $config->getNamespaceId() &&
			parent::canBeUsedOn($title);
	}

	public function validateSave(
		Content $content,
		ValidationParams $validationParams,
	) {
		return $content->getValidationStatus();
	}

	public function isParserCacheSupported()
	{
		return true;
	}

	protected function fillParserOutput(
		Content $content,
		ContentParseParams $cpoParams,
		ParserOutput &$parserOutput,
	) {
		$renderer = new MapRenderer();
		$renderer->fillParserOutput($content, $cpoParams, $parserOutput);
	}
}
