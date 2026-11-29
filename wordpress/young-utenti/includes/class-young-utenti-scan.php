<?php
/**
 * Classifies every account.
 *
 * Subscribers (and accounts with no role):
 *   SPAM       clearly bots or spammers, deleted in bulk: Cyrillic or other
 *              non-Latin script, emoji or symbols in the name, Russian/CIS
 *              e-mail (.ru, .su, .рф, .by, .kz, Yandex, Mail.ru, Rambler…),
 *              disposable mailboxes, spam words (casino, viagra, crypto…),
 *              invalid address.
 *   SOSPETTO   weaker signals, looked at by hand: gibberish nickname, 5+ digits
 *              in a row, website field filled in, foreign company domain with
 *              no plausible first and last name.
 *   PLAUSIBILE everyone else, kept: real-looking people, Italian or not,
 *              whatever the domain (.it, .com, .net, gmail…).
 *
 * Writers and everything else:
 *   CONTROLLO  writing roles (Author, Contributor, Blogger…) with nothing
 *              online, subscribers owning drafts or media: one by one.
 *   PROTETTO   never touched: Administrators, Editors and roles that edit
 *              others' posts, anyone with at least one published / scheduled /
 *              private item, the current user, Young MCP token users.
 *
 * The same rules are re-checked on every single account right before deletion.
 */

defined( 'ABSPATH' ) || exit;

class Young_Utenti_Scan {

	const SPAM       = 'spam';
	const SOSPETTO   = 'sospetto';
	const PLAUSIBILE = 'plausibile';
	const CONTROLLO  = 'controllo';
	const PROTETTO   = 'protetto';

	const GROUPS = array( self::SPAM, self::SOSPETTO, self::PLAUSIBILE, self::CONTROLLO, self::PROTETTO );

	/** Groups that can be deleted in bulk. */
	const BULK = array( self::SPAM, self::SOSPETTO );

	/** Groups whose accounts can be ticked and deleted one by one. */
	const SELECTABLE = array( self::SPAM, self::SOSPETTO, self::CONTROLLO );

	/** Capabilities that make an account untouchable. */
	const PROTECTED_CAPS = array( 'manage_options', 'edit_others_posts', 'promote_users', 'delete_users' );

	/** Statuses that count as "content online" (account protected). */
	const LIVE_STATUSES = array( 'publish', 'future', 'private' );

	/** Roles treated as plain readers. */
	const READER_ROLES = array( 'subscriber' );

	/** Italian providers outside the .it domain. */
	const ITALIAN_DOMAINS = array( 'katamail.com' );

	/** International webmail: nationality not deducible from the address. */
	const WEBMAIL_DOMAINS = array(
		'gmail.com', 'googlemail.com', 'hotmail.com', 'outlook.com', 'live.com', 'msn.com',
		'yahoo.com', 'ymail.com', 'rocketmail.com', 'icloud.com', 'me.com', 'mac.com',
		'aol.com', 'protonmail.com', 'proton.me', 'pm.me', 'gmx.com', 'gmx.net', 'mail.com', 'zoho.com',
	);

	/** Russian/CIS top-level domains (xn--p1ai = .рф). */
	const RU_TLDS = array( 'ru', 'su', 'xn--p1ai', 'by', 'kz' );

	/** Russian providers outside those TLDs. */
	const RU_DOMAINS = array( 'yandex.com', 'yandex.ua', 'yandex.by', 'yandex.kz', 'yandex.com.tr', 'ya.ru' );

	/** Disposable / throwaway mailboxes. */
	const DISPOSABLE = array(
		'mailinator.com', 'guerrillamail.com', 'guerrillamail.net', 'guerrillamailblock.com', 'sharklasers.com', 'grr.la',
		'yopmail.com', 'yopmail.fr', '10minutemail.com', '10minutemail.net', 'temp-mail.org', 'tempmail.com', 'tempmail.net',
		'tempr.email', 'trashmail.com', 'trashmail.de', 'maildrop.cc', 'getnada.com', 'dispostable.com', 'throwawaymail.com',
		'fakeinbox.com', 'mohmal.com', 'emailondeck.com', 'mailnesia.com', 'mintemail.com', 'spamgourmet.com', 'mytemp.email',
		'mailcatch.com', 'tempinbox.com', 'discard.email', 'burnermail.io', 'moakt.com', 'emailfake.com', 'tmail.ws',
	);

