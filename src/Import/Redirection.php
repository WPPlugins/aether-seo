<?php
/**
 * The Redirection plugin (by John Godley): URL rules from its
 * redirection_items table. Only simple URL matches move over (redirects and
 * 410s); login, referrer, IP and other conditional rules have no equivalent.
 *
 * @package AetherSEO
 */

namespace AetherSEO\Import;

defined( 'ABSPATH' ) || exit;

class Redirection extends Source {

	public function name() {
		return 'Redirection';
	}

	public function plugin_file() {
		return 'redirection/redirection.php';
	}

	public function active() {
		return defined( 'REDIRECTION_VERSION' );
	}

	protected function post_keys() {
		return array();
	}

	public function count_posts() {
		return 0;
	}

	public function post_ids( $offset, $limit ) {
		return array();
	}

	public function post_values( $post_id ) {
		return array();
	}

	public function has_settings() {
		return false;
	}

	public function import_settings() {
		return 0;
	}

	public function count_terms() {
		return 0;
	}

	public function term_values( $offset, $limit ) {
		return array();
	}

	/** @return string Table, or '' when it does not exist. */
	private function table() {
		global $wpdb;
		$table = $wpdb->prefix . 'redirection_items';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- schema check.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ? $table : '';
	}

	public function count_redirects() {
		global $wpdb;
		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table name checked above.
		return $table ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'enabled' AND match_type = 'url' AND action_type IN ('url','error')", $table ) ) : 0;
	}

	public function redirects( $offset, $limit ) {
		global $wpdb;
		$table = $this->table();
		if ( ! $table ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table name checked above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT url, regex, action_type, action_code, action_data FROM %i WHERE status = 'enabled' AND match_type = 'url' AND action_type IN ('url','error') ORDER BY id ASC LIMIT %d, %d", $table, (int) $offset, (int) $limit ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$code = (int) $row->action_code;
			if ( 'error' === $row->action_type ) {
				if ( 410 !== $code ) {
					continue; // A 404 rule just repeats WordPress's own answer.
				}
				$target = '';
			} else {
				$data   = maybe_unserialize( $row->action_data );
				$target = is_array( $data ) ? ( isset( $data['url'] ) ? (string) $data['url'] : '' ) : (string) $data;
				if ( '' === $target ) {
					continue;
				}
			}
			$regex = ! empty( $row->regex );
			$out[] = array(
				'source' => $regex ? (string) $row->url : '/' . ltrim( (string) strtok( (string) $row->url, '?' ), '/' ),
				'target' => $target,
				'code'   => in_array( $code, array( 301, 302, 307, 308, 410 ), true ) ? ( 308 === $code ? 301 : $code ) : 301,
				'type'   => $regex ? 'regex' : 'exact',
			);
		}
		return $out;
	}
}
