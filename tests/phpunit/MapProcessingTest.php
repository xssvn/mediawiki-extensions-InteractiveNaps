<?php
namespace MediaWiki\Extension\InteractiveNaps\Tests;

use MediaWiki\Extension\InteractiveNaps\Compat\MapContent;
use MediaWiki\Extension\InteractiveNaps\Rendering\MarkerProcessorFactory;
use MediaWiki\FileRepo\File\LocalFile;
use MediaWiki\FileRepo\RepoGroup;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Parser\ParserOutputLinkTypes;
use MediaWiki\Title\Title;
use MediaWikiIntegrationTestCase;

/**
 * @group Database
 * @covers \MediaWiki\Extension\InteractiveNaps\Compat\MapContent
 * @covers \MediaWiki\Extension\InteractiveNaps\Compat\MapValidator
 * @covers \MediaWiki\Extension\InteractiveNaps\HookHandler
 * @covers \MediaWiki\Extension\InteractiveNaps\Rendering\EmbedRenderer
 * @covers \MediaWiki\Extension\InteractiveNaps\Rendering\MarkerProcessor
 */
class MapProcessingTest extends MediaWikiIntegrationTestCase {
    private function setFiles( array $names ): void {
        $repoGroup = $this->createMock( RepoGroup::class );
        $repoGroup->method( 'findFile' )->willReturnCallback( function ( $name ) use ( $names ) {
            if ( !in_array( $name, $names ) ) {
                return false;
            }
            $file = $this->createMock( LocalFile::class );
            $file->method( 'exists' )->willReturn( true );
            $file->method( 'getTitle' )->willReturn( Title::makeTitle( NS_FILE, $name ) );
            $file->method( 'getTimestamp' )->willReturn( '20260101000000' );
            $file->method( 'getSha1' )->willReturn( 'abc' );
            $file->method( 'getURL' )->willReturn( "/images/$name" );
            $file->method( 'getWidth' )->willReturn( 32 );
            $file->method( 'getHeight' )->willReturn( 16 );
            $file->method( 'transform' )->willReturnSelf();
            return $file;
        } );
        $this->setService( 'RepoGroup', $repoGroup );
    }

    private static function makeMap( array $popups, array $overrides = [] ): MapContent {
        $markers = [];
        foreach ( $popups as $id => $popup ) {
            $markers[] = [ 'id' => "m$id", 'categoryId' => '1', 'position' => [ 5, 5 ] ] + $popup;
        }
        return new MapContent( json_encode( $overrides + [
            'mapImage' => 'Map.png',
            'mapBounds' => [ [ 0, 0 ], [ 10, 10 ] ],
            'categories' => [ [ 'id' => '1', 'name' => 'Towers', 'color' => '#fff' ] ],
            'markers' => $markers,
        ] ) );
    }

    public function testValidMapStillReportsMissingFiles() {
        $popups = [ [ 'icon' => 'Icon.png', 'popup' => [ 'title' => 'One', 'image' => 'Popup.png' ] ] ];

        $this->setFiles( [ 'Map.png', 'Icon.png', 'Popup.png' ] );
        $this->assertStatusGood( self::makeMap( $popups )->getValidationStatus() );

        $this->setFiles( [ 'Map.png' ] );
        $status = self::makeMap( $popups )->getValidationStatus();
        $this->assertStatusOK( $status );
        $this->assertStringContainsString( 'Icon.png, Popup.png', $status->getWikiText( false, false, 'en' ) );

        $this->setFiles( [] );
        $this->assertStatusNotOK( self::makeMap( $popups )->getValidationStatus() );
    }

    public function testInvalidMapStaysInvalid() {
        $this->setFiles( [ 'Map.png' ] );
        foreach ( [ 1, 2 ] as $_ ) {
            $status = self::makeMap( [], [ 'mapBounds' => 'nope' ] )->getValidationStatus();
            $this->assertStatusNotOK( $status );
            $this->assertStringContainsString( 'mapBounds', $status->getWikiText( false, false, 'en' ) );
        }
        $this->assertStatusNotOK( ( new MapContent( '[]' ) )->getValidationStatus() );
    }