	/** Spam words (substrings) in nickname, name, e-mail or website. */
	const SPAM_WORDS = array(
		'casino', 'kasino', 'viagra', 'cialis', 'levitra', 'porn', 'xxx', 'escort', 'bitcoin', 'crypto', 'forex', 'payday',
		'loans', 'backlink', 'followers', 'betting', 'sportsbet', 'slots', 'jackpot', 'pharma', 'replica', 'essaywrit',
		'seoservice', 'seo-service', 'buyseo', 'webcam', 'dating', 'hookup', 'cbdoil', 'weightloss', 'keto', 'scommesse',
	);

	/** Plausible first + last name: two words of letters (accents, apostrophes and hyphens allowed). */
	const NAME_RE = "/^\\p{Latin}[\\p{Latin}'\\-]+(\\s+\\p{Latin}[\\p{Latin}'\\-\\.]*)+$/u";

	/**
	 * @return array{users: array, counts: array}
	 */
	public static function run() {
		global $wpdb;

		$cap_key = $wpdb->get_blog_prefix() . 'capabilities';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT u.ID, u.user_login, u.user_email, u.user_url, u.user_registered, u.display_name, m.meta_value AS caps,
				        fn.meta_value AS first_name, ln.meta_value AS last_name
				 FROM {$wpdb->users} u
				 LEFT JOIN {$wpdb->usermeta} m ON m.user_id = u.ID AND m.meta_key = %s
				 LEFT JOIN {$wpdb->usermeta} fn ON fn.user_id = u.ID AND fn.meta_key = 'first_name'
				 LEFT JOIN {$wpdb->usermeta} ln ON ln.user_id = u.ID AND ln.meta_key = 'last_name'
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
			        COUNT(*) AS total,
			        MAX(CASE WHEN post_status = 'publish' AND post_type = 'post' THEN post_date END) AS last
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

		$ctx = self::context();

		$users  = array();
		$counts = array_fill_keys( self::GROUPS, 0 );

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
			$fields = array(
				'login' => (string) $row['user_login'],
				'email' => (string) $row['user_email'],
				'name'  => (string) $row['display_name'],
				'url'   => (string) $row['user_url'],
				'full'  => trim( $row['first_name'] . ' ' . $row['last_name'] ),
			);

			list( $group, $reason ) = self::classify( $id, $caps, $stats, $fields, $ctx );
			++$counts[ $group ];

			$users[] = array(
				'id'         => $id,
				'registered' => $row['user_registered'],
				'last'       => $p && $p->last ? (string) $p->last : '',
				'domain'     => self::domain( $fields['email'] ),
				'roles'      => $caps,
				'group'      => $group,
				'reason'     => $reason,
			) + $fields + $stats;
		}

