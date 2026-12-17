<?php
// Run through WP-CLI. Existing entries, including trashed entries, are left intact.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$path = $args[0] ?? '';
if ( ! is_readable( $path ) ) {
	WP_CLI::error( 'Provide the path to src/content/site.json.' );
}

$entries = json_decode( file_get_contents( $path ), true, 512, JSON_THROW_ON_ERROR );
$pages   = array( 'home', 'about', 'services', 'projects', 'sustainability', 'careers', 'contact' );

foreach ( $entries as $slug => $entry ) {
	$type = in_array( $slug, $pages, true ) ? 'gss_page' : 'gss_project';
	if ( get_page_by_path( $slug, OBJECT, array( $type ) ) || get_page_by_path( $slug . '__trashed', OBJECT, array( $type ) ) ) {
		continue;
	}

	$blocks = array();
	foreach ( $entry['sections'] as $section ) {
		$heading = array_shift( $section );
		$blocks[] = '<!-- wp:heading --><h2 class="wp-block-heading">' . esc_html( $heading ) . '</h2><!-- /wp:heading -->';
		foreach ( $section as $paragraph ) {
			$blocks[] = '<!-- wp:paragraph --><p>' . esc_html( $paragraph ) . '</p><!-- /wp:paragraph -->';
		}
	}

	$result = wp_insert_post( wp_slash( array(
		'post_type'    => $type,
		'post_status'  => 'draft',
		'post_name'    => $slug,
		'post_title'   => $entry['title'],
		'post_excerpt' => $entry['summary'],
		'post_content' => implode( "\n\n", $blocks ),
	) ), true );

	if ( is_wp_error( $result ) ) {
		WP_CLI::error( $result->get_error_message() );
	}
	WP_CLI::log( 'Created draft ' . $slug );
}
