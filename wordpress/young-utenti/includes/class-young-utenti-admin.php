<?php
/**
 * Utenti → Pulizia spam (Administrators only).
 *
 * 1. Summary of the three groups and registrations per year.
 * 2. CSV backup of each group (semicolon-separated, opens in Excel).
 * 3. Bulk deletion of the SPAM group, in batches, after the CSV has been
 *    downloaded and the word ELIMINA typed.
 * 4. One-by-one deletion of ticked accounts in the CONTROLLO group: their
 *    unpublished posts go to the Trash (recoverable for 30 days).
 */

defined( 'ABSPATH' ) || exit;

class Young_Utenti_Admin {

	const SLUG    = 'young-pulizia';
	const CAP     = 'delete_users';
	const LOG     = 'young_utenti_log';
	const BATCH   = 50;
	const CONFIRM = 'ELIMINA';
	const SHOWN   = 500;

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

	private static function queue_key() {
		return 'young_utenti_queue_' . get_current_user_id();
	}

	private static function add_log( $what, $deleted, $skipped ) {
		$log   = (array) get_option( self::LOG, array() );
		$me    = wp_get_current_user();
		$log[] = array(
			'time'    => time(),
			'admin'   => $me ? $me->user_login : '',
			'what'    => $what,
			'deleted' => (int) $deleted,
			'skipped' => (int) $skipped,
		);
		update_option( self::LOG, array_slice( $log, -200 ), false );
	}

	/* ------------------------------------------------------------ CSV */

