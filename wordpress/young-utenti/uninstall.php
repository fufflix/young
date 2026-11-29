<?php
/**
 * Removes the plugin's log on uninstall. Deleted accounts are not restored.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'young_utenti_log' );
delete_metadata( 'user', 0, 'young_utenti_csv_spam', '', true );
delete_metadata( 'user', 0, 'young_utenti_csv_controllo', '', true );
delete_metadata( 'user', 0, 'young_utenti_csv_protetto', '', true );
