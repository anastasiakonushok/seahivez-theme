<?php

/**
 * Theme setup and feature support.
 *
 * @package seahivez-theme
 */

/**
 * Sets up theme defaults and registers support for various WordPress features.
 */
function seahivez_theme_setup()
{
	load_theme_textdomain('seahivez-theme', get_template_directory() . '/languages');

	add_theme_support('automatic-feed-links');
	add_theme_support('title-tag');
	add_theme_support('post-thumbnails');
	add_theme_support('responsive-embeds');

	add_theme_support(
		'html5',
		array(
			'search-form',
			'comment-form',
			'comment-list',
			'gallery',
			'caption',
			'style',
			'script',
		)
	);

	add_theme_support(
		'custom-logo',
		array(
			'height'      => 80,
			'width'       => 240,
			'flex-width'  => true,
			'flex-height' => true,
		)
	);

	add_theme_support('customize-selective-refresh-widgets');

	add_image_size('seahivez-hero', 1920, 1080, true);
	add_image_size('seahivez-card', 800, 600, true);
	add_image_size('seahivez-gallery', 600, 600, true);
}
add_action('after_setup_theme', 'seahivez_theme_setup');

/**
 * Set the content width in pixels.
 *
 * @global int $content_width
 */
function seahivez_theme_content_width()
{
	$GLOBALS['content_width'] = apply_filters('seahivez_theme_content_width', 1280);
}
add_action('after_setup_theme', 'seahivez_theme_content_width', 0);

/**
 * Register widget area.
 */
function seahivez_theme_widgets_init()
{
	register_sidebar(
		array(
			'name'          => esc_html__('Sidebar', 'seahivez-theme'),
			'id'            => 'sidebar-1',
			'description'   => esc_html__('Add widgets here.', 'seahivez-theme'),
			'before_widget' => '<section id="%1$s" class="widget %2$s">',
			'after_widget'  => '</section>',
			'before_title'  => '<h2 class="widget-title">',
			'after_title'   => '</h2>',
		)
	);
}
add_action('widgets_init', 'seahivez_theme_widgets_init');

/**
 * Returns a safe asset version based on file modification time.
 *
 * @param string $relative_path Path relative to the theme root.
 * @return string
 */
function seahivez_get_asset_version($relative_path)
{
	$file_path = get_theme_file_path($relative_path);

	if (file_exists($file_path)) {
		return (string) filemtime($file_path);
	}

	return defined('SEAHIVEZ_VERSION') ? SEAHIVEZ_VERSION : '1.0.0';
}

/**
 * Homepage experiences section URL.
 *
 * @return string
 */
function seahivez_get_experiences_url()
{
	return home_url('/#experiences');
}

/**
 * Primary booking CTA URL — package selection on the homepage.
 *
 * @return string
 */
function seahivez_get_booking_url()
{
	return seahivez_get_experiences_url();
}

/**
 * Legacy booking page URL.
 *
 * @return string
 */
function seahivez_get_booking_page_url()
{
	$booking_page = get_page_by_path('booking');

	if ($booking_page instanceof WP_Post) {
		return get_permalink($booking_page);
	}

	return home_url('/booking/');
}

/**
 * Normalize legacy booking page links to the homepage experiences section.
 *
 * @param string $url Raw CTA URL.
 * @return string
 */
function seahivez_normalize_booking_cta_url( $url )
{
	$url = (string) $url;

	if ( '' === $url ) {
		return $url;
	}

	$path = wp_parse_url( $url, PHP_URL_PATH );

	if ( is_string( $path ) && '/booking' === untrailingslashit( $path ) ) {
		return seahivez_get_experiences_url();
	}

	return $url;
}

/**
 * Create required theme pages when missing.
 */
function seahivez_ensure_theme_pages()
{
	$pages_version = '4';

	$pages = array(
		'faq' => array(
			'post_title'    => 'FAQ',
			'page_template' => 'page-faq.php',
		),
		'checkout' => array(
			'post_title'    => 'Checkout',
			'page_template' => 'page-checkout.php',
		),
	);

	$all_present = true;

	foreach ($pages as $slug => $page_data) {
		$existing = get_page_by_path($slug);

		if (! ($existing instanceof WP_Post) || 'publish' !== $existing->post_status) {
			$all_present = false;
			break;
		}
	}

	if ($all_present && get_option('seahivez_theme_pages_version') === $pages_version) {
		return;
	}

	foreach ($pages as $slug => $page_data) {
		$existing = get_page_by_path($slug);

		if ($existing instanceof WP_Post) {
			if ('publish' !== $existing->post_status) {
				wp_update_post(
					array(
						'ID'          => $existing->ID,
						'post_status' => 'publish',
					)
				);
			}

			if (! empty($page_data['page_template'])) {
				$current_template = get_page_template_slug($existing->ID);

				if ($current_template !== $page_data['page_template']) {
					update_post_meta($existing->ID, '_wp_page_template', $page_data['page_template']);
				}
			}

			continue;
		}

		$page_id = wp_insert_post(
			array(
				'post_title'  => $page_data['post_title'],
				'post_name'   => $slug,
				'post_status' => 'publish',
				'post_type'   => 'page',
			),
			true
		);

		if (is_wp_error($page_id) || ! $page_id) {
			continue;
		}

		if (! empty($page_data['page_template'])) {
			update_post_meta($page_id, '_wp_page_template', $page_data['page_template']);
		}
	}

	update_option('seahivez_theme_pages_version', $pages_version);
}
add_action('init', 'seahivez_ensure_theme_pages', 1);
