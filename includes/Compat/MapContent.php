<?php
namespace MediaWiki\Extension\InteractiveNaps\Compat;

use MediaWiki\Extension\InteractiveNaps\Content\InteractiveNapContent;
use MediaWiki\Extension\InteractiveNaps\Data\InteractiveNapSpec;
use MediaWiki\Extension\InteractiveNaps\Rendering\EmbedRenderer;
use MediaWiki\Extension\InteractiveNaps\Rendering\Utils\InteractiveNapFileUtils;
use MediaWiki\Json\FormatJson;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Status\Status;
use MediaWiki\Title\Title;
use stdClass;

class MapContent extends InteractiveNapContent
{
	private ?Status $validationStatus = null;
	private ?InteractiveNapSpec $model = null;

	public function __construct(
		$text,
		$modelId = CONTENT_MODEL_INTERACTIVENAPS_FANDOM_COMPAT,
	) {
		parent::__construct($text, $modelId);
	}

	public function getMapData(): stdClass
	{
		return $this->getData()->getValue();
	}

	public function getValidationStatus(): Status
	{
		return $this->validationStatus ??= new MapValidator()->validate($this);
	}

	public function asModel(): InteractiveNapSpec
	{
		if ($this->model === null) {
			$converter = MediaWikiServices::getInstance()->getService(
				MapConverter::SERVICE_NAME,
			);
			$data = $converter->convert($this->getMapData());
			self::removeMissingOptionalFiles($data);
			$this->model = new InteractiveNapSpec($data);
		}
		return $this->model;
	}

	public function getEmbedRenderer(
		Title $title,
		Parser $parser,
		ParserOutput $parserOutput,
		array $options = [],
	): EmbedRenderer {
		$options["isINaps"] = true;
		return new EmbedRenderer(
			$title,
			$this->asModel(),
			$parser,
			$parserOutput,
			$options,
		);
	}

	private static function removeMissingOptionalFiles(stdClass $data): void
	{
		foreach ($data->groups as $group) {
			$file = isset($group->icon)
				? InteractiveNapFileUtils::getFile($group->icon)
				: null;
			if (isset($group->icon) && (!$file || !$file->exists())) {
				unset($group->icon);
				$group->pinColor = $group->_inapsPinColor;
			}
			unset($group->_inapsPinColor);
		}
		foreach ($data->markers as $markers) {
			foreach ($markers as $marker) {
				foreach (["icon", "image"] as $property) {
					$file = isset($marker->$property)
						? InteractiveNapFileUtils::getFile($marker->$property)
						: null;
					if (
						isset($marker->$property) &&
						(!$file || !$file->exists())
					) {
						unset($marker->$property);
					}
				}
			}
		}
	}

	public static function toJSON(stdClass $raw): string
	{
		$ordered = self::orderObject($raw, [
			"mapImage",
			"pageCategories",
			"defaultSort",
			"description",
			"coordinateOrder",
			"mapBounds",
			"origin",
			"useMarkerClustering",
			"categories",
			"markers",
			"markerProgress",
		]);

		if (isset($ordered->categories)) {
			$ordered->categories = array_map(
				static fn(stdClass $category) => self::orderObject($category, [
					"id",
					"listId",
					"name",
					"color",
					"symbol",
					"symbolColor",
					"icon",
				]),
				$ordered->categories,
			);
		}
		if (isset($ordered->markers)) {
			$ordered->markers = array_map(static function (stdClass $marker) {
				$marker = self::orderObject($marker, [
					"categoryId",
					"position",
					"popup",
					"icon",
					"id",
				]);
				if (isset($marker->popup)) {
					$marker->popup = self::orderObject($marker->popup, [
						"title",
						"description",
						"link",
						"image",
					]);
					if (isset($marker->popup->link)) {
						$marker->popup->link = self::orderObject(
							$marker->popup->link,
							["url", "label"],
						);
					}
				}
				return $marker;
			}, $ordered->markers);
		}

		return str_replace(
			"\\/",
			"/",
			FormatJson::encode($ordered, "\t", FormatJson::ALL_OK),
		);
	}

	private static function orderObject(stdClass $raw, array $keys): stdClass
	{
		$ordered = new stdClass();
		foreach ($keys as $key) {
			if (property_exists($raw, $key)) {
				$ordered->$key = $raw->$key;
			}
		}
		foreach (get_object_vars($raw) as $key => $value) {
			if (!property_exists($ordered, $key)) {
				$ordered->$key = $value;
			}
		}
		return $ordered;
	}

	public function beautifyJSON()
	{
		return self::toJSON($this->getMapData());
	}
}
