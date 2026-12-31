/* eslint-disable */
/**
 * Image Regenerate & Select Crop: tells the server when an image is chosen as the featured image in the block editor.
 *
 * The choice (the "Set featured image" button, a drop or an upload in the featured image panel) only changes the edited post, the
 * featured image is stored when the post is saved. The server uses this to make the sub-sizes of a fresh upload match the featured
 * image rules right away (the server decides if the image is a fresh upload, otherwise it does nothing).
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.data || ! wp.apiFetch ) {
		return;
	}

	let ready = false;
	let previous = 0;
	let sent = '';

	wp.data.subscribe( function () {
		const editor = wp.data.select( 'core/editor' );
		if ( ! editor || ! editor.getCurrentPostId || ! editor.getEditedPostAttribute ) {
			return;
		}

		const postId = editor.getCurrentPostId();
		const current = parseInt( editor.getEditedPostAttribute( 'featured_media' ), 10 ) || 0;
		if ( ! postId ) {
			return;
		}

		if ( ! ready ) {
			// The first read is the stored value, not a choice.
			ready = true;
			previous = current;
			return;
		}

		if ( current === previous ) {
			return;
		}
		previous = current;

		const key = postId + ':' + current;
		if ( current > 0 && key !== sent ) {
			sent = key;
			wp.apiFetch( {
				path: '/sirsc/v1/featured-selected',
				method: 'POST',
				data: { post: postId, attachment: current },
			} ).catch( function () {} );
		}
	} );
} )( window.wp );
