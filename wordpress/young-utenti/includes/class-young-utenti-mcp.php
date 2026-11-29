<?php
/**
 * Bulk user management through the Young MCP server, while this plugin is
 * active. Deactivate the plugin and the tools disappear.
 *
 * Tools:
 *   users_overview  counts by role and group, most frequent e-mail domains
 *   list_users      search and filter accounts (read only)
 *   users_bulk      any bulk action, in two steps: preview → confirm code →
 *                   execution in batches (call again with the same code until
 *                   "remaining" is 0)
 *   deleted_users   record of the accounts deleted with this plugin
 *
 * Never touched: Administrators, the AI account bound to the token, users
 * bound to any Young MCP token. Nobody can be made Administrator.
 * Deleting an account also deletes its content: posts and pages go to the
 * WordPress Trash (recoverable for 30 days), media are removed.
 */

defined( 'ABSPATH' ) || exit;

class Young_Utenti_MCP {

	const BATCH       = 100;
	const OP_PREFIX   = 'young_utenti_op_';
	const DELETED     = 'young_utenti_deleted';
	const MAX_DELETED = 50000;
	const ACTIONS     = array( 'delete', 'set_role', 'add_role', 'remove_role', 'revoke_app_passwords', 'logout' );

	public static function init() {
		add_filter( 'young_mcp_extra_tools', array( __CLASS__, 'tools' ) );
	}

	private static function fail( $message ) {
		throw new Young_MCP_Tool_Error( $message );
	}

	/* ------------------------------------------------------------ schema */

