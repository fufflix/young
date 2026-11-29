<?php
/**
 * Plugin Name:       Young Utenti
 * Description:       Gestione degli utenti in blocco: aggiunge al server Young MCP gli strumenti per cercare, classificare (bot e spammer, sospetti, persone plausibili) ed eliminare o modificare gli account in blocco su richiesta in chat, più la pagina Utenti → Pulizia spam. Richiede Young MCP. Da disattivare a pulizia finita: gli strumenti spariscono.
 * Version:           2.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Young.it
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       young-utenti
 */

defined( 'ABSPATH' ) || exit;

define( 'YOUNG_UTENTI_VERSION', '2.0.0' );
define( 'YOUNG_UTENTI_DIR', plugin_dir_path( __FILE__ ) );

require_once YOUNG_UTENTI_DIR . 'includes/class-young-utenti-scan.php';
require_once YOUNG_UTENTI_DIR . 'includes/class-young-utenti-mcp.php';
Young_Utenti_MCP::init();

if ( is_admin() ) {
	require_once YOUNG_UTENTI_DIR . 'includes/class-young-utenti-admin.php';
	Young_Utenti_Admin::init();
}
