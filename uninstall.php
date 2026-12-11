<?php
/**
 * Uninstall handler for Khattat.
 *
 * Respects user data retention policy: removes plugin tables, options, and
 * Khattat-owned uploaded files ONLY when the user has explicitly opted in via
 * General Settings -> delete_data_on_uninstall.
 *
 * @package AandsDev\Khattat
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$khattat_settings = get_option( 'khattat_settings', array() );
$should_delete    = ! empty( $khattat_settings['general']['delete_data_on_uninstall'] );

// Always clear temporary preview transients.
global $wpdb;
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_khattat_preview_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_khattat_preview_' ) . '%'
	)
);

if ( ! $should_delete ) {
	// User did not authorize permanent data deletion; preserve fonts and settings.
	return;
}

// 1. Remove Khattat database tables.
$families_table = $wpdb->prefix . 'khattat_families';
$variants_table = $wpdb->prefix . 'khattat_variants';

// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS `{$variants_table}`" );
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS `{$families_table}`" );

// 2. Remove Khattat options.
delete_option( 'khattat_settings' );
delete_option( 'khattat_db_version' );
delete_option( 'khattat_css_meta' );

// 3. Remove ONLY files located strictly inside wp-content/uploads/khattat/.
$upload_dir = wp_upload_dir();
if ( empty( $upload_dir['error'] ) && ! empty( $upload_dir['basedir'] ) ) {
	$base_dir    = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );
	$khattat_dir = wp_normalize_path( trailingslashit( $base_dir ) . 'khattat' );

	// Strict boundary check so nothing outside uploads/khattat can ever be touched.
	if ( strpos( $khattat_dir, trailingslashit( $base_dir ) . 'khattat' ) === 0 && is_dir( $khattat_dir ) ) {
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $khattat_dir, RecursiveDirectoryIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $iterator as $item ) {
			$item_path = wp_normalize_path( $item->getPathname() );
			if ( strpos( $item_path, $khattat_dir . '/' ) !== 0 ) {
				continue;
			}
			if ( $item->isLink() ) {
				continue;
			}
			if ( $item->isDir() ) {
				@rmdir( $item_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			} else {
				wp_delete_file( $item_path );
			}
		}
		@rmdir( $khattat_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
}