	private static function filter_props() {
		return array(
			'ids'             => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'description' => 'ID precisi degli utenti.' ),
			'role'            => array( 'type' => 'string', 'description' => 'Slug del ruolo (subscriber, contributor, author, editor…) oppure "none" per gli account senza ruolo.' ),
			'group'           => array( 'type' => 'string', 'enum' => Young_Utenti_Scan::GROUPS, 'description' => 'Classificazione automatica: spam (bot e spammer evidenti), sospetto, plausibile, controllo, protetto.' ),
			'search'          => array( 'type' => 'string', 'description' => 'Testo contenuto in nome utente, email, nome visualizzato o nome e cognome (senza distinzione di maiuscole).' ),
			'domain'          => array( 'type' => 'string', 'description' => 'Dominio email esatto (mail.ru) oppure suffisso con il punto iniziale (.ru).' ),
			'reason_contains' => array( 'type' => 'string', 'description' => 'Testo contenuto nel motivo della classificazione (es. "cirillici", "emoji").' ),
			'registered_after'  => array( 'type' => 'string', 'description' => 'Registrati da questa data (AAAA-MM-GG).' ),
			'registered_before' => array( 'type' => 'string', 'description' => 'Registrati prima di questa data (AAAA-MM-GG).' ),
			'has_published'   => array( 'type' => 'boolean', 'description' => 'true = solo chi ha almeno un contenuto online; false = solo chi non ne ha.' ),
			'inactive_since'  => array( 'type' => 'string', 'description' => 'Nessun articolo pubblicato da questa data in poi (AAAA-MM-GG); include chi non ha mai pubblicato.' ),
		);
	}

	public static function tools( $tools ) {
		if ( ! class_exists( 'Young_MCP_Tool_Error' ) ) {
			return $tools;
		}
		$read = array( 'readOnlyHint' => true, 'openWorldHint' => false );

		$tools['users_overview'] = array(
			'title'       => 'Panoramica utenti',
			'description' => 'Conteggi degli account per ruolo e per gruppo (spam, sospetto, plausibile, controllo, protetto), sottoscrittori con dominio .it e domini email più frequenti. Strumento del plugin Young Utenti.',
			'schema'      => array( 'type' => 'object', 'properties' => new stdClass() ),
			'annotations' => $read,
			'callback'    => array( __CLASS__, 'overview' ),
		);
		$tools['list_users'] = array(
			'title'       => 'Elenca utenti',
			'description' => 'Cerca e filtra gli account (i filtri si combinano). Per ogni account: ruoli, email, nome, data di registrazione, contenuti online/in attesa/bozze, ultimo articolo pubblicato, gruppo e motivo della classificazione. Sola lettura.',
			'schema'      => array(
				'type'       => 'object',
				'properties' => self::filter_props() + array(
					'orderby'  => array( 'type' => 'string', 'enum' => array( 'id', 'registered', 'last_published', 'login' ), 'description' => 'Predefinito: id.' ),
					'order'    => array( 'type' => 'string', 'enum' => array( 'asc', 'desc' ) ),
					'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'description' => 'Predefinito: 100.' ),
					'page'     => array( 'type' => 'integer', 'minimum' => 1 ),
				),
			),
			'annotations' => $read,
			'callback'    => array( __CLASS__, 'list_users' ),
		);
		$tools['users_bulk'] = array(
			'title'       => 'Azione in blocco sugli utenti',
			'description' => 'Azione su tutti gli account che corrispondono ai filtri (almeno un filtro obbligatorio). Due passaggi: 1) senza "confirm" restituisce l\'anteprima (quanti, esempi, contenuti online coinvolti) e un codice; 2) con "confirm" = quel codice esegue a lotti di ' . self::BATCH . ': richiamare con lo stesso codice finché "remaining" è 0. Azioni: delete (elimina l\'account e i suoi contenuti: articoli e pagine nel Cestino, media eliminati; oppure content=reassign con reassign_to per passarli a un altro utente), set_role (sostituisce i ruoli), add_role, remove_role, revoke_app_passwords (revoca le password per le applicazioni), logout (chiude tutte le sessioni). Esclusi sempre: Amministratori, l\'account dell\'AI, utenti dei token Young MCP. Il ruolo administrator non si assegna.',
			'schema'      => array(
				'type'       => 'object',
				'properties' => self::filter_props() + array(
					'action'      => array( 'type' => 'string', 'enum' => self::ACTIONS ),
					'new_role'    => array( 'type' => 'string', 'description' => 'Per set_role, add_role, remove_role: slug del ruolo.' ),
					'content'     => array( 'type' => 'string', 'enum' => array( 'trash', 'reassign' ), 'description' => 'Per delete: trash (predefinito) = i contenuti dell\'account vanno nel Cestino; reassign = passano a reassign_to.' ),
					'reassign_to' => array( 'type' => 'integer', 'description' => 'Per delete con content=reassign: ID dell\'utente che riceve i contenuti.' ),
					'confirm'     => array( 'type' => 'string', 'description' => 'Codice restituito dall\'anteprima. Senza: solo anteprima, nessuna modifica.' ),
				),
				'required'   => array( 'action' ),
			),
			'annotations' => array( 'readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false ),
			'callback'    => array( __CLASS__, 'bulk' ),
		);
		$tools['deleted_users'] = array(
			'title'       => 'Registro utenti eliminati',
			'description' => 'Account eliminati con Young Utenti, dal più recente: ID, nome utente, email, nome, registrazione, ruoli, contenuti, data di eliminazione e codice dell\'operazione.',
			'schema'      => array(
				'type'       => 'object',
				'properties' => array(
					'operation' => array( 'type' => 'string', 'description' => 'Solo gli account di questa operazione (codice).' ),
					'per_page'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000, 'description' => 'Predefinito: 100.' ),
					'page'      => array( 'type' => 'integer', 'minimum' => 1 ),
				),
			),
			'annotations' => $read,
			'callback'    => array( __CLASS__, 'deleted_users' ),
		);
		return $tools;
	}

	/* ------------------------------------------------------------ helpers */

	private static function date_arg( array $args, $key ) {
		if ( empty( $args[ $key ] ) ) {
			return '';
		}
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $args[ $key ] ) ) {
			self::fail( "Parametro $key: formato AAAA-MM-GG." );
		}
		return $args[ $key ];
	}

	private static function has_filter( array $args ) {
		foreach ( array_keys( self::filter_props() ) as $k ) {
			if ( isset( $args[ $k ] ) && '' !== $args[ $k ] && array() !== $args[ $k ] ) {
				return true;
			}
		}
		return false;
	}

	/** Scan + filters. */
	private static function select( array $args ) {
		$after   = self::date_arg( $args, 'registered_after' );
		$before  = self::date_arg( $args, 'registered_before' );
		$since   = self::date_arg( $args, 'inactive_since' );
		$ids     = isset( $args['ids'] ) ? array_flip( array_map( 'intval', $args['ids'] ) ) : null;
		$search  = isset( $args['search'] ) ? mb_strtolower( $args['search'] ) : '';
		$domain  = isset( $args['domain'] ) ? strtolower( trim( $args['domain'] ) ) : '';
		$reason  = isset( $args['reason_contains'] ) ? mb_strtolower( $args['reason_contains'] ) : '';
		$role    = isset( $args['role'] ) ? $args['role'] : '';

		$out = array();
		foreach ( Young_Utenti_Scan::run()['users'] as $u ) {
			if ( null !== $ids && ! isset( $ids[ $u['id'] ] ) ) {
				continue;
			}
			if ( '' !== $role && ( 'none' === $role ? ! empty( $u['roles'] ) : ! in_array( $role, $u['roles'], true ) ) ) {
				continue;
			}
			if ( ! empty( $args['group'] ) && $u['group'] !== $args['group'] ) {
				continue;
			}
			if ( '' !== $search && false === mb_strpos( mb_strtolower( $u['login'] . ' ' . $u['email'] . ' ' . $u['name'] . ' ' . $u['full'] ), $search ) ) {
				continue;
			}
			if ( '' !== $domain && ( '.' === $domain[0] ? substr( '.' . $u['domain'], -strlen( $domain ) ) !== $domain : $u['domain'] !== $domain ) ) {
				continue;
			}
			if ( '' !== $reason && false === mb_strpos( mb_strtolower( $u['reason'] ), $reason ) ) {
				continue;
			}
			if ( $after && substr( $u['registered'], 0, 10 ) < $after ) {
				continue;
			}
			if ( $before && substr( $u['registered'], 0, 10 ) >= $before ) {
				continue;
			}
			if ( isset( $args['has_published'] ) && ( $u['live'] > 0 ) !== $args['has_published'] ) {
				continue;
			}
			if ( $since && '' !== $u['last'] && substr( $u['last'], 0, 10 ) >= $since ) {
				continue;
			}
			$out[] = $u;
		}
		return $out;
	}

	private static function row( array $u ) {
		return array(
			'id'             => $u['id'],
			'login'          => $u['login'],
			'email'          => $u['email'],
			'name'           => $u['name'],
			'full_name'      => $u['full'],
			'url'            => $u['url'],
			'registered'     => $u['registered'],
			'roles'          => $u['roles'],
			'online'         => $u['live'],
			'pending'        => $u['pending'],
			'drafts'         => $u['draft'],
			'total_content'  => $u['total'],
			'last_published' => $u['last'],
			'group'          => $u['group'],
			'reason'         => $u['reason'],
		);
	}

	/** '' if the account may be touched, otherwise why not. */
	private static function untouchable( $id, array $tokens ) {
		if ( $id === get_current_user_id() ) {
			return 'account dell\'AI';
		}
		if ( in_array( $id, $tokens, true ) ) {
			return 'utente di un token Young MCP';
		}
		$user = get_userdata( $id );
		if ( ! $user ) {
			return 'non esiste più';
		}
		if ( user_can( $user, 'manage_options' ) || in_array( 'administrator', (array) $user->roles, true ) ) {
			return 'amministratore';
		}
		return '';
	}

	private static function check_role( $role ) {
		if ( '' === $role ) {
			self::fail( 'Indica new_role.' );
		}
		if ( 'administrator' === $role ) {
			self::fail( 'Il ruolo administrator non si assegna da qui.' );
		}
		if ( ! get_role( $role ) ) {
			self::fail( 'Ruolo inesistente: ' . $role . '. Ruoli disponibili: ' . implode( ', ', array_keys( wp_roles()->roles ) ) . '.' );
		}
	}

	/* ------------------------------------------------------------ tools */

	public static function overview( array $args ) {
		$scan    = Young_Utenti_Scan::run();
		$roles   = array();
		$domains = array();
		$it      = 0;
		foreach ( $scan['users'] as $u ) {
			foreach ( $u['roles'] ? $u['roles'] : array( 'none' ) as $r ) {
				$roles[ $r ] = ( $roles[ $r ] ?? 0 ) + 1;
			}
			if ( ! array_diff( $u['roles'], Young_Utenti_Scan::READER_ROLES ) ) {
				$d = '' === $u['domain'] ? '(nessuno)' : $u['domain'];
				if ( ! isset( $domains[ $d ] ) ) {
					$domains[ $d ] = array( 'total' => 0 ) + array_fill_keys( Young_Utenti_Scan::GROUPS, 0 );
				}
				++$domains[ $d ]['total'];
				++$domains[ $d ][ $u['group'] ];
				if ( 'plausibile' === $u['group'] && '.it' === substr( $u['domain'], -3 ) ) {
					++$it;
				}
			}
		}
		arsort( $roles );
		uasort( $domains, function ( $a, $b ) {
			return $b['total'] - $a['total'];
		} );
		return array(
			array(
				'total_users'          => count( $scan['users'] ),
				'by_role'              => $roles,
				'by_group'             => $scan['counts'],
				'plausible_it_domain'  => $it,
				'top_reader_domains'   => array_slice( $domains, 0, 40, true ),
				'groups'               => array(
					'spam'       => 'bot e spammer evidenti (cirillico, emoji, email russe, usa e getta, parole di spam, email non valida)',
					'sospetto'   => 'segnali deboli (nome senza senso, 5+ cifre, sito compilato, dominio estero senza nome e cognome)',
					'plausibile' => 'persone plausibili',
					'controllo'  => 'ruoli di scrittura senza nulla online, sottoscrittori con bozze',
					'protetto'   => 'amministratori, editori, chi ha contenuti online, account AI',
				),
			),
			null,
		);
	}

	public static function list_users( array $args ) {
		$users = self::select( $args );
		$by    = $args['orderby'] ?? 'id';
		$key   = array( 'id' => 'id', 'registered' => 'registered', 'last_published' => 'last', 'login' => 'login' )[ $by ];
		usort( $users, function ( $a, $b ) use ( $key ) {
			return is_int( $a[ $key ] ) ? $a[ $key ] - $b[ $key ] : strcmp( (string) $a[ $key ], (string) $b[ $key ] );
		} );
		if ( 'desc' === ( $args['order'] ?? 'asc' ) ) {
			$users = array_reverse( $users );
		}
		$per  = $args['per_page'] ?? 100;
		$page = $args['page'] ?? 1;
		return array(
			array(
				'total'       => count( $users ),
				'total_pages' => (int) ceil( count( $users ) / $per ),
				'page'        => $page,
				'items'       => array_map( array( __CLASS__, 'row' ), array_slice( $users, ( $page - 1 ) * $per, $per ) ),
			),
			null,
		);
	}

	public static function bulk( array $args ) {
		$action = $args['action'];
		if ( ! empty( $args['confirm'] ) ) {
			return self::execute( (string) $args['confirm'] );
		}
		if ( ! self::has_filter( $args ) ) {
			self::fail( 'Indica almeno un filtro (ids, role, group, search, domain…): nessuna azione su tutti gli utenti alla cieca.' );
		}

		$op = array(
			'action'  => $action,
			'role'    => isset( $args['new_role'] ) ? sanitize_key( $args['new_role'] ) : '',
			'content' => $args['content'] ?? 'trash',
			'to'      => isset( $args['reassign_to'] ) ? (int) $args['reassign_to'] : 0,
		);
		if ( in_array( $action, array( 'set_role', 'add_role', 'remove_role' ), true ) ) {
			self::check_role( $op['role'] );
		}
		if ( 'delete' === $action && 'reassign' === $op['content'] ) {
			$to = get_userdata( $op['to'] );
			if ( ! $to || ! user_can( $to, 'edit_posts' ) ) {
				self::fail( 'reassign_to deve essere un utente esistente che può scrivere articoli.' );
			}
		}

		$tokens   = Young_Utenti_Scan::context()['tokens'];
		$ids      = array();
		$excluded = array();
		$live     = 0;
		$content  = 0;
		$sample   = array();
		foreach ( self::select( $args ) as $u ) {
			$why = self::untouchable( $u['id'], $tokens );
			if ( $why ) {
				$excluded[ $why ] = ( $excluded[ $why ] ?? 0 ) + 1;
				continue;
			}
			if ( 'delete' === $action && 'reassign' === $op['content'] && $u['id'] === $op['to'] ) {
				$excluded['riceve i contenuti'] = 1;
				continue;
			}
			$ids[]    = $u['id'];
			$live    += $u['live'];
			$content += $u['total'];
			if ( count( $sample ) < 30 ) {
				$sample[] = self::row( $u );
			}
		}
		if ( ! $ids ) {
			return array(
				array( 'count' => 0, 'excluded' => $excluded, 'message' => 'Nessun account su cui agire.' ),
				null,
			);
		}

		$code      = strtolower( wp_generate_password( 10, false, false ) );
		$op['ids'] = $ids;
		$op['by']  = get_current_user_id();
		$op['n']   = count( $ids );
		$op['done'] = 0;
		$op['skipped'] = 0;
		set_transient( self::OP_PREFIX . $code, $op, 2 * HOUR_IN_SECONDS );

		$preview = array(
			'confirm'  => $code,
			'action'   => $action,
			'count'    => count( $ids ),
			'excluded' => $excluded,
			'sample'   => $sample,
			'note'     => 'Nessuna modifica fatta. Per eseguire richiama users_bulk con action e confirm = "' . $code . '" (valido 2 ore).',
		);
		if ( 'delete' === $action ) {
			$preview['content_affected'] = array(
				'online' => $live,
				'total'  => $content,
				'fate'   => 'reassign' === $op['content'] ? 'passano all\'utente ' . $op['to'] : 'articoli e pagine nel Cestino (recuperabili 30 giorni), media eliminati',
			);
		}
		if ( in_array( $action, array( 'set_role', 'add_role', 'remove_role' ), true ) ) {
			$preview['new_role'] = $op['role'];
		}
		return array( $preview, null );
	}

	private static function execute( $code ) {
		$key = self::OP_PREFIX . sanitize_key( $code );
		$op  = get_transient( $key );
		if ( ! is_array( $op ) || (int) $op['by'] !== get_current_user_id() ) {
			self::fail( 'Codice di conferma inesistente o scaduto: rifai l\'anteprima.' );
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';

		$tokens  = Young_Utenti_Scan::context()['tokens'];
		$chunk   = array_splice( $op['ids'], 0, self::BATCH );
		$done    = 0;
		$skipped = array();
		$record  = array();
		$stamp   = current_time( 'mysql' );

		foreach ( $chunk as $id ) {
			$why = self::untouchable( (int) $id, $tokens );
			if ( $why ) {
				$skipped[ $why ] = ( $skipped[ $why ] ?? 0 ) + 1;
				continue;
			}
			$user = get_userdata( (int) $id );
			switch ( $op['action'] ) {
				case 'delete':
					$entry = array(
						'id'         => $user->ID,
						'login'      => $user->user_login,
						'email'      => $user->user_email,
						'name'       => $user->display_name,
						'registered' => $user->user_registered,
						'roles'      => array_values( (array) $user->roles ),
						'content'    => (int) count_user_posts( $user->ID, array( 'post', 'page' ) ),
						'deleted_at' => $stamp,
						'operation'  => $code,
					);
					$ok = wp_delete_user( $user->ID, 'reassign' === $op['content'] ? $op['to'] : null );
					if ( $ok ) {
						$record[] = $entry;
					}
					break;
				case 'set_role':
					$user->set_role( $op['role'] );
					$ok = true;
					break;
				case 'add_role':
					$user->add_role( $op['role'] );
					$ok = true;
					break;
				case 'remove_role':
					$user->remove_role( $op['role'] );
					$ok = true;
					break;
				case 'revoke_app_passwords':
					$ok = ! is_wp_error( WP_Application_Passwords::delete_all_application_passwords( $user->ID ) );
					break;
				case 'logout':
					WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
					$ok = true;
					break;
				default:
					$ok = false;
			}
			if ( $ok ) {
				++$done;
			} else {
				$skipped['errore'] = ( $skipped['errore'] ?? 0 ) + 1;
			}
		}

		if ( $record ) {
			$all = (array) get_option( self::DELETED, array() );
			$all = array_slice( array_merge( $all, $record ), -self::MAX_DELETED );
			update_option( self::DELETED, $all, false );
		}

		$op['done']    += $done;
		$op['skipped'] += array_sum( $skipped );
		if ( $op['ids'] ) {
			set_transient( $key, $op, 2 * HOUR_IN_SECONDS );
		} else {
			delete_transient( $key );
		}

		$remaining = count( $op['ids'] );
		return array(
			array(
				'confirm'         => $code,
				'action'          => $op['action'],
				'done_this_batch' => $done,
				'skipped'         => $skipped,
				'done_total'      => $op['done'],
				'skipped_total'   => $op['skipped'],
				'remaining'       => $remaining,
				'note'            => $remaining ? 'Richiama users_bulk con lo stesso confirm per il lotto successivo.' : 'Operazione completata.',
			),
			sprintf( 'users_bulk %s [%s]: %d fatti in questo lotto, %d saltati, %d restanti', $op['action'], $code, $done, array_sum( $skipped ), $remaining ),
		);
	}

	public static function deleted_users( array $args ) {
		$all = array_reverse( (array) get_option( self::DELETED, array() ) );
		if ( ! empty( $args['operation'] ) ) {
			$op  = sanitize_key( $args['operation'] );
			$all = array_values( array_filter( $all, function ( $e ) use ( $op ) {
				return $e['operation'] === $op;
			} ) );
		}
		$per  = $args['per_page'] ?? 100;
		$page = $args['page'] ?? 1;
		return array(
			array(
				'total' => count( $all ),
				'page'  => $page,
				'items' => array_slice( $all, ( $page - 1 ) * $per, $per ),
			),
			null,
		);
	}
}
