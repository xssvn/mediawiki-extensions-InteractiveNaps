<?php
namespace MediaWiki\Extension\DataMaps\ParserFunctions;

use MediaWiki\Extension\DataMaps\Content\DataMapContent;
use MediaWiki\Extension\DataMaps\InteractiveNaps\MapContent;
use MediaWiki\Extension\DataMaps\InteractiveNaps\MapConverter;
use MediaWiki\Extension\DataMaps\Rendering\EmbedRenderOptions;
use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Title\Title;

final class MapEmbedder
{
	private static int $instance = 0;

	public static function render(
		Parser $parser,
		Title $title,
		EmbedRenderOptions $options,
		bool $fandomDefaults = true,
	): array {
		$revision = $parser->fetchCurrentRevisionRecordOfTitle($title);
		$parser
			->getOutput()
			->addTemplate(
				$title,
				$title->getArticleId(),
				$revision?->getId() ?? 0,
			);
		$parser->addTrackingCategory("datamap-category-pages-including-maps");

		if (!$title->exists()) {
			return CommonUtilities::wrapError(
				"datamap-error-pf-page-does-not-exist",
				wfEscapeWikiText($title->getFullText()),
			);
		}

		$content = MediaWikiServices::getInstance()
			->getWikiPageFactory()
			->newFromTitle($title)
			->getContent(RevisionRecord::RAW);
		if (
			!($content instanceof DataMapContent) &&
			!($content instanceof MapContent)
		) {
			return CommonUtilities::wrapError(
				"datamap-error-pf-page-invalid-content-model",
				wfEscapeWikiText($title->getFullText()),
			);
		}

		if (!$content->getValidationStatus()->isOK()) {
			$parser->addTrackingCategory(
				"datamap-category-pages-including-broken-maps",
			);
			return CommonUtilities::wrapError(
				"datamap-error-map-validation-fail",
				wfEscapeWikiText($title->getFullText()),
			);
		}

		if ($content instanceof MapContent) {
			if ($options->displayGroups !== null) {
				$options->displayGroups = array_values(array_map(
					static fn( string $id ): string => MapConverter::categoryKey( trim( $id ) ),
					array_filter(
						$options->displayGroups,
						static fn( string $id ): bool => trim( $id ) !== '',
					),
				));
			}
			$embed = $content->getEmbedRenderer(
				$title,
				$parser,
				$parser->getOutput(),
			);
		} elseif ($content instanceof DataMapContent) {
			$embed = $content->getEmbedRenderer(
				$title,
				$parser,
				$parser->getOutput(),
			);
		} else {
			return CommonUtilities::wrapError(
				"datamap-error-pf-page-invalid-content-model",
				wfEscapeWikiText($title->getFullText()),
			);
		}

		$embed->prepareOutput();
		$html = $embed->getHtml($options);
		if ($fandomDefaults && $content instanceof MapContent) {
			$id = "ext-datamaps-transclusion-" . ++self::$instance;
			$html = Html::rawElement(
				"div",
				["id" => $id, "style" => "width:100%"],
				Html::rawElement(
					"style",
					[],
					"#$id .ext-datamaps-container-leaflet{height:400px;min-height:400px}",
				) . $html,
			);
		}
		return [$html, "noparse" => true, "isHTML" => true];
	}
}
