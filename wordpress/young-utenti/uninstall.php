<?php
/**
 * Removes the plugin's data on uninstall. Deleted accounts are not restored.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'young_utenti_log' );
delete_option( 'young_utenti_deleted' );
foreach ( array( 'spam', 'sospetto', 'plausibile', 'controllo', 'protetto' ) as $g ) {
	delete_metadata( 'user', 0, 'young_utenti_csv_' . $g, '', true );
}
