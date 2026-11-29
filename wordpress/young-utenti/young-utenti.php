<?php
/**
 * Plugin Name:       Young Utenti
 * Description:       Sicurezza degli account: registrazione chiusa, password per le applicazioni solo a Editori e Amministratori, e la pagina Utenti → Pulizia spam per eliminare in blocco gli account spam con backup CSV.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Young.it
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       young-utenti
 */

defined( 'ABSPATH' ) || exit;

define( 'YOUNG_UTENTI_VERSION', '1.0.0' );
define( 'YOUNG_UTENTI_DIR', plugin_dir_path( __FILE__ ) );

require_once YOUNG_UTENTI_DIR . 'includes/class-young-utenti-hardening.php';
Young_Utenti_Hardening::init();

if ( is_admin() ) {
	require_once YOUNG_UTENTI_DIR . 'includes/class-young-utenti-scan.php';
	require_once YOUNG_UTENTI_DIR . 'includes/class-young-utenti-admin.php';
	Young_Utenti_Admin::init();
}
