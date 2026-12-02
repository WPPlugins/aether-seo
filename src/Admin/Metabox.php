<?php
/**
 * The editor box (classic and block editor): snippet preview, focus
 * keyphrase, title and description, live SEO and GEO checks, robots,
 * canonical, schema and social fields.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Admin;

use AetherSEO\Core\Modules;
use AetherSEO\Core\Options;
use AetherSEO\Frontend\Schema;

defined( 'ABSPATH' ) || exit;

class Metabox {

	/** Post meta the box edits: key => sanitize callback. */
	const FIELDS = array(
		'_aether_title'            => 'text',
		'_aether_desc'             => 'textarea',
		'_aether_focus'            => 'text',
		'_aether_focus_related'    => 'text',
		'_aether_canonical'        => 'url',
		'_aether_noindex'          => 'robots',
		'_aether_nofollow'         => 'flag',
		'_aether_cornerstone'      => 'flag',
		'_aether_primary_category' => 'int',
		'_aether_page_type'        => 'text',
		'_aether_article_type'     => 'text',
		'_aether_og_title'         => 'text',
		'_aether_og_desc'          => 'textarea',
		'_aether_og_image'         => 'url',
		'_aether_tw_title'         => 'text',
		'_aether_tw_desc'          => 'textarea',
	);

	/** Fields on the Advanced tab (role manager: aether_seo_advanced). */
	const ADVANCED = array( '_aether_canonical', '_aether_noindex', '_aether_nofollow', '_aether_cornerstone', '_aether_primary_category', '_aether_page_type', '_aether_article_type' );

	public static function register() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'init', array( __CLASS__, 'register_meta' ), 20 );
	}

	/** @return string[] Post types that get the box. */
	public static function post_types() {
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		return (array) apply_filters( 'aether_seo_post_types', $types );
	}

	/** Expose the fields in the REST API (edit context) for headless sites. */
	public static function register_meta() {
		foreach ( self::FIELDS as $key => $type ) {
			register_post_meta(
				'',
				$key,
				array(
					'type'          => 'int' === $type ? 'integer' : 'string',
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => function ( $allowed, $meta_key, $post_id ) {
						return current_user_can( 'edit_post', $post_id );
					},
				)
			);
		}
	}

	public static function add() {
		if ( ! Modules::on( 'head' ) && ! Modules::on( 'analysis' ) ) {
			return;
		}
		foreach ( self::post_types() as $type ) {
			add_meta_box( 'aether-seo', __( 'Aether SEO', 'aether-seo' ), array( __CLASS__, 'render' ), $type, 'normal', 'high', array( '__back_compat_meta_box' => false ) );
		}
	}

	/**
	 * @param string $hook Admin page.
	 */
	public static function assets( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, self::post_types(), true ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'aether-seo-admin', AETHER_SEO_URL . 'assets/admin/admin.css', array(), AETHER_SEO_VERSION );
		wp_enqueue_script( 'aether-seo-metabox', AETHER_SEO_URL . 'assets/admin/metabox.js', array( 'wp-api-fetch', 'wp-i18n' ), AETHER_SEO_VERSION, true );
		wp_set_script_translations( 'aether-seo-metabox', 'aether-seo' );
		wp_localize_script(
			'aether-seo-metabox',
			'aetherSeoBox',
			array(
				'postId'   => (int) get_the_ID(),
				'analysis' => Modules::on( 'analysis' ),
				'ai'       => Modules::on( 'ai' ) && \AetherSEO\Ai\Assistant::ready(),
				'aiUrl'    => admin_url( 'admin.php?page=aether-seo-settings&tab=ai' ),
				'sep'      => \AetherSEO\Core\Vars::separator(),
			)
		);
	}

	/**
	 * @param \WP_Post $post Post.
	 */
	public static function render( $post ) {
		wp_nonce_field( 'aether_seo_box', 'aether_seo_box_nonce' );
		$v      = array();
		foreach ( array_keys( self::FIELDS ) as $key ) {
			$v[ $key ] = (string) get_post_meta( $post->ID, $key, true );
		}
		$set    = Options::pt( $post->post_type );
		$type   = get_post_type_object( $post->post_type );
		$robots   = $v['_aether_noindex'];
		$advanced = current_user_can( 'aether_seo_advanced' );
		$label  = $type ? $type->labels->singular_name : '';
		?>
		<div class="aether-box" data-aether-box>
			<div class="aether-tabs" role="tablist">
				<button type="button" role="tab" class="aether-tab is-active" data-tab="seo" aria-selected="true"><?php esc_html_e( 'SEO', 'aether-seo' ); ?> <span class="aether-pill" data-score="seo">–</span></button>
				<button type="button" role="tab" class="aether-tab" data-tab="geo" aria-selected="false"><?php esc_html_e( 'GEO', 'aether-seo' ); ?> <span class="aether-pill" data-score="geo">–</span></button>
				<button type="button" role="tab" class="aether-tab" data-tab="read" aria-selected="false"><?php esc_html_e( 'Readability', 'aether-seo' ); ?> <span class="aether-pill" data-score="read">–</span></button>
				<button type="button" role="tab" class="aether-tab" data-tab="social" aria-selected="false"><?php esc_html_e( 'Social', 'aether-seo' ); ?></button>
				<?php if ( $advanced ) : ?>
					<button type="button" role="tab" class="aether-tab" data-tab="advanced" aria-selected="false"><?php esc_html_e( 'Advanced', 'aether-seo' ); ?></button>
				<?php endif; ?>
				<?php
				/**
				 * More editor box tabs (the premium build adds Schema): print <button class="aether-tab" data-tab="…">.
				 *
				 * @param \WP_Post $post Post.
				 */
				do_action( 'aether_seo_metabox_tabs', $post );
				?>
				<?php if ( Modules::on( 'speed' ) ) : ?>
					<button type="button" role="tab" class="aether-tab" data-tab="speed" aria-selected="false"><?php esc_html_e( 'Speed', 'aether-seo' ); ?></button>
				<?php endif; ?>
			</div>

			<div class="aether-panel is-active" data-panel="seo" role="tabpanel">
				<div class="aether-snippet" aria-live="polite">
					<div class="aether-snippet__url" data-preview="url"><?php echo esc_html( get_permalink( $post ) ); ?></div>
					<div class="aether-snippet__title" data-preview="title"></div>
					<div class="aether-snippet__desc" data-preview="desc"></div>
				</div>
				<p class="aether-field">
					<label for="aether-focus"><?php esc_html_e( 'Focus keyphrase', 'aether-seo' ); ?></label>
					<input type="text" id="aether-focus" name="aether[_aether_focus]" value="<?php echo esc_attr( $v['_aether_focus'] ); ?>" class="widefat" />
				</p>
				<p class="aether-field">
					<label for="aether-related"><?php esc_html_e( 'Related keyphrases', 'aether-seo' ); ?></label>
					<input type="text" id="aether-related" name="aether[_aether_focus_related]" value="<?php echo esc_attr( $v['_aether_focus_related'] ); ?>" class="widefat" />
					<span class="description"><?php esc_html_e( 'Up to four, separated by commas: synonyms and other phrases this page should rank for.', 'aether-seo' ); ?></span>
				</p>
				<p class="aether-field">
					<label for="aether-title"><?php esc_html_e( 'SEO title', 'aether-seo' ); ?> <span class="aether-count" data-count="aether-title" data-max="60"></span></label>
					<input type="text" id="aether-title" name="aether[_aether_title]" value="<?php echo esc_attr( $v['_aether_title'] ); ?>" class="widefat" placeholder="<?php echo esc_attr( $set['title'] ); ?>" />
					<span class="description">
						<?php
						/* translators: %s: template variables, e.g. %title% %sep% %sitename%. */
						echo esc_html( sprintf( __( 'Leave empty to use the template. Variables like %s work here.', 'aether-seo' ), '%title% %sep% %sitename%' ) );
						?>
					</span>
				</p>
				<p class="aether-field">
					<label for="aether-desc"><?php esc_html_e( 'Meta description', 'aether-seo' ); ?> <span class="aether-count" data-count="aether-desc" data-max="160"></span></label>
					<textarea id="aether-desc" name="aether[_aether_desc]" rows="3" class="widefat" placeholder="<?php echo esc_attr( $set['desc'] ); ?>"><?php echo esc_textarea( $v['_aether_desc'] ); ?></textarea>
				</p>
				<div class="aether-ai" data-ai hidden>
					<button type="button" class="button" data-ai-meta><?php esc_html_e( 'Suggest title and description with AI', 'aether-seo' ); ?></button>
					<div class="aether-ai__out" data-ai-out></div>
				</div>
				<div class="aether-checks" data-checks="seo"></div>
			</div>

			<div class="aether-panel" data-panel="geo" role="tabpanel" hidden>
				<p class="description"><?php esc_html_e( 'How easily AI engines (ChatGPT, Perplexity, Gemini, Google AI Overviews) can quote and cite this page.', 'aether-seo' ); ?></p>
				<div class="aether-answer" data-answer hidden>
					<button type="button" class="button" data-answer-run><?php esc_html_e( 'Preview the AI answer', 'aether-seo' ); ?></button>
					<span class="description"><?php esc_html_e( 'See the question this page answers, what an AI engine would say from it and the passage it would quote.', 'aether-seo' ); ?></span>
					<div class="aether-answer__out" data-answer-out aria-live="polite"></div>
				</div>
				<div class="aether-checks" data-checks="geo"></div>
			</div>

			<div class="aether-panel" data-panel="read" role="tabpanel" hidden>
				<p class="description"><?php esc_html_e( 'How easy the page is to read. Plain, well-paced writing keeps readers on the page and is easier for AI engines to quote.', 'aether-seo' ); ?></p>
				<div class="aether-checks" data-checks="read"></div>
			</div>

			<div class="aether-panel" data-panel="social" role="tabpanel" hidden>
				<p class="description"><?php esc_html_e( 'Shown when the page is shared. Empty fields use the SEO title, description and featured image.', 'aether-seo' ); ?></p>
				<div class="aether-share" aria-hidden="true">
					<div class="aether-share__card aether-share__card--fb">
						<p class="aether-share__label"><?php esc_html_e( 'Facebook, LinkedIn', 'aether-seo' ); ?></p>
						<div class="aether-share__img" data-social="image"></div>
						<div class="aether-share__body">
							<div class="aether-share__host" data-social="host"></div>
							<div class="aether-share__title" data-social="title"></div>
							<div class="aether-share__desc" data-social="desc"></div>
						</div>
					</div>
					<div class="aether-share__card aether-share__card--x">
						<p class="aether-share__label"><?php esc_html_e( 'X (Twitter)', 'aether-seo' ); ?></p>
						<div class="aether-share__img" data-social="image"></div>
						<div class="aether-share__body">
							<div class="aether-share__title" data-social="tw_title"></div>
							<div class="aether-share__desc" data-social="tw_desc"></div>
							<div class="aether-share__host" data-social="host"></div>
						</div>
					</div>
				</div>
				<p class="aether-field">
					<label for="aether-og-title"><?php esc_html_e( 'Social title', 'aether-seo' ); ?></label>
					<input type="text" id="aether-og-title" name="aether[_aether_og_title]" value="<?php echo esc_attr( $v['_aether_og_title'] ); ?>" class="widefat" />
				</p>
				<p class="aether-field">
					<label for="aether-og-desc"><?php esc_html_e( 'Social description', 'aether-seo' ); ?></label>
					<textarea id="aether-og-desc" name="aether[_aether_og_desc]" rows="2" class="widefat"><?php echo esc_textarea( $v['_aether_og_desc'] ); ?></textarea>
				</p>
				<p class="aether-field">
					<label for="aether-og-image"><?php esc_html_e( 'Social image', 'aether-seo' ); ?></label>
					<span class="aether-media">
						<input type="text" inputmode="url" id="aether-og-image" name="aether[_aether_og_image]" value="<?php echo esc_attr( $v['_aether_og_image'] ); ?>" class="widefat" placeholder="https://" />
						<button type="button" class="button" data-media="aether-og-image"><?php esc_html_e( 'Choose image', 'aether-seo' ); ?></button>
					</span>
					<span class="description"><?php esc_html_e( '1200 × 630 pixels works everywhere.', 'aether-seo' ); ?></span>
				</p>
				<p class="aether-field">
					<label for="aether-tw-title"><?php esc_html_e( 'X (Twitter) title', 'aether-seo' ); ?></label>
					<input type="text" id="aether-tw-title" name="aether[_aether_tw_title]" value="<?php echo esc_attr( $v['_aether_tw_title'] ); ?>" class="widefat" />
				</p>
				<p class="aether-field">
					<label for="aether-tw-desc"><?php esc_html_e( 'X (Twitter) description', 'aether-seo' ); ?></label>
					<textarea id="aether-tw-desc" name="aether[_aether_tw_desc]" rows="2" class="widefat"><?php echo esc_textarea( $v['_aether_tw_desc'] ); ?></textarea>
				</p>
			</div>

			<?php if ( Modules::on( 'speed' ) ) : ?>
				<div class="aether-panel" data-panel="speed" role="tabpanel" hidden>
					<?php if ( 'publish' === $post->post_status ) : ?>
						<div class="aether-speed" data-aether-speed data-post="<?php echo esc_attr( $post->ID ); ?>" data-last="<?php echo esc_attr( wp_json_encode( array_map( array( '\AetherSEO\Speed\Speed', 'with_fixes' ), \AetherSEO\Speed\PageSpeed::last( $post->ID ) ) ) ); ?>">
							<div class="aether-speed__form">
								<button type="button" class="button" data-speed-run><?php esc_html_e( 'Test this page on mobile and desktop', 'aether-seo' ); ?></button>
							</div>
							<div class="aether-speed__out" data-speed-out aria-live="polite"></div>
						</div>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Publish the page to test its speed: Google can only test public pages.', 'aether-seo' ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php
			/**
			 * More editor box panels: print <div class="aether-panel" data-panel="…" hidden>.
			 *
			 * @param \WP_Post $post Post.
			 */
			do_action( 'aether_seo_metabox_panels', $post );
			if ( ! $advanced ) {
				echo '</div>';
				return;
			}
			?>
			<div class="aether-panel" data-panel="advanced" role="tabpanel" hidden>
				<p class="aether-field">
					<label for="aether-noindex"><?php esc_html_e( 'Search engines', 'aether-seo' ); ?></label>
					<select id="aether-noindex" name="aether[_aether_noindex]">
						<option value="" <?php selected( $robots, '' ); ?>>
							<?php
							/* translators: 1: post type name, 2: index or noindex. */
							echo esc_html( sprintf( __( 'Default for %1$s (%2$s)', 'aether-seo' ), $label, empty( $set['noindex'] ) ? __( 'index', 'aether-seo' ) : __( 'noindex', 'aether-seo' ) ) );
							?>
						</option>
						<option value="index" <?php selected( $robots, 'index' ); ?>><?php esc_html_e( 'Show in search results (index)', 'aether-seo' ); ?></option>
						<option value="1" <?php selected( $robots, '1' ); ?>><?php esc_html_e( 'Keep out of search results (noindex)', 'aether-seo' ); ?></option>
					</select>
					<span class="description"><?php esc_html_e( 'Noindexed pages are also left out of the sitemap and llms.txt.', 'aether-seo' ); ?></span>
				</p>
				<p class="aether-field aether-field--check">
					<label><input type="checkbox" name="aether[_aether_nofollow]" value="1" <?php checked( $v['_aether_nofollow'], '1' ); ?> /> <?php esc_html_e( 'Ask search engines not to follow links on this page (nofollow)', 'aether-seo' ); ?></label>
				</p>
				<p class="aether-field aether-field--check">
					<label><input type="checkbox" name="aether[_aether_cornerstone]" value="1" <?php checked( $v['_aether_cornerstone'], '1' ); ?> /> <?php esc_html_e( 'Cornerstone content: one of the most important pages on the site (listed first in llms.txt)', 'aether-seo' ); ?></label>
				</p>
				<p class="aether-field">
					<label for="aether-canonical"><?php esc_html_e( 'Canonical URL', 'aether-seo' ); ?></label>
					<input type="text" inputmode="url" id="aether-canonical" name="aether[_aether_canonical]" value="<?php echo esc_attr( $v['_aether_canonical'] ); ?>" class="widefat" placeholder="<?php echo esc_attr( get_permalink( $post ) ); ?>" />
					<span class="description"><?php esc_html_e( 'Only when this content is a copy of another page.', 'aether-seo' ); ?></span>
				</p>
				<?php self::primary_category( $post, (int) $v['_aether_primary_category'] ); ?>
				<p class="aether-field">
					<label for="aether-page-type"><?php esc_html_e( 'Page type (schema)', 'aether-seo' ); ?></label>
					<select id="aether-page-type" name="aether[_aether_page_type]">
						<option value=""><?php esc_html_e( 'Web page (default)', 'aether-seo' ); ?></option>
						<?php
						$pages = array(
							'AboutPage'   => __( 'About page', 'aether-seo' ),
							'ContactPage' => __( 'Contact page', 'aether-seo' ),
							'FAQPage'     => __( 'FAQ page', 'aether-seo' ),
							'QAPage'      => __( 'Q&A page', 'aether-seo' ),
							'ItemPage'    => __( 'Item page', 'aether-seo' ),
							'ProfilePage' => __( 'Profile page', 'aether-seo' ),
							'CollectionPage' => __( 'Collection page', 'aether-seo' ),
							'MedicalWebPage' => __( 'Medical page', 'aether-seo' ),
						);
						foreach ( $pages as $value => $name ) {
							echo '<option value="' . esc_attr( $value ) . '" ' . selected( $v['_aether_page_type'], $value, false ) . '>' . esc_html( $name ) . '</option>';
						}
						?>
					</select>
				</p>
				<p class="aether-field">
					<label for="aether-article-type"><?php esc_html_e( 'Article type (schema)', 'aether-seo' ); ?></label>
					<select id="aether-article-type" name="aether[_aether_article_type]">
						<option value=""><?php esc_html_e( 'Default', 'aether-seo' ); ?></option>
						<?php
						foreach ( Schema::ARTICLE_TYPES as $value ) {
							$name = 'none' === $value ? __( 'None (no article schema)', 'aether-seo' ) : $value;
							echo '<option value="' . esc_attr( $value ) . '" ' . selected( $v['_aether_article_type'], $value, false ) . '>' . esc_html( $name ) . '</option>';
						}
						?>
					</select>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Primary category select for posts in more than one category.
	 *
	 * @param \WP_Post $post    Post.
	 * @param int      $current Saved term ID.
	 */
	private static function primary_category( $post, $current ) {
		if ( ! is_object_in_taxonomy( $post->post_type, 'category' ) ) {
			return;
		}
		$cats = get_the_category( $post->ID );
		if ( count( $cats ) < 2 ) {
			return;
		}
		echo '<p class="aether-field"><label for="aether-primary-cat">' . esc_html__( 'Primary category', 'aether-seo' ) . '</label><select id="aether-primary-cat" name="aether[_aether_primary_category]"><option value="">' . esc_html__( 'First category', 'aether-seo' ) . '</option>';
		foreach ( $cats as $cat ) {
			echo '<option value="' . esc_attr( $cat->term_id ) . '" ' . selected( $current, $cat->term_id, false ) . '>' . esc_html( $cat->name ) . '</option>';
		}
		/* translators: %s: the %category% variable. */
		$help = sprintf( __( 'Used in breadcrumbs, in %s and in the URL when the permalink contains it.', 'aether-seo' ), '%category%' );
		echo '</select><span class="description">' . esc_html( $help ) . '</span></p>';
	}

	/**
	 * @param int      $post_id Post.
	 * @param \WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['aether_seo_box_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['aether_seo_box_nonce'] ) ), 'aether_seo_box' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['aether'] ) && is_array( $_POST['aether'] ) ? wp_unslash( $_POST['aether'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitized below.
		$advanced = current_user_can( 'aether_seo_advanced' );
		foreach ( self::FIELDS as $key => $type ) {
			if ( ! $advanced && in_array( $key, self::ADVANCED, true ) ) {
				continue; // Not on this user's screen: keep what is saved.
			}
			$value = isset( $in[ $key ] ) ? self::clean( $in[ $key ], $type ) : '';
			if ( '' === $value || ( 'int' === $type && 0 === $value ) ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
	}

	/**
	 * @param mixed  $value Raw.
	 * @param string $type  Field type.
	 * @return string|int
	 */
	public static function clean( $value, $type ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		switch ( $type ) {
			case 'textarea':
				return sanitize_textarea_field( $value );
			case 'url':
				// A shortcode that prints the URL is kept as written; it is rendered on output.
				return \AetherSEO\Core\Text::clean_or_shortcode( $value, 'esc_url_raw' );
			case 'flag':
				return '1' === $value ? '1' : '';
			case 'robots':
				return in_array( $value, array( '1', 'index' ), true ) ? $value : '';
			case 'int':
				return absint( $value );
		}
		return sanitize_text_field( $value );
	}
}
