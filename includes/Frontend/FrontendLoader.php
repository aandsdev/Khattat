<?php
/**
 * Frontend-Only Typography, Font Preload, and Separate Live Preview Loader.
 *
 * Strictly executes on public Frontend requests only; never alters WordPress Admin.
 *
 * @package AandsDev\Khattat\Frontend
 */

namespace AandsDev\Khattat\Frontend;

use AandsDev\Khattat\Cache\CacheManager;
use AandsDev\Khattat\Cache\CssGenerator;
use AandsDev\Khattat\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FrontendLoader {

	/**
	 * Whether current request is an authenticated Separate Live Preview session.
	 *
	 * @var bool
	 */
	private $is_live_preview = false;

	/**
	 * Active bundle to render on this frontend request.
	 *
	 * @var array|null
	 */
	private $active_bundle = null;

	/**
	 * Register frontend hooks.
	 *
	 * @return void
	 */
	public function init() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		// Exclude wp-login.php and wp-register.php so admin login screens remain native.
		$pagenow = $GLOBALS['pagenow'] ?? '';
		if ( in_array( $pagenow, array( 'wp-login.php', 'wp-register.php' ), true ) ) {
			return;
		}

		add_action( 'wp', array( $this, 'prepare_bundle' ), 5 );
		add_filter( 'body_class', array( $this, 'add_body_class' ), 20 );
		add_action( 'wp_head', array( $this, 'render_preload_links' ), 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ), 99 );
		add_action( 'wp_footer', array( $this, 'maybe_render_preview_bridge' ), 99 );
	}

	/**
	 * Prepare active CSS bundle (either isolated Draft Preview state or cached Production CSS).
	 *
	 * @return void
	 */
	public function prepare_bundle() {
		if ( $this->detect_authorized_preview() ) {
			$this->is_live_preview = true;
			nocache_headers();
			$draft = Settings::get_preview_draft( get_current_user_id() );
			if ( ! is_array( $draft ) ) {
				$draft = Settings::get_all();
			}
			$compiled            = CssGenerator::compile( $draft );
			$this->active_bundle = array(
				'file_url'           => '',
				'file_exists'        => false,
				'inline_css'         => $compiled['css'],
				'hash'               => 'preview-' . time(),
				'remote_google_urls' => $compiled['remote_google_urls'],
				'preload_links'      => $compiled['preload_links'],
			);
			return;
		}

		$settings = Settings::get_all();
		if ( empty( $settings['general']['enable_frontend'] ) ) {
			return;
		}

		$this->active_bundle = CacheManager::get_or_build();
	}

	/**
	 * Add `khattat-active` class to frontend `<body>` when Khattat is active.
	 *
	 * @param string[] $classes Existing body classes.
	 * @return string[]
	 */
	public function add_body_class( $classes ) {
		if ( null !== $this->active_bundle ) {
			$classes[] = 'khattat-active';
			if ( $this->is_live_preview ) {
				$classes[] = 'khattat-live-preview';
			}
		}
		return $classes;
	}

	/**
	 * Emit `<link rel="preload" as="font" ... crossorigin>` and Google preconnect hints in `<head>`.
	 *
	 * @return void
	 */
	public function render_preload_links() {
		if ( null === $this->active_bundle ) {
			return;
		}

		if ( ! empty( $this->active_bundle['remote_google_urls'] ) ) {
			echo '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
			echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
		}

		if ( ! empty( $this->active_bundle['preload_links'] ) && is_array( $this->active_bundle['preload_links'] ) ) {
			foreach ( $this->active_bundle['preload_links'] as $preload ) {
				if ( empty( $preload['href'] ) ) {
					continue;
				}
				printf(
					'<link rel="preload" href="%s" as="font" type="%s" crossorigin>' . "\n",
					esc_url( $preload['href'] ),
					esc_attr( $preload['type'] ?? 'font/woff2' )
				);
			}
		}
	}

	/**
	 * Enqueue remote Google Fonts (if any used) and compiled Khattat CSS file (or inline draft preview).
	 *
	 * @return void
	 */
	public function enqueue_styles() {
		if ( null === $this->active_bundle ) {
			return;
		}

		if ( ! empty( $this->active_bundle['remote_google_urls'] ) ) {
			foreach ( $this->active_bundle['remote_google_urls'] as $idx => $g_url ) {
				wp_enqueue_style(
					'khattat-google-font-' . (int) $idx,
					esc_url_raw( $g_url ),
					array(),
					null
				);
			}
		}

		if ( ! empty( $this->active_bundle['file_exists'] ) && ! empty( $this->active_bundle['file_url'] ) ) {
			wp_enqueue_style(
				'khattat-frontend',
				esc_url_raw( $this->active_bundle['file_url'] ),
				array(),
				sanitize_key( $this->active_bundle['hash'] )
			);
		} elseif ( ! empty( $this->active_bundle['inline_css'] ) ) {
			wp_register_style( 'khattat-frontend-inline', false, array(), KHATTAT_VERSION );
			wp_enqueue_style( 'khattat-frontend-inline' );
			wp_add_inline_style( 'khattat-frontend-inline', $this->active_bundle['inline_css'] );
		}
	}

	/**
	 * Render a minimal non-intrusive Live Preview indicator & BroadcastChannel sync listener
	 * ONLY during an authorized Separate Live Preview session.
	 *
	 * @return void
	 */
	public function maybe_render_preview_bridge() {
		if ( ! $this->is_live_preview ) {
			return;
		}

		$badge_text = __( 'پیش‌نمایش زنده خطاط (تغییرات هنوز نهایی نشده‌اند)', 'khattat' );
		?>
		<div id="khattat-preview-banner" style="position:fixed;bottom:16px;right:16px;z-index:999999;background:#1d2327;color:#fff;padding:8px 14px;border-radius:6px;font:12px/1.5 Tahoma,system-ui,sans-serif;box-shadow:0 4px 16px rgba(0,0,0,0.2);display:flex;align-items:center;gap:8px;direction:rtl;">
			<span style="width:8px;height:8px;border-radius:50%;background:#00a32a;display:inline-block;"></span>
			<span><?php echo esc_html( $badge_text ); ?></span>
		</div>
		<script>
		(function(){
			if (typeof BroadcastChannel !== 'undefined') {
				var ch = new BroadcastChannel('khattat_live_preview');
				ch.onmessage = function(ev) {
					if (ev && ev.data && ev.data.type === 'draft_updated') {
						window.location.reload();
					}
				};
			}
			// Preserve preview query params across internal navigation links in this preview window.
			document.addEventListener('click', function(e) {
				var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
				if (!a) return;
				try {
					var u = new URL(a.href, window.location.origin);
					if (u.origin === window.location.origin && !u.pathname.startsWith('/wp-admin')) {
						var cur = new URL(window.location.href);
						u.searchParams.set('khattat_preview', '1');
						if (cur.searchParams.get('khattat_nonce')) {
							u.searchParams.set('khattat_nonce', cur.searchParams.get('khattat_nonce'));
						}
						a.href = u.toString();
					}
				} catch (err) {}
			});
		})();
		</script>
		<?php
	}

	/**
	 * Verify whether current request is an authorized Separate Live Preview request.
	 *
	 * @return bool
	 */
	private function detect_authorized_preview() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['khattat_preview'] ) ) {
			return false;
		}
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce = isset( $_GET['khattat_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['khattat_nonce'] ) ) : '';
		return (bool) wp_verify_nonce( $nonce, 'khattat_frontend_preview_' . get_current_user_id() );
	}
}
