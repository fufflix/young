<?php
/**
 * Always-on account hardening.
 *
 * - Public registration stays closed even if someone ticks the box again.
 * - New accounts created by hand default to Subscriber.
 * - Application passwords (the door used by remote auto-posting bots) only for
 *   users who can edit other people's posts: Editors and Administrators.
 *   Existing application passwords of other users stop working at once.
 */

defined( 'ABSPATH' ) || exit;

class Young_Utenti_Hardening {

	public static function init() {
		add_filter( 'pre_option_users_can_register', array( __CLASS__, 'registration_closed' ) );
		add_filter( 'pre_option_default_role', array( __CLASS__, 'default_role' ) );
		add_filter( 'wp_is_application_passwords_available_for_user', array( __CLASS__, 'app_passwords' ), 10, 2 );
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
}
