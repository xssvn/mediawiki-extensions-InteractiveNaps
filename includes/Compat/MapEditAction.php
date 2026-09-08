<?php
namespace MediaWiki\Extension\InteractiveNaps\Compat;

use FormlessAction;
use MediaWiki\Html\Html;
use MediaWiki\Json\FormatJson;
use MediaWiki\MediaWikiServices;
use MediaWiki\Permissions\PermissionManager;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Revision\SlotRecord;

class MapEditAction extends FormlessAction
{
	public function getName()
	{
		return 'mapedit';
	}

	public function onView()
	{
		return null;
	}

	public function doesWrites()
	{
		return true;
	}

	public function show()
	{
		$this->useTransactionalTimeLimit();

		$req = $this->getRequest();
		$article = $this->getArticle();
		$user = $this->getAuthority()->getUser();
		$out = $this->getOutput();
		$title = $article->getTitle();

		$out->setRobotPolicy('noindex,nofollow');
		$out->disableClientCache();
		$out->setPageTitle(wfMessage('editing', $title->getPrefixedText())->text());
		$out->setRevisionId($req->getInt('oldid', $article->getRevIdFetched()));

		$permManager = MediaWikiServices::getInstance()->getPermissionManager();
		if ($permManager->getPermissionErrors('edit', $user, $title, PermissionManager::RIGOR_FULL)) {
			// the source editor shows the permission errors
			$out->redirect($title->getFullURL(['action' => 'edit']));
			return;
		}

		$revision = $article->fetchRevisionRecord();
		$content = $revision
			? $revision->getContent(SlotRecord::MAIN, RevisionRecord::FOR_THIS_USER, $this->getAuthority())
			: null;
		if (!$content instanceof MapContent) {
			$out->redirect($title->getFullURL(['action' => 'edit']));
			return;
		}

		$status = $content->getValidationStatus();
		if (!$status->isOk()) {
			$out->addWikiMsg('interactivenap-ve-error-cannot-open-validation-errors', $status->getMessage(false, false));
			$out->addWikiMsg('interactivenap-ve-needs-fallback-to-source', $title->getFullURL([
				'action' => 'edit'
			]));
			return;
		}

		$out->enableOOUI();

		$mapData = FormatJson::encode($content->getMapData(), false, FormatJson::ALL_OK);
		$out->addHTML(Html::rawElement(
			'script',
			[
				'type' => 'application/json',
				'id' => 'ext-interactivenaps-inaps-editor-data',
			],
			$mapData
		));
		$out->addHTML(Html::rawElement(
			'div',
			['id' => 'ext-interactivenaps-inaps-editor'],
			Html::element('p', ['class' => 'ext-interactivenaps-inaps-editor-loading'], wfMessage('inaps-editor-loading')->text())
		));

		$watchlistManager = MediaWikiServices::getInstance()->getWatchlistManager();
		$out->addJsConfigVars([
			'wgInteractiveNapsEditor' => [
				'title' => $title->getPrefixedDBkey(),
				'content' => $content->getMapData(),
				'basetimestamp' => $revision->getTimestamp(),
				'starttimestamp' => wfTimestampNow(),
				'watched' => $watchlistManager->isWatched($user, $title),
				'actions' => [
					'move' => $permManager->quickUserCan('move', $user, $title)
						? $title->getLocalURL(['action' => 'move']) : null,
					'protect' => $permManager->quickUserCan('protect', $user, $title)
						? $title->getLocalURL(['action' => 'protect']) : null,
					'delete' => $permManager->quickUserCan('delete', $user, $title)
						? $title->getLocalURL(['action' => 'delete']) : null,
				],
			],
		]);

		$out->addModules(['ext.interactivenaps.inaps.editor']);
	}
}
