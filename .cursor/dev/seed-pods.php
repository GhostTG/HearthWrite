<?php
/**
 * Dev-environment seed for Hearthwrite Cloud Agent.
 *
 * The `story` / `chapter` post types and the `genre` taxonomy are defined in
 * Pods (DB-managed) on production, so they are NOT committed to the repository.
 * This script registers them idempotently via the Pods API and seeds a small
 * amount of demo content so the child theme can be exercised end to end
 * (homepage snapshot, explore, story hero, chapter reader, interactions).
 *
 * Run: wp eval-file .cursor/dev/seed-pods.php --allow-root
 *
 * Idempotent: safe to re-run. It only creates what is missing.
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "Must run through wp eval-file.\n" );
	exit( 1 );
}

if ( ! function_exists( 'pods_api' ) ) {
	fwrite( STDERR, "Pods is not active.\n" );
	exit( 1 );
}

$api = pods_api();

/**
 * Create a Pods post type if it does not already exist.
 */
function hw_dev_ensure_post_type_pod( $api, $name, $label, $singular, array $extra = array() ) {
	$existing = $api->load_pod( array( 'name' => $name ), false );
	if ( ! empty( $existing ) ) {
		echo "pod '{$name}' already exists\n";
		return;
	}
	$api->save_pod(
		array_merge(
			array(
				'name'              => $name,
				'type'              => 'post_type',
				'storage'           => 'meta',
				'label'             => $label,
				'label_singular'    => $singular,
				'public'            => 1,
				'show_ui'           => 1,
				'has_archive'       => 1,
				'rewrite'           => 1,
				'supports_title'    => 1,
				'supports_editor'   => 1,
				'supports_thumbnail'=> 1,
				'supports_excerpt'  => 1,
				'supports_custom-fields' => 1,
			),
			$extra
		)
	);
	echo "created pod '{$name}'\n";
}

/**
 * Create a Pods taxonomy if it does not already exist.
 */
function hw_dev_ensure_taxonomy_pod( $api, $name, $label, $singular, array $object_types ) {
	if ( taxonomy_exists( $name ) ) {
		echo "taxonomy '{$name}' already registered\n";
		return;
	}
	$existing = $api->load_pod( array( 'name' => $name ), false );
	if ( ! empty( $existing ) ) {
		echo "taxonomy pod '{$name}' already exists\n";
		return;
	}
	$built_in = array();
	foreach ( $object_types as $ot ) {
		$built_in[ 'built_in_post_types_' . $ot ] = 1;
	}
	$api->save_pod(
		array_merge(
			array(
				'name'           => $name,
				'type'           => 'taxonomy',
				'storage'        => 'none',
				'label'          => $label,
				'label_singular' => $singular,
				'public'         => 1,
				'show_ui'        => 1,
				'hierarchical'   => 0,
				'rewrite'        => 1,
				'show_in_rest'   => 1,
			),
			$built_in
		)
	);
	echo "created taxonomy pod '{$name}'\n";
}

/**
 * Add a simple field to a pod if missing.
 */
function hw_dev_ensure_field( $api, $pod, $name, $label, $type = 'text', array $extra = array() ) {
	$field = $api->load_field( array( 'pod' => $pod, 'name' => $name ), false );
	if ( ! empty( $field ) ) {
		echo "field '{$pod}.{$name}' already exists\n";
		return;
	}
	$api->save_field(
		array_merge(
			array(
				'pod'   => $pod,
				'name'  => $name,
				'label' => $label,
				'type'  => $type,
			),
			$extra
		)
	);
	echo "created field '{$pod}.{$name}'\n";
}

// --- Post types -------------------------------------------------------------
hw_dev_ensure_post_type_pod( $api, 'story', 'Stories', 'Story' );
hw_dev_ensure_post_type_pod( $api, 'chapter', 'Chapters', 'Chapter' );

// --- Taxonomy ---------------------------------------------------------------
hw_dev_ensure_taxonomy_pod( $api, 'genre', 'Genres', 'Genre', array( 'story' ) );

// --- Editorial fields the theme reads via get_post_meta ---------------------
hw_dev_ensure_field( $api, 'story', 'story_status', 'Status', 'text' );
hw_dev_ensure_field( $api, 'story', 'last_updated', 'Last Updated', 'text' );
hw_dev_ensure_field( $api, 'chapter', 'story', 'Parent Story', 'pick', array(
	'pick_object'    => 'post_type-story',
	'pick_format_type' => 'single',
) );
hw_dev_ensure_field( $api, 'chapter', 'chapter_number', 'Chapter Number', 'number' );

echo "PODS_SEED_DONE\n";
