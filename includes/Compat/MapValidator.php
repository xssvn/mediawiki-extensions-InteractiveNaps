<?php
namespace MediaWiki\Extension\InteractiveNaps\Compat;

use JsonSchema\Validator;
use MediaWiki\Extension\InteractiveNaps\Rendering\Utils\InteractiveNapFileUtils;
use MediaWiki\Language\RawMessage;
use MediaWiki\MediaWikiServices;
use MediaWiki\Status\Status;
use MediaWiki\Title\Title;
use stdClass;

class MapValidator
{
	private const TOP_LEVEL_KEYS = [
		'$schema',
		"mapImage",
		"mapBounds",
		"origin",
		"coordinateOrder",
		"categories",
		"markers",
		"pageCategories",
		"defaultSort",
		"description",
		"markerProgress",
		"useMarkerClustering",
	];
	private const CATEGORY_KEYS = [
		"id",
		"listId",
		"name",
		"color",
		"symbol",
		"symbolColor",
		"icon",
	];
	private const MARKER_KEYS = [
		"id",
		"categoryId",
		"position",
		"icon",
		"popup",
	];
	private const POPUP_KEYS = ["title", "description", "image", "link"];
	private const LINK_KEYS = ["url", "label"];

	public function validate(MapContent $content): Status
	{
		$status = new Status();
		$dataStatus = $content->getData();
		if (!$dataStatus->isGood()) {
			$status->fatal("interactivenap-error-validate-invalid-json");
			return $status;
		}

		$data = $dataStatus->getValue();
		foreach (self::getSchemaErrors($content->getText(), $data) as $error) {
			$path = $error["property"] ?? ($error["pointer"] ?? "/");
			$message =
				$error["message"] ??
				"does not match the InteractiveNaps schema";
			self::fatal(
				$status,
				"InteractiveNaps validation error at $path: $message",
			);
		}
		if (!$status->isOK()) {
			return $status;
		}

		$this->warnUnknownProperties($status, $data);
		$this->validateMapImage($status, $data->mapImage);
		$this->validateCategoriesAndMarkers($status, $data);
		return $status;
	}

	private static function getSchemaErrors(string $text, mixed $data): array
	{
		static $schema = null;
		$schema ??= file_get_contents(
			__DIR__ . "/../../schemas/interactivemap/v1.json",
		);
		$errors = [];
		$cache = MediaWikiServices::getInstance()->getMainWANObjectCache();
		$cache->getWithSetCallback(
			$cache->makeKey("interactivenaps-schema-valid", sha1($schema . $text)),
			$cache::TTL_WEEK,
			static function () use ($schema, $data, &$errors) {
				$validator = new Validator();
				$validator->validate($data, json_decode($schema));
				$errors = $validator->getErrors();
				return $errors ? false : 1;
			},
		);
		return $errors;
	}

	private function validateMapImage(Status $status, string $name): void
	{
		if (!preg_match('/\.(jpe?g|png|svg)$/i', $name)) {
			self::fatal(
				$status,
				"mapImage must be a JPG, JPEG, PNG, or SVG file.",
			);
			return;
		}
		$file = InteractiveNapFileUtils::getFile($name);
		if (!$file || !$file->exists()) {
			self::fatal($status, "Background file does not exist: $name");
		}
	}

	private function validateCategoriesAndMarkers(
		Status $status,
		stdClass $data,
	): void {
		$categoryIds = [];
		$missingFiles = [];
		foreach ($data->categories ?? [] as $index => $category) {
			$categoryKey = $this->idKey($category->id);
			if (isset($categoryIds[$categoryKey])) {
				self::fatal(
					$status,
					"Duplicate category id at categories/$index/id.",
				);
			}
			$categoryIds[$categoryKey] = true;
			foreach (["color", "symbolColor"] as $property) {
				// fandom stores unset colours as an empty string
				if (
					isset($category->$property) &&
					$category->$property !== "" &&
					CssColor::normalize($category->$property) === null
				) {
					self::fatal(
						$status,
						"Invalid CSS color at categories/$index/$property.",
					);
				}
			}
			if (!empty($category->symbol) && empty($category->symbolColor)) {
				self::fatal(
					$status,
					"categories/$index/symbolColor is required when symbol is set.",
				);
			}
			if (
				!empty($category->icon) &&
				!$this->fileExists($category->icon)
			) {
				$missingFiles[] = $category->icon;
			}
		}

		$markerIds = [];
		foreach ($data->markers ?? [] as $index => $marker) {
			$markerKey = $this->idKey($marker->id);
			if (isset($markerIds[$markerKey])) {
				self::fatal(
					$status,
					"Duplicate marker id at markers/$index/id.",
				);
			}
			$markerIds[$markerKey] = true;
			if (!isset($categoryIds[$this->idKey($marker->categoryId)])) {
				self::fatal(
					$status,
					"Unknown categoryId at markers/$index/categoryId.",
				);
			}
			$this->validatePosition(
				$status,
				$marker->position,
				$data->mapBounds,
				$index,
			);
			$this->validateLink($status, $marker->popup, $index);
			$this->validateMarkerLimits($status, $marker, $index);
			foreach (
				[$marker->icon ?? "", $marker->popup->image ?? ""]
				as $file
			) {
				if ($file !== "" && !$this->fileExists($file)) {
					$missingFiles[] = $file;
				}
			}
		}

		if ($missingFiles) {
			self::warning(
				$status,
				"Referenced optional files do not exist: " .
					implode(", ", array_unique($missingFiles)),
			);
		}

		$description = $data->description ?? "";
		if (mb_strlen($description) > 200) {
			self::fatal(
				$status,
				"Map description is longer than the 200 character limit.",
			);
		}
	}

