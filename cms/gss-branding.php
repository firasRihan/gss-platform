<?php
/**
 * Plugin Name: GSS CMS Branding
 * Description: Uses the approved GSS logo in the private editorial CMS.
 */

defined( 'ABSPATH' ) || exit;

function gss_enqueue_cms_branding(): void {
	wp_enqueue_style(
		'gss-cms-branding',
		plugins_url( 'gss-branding/branding.css', __FILE__ ),
		array(),
		(string) filemtime( __DIR__ . '/gss-branding/branding.css' )
	);
}

add_action( 'login_enqueue_scripts', 'gss_enqueue_cms_branding' );
add_action( 'admin_enqueue_scripts', 'gss_enqueue_cms_branding' );

add_filter( 'login_headerurl', static function (): string {
	return admin_url();
} );

add_filter( 'login_headertext', static function (): string {
	return 'GSS CMS';
} );

// WordPress uses the site icon for browser tabs and editor navigation.
add_filter( 'get_site_icon_url', static function (): string {
	return plugins_url( 'gss-branding/gss-site-icon.svg', __FILE__ );
} );
