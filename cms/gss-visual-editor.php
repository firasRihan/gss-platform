<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function gss_visual_paths() {
	return array(
		'home' => '/', 'about' => '/about/', 'services' => '/services/',
		'projects' => '/projects/', 'sustainability' => '/esg/', 'careers' => '/careers/', 'contact' => '/contact/',
		'saida' => '/projects/saida/', 'al-ghadir' => '/projects/al-ghadir/',
		'beirut-mount-lebanon' => '/projects/beirut-mount-lebanon/',
		'amroussieh' => '/projects/amroussieh/', 'coral' => '/projects/coral/',
		'baalbek' => '/projects/baalbek/', 'ghadir-composting' => '/projects/ghadir-composting/',
	);
}

function gss_visual_page_labels() {
	return array(
		'home' => 'Home', 'about' => 'About Us', 'services' => 'Services',
		'projects' => 'Projects', 'sustainability' => 'ESG', 'careers' => 'Careers', 'contact' => 'Contact Us',
	);
}

function gss_visual_categories() {
	return array(
		'landfill' => 'Landfills & rehabilitation', 'sorting' => 'Sorting & operations',
		'composting' => 'Composting', 'systems' => 'Integrated systems', 'other' => 'Other projects',
	);
}

function gss_visual_project_details( $raw ) {
	$location = sanitize_text_field( is_string( $raw['location'] ?? null ) ? $raw['location'] : '' );
	$scope = sanitize_text_field( is_string( $raw['scope'] ?? null ) ? $raw['scope'] : '' );
	$category = is_string( $raw['category'] ?? null ) ? $raw['category'] : '';
	if ( ! $location || ! $scope || strlen( $location ) > 180 || strlen( $scope ) > 180 || ! isset( gss_visual_categories()[ $category ] ) ) {
		return new WP_Error( 'gss_project_details', 'Enter a location and scope, and choose a portfolio category.', array( 'status' => 422 ) );
	}
	return array( 'location' => $location, 'scope' => $scope, 'category' => $category );
}

function gss_visual_figures( $raw ) {
	if ( ! is_array( $raw ) || count( $raw ) > 12 ) {
		return new WP_Error( 'gss_figures', 'Enter up to 12 project figures.', array( 'status' => 422 ) );
	}
	$figures = array();
	foreach ( $raw as $figure ) {
		$value = $figure['value'] ?? '';
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		$unit = sanitize_text_field( is_string( $figure['unit'] ?? null ) ? $figure['unit'] : '' );
		$qualifier = sanitize_text_field( is_string( $figure['qualifier'] ?? null ) ? $figure['qualifier'] : '' );
		if ( ! preg_match( '/^\d{1,12}(?:\.\d{1,2})?$/D', $value ) || strlen( $unit ) > 64 || strlen( $qualifier ) > 240 ) {
			return new WP_Error( 'gss_figure', 'Enter a non-negative number for each added figure, with up to two decimal places.', array( 'status' => 422 ) );
		}
		$figures[] = array( 'value' => (float) $value, 'unit' => $unit, 'qualifier' => $qualifier, 'animate' => true === ( $figure['animate'] ?? false ) );
	}
	return $figures;
}

function gss_visual_path( WP_Post $post ) {
	if ( 'gss_page' === $post->post_type ) {
		return isset( gss_visual_page_labels()[ $post->post_name ] ) ? ( gss_visual_paths()[ $post->post_name ] ?? '' ) : '';
	}
	$legacy_path = gss_visual_paths()[ $post->post_name ] ?? '';
	return 'gss_project' === $post->post_type
		&& ( str_starts_with( $legacy_path, '/projects/' ) || is_array( get_post_meta( $post->ID, '_gss_project_details', true ) ) )
		&& preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $post->post_name )
		? '/projects/' . $post->post_name . '/' : '';
}

function gss_visual_preview_origin() {
	$origin = rtrim( (string) getenv( 'GSS_VISUAL_PREVIEW_ORIGIN' ), '/' );
	if ( 'local' === wp_get_environment_type() && ! $origin ) {
		return 'http://127.0.0.1:4321';
	}
	return preg_match( '~^https://[a-z0-9.-]+(?::[0-9]+)?$~iD', $origin ) ? $origin : '';
}

