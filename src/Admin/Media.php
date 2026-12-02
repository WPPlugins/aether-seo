<?php
/**
 * "Write alt text with AI" on images in the media library (modal and edit screen).
 *
 * @package AetherSEO
 */

namespace AetherSEO\Admin;

use AetherSEO\Ai\Assistant;
use AetherSEO\Core\Modules;

defined( 'ABSPATH' ) || exit;

class Media {

	public static function register() {
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'field' ), 20, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/** @return bool */
	private static function on() {
		return Modules::on( 'ai' ) && Assistant::ready();
	}

	public static function assets() {
		if ( ! self::on() || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		wp_enqueue_script( 'aether-seo-media', AETHER_SEO_URL . 'assets/admin/media.js', array( 'wp-api-fetch', 'wp-i18n' ), AETHER_SEO_VERSION, true );
		wp_set_script_translations( 'aether-seo-media', 'aether-seo' );
	}

	/**
	 * @param array    $fields Fields.
	 * @param \WP_Post $post   Attachment.
	 * @return array
	 */
	public static function field( $fields, $post ) {
		if ( ! self::on() || ! wp_attachment_is_image( $post ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $fields;
		}
		$fields['aether_alt'] = array(
			'label' => '',
			'input' => 'html',
			'html'  => '<button type="button" class="button button-small" data-aether-alt="' . esc_attr( $post->ID ) . '">' . esc_html__( 'Write alt text with AI', 'aether-seo' ) . '</button> <span class="aether-alt-status" aria-live="polite"></span>',
		);
		return $fields;
	}
}