	private function validateMarkerLimits(
		Status $status,
		stdClass $marker,
		int $index,
	): void {
		if (mb_strlen($marker->popup->title) > 50) {
			self::fatal(
				$status,
				"Marker title is longer than the 50 character limit at markers/$index/popup/title.",
			);
		}
		$markerDescription = $marker->popup->description ?? "";
		if (mb_strlen($markerDescription) > 300) {
			self::fatal(
				$status,
				"Marker description is longer than the 300 character limit at markers/$index/popup/description.",
			);
		}
	}

	// keep in sync with MapConverter::idKey()
	private function idKey( string|int|float $id ): string
	{
		return is_numeric( $id ) ? 'n:' . sprintf( '%.14g', (float)$id ) : 's:' . $id;
	}

	private function validatePosition(
		Status $status,
		array $position,
		array $bounds,
		int $index,
	): void {
		for ($axis = 0; $axis < 2; $axis++) {
			$minimum = min($bounds[0][$axis], $bounds[1][$axis]);
			$maximum = max($bounds[0][$axis], $bounds[1][$axis]);
			if ($position[$axis] < $minimum || $position[$axis] > $maximum) {
				self::fatal(
					$status,
					"Marker position is outside mapBounds at markers/$index/position/$axis.",
				);
			}
		}
	}

	private function validateLink(
		Status $status,
		stdClass $popup,
		int $index,
	): void {
		if (!isset($popup->link)) {
			return;
		}
		$url = trim($popup->link->url ?? "");
		$label = trim($popup->link->label ?? "");
		// fandom accepts links with only a url or only a label
		if (($url === "") !== ($label === "")) {
			self::warning(
				$status,
				"markers/$index/popup/link should set both url and label, or neither.",
			);
		}
		if ($url !== "") {
			$title = Title::newFromText($url);
			if (!$title || $title->isExternal()) {
				self::fatal(
					$status,
					"markers/$index/popup/link/url must be a local page title.",
				);
			}
		}
	}

	private function warnUnknownProperties(Status $status, stdClass $data): void
	{
		$this->warnUnknown($status, $data, self::TOP_LEVEL_KEYS, "");
		foreach ($data->categories ?? [] as $index => $category) {
			$this->warnUnknown(
				$status,
				$category,
				self::CATEGORY_KEYS,
				"/categories/$index",
			);
		}
		foreach ($data->markers ?? [] as $index => $marker) {
			$this->warnUnknown(
				$status,
				$marker,
				self::MARKER_KEYS,
				"/markers/$index",
			);
			$this->warnUnknown(
				$status,
				$marker->popup,
				self::POPUP_KEYS,
				"/markers/$index/popup",
			);
			if (isset($marker->popup->link)) {
				$this->warnUnknown(
					$status,
					$marker->popup->link,
					self::LINK_KEYS,
					"/markers/$index/popup/link",
				);
			}
		}
	}

	private function warnUnknown(
		Status $status,
		stdClass $object,
		array $allowed,
		string $path,
	): void {
		foreach (array_keys(get_object_vars($object)) as $property) {
			if (!in_array($property, $allowed, true)) {
				self::warning(
					$status,
					"Unknown InteractiveNaps property: $path/$property",
				);
			}
		}
	}

	private function fileExists(string $name): bool
	{
		$file = InteractiveNapFileUtils::getFile($name);
		return $file && $file->exists();
	}

	private static function fatal(Status $status, string $message): void
	{
		$status->fatal(new RawMessage(wfEscapeWikiText($message)));
	}

	private static function warning(Status $status, string $message): void
	{
		$status->warning(new RawMessage(wfEscapeWikiText($message)));
	}
}
