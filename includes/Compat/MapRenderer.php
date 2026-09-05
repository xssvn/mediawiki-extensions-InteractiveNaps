<?php
namespace MediaWiki\Extension\InteractiveNaps\Compat;

use MediaWiki\Content\Renderer\ContentParseParams;
use MediaWiki\Extension\InteractiveNaps\Rendering\EmbedRenderOptions;
use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Title\Title;

class MapRenderer
{
	public function fillParserOutput(
		MapContent $content,
		ContentParseParams $params,
		ParserOutput &$parserOutput,
	): void {
		$page = $params->getPage();
		$options = $params->getParserOptions();
		$generateHtml = $params->getGenerateHtml();
		$status = $content->getValidationStatus();
		$html = "";

		if (!$status->isOK()) {
			MediaWikiServices::getInstance()
				->getTrackingCategories()
				->addTrackingCategory(
					$parserOutput,
					"interactivenap-category-maps-failing-validation",
					$page,
				);
			if ($generateHtml) {
				$html = Html::errorBox(
					$status
						->getMessage(false, "interactivenap-mapsrcinfo-heading-errors")
						->parse(),
				);
			}
			$parserOutput->setContentHolderText($html);
			return;
		}

		$data = $content->getMapData();
		$sort = $data->defaultSort ?? "";
		foreach ($data->pageCategories ?? [] as $category) {
			$parserOutput->addCategory(str_replace(" ", "_", $category), $sort);
		}
		if ($sort !== "") {
			$parserOutput->setPageProperty("defaultsort", $sort);
		}
		$parserOutput->setPageProperty("interactivenap:image", $data->mapImage);

		$title = Title::castFromPageReference($page);
		$parser = MediaWikiServices::getInstance()->getParser();
		if (!empty($data->description)) {
			$description = $parser->parse(
				$data->description,
				$title,
				$options,
				true,
				true,
				$params->getRevId(),
			);
			$parserOutput->mergeHtmlMetaDataFrom($description);
			$parserOutput->mergeInternalMetaDataFrom($description);
			$parserOutput->mergeTrackingMetaDataFrom($description);
			if ($generateHtml) {
				$html .= $description->getContentHolderText();
			}
		}

		$embed = $content->getEmbedRenderer($title, $parser, $parserOutput, [
			"inlineData" => $options->getIsPreview(),
		]);
		$embed->prepareOutput();
		if ($generateHtml) {
			$renderOptions = new EmbedRenderOptions();
			$renderOptions->classes = ["ext-interactivenaps-interactivenaps"];
			$html .= $embed->getHtml($renderOptions);
		}
		$parserOutput->setContentHolderText($html);
	}
}
