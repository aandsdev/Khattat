<?php
/**
 * Plugin activation, deactivation, database schema, and upload directory setup.
 *
 * @package AandsDev\Khattat\Core
 */

namespace AandsDev\Khattat\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Activator {

	/**
	 * Run activation tasks.
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_tables();
		self::ensure_upload_directories();

		if ( false === get_option( Settings::OPTION_KEY, false ) ) {
			update_option( Settings::OPTION_KEY, Settings::get_defaults(), false );
		}

		update_option( 'khattat_db_version', KHATTAT_DB_VERSION, false );
	}

	/**
	 * Run deactivation tasks.
	 * Preserves all user fonts, settings, and generated assets per data retention policy.
	 *
	 * @return void
	 */
	public static function deactivate() {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_khattat_preview_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_khattat_preview_' ) . '%'
			)
		);
	}

	/**
	 * Create or upgrade custom font library tables.
	 *
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$families_table  = $wpdb->prefix . 'khattat_families';
		$variants_table  = $wpdb->prefix . 'khattat_variants';

		$sql_families = "CREATE TABLE {$families_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			family_name varchar(191) NOT NULL,
			slug varchar(191) NOT NULL,
			source varchar(32) NOT NULL DEFAULT 'upload',
			hosting_mode varchar(32) NOT NULL DEFAULT 'local',
			fallback_stack varchar(255) NOT NULL DEFAULT 'sans-serif',
			is_variable tinyint(1) unsigned NOT NULL DEFAULT 0,
			axes_json text NULL,
			remote_css_url text NULL,
			notes text NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY source (source),
			KEY family_name (family_name)
		) {$charset_collate};";

		$sql_variants = "CREATE TABLE {$variants_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			family_id bigint(20) unsigned NOT NULL,
			font_weight varchar(32) NOT NULL DEFAULT '400',
			font_style varchar(16) NOT NULL DEFAULT 'normal',
			font_format varchar(16) NOT NULL DEFAULT 'woff2',
			hosting_mode varchar(32) NOT NULL DEFAULT 'local',
			file_path text NULL,
			file_url text NOT NULL,
			source_url text NULL,
			unicode_range text NULL,
			file_size bigint(20) unsigned NOT NULL DEFAULT 0,
			is_variable tinyint(1) unsigned NOT NULL DEFAULT 0,
			axes_json text NULL,
			preload tinyint(1) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY family_id (family_id),
			KEY weight_style (font_weight, font_style),
			KEY font_format (font_format)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_families );
		dbDelta( $sql_variants );
	}

	/**
	 * Ensure protected Khattat directories exist inside wp-content/uploads/khattat/.
	 *
	 * @return array{basedir:string, baseurl:string}|false
	 */
	public static function ensure_upload_directories() {
		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['error'] ) || empty( $upload_dir['basedir'] ) ) {
			return false;
		}

		$base_dir = trailingslashit( wp_normalize_path( $upload_dir['basedir'] ) ) . 'khattat';
		$base_url = trailingslashit( $upload_dir['baseurl'] ) . 'khattat';

		$subdirs = array(
			'',
			'/fonts',
			'/fonts/google',
			'/fonts/custom',
			'/fonts/extracted',
			'/css',
		);

		foreach ( $subdirs as $sub ) {
			$target = $base_dir . $sub;
			if ( ! is_dir( $target ) ) {
				wp_mkdir_p( $target );
			}
			$index_file = $target . '/index.php';
			if ( is_dir( $target ) && ! file_exists( $index_file ) ) {
				@file_put_contents( $index_file, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}

		// Protect uploads/khattat against PHP execution while permitting static font & CSS delivery + CORS headers for web fonts.
		$htaccess_path = $base_dir . '/.htaccess';
		if ( is_dir( $base_dir ) && ! file_exists( $htaccess_path ) ) {
			$htaccess = implode(
				"\n",
				array(
					'# Khattat Security & Webfont Rules',
					'Options -Indexes -ExecCGI',
					'<FilesMatch "\.(php|php[0-9]|phtml|phar|pl|py|cgi|sh|exe|bat)$">',
					'    <IfModule mod_authz_core.c>',
					'        Require all denied',
					'    </IfModule>',
					'    <IfModule !mod_authz_core.c>',
					'        Order allow,deny',
					'        Deny from all',
					'    </IfModule>',
					'</FilesMatch>',
					'<IfModule mod_headers.c>',
					'    <FilesMatch "\.(woff2|woff|ttf|css)$">',
					'        Header set Access-Control-Allow-Origin "*"',
					'        Header set X-Content-Type-Options "nosniff"',
					'    </FilesMatch>',
					'</IfModule>',
					'',
				)
			);
			@file_put_contents( $htaccess_path, $htaccess ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		return array(
			'basedir' => $base_dir,
			'baseurl' => $base_url,
		);
	}
}
