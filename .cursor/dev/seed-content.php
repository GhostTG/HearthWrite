<?php
/**
 * Dev-environment content seed for Hearthwrite Cloud Agent.
 *
 * Creates a handful of genre terms, stories, and chapters so the child theme's
 * homepage snapshot, explore REST, story hero, and chapter reader render real
 * data. Idempotent: keyed on a meta flag so re-runs do not duplicate content.
 *
 * Run: wp eval-file .cursor/dev/seed-content.php --allow-root
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Must run through wp eval-file.\n" );
	exit( 1 );
}

if ( ! post_type_exists( 'story' ) || ! post_type_exists( 'chapter' ) ) {
	fwrite( STDERR, "story/chapter post types not registered — run seed-pods.php first.\n" );
	exit( 1 );
}

$genres = array( 'Fantasy', 'Science Fiction', 'Romance', 'Mystery', 'Slice of Life' );
foreach ( $genres as $g ) {
	if ( ! term_exists( $g, 'genre' ) ) {
		wp_insert_term( $g, 'genre' );
		echo "genre term '{$g}' created\n";
	}
}

$stories = array(
	array(
		'title'   => 'Embers of the Hollow Crown',
		'genre'   => 'Fantasy',
		'status'  => 'Ongoing',
		'excerpt' => 'A dethroned heir gathers the last hearth-keepers to relight a kingdom gone cold.',
		'chapters'=> array(
			array( 'Chapter 1: The Cold Throne', 'Snow drifted through the shattered windows of the great hall. The throne, once warm with firelight, sat rimed in frost. Aelric pulled his cloak tighter and stepped inside, boots crunching on frozen rushes. Somewhere below, the last ember of the old hearth still glowed — he was certain of it. He had walked three hundred miles on that certainty alone.' ),
			array( 'Chapter 2: Keepers of the Flame', 'They came one by one to the ruined chapel: a smith with soot-black hands, a widow who remembered the songs, a boy who could coax fire from wet wood. Aelric counted them and found the number wanting, but a flame begins small. "We are enough to start," he told them, and for the first time in years, the hearth answered.' ),
			array( 'Chapter 3: The Long Dark', 'Winter had teeth that year. The keepers rationed both bread and hope, feeding the young flame with stories when the wood ran low. On the coldest night, when even Aelric doubted, the boy laughed and the fire leapt — and the hall grew warm enough to dream in.' ),
		),
	),
	array(
		'title'   => 'The Cartographer of Quiet Stars',
		'genre'   => 'Science Fiction',
		'status'  => 'Ongoing',
		'excerpt' => 'Aboard a slow generation ship, one mapmaker charts silences no instrument can read.',
		'chapters'=> array(
			array( 'Chapter 1: Dead Reckoning', 'The ship had drifted for two hundred years past the last known beacon. Mira unrolled the star-chart across the observation deck and frowned. Where the charts promised light, there was only a patient, listening dark. She began to draw it anyway.' ),
			array( 'Chapter 2: The Silent Sector', 'No signal, no dust, no drift — the sector simply refused to speak. Mira mapped its edges by absence, sketching the shape of what could not be heard. The crew called her mad; the captain called her indispensable. Both, she suspected, were true.' ),
		),
	),
	array(
		'title'   => 'Letters to the Lighthouse Keeper',
		'genre'   => 'Romance',
		'status'  => 'Completed',
		'excerpt' => 'Two strangers trade letters across a stormy strait, one lantern at a time.',
		'chapters'=> array(
			array( 'Chapter 1: First Light', 'The first letter arrived salt-stained and half-legible, tucked into a bottle that had no business surviving the crossing. "I saw your lamp last night," it read. "I wanted to say thank you for the company." Elias read it four times before he lit the lamp again, a little brighter than before.' ),
			array( 'Chapter 2: Second Light', 'Her replies came weekly, then nightly, carried by a fisherman who pretended not to smile. Elias learned the rhythm of her handwriting the way he knew the tides. When a week passed with no letter, he stood at the glass until dawn, watching the dark water for a light that was not his own.' ),
		),
	),
);

$created = 0;
foreach ( $stories as $s ) {
	$existing = get_posts( array(
		'post_type'   => 'story',
		'title'       => $s['title'],
		'post_status' => 'any',
		'numberposts' => 1,
		'fields'      => 'ids',
	) );
	if ( ! empty( $existing ) ) {
		echo "story '{$s['title']}' already exists (#{$existing[0]})\n";
		continue;
	}

	$story_id = wp_insert_post( array(
		'post_type'    => 'story',
		'post_status'  => 'publish',
		'post_title'   => $s['title'],
		'post_content' => $s['excerpt'],
		'post_excerpt' => $s['excerpt'],
	) );
	if ( is_wp_error( $story_id ) || ! $story_id ) {
		echo "FAILED to create story '{$s['title']}'\n";
		continue;
	}

	wp_set_object_terms( $story_id, $s['genre'], 'genre' );
	update_post_meta( $story_id, 'story_status', $s['status'] );
	update_post_meta( $story_id, 'last_updated', gmdate( 'Y-m-d' ) );
	update_post_meta( $story_id, 'hw_last_updated_ts', time() );
	// Light-weight discovery meta so snapshot/explore ranking has values.
	update_post_meta( $story_id, 'follow_count', wp_rand( 5, 120 ) );
	update_post_meta( $story_id, 'favorite_count', wp_rand( 2, 80 ) );
	update_post_meta( $story_id, 'total_views', wp_rand( 100, 5000 ) );
	update_post_meta( $story_id, 'rating_count', wp_rand( 3, 40 ) );
	update_post_meta( $story_id, 'rating_weighted', wp_rand( 35, 50 ) / 10 );
	update_post_meta( $story_id, 'hw_popularity_score', wp_rand( 40, 95 ) );
	update_post_meta( $story_id, 'hw_momentum_score', wp_rand( 30, 90 ) );

	$chapter_ids = array();
	$num = 1;
	foreach ( $s['chapters'] as $c ) {
		$chapter_id = wp_insert_post( array(
			'post_type'    => 'chapter',
			'post_status'  => 'publish',
			'post_title'   => $c[0],
			'post_content' => $c[1],
		) );
		if ( is_wp_error( $chapter_id ) || ! $chapter_id ) {
			continue;
		}
		update_post_meta( $chapter_id, 'story', $story_id );
		update_post_meta( $chapter_id, 'chapter_number', $num );
		update_post_meta( $chapter_id, 'hw_chapter_word_count', str_word_count( wp_strip_all_tags( $c[1] ) ) );
		$chapter_ids[] = $chapter_id;
		$num++;
	}

	update_post_meta( $story_id, 'hw_story_chapter_ids', $chapter_ids );
	update_post_meta( $story_id, 'hw_story_published_chapter_count', count( $chapter_ids ) );
	if ( $chapter_ids ) {
		update_post_meta( $story_id, 'hw_first_chapter_id', $chapter_ids[0] );
		update_post_meta( $story_id, 'hw_latest_chapter_id', end( $chapter_ids ) );
	}
	$total_words = 0;
	foreach ( $chapter_ids as $cid ) {
		$total_words += (int) get_post_meta( $cid, 'hw_chapter_word_count', true );
	}
	update_post_meta( $story_id, 'hw_story_word_count_cached', $total_words );
	update_post_meta( $story_id, '_hw_dev_seed', 1 );

	echo "created story '{$s['title']}' (#{$story_id}) with " . count( $chapter_ids ) . " chapters\n";
	$created++;
}

echo "CONTENT_SEED_DONE created={$created}\n";