function gss_visual_editable( $post ) {
	return $post instanceof WP_Post && gss_visual_path( $post )
		&& in_array( $post->post_status, array( 'publish', 'draft', 'pending' ), true )
		&& current_user_can( 'edit_post', $post->ID );
}

function gss_visual_entry( WP_Post $post ) {
	$entry = gss_content_entry( $post, false );
	if ( is_wp_error( $entry ) ) {
		return $entry;
	}
	$entry['version'] = hash( 'sha256', serialize( array(
		$post->post_title, $post->post_excerpt, $post->post_content, $entry['images'],
		$entry['copy'], $entry['gallery'] ?? null, $entry['locations'] ?? null, $entry['certifications'] ?? null,
		$entry['jobs'] ?? null, $entry['social'] ?? null, $entry['project'] ?? null, $entry['figures'] ?? null, $entry['supportingCaption'] ?? null, $post->post_status,
		get_post_meta( $post->ID, '_gss_image_main', true ), get_post_meta( $post->ID, '_gss_image_detail', true ),
	) ) );
	$entry['status'] = $post->post_status;
	return $entry;
}

function gss_visual_jobs( $raw ) {
	if ( ! is_array( $raw ) || count( $raw ) > 50 ) {
		return new WP_Error( 'gss_job_limit', 'Keep up to 50 job listings.', array( 'status' => 422 ) );
	}
	$jobs = array();
	foreach ( $raw as $item ) {
		$id = $item['id'] ?? null;
		if ( ! is_string( $id ) || ! wp_is_uuid( $id, 4 ) || isset( $jobs[ $id ] ) || ! is_bool( $item['open'] ?? null ) ) {
			return new WP_Error( 'gss_job', 'Invalid or duplicate job.', array( 'status' => 422 ) );
		}
		$job = array( 'id' => $id );
		foreach ( array( 'title' => 120, 'location' => 120, 'description' => 5000 ) as $key => $limit ) {
			$value = is_string( $item[ $key ] ?? null ) ? $item[ $key ] : '';
			$job[ $key ] = 'description' === $key ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			if ( ! preg_match( '/^.{1,' . $limit . '}$/usD', $job[ $key ] ) ) {
				return new WP_Error( 'gss_job_text', "Enter a job $key up to $limit characters.", array( 'status' => 422 ) );
			}
		}
		$job['open'] = $item['open'];
		$jobs[ $id ] = $job;
	}
	return array_values( $jobs );
}

function gss_visual_collection( $key, $items ) {
	$error = new WP_Error( 'gss_invalid_' . $key, 'Check the required fields for ' . $key . '.', array( 'status' => 422 ) );
	if ( ! is_array( $items ) || count( $items ) > ( 'gallery' === $key ? 20 : 100 ) ) {
		return $error;
	}
	$clean = array();
	foreach ( $items as $item ) {
		if ( 'gallery' === $key ) {
			if ( ! is_int( $item ) || $item <= 0 || in_array( $item, $clean, true ) || ! gss_content_image( $item ) ) {
				return new WP_Error( 'gss_gallery', 'Choose distinct JPEG, PNG or WebP photos up to 12 MiB with alternative text.', array( 'status' => 422 ) );
			}
			$clean[] = $item;
			continue;
		}
		$row = array();
		$fields = 'locations' === $key ? array( 'label' ) : array( 'title', 'description' );
		foreach ( $fields as $field ) {
			$value = is_string( $item[ $field ] ?? null ) ? $item[ $field ] : '';
			$row[ $field ] = 'description' === $field ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			if ( '' === $row[ $field ] || strlen( $row[ $field ] ) > ( 'description' === $field ? 20000 : 800 ) ) {
				return $error;
			}
		}
		if ( 'certifications' === $key && isset( $item['image'] ) ) {
			if ( ! is_int( $item['image'] ) || ! gss_content_image( $item['image'] ) ) {
				return new WP_Error( 'gss_certificate', 'Select a valid certificate image with alternative text.', array( 'status' => 422 ) );
			}
			$row['image'] = $item['image'];
		}
		if ( 'locations' === $key ) {
			foreach ( array( 'latitude' => 90, 'longitude' => 180 ) as $field => $maximum ) {
				if ( ! is_numeric( $item[ $field ] ?? null ) || abs( (float) $item[ $field ] ) > $maximum ) {
					return $error;
				}
				$row[ $field ] = (float) $item[ $field ];
			}
		}
		$clean[] = $row;
	}
	return $clean;
}

