<?php
/**
 * Beyondweb Protect: Aufraeumen beim Loeschen des Plugins.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'bw_protect_logo', 'bw_protect_logo_id', 'bw_protect_logo_light', 'bw_protect_lang_switcher', 'bw_protect_upload_max_image', 'bw_protect_upload_max_file', 'bw_protect_disabled_modules', 'bw_protect_password_days', 'bw_protect_password_start', 'bw_protect_notify_email' ) as $bw_protect_option ) {
	delete_option( $bw_protect_option );
}

global $wpdb;
$bw_protect_like = $wpdb->esc_like( '_transient_bw_protect_login_light_' ) . '%';
$bw_protect_time = $wpdb->esc_like( '_transient_timeout_bw_protect_login_light_' ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $bw_protect_like, $bw_protect_time ) );

// Pause des Moduls «Relay» nach einem Fehler.
delete_transient( 'bw_protect_relay_pause' );

// Angaben zum neuesten Release (Modul «Update»).
delete_site_transient( 'bw_protect_update_info' );

// Vermerk des Moduls «Password» an den Konten.
delete_metadata( 'user', 0, 'bw_protect_password_weak', '', true );
