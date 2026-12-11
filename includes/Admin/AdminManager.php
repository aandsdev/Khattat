<?php
/**
 * WordPress Admin Menu, Scoped Asset Enqueueing, and Bilingual UI Strings Provider.
 *
 * Never loads CSS or JS on any WordPress Admin page other than Khattat's own screen,
 * and never alters WordPress Admin typography.
 *
 * @package AandsDev\Khattat\Admin
 */

namespace AandsDev\Khattat\Admin;

use AandsDev\Khattat\API\RestController;
use AandsDev\Khattat\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AdminManager {

	/**
	 * Admin page hook suffix.
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Initialize admin hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scoped_assets' ) );
		add_filter( 'plugin_action_links_' . KHATTAT_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Register top-level Khattat menu in WordPress Admin.
	 *
	 * @return void
	 */
	public function register_menu() {
		$icon_svg = 'data:image/svg+xml;base64,' . base64_encode(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#a7aaad" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7V4h16v3"/><path d="M9 20h6"/><path d="M12 4v16"/></svg>'
		);

		$this->hook_suffix = add_menu_page(
			__( 'خطاط — مدیریت تایپوگرافی و فونت', 'khattat' ),
			__( 'خطاط (Khattat)', 'khattat' ),
			'manage_options',
			'khattat',
			array( $this, 'render_admin_page' ),
			$icon_svg,
			59
		);
	}

	/**
	 * Add quick Settings link in Plugins table.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function add_plugin_action_links( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=khattat' ) ),
			esc_html__( 'تنظیمات خطاط', 'khattat' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Enqueue Khattat admin CSS & JS STRICTLY on Khattat's own admin page (`toplevel_page_khattat`).
	 *
	 * @param string $hook Current admin screen hook.
	 * @return void
	 */
	public function enqueue_scoped_assets( $hook ) {
		if ( empty( $this->hook_suffix ) || $hook !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'khattat-admin',
			KHATTAT_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			KHATTAT_VERSION
		);

		wp_enqueue_script(
			'khattat-admin',
			KHATTAT_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			KHATTAT_VERSION,
			true
		);

		wp_localize_script(
			'khattat-admin',
			'KhattatData',
			array(
				'restUrl' => esc_url_raw( rest_url( 'khattat/v1' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'state'   => RestController::build_full_state(),
				'i18n'    => self::get_i18n_dictionary(),
			)
		);
	}

	/**
	 * Render Khattat admin application template.
	 *
	 * @return void
	 */
	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'شما مجوز دسترسی به این صفحه را ندارید.', 'khattat' ) );
		}

		$is_rtl = Plugin::is_ui_rtl();
		require KHATTAT_PLUGIN_DIR . 'templates/admin-app.php';
	}

	/**
	 * Complete translatable UI dictionary using standard WordPress i18n functions.
	 * Zero hardcoded untranslatable UI text in JS!
	 *
	 * @return array<string, string>
	 */
	public static function get_i18n_dictionary() {
		return array(
			'plugin_title'            => __( 'خطاط (Khattat)', 'khattat' ),
			'plugin_subtitle'         => __( 'مدیریت جامع فونت، تایپوگرافی، استخراج هوشمند فونت و رنگ‌بندی وردپرس', 'khattat' ),
			'free_badge'              => __( '۱۰۰٪ رایگان و متن‌باز', 'khattat' ),
			'by_developer'            => __( 'توسعه‌یافته توسط A&S Software Development Team', 'khattat' ),
			'save_changes'            => __( 'ذخیره تنظیمات', 'khattat' ),
			'saving'                  => __( 'در حال ذخیره...', 'khattat' ),
			'unsaved_changes'         => __( 'تغییرات ذخیره‌نشده دارید', 'khattat' ),
			'live_preview_window'     => __( 'پیش‌نمایش زنده سایت', 'khattat' ),
			'opening_preview'         => __( 'در حال آماده‌سازی پیش‌نمایش...', 'khattat' ),

			// Navigation Sections (11 Mandatory Sections).
			'nav_dashboard'           => __( 'پیشخوان', 'khattat' ),
			'nav_font_library'        => __( 'کتابخانه فونت‌ها', 'khattat' ),
			'nav_google_fonts'        => __( 'فونت‌های گوگل', 'khattat' ),
			'nav_upload_font'         => __( 'آپلود فونت', 'khattat' ),
			'nav_font_extractor'      => __( 'استخراج فونت', 'khattat' ),
			'nav_typography'          => __( 'تایپوگرافی', 'khattat' ),
			'nav_colors'              => __( 'رنگ‌بندی', 'khattat' ),
			'nav_custom_selectors'    => __( 'سلکتورهای سفارشی', 'khattat' ),
			'nav_responsive'          => __( 'تنظیمات واکنش‌گرا', 'khattat' ),
			'nav_performance'         => __( 'عملکرد و کش', 'khattat' ),
			'nav_general'             => __( 'تنظیمات عمومی', 'khattat' ),

			// Dashboard.
			'dash_welcome_title'      => __( 'به خطاط خوش آمدید', 'khattat' ),
			'dash_welcome_desc'       => __( 'تمام فونت‌ها، تایپوگرافی عناصر عمومی، ووکامرس، المنتور، گوتنبرگ و رنگ‌های سایت را بدون نوشتن حتی یک خط کد مدیریت کنید. تغییرات فقط روی بخش کاربری (Frontend) اعمال می‌شوند و محیط مدیریت وردپرس دست‌نخورده باقی می‌ماند.', 'khattat' ),
			'dash_stat_families'      => __( 'خانواده فونت در کتابخانه', 'khattat' ),
			'dash_stat_used'          => __( 'فونت فعال در سایت', 'khattat' ),
			'dash_stat_selectors'     => __( 'سلکتور سفارشی', 'khattat' ),
			'dash_stat_cache'         => __( 'حجم فایل CSS بهینه', 'khattat' ),
			'dash_quick_actions'      => __( 'دسترسی سریع', 'khattat' ),
			'dash_action_google'      => __( 'افزودن از Google Fonts', 'khattat' ),
			'dash_action_upload'      => __( 'آپلود فونت اختصاصی', 'khattat' ),
			'dash_action_extract'     => __( 'استخراج فونت از سایت دیگر', 'khattat' ),
			'dash_action_typo'        => __( 'تنظیم تایپوگرافی سایت', 'khattat' ),
			'dash_about_title'        => __( 'اطلاعات محصول و توسعه‌دهنده', 'khattat' ),
			'dash_version'            => __( 'نسخه افزونه', 'khattat' ),
			'dash_developer'          => __( 'توسعه‌دهنده', 'khattat' ),
			'dash_website'            => __( 'وب‌سایت رسمی', 'khattat' ),
			'dash_repository'         => __( 'مخزن رسمی GitHub', 'khattat' ),
			'dash_license'            => __( 'مدل انتشار', 'khattat' ),
			'dash_license_val'        => __( 'کاملاً رایگان، بدون تبلیغات، بدون محدودیت و بدون ارسال اطلاعات (Telemetry-Free)', 'khattat' ),

			// Font Library.
			'lib_search_placeholder'  => __( 'جست‌وجوی نام خانواده فونت...', 'khattat' ),
			'lib_filter_source'       => __( 'منبع فونت', 'khattat' ),
			'lib_source_all'          => __( 'همه منابع', 'khattat' ),
			'lib_source_google'       => __( 'Google Fonts', 'khattat' ),
			'lib_source_upload'       => __( 'آپلود اختصاصی', 'khattat' ),
			'lib_source_extracted'    => __( 'استخراج‌شده', 'khattat' ),
			'lib_filter_family'       => __( 'همه خانواده‌ها', 'khattat' ),
			'lib_filter_weight'       => __( 'همه وزن‌ها', 'khattat' ),
			'lib_filter_style'        => __( 'همه سبک‌ها', 'khattat' ),
			'lib_filter_format'       => __( 'همه فرمت‌ها', 'khattat' ),
			'lib_empty'               => __( 'هنوز فونتی در کتابخانه ثبت نشده است. از بخش فونت‌های گوگل، آپلود فونت یا استخراج فونت استفاده کنید.', 'khattat' ),
			'lib_variable_badge'      => __( 'Variable Font', 'khattat' ),
			'lib_hosting_local'       => __( 'میزبانی روی هاست (Local)', 'khattat' ),
			'lib_hosting_remote'      => __( 'بارگذاری از منبع اصلی (Remote)', 'khattat' ),
			'lib_variants_count'      => __( 'وزن و سبک ثبت‌شده', 'khattat' ),
			'lib_in_use'              => __( 'در حال استفاده در تنظیمات', 'khattat' ),
			'lib_unused'              => __( 'استفاده‌نشده', 'khattat' ),
			'lib_btn_edit'            => __( 'ویرایش و فایل‌ها', 'khattat' ),
			'lib_btn_usage'           => __( 'محل‌های استفاده', 'khattat' ),
			'lib_btn_delete'          => __( 'حذف فونت', 'khattat' ),
			'lib_edit_modal_title'    => __( 'مدیریت خانواده فونت و وزن‌ها', 'khattat' ),
			'lib_family_name'         => __( 'نام خانواده فونت', 'khattat' ),
			'lib_fallback_stack'      => __( 'فونت جایگزین (Fallback)', 'khattat' ),
			'lib_notes'               => __( 'یادداشت / منبع', 'khattat' ),
			'lib_preload_col'         => __( 'Preload در Head', 'khattat' ),
			'lib_delete_variant'      => __( 'حذف این وزن', 'khattat' ),
			'lib_usage_modal_title'   => __( 'محل‌های استفاده فونت در تنظیمات خطاط', 'khattat' ),
			'lib_usage_none'          => __( 'این فونت هم‌اکنون در هیچ‌یک از بخش‌های تایپوگرافی یا سلکتورهای سفارشی انتخاب نشده است.', 'khattat' ),
			'lib_smart_del_title'     => __( 'هشدار حذف هوشمند فونت', 'khattat' ),
			'lib_smart_del_confirm'   => __( 'تأیید نهایی و حذف کامل فونت', 'khattat' ),
			'lib_confirm_simple_del'  => __( 'آیا از حذف این فونت از کتابخانه خطاط اطمینان دارید؟', 'khattat' ),

			// Google Fonts.
			'gf_search_placeholder'   => __( 'جست‌وجوی فونت در Google Fonts (مثلاً Vazirmatn, Rubik, Inter, Lora)...', 'khattat' ),
			'gf_subset_all'           => __( 'همه زبان‌ها', 'khattat' ),
			'gf_subset_arabic'        => __( 'فارسی / عربی', 'khattat' ),
			'gf_subset_latin'         => __( 'لاتین (انگلیسی)', 'khattat' ),
			'gf_configure_add'        => __( 'انتخاب وزن‌ها و افزودن به کتابخانه', 'khattat' ),
			'gf_already_added'        => __( 'در کتابخانه موجود است (افزودن/به‌روزرسانی وزن)', 'khattat' ),
			'gf_modal_title'          => __( 'افزودن فونت از Google Fonts', 'khattat' ),
			'gf_select_weights'       => __( 'وزن‌های موردنیاز را انتخاب کنید:', 'khattat' ),
			'gf_select_styles'        => __( 'سبک‌های موردنیاز:', 'khattat' ),
			'gf_hosting_method'       => __( 'روش بارگذاری فونت:', 'khattat' ),
			'gf_host_local_title'     => __( 'Local Hosting (پیشنهادی — دانلود و ذخیره روی هاست وردپرس)', 'khattat' ),
			'gf_host_local_desc'      => __( 'فقط فایل‌های وزن و سبک انتخاب‌شده دریافت و روی سرور شما ذخیره می‌شوند تا سرعت و حریم خصوصی حفظ شود.', 'khattat' ),
			'gf_host_remote_title'    => __( 'Remote Loading (بارگذاری مستقیم از سرورهای Google Fonts)', 'khattat' ),
			'gf_host_remote_desc'     => __( 'استایل CSS2 مستقیماً از CDN گوگل فراخوانی می‌شود.', 'khattat' ),
			'gf_btn_add_now'          => __( 'افزودن فونت به کتابخانه', 'khattat' ),
			'gf_adding'               => __( 'در حال دریافت و ثبت فونت...', 'khattat' ),

			// Upload Font.
			'up_title'                => __( 'آپلود فونت اختصاصی', 'khattat' ),
			'up_desc'                 => __( 'فایل‌های فونت استاندارد WOFF2، WOFF یا TTF را بارگذاری کنید. برای افزودن چندین وزن به یک خانواده، نام خانواده فونت را یکسان وارد نمایید.', 'khattat' ),
			'up_family_placeholder'   => __( 'مثال: IRANSansX یا Dana یا MyCustomFont', 'khattat' ),
			'up_weight_label'         => __( 'وزن فونت (Font Weight)', 'khattat' ),
			'up_weight_variable'      => __( 'Variable Range (100 900 — تشخیص خودکار محورهای فونت متغیر)', 'khattat' ),
			'up_style_label'          => __( 'سبک فونت (Font Style)', 'khattat' ),
			'up_file_label'           => __( 'انتخاب فایل فونت (WOFF2, WOFF, TTF — حداکثر ۱۵ مگابایت)', 'khattat' ),
			'up_preload_label'        => __( 'فعال‌سازی Preload برای این فایل فونت در تگ <head>', 'khattat' ),
			'up_live_preview'         => __( 'پیش‌نمایش فایل انتخاب‌شده پیش از ثبت نهایی:', 'khattat' ),
			'up_submit'               => __( 'آپلود و ثبت در کتابخانه', 'khattat' ),
			'up_uploading'            => __( 'در حال اعتبارسنجی باینری و ذخیره فونت...', 'khattat' ),

			// Font Extractor.
			'ex_title'                => __( 'سیستم هوشمند استخراج فونت (Font Extractor)', 'khattat' ),
			'ex_desc'                 => __( 'آدرس یک صفحه وب یا فایل CSS خارجی را وارد کنید تا خطاط تعریف‌های @font-face را استخراج کرده و فونت‌های واقعاً استفاده‌شده در DOM صفحه را از فونت‌های صرفاً تعریف‌شده تفکیک کند.', 'khattat' ),
			'ex_mode_page'            => __( 'بررسی آدرس صفحه وب (Page URL — تحلیل HTML، DOM و CSS)', 'khattat' ),
			'ex_mode_css'             => __( 'بررسی مستقیم فایل استایل (CSS URL — استخراج @font-face)', 'khattat' ),
			'ex_url_placeholder'      => __( 'https://example.com یا https://example.com/assets/fonts.css', 'khattat' ),
			'ex_btn_analyze'          => __( 'شروع تحلیل و استخراج فونت‌ها', 'khattat' ),
			'ex_analyzing'            => __( 'در حال تحلیل امن صفحه، استایل‌ها و درخت DOM...', 'khattat' ),
			'ex_tab_used'             => __( 'فونت‌های استفاده‌شده (Used Fonts)', 'khattat' ),
			'ex_tab_defined'          => __( 'تمام فونت‌های تعریف‌شده (Defined Fonts)', 'khattat' ),
			'ex_tab_unused'           => __( 'تعریف‌شده بدون شواهد استفاده در DOM', 'khattat' ),
			'ex_col_select'           => __( 'انتخاب', 'khattat' ),
			'ex_col_family'           => __( 'خانواده فونت', 'khattat' ),
			'ex_col_weight_style'     => __( 'وزن / سبک', 'khattat' ),
			'ex_col_format'           => __( 'فرمت', 'khattat' ),
			'ex_col_status'           => __( 'وضعیت دسترسی و استفاده', 'khattat' ),
			'ex_col_source'           => __( 'آدرس فایل و منبع', 'khattat' ),
			'ex_col_method'           => __( 'روش افزودن به کتابخانه', 'khattat' ),
			'ex_method_local'         => __( 'Download & Host Locally (ذخیره روی هاست)', 'khattat' ),
			'ex_method_remote'        => __( 'Use Original Source (بارگذاری از منبع اصلی)', 'khattat' ),
			'ex_import_selected'      => __( 'افزودن موارد انتخاب‌شده به کتابخانه', 'khattat' ),
			'ex_importing'            => __( 'در حال پردازش و افزودن فونت‌های انتخابی...', 'khattat' ),
			'ex_limitations_title'    => __( 'گزارش شفافیت و محدودیت‌های تحلیل فنی', 'khattat' ),
			'ex_matched_selectors'    => __( 'سلکتورهای منطبق در DOM:', 'khattat' ),
			'ex_matched_elements'     => __( 'تعداد عناصر منطبق:', 'khattat' ),
			'ex_select_all'           => __( 'انتخاب همه موارد قابل واردسازی', 'khattat' ),
			'ex_no_fonts_found'       => __( 'در این گروه فونتی یافت نشد.', 'khattat' ),

			// Typography & Responsive Switcher.
			'tier_default'            => __( 'پیش‌فرض (همه دستگاه‌ها)', 'khattat' ),
			'tier_desktop'            => __( 'دسکتاپ', 'khattat' ),
			'tier_tablet'             => __( 'تبلت', 'khattat' ),
			'tier_mobile'             => __( 'موبایل', 'khattat' ),
			'prop_font_family'        => __( 'خانواده فونت', 'khattat' ),
			'prop_inherit_theme'      => __( '— پیش‌فرض قالب / ارث‌بری —', 'khattat' ),
			'prop_font_size'          => __( 'اندازه فونت (مثال: 16px یا 1.1rem)', 'khattat' ),
			'prop_font_weight'        => __( 'وزن فونت', 'khattat' ),
			'prop_font_style'         => __( 'سبک فونت', 'khattat' ),
			'prop_line_height'        => __( 'فاصله خطوط (مثال: 1.8 یا 28px)', 'khattat' ),
			'prop_letter_spacing'     => __( 'فاصله حروف (مثال: 0px یا -0.5px)', 'khattat' ),
			'prop_text_decoration'    => __( 'تزئین متن', 'khattat' ),
			'prop_text_transform'     => __( 'تبدیل حروف لاتین', 'khattat' ),
			'prop_variable_axes'      => __( 'محورهای اختصاصی Variable Font', 'khattat' ),
			'prop_clear_element'      => __( 'پاک‌کردن تنظیمات این عنصر در این دستگاه', 'khattat' ),
			'inline_preview_title'    => __( 'پیش‌نمایش زنده داخلی (Inline Live Preview)', 'khattat' ),

			// Colors.
			'color_placeholder'       => __( '#2271b1 یا rgba(34,113,177,0.9)', 'khattat' ),
			'color_clear'             => __( 'پاک‌کردن', 'khattat' ),

			// Custom Selectors.
			'cs_title'                => __( 'مدیریت سلکتورهای سفارشی CSS', 'khattat' ),
			'cs_desc'                 => __( 'هر بخش دلخواه از قالب یا افزونه‌ها را با وارد کردن Selector استاندارد هدف بگیرید و از طریق کنترل‌های ساختاریافته خطاط (شامل حالت‌های عادی، Hover و Focus) استایل‌دهی کنید.', 'khattat' ),
			'cs_add_new'              => __( '+ افزودن سلکتور سفارشی جدید', 'khattat' ),
			'cs_label_field'          => __( 'عنوان راهنما (اختیاری)', 'khattat' ),
			'cs_selector_field'       => __( 'CSS Selector (مثال: .product-title یا #main-content p)', 'khattat' ),
			'cs_enabled'              => __( 'فعال', 'khattat' ),
			'cs_disabled'             => __( 'غیرفعال', 'khattat' ),
			'cs_state_normal'         => __( 'حالت عادی (Normal)', 'khattat' ),
			'cs_state_hover'          => __( 'حالت هاور (:hover)', 'khattat' ),
			'cs_state_focus'          => __( 'حالت فوکوس (:focus)', 'khattat' ),
			'cs_text_color'           => __( 'رنگ متن (Color)', 'khattat' ),
			'cs_bg_color'             => __( 'رنگ پس‌زمینه (Background)', 'khattat' ),
			'cs_border_color'         => __( 'رنگ کادر (Border Color)', 'khattat' ),
			'cs_preview_hint'         => __( 'پیش‌نمایش تعاملی سلکتور (ماوس را روی کادر ببرید یا کلیک کنید تا Hover و Focus را ببینید):', 'khattat' ),
			'cs_empty'                => __( 'هنوز هیچ سلکتور سفارشی ثبت نشده است.', 'khattat' ),

			// Responsive Settings.
			'resp_title'              => __( 'تنظیمات نقاط شکست واکنش‌گرا (Breakpoints)', 'khattat' ),
			'resp_desc'               => __( 'تنظیمات سطح Default برای تمام دستگاه‌ها پایه است. در صورتی که برای Desktop، Tablet یا Mobile مقدار اختصاصی وارد کنید، فقط در همان بازه نمایشگر جایگزین مقدار پایه می‌شود.', 'khattat' ),
			'resp_mobile_max'         => __( 'حداکثر عرض موبایل (px) — پیش‌فرض: 767', 'khattat' ),
			'resp_tablet_range'       => __( 'بازه عرض تبلت (px) — حداکثر تبلت (پیش‌فرض: 1024)', 'khattat' ),
			'resp_desktop_min'        => __( 'حداقل عرض دسکتاپ (محاسبه خودکار بدون شکاف)', 'khattat' ),
			'resp_active_rules'       => __( 'خلاصه قوانین واکنش‌گرای ثبت‌شده', 'khattat' ),

			// Performance & Cache.
			'perf_title'              => __( 'بهینه‌سازی عملکرد و مدیریت کش CSS', 'khattat' ),
			'perf_cache_file'         => __( 'ذخیره CSS تولیدشده در فایل ایستا (uploads/khattat/css/khattat-frontend.css)', 'khattat' ),
			'perf_minify'             => __( 'فشرده‌سازی خودکار کدهای CSS تولیدشده (Minify)', 'khattat' ),
			'perf_only_used'          => __( 'عدم بارگذاری فونت‌های استفاده‌نشده در Frontend (بهینه‌سازی مصرف پهنای باند)', 'khattat' ),
			'perf_font_display'       => __( 'سیاست نمایش فونت هنگام بارگذاری (font-display)', 'khattat' ),
			'perf_status_card'        => __( 'وضعیت فعلی کش و خروجی Frontend', 'khattat' ),
			'perf_purge_btn'          => __( 'پاک‌سازی دستی کش و بازتولید فایل CSS', 'khattat' ),
			'perf_purging'            => __( 'در حال بازتولید کش...', 'khattat' ),
			'perf_file_status'        => __( 'وضعیت فایل CSS', 'khattat' ),
			'perf_file_ready'         => __( 'فعال و ذخیره‌شده', 'khattat' ),
			'perf_file_empty'         => __( 'هنوز استایل سفارشی ثبت نشده است', 'khattat' ),
			'perf_last_built'         => __( 'آخرین زمان تولید', 'khattat' ),
			'perf_active_families'    => __( 'فونت‌های بارگذاری‌شده در Frontend', 'khattat' ),
			'perf_preload_count'      => __( 'تعداد فایل‌های دارای Preload', 'khattat' ),

			// General Settings.
			'gen_language'            => __( 'زبان رابط کاربری خطاط', 'khattat' ),
			'gen_lang_fa'             => __( 'فارسی (پیش‌فرض — راست‌به‌چپ RTL)', 'khattat' ),
			'gen_lang_en'             => __( 'English (چپ‌به‌راست LTR)', 'khattat' ),
			'gen_enable_frontend'     => __( 'فعال‌بودن اعمال استایل‌های خطاط روی Frontend سایت', 'khattat' ),
			'gen_sample_fa'           => __( 'متن نمونه پیش‌نمایش فارسی', 'khattat' ),
			'gen_sample_en'           => __( 'متن نمونه پیش‌نمایش انگلیسی', 'khattat' ),
			'gen_backup_title'        => __( 'برون‌ریزی، درون‌ریزی و بازنشانی تنظیمات', 'khattat' ),
			'gen_export_btn'          => __( 'دریافت فایل پشتیبان تنظیمات (Export JSON)', 'khattat' ),
			'gen_import_btn'          => __( 'درون‌ریزی تنظیمات از فایل JSON (Import)', 'khattat' ),
			'gen_reset_btn'           => __( 'بازنشانی تمام تنظیمات به پیش‌فرض', 'khattat' ),
			'gen_reset_confirm'       => __( 'آیا مطمئن هستید که می‌خواهید تمام تنظیمات تایپوگرافی، رنگ و سلکتورها بازنشانی شوند؟ (فونت‌های کتابخانه حفظ می‌شوند)', 'khattat' ),
			'gen_uninstall_title'     => __( 'سیاست حفظ اطلاعات هنگام حذف افزونه (Uninstall)', 'khattat' ),
			'gen_uninstall_label'     => __( 'حذف کامل تمام تنظیمات، جدول کتابخانه و فایل‌های فونت متعلق به خطاط هنگام حذف کامل (Uninstall) افزونه از وردپرس', 'khattat' ),
			'gen_uninstall_hint'      => __( 'توجه: در هنگام غیرفعال‌سازی موقت (Deactivate)، اطلاعات شما هیچ‌گاه حذف نمی‌شوند. همچنین هیچ اطلاعاتی به سرورهای خارجی یا توسعه‌دهنده ارسال نمی‌گردد.', 'khattat' ),

			// Common Buttons & Messages.
			'btn_close'               => __( 'بستن', 'khattat' ),
			'btn_cancel'              => __( 'انصراف', 'khattat' ),
			'btn_save'                => __( 'ذخیره', 'khattat' ),
			'btn_delete'              => __( 'حذف', 'khattat' ),
			'btn_search'              => __( 'جست‌وجو', 'khattat' ),
			'col_section'             => __( 'بخش', 'khattat' ),
			'col_element'             => __( 'عنصر', 'khattat' ),
			'col_device'              => __( 'دستگاه', 'khattat' ),
			'col_weight'              => __( 'وزن', 'khattat' ),
			'col_style'               => __( 'سبک', 'khattat' ),
			'col_format'              => __( 'فرمت', 'khattat' ),
			'col_file'                => __( 'فایل', 'khattat' ),
			'col_default_size'        => __( 'اندازه پایه (Default)', 'khattat' ),
			'col_desktop_size'        => __( 'اندازه دسکتاپ', 'khattat' ),
			'col_tablet_size'         => __( 'اندازه تبلت', 'khattat' ),
			'col_mobile_size'         => __( 'اندازه موبایل', 'khattat' ),
			'msg_font_deleted'        => __( 'فونت با موفقیت از کتابخانه حذف شد.', 'khattat' ),
			'msg_select_one_font'     => __( 'لطفاً حداقل یک فونت را برای افزودن انتخاب کنید.', 'khattat' ),
			'lbl_weights_unit'        => __( 'وزن', 'khattat' ),
			'lbl_file_link'           => __( 'مشاهده فایل', 'khattat' ),
			'lbl_source_prefix'       => __( 'منبع:', 'khattat' ),
			'error_network'           => __( 'خطا در ارتباط با سرور وردپرس.', 'khattat' ),
		);
	}
}
