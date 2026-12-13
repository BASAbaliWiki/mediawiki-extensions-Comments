<?php

class DisplayComments {

	private const DATA_KEY = 'ext.comments.tags';

	/** Cache only tag options and a marker, never viewer HTML or a pre-save page ID */
	public static function getParserHandler( $input, $args, $parser ) {
		global $wgCommentsSortDescending;

		$po = $parser->getOutput();
		$input = $input ?? '';

		// Add required CSS & JS via ResourceLoader
		$po->addModuleStyles( 'ext.comments.css' );
		$po->addModules( 'ext.comments.js' );
		$po->addJsConfigVars( [ 'wgCommentsSortDescending' => $wgCommentsSortDescending ] );

		// Parse arguments
		// The preg_match() lines here are to support the old-style way of
		// adding arguments:
		// <comments>
		// Allow=Foo,Bar
		// Voting=Plus
		// </comments>
		// whereas the normal, standard MediaWiki style, which this extension
		// also supports is: <comments allow="Foo,Bar" voting="Plus" />
		$allow = '';
		if ( preg_match( '/^\s*Allow\s*=\s*(.*)/mi', $input, $matches ) ) {
			$allow = htmlspecialchars( $matches[1] );
		} elseif ( !empty( $args['allow'] ) ) {
			$allow = $args['allow'];
		}

		$voting = '';
		if ( preg_match( '/^\s*Voting\s*=\s*(.*)/mi', $input, $matches ) ) {
			$voting = htmlspecialchars( $matches[1] );
		} elseif (
			!empty( $args['voting'] ) &&
			in_array( strtoupper( $args['voting'] ), [ 'OFF', 'PLUS', 'MINUS' ] )
		) {
			$voting = $args['voting'];
		}

		$options = [ $allow, $voting ];
		$marker = '<div class="mw-comments-' . sha1( serialize( $options ) ) . '"></div>';
		$tags = $po->getExtensionData( self::DATA_KEY ) ?? [];
		$tags[$marker] = $options;
		$po->setExtensionData( self::DATA_KEY, $tags );
		return $marker;
	}

	/** Carry tag options from cached ParserOutput to this request */
	public static function onOutputPageParserOutput( $out, $po ) {
		$tags = $po->getExtensionData( self::DATA_KEY );
		if ( $tags ) {
			$out->setProperty( self::DATA_KEY, $tags + ( $out->getProperty( self::DATA_KEY ) ?? [] ) );
		}
	}

	/** Replace only markers registered by the parser, in a single pass */
	public static function onOutputPageBeforeHTML( $out, &$text ) {
		$replacements = [];
		foreach ( $out->getProperty( self::DATA_KEY ) ?? [] as $marker => [ $allow, $voting ] ) {
			if ( strpos( $text, $marker ) !== false ) {
				$replacements[$marker] = self::renderComments( $out, $allow, $voting );
			}
		}
		if ( $replacements ) {
			$text = strtr( $text, $replacements );
		}
	}

	private static function renderComments( $out, $allow, $voting ) {
		global $wgCommentsSortDescending;

		$commentsPage = new CommentsPage( $out->getTitle()->getArticleID(), $out->getContext() );
		$commentsPage->allow = $allow;
		$commentsPage->setVoting( $voting );

		$output = '<div class="comments-body">';

		if ( $wgCommentsSortDescending ) { // form before comments
			$output .= '<a id="end" rel="nofollow"></a>';
			if ( !wfReadOnly() ) {
				$output .= $commentsPage->displayForm();
			} else {
				$output .= wfMessage( 'comments-db-locked' )->parse();
			}
		}

		$output .= $commentsPage->displayOrderForm();

		$output .= '<div id="allcomments">' . $commentsPage->display() . '</div>';

		// If the database is in read-only mode, display a message informing the
		// user about that, otherwise allow them to comment
		if ( !$wgCommentsSortDescending ) { // form after comments
			if ( !wfReadOnly() ) {
				$output .= $commentsPage->displayForm();
			} else {
				$output .= wfMessage( 'comments-db-locked' )->parse();
			}
			$output .= '<a id="end" rel="nofollow"></a>';
		}

		$output .= '</div>'; // div.comments-body

		return $output;
	}
}
