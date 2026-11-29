<?php
/**
 * Classifies every account into three groups.
 *
 * PROTETTI  never touched: Administrators, Editors and any role that can edit
 *           others' posts, anyone with at least one published/scheduled/private
 *           item, the current user, users bound to a Young MCP token.
 * SPAM      safe to delete in bulk: no role or only Subscriber, no content of
 *           any kind (posts, pages, media, drafts) and no approved comment.
 * CONTROLLO everything else (e.g. Contributors with only pending or draft
 *           posts): listed one by one, deleted only if ticked by hand.
 *
 * The same rules are re-checked on every single account right before deletion.
 */

defined( 'ABSPATH' ) || exit;

class Young_Utenti_Scan {

	const SPAM      = 'spam';
	const CONTROLLO = 'controllo';
	const PROTETTO  = 'protetto';

	/** Capabilities that make an account untouchable. */
	const PROTECTED_CAPS = array( 'manage_options', 'edit_others_posts', 'promote_users', 'delete_users' );

	/** Statuses that count as "content online" (account protected). */
	const LIVE_STATUSES = array( 'publish', 'future', 'private' );

	/**
	 * @return array{users: array, counts: array}
	 */
	public static function run() {
		global $wpdb;

		$cap_key = $wpdb->get_blog_prefix() . 'capabilities';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT u.ID, u.user_login, u.user_email, u.user_url, u.user_registered, u.display_name, m.meta_value AS caps
				 FROM {$wpdb->users} u
				 LEFT JOIN {$wpdb->usermeta} m ON m.user_id = u.ID AND m.meta_key = %s
				 ORDER BY u.ID",
				$cap_key
			),
			ARRAY_A
		);

		$live_in = "'" . implode( "','", self::LIVE_STATUSES ) . "'";
		$posts   = $wpdb->get_results(
			"SELECT post_author AS id,
			        SUM(post_status IN ($live_in)) AS live,
			        SUM(post_status = 'pending') AS pending,
			        SUM(post_status = 'draft') AS draft,
			        COUNT(*) AS total
			 FROM {$wpdb->posts}
			 WHERE post_type <> 'revision' AND post_author > 0
			 GROUP BY post_author",
			OBJECT_K
		);

		$comments = $wpdb->get_results(
			"SELECT user_id AS id, COUNT(*) AS n
			 FROM {$wpdb->comments}
			 WHERE user_id > 0 AND comment_approved = '1'
			 GROUP BY user_id",
			OBJECT_K
		);
		// phpcs:enable

		$protected_roles = self::protected_roles();
		$token_owners    = self::token_owners();
		$me              = get_current_user_id();

		$users  = array();
		$counts = array( self::SPAM => 0, self::CONTROLLO => 0, self::PROTETTO => 0 );

		foreach ( (array) $rows as $row ) {
			$id    = (int) $row['ID'];
			$caps  = maybe_unserialize( $row['caps'] );
			$caps  = is_array( $caps ) ? array_keys( array_filter( $caps ) ) : array();
			$p     = isset( $posts[ $id ] ) ? $posts[ $id ] : null;
			$stats = array(
				'live'     => $p ? (int) $p->live : 0,
				'pending'  => $p ? (int) $p->pending : 0,
				'draft'    => $p ? (int) $p->draft : 0,
				'total'    => $p ? (int) $p->total : 0,
				'comments' => isset( $comments[ $id ] ) ? (int) $comments[ $id ]->n : 0,
			);

			$group = self::classify( $id, $caps, $stats, $protected_roles, $token_owners, $me );
			++$counts[ $group ];

			$users[] = array(
				'id'         => $id,
				'login'      => $row['user_login'],
				'email'      => $row['user_email'],
				'name'       => $row['display_name'],
				'url'        => $row['user_url'],
				'registered' => $row['user_registered'],
				'roles'      => $caps,
				'group'      => $group,
			) + $stats;
		}

		return array(
			'users'  => $users,
			'counts' => $counts,
		);
	}

	private static function classify( $id, array $caps, array $stats, array $protected_roles, array $token_owners, $me ) {
		if ( $id === $me || in_array( $id, $token_owners, true ) || $stats['live'] > 0 ) {
			return self::PROTETTO;
		}
		foreach ( $caps as $cap ) {
			if ( in_array( $cap, $protected_roles, true ) || in_array( $cap, self::PROTECTED_CAPS, true ) ) {
				return self::PROTETTO;
			}
		}
		$only_subscriber = ! array_diff( $caps, array( 'subscriber' ) );
		if ( $only_subscriber && 0 === $stats['total'] && 0 === $stats['comments'] ) {
			return self::SPAM;
		}
		return self::CONTROLLO;
	}

	/** Role slugs whose capabilities include any of PROTECTED_CAPS. */
	private static function protected_roles() {
		$out = array();
		foreach ( wp_roles()->roles as $slug => $role ) {
			$caps = isset( $role['capabilities'] ) ? array_keys( array_filter( (array) $role['capabilities'] ) ) : array();
			if ( array_intersect( $caps, self::PROTECTED_CAPS ) ) {
				$out[] = $slug;
			}
		}
		return $out;
	}

	/** Users bound to a Young MCP token (the AI accounts). */
	private static function token_owners() {
		$out = array();
		foreach ( (array) get_option( 'young_mcp_tokens', array() ) as $record ) {
			if ( is_array( $record ) && ! empty( $record['user_id'] ) ) {
				$out[] = (int) $record['user_id'];
			}
		}
		return $out;
	}

	/**
	 * Fresh check of one account right before deletion.
	 */
	public static function group_of( $id ) {
		global $wpdb;

		$user = get_userdata( $id );
		if ( ! $user ) {
			return '';
		}

		$live_in = "'" . implode( "','", self::LIVE_STATUSES ) . "'";
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$p = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(post_status IN ($live_in)),0) AS live, SUM(post_status = 'pending') AS pending,
				        SUM(post_status = 'draft') AS draft, COUNT(*) AS total
				 FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_author = %d",
				$id
			)
		);
		$c = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE user_id = %d AND comment_approved = '1'", $id )
		);
		// phpcs:enable

		$caps = array_keys( array_filter( (array) $user->caps ) );

		return self::classify(
			$id,
			$caps,
			array(
				'live'     => (int) $p->live,
				'pending'  => (int) $p->pending,
				'draft'    => (int) $p->draft,
				'total'    => (int) $p->total,
				'comments' => $c,
			),
			self::protected_roles(),
			self::token_owners(),
			get_current_user_id()
		);
	}
}
