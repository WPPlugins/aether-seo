<?php
/**
 * Autoloader and hook wiring. Each module registers its own hooks and checks
 * Modules::on() itself, so a switched-off module costs nothing at runtime.
 *
 * @package AetherSEO
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	function ( $class ) {
		if ( 0 !== strpos( $class, 'AetherSEO\\' ) ) {
			return;
		}
		$file = AETHER_SEO_PATH . 'src/' . str_replace( '\\', '/', substr( $class, 10 ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

/*
 * Public helpers for themes and other plugins. Themes with their own SEO
 * fallback can check function_exists( 'aether_seo_active' ) and step aside.
 */

/** @return bool True while the plugin is loaded. */
function aether_seo_active() {
	return true;
}

/**
 * Meta description, as printed in the page head.
 *
 * @param int|\WP_Post|null $post A post, or null for the current page.
 * @return string Plain text, not escaped.
 */
function aether_seo_description( $post = null ) {
	if ( null === $post ) {
		$ctx = \AetherSEO\Core\Context::current();
		return (string) $ctx['desc'];
	}
	$post = get_post( $post );
	return $post ? \AetherSEO\Core\Context::description( $post ) : '';
}

/** Print the breadcrumb trail. */
function aether_seo_breadcrumbs() {
	echo wp_kses_post( \AetherSEO\Frontend\Breadcrumbs::shortcode() );
}

\AetherSEO\Core\Install::register();
\AetherSEO\Core\Router::register();
\AetherSEO\Frontend\Head::register();
\AetherSEO\Frontend\Schema::register();
\AetherSEO\Frontend\Breadcrumbs::register();
\AetherSEO\Frontend\SiteShortcode::register();
\AetherSEO\Sitemaps\Sitemaps::register();
\AetherSEO\Llms\Llms::register();
\AetherSEO\Robots\Robots::register();
\AetherSEO\Redirects\Redirects::register();
\AetherSEO\Redirects\RegexRedirects::register();
\AetherSEO\Analysis\Scores::register();
\AetherSEO\Analysis\Builders::register();
\AetherSEO\Rest\Controller::register();
\AetherSEO\Speed\Speed::register();
\AetherSEO\Speed\SpeedFixes::register();
\AetherSEO\Core\Roles::register();
\AetherSEO\Core\Staging::register();
\AetherSEO\Redirects\NotFound::register();
\AetherSEO\Blocks\Blocks::register();
\AetherSEO\Indexing\IndexNow::register();
\AetherSEO\Compat\Multilingual::register();
\AetherSEO\Links\Links::register();
\AetherSEO\Traffic\AiTraffic::register();
\AetherSEO\Markdown\Markdown::register();
\AetherSEO\Abilities\Abilities::register();
\AetherSEO\Frontend\AdminBar::register();
\AetherSEO\Admin\Csv::register();
\AetherSEO\Cli\Commands::register();

if ( is_admin() ) {
	\AetherSEO\Admin\Admin::register();
	\AetherSEO\Admin\Metabox::register();
	\AetherSEO\Admin\Terms::register();
	\AetherSEO\Admin\Columns::register();
	\AetherSEO\Admin\Media::register();
	\AetherSEO\Admin\Notices::register();
	\AetherSEO\Admin\BulkEditor::register();
	\AetherSEO\Admin\Setup::register();
}

// Premium build only: src/Pro/ is left out of the WordPress.org build.
if ( class_exists( '\AetherSEO\Pro\Pro' ) ) {
	\AetherSEO\Pro\Pro::register();
}
