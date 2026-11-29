<?php
/**
 * Utenti → Pulizia spam (Administrators only).
 *
 * Read-only until the administrator acts: counts, e-mail domains, a preview
 * of every group with the reason for each account, an overview of the writers.
 * Deletions: whole group (Stranieri e spam, Webmail internazionali) in batches,
 * or ticked accounts one by one. Each needs the group's CSV backup downloaded
 * first and the word ELIMINA typed; each account is re-checked just before.
 */

defined( 'ABSPATH' ) || exit;

class Young_Utenti_Admin {

	const SLUG    = 'young-pulizia';
	const CAP     = 'delete_users';
	const LOG     = 'young_utenti_log';
	const BATCH   = 50;
	const CONFIRM = 'ELIMINA';
	const SHOWN   = 500;
	const SAMPLE  = 40;

	const LABELS = array(
		'spam'       => 'Bot e spammer',
		'sospetto'   => 'Sospetti',
		'plausibile' => 'Persone plausibili',
		'controllo'  => 'Da controllare',
		'protetto'   => 'Protetti',
	);

	const NOTES = array(
		'spam'       => 'Sottoscrittori o senza ruolo chiaramente bot o spammer: caratteri cirillici o di altri alfabeti non latini, emoji o simboli nel nome, email russa o ex URSS (.ru, .su, .рф, .by, .kz, Yandex), casella usa e getta, parole di spam (casino, viagra, crypto…), email non valida.',
		'sospetto'   => 'Segnali più deboli, da guardare a mano: nome utente o email senza senso, 5 o più cifre di fila, sito web compilato, dominio estero non di webmail senza un nome e cognome plausibili.',
		'plausibile' => 'Tutti gli altri sottoscrittori: persone vere, italiane o no, con qualunque dominio (.it, .com, .net, gmail…). Restano.',
		'controllo'  => 'Ruoli di scrittura (Autore, Collaboratore, Blogger…) senza nulla di pubblicato, o sottoscrittori con bozze o media. Uno per uno.',
		'protetto'   => 'Amministratori, Editori, chiunque abbia almeno un contenuto online, tu, gli account dei token Young MCP. Mai toccati.',
	);

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_young_utenti_csv', array( __CLASS__, 'csv' ) );
		add_action( 'admin_post_young_utenti_delete_selected', array( __CLASS__, 'delete_selected' ) );
		add_action( 'wp_ajax_young_utenti_batch', array( __CLASS__, 'batch' ) );
	}

	public static function menu() {
		add_users_page( 'Pulizia spam', 'Pulizia spam', self::CAP, self::SLUG, array( __CLASS__, 'render' ) );
	}

	private static function allowed() {
		return current_user_can( self::CAP ) && current_user_can( 'manage_options' );
	}

	private static function page_url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'users.php?page=' . self::SLUG ) );
	}

	private static function queue_key( $group ) {
		return 'young_utenti_queue_' . $group . '_' . get_current_user_id();
	}

	private static function csv_meta( $group ) {
		return 'young_utenti_csv_' . $group;
	}

	private static function add_log( $what, $deleted, $skipped ) {
		$log = (array) get_option( self::LOG, array() );
		$me  = wp_get_current_user();
		$key = count( $log ) - 1;
		// One line per run: consecutive batches of the same group are merged.
		if ( $key >= 0 && $log[ $key ]['what'] === $what && time() - $log[ $key ]['time'] < 600 ) {
			$log[ $key ]['deleted'] += (int) $deleted;
			$log[ $key ]['skipped'] += (int) $skipped;
			$log[ $key ]['time']     = time();
		} else {
			$log[] = array(
				'time'    => time(),
				'admin'   => $me ? $me->user_login : '',
				'what'    => $what,
				'deleted' => (int) $deleted,
				'skipped' => (int) $skipped,
			);
		}
		update_option( self::LOG, array_slice( $log, -200 ), false );
	}

	/* ------------------------------------------------------------ CSV */

	public static function csv() {
		if ( ! self::allowed() ) {
			wp_die( 'Permesso negato.' );
		}
		check_admin_referer( 'young_utenti_csv' );
		$group = isset( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : '';
		if ( ! in_array( $group, Young_Utenti_Scan::GROUPS, true ) ) {
			wp_die( 'Gruppo non valido.' );
		}

		$scan = Young_Utenti_Scan::run();
		update_user_meta( get_current_user_id(), self::csv_meta( $group ), time() );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="young-utenti-' . $group . '-' . wp_date( 'Ymd-His' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // BOM: accents shown correctly in Excel.
		fputcsv( $out, array( 'ID', 'Nome utente', 'Email', 'Dominio', 'Nome visualizzato', 'Nome e cognome', 'Sito', 'Registrato', 'Ruoli', 'Online', 'In attesa', 'Bozze', 'Contenuti totali', 'Commenti approvati', 'Ultimo articolo pubblicato', 'Gruppo', 'Motivo' ), ';' );
		foreach ( $scan['users'] as $u ) {
			if ( $u['group'] !== $group ) {
				continue;
			}
			fputcsv(
				$out,
				array( $u['id'], $u['login'], $u['email'], $u['domain'], $u['name'], $u['full'], $u['url'], $u['registered'], implode( ',', $u['roles'] ), $u['live'], $u['pending'], $u['draft'], $u['total'], $u['comments'], $u['last'], self::LABELS[ $u['group'] ], $u['reason'] ),
				';'
			);
		}
		fclose( $out );
		exit;
	}

	/* ------------------------------------------------------------ bulk */

	public static function batch() {
		if ( ! self::allowed() ) {
			wp_send_json_error( 'Permesso negato.', 403 );
		}
		check_ajax_referer( 'young_utenti_batch' );

		$group   = isset( $_POST['group'] ) ? sanitize_key( wp_unslash( $_POST['group'] ) ) : '';
		$confirm = isset( $_POST['confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) : '';
		if ( ! in_array( $group, Young_Utenti_Scan::BULK, true ) ) {
			wp_send_json_error( 'Gruppo non eliminabile in blocco.', 400 );
		}
		if ( self::CONFIRM !== $confirm ) {
			wp_send_json_error( 'Scrivi ' . self::CONFIRM . ' per confermare.', 400 );
		}
		if ( ! get_user_meta( get_current_user_id(), self::csv_meta( $group ), true ) ) {
			wp_send_json_error( 'Scarica prima il CSV di backup di questo gruppo.', 400 );
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';

		$queue = get_transient( self::queue_key( $group ) );
		if ( ! empty( $_POST['start'] ) || ! is_array( $queue ) ) {
			$queue = array();
			foreach ( Young_Utenti_Scan::run()['users'] as $u ) {
				if ( $group === $u['group'] ) {
					$queue[] = $u['id'];
				}
			}
		}

		$ctx     = Young_Utenti_Scan::context();
		$chunk   = array_splice( $queue, 0, self::BATCH );
		$deleted = 0;
		$skipped = 0;
		foreach ( $chunk as $id ) {
			// Fresh check on each account: still in this group?
			if ( Young_Utenti_Scan::group_of( (int) $id, $ctx ) === $group && Young_Utenti_Scan::purge_user( (int) $id ) ) {
				++$deleted;
			} else {
				++$skipped;
			}
		}

		if ( $queue ) {
			set_transient( self::queue_key( $group ), $queue, HOUR_IN_SECONDS );
		} else {
			delete_transient( self::queue_key( $group ) );
		}
		self::add_log( self::LABELS[ $group ] . ' (blocco)', $deleted, $skipped );

		wp_send_json_success(
			array(
				'deleted'   => $deleted,
				'skipped'   => $skipped,
				'remaining' => count( $queue ),
			)
		);
	}

	/* ------------------------------------------------------------ ticked */

	public static function delete_selected() {
		if ( ! self::allowed() ) {
			wp_die( 'Permesso negato.' );
		}
		check_admin_referer( 'young_utenti_delete_selected' );

		$group   = isset( $_POST['group'] ) ? sanitize_key( wp_unslash( $_POST['group'] ) ) : '';
		$confirm = isset( $_POST['confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) : '';
		$ids     = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		if ( ! in_array( $group, Young_Utenti_Scan::SELECTABLE, true ) || self::CONFIRM !== $confirm || ! $ids ) {
			wp_safe_redirect( self::page_url( array( 'yu_error' => 'confirm' ) ) );
			exit;
		}
		if ( ! get_user_meta( get_current_user_id(), self::csv_meta( $group ), true ) ) {
			wp_safe_redirect( self::page_url( array( 'yu_error' => 'csv' ) ) );
			exit;
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';

		$ctx     = Young_Utenti_Scan::context();
		$deleted = 0;
		$skipped = 0;
		foreach ( array_slice( array_unique( $ids ), 0, self::SHOWN ) as $id ) {
			// No reassignment: the account's content is deleted permanently.
			if ( Young_Utenti_Scan::group_of( $id, $ctx ) === $group && Young_Utenti_Scan::purge_user( $id ) ) {
				++$deleted;
			} else {
				++$skipped;
			}
		}
		self::add_log( self::LABELS[ $group ] . ' (selezionati)', $deleted, $skipped );

		wp_safe_redirect( self::page_url( array( 'yu_deleted' => $deleted, 'yu_skipped' => $skipped ) ) );
		exit;
	}

	/* ------------------------------------------------------------ page */

	private static function csv_link( $group ) {
		$url  = wp_nonce_url( admin_url( 'admin-post.php?action=young_utenti_csv&group=' . $group ), 'young_utenti_csv' );
		$html = '<a class="button" href="' . esc_url( $url ) . '">Scarica CSV di backup</a>';
		$t    = (int) get_user_meta( get_current_user_id(), self::csv_meta( $group ), true );
		if ( $t ) {
			$html .= ' <span class="description">Ultimo CSV scaricato: ' . esc_html( wp_date( 'd/m/Y H:i', $t ) ) . '</span>';
		}
		return $html;
	}

	private static function n( $v ) {
		return esc_html( number_format_i18n( (int) $v ) );
	}

	/** Up to 3 titles per author, for the accounts shown in the CONTROLLO table. */
	private static function titles( array $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$in   = implode( ',', array_map( 'absint', $ids ) );
		$rows = $wpdb->get_results( "SELECT post_author, post_title, post_status FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_author IN ($in) ORDER BY post_date DESC" ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$a = (int) $r->post_author;
			if ( ! isset( $out[ $a ] ) ) {
				$out[ $a ] = array();
			}
			if ( count( $out[ $a ] ) < 3 ) {
				$out[ $a ][] = wp_trim_words( $r->post_title, 10 ) . ' (' . $r->post_status . ')';
			}
		}
		return $out;
	}

	private static function sample_table( array $rows ) {
		?>
		<table class="widefat striped">
			<thead><tr><th>ID</th><th>Nome utente</th><th>Email</th><th>Nome</th><th>Registrato</th><th>Motivo</th></tr></thead>
			<tbody>
			<?php foreach ( $rows as $u ) : ?>
				<tr><td><?php echo (int) $u['id']; ?></td><td><?php echo esc_html( $u['login'] ); ?></td><td><?php echo esc_html( $u['email'] ); ?></td><td><?php echo esc_html( $u['full'] ? $u['full'] : $u['name'] ); ?></td><td><?php echo esc_html( substr( $u['registered'], 0, 10 ) ); ?></td><td><?php echo esc_html( $u['reason'] ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private static function bulk_controls( $group, $count ) {
		if ( ! $count ) {
			return;
		}
		?>
		<p style="margin-top:1em" class="yu-bulk" data-group="<?php echo esc_attr( $group ); ?>"><strong>Eliminazione in blocco.</strong> 
			<label>Scrivi <code><?php echo esc_html( self::CONFIRM ); ?></code> per confermare: <input type="text" class="yu-confirm" autocomplete="off"></label>
			<button type="button" class="button button-primary yu-start">Elimina tutti i <?php echo self::n( $count ); ?> account di questo gruppo</button>
			<span class="yu-progress" aria-live="polite"></span>
		</p>
		<?php
	}

	public static function render() {
		if ( ! self::allowed() ) {
			wp_die( 'Permesso negato.' );
		}

		$scan    = Young_Utenti_Scan::run();
		$counts  = $scan['counts'];
		$samples = array_fill_keys( Young_Utenti_Scan::GROUPS, array() );
		$domains = array();
		$writers = array();
		$readers = 0;
		foreach ( $scan['users'] as $u ) {
			$g = $u['group'];
			if ( count( $samples[ $g ] ) < ( in_array( $g, array( 'sospetto', 'controllo' ), true ) ? self::SHOWN : self::SAMPLE ) ) {
				$samples[ $g ][] = $u;
			}
			$is_reader = ! array_diff( $u['roles'], Young_Utenti_Scan::READER_ROLES );
			if ( $is_reader ) {
				++$readers;
				$d = '' === $u['domain'] ? '(nessuno)' : $u['domain'];
				if ( ! isset( $domains[ $d ] ) ) {
					$domains[ $d ] = array_fill_keys( Young_Utenti_Scan::GROUPS, 0 );
				}
				++$domains[ $d ][ $g ];
			} else {
				$writers[] = $u;
			}
		}
		uasort( $domains, function ( $a, $b ) {
			return array_sum( $b ) - array_sum( $a );
		} );
		usort( $writers, function ( $a, $b ) {
			return strcmp( $a['last'], $b['last'] );
		} );
		$titles = self::titles( wp_list_pluck( $samples['controllo'], 'id' ) );
		$it     = 0;
		foreach ( $samples['plausibile'] ? $scan['users'] : array() as $u ) {
			if ( 'plausibile' === $u['group'] && '.it' === substr( $u['domain'], -3 ) ) {
				++$it;
			}
		}
		?>
		<div class="wrap">
			<h1>Pulizia spam</h1>

			<?php if ( isset( $_GET['yu_deleted'] ) ) : // phpcs:ignore ?>
				<div class="notice notice-success"><p>Eliminati <?php echo (int) $_GET['yu_deleted']; // phpcs:ignore ?> account; saltati <?php echo (int) ( $_GET['yu_skipped'] ?? 0 ); // phpcs:ignore ?> (cambiati nel frattempo o protetti). I loro contenuti sono stati eliminati definitivamente.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['yu_error'] ) ) : // phpcs:ignore ?>
				<div class="notice notice-error"><p><?php echo 'csv' === $_GET['yu_error'] ? 'Scarica prima il CSV di backup di quel gruppo.' : 'Seleziona almeno un account e scrivi ELIMINA per confermare.'; // phpcs:ignore ?></p></div>
			<?php endif; ?>

			<p><strong>Prima di eliminare</strong> fai un backup completo del database dal pannello dell'hosting: gli account eliminati non si recuperano. Il CSV di ogni gruppo è il registro di cosa viene cancellato.</p>

			<table class="widefat striped" style="max-width:900px">
				<thead><tr><th>Gruppo</th><th>Account</th><th>Regola</th></tr></thead>
				<tbody>
				<?php foreach ( Young_Utenti_Scan::GROUPS as $g ) : ?>
					<tr><td><a href="#yu-<?php echo esc_attr( $g ); ?>"><strong><?php echo esc_html( self::LABELS[ $g ] ); ?></strong></a></td><td><?php echo self::n( $counts[ $g ] ); ?></td><td><?php echo esc_html( self::NOTES[ $g ] ); ?></td></tr>
				<?php endforeach; ?>
					<tr><td>Totale</td><td><?php echo self::n( array_sum( $counts ) ); ?></td><td>di cui <?php echo self::n( $readers ); ?> sottoscrittori o senza ruolo, <?php echo self::n( count( $writers ) ); ?> con altri ruoli</td></tr>
				</tbody>
			</table>

			<h2>Domini email di sottoscrittori e account senza ruolo (primi 40)</h2>
			<table class="widefat striped" style="max-width:900px">
				<thead><tr><th>Dominio</th><th>Totale</th><th>Bot e spammer</th><th>Sospetti</th><th>Plausibili</th><th>Da controllare</th><th>Protetti</th></tr></thead>
				<tbody>
				<?php foreach ( array_slice( $domains, 0, 40, true ) as $d => $c ) : ?>
					<tr><td><?php echo esc_html( $d ); ?></td><td><?php echo self::n( array_sum( $c ) ); ?></td><td><?php echo self::n( $c['spam'] ); ?></td><td><?php echo self::n( $c['sospetto'] ); ?></td><td><?php echo self::n( $c['plausibile'] ); ?></td><td><?php echo self::n( $c['controllo'] ); ?></td><td><?php echo self::n( $c['protetto'] ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php foreach ( array( 'spam', 'plausibile' ) as $g ) : ?>
				<hr>
				<h2 id="yu-<?php echo esc_attr( $g ); ?>"><?php echo esc_html( self::LABELS[ $g ] ); ?> (<?php echo self::n( $counts[ $g ] ); ?>)</h2>
				<p class="description"><?php echo esc_html( self::NOTES[ $g ] ); ?></p>
				<?php if ( 'plausibile' === $g ) : ?>
					<p>Di cui con dominio .it: <strong><?php echo self::n( $it ); ?></strong>.</p>
				<?php endif; ?>
				<p><?php echo self::csv_link( $g ); // phpcs:ignore ?></p>
				<?php if ( $samples[ $g ] ) : ?>
					<p class="description">Primi <?php echo count( $samples[ $g ] ); ?> come esempio, l'elenco completo è nel CSV.</p>
					<?php self::sample_table( $samples[ $g ] ); ?>
				<?php endif; ?>
				<?php
				if ( in_array( $g, Young_Utenti_Scan::BULK, true ) ) {
					self::bulk_controls( $g, $counts[ $g ] );
				}
				?>
			<?php endforeach; ?>

			<hr>
			<h2 id="yu-sospetto">Sospetti (<?php echo self::n( $counts['sospetto'] ); ?>)</h2>
			<p class="description"><?php echo esc_html( self::NOTES['sospetto'] ); ?></p>
			<p><?php echo self::csv_link( 'sospetto' ); // phpcs:ignore ?></p>
			<?php if ( $samples['sospetto'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="young_utenti_delete_selected">
					<input type="hidden" name="group" value="sospetto">
					<?php wp_nonce_field( 'young_utenti_delete_selected' ); ?>
					<?php if ( $counts['sospetto'] > self::SHOWN ) : ?>
						<p class="description">Mostrati i primi <?php echo (int) self::SHOWN; ?>: dopo averli sistemati ricarica la pagina per i successivi.</p>
					<?php endif; ?>
					<table class="widefat striped">
						<thead><tr><th><input type="checkbox" class="yu-all" aria-label="Seleziona tutti"></th><th>ID</th><th>Nome utente</th><th>Email</th><th>Nome</th><th>Registrato</th><th>Motivo</th></tr></thead>
						<tbody>
						<?php foreach ( $samples['sospetto'] as $u ) : ?>
							<tr><td><input type="checkbox" name="ids[]" value="<?php echo (int) $u['id']; ?>"></td><td><?php echo (int) $u['id']; ?></td><td><?php echo esc_html( $u['login'] ); ?></td><td><?php echo esc_html( $u['email'] ); ?></td><td><?php echo esc_html( $u['full'] ? $u['full'] : $u['name'] ); ?></td><td><?php echo esc_html( substr( $u['registered'], 0, 10 ) ); ?></td><td><?php echo esc_html( $u['reason'] ); ?></td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p style="margin-top:1em">
						<label>Scrivi <code><?php echo esc_html( self::CONFIRM ); ?></code> per confermare: <input type="text" name="confirm" autocomplete="off"></label>
						<button type="submit" class="button button-primary">Elimina gli account selezionati</button>
					</p>
				</form>
				<?php self::bulk_controls( 'sospetto', $counts['sospetto'] ); ?>
			<?php endif; ?>

			<hr>
			<h2 id="yu-controllo">Da controllare (<?php echo self::n( $counts['controllo'] ); ?>)</h2>
			<p class="description"><?php echo esc_html( self::NOTES['controllo'] ); ?></p>
			<p><?php echo self::csv_link( 'controllo' ); // phpcs:ignore ?></p>
			<?php if ( $samples['controllo'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="young_utenti_delete_selected">
					<input type="hidden" name="group" value="controllo">
					<?php wp_nonce_field( 'young_utenti_delete_selected' ); ?>
					<table class="widefat striped">
						<thead><tr><th><input type="checkbox" class="yu-all" aria-label="Seleziona tutti"></th><th>ID</th><th>Nome utente</th><th>Email</th><th>Registrato</th><th>Ruolo</th><th>In attesa</th><th>Bozze</th><th>Totale</th><th>Ultimi contenuti</th></tr></thead>
						<tbody>
						<?php foreach ( $samples['controllo'] as $u ) : ?>
							<tr>
								<td><input type="checkbox" name="ids[]" value="<?php echo (int) $u['id']; ?>"></td>
								<td><?php echo (int) $u['id']; ?></td>
								<td><a href="<?php echo esc_url( get_edit_user_link( $u['id'] ) ); ?>"><?php echo esc_html( $u['login'] ); ?></a></td>
								<td><?php echo esc_html( $u['email'] ); ?></td>
								<td><?php echo esc_html( substr( $u['registered'], 0, 10 ) ); ?></td>
								<td><?php echo esc_html( implode( ',', $u['roles'] ) ?: 'nessuno' ); ?></td>
								<td><?php echo (int) $u['pending']; ?></td>
								<td><?php echo (int) $u['draft']; ?></td>
								<td><?php echo (int) $u['total']; ?></td>
								<td><?php echo esc_html( implode( ' · ', $titles[ $u['id'] ] ?? array() ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p style="margin-top:1em">
						<label>Scrivi <code><?php echo esc_html( self::CONFIRM ); ?></code> per confermare: <input type="text" name="confirm" autocomplete="off"></label>
						<button type="submit" class="button button-primary">Elimina gli account selezionati</button>
						<span class="description">I loro contenuti vengono eliminati definitivamente.</span>
					</p>
				</form>
			<?php endif; ?>

			<hr>
			<h2 id="yu-protetto">Protetti (<?php echo self::n( $counts['protetto'] ); ?>)</h2>
			<p class="description"><?php echo esc_html( self::NOTES['protetto'] ); ?></p>
			<p><?php echo self::csv_link( 'protetto' ); // phpcs:ignore ?></p>

			<hr>
			<h2>Panoramica di chi ha un ruolo diverso da Sottoscrittore (<?php echo self::n( count( $writers ) ); ?>)</h2>
			<p class="description">Sola lettura, dal meno attivo al più attivo. Chi non scrive più si può passare a Collaboratore da Utenti → Tutti gli utenti → "Cambia ruolo in": articoli e firma restano, ma non può più pubblicare.</p>
			<table class="widefat striped">
				<thead><tr><th>Nome utente</th><th>Nome</th><th>Email</th><th>Ruolo</th><th>Online</th><th>In attesa</th><th>Bozze</th><th>Ultimo articolo pubblicato</th><th>Gruppo</th></tr></thead>
				<tbody>
				<?php foreach ( $writers as $u ) : ?>
					<tr><td><a href="<?php echo esc_url( get_edit_user_link( $u['id'] ) ); ?>"><?php echo esc_html( $u['login'] ); ?></a></td><td><?php echo esc_html( $u['name'] ); ?></td><td><?php echo esc_html( $u['email'] ); ?></td><td><?php echo esc_html( implode( ',', $u['roles'] ) ?: 'nessuno' ); ?></td><td><?php echo (int) $u['live']; ?></td><td><?php echo (int) $u['pending']; ?></td><td><?php echo (int) $u['draft']; ?></td><td><?php echo esc_html( $u['last'] ? wp_date( 'd/m/Y', strtotime( $u['last'] ) ) : 'mai' ); ?></td><td><?php echo esc_html( self::LABELS[ $u['group'] ] ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php $log = array_reverse( (array) get_option( self::LOG, array() ) ); ?>
			<?php if ( $log ) : ?>
				<h2>Registro</h2>
				<table class="widefat striped" style="max-width:720px">
					<thead><tr><th>Data</th><th>Amministratore</th><th>Operazione</th><th>Eliminati</th><th>Saltati</th></tr></thead>
					<tbody>
					<?php foreach ( array_slice( $log, 0, 30 ) as $e ) : ?>
						<tr><td><?php echo esc_html( wp_date( 'd/m/Y H:i', $e['time'] ) ); ?></td><td><?php echo esc_html( $e['admin'] ); ?></td><td><?php echo esc_html( $e['what'] ); ?></td><td><?php echo (int) $e['deleted']; ?></td><td><?php echo (int) $e['skipped']; ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<script>
		( function () {
			document.querySelectorAll( '.yu-all' ).forEach( function ( all ) {
				all.addEventListener( 'change', function () {
					all.closest( 'form' ).querySelectorAll( 'input[name="ids[]"]' ).forEach( function ( c ) { c.checked = all.checked; } );
				} );
			} );
			var nonce = <?php echo wp_json_encode( wp_create_nonce( 'young_utenti_batch' ) ); ?>;
			document.querySelectorAll( '.yu-bulk' ).forEach( function ( box ) {
				var btn = box.querySelector( '.yu-start' ), out = box.querySelector( '.yu-progress' );
				var group = box.getAttribute( 'data-group' ), done = 0, skipped = 0;
				function step( start ) {
					var body = new URLSearchParams();
					body.append( 'action', 'young_utenti_batch' );
					body.append( '_ajax_nonce', nonce );
					body.append( 'group', group );
					body.append( 'confirm', box.querySelector( '.yu-confirm' ).value.trim() );
					if ( start ) { body.append( 'start', '1' ); }
					fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', body: body } )
						.then( function ( r ) { return r.json(); } )
						.then( function ( r ) {
							if ( ! r.success ) { out.textContent = ' Fermato: ' + r.data; btn.disabled = false; return; }
							done += r.data.deleted; skipped += r.data.skipped;
							out.textContent = ' Eliminati ' + done + ', saltati ' + skipped + ', restano ' + r.data.remaining + '…';
							if ( r.data.remaining > 0 ) { step( false ); } else { out.textContent = ' Finito: eliminati ' + done + ', saltati ' + skipped + '. Ricarica la pagina per i nuovi conteggi.'; }
						} )
						.catch( function () { out.textContent = ' Interrotto dopo ' + done + ' eliminati: clicca di nuovo per riprendere.'; btn.disabled = false; } );
				}
				btn.addEventListener( 'click', function () {
					if ( ! window.confirm( 'Eliminare definitivamente tutti gli account di questo gruppo?' ) ) { return; }
					btn.disabled = true; done = 0; skipped = 0;
					step( true );
				} );
			} );
		} )();
		</script>
		<?php
	}
}