function gss_visual_save( WP_REST_Request $request ) {
	$id = (int) ( $request->get_url_params()['id'] ?? 0 );
	$post = $id ? get_post( $id ) : null;
	$creating = ! $id;
	$current = $post ? gss_visual_entry( $post ) : null;
	if ( is_wp_error( $current ) ) {
		return $current;
	}
	$data = $request->get_json_params();
	if ( ! $creating && ( ! $current || ! is_string( $data['version'] ?? null ) || ! hash_equals( $current['version'], $data['version'] ) ) ) {
		return new WP_Error( 'gss_conflict', 'This entry changed. Reload the saved version before editing again.', array( 'status' => 409 ) );
	}
	$title = sanitize_text_field( is_string( $data['title'] ?? null ) ? $data['title'] : '' );
	$summary = sanitize_text_field( is_string( $data['summary'] ?? null ) ? $data['summary'] : '' );
	$sections = $data['sections'] ?? null;
	$rich = $data['richSections'] ?? array();
	$images = $data['images'] ?? null;
	$managed = $creating || isset( $current['project'] );
	$project = $managed ? gss_visual_project_details( $data['project'] ?? array() ) : null;
	if ( is_wp_error( $project ) ) {
		return $project;
	}
	$project_meta = array();
	if ( array_key_exists( 'copy', $data ) ) {
		$copy = array();
		if ( ! is_array( $data['copy'] ) || count( $data['copy'] ) > 500 ) {
			return new WP_Error( 'gss_copy', 'Invalid page text.', array( 'status' => 422 ) );
		}
		foreach ( $data['copy'] as $key => $value ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,119}$/iD', $key ) || ! is_string( $value ) || strlen( $value ) > 12000 ) {
				return new WP_Error( 'gss_copy', 'Check the page text and its length.', array( 'status' => 422 ) );
			}
			$value = sanitize_textarea_field( $value );
			if ( preg_match( '/^figure-[0-9]+-value$/D', $key ) && '' !== $value && ! preg_match( '/^[0-9]{1,12}(?:[.][0-9]{1,2})?$/D', $value ) ) {
				return new WP_Error( 'gss_metric', 'Enter a figure without commas, with up to two decimal places.', array( 'status' => 422 ) );
			}
			if ( 'email' === $key && ! is_email( $value ) ) {
				return new WP_Error( 'gss_email', 'Enter a valid contact email address.', array( 'status' => 422 ) );
			}
			if ( '' !== $value ) {
				$copy[ $key ] = $value;
			}
		}
		if ( $copy !== (array) ( $current['copy'] ?? array() ) ) {
			$project_meta['_gss_copy'] = $copy;
		}
	}
	$collections = $creating || 'gss_project' === $post->post_type ? array( 'locations', 'gallery' )
		: ( isset( $current['certifications'] ) ? array( 'certifications' ) : array() );
	foreach ( $collections as $key ) {
		if ( ! array_key_exists( $key, $data ) ) {
			continue;
		}
		$values = gss_visual_collection( $key, $data[ $key ] );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		$prior = 'gallery' === $key ? array_column( $current['gallery'] ?? array(), 'id' ) : ( $current[ $key ] ?? array() );
		if ( 'certifications' === $key ) {
			foreach ( $prior as $i => $certificate ) {
				if ( isset( $certificate['image'] ) ) {
					$prior[ $i ]['image'] = $certificate['image']['id'];
				}
			}
			if ( ! current_user_can( 'upload_files' ) && array_column( $prior, 'image' ) !== array_column( $values, 'image' ) ) {
				return new WP_Error( 'gss_certificate_permission', 'Photo editing permission required.', array( 'status' => 403 ) );
			}
		}
		if ( $values != $prior ) {
			if ( 'gallery' === $key && ! current_user_can( 'upload_files' ) ) {
				return new WP_Error( 'gss_gallery_permission', 'Photo editing permission required.', array( 'status' => 403 ) );
			}
			$project_meta[ '_gss_' . $key ] = $values;
		}
	}
	if ( isset( $current['jobs'] ) && array_key_exists( 'jobs', $data ) ) {
		$jobs = gss_visual_jobs( $data['jobs'] );
		if ( is_wp_error( $jobs ) ) {
			return $jobs;
		}
		if ( $jobs !== $current['jobs'] ) {
			if ( ! current_user_can( get_post_type_object( 'gss_page' )->cap->publish_posts ) ) {
				return new WP_Error( 'gss_job_permission', 'Publishing permission is required to change jobs.', array( 'status' => 403 ) );
			}
			$project_meta['_gss_jobs'] = $jobs;
		}
	}
	if ( isset( $current['social'] ) && array_key_exists( 'social', $data ) ) {
		if ( ! is_array( $data['social'] ) ) {
			return new WP_Error( 'gss_social', 'Invalid social profiles.', array( 'status' => 422 ) );
		}
		$social = array();
		foreach ( array( 'linkedin', 'instagram', 'facebook' ) as $network ) {
			$url = $data['social'][ $network ] ?? '';
			if ( '' === $url ) {
				continue;
			}
			if ( ! is_string( $url ) || strlen( $url ) > 2048 || ! filter_var( $url, FILTER_VALIDATE_URL )
				|| ! preg_match( '~^https://(?:www\.)?' . $network . '\.com/[^/?#]~i', $url ) ) {
				return new WP_Error( 'gss_social', "Enter a full HTTPS profile URL on $network.com.", array( 'status' => 422 ) );
			}
			$social[ $network ] = $url;
		}
		if ( $social !== (array) $current['social'] ) {
			$project_meta['_gss_social'] = $social;
		}
	}
	if ( $creating || 'gss_project' === $post->post_type ) {
		if ( array_key_exists( 'figures', $data ) ) {
			$figures = gss_visual_figures( $data['figures'] );
			if ( is_wp_error( $figures ) ) {
				return $figures;
			}
			if ( $figures != ( $current['figures'] ?? array() ) ) {
				$project_meta['_gss_project_figures'] = $figures;
			}
		}
		if ( is_string( $data['supportingCaption'] ?? null ) ) {
			$caption = sanitize_text_field( $data['supportingCaption'] );
			if ( strlen( $caption ) > 300 ) {
				return new WP_Error( 'gss_caption', 'The photo caption is too long.', array( 'status' => 422 ) );
			}
			if ( $caption !== ( $current['supportingCaption'] ?? null ) ) {
				$project_meta['_gss_supporting_caption'] = $caption;
			}
		}
	}
	if ( ! $title || ! $summary || strlen( $title ) > 300 || strlen( $summary ) > 1000
		|| ! is_array( $sections ) || count( $sections ) > 40 || ! is_array( $images ) ) {
		return new WP_Error( 'gss_invalid_entry', 'Enter a title, summary and valid section text.', array( 'status' => 422 ) );
	}
	$blocks = array();
	$project_entry = $creating || 'gss_project' === $post->post_type;
	foreach ( $sections as $section_index => $section ) {
		if ( ! is_array( $section ) || count( $section ) < 2 || count( $section ) > 21 ) {
			return new WP_Error( 'gss_invalid_section', 'Each section needs a heading and at least one paragraph.', array( 'status' => 422 ) );
		}
		foreach ( array_values( $section ) as $index => $raw ) {
			$text = sanitize_textarea_field( is_string( $raw ) ? $raw : '' );
			if ( '' === $text || strlen( $text ) > 12000 ) {
				return new WP_Error( 'gss_invalid_text', 'Text fields must contain between 1 and 12,000 bytes.', array( 'status' => 422 ) );
			}
			if ( 0 === $index ) {
				$blocks[] = '<!-- wp:heading --><h2 class="wp-block-heading">' . esc_html( $text ) . '</h2><!-- /wp:heading -->';
				continue;
			}
			$formatted = $project_entry && is_string( $rich[ $section_index ][ $index ] ?? null ) ? gss_project_rich_text( $rich[ $section_index ][ $index ] ) : '';
			if ( strlen( $formatted ) > 48000 ) {
				return new WP_Error( 'gss_rich_text', 'The formatted paragraph is too long.', array( 'status' => 422 ) );
			}
			if ( preg_match( '~<(?:ul|ol|li|p|div)\b~i', $formatted ) ) {
				$blocks[] = '<!-- wp:html -->' . $formatted . '<!-- /wp:html -->';
			} else {
				$blocks[] = '<!-- wp:paragraph --><p>' . ( $formatted ?: esc_html( $text ) ) . '</p><!-- /wp:paragraph -->';
			}
		}
	}
	$image_ids = array();
	foreach ( $images as $slot => $id ) {
		if ( ! in_array( $slot, array( 'main', 'detail', 'materials', 'direction', 'sorting' ), true ) || ! is_int( $id ) || ! gss_content_image( $id ) ) {
			return new WP_Error( 'gss_invalid_image', 'Choose a JPEG, PNG or WebP image under 12 MiB with alt text.', array( 'status' => 422 ) );
		}
		if ( ( $post ? (int) get_post_meta( $post->ID, "_gss_image_$slot", true ) : 0 ) !== $id
			&& ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'gss_image_permission', 'You do not have permission to change images.', array( 'status' => 403 ) );
		}
		$image_ids[ $slot ] = $id;
	}
	if ( $creating ) {
		return gss_visual_create_project( $data['createToken'] ?? '', $title, $summary, implode( "\n\n", $blocks ), $project, $image_ids, $project_meta );
	}
	foreach ( array( 'main', 'detail', 'materials', 'direction', 'sorting' ) as $slot ) {
		if ( ! isset( $image_ids[ $slot ] ) && get_post_meta( $post->ID, "_gss_image_$slot", true )
			&& ! current_user_can( 'upload_files' ) ) {
			return new WP_Error( 'gss_image_permission', 'You do not have permission to change images.', array( 'status' => 403 ) );
		}
	}
	$new_body = implode( "\n\n", $blocks );
	$changes = array( 'ID' => $post->ID );
	if ( $managed && $project !== $current['project'] ) {
		$project_meta['_gss_project_details'] = $project;
	}
	if ( $project_meta ) {
		$changes['meta_input'] = $project_meta;
	}
	$publish = $managed && true === ( $data['publish'] ?? false );
	if ( $publish ) {
		if ( ! current_user_can( get_post_type_object( 'gss_project' )->cap->publish_posts ) ) {
			return new WP_Error( 'gss_publish_permission', 'You do not have permission to publish projects.', array( 'status' => 403 ) );
		}
	}
	if ( $title !== $current['title'] ) {
		$changes['post_title'] = $title;
	}
	if ( $summary !== $current['summary'] ) {
		$changes['post_excerpt'] = $summary;
	}
	if ( ( $sections !== $current['sections'] || $project_entry && $rich !== ( $current['richSections'] ?? array() ) ) && $new_body !== $post->post_content ) {
		$changes['post_content'] = $new_body;
	}
	if ( count( $changes ) > 1 ) {
		$result = wp_update_post( wp_slash( $changes ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}
	foreach ( array( 'main', 'detail', 'materials', 'direction', 'sorting' ) as $slot ) {
		if ( isset( $image_ids[ $slot ] ) ) {
			update_post_meta( $post->ID, "_gss_image_$slot", $image_ids[ $slot ] );
		} else {
			delete_post_meta( $post->ID, "_gss_image_$slot" );
		}
		if ( (int) get_post_meta( $post->ID, "_gss_image_$slot", true ) !== ( $image_ids[ $slot ] ?? 0 ) ) {
			return new WP_Error( 'gss_save_image', 'Text was saved, but a photo could not be saved. Reload before retrying.', array( 'status' => 500 ) );
		}
	}
	if ( $publish && 'publish' !== $post->post_status ) {
		$result = wp_update_post( array( 'ID' => $post->ID, 'post_status' => 'publish' ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}
	return gss_visual_entry( get_post( $post->ID ) );
}

function gss_visual_create_project( $token, string $title, string $summary, string $body, array $project, array $images, array $project_meta ) {
	if ( ! is_string( $token ) || ! wp_is_uuid( $token, 4 ) ) {
		return new WP_Error( 'gss_create_token', 'Reload the visual editor and try again.', array( 'status' => 422 ) );
	}
	// The same save can be retried after a lost response without creating another draft.
	$matches = get_posts( array(
		'post_type' => 'gss_project', 'post_status' => array( 'draft', 'pending', 'publish' ),
		'author' => get_current_user_id(), 'meta_key' => '_gss_create_token', 'meta_value' => $token,
		'numberposts' => 1,
	) );
	if ( $matches ) {
		return gss_visual_project_result( $matches[0]->ID );
	}
	$base = sanitize_title( $title );
	$base = preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $base ) ? $base : 'project';
	// Include the request identifier so two drafts with the same title have distinct URLs.
	$slug = rtrim( substr( $base, 0, 145 ), '-' ) . '-' . str_replace( '-', '', $token );
	$metadata = array( '_gss_project_details' => $project, '_gss_create_token' => $token ) + $project_meta;
	foreach ( $images as $slot => $id ) {
		$metadata[ "_gss_image_$slot" ] = $id;
	}
	$id = wp_insert_post( wp_slash( array(
		'post_type' => 'gss_project', 'post_status' => 'draft', 'post_name' => $slug,
		'post_title' => $title, 'post_excerpt' => $summary, 'post_content' => $body,
		'meta_input' => $metadata,
	) ), true );
	return is_wp_error( $id ) ? $id : gss_visual_project_result( $id );
}

function gss_visual_project_result( int $id ) {
	$post = get_post( $id );
	$entry = gss_visual_entry( $post );
	if ( is_wp_error( $entry ) ) {
		return $entry;
	}
	return array( 'entry' => $entry, 'id' => $id, 'path' => gss_visual_path( $post ), 'api' => rest_url( 'gss/v1/editor/' . $id ) );
}

add_action( 'rest_api_init', static function () {
	register_rest_route( 'gss/v1', '/editor/projects', array(
		'methods' => 'POST',
		'callback' => 'gss_visual_save',
		'permission_callback' => static function ( WP_REST_Request $request ) {
			return wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' )
				&& current_user_can( get_post_type_object( 'gss_project' )->cap->create_posts );
		},
	) );
	$allowed = static function ( WP_REST_Request $request ) {
		return wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' )
			&& gss_visual_editable( get_post( (int) $request->get_url_params()['id'] ) );
	};
	register_rest_route( 'gss/v1', '/editor/(?P<id>[1-9][0-9]*)', array(
		array(
			'methods' => 'GET',
			'callback' => static function ( WP_REST_Request $request ) {
				$entry = gss_visual_entry( get_post( (int) $request->get_url_params()['id'] ) );
				return is_wp_error( $entry ) ? $entry : new WP_REST_Response( $entry, 200, array( 'Cache-Control' => 'private, no-store' ) );
			},
			'permission_callback' => $allowed,
		),
		array(
			'methods' => 'POST',
			'callback' => 'gss_visual_save',
			'permission_callback' => static function ( WP_REST_Request $request ) use ( $allowed ) {
				if ( ! $allowed( $request ) ) {
					return false;
				}
				$post = get_post( (int) $request->get_url_params()['id'] );
				$type = get_post_type_object( $post->post_type );
				return 'publish' !== $post->post_status || current_user_can( $type->cap->publish_posts );
			},
		),
	) );
} );

function gss_visual_admin_url( int $id ) {
	return add_query_arg( array( 'page' => 'gss-visual-editor', 'entry' => $id ), admin_url( 'admin.php' ) );
}

function gss_visual_create_url() {
	return add_query_arg( array( 'page' => 'gss-visual-editor', 'new-project' => '1' ), admin_url( 'admin.php' ) );
}

add_action( 'load-post-new.php', static function () {
	if ( 'gss_project' === ( $_GET['post_type'] ?? '' ) && gss_visual_preview_origin()
		&& current_user_can( get_post_type_object( 'gss_project' )->cap->create_posts ) ) {
		wp_safe_redirect( gss_visual_create_url() );
		exit;
	}
} );

add_filter( 'post_row_actions', static function ( $actions, $post ) {
	if ( gss_visual_editable( $post ) && gss_visual_preview_origin() ) {
		$actions = array( 'gss_visual' => '<a href="' . esc_url( gss_visual_admin_url( $post->ID ) ) . '">Visual Editor</a>' ) + $actions;
	}
	if ( 'edit-gss_project' === get_current_screen()?->id && isset( $actions['trash'] ) ) {
		$title = get_the_title( $post ) ?: '(no title)';
		$url = get_delete_post_link( $post->ID );
		if ( $url ) {
			$actions['trash'] = sprintf(
				'<button type="button" class="button-link button-link-delete" data-gss-trash-url="%s" aria-label="%s">Trash</button>',
				esc_url( $url ),
				esc_attr( sprintf( 'Move “%s” to Trash', $title ) )
			);
		}
	}
	return $actions;
}, 10, 2 );

add_action( 'admin_menu', static function () {
	add_menu_page( 'GSS Visual Editor', 'Visual Editor', 'edit_posts', 'gss-visual-editor', 'gss_visual_admin', 'dashicons-welcome-view-site', 23 );
} );

add_action( 'admin_enqueue_scripts', static function ( $hook ) {
	$editor = 'toplevel_page_gss-visual-editor' === $hook && gss_visual_preview_origin();
	$projects = 'edit.php' === $hook && 'edit-gss_project' === get_current_screen()?->id;
	if ( ! $editor && ! $projects ) {
		return;
	}
	if ( $editor ) {
		wp_enqueue_media();
	}
	wp_enqueue_style( 'gss-visual-editor', plugins_url( 'gss-visual-editor.css', __FILE__ ), array(), substr( hash_file( 'sha256', __DIR__ . '/gss-visual-editor.css' ), 0, 12 ) );
	wp_enqueue_script( 'gss-visual-editor', plugins_url( 'gss-visual-editor.js', __FILE__ ), $editor ? array( 'media-editor' ) : array(), substr( hash_file( 'sha256', __DIR__ . '/gss-visual-editor.js' ), 0, 12 ), true );
} );

add_action( 'admin_footer-edit.php', static function () {
	if ( 'edit-gss_project' !== get_current_screen()?->id ) {
		return;
	}
	?>
	<dialog id="gss-project-trash" aria-labelledby="gss-project-trash-title" aria-describedby="gss-project-trash-description">
		<form method="dialog">
			<h2 id="gss-project-trash-title">Move project to Trash?</h2>
			<p id="gss-project-trash-description">You can restore projects from the Trash.</p>
			<div class="gss-project-trash-actions">
				<button type="submit" value="cancel" class="button" autofocus>Cancel</button>
				<button type="submit" value="trash" class="button button-primary">Move to Trash</button>
			</div>
		</form>
	</dialog>
	<?php
} );

function gss_visual_admin() {
	$origin = gss_visual_preview_origin();
	if ( ! $origin ) {
		echo '<div class="wrap"><h1>Visual Editor</h1><p>Configure the private site preview origin to open the editor.</p></div>';
		return;
	}
	$posts = get_posts( array(
		'post_type' => array( 'gss_page', 'gss_project' ), 'post_status' => array( 'publish', 'draft', 'pending' ),
		'orderby' => 'title', 'order' => 'ASC', 'posts_per_page' => -1,
	) );
	$selected = isset( $_GET['entry'] ) && is_scalar( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
	$project_type = get_post_type_object( 'gss_project' );
	$can_create = current_user_can( $project_type->cap->create_posts );
	$can_publish = current_user_can( $project_type->cap->publish_posts );
	$new = $can_create && '1' === ( $_GET['new-project'] ?? '' );
	$page_labels = gss_visual_page_labels();
	$page_order = array_keys( $page_labels );
	usort( $posts, static function ( WP_Post $a, WP_Post $b ) use ( $page_order ) {
		if ( 'gss_page' !== $a->post_type || 'gss_page' !== $b->post_type ) {
			return strcmp( $a->post_type, $b->post_type ) ?: strcasecmp( $a->post_title, $b->post_title );
		}
		return array_search( $a->post_name, $page_order, true ) <=> array_search( $b->post_name, $page_order, true );
	} );
	?>
	<div class="wrap gss-editor" data-origin="<?php echo esc_attr( $origin ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>">
		<h1>Visual Editor</h1>
		<div class="gss-editor-toolbar">
			<label for="gss-entry">Page or project</label>
			<select id="gss-entry">
				<option value="">Choose an entry</option>
				<?php if ( $can_create ) : ?>
					<option value="new-project" data-project="1" data-path="/projects/_new/"
						data-api="<?php echo esc_url( rest_url( 'gss/v1/editor/projects' ) ); ?>" <?php selected( $new ); ?>>New project</option>
				<?php endif; ?>
				<?php foreach ( array( 'gss_page' => 'Website pages', 'gss_project' => 'Projects' ) as $type => $label ) : ?>
					<optgroup label="<?php echo esc_attr( $label ); ?>">
					<?php foreach ( $posts as $post ) :
						if ( $post->post_type !== $type || ! gss_visual_editable( $post ) ) {
							continue;
						} ?>
						<option value="<?php echo esc_attr( $post->ID ); ?>" data-path="<?php echo esc_attr( gss_visual_path( $post ) ); ?>"
							data-project="<?php echo 'gss_project' === $type ? '1' : '0'; ?>"
							data-api="<?php echo esc_url( rest_url( 'gss/v1/editor/' . $post->ID ) ); ?>" <?php selected( $selected, $post->ID ); ?>>
							<?php echo esc_html( 'gss_page' === $type ? $page_labels[ $post->post_name ] : $post->post_title ); ?>
						</option>
					<?php endforeach; ?>
					</optgroup>
				<?php endforeach; ?>
			</select>
			<div class="gss-editor-actions">
				<?php if ( current_user_can( get_post_type_object( 'gss_page' )->cap->publish_posts ) ) : ?>
					<button type="button" class="button" id="gss-manage-jobs" hidden>Manage jobs</button>
				<?php endif; ?>
				<button type="button" class="button" data-collection="locations" hidden>Map locations</button>
				<button type="button" class="button" data-collection="certifications" hidden>Certifications</button>
				<?php if ( current_user_can( 'upload_files' ) ) : ?>
					<button type="button" class="button" data-collection="gallery" hidden>Supporting photos</button>
				<?php endif; ?>
				<button type="button" class="button" id="gss-add-section" hidden>Add section</button>
				<button type="button" class="button" id="gss-discard" disabled>Discard</button>
				<button type="button" class="button button-primary" id="gss-save" disabled>Save changes</button>
				<?php if ( $can_publish ) : ?>
					<button type="button" class="button" id="gss-publish-project" hidden>Publish project</button>
				<?php endif; ?>
			</div>
			<div class="gss-project-fields" hidden>
				<label for="gss-category">Portfolio category</label>
				<select id="gss-category">
					<option value="">Choose a category</option>
					<?php foreach ( gss_visual_categories() as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		</div>
		<dialog id="gss-collection" aria-labelledby="gss-collection-title">
			<form>
				<h2 id="gss-collection-title"></h2>
				<p></p>
				<div class="gss-items"></div>
				<div class="gss-job-actions">
					<button type="button" class="button" id="gss-item-add"></button>
					<button type="button" class="button" id="gss-item-cancel">Cancel</button>
					<button class="button button-primary">Update preview</button>
				</div>
			</form>
		</dialog>
		<dialog id="gss-jobs" aria-labelledby="gss-jobs-title">
			<form>
				<h2 id="gss-jobs-title">Manage jobs</h2>
				<p>Open jobs appear after you save changes and rebuild the website. Closing a job stops new applications as soon as you save.</p>
				<div id="gss-job-list"></div>
				<template>
					<fieldset>
						<label>Job title<input name="title" required maxlength="120"></label>
						<label>Location<input name="location" required maxlength="120"></label>
						<label>Description and requirements<textarea name="description" rows="5" required maxlength="5000"></textarea></label>
						<label><input type="checkbox" name="open"> Open for applications</label>
						<button class="button-link-delete" type="button">Remove job</button>
					</fieldset>
				</template>
				<div class="gss-job-actions">
					<button type="button" class="button" id="gss-add-job">Add job</button>
					<button type="button" class="button" id="gss-cancel-jobs">Cancel</button>
					<button class="button button-primary">Update preview</button>
				</div>
			</form>
		</dialog>
		<p id="gss-editor-status" role="status">Choose a page or project and use the pencils on the preview to edit it.</p>
		<iframe id="gss-canvas" title="Editable GSS website preview" hidden sandbox="allow-scripts allow-same-origin"></iframe>
	</div>
	<?php
}
