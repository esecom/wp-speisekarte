<?php
/**
 * Deinstallation: Optionen, Rolle, Recht und erzeugte PDFs entfernen.
 *
 * @package ESEcom\Speisekarte
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'esecom_speisekarte', 'esecom_speisekarte_verlauf', 'esecom_speisekarte_einstellungen', 'esecom_speisekarte_pdf', 'esecom_speisekarte_db_version' ) as $esecom_speisekarte_option ) {
	delete_option( $esecom_speisekarte_option );
}

remove_role( 'esecom_speisekarte' );

foreach ( array( 'administrator', 'editor' ) as $esecom_speisekarte_role_name ) {
	$esecom_speisekarte_role = get_role( $esecom_speisekarte_role_name );
	if ( $esecom_speisekarte_role ) {
		$esecom_speisekarte_role->remove_cap( 'esecom_speisekarte_pflegen' );
	}
}

$esecom_speisekarte_upload = wp_upload_dir();
$esecom_speisekarte_dir    = trailingslashit( $esecom_speisekarte_upload['basedir'] ) . 'speisekarte';

if ( is_dir( $esecom_speisekarte_dir ) ) {
	$esecom_speisekarte_files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $esecom_speisekarte_dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $esecom_speisekarte_files as $esecom_speisekarte_file ) {
		$esecom_speisekarte_file->isDir() ? rmdir( $esecom_speisekarte_file->getPathname() ) : wp_delete_file( $esecom_speisekarte_file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
	rmdir( $esecom_speisekarte_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}