	public static function csv() {
		if ( ! self::allowed() ) {
			wp_die( 'Permesso negato.' );
		}
		check_admin_referer( 'young_utenti_csv' );
		$group = isset( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : '';
		if ( ! in_array( $group, array( Young_Utenti_Scan::SPAM, Young_Utenti_Scan::CONTROLLO, Young_Utenti_Scan::PROTETTO ), true ) ) {
			wp_die( 'Gruppo non valido.' );
		}

		$scan = Young_Utenti_Scan::run();
		update_user_meta( get_current_user_id(), 'young_utenti_csv_' . $group, time() );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="young-utenti-' . $group . '-' . wp_date( 'Ymd-His' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // BOM: accents shown correctly in Excel.
		fputcsv( $out, array( 'ID', 'Nome utente', 'Email', 'Nome visualizzato', 'Sito', 'Registrato', 'Ruoli', 'Online', 'In attesa', 'Bozze', 'Contenuti totali', 'Commenti approvati', 'Gruppo' ), ';' );
		foreach ( $scan['users'] as $u ) {
			if ( $u['group'] !== $group ) {
				continue;
			}
			fputcsv(
				$out,
				array( $u['id'], $u['login'], $u['email'], $u['name'], $u['url'], $u['registered'], implode( ',', $u['roles'] ), $u['live'], $u['pending'], $u['draft'], $u['total'], $u['comments'], $u['group'] ),
				';'
			);
		}
		fclose( $out );
		exit;
	}

	/* ------------------------------------------------------------ bulk SPAM */

	public static function batch() {
		if ( ! self::allowed() ) {
			wp_send_json_error( 'Permesso negato.', 403 );
		}
		check_ajax_referer( 'young_utenti_batch' );

		$confirm = isset( $_POST['confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) : '';
		if ( self::CONFIRM !== $confirm ) {
			wp_send_json_error( 'Scrivi ' . self::CONFIRM . ' per confermare.', 400 );
		}
		if ( ! get_user_meta( get_current_user_id(), 'young_utenti_csv_' . Young_Utenti_Scan::SPAM, true ) ) {
			wp_send_json_error( 'Scarica prima il CSV di backup del gruppo spam.', 400 );
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';

		$start = ! empty( $_POST['start'] );
		$queue = get_transient( self::queue_key() );
		if ( $start || ! is_array( $queue ) ) {
			$scan  = Young_Utenti_Scan::run();
			$queue = array();
			foreach ( $scan['users'] as $u ) {
				if ( Young_Utenti_Scan::SPAM === $u['group'] ) {
					$queue[] = $u['id'];
				}
			}
		}

		$chunk   = array_splice( $queue, 0, self::BATCH );
		$deleted = 0;
		$skipped = 0;
		foreach ( $chunk as $id ) {
			// Fresh check on each account: nothing changed since the scan?
			if ( Young_Utenti_Scan::SPAM === Young_Utenti_Scan::group_of( (int) $id ) && wp_delete_user( (int) $id ) ) {
				++$deleted;
			} else {
				++$skipped;
			}
		}

		if ( $queue ) {
			set_transient( self::queue_key(), $queue, HOUR_IN_SECONDS );
		} else {
			delete_transient( self::queue_key() );
		}
		self::add_log( 'spam (blocco)', $deleted, $skipped );

		wp_send_json_success(
			array(
				'deleted'   => $deleted,
				'skipped'   => $skipped,
				'remaining' => count( $queue ),
			)
		);
	}

	/* ------------------------------------------------------------ CONTROLLO, ticked */

	public static function delete_selected() {
		if ( ! self::allowed() ) {
			wp_die( 'Permesso negato.' );
		}
		check_admin_referer( 'young_utenti_delete_selected' );

		$confirm = isset( $_POST['confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm'] ) ) : '';
		$ids     = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		if ( self::CONFIRM !== $confirm || ! $ids ) {
			wp_safe_redirect( self::page_url( array( 'yu_error' => 'confirm' ) ) );
			exit;
		}
		if ( ! get_user_meta( get_current_user_id(), 'young_utenti_csv_' . Young_Utenti_Scan::CONTROLLO, true ) ) {
			wp_safe_redirect( self::page_url( array( 'yu_error' => 'csv' ) ) );
			exit;
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';

		$deleted = 0;
		$skipped = 0;
		foreach ( array_slice( array_unique( $ids ), 0, self::SHOWN ) as $id ) {
			$group = Young_Utenti_Scan::group_of( $id );
			// No reassignment: the account's unpublished posts go to the Trash.
			if ( in_array( $group, array( Young_Utenti_Scan::SPAM, Young_Utenti_Scan::CONTROLLO ), true ) && wp_delete_user( $id ) ) {
				++$deleted;
			} else {
				++$skipped;
			}
		}
		self::add_log( 'da controllare (selezionati)', $deleted, $skipped );

		wp_safe_redirect( self::page_url( array( 'yu_deleted' => $deleted, 'yu_skipped' => $skipped ) ) );
		exit;
	}

	/* ------------------------------------------------------------ page */

	private static function csv_link( $group ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=young_utenti_csv&group=' . $group ), 'young_utenti_csv' );
		return '<a class="button" href="' . esc_url( $url ) . '">Scarica CSV di backup</a>';
	}

	private static function csv_done( $group ) {
		$t = (int) get_user_meta( get_current_user_id(), 'young_utenti_csv_' . $group, true );
		return $t ? ' <span class="description">Ultimo CSV scaricato: ' . esc_html( wp_date( 'd/m/Y H:i', $t ) ) . '</span>' : '';
	}

	/** Up to 3 titles per author, for the accounts shown in the CONTROLLO table. */
	private static function titles( array $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$in   = implode( ',', array_map( 'absint', $ids ) );
		$rows = $wpdb->get_results( "SELECT post_author, post_title, post_status, post_date FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_author IN ($in) ORDER BY post_date DESC" ); // phpcs:ignore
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

	public static function render() {
		if ( ! self::allowed() ) {
			wp_die( 'Permesso negato.' );
		}

		$scan   = Young_Utenti_Scan::run();
		$counts = $scan['counts'];
		$years  = array();
		$spam   = array();
		$check  = array();
		foreach ( $scan['users'] as $u ) {
			$y = substr( $u['registered'], 0, 4 );
			if ( ! isset( $years[ $y ] ) ) {
				$years[ $y ] = array( Young_Utenti_Scan::SPAM => 0, Young_Utenti_Scan::CONTROLLO => 0, Young_Utenti_Scan::PROTETTO => 0 );
			}
			++$years[ $y ][ $u['group'] ];
			if ( Young_Utenti_Scan::SPAM === $u['group'] && count( $spam ) < 30 ) {
				$spam[] = $u;
			} elseif ( Young_Utenti_Scan::CONTROLLO === $u['group'] && count( $check ) < self::SHOWN ) {
				$check[] = $u;
			}
		}
		ksort( $years );
		$titles = self::titles( wp_list_pluck( $check, 'id' ) );
		$total  = array_sum( $counts );
		?>
		<div class="wrap">
			<h1>Pulizia spam</h1>

			<?php if ( isset( $_GET['yu_deleted'] ) ) : // phpcs:ignore ?>
				<div class="notice notice-success"><p>Eliminati <?php echo (int) $_GET['yu_deleted']; // phpcs:ignore ?> account; saltati <?php echo (int) ( $_GET['yu_skipped'] ?? 0 ); // phpcs:ignore ?> (non più nel gruppo o protetti). I loro articoli non pubblicati sono nel Cestino.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['yu_error'] ) ) : // phpcs:ignore ?>
				<div class="notice notice-error"><p><?php echo 'csv' === $_GET['yu_error'] ? 'Scarica prima il CSV di backup del gruppo "Da controllare".' : 'Seleziona almeno un account e scrivi ELIMINA per confermare.'; // phpcs:ignore ?></p></div>
			<?php endif; ?>

			<p><strong>Prima di iniziare</strong> fai un backup completo del database dal pannello dell'hosting: l'eliminazione degli account non si può annullare. Il CSV di ogni gruppo serve come registro di cosa è stato cancellato.</p>

			<table class="widefat striped" style="max-width:720px">
				<thead><tr><th>Gruppo</th><th>Account</th><th>Cosa succede</th></tr></thead>
				<tbody>
					<tr><td><strong>Spam</strong></td><td><?php echo esc_html( number_format_i18n( $counts['spam'] ) ); ?></td><td>Nessun ruolo o solo Sottoscrittore, zero contenuti, zero commenti approvati. Eliminabili in blocco.</td></tr>
					<tr><td><strong>Da controllare</strong></td><td><?php echo esc_html( number_format_i18n( $counts['controllo'] ) ); ?></td><td>Hanno un ruolo di scrittura o contenuti mai pubblicati (bozze, in attesa, media). Si eliminano solo quelli spuntati.</td></tr>
					<tr><td><strong>Protetti</strong></td><td><?php echo esc_html( number_format_i18n( $counts['protetto'] ) ); ?></td><td>Amministratori, Editori, chi ha almeno un contenuto online, tu, gli account dei token Young MCP. Mai toccati.</td></tr>
					<tr><td>Totale</td><td><?php echo esc_html( number_format_i18n( $total ) ); ?></td><td></td></tr>
				</tbody>
			</table>

			<h2>Registrazioni per anno</h2>
			<table class="widefat striped" style="max-width:520px">
				<thead><tr><th>Anno</th><th>Spam</th><th>Da controllare</th><th>Protetti</th></tr></thead>
				<tbody>
				<?php foreach ( $years as $y => $g ) : ?>
					<tr><td><?php echo esc_html( $y ); ?></td><td><?php echo esc_html( number_format_i18n( $g['spam'] ) ); ?></td><td><?php echo esc_html( number_format_i18n( $g['controllo'] ) ); ?></td><td><?php echo esc_html( number_format_i18n( $g['protetto'] ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<hr>
			<h2>1. Spam (<?php echo esc_html( number_format_i18n( $counts['spam'] ) ); ?>)</h2>
			<p><?php echo self::csv_link( 'spam' ) . self::csv_done( 'spam' ); // phpcs:ignore ?></p>
			<?php if ( $spam ) : ?>
				<p class="description">Esempio dei primi <?php echo count( $spam ); ?>: l'elenco completo è nel CSV.</p>
				<table class="widefat striped">
					<thead><tr><th>ID</th><th>Nome utente</th><th>Email</th><th>Sito</th><th>Registrato</th><th>Ruolo</th></tr></thead>
					<tbody>
					<?php foreach ( $spam as $u ) : ?>
						<tr><td><?php echo (int) $u['id']; ?></td><td><?php echo esc_html( $u['login'] ); ?></td><td><?php echo esc_html( $u['email'] ); ?></td><td><?php echo esc_html( $u['url'] ); ?></td><td><?php echo esc_html( $u['registered'] ); ?></td><td><?php echo esc_html( implode( ',', $u['roles'] ) ?: 'nessuno' ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p style="margin-top:1em">
					<label>Scrivi <code><?php echo esc_html( self::CONFIRM ); ?></code> per confermare: <input type="text" id="yu-confirm" autocomplete="off"></label>
					<button type="button" class="button button-primary" id="yu-start">Elimina tutti gli account spam</button>
				</p>
				<p id="yu-progress" aria-live="polite"></p>
			<?php endif; ?>

			<hr>
			<h2>2. Da controllare (<?php echo esc_html( number_format_i18n( $counts['controllo'] ) ); ?>)</h2>
			<p><?php echo self::csv_link( 'controllo' ) . self::csv_done( 'controllo' ); // phpcs:ignore ?></p>
			<?php if ( $check ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="young_utenti_delete_selected">
					<?php wp_nonce_field( 'young_utenti_delete_selected' ); ?>
					<?php if ( $counts['controllo'] > self::SHOWN ) : ?>
						<p class="description">Mostrati i primi <?php echo (int) self::SHOWN; ?>: dopo averli sistemati ricarica la pagina per i successivi.</p>
					<?php endif; ?>
					<table class="widefat striped">
						<thead><tr><th><input type="checkbox" id="yu-all" aria-label="Seleziona tutti"></th><th>ID</th><th>Nome utente</th><th>Email</th><th>Registrato</th><th>Ruolo</th><th>In attesa</th><th>Bozze</th><th>Totale</th><th>Ultimi contenuti</th></tr></thead>
						<tbody>
						<?php foreach ( $check as $u ) : ?>
							<tr>
								<td><input type="checkbox" name="ids[]" value="<?php echo (int) $u['id']; ?>"></td>
								<td><?php echo (int) $u['id']; ?></td>
								<td><a href="<?php echo esc_url( get_edit_user_link( $u['id'] ) ); ?>"><?php echo esc_html( $u['login'] ); ?></a></td>
								<td><?php echo esc_html( $u['email'] ); ?></td>
								<td><?php echo esc_html( $u['registered'] ); ?></td>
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
						<span class="description">I loro articoli non pubblicati vanno nel Cestino.</span>
					</p>
				</form>
			<?php endif; ?>

			<hr>
			<h2>3. Protetti (<?php echo esc_html( number_format_i18n( $counts['protetto'] ) ); ?>)</h2>
			<p><?php echo self::csv_link( 'protetto' ); // phpcs:ignore ?> <span class="description">Controlla che qui ci siano solo persone che conosci: chi ha un ruolo Editore o Amministratore senza motivo va declassato a mano da Utenti.</span></p>

			<?php $log = array_reverse( (array) get_option( self::LOG, array() ) ); ?>
			<?php if ( $log ) : ?>
				<h2>Registro</h2>
				<table class="widefat striped" style="max-width:720px">
					<thead><tr><th>Data</th><th>Amministratore</th><th>Gruppo</th><th>Eliminati</th><th>Saltati</th></tr></thead>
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
			var all = document.getElementById( 'yu-all' );
			if ( all ) {
				all.addEventListener( 'change', function () {
					document.querySelectorAll( 'input[name="ids[]"]' ).forEach( function ( c ) { c.checked = all.checked; } );
				} );
			}
			var btn = document.getElementById( 'yu-start' );
			if ( ! btn ) { return; }
			var out = document.getElementById( 'yu-progress' );
			var done = 0, skipped = 0;
			function step( start ) {
				var body = new URLSearchParams();
				body.append( 'action', 'young_utenti_batch' );
				body.append( '_ajax_nonce', <?php echo wp_json_encode( wp_create_nonce( 'young_utenti_batch' ) ); ?> );
				body.append( 'confirm', document.getElementById( 'yu-confirm' ).value.trim() );
				if ( start ) { body.append( 'start', '1' ); }
				fetch( ajaxurl, { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( r ) { return r.json(); } )
					.then( function ( r ) {
						if ( ! r.success ) { out.textContent = 'Fermato: ' + r.data; btn.disabled = false; return; }
						done += r.data.deleted; skipped += r.data.skipped;
						out.textContent = 'Eliminati ' + done + ', saltati ' + skipped + ', restano ' + r.data.remaining + '…';
						if ( r.data.remaining > 0 ) { step( false ); } else { out.textContent = 'Finito: eliminati ' + done + ', saltati ' + skipped + '. Ricarica la pagina per il nuovo conteggio.'; }
					} )
					.catch( function () { out.textContent = 'Errore di rete dopo ' + done + ' eliminati: clicca di nuovo per riprendere.'; btn.disabled = false; } );
			}
			btn.addEventListener( 'click', function () {
				if ( ! window.confirm( 'Eliminare definitivamente tutti gli account del gruppo spam?' ) ) { return; }
				btn.disabled = true; done = 0; skipped = 0;
				step( true );
			} );
		} )();
		</script>
		<?php
	}
}
