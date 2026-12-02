<?php
/**
 * SEO fields on category, tag and custom taxonomy edit screens.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Admin;

use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;

defined( 'ABSPATH' ) || exit;

class Terms {

	const FIELDS = array(
		'_aether_title'     => 'text',
		'_aether_desc'      => 'textarea',
		'_aether_noindex'   => 'robots',
		'_aether_canonical' => 'url',
		'_aether_og_image'  => 'url',
	);

	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'hooks' ) );
	}

	public static function hooks() {
		if ( ! Modules::on( 'head' ) ) {
			return;
		}
		foreach ( get_taxonomies( array( 'public' => true ) ) as $tax ) {
			add_action( $tax . '_edit_form', array( __CLASS__, 'render' ), 20, 2 );
			add_action( 'edited_' . $tax, array( __CLASS__, 'save' ) );
		}
	}

	/**
	 * @param \WP_Term $term     Term.
	 * @param string   $taxonomy Taxonomy.
	 */
	public static function render( $term, $taxonomy ) {
		$set = Options::tax( $taxonomy );
		$v   = array();
		foreach ( array_keys( self::FIELDS ) as $key ) {
			$v[ $key ] = (string) get_term_meta( $term->term_id, $key, true );
		}
		wp_nonce_field( 'aether_seo_term', 'aether_seo_term_nonce' );
		?>
		<h2><?php esc_html_e( 'Aether SEO', 'aether-seo' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="aether-term-title"><?php esc_html_e( 'SEO title', 'aether-seo' ); ?></label></th>
				<td><input type="text" id="aether-term-title" name="aether_term[_aether_title]" value="<?php echo esc_attr( $v['_aether_title'] ); ?>" class="large-text" placeholder="<?php echo esc_attr( $set['title'] ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="aether-term-desc"><?php esc_html_e( 'Meta description', 'aether-seo' ); ?></label></th>
				<td><textarea id="aether-term-desc" name="aether_term[_aether_desc]" rows="3" class="large-text" placeholder="<?php echo esc_attr( $set['desc'] ); ?>"><?php echo esc_textarea( $v['_aether_desc'] ); ?></textarea></td>
			</tr>
			<tr>
				<th scope="row"><label for="aether-term-noindex"><?php esc_html_e( 'Search engines', 'aether-seo' ); ?></label></th>
				<td>
					<select id="aether-term-noindex" name="aether_term[_aether_noindex]">
						<option value="" <?php selected( $v['_aether_noindex'], '' ); ?>><?php echo esc_html( empty( $set['noindex'] ) ? __( 'Default (index)', 'aether-seo' ) : __( 'Default (noindex)', 'aether-seo' ) ); ?></option>
						<option value="index" <?php selected( $v['_aether_noindex'], 'index' ); ?>><?php esc_html_e( 'Show in search results (index)', 'aether-seo' ); ?></option>
						<option value="1" <?php selected( $v['_aether_noindex'], '1' ); ?>><?php esc_html_e( 'Keep out of search results (noindex)', 'aether-seo' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="aether-term-canonical"><?php esc_html_e( 'Canonical URL', 'aether-seo' ); ?></label></th>
				<td><input type="text" inputmode="url" id="aether-term-canonical" name="aether_term[_aether_canonical]" value="<?php echo esc_attr( $v['_aether_canonical'] ); ?>" class="large-text" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="aether-term-image"><?php esc_html_e( 'Social image URL', 'aether-seo' ); ?></label></th>
				<td><input type="text" inputmode="url" id="aether-term-image" name="aether_term[_aether_og_image]" value="<?php echo esc_attr( $v['_aether_og_image'] ); ?>" class="large-text" placeholder="https://" /></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * @param int $term_id Term.
	 */
	public static function save( $term_id ) {
		if ( ! isset( $_POST['aether_seo_term_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['aether_seo_term_nonce'] ) ), 'aether_seo_term' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$in = isset( $_POST['aether_term'] ) && is_array( $_POST['aether_term'] ) ? wp_unslash( $_POST['aether_term'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field.
		foreach ( self::FIELDS as $key => $type ) {
			$value = isset( $in[ $key ] ) ? Metabox::clean( $in[ $key ], $type ) : '';
			if ( '' === $value ) {
				delete_term_meta( $term_id, $key );
			} else {
				update_term_meta( $term_id, $key, $value );
			}
		}
	}
}
