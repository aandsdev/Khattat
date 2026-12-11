<?php
/**
 * Khattat WordPress Admin Shell Template.
 *
 * @package AandsDev\Khattat
 * @var bool $is_rtl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dir_attr   = $is_rtl ? 'rtl' : 'ltr';
$wrap_class = $is_rtl ? 'wrap khattat-wrap is-rtl' : 'wrap khattat-wrap is-ltr';
?>
<div id="khattat-admin-root" class="<?php echo esc_attr( $wrap_class ); ?>" dir="<?php echo esc_attr( $dir_attr ); ?>">
	<style id="khattat-preview-fontfaces"></style>
	<style id="khattat-preview-scoped-rules"></style>

	<header class="khattat-topbar">
		<div class="khattat-brand">
			<img src="<?php echo esc_url( KHATTAT_PLUGIN_URL . 'assets/images/khattat-icon.svg' ); ?>" alt="Khattat" width="36" height="36" class="khattat-logo" />
			<div class="khattat-brand-text">
				<div class="khattat-title-row">
					<h1 class="khattat-heading"><?php esc_html_e( 'خطاط (Khattat)', 'khattat' ); ?></h1>
					<span class="khattat-badge khattat-badge-version">v<?php echo esc_html( KHATTAT_VERSION ); ?></span>
					<span class="khattat-badge khattat-badge-free"><?php esc_html_e( '۱۰۰٪ رایگان', 'khattat' ); ?></span>
				</div>
				<p class="khattat-subtitle">
					<?php esc_html_e( 'مدیریت جامع فونت، تایپوگرافی و رنگ‌بندی وردپرس — محصولی از', 'khattat' ); ?>
					<a href="https://dev.aandsglobal.com" target="_blank" rel="noopener noreferrer">A&amp;S Software Development Team</a>
				</p>
			</div>
		</div>

		<div class="khattat-topbar-actions">
			<span id="khattat-dirty-indicator" class="khattat-dirty-pill" hidden>
				<?php esc_html_e( 'تغییرات ذخیره‌نشده', 'khattat' ); ?>
			</span>
			<button type="button" id="khattat-btn-live-preview" class="button button-secondary">
				<?php esc_html_e( 'پیش‌نمایش زنده سایت', 'khattat' ); ?>
			</button>
			<button type="button" id="khattat-btn-save-global" class="button button-primary">
				<?php esc_html_e( 'ذخیره تنظیمات', 'khattat' ); ?>
			</button>
		</div>
	</header>

	<div id="khattat-notice-area" class="khattat-notice-area" aria-live="polite"></div>

	<div class="khattat-layout">
		<nav class="khattat-nav" id="khattat-sidebar-nav" aria-label="<?php esc_attr_e( 'بخش‌های خطاط', 'khattat' ); ?>"></nav>
		<main class="khattat-main" id="khattat-main-panel">
			<div class="khattat-loading">
				<span class="spinner is-active"></span>
				<span><?php esc_html_e( 'در حال بارگذاری پنل خطاط...', 'khattat' ); ?></span>
			</div>
		</main>
	</div>

	<div id="khattat-modal-backdrop" class="khattat-modal-backdrop" hidden>
		<div class="khattat-modal" role="dialog" aria-modal="true" aria-labelledby="khattat-modal-title">
			<div class="khattat-modal-header">
				<h2 id="khattat-modal-title"></h2>
				<button type="button" id="khattat-modal-close" class="button-link khattat-modal-close" aria-label="<?php esc_attr_e( 'بستن', 'khattat' ); ?>">&times;</button>
			</div>
			<div id="khattat-modal-body" class="khattat-modal-body"></div>
			<div id="khattat-modal-footer" class="khattat-modal-footer"></div>
		</div>
	</div>
</div>
