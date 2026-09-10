<?php
namespace MediaWiki\Extension\InteractiveNaps\Compat;

use MediaWiki\Extension\InteractiveNaps\ExtensionConfig;
use MediaWiki\Extension\InteractiveNaps\Rendering\Utils\InteractiveNapFileUtils;
use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\Message\Message;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;
use Wikimedia\HtmlArmor\HtmlArmor;

class SpecialAllMaps extends SpecialPage
{
	private const PAGE_SIZE = 24;

	public function __construct()
	{
		$config = MediaWikiServices::getInstance()->get(
			ExtensionConfig::SERVICE_NAME,
		);
		parent::__construct("AllMaps", "", $config->isInteractiveNapsEnabled());
	}

	public function getDescription(): Message
	{
		return $this->msg( 'all-maps-title' );
	}

	public function execute($subPage): void
	{
		$this->setHeaders();
		$this->getOutput()->setPageTitle("All maps");

		$config = MediaWikiServices::getInstance()->get(
			ExtensionConfig::SERVICE_NAME,
		);
		if (!$config->isInteractiveNapsEnabled()) {
			$this->getOutput()->addHTML(
				Html::element(
					"div",
					["class" => "errorbox"],
					"InteractiveNaps is disabled.",
				),
			);
			return;
		}

		$mapName = trim($this->getRequest()->getText("mapname"));
		if ($mapName !== "") {
			$title = Title::makeTitleSafe($config->getNamespaceId(), $mapName);
			if ($title) {
				$this->getOutput()->redirect(
					$title->getLocalURL(["action" => "edit"]),
				);
				return;
			}
		}

		$description = $this->msg("all-maps-dashboard-description");
		if (!$description->isDisabled()) {
			$this->getOutput()->addWikiTextAsContent($description->plain());
		}
		$this->getOutput()->addHTML($this->makeCreateForm());

		$offset = max(0, $this->getRequest()->getInt("offset"));
		$rows = $this->loadRows($config->getNamespaceId(), $offset);
		$hasNext = count($rows) > self::PAGE_SIZE;
		if ($hasNext) {
			array_pop($rows);
		}

		$cards = "";
		foreach ($rows as $row) {
			$cards .= $this->makeCard($row);
		}
		$this->getOutput()->addHTML(
			Html::rawElement(
				"div",
				["class" => "mw-allmaps-grid"],
				$cards ?: Html::noticeBox($this->msg("nonefound")->text()),
			),
		);
		$this->getOutput()->addHTML($this->makePager($offset, $hasNext));
		$this->getOutput()->addInlineStyle($this->getStyles());
	}

	private function loadRows(int $namespace, int $offset): array
	{
		$dbr = MediaWikiServices::getInstance()
			->getConnectionProvider()
			->getReplicaDatabase();
		$result = $dbr
			->newSelectQueryBuilder()
			->select([
				"page_id",
				"page_namespace",
				"page_title",
				"page_content_model",
				"pp_value",
			])
			->from("page")
			->leftJoin("page_props", null, [
				"pp_page = page_id",
				"pp_propname" => "interactivenap:image",
			])
			->where([
				"page_namespace" => $namespace,
				"page_content_model" => [
					CONTENT_MODEL_INTERACTIVENAPS,
					CONTENT_MODEL_INTERACTIVENAPS_FANDOM_COMPAT,
				],
			])
			->orderBy("page_title")
			->limit(self::PAGE_SIZE + 1)
			->offset($offset)
			->caller(__METHOD__)
			->fetchResultSet();

		return iterator_to_array($result, false);
	}

	private function makeCreateForm(): string
	{
		return Html::rawElement(
			"form",
			["class" => "mw-allmaps-create", "method" => "get"],
			Html::input(
				"title",
				$this->getPageTitle()->getPrefixedText(),
				"hidden",
			) .
				Html::input("mapname", "", "text", [
					"required" => true,
					"placeholder" => $this->msg("newpage")->text(),
					"aria-label" => $this->msg("newpage")->text(),
				]) .
				Html::submitButton($this->msg("interactivenap-vec-title")->text(), [
					"class" => "mw-ui-button mw-ui-progressive",
				]),
		);
	}

	private function makeCard(object $row): string
	{
		$title = Title::makeTitle((int) $row->page_namespace, $row->page_title);
		$thumbnail = "";
		if ($row->pp_value) {
			$image = InteractiveNapFileUtils::transformScaledImage($row->pp_value, [
				"width" => 260,
			]);
			if (
				$image &&
				(!($image instanceof \MediaTransformOutput) ||
					!$image->isError())
			) {
				$thumbnail = Html::element("img", [
					"src" => $image->getUrl(),
					"width" => $image->getWidth(),
					"height" => $image->getHeight(),
					"loading" => "lazy",
					"alt" => "",
				]);
			}
		}

		return Html::rawElement(
			"article",
			["class" => "mw-allmaps-card"],
			$this->getLinkRenderer()->makeKnownLink(
				$title,
				new HtmlArmor(
					Html::rawElement(
						"span",
						["class" => "mw-allmaps-thumb"],
						$thumbnail,
					) . Html::element("strong", [], $title->getText()),
				),
			),
		);
	}

	private function makePager(int $offset, bool $hasNext): string
	{
		$links = [];
		if ($offset > 0) {
			$links[] = $this->getLinkRenderer()->makeKnownLink(
				$this->getPageTitle(),
				$this->msg("prevn", self::PAGE_SIZE)->text(),
				[],
				["offset" => max(0, $offset - self::PAGE_SIZE)],
			);
		}
		if ($hasNext) {
			$links[] = $this->getLinkRenderer()->makeKnownLink(
				$this->getPageTitle(),
				$this->msg("nextn", self::PAGE_SIZE)->text(),
				[],
				["offset" => $offset + self::PAGE_SIZE],
			);
		}
		return $links
			? Html::rawElement(
				"nav",
				["class" => "mw-allmaps-pager"],
				implode(" ", $links),
			)
			: "";
	}

	private function getStyles(): string
	{
		return ".mw-allmaps-create{display:flex;gap:.5rem;margin:1rem 0}.mw-allmaps-create input[type=text]{max-width:30rem;flex:1}" .
			".mw-allmaps-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:1rem}" .
			".mw-allmaps-card{border:1px solid var(--border-color-base,#a2a9b1);border-radius:4px;overflow:hidden}" .
			".mw-allmaps-card>a{display:block;color:inherit;text-decoration:none}.mw-allmaps-card strong{display:block;padding:.75rem}" .
			".mw-allmaps-thumb{display:flex;height:150px;background:var(--background-color-neutral-subtle,#eaecf0);align-items:center;justify-content:center}" .
			".mw-allmaps-thumb img{width:100%;height:100%;object-fit:cover}.mw-allmaps-pager{display:flex;justify-content:center;gap:1rem;margin-top:1.5rem}";
	}

	protected function getGroupName(): string
	{
		return "pages";
	}
}
