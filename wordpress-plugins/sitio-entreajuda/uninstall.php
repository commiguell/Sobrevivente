<?php
/**
 * Desinstalação: só apaga dados se a opção «Apagar dados ao desinstalar»
 * estiver ativa nas definições do plugin.
 *
 * @package SitioEntreajuda
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$sitio_opcoes = (array) get_option( 'sitio_opcoes', array() );

wp_clear_scheduled_hook( 'sitio_cron_diario' );

if ( empty( $sitio_opcoes['apagar_dados'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'sitio_publicacoes', 'sitio_membros', 'sitio_cps' ) as $sitio_tabela ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . $sitio_tabela ); // phpcs:ignore
}
delete_option( 'sitio_opcoes' );
delete_option( 'sitio_db_version' );
