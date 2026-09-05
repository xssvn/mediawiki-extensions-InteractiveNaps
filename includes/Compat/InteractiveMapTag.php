<?php
namespace MediaWiki\Extension\InteractiveNaps\Compat;

use MediaWiki\Extension\InteractiveNaps\ExtensionConfig;
use MediaWiki\Extension\InteractiveNaps\ParserFunctions\CommonUtilities;
use MediaWiki\Extension\InteractiveNaps\ParserFunctions\MapEmbedder;
use MediaWiki\Extension\InteractiveNaps\Rendering\EmbedRenderOptions;
use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\PPFrame;
use MediaWiki\Title\Title;

final class InteractiveMapTag
{
	private static int $instance = 0;

	public static function render(
		?string $input,
		array $args,
		Parser $parser,
		PPFrame $frame,
	): string {
		$name = trim($args["name"] ?? "");
		$config = MediaWikiServices::getInstance()->get(
			ExtensionConfig::SERVICE_NAME,
		);
		$title = Title::makeTitleSafe($config->getNamespaceId(), $name);
		if (!$title || $name === "") {
			return CommonUtilities::wrapError(
				"interactivenap-error-pf-invalid-title",
			)[0];
		}

		$width = self::parseWidth($args["width"] ?? null);
		$height = self::parseHeight($args["height"] ?? null);
		if ($width === false || $height === false) {
			return CommonUtilities::wrapError(
				"interactivenap-error-pf-max-width-invalid",
			)[0];
		}

		$options = new EmbedRenderOptions();
		$classes = ["ext-interactivenaps-interactive-map"];
		$alignment = isset($args["left"])
			? "left"
			: (isset($args["right"])
				? "right"
				: null);
		if ($alignment) {
			$classes[] = "ext-interactivenaps-interactive-map-" . $alignment;
			$width ??= "50%";
		} else {
			$width ??= "100%";
		}
		$height ??= "400px";
		if (isset($args["hide-filters"])) {
			$classes[] = "ext-interactivenaps-legend-is-hidden";
		}
		if (self::isSmall($width, $height)) {
			$classes[] = "ext-interactivenaps-small-embed";
			$options->miniStyle = true;
		}

		$options->classes = $classes;
		if (isset($args["marker"]) && trim($args["marker"]) !== "") {
			$options->markerIdToOpen = trim($args["marker"]);
		}
		if (array_key_exists("categories", $args)) {
			$categories = trim($args["categories"]);
			$options->displayGroups =
				$categories === ""
					? []
					: array_values(
						array_filter(
							array_map("trim", explode(";", $categories)),
							static fn(string $category): bool => $category !==
								"",
						),
					);
		}

		$result = MapEmbedder::render($parser, $title, $options, false);
		if (!($result["isHTML"] ?? false)) {
			return $result[0];
		}

		$style = [];
		if ($width) {
			$style[] = "width:" . $width;
		}

		if ($alignment) {
			$style[] = "float:" . $alignment;
		}

		$caption = $args["caption"] ?? $input;
		$id = "ext-interactivenaps-interactive-map-" . ++self::$instance;
		$content = $result[0];
		if ($height) {
			$content =
				Html::rawElement(
					"style",
					[],
					"#$id .ext-interactivenaps-container-leaflet{height:$height;min-height:$height}",
				) . $content;
		}
		$html = Html::rawElement(
			"div",
			[
				"id" => $id,
				"class" => "ext-interactivenaps-interactive-map-frame",
				"style" => implode(";", $style),
			],
			$content .
				($caption !== null && trim($caption) !== ""
					? Html::rawElement(
						"div",
						["class" => "ext-interactivenaps-interactive-map-caption"],
						$parser->recursiveTagParseFully($caption, $frame),
					)
					: ""),
		);

		return $html;
	}

	private static function parseWidth(?string $width)
	{
		if ($width === null || trim($width) === "") {
			return null;
		}
		if (!preg_match('/^(\d+(?:\.\d+)?)(px|%)?$/', trim($width), $matches)) {
			return false;
		}

		$value = (float) $matches[1];
		$unit = $matches[2] ?? "px";
		if (
			($unit === "px" && $value < 250) ||
			($unit === "%" && ($value <= 0 || $value > 100))
		) {
			return false;
		}
		return $matches[1] . $unit;
	}

	private static function parseHeight(?string $height)
	{
		if ($height === null || trim($height) === "") {
			return null;
		}
		if (
			!preg_match('/^(\d+(?:\.\d+)?)(px)?$/', trim($height), $matches) ||
			(float) $matches[1] < 200
		) {
			return false;
		}
		return $matches[1] . "px";
	}

	private static function isSmall(?string $width, ?string $height): bool
	{
		return $width !== null &&
			str_ends_with($width, "px") &&
			(float) $width <= 300 &&
			$height !== null &&
			(float) $height <= 300;
	}
}
