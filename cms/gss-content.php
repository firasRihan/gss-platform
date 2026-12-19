<?php
/**
 * Plugin Name: GSS Website Content
 * Description: Editorial content and the authenticated build feed for the GSS website.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/gss-visual-editor.php';

add_action( 'init', static function () {
	foreach ( array( 'gss_page' => 'Website Pages', 'gss_project' => 'Projects' ) as $type => $label ) {
		register_post_type( $type, array(
			'label'        => $label,
			'labels'       => 'gss_project' === $type ? array(
				'name' => 'Projects', 'singular_name' => 'Project',
				'add_new' => 'Add New Project', 'add_new_item' => 'Add New Project',
			) : array(),
			'public'       => false,
			'show_ui'      => true,
			'show_in_rest' => true,
			'map_meta_cap' => true,
			'rewrite'      => false,
			'supports'     => array( 'title', 'editor', 'excerpt', 'revisions' ),
		) );
	}
} );

add_filter( 'allowed_block_types_all', static function ( $allowed, $context ) {
	$type = $context->post->post_type ?? '';
	return in_array( $type, array( 'gss_page', 'gss_project' ), true )
		? array( 'core/heading', 'core/paragraph' )
		: $allowed;
}, 10, 2 );

function gss_content_text( $value ) {
	return trim( html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}

function gss_project_rich_text( string $html ): string {
	$html = wp_kses( $html, array(
		'a' => array( 'href' => true ), 'strong' => array(), 'b' => array(),
		'em' => array(), 'i' => array(), 'u' => array(), 's' => array(), 'br' => array(),
		'span' => array( 'data-gss-color' => true, 'data-gss-size' => true, 'data-gss-font' => true ),
		'p' => array(), 'div' => array(), 'ul' => array(), 'ol' => array(), 'li' => array(),
	), array( 'http', 'https', 'mailto' ) );
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( 'SPAN' ) ) {
		$color = $tags->get_attribute( 'data-gss-color' );
		if ( '#5cb955' === $color ) {
			$tags->set_attribute( 'data-gss-color', '#97d664' );
		} elseif ( ! in_array( $color, array( '#223229', '#075b5e', '#1d4c41', '#52665b', '#97d664' ), true ) ) {
			$tags->remove_attribute( 'data-gss-color' );
		}
		if ( ! in_array( $tags->get_attribute( 'data-gss-font' ), array( 'Murecho', 'Arial', 'Georgia', 'Verdana', 'Tahoma', 'Times New Roman', 'Courier New' ), true ) ) {
			$tags->remove_attribute( 'data-gss-font' );
		}
		if ( ! in_array( $tags->get_attribute( 'data-gss-size' ), array( '1', '2', '3', '4', '5', '6' ), true ) ) {
			$tags->remove_attribute( 'data-gss-size' );
		}
	}
	return trim( $tags->get_updated_html() );
}

function gss_content_sections( $content, ?array &$rich = null, bool $project = false ) {
	$sections = array();
	$rich = array();
	foreach ( parse_blocks( $content ) as $block ) {
		$html = $block['innerHTML'];
		$text = gss_content_text( preg_replace( '~<(?:br\b[^>]*|/(?:p|div|li))>~i', ' ', $html ) );
		if ( '' === $text ) {
			continue;
		}
		if ( 'core/heading' === $block['blockName'] ) {
			$sections[] = array( $text );
			$rich[] = array( '' );
		} elseif ( $sections && ( 'core/paragraph' === $block['blockName'] || $project && 'core/html' === $block['blockName'] ) ) {
			$index = count( $sections ) - 1;
			$sections[ $index ][] = $text;
			$inline = preg_replace( '~^\s*<p\b[^>]*>(.*)</p>\s*$~is', '$1', $html );
			$formatted = $project ? gss_project_rich_text( 'core/paragraph' === $block['blockName'] ? $inline : $html ) : '';
			$rich[ $index ][] = preg_match( '~<[a-z]~i', $formatted ) ? $formatted : '';
		} else {
			return new WP_Error( 'gss_invalid_blocks', 'Start each section with a Heading, followed by Paragraph blocks.', array( 'status' => 422 ) );
		}
	}
	foreach ( $sections as $section ) {
		if ( count( $section ) < 2 ) {
			return new WP_Error( 'gss_empty_section', 'Each Heading requires a Paragraph.', array( 'status' => 422 ) );
		}
	}
	return $sections;
}

function gss_content_entry( WP_Post $post, bool $strict = true ) {
	$project_entry = 'gss_project' === $post->post_type;
	$rich = array();
	$sections = gss_content_sections( $post->post_content, $rich, $project_entry );
	if ( is_wp_error( $sections ) ) {
		return $sections;
	}
	if ( 'gss_page' === $post->post_type && 'services' === $post->post_name ) {
		$sections = array_values( array_filter( $sections, static fn( $section ) => 0 !== strcasecmp( trim( $section[0] ), 'Civil engineering' ) ) );
	}
	if ( 'gss_page' === $post->post_type && 'about' === $post->post_name ) {
		foreach ( $sections as &$section ) {
			foreach ( $section as &$paragraph ) {
				$paragraph = str_replace( 'environmental infrastructure and general contracting.', 'environmental infrastructure.', $paragraph );
			}
			unset( $paragraph );
		}
		unset( $section );
	}
	$images = array();
	foreach ( array( 'main', 'detail', 'materials', 'direction', 'sorting' ) as $slot ) {
		$id = (int) get_post_meta( $post->ID, "_gss_image_$slot", true );
		if ( $id ) {
			$image = gss_content_image( $id );
			if ( ! $image && $strict ) {
				return new WP_Error( 'gss_missing_image', 'Replace the unavailable project image.', array( 'status' => 422 ) );
			}
			if ( $image ) {
				$images[ $slot ] = $image;
			}
		}
	}
	$entry = array(
		'copy'     => (object) ( get_post_meta( $post->ID, '_gss_copy', true ) ?: array() ),
		'title'    => gss_content_text( $post->post_title ),
		'summary'  => gss_content_text( $post->post_excerpt ),
		'sections' => $sections,
		'images'   => (object) $images,
	);
	if ( 'gss_page' === $post->post_type && 'careers' === $post->post_name ) {
		$jobs = get_post_meta( $post->ID, '_gss_jobs', true );
		$entry['jobs'] = is_array( $jobs ) ? $jobs : array();
		if ( $strict ) {
			$entry['jobs'] = array_values( array_filter( $entry['jobs'], static fn( $job ) => true === $job['open'] ) );
		}
	}
	if ( 'gss_page' === $post->post_type && 'contact' === $post->post_name ) {
		$social = get_post_meta( $post->ID, '_gss_social', true );
		$entry['social'] = (object) ( is_array( $social ) ? $social : array() );
	}
	if ( 'gss_page' === $post->post_type && 'sustainability' === $post->post_name
		&& in_array( $entry['title'], array( 'Sustainability', 'Sustainability in practice' ), true ) ) {
		$entry['title'] = 'ESG';
	}
	if ( 'gss_page' === $post->post_type && 'sustainability' === $post->post_name ) {
		$entry['certifications'] = array();
		foreach ( get_post_meta( $post->ID, '_gss_certifications', true ) ?: array() as $certificate ) {
			if ( ! empty( $certificate['image'] ) ) {
				$certificate['image'] = gss_content_image( $certificate['image'] );
				if ( ! $certificate['image'] && $strict ) {
					return new WP_Error( 'gss_certificate', 'Replace the missing certificate scan.', array( 'status' => 422 ) );
				}
			}
			$entry['certifications'][] = $certificate;
		}
	}
	if ( $project_entry ) {
		$locations = get_post_meta( $post->ID, '_gss_locations', true );
		if ( ! is_array( $locations ) ) {
			static $defaults;
			$file = __DIR__ . '/gss-locations.json';
			$defaults ??= is_readable( $file ) ? json_decode( file_get_contents( $file ), true ) : array();
			$locations = $defaults[ $post->post_name ] ?? null;
		}
		if ( null !== $locations || ! $strict ) {
			$entry['locations'] = $locations ?? array();
		}
		$entry['gallery'] = array();
		foreach ( get_post_meta( $post->ID, '_gss_gallery', true ) ?: array() as $id ) {
			$image = gss_content_image( $id );
			if ( $image ) {
				$entry['gallery'][] = $image;
			} elseif ( $strict ) {
				return new WP_Error( 'gss_gallery', 'Replace the unavailable gallery image.', array( 'status' => 422 ) );
			}
		}
		$entry['richSections'] = $rich;
		$project = get_post_meta( $post->ID, '_gss_project_details', true );
		if ( is_array( $project ) ) {
			$entry['project'] = $project;
		}
		$figures = get_post_meta( $post->ID, '_gss_project_figures', true );
		$entry['figures'] = is_array( $figures ) ? $figures : array();
		if ( metadata_exists( 'post', $post->ID, '_gss_supporting_caption' ) ) {
			$entry['supportingCaption'] = (string) get_post_meta( $post->ID, '_gss_supporting_caption', true );
		} elseif ( isset( $images['detail'] ) ) {
			$entry['supportingCaption'] = isset( $entry['project'] ) ? '' : $images['detail']['alt'];
		}
	}
	return $entry;
}

function gss_content_image( int $id ) {
	$mime = get_post_mime_type( $id );
	$source = wp_get_attachment_image_src( $id, 'full' );
	$alt = sanitize_text_field( get_post_meta( $id, '_wp_attachment_image_alt', true ) );
	$file = get_attached_file( $id );
	$size = $file && is_file( $file ) ? filesize( $file ) : 0;
	if ( ! $source || ! $size || $size > 12 * 1024 * 1024
		|| ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) || '' === $alt ) {
		return null;
	}
	return array( 'id' => $id, 'url' => $source[0], 'width' => $source[1], 'height' => $source[2], 'alt' => $alt, 'mime' => $mime );
}

function gss_content_feed( $preview = false ) {
	$entries = array();
	foreach ( get_posts( array(
		'post_type'      => array( 'gss_page', 'gss_project' ),
		'post_status'    => $preview ? array( 'publish', 'draft', 'pending' ) : 'publish',
		'has_password'   => false,
		'posts_per_page' => -1,
	) ) as $post ) {
		if ( ! gss_visual_path( $post ) ) {
			continue;
		}
		if ( isset( $entries[ $post->post_name ] ) ) {
			return new WP_Error( 'gss_duplicate_slug', 'Website content slugs must be unique.', array( 'status' => 422 ) );
		}
		$entry = gss_content_entry( $post, ! $preview );
		if ( is_wp_error( $entry ) ) {
			$entry->add_data( array( 'status' => 422, 'entry' => $post->post_name ) );
			return $entry;
		}
		$entries[ $post->post_name ] = $entry;
	}
	return new WP_REST_Response( (object) $entries, 200, array( 'Cache-Control' => 'private, no-store' ) );
}

add_action( 'rest_api_init', static function () {
	register_rest_route( 'gss/v1', '/content', array(
		'methods'             => WP_REST_Server::READABLE,
		'callback'            => static function () { return gss_content_feed(); },
		'permission_callback' => static function () {
			return current_user_can( 'read' );
		},
	) );
	register_rest_route( 'gss/v1', '/preview', array(
		'methods'             => WP_REST_Server::READABLE,
		'callback'            => static function () { return gss_content_feed( true ); },
		'permission_callback' => static function () {
			return current_user_can( 'gss_read_preview' );
		},
	) );
} );