    public function testMarkerLinksAndImagesAreRegistered() {
        $this->setFiles( [ 'Map.png', 'Icon.png', 'Popup.png' ] );
        $existing = $this->getExistingTestPage( 'Existing tower' );
        $link = static fn ( $url ) => [ 'title' => 'x', 'link' => [ 'url' => $url, 'label' => 'x' ] ];
        $map = self::makeMap( [
            [ 'popup' => $link( 'Existing tower' ), 'icon' => 'Icon.png' ],
            [ 'popup' => $link( 'Existing tower' ), 'icon' => 'Missing.png' ],
            [ 'popup' => $link( 'Missing tower' ) + [ 'image' => 'Popup.png' ] ],
        ] );
        $output = new ParserOutput();
        $map->getEmbedRenderer(
            Title::makeTitle( NS_MAP, 'Test' ),
            $this->getServiceContainer()->getParser(),
            $output
        )->updateLinks();

        $links = [];
        foreach ( $output->getLinkList( ParserOutputLinkTypes::LOCAL ) as $item ) {
            $links[$item['link']->getDBkey()] = $item['pageid'];
        }
        $this->assertSame( [ 'Existing_tower' => $existing->getId(), 'Missing_tower' => 0 ], $links );
        $images = array_map(
            static fn ( $item ) => $item['link']->getDBkey(),
            $output->getLinkList( ParserOutputLinkTypes::MEDIA )
        );
        $this->assertSame( [ 'Map.png', 'Icon.png', 'Popup.png' ], $images );
    }

    public function testMarkersSharingFiles() {
        $this->setFiles( [ 'Map.png', 'A.png', 'B.png' ] );
        $markers = $this->getServiceContainer()->get( MarkerProcessorFactory::SERVICE_NAME )->create(
            Title::makeTitle( NS_MAP, 'Test' ),
            self::makeMap( [
                [ 'icon' => 'A.png', 'popup' => [ 'title' => 'x', 'image' => 'B.png' ] ],
                [ 'icon' => 'B.png', 'popup' => [ 'title' => 'x', 'image' => 'A.png' ] ],
                [ 'icon' => 'A.png', 'popup' => [ 'title' => 'x', 'image' => 'B.png' ] ],
            ] )->asModel(),
            null
        )->processAll();
        $slots = array_column( array_merge( ...array_values( $markers ) ), 2 );
        $this->assertSame( [ '/images/A.png', '/images/B.png', '/images/A.png' ], array_column( $slots, 'icon' ) );
        $this->assertSame(
            [ '/images/B.png', '/images/A.png', '/images/B.png' ],
            array_column( array_column( $slots, 'image' ), 0 )
        );
    }

    public function testLinksInMarkerTextAreSaved() {
        $this->overrideConfigValue( 'InteractiveNapsFullLinksUpdateBudget', 60 );
        $this->setFiles( [ 'Map.png' ] );
        $title = Title::makeTitle( NS_MAP, 'Test' );
        $this->assertStatusOK( $this->editPage( $title, self::makeMap( [
            [ 'popup' => [ 'title' => '[[From title]]', 'description' => 'See [[First]]' ] ],
            [ 'popup' => [ 'title' => 'Plain', 'description' => 'No links here' ] ],
            [ 'popup' => [ 'title' => 'Plain', 'description' => 'See [[Second]] [[Category:Towers]]' ] ],
        ] ) ) );
        $this->runDeferredUpdates();

        $links = $this->getDb()->newSelectQueryBuilder()
            ->select( 'lt_title' )
            ->from( 'pagelinks' )
            ->join( 'linktarget', null, 'lt_id = pl_target_id' )
            ->where( [ 'pl_from' => $title->getArticleID() ] )
            ->orderBy( 'lt_title' )
            ->caller( __METHOD__ )
            ->fetchFieldValues();
        $this->assertSame( [ 'First', 'From_title', 'Second' ], $links );
        $this->assertArrayHasKey( 'Category:Towers', $title->getParentCategories() );
    }
}