		return array(
			'users'  => $users,
			'counts' => $counts,
		);
	}

	/**
	 * @return array{0: string, 1: string} group and human-readable reason.
	 */
	public static function classify( $id, array $caps, array $stats, array $fields, array $ctx ) {
		if ( $id === $ctx['me'] ) {
			return array( self::PROTETTO, 'sei tu' );
		}
		if ( in_array( $id, $ctx['tokens'], true ) ) {
			return array( self::PROTETTO, 'account di un token Young MCP' );
		}
		$reader = ! array_diff( $caps, self::READER_ROLES );
		if ( $reader ) {
			// A clearly spam reader stays spam even with published (spam) posts.
			$strong = self::spam_signal( $fields );
			if ( $strong ) {
				return array( self::SPAM, $strong . ( $stats['total'] ? ', ' . $stats['live'] . ' contenuti online e ' . ( $stats['total'] - $stats['live'] ) . ' non pubblicati' : '' ) );
			}
		}
		if ( $stats['live'] > 0 ) {
			return array( self::PROTETTO, $stats['live'] . ' contenuti online' );
		}
		foreach ( $caps as $cap ) {
			if ( in_array( $cap, $ctx['protected_roles'], true ) || in_array( $cap, self::PROTECTED_CAPS, true ) ) {
				return array( self::PROTETTO, 'ruolo ' . $cap );
			}
		}

		if ( ! $reader ) {
			return array( self::CONTROLLO, 'ruolo ' . ( implode( ',', $caps ) ) . ', nulla online' );
		}
		if ( $stats['total'] > 0 ) {
			// A subscriber owning drafts or media: unusual, look at it by hand.
			return array( self::CONTROLLO, 'sottoscrittore con ' . $stats['total'] . ' contenuti non pubblicati' );
		}

		$weak = self::suspicious( $fields );
		if ( $weak ) {
			return array( self::SOSPETTO, $weak );
		}
		return array( self::PLAUSIBILE, self::plausible_reason( $fields ) );
	}

	public static function domain( $email ) {
		$at = strrpos( $email, '@' );
		return false === $at ? '' : strtolower( trim( substr( $email, $at + 1 ) ) );
	}

	private static function is_italian_domain( $domain ) {
		return '.it' === substr( $domain, -3 ) || in_array( $domain, self::ITALIAN_DOMAINS, true );
	}

	private static function has_plausible_name( array $f ) {
		foreach ( array( $f['full'], $f['name'] ) as $n ) {
			if ( preg_match( self::NAME_RE, trim( (string) $n ) ) ) {
				return true;
			}
		}
		return false;
	}

	/** Strong signal: clearly a bot or a spammer. '' if none. */
	public static function spam_signal( array $f ) {
		if ( ! is_email( $f['email'] ) ) {
			return 'email non valida';
		}
		$names = $f['login'] . ' ' . $f['name'] . ' ' . $f['full'];
		$all   = $names . ' ' . $f['email'];
		if ( preg_match( '/[\p{Cyrillic}\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Arabic}\p{Hebrew}\p{Thai}\p{Greek}\p{Devanagari}]/u', $all ) ) {
			return 'caratteri cirillici o non latini';
		}
		if ( preg_match( '/[\p{So}\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', $names ) ) {
			return 'emoji o simboli nel nome';
		}
		$domain = self::domain( $f['email'] );
		$tld    = substr( (string) strrchr( '.' . $domain, '.' ), 1 );
		if ( in_array( $tld, self::RU_TLDS, true ) || in_array( $domain, self::RU_DOMAINS, true ) ) {
			return 'email russa o ex URSS (' . $domain . ')';
		}
		if ( in_array( $domain, self::DISPOSABLE, true ) ) {
			return 'casella usa e getta (' . $domain . ')';
		}
		$hay = strtolower( $all . ' ' . $f['url'] );
		foreach ( self::SPAM_WORDS as $w ) {
			if ( false !== strpos( $hay, $w ) ) {
				return 'parola di spam "' . $w . '"';
			}
		}
		return '';
	}

	/** Weak signal: probably a bot, to be looked at by hand. '' if none. */
	public static function suspicious( array $f ) {
		$local = (string) strstr( $f['email'], '@', true );
		if ( preg_match( '/\d{5,}/', $f['login'] . ' ' . $local ) ) {
			return '5 o più cifre di fila nel nome utente o nell\'email';
		}
		foreach ( array( $f['login'], $local ) as $s ) {
			if ( self::gibberish( $s ) ) {
				return 'nome utente o email senza senso (' . $s . ')';
			}
		}
		if ( '' !== trim( $f['url'] ) ) {
			return 'sito web compilato (' . $f['url'] . ')';
		}
		$domain = self::domain( $f['email'] );
		if ( ! self::is_italian_domain( $domain ) && ! in_array( $domain, self::WEBMAIL_DOMAINS, true ) && ! self::has_plausible_name( $f ) ) {
			return 'dominio estero ' . $domain . ' senza nome e cognome';
		}
		return '';
	}

	/** Random-looking string: 5+ consonants in a row, almost no vowels, or random upper/lower case. */
	public static function gibberish( $s ) {
		$letters = preg_replace( '/[^a-z]/i', '', (string) $s );
		if ( strlen( $letters ) < 6 ) {
			return false;
		}
		$lower = strtolower( $letters );
		if ( preg_match( '/[bcdfghjklmnpqrstvwxz]{5,}/', $lower ) ) {
			return true;
		}
		$vowels = preg_match_all( '/[aeiouy]/', $lower );
		if ( strlen( $lower ) >= 8 && $vowels / strlen( $lower ) < 0.2 ) {
			return true;
		}
		$switches = preg_match_all( '/[a-z][A-Z]|[A-Z][a-z]/', $letters );
		return strlen( $letters ) >= 8 && $switches >= 5;
	}

	private static function plausible_reason( array $f ) {
		$domain = self::domain( $f['email'] );
		$where  = self::is_italian_domain( $domain ) ? 'dominio italiano ' : 'dominio ';
		return ( self::has_plausible_name( $f ) ? 'nome e cognome plausibili, ' : 'nessun segnale di spam, ' ) . $where . $domain;
	}

	/**
	 * Deletes an account. Without $reassign its content (posts, pages, media,
	 * every status, any post type) is deleted PERMANENTLY first, no Trash.
	 */
	public static function purge_user( $id, $reassign = null ) {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/user.php';
		if ( ! $reassign ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_author = %d AND post_type <> 'revision'", $id ) );
			foreach ( (array) $post_ids as $pid ) {
				wp_delete_post( (int) $pid, true );
			}
		}
		return wp_delete_user( $id, $reassign ? $reassign : null );
	}

	/** Shared lookups for classify(). */
	public static function context() {
		$protected_roles = array();
		foreach ( wp_roles()->roles as $slug => $role ) {
			$rc = isset( $role['capabilities'] ) ? array_keys( array_filter( (array) $role['capabilities'] ) ) : array();
			if ( array_intersect( $rc, self::PROTECTED_CAPS ) ) {
				$protected_roles[] = $slug;
			}
		}

		$tokens = array();
		foreach ( (array) get_option( 'young_mcp_tokens', array() ) as $record ) {
			if ( is_array( $record ) && ! empty( $record['user_id'] ) ) {
				$tokens[] = (int) $record['user_id'];
			}
		}

		return array(
			'protected_roles' => $protected_roles,
			'tokens'          => $tokens,
			'me'              => get_current_user_id(),
		);
	}

	/**
	 * Fresh check of one account right before deletion.
	 */
	public static function group_of( $id, $ctx = null ) {
		global $wpdb;

		$user = get_userdata( $id );
		if ( ! $user ) {
			return '';
		}

		$live_in = "'" . implode( "','", self::LIVE_STATUSES ) . "'";
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$p = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(post_status IN ($live_in)),0) AS live, COALESCE(SUM(post_status = 'pending'),0) AS pending,
				        COALESCE(SUM(post_status = 'draft'),0) AS draft, COUNT(*) AS total
				 FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_author = %d",
				$id
			)
		);
		$c = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE user_id = %d AND comment_approved = '1'", $id )
		);
		// phpcs:enable

		list( $group ) = self::classify(
			$id,
			array_keys( array_filter( (array) $user->caps ) ),
			array(
				'live'     => (int) $p->live,
				'pending'  => (int) $p->pending,
				'draft'    => (int) $p->draft,
				'total'    => (int) $p->total,
				'comments' => $c,
			),
			array(
				'login' => (string) $user->user_login,
				'email' => (string) $user->user_email,
				'name'  => (string) $user->display_name,
				'url'   => (string) $user->user_url,
				'full'  => trim( $user->first_name . ' ' . $user->last_name ),
			),
			$ctx ? $ctx : self::context()
		);
		return $group;
	}
}
