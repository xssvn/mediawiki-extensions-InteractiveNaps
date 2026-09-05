<?php
namespace MediaWiki\Extension\InteractiveNaps\ParserFunctions;

use MediaWiki\Extension\InteractiveNaps\Content\InteractiveNapContent;
use MediaWiki\Extension\InteractiveNaps\Compat\MapContent;
use MediaWiki\Extension\InteractiveNaps\Compat\MapConverter;
use MediaWiki\Extension\InteractiveNaps\Rendering\EmbedRenderOptions;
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
		$parser->addTrackingCategory("interactivenap-category-pages-including-maps");

		if (!$title->exists()) {
			return CommonUtilities::wrapError(
				"interactivenap-error-pf-page-does-not-exist",
				wfEscapeWikiText($title->getFullText()),
			);
		}

		$content = MediaWikiServices::getInstance()
			->getWikiPageFactory()
			->newFromTitle($title)
			->getContent(RevisionRecord::RAW);
		if (!($content instanceof InteractiveNapContent)) {
			return CommonUtilities::wrapError(
				"interactivenap-error-pf-page-invalid-content-model",
				wfEscapeWikiText($title->getFullText()),
			);
		}

		if (!$content->getValidationStatus()->isOK()) {
			$parser->addTrackingCategory(
				"interactivenap-category-pages-including-broken-maps",
			);
			return CommonUtilities::wrapError(
				"interactivenap-error-map-validation-fail",
				wfEscapeWikiText($title->getFullText()),
			);
		}

		if ($content instanceof MapContent && $options->displayGroups !== null) {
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

		$embed->prepareOutput();
		$html = $embed->getHtml($options);
		if ($fandomDefaults && $content instanceof MapContent) {
			$id = "ext-interactivenaps-transclusion-" . ++self::$instance;
			$html = Html::rawElement(
				"div",
				["id" => $id, "style" => "width:100%"],
				Html::rawElement(
					"style",
					[],
					"#$id .ext-interactivenaps-container-leaflet{height:400px;min-height:400px}",
				) . $html,
			);
		}
		return [$html, "noparse" => true, "isHTML" => true];
	}
}
