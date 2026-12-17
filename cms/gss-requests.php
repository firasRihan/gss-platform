<?php
/**
 * Plugin Name: GSS Project Requests
 * Description: Receives website project enquiries and job applications in separate WordPress inboxes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function gss_requests_table() {
	global $wpdb;
	return $wpdb->prefix . 'gss_requests';
}

function gss_requests_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = gss_requests_table();
	$collate = $wpdb->get_charset_collate();

	dbDelta( "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		request_id char(36) NOT NULL,
		received_at datetime NOT NULL,
		name varchar(121) NOT NULL,
		first_name varchar(60) NOT NULL DEFAULT '',
		last_name varchar(60) NOT NULL DEFAULT '',
		phone varchar(16) NOT NULL DEFAULT '',
		email varchar(254) NOT NULL,
		organisation varchar(160) NOT NULL,
		message text NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY request_id (request_id)
	) {$collate};" );

	$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
	if ( array_diff( array( 'name', 'first_name', 'last_name', 'phone' ), $columns )
		|| 'varchar(121)' !== $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i WHERE Field = %s', $table, 'name' ), 1 ) ) {
		return false;
	}
	$applications = $wpdb->prefix . 'gss_applications';
	dbDelta( "CREATE TABLE {$applications} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		request_id char(36) NOT NULL,
		received_at datetime NOT NULL,
		job_id varchar(36) NOT NULL,
		position varchar(255) NOT NULL,
		name varchar(120) NOT NULL,
		email varchar(254) NOT NULL,
		cv mediumblob NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY request_id (request_id)
	) {$collate};" );
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i WHERE Field = %s', $applications, 'cv' ) ) ) {
		return false;
	}
	$administrator = get_role( 'administrator' );
	if ( $administrator ) {
		$administrator->add_cap( 'gss_read_applications' );
	}
	update_option( 'gss_requests_schema_version', '3', false );
	return true;
}

register_activation_hook( __FILE__, static function () {
	if ( ! gss_requests_install() ) {
		wp_die( 'The GSS project requests table could not be updated.' );
	}
	$administrator = get_role( 'administrator' );
	if ( $administrator ) {
		$administrator->add_cap( 'gss_read_requests' );
	}
} );

add_action( 'admin_init', static function () {
	if ( current_user_can( 'activate_plugins' ) && '3' !== get_option( 'gss_requests_schema_version' ) ) {
		if ( ! gss_requests_install() ) {
			add_action( 'admin_notices', static function () {
				echo '<div class="notice notice-error"><p>The GSS project requests table could not be updated.</p></div>';
			} );
		}
	}
} );

function gss_requests_authorize( WP_REST_Request $request ) {
	$secret = getenv( 'GSS_CONTACT_SHARED_KEY' );
	$origin = getenv( 'GSS_CONTACT_ORIGIN' );
	if ( ! $secret || strlen( $secret ) < 32 || ! $origin ) {
		return new WP_Error( 'gss_requests_unavailable', 'Requests are unavailable.', array( 'status' => 503 ) );
	}

	if ( ! hash_equals( $secret, (string) $request->get_header( 'x-gss-contact-key' ) )
		|| $request->get_header( 'origin' ) !== $origin ) {
		return new WP_Error( 'gss_requests_forbidden', 'Request denied.', array( 'status' => 403 ) );
	}
	return true;
}

function gss_requests_save( WP_REST_Request $request ) {
	global $wpdb;
	$response_headers = array( 'Cache-Control' => 'no-store' );
	$invalid = new WP_REST_Response( array( 'saved' => false ), 400, $response_headers );
	if ( ! $request->is_json_content_type() || strlen( $request->get_body() ) > 16384 ) {
		return $invalid;
	}

	$input = $request->get_json_params();
	if ( ! is_array( $input ) || ( $input['website'] ?? '' ) !== '' ) {
		return $invalid;
	}

	$request_id = $input['request_id'] ?? '';
	if ( ! is_string( $request_id ) || ! wp_is_uuid( $request_id, 4 ) ) {
		return $invalid;
	}

	$limits = array(
		'name' => 120, 'first_name' => 60, 'last_name' => 60, 'phone' => 16,
		'email' => 254, 'organisation' => 160, 'message' => 3000,
	);
	$fields = array();
	foreach ( $limits as $key => $limit ) {
		$value = $input[ $key ] ?? '';
		if ( ! is_string( $value ) || ! preg_match( '/\A.{0,' . $limit . '}\z/us', $value ) ) {
			return $invalid;
		}
		$value = trim( $value );
		$fields[ $key ] = 'message' === $key ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}

	if ( array_key_exists( 'first_name', $input ) || array_key_exists( 'last_name', $input ) ) {
		if ( '' === $fields['first_name'] || '' === $fields['last_name'] ) {
			return $invalid;
		}
		$fields['name'] = $fields['first_name'] . ' ' . $fields['last_name'];
	}
	if ( '' !== $fields['phone'] && ! preg_match( '/\A\+[1-9][0-9]{6,14}\z/', $fields['phone'] ) ) {
		return $invalid;
	}
	if ( '' === $fields['name'] || '' === $fields['message'] || ! is_email( $fields['email'] ) ) {
		return $invalid;
	}

	$table = gss_requests_table();
	$previous = $wpdb->suppress_errors( true );
	try {
		// The unique ID makes retries safe if a browser loses the response after the insert.
		$saved = $wpdb->query( $wpdb->prepare(
			'INSERT INTO %i (request_id, received_at, name, first_name, last_name, phone, email, organisation, message)
			VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s) ON DUPLICATE KEY UPDATE id = id',
			$table,
			strtolower( $request_id ),
			current_time( 'mysql', true ),
			$fields['name'],
			$fields['first_name'],
			$fields['last_name'],
			$fields['phone'],
			$fields['email'],
			$fields['organisation'],
			$fields['message']
		) );

		if ( false === $saved ) {
			return new WP_REST_Response( array( 'saved' => false ), 503, $response_headers );
		}
		$existing = $wpdb->get_row( $wpdb->prepare(
			'SELECT name, first_name, last_name, phone, email, organisation, message FROM %i WHERE request_id = %s',
			$table,
			strtolower( $request_id )
		), ARRAY_A );
		if ( ! $existing ) {
			return new WP_REST_Response( array( 'saved' => false ), 503, $response_headers );
		}
		if ( $existing !== $fields ) {
			return new WP_REST_Response( array( 'saved' => false ), 409, $response_headers );
		}
	} finally {
		$wpdb->suppress_errors( $previous );
	}

	return new WP_REST_Response( array( 'saved' => true ), $saved ? 201 : 200, $response_headers );
}

add_action( 'rest_api_init', static function () {
	register_rest_route( 'gss/v1', '/applications', array(
		'methods'             => WP_REST_Server::CREATABLE,
		'callback'            => 'gss_application_save',
		'permission_callback' => 'gss_requests_authorize',
	) );
	register_rest_route( 'gss/v1', '/contact', array(
		'methods'             => WP_REST_Server::CREATABLE,
		'callback'            => 'gss_requests_save',
		'permission_callback' => 'gss_requests_authorize',
	) );
} );

add_action( 'admin_menu', static function () {
	add_menu_page( 'Job applications', 'Applications', 'gss_read_applications', 'gss-applications', 'gss_applications_admin', 'dashicons-id' );
	add_menu_page( 'Project requests', 'Requests', 'gss_read_requests', 'gss-requests', 'gss_requests_admin', 'dashicons-email-alt' );
} );

function gss_requests_admin() {
	global $wpdb;
	if ( ! current_user_can( 'gss_read_requests' ) ) {
		wp_die( 'You do not have access to project requests.', '', array( 'response' => 403 ) );
	}
	$table = gss_requests_table();
	$id = isset( $_GET['request'] ) && is_string( $_GET['request'] ) ? absint( $_GET['request'] ) : 0;
	$list_url = admin_url( 'admin.php?page=gss-requests' );

	echo '<div class="wrap"><h1>Project requests</h1>';
	if ( $id ) {
		$record = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ) );
		echo '<p><a href="' . esc_url( $list_url ) . '">All requests</a></p>';
		if ( $record ) {
			echo '<h2>' . esc_html( $record->name ) . '</h2><dl>';
			foreach ( array( 'Email' => $record->email, 'Phone' => $record->phone ?? '', 'Organisation' => $record->organisation, 'Received (UTC)' => $record->received_at ) as $label => $value ) {
				echo '<dt><strong>' . esc_html( $label ) . '</strong></dt><dd>' . esc_html( $value ?: '—' ) . '</dd>';
			}
			echo '</dl><h3>Project details</h3><p>' . nl2br( esc_html( $record->message ) ) . '</p>';
		} else {
			echo '<p>Request unavailable.</p>';
		}
		echo '</div>';
		return;
	}

	$limit = 25;
	$pages = max( 1, (int) ceil( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) / $limit ) );
	$page = isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
	$page = min( $pages, max( 1, $page ) );
	$records = $wpdb->get_results( $wpdb->prepare(
		'SELECT id, name, organisation, received_at FROM %i ORDER BY id DESC LIMIT %d OFFSET %d',
		$table,
		$limit,
		( $page - 1 ) * $limit
	) );

	if ( ! $records ) {
		echo '<p>No requests to show.</p></div>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th scope="col">Name</th><th scope="col">Organisation</th><th scope="col">Received (UTC)</th></tr></thead><tbody>';
	foreach ( $records as $record ) {
		$url = add_query_arg( 'request', (int) $record->id, $list_url );
		echo '<tr><td><a href="' . esc_url( $url ) . '">' . esc_html( $record->name ) . '</a></td><td>'
			. esc_html( $record->organisation ?: '—' ) . '</td><td>' . esc_html( $record->received_at ) . '</td></tr>';
	}
	echo '</tbody></table>';
	if ( $pages > 1 ) {
		echo '<p>Page ' . esc_html( $page ) . ' of ' . esc_html( $pages ) . '</p>';
		if ( $page > 1 ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page - 1, $list_url ) ) . '">Previous</a> ';
		}
		if ( $page < $pages ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'paged', $page + 1, $list_url ) ) . '">Next</a>';
		}
	}
	echo '</div>';
}

function gss_application_save( WP_REST_Request $request ) {
	if ( '1' !== getenv( 'GSS_ACCEPT_APPLICATIONS' ) ) {
		return new WP_Error( 'gss_applications_closed', 'Applications are closed.', array( 'status' => 403 ) );
	}
	global $wpdb;
	$headers = array( 'Cache-Control' => 'no-store' );
	$fail = static fn( $status ) => new WP_REST_Response( array( 'saved' => false ), $status, $headers );
	$input = $request->get_body_params();
	$file = $request->get_file_params()['cv'] ?? null;
	foreach ( array( 'request_id', 'position', 'name', 'email' ) as $field ) {
		if ( ! is_string( $input[ $field ] ?? null ) ) {
			return $fail( 400 );
		}
	}
	$name = sanitize_text_field( $input['name'] );
	$email = trim( $input['email'] );
	$job_id = $input['position'];
	$id = strtolower( $input['request_id'] );
	if ( '' !== ( $input['website'] ?? '' ) || ! wp_is_uuid( $id, 4 )
		|| ! preg_match( '/^.{1,120}$/uD', $name ) || ! is_email( $email ) || strlen( $email ) > 254
		|| ( 'general' !== $job_id && ! wp_is_uuid( $job_id, 4 ) ) ) {
		return $fail( 400 );
	}
	if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] )
		|| ! preg_match( '/\.pdf$/iD', $file['name'] ) || $file['size'] > 2097152 || $file['size'] < 1 ) {
		return $fail( 422 );
	}
	$pdf = file_get_contents( $file['tmp_name'], false, null, 0, 2097153 );
	if ( ! $pdf || strlen( $pdf ) > 2097152 || ! preg_match( '/^%PDF-[12]\.\d/', $pdf )
		|| ! preg_match( '/%%EOF\s*\z/', $pdf ) || ! class_exists( 'finfo' )
		|| 'application/pdf' !== ( new finfo( FILEINFO_MIME_TYPE ) )->buffer( $pdf ) ) {
		return $fail( 422 );
	}

	$page = get_page_by_path( 'careers', OBJECT, array( 'gss_page' ) );
	if ( ! $page || 'publish' !== $page->post_status || '' !== $page->post_password ) {
		return $fail( 503 );
	}
	$position = 'General application';
	if ( 'general' !== $job_id ) {
		$jobs = (array) get_post_meta( $page->ID, '_gss_jobs', true );
		$job = array_column( $jobs, null, 'id' )[ $job_id ] ?? null;
		if ( true !== ( $job['open'] ?? false ) ) {
			return $fail( 410 );
		}
		$position = $job['title'] . ' · ' . $job['location'];
	}

	// Only store the bytes in the private database. Never create an attachment or a public URL.
	$table = $wpdb->prefix . 'gss_applications';
	$previous = $wpdb->suppress_errors( true );
	try {
		$result = $wpdb->query( $wpdb->prepare(
			'INSERT INTO %i (request_id, received_at, job_id, position, name, email, cv)
			VALUES (%s, %s, %s, %s, %s, %s, FROM_BASE64(%s)) ON DUPLICATE KEY UPDATE id = id',
			$table, $id, current_time( 'mysql', true ), $job_id, $position, $name, $email, base64_encode( $pdf )
		) );
		if ( false === $result ) {
			return $fail( 503 );
		}
		if ( ! $result ) {
			$existing = $wpdb->get_row( $wpdb->prepare(
				'SELECT job_id, name, email, SHA2(cv, 256) AS digest FROM %i WHERE request_id = %s', $table, $id
			) );
			if ( ! $existing || $existing->job_id !== $job_id || $existing->name !== $name
				|| $existing->email !== $email || $existing->digest !== hash( 'sha256', $pdf ) ) {
				return $fail( 409 );
			}
		}
	} finally {
		$wpdb->suppress_errors( $previous );
	}
	return new WP_REST_Response( array( 'saved' => true ), $result ? 201 : 200, $headers );
}

function gss_applications_admin() {
	global $wpdb;
	if ( ! current_user_can( 'gss_read_applications' ) ) {
		wp_die( 'Access denied.', '', array( 'response' => 403 ) );
	}
	$page = max( 1, absint( $_GET['paged'] ?? 1 ) );
	$rows = $wpdb->get_results( $wpdb->prepare(
		'SELECT id, received_at, position, name, email FROM %i ORDER BY id DESC LIMIT 26 OFFSET %d',
		$wpdb->prefix . 'gss_applications', ( $page - 1 ) * 25
	) );
	?>
	<div class="wrap">
		<h1>Applications</h1>
		<p>Scan downloaded files before opening them. Deleting an application also removes its CV.</p>
		<table class="widefat striped">
			<thead><tr><th>Received (UTC)</th><th>Position</th><th>Applicant</th><th>Email</th><th>CV</th></tr></thead>
			<tbody>
			<?php if ( ! $rows ) : ?><tr><td colspan="5">No applications found.</td></tr><?php endif; ?>
			<?php foreach ( array_slice( $rows, 0, 25 ) as $row ) : ?>
				<tr>
					<td><?php echo esc_html( $row->received_at ); ?></td>
					<td><?php echo esc_html( $row->position ); ?></td>
					<td><?php echo esc_html( $row->name ); ?></td>
					<td><a href="mailto:<?php echo esc_attr( $row->email ); ?>"><?php echo esc_html( $row->email ); ?></a></td>
					<td>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="gss_application">
							<input type="hidden" name="id" value="<?php echo (int) $row->id; ?>">
							<?php wp_nonce_field( 'gss_application_' . $row->id, '_wpnonce', false ); ?>
							<button class="button" name="operation" value="download">Download PDF</button>
							<details><summary>Delete</summary>
								<button class="button-link-delete" name="operation" value="delete">Permanently delete application and CV</button>
							</details>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $page > 1 ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $page - 1 ) ); ?>">Newer</a><?php endif; ?>
		<?php if ( count( $rows ) > 25 ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( 'paged', $page + 1 ) ); ?>">Older</a><?php endif; ?>
	</div>
	<?php
}

add_action( 'admin_post_gss_application', static function () {
	global $wpdb;
	$id = absint( $_POST['id'] ?? 0 );
	if ( ! $id || ! current_user_can( 'gss_read_applications' ) ) {
		wp_die( 'Access denied.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'gss_application_' . $id );
	$table = $wpdb->prefix . 'gss_applications';
	$operation = $_POST['operation'] ?? '';
	if ( 'delete' === $operation ) {
		if ( false === $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) ) ) {
			wp_die( 'Could not delete this application.' );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=gss-applications' ) );
		exit;
	}
	$pdf = 'download' === $operation ? $wpdb->get_var( $wpdb->prepare( 'SELECT cv FROM %i WHERE id = %d', $table, $id ) ) : null;
	if ( ! $pdf ) {
		wp_die( 'CV unavailable.', '', array( 'response' => 404 ) );
	}
	nocache_headers();
	header( 'Content-Type: application/octet-stream' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Disposition: attachment; filename="application-' . $id . '.pdf"' );
	echo $pdf;
	exit;
} );
