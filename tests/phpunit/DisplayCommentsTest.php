<?php

use MediaWiki\MediaWikiServices;

/**
 * @covers DisplayComments
 * @group Database
 */
class DisplayCommentsTest extends MediaWikiIntegrationTestCase {

	public function testCachedCommentsUseViewerAndSavedPageId() {
		$this->setGroupPermissions( '*', 'comment', false );
		$this->setGroupPermissions( 'user', 'comment', true );
		$title = Title::newFromText( 'Comments cache test' );
		$parser = MediaWikiServices::getInstance()->getParser()->getFreshParser();
		$po = $parser->parse( '<comments />', $title, ParserOptions::newFromAnon() );
		$this->assertTrue( $po->isCacheable() );
		$this->assertStringNotContainsString( 'commentForm', $po->getText() );

		$page = $this->getExistingTestPage( $title );
		$cached = serialize( $po );
		$editor = self::getTestUser()->getUser();
		foreach ( [ new User, $editor, new User ] as $viewer ) {
			$context = new RequestContext;
			$context->setUser( $viewer );
			$context->setTitle( $page->getTitle() );
			$out = $context->getOutput();
			$out->addParserOutput( unserialize( $cached ) );
			$html = $out->getHTML();
			$this->assertStringContainsString( 'class="comments-body"', $html );
			$this->assertStringContainsString( Html::hidden( 'pageId', $page->getId() ), $html );
			if ( $viewer->isAnon() ) {
				$this->assertStringNotContainsString( 'name="commentText"', $html );
				$this->assertStringNotContainsString( 'name="token"', $html );
			} else {
				$this->assertStringContainsString( 'name="commentText"', $html );
			}
		}
	}
}
