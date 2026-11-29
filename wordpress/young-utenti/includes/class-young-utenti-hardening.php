<?php
/**
 * Always-on account hardening.
 *
 * - Public registration stays closed even if someone ticks the box again.
 * - New accounts created by hand default to Subscriber.
 * - Application passwords (the door used by remote auto-posting bots) only for
 *   Editors and Administrators.
 * - Editorial hierarchy: only those who can edit other people's posts (Editors,
 *   Administrators) can publish. Every other writing role (Author, Blogger,
 *   any custom role) can only write and edit its OWN drafts and pending posts
 *   and submit them for review; once published, the piece is out of its hands.
 * - "Autore storico" role with no capability at all: keeps the byline and the
 *   author archive of people no longer active, without any access to the site.
 */

defined( 'ABSPATH' ) || exit;

class Young_Utenti_Hardening {

	const ARCHIVE_ROLE = 'young_autore_storico';

	/** Capabilities removed from everyone who cannot edit others' posts. */
	const DENIED = array(
		'publish_posts',
		'edit_published_posts',
		'delete_published_posts',
		'edit_private_posts',
		'read_private_posts',
		'delete_private_posts',
		'publish_pages',
		'edit_pages',
		'edit_published_pages',
		'delete_published_pages',
		'edit_private_pages',
		'read_private_pages',
		'delete_private_pages',
		'delete_pages',
		'edit_others_pages',
		'delete_others_pages',
		'edit_others_posts',
		'delete_others_posts',
		'manage_categories',
		'moderate_comments',
		'unfiltered_html',
		'edit_theme_options',
		'manage_options',
		'edit_users',
		'create_users',
		'delete_users',
		'promote_users',
		'list_users',
		'import',
		'export',
	);

	public static function init() {
		add_filter( 'pre_option_users_can_register', array( __CLASS__, 'registration_closed' ) );
		add_filter( 'pre_option_default_role', array( __CLASS__, 'default_role' ) );
		add_filter( 'wp_is_application_passwords_available_for_user', array( __CLASS__, 'app_passwords' ), 10, 2 );
		add_filter( 'user_has_cap', array( __CLASS__, 'hierarchy' ), 20, 4 );
		add_action( 'init', array( __CLASS__, 'archive_role' ) );
	}

	public static function registration_closed() {
		return '0';
	}

	public static function default_role() {
		return 'subscriber';
	}

	public static function app_passwords( $available, $user ) {
		return $available && $user instanceof WP_User && user_can( $user, 'edit_others_posts' );
	}

	/**
	 * Applied at runtime on every permission check: nothing is written to the
	 * roles in the database, and deactivating the plugin restores the old rules.
	 */
	public static function hierarchy( $allcaps, $caps, $args, $user ) {
		if ( ! empty( $allcaps['edit_others_posts'] ) || ! empty( $allcaps['manage_options'] ) ) {
			return $allcaps; // Editors and Administrators: untouched.
		}
		if ( empty( $allcaps['edit_posts'] ) ) {
			return $allcaps; // Subscribers and readers: nothing to restrict.
		}
		foreach ( self::DENIED as $cap ) {
			$allcaps[ $cap ] = false;
		}
		return $allcaps;
	}

	public static function archive_role() {
		if ( ! get_role( self::ARCHIVE_ROLE ) ) {
			add_role( self::ARCHIVE_ROLE, 'Autore storico (nessun accesso)', array() );
		}
	}
}
