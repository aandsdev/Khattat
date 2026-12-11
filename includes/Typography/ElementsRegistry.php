<?php
/**
 * Registry of Maintainable Target Elements & CSS Selectors across WordPress,
 * WooCommerce, Gutenberg Block Editor (Frontend), and Elementor.
 *
 * @package AandsDev\Khattat\Typography
 */

namespace AandsDev\Khattat\Typography;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ElementsRegistry {

	/**
	 * Return all element groups with translated labels, descriptions, and maintainable CSS selectors.
	 *
	 * @return array
	 */
	public static function get_all_groups() {
		return array(
			'general'     => array(
				'title'    => __( 'عناصر عمومی سایت', 'khattat' ),
				'elements' => array(
					'body'        => array(
						'label'     => __( 'بدنه اصلی (Body)', 'khattat' ),
						'selectors' => array( '' ), // Maps directly to body.khattat-active
						'tag'       => 'div',
					),
					'paragraph'   => array(
						'label'     => __( 'پاراگراف‌ها (Paragraph)', 'khattat' ),
						'selectors' => array( 'p' ),
						'tag'       => 'p',
					),
					'h1'          => array(
						'label'     => __( 'تیتر اول (H1)', 'khattat' ),
						'selectors' => array( 'h1' ),
						'tag'       => 'h1',
					),
					'h2'          => array(
						'label'     => __( 'تیتر دوم (H2)', 'khattat' ),
						'selectors' => array( 'h2' ),
						'tag'       => 'h2',
					),
					'h3'          => array(
						'label'     => __( 'تیتر سوم (H3)', 'khattat' ),
						'selectors' => array( 'h3' ),
						'tag'       => 'h3',
					),
					'h4'          => array(
						'label'     => __( 'تیتر چهارم (H4)', 'khattat' ),
						'selectors' => array( 'h4' ),
						'tag'       => 'h4',
					),
					'h5'          => array(
						'label'     => __( 'تیتر پنجم (H5)', 'khattat' ),
						'selectors' => array( 'h5' ),
						'tag'       => 'h5',
					),
					'h6'          => array(
						'label'     => __( 'تیتر ششم (H6)', 'khattat' ),
						'selectors' => array( 'h6' ),
						'tag'       => 'h6',
					),
					'links'       => array(
						'label'     => __( 'لینک‌ها (Links)', 'khattat' ),
						'selectors' => array( 'a' ),
						'tag'       => 'a',
					),
					'buttons'     => array(
						'label'     => __( 'دکمه‌ها (Buttons)', 'khattat' ),
						'selectors' => array(
							'button',
							'input[type="button"]',
							'input[type="submit"]',
							'input[type="reset"]',
							'.wp-element-button',
							'.button',
						),
						'tag'       => 'button',
					),
					'inputs'      => array(
						'label'     => __( 'فیلدهای ورودی (Inputs)', 'khattat' ),
						'selectors' => array(
							'input[type="text"]',
							'input[type="email"]',
							'input[type="url"]',
							'input[type="password"]',
							'input[type="search"]',
							'input[type="number"]',
							'input[type="tel"]',
							'select',
						),
						'tag'       => 'input',
					),
					'textareas'   => array(
						'label'     => __( 'کادرهای متنی چندخطی (Textareas)', 'khattat' ),
						'selectors' => array( 'textarea' ),
						'tag'       => 'textarea',
					),
					'labels'      => array(
						'label'     => __( 'برچسب فرم‌ها (Labels)', 'khattat' ),
						'selectors' => array( 'label' ),
						'tag'       => 'label',
					),
					'lists'       => array(
						'label'     => __( 'فهرست‌ها (Lists)', 'khattat' ),
						'selectors' => array( 'ul', 'ol', 'li' ),
						'tag'       => 'ul',
					),
					'blockquotes' => array(
						'label'     => __( 'نقل‌قول‌ها (Blockquotes)', 'khattat' ),
						'selectors' => array( 'blockquote', 'blockquote p' ),
						'tag'       => 'blockquote',
					),
					'tables'      => array(
						'label'     => __( 'جداول (Tables)', 'khattat' ),
						'selectors' => array( 'table', 'th', 'td' ),
						'tag'       => 'table',
					),
				),
			),
			'woocommerce' => array(
				'title'    => __( 'عناصر فروشگاه ووکامرس (WooCommerce)', 'khattat' ),
				'elements' => array(
					'product_title'       => array(
						'label'     => __( 'عنوان محصول (Product Title)', 'khattat' ),
						'selectors' => array(
							'.woocommerce div.product .product_title',
							'.woocommerce ul.products li.product .woocommerce-loop-product__title',
							'.wc-block-grid__product-title',
							'.wp-block-post-title.wc-block-components-product-name',
						),
						'tag'       => 'h2',
					),
					'product_price'       => array(
						'label'     => __( 'قیمت محصول (Product Price)', 'khattat' ),
						'selectors' => array(
							'.woocommerce div.product p.price',
							'.woocommerce div.product span.price',
							'.woocommerce ul.products li.product .price',
							'.wc-block-components-product-price',
						),
						'tag'       => 'span',
					),
					'sale_price'          => array(
						'label'     => __( 'قیمت حراج / تخفیف (Sale Price)', 'khattat' ),
						'selectors' => array(
							'.woocommerce div.product p.price ins',
							'.woocommerce div.product span.price ins',
							'.woocommerce ul.products li.product .price ins',
							'.wc-block-components-product-price ins',
						),
						'tag'       => 'ins',
					),
					'product_description' => array(
						'label'     => __( 'توضیحات محصول (Product Description)', 'khattat' ),
						'selectors' => array(
							'.woocommerce-product-details__short-description',
							'.woocommerce-product-details__short-description p',
							'.woocommerce-Tabs-panel--description',
							'.woocommerce-Tabs-panel--description p',
						),
						'tag'       => 'p',
					),
					'product_categories'  => array(
						'label'     => __( 'دسته‌بندی‌های محصول (Product Categories)', 'khattat' ),
						'selectors' => array(
							'.woocommerce .product_meta .posted_in',
							'.woocommerce .product_meta .posted_in a',
							'.wc-block-product-categories-list-item a',
						),
						'tag'       => 'span',
					),
					'product_buttons'     => array(
						'label'     => __( 'دکمه‌های خرید ووکامرس (Product Buttons)', 'khattat' ),
						'selectors' => array(
							'.woocommerce a.button',
							'.woocommerce button.button',
							'.woocommerce input.button',
							'.woocommerce .single_add_to_cart_button',
							'.wc-block-components-button',
						),
						'tag'       => 'button',
					),
					'product_meta'        => array(
						'label'     => __( 'متای محصول (SKU, Tags, Meta)', 'khattat' ),
						'selectors' => array(
							'.woocommerce .product_meta',
							'.woocommerce .product_meta > span',
						),
						'tag'       => 'div',
					),
					'cart'                => array(
						'label'     => __( 'سبد خرید (Cart)', 'khattat' ),
						'selectors' => array(
							'.woocommerce-cart table.cart',
							'.woocommerce-cart .cart_totals',
							'.wc-block-cart',
						),
						'tag'       => 'div',
					),
					'checkout'            => array(
						'label'     => __( 'تسویه‌حساب (Checkout)', 'khattat' ),
						'selectors' => array(
							'.woocommerce-checkout form.checkout',
							'.woocommerce-checkout #order_review',
							'.wc-block-checkout',
						),
						'tag'       => 'div',
					),
				),
			),
			'builders'    => array(
				'title'    => __( 'المنتور، گوتنبرگ و ابزارک‌ها (Elementor, Gutenberg & Widgets)', 'khattat' ),
				'elements' => array(
					'gutenberg_post_title'     => array(
						'label'     => __( 'گوتنبرگ: عنوان نوشته / برگه', 'khattat' ),
						'selectors' => array( '.wp-block-post-title', '.entry-title' ),
						'tag'       => 'h1',
					),
					'gutenberg_heading'        => array(
						'label'     => __( 'گوتنبرگ: بلوک تیتر (Heading Block)', 'khattat' ),
						'selectors' => array( '.wp-block-heading' ),
						'tag'       => 'h2',
					),
					'gutenberg_paragraph'      => array(
						'label'     => __( 'گوتنبرگ: بلوک پاراگراف و محتوا', 'khattat' ),
						'selectors' => array( '.entry-content > p', 'p.has-background', 'p.has-text-color' ),
						'tag'       => 'p',
					),
					'gutenberg_button'         => array(
						'label'     => __( 'گوتنبرگ: بلوک دکمه (Button Block)', 'khattat' ),
						'selectors' => array( '.wp-block-button .wp-block-button__link' ),
						'tag'       => 'button',
					),
					'gutenberg_quote'          => array(
						'label'     => __( 'گوتنبرگ: بلوک نقل‌قول (Quote / Pullquote)', 'khattat' ),
						'selectors' => array( '.wp-block-quote', '.wp-block-quote p', '.wp-block-pullquote p' ),
						'tag'       => 'blockquote',
					),
					'gutenberg_navigation'     => array(
						'label'     => __( 'گوتنبرگ: بلوک فهرست ناوبری (Navigation)', 'khattat' ),
						'selectors' => array( '.wp-block-navigation .wp-block-navigation-item__content' ),
						'tag'       => 'a',
					),
					'wp_widgets'               => array(
						'label'     => __( 'ابزارک‌های وردپرس (Widgets & Sidebar)', 'khattat' ),
						'selectors' => array( '.widget', '.widget p', '.widget li', '.widget a', '.wp-block-widget-area' ),
						'tag'       => 'div',
					),
					'wp_widget_titles'         => array(
						'label'     => __( 'عنوان ابزارک‌ها (Widget Titles)', 'khattat' ),
						'selectors' => array( '.widget-title', '.widgettitle', '.widget h2', '.widget h3' ),
						'tag'       => 'h3',
					),
					'elementor_heading'        => array(
						'label'     => __( 'المنتور: ویجت عنوان (Heading Widget)', 'khattat' ),
						'selectors' => array( '.elementor-widget-heading .elementor-heading-title' ),
						'tag'       => 'h2',
					),
					'elementor_text_editor'    => array(
						'label'     => __( 'المنتور: ویجت ویرایشگر متن (Text Editor)', 'khattat' ),
						'selectors' => array( '.elementor-widget-text-editor', '.elementor-widget-text-editor p' ),
						'tag'       => 'p',
					),
					'elementor_button'         => array(
						'label'     => __( 'المنتور: ویجت دکمه (Button Widget)', 'khattat' ),
						'selectors' => array( '.elementor-widget-button .elementor-button', '.elementor-button' ),
						'tag'       => 'button',
					),
					'elementor_nav_menu'       => array(
						'label'     => __( 'المنتور: ویجت منوی ناوبری (Nav Menu)', 'khattat' ),
						'selectors' => array( '.elementor-nav-menu .elementor-item' ),
						'tag'       => 'a',
					),
					'elementor_icon_box'       => array(
						'label'     => __( 'المنتور: عنوان Icon Box و Image Box', 'khattat' ),
						'selectors' => array( '.elementor-icon-box-title', '.elementor-image-box-title' ),
						'tag'       => 'h3',
					),
					'elementor_accordion_tabs' => array(
						'label'     => __( 'المنتور: عنوان آکاردئون و تب‌ها', 'khattat' ),
						'selectors' => array( '.elementor-accordion .elementor-tab-title', '.elementor-tabs .elementor-tab-title' ),
						'tag'       => 'div',
					),
				),
			),
		);
	}

	/**
	 * Return allowed element keys for a specific group.
	 *
	 * @param string $group Group key ('general', 'woocommerce', 'builders').
	 * @return string[]
	 */
	public static function get_group_keys( $group ) {
		$all = self::get_all_groups();
		return isset( $all[ $group ]['elements'] ) ? array_keys( $all[ $group ]['elements'] ) : array();
	}
}
