<?php
/**
 * Desinstalação: só apaga dados se a opção «Apagar dados ao desinstalar»
 * estiver ativa nas definições do plugin.
 *
 * @package SitioEntreajuda
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$sitio_opcoes = (array) get_option( 'sitio_opcoes', array() );

foreach ( array( 'sitio_cron_diario', 'sitio_cron_semanal', 'sitio_resumo_lote', 'sitio_sync_passo', 'sitio_notificar_publicacao' ) as $sitio_hook ) {
	wp_clear_scheduled_hook( $sitio_hook );
}

if ( empty( $sitio_opcoes['apagar_dados'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'sitio_denuncias', 'sitio_publicacoes', 'sitio_membros', 'sitio_cps' ) as $sitio_tabela ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . $sitio_tabela ); // phpcs:ignore
}
foreach ( array( 'sitio_opcoes', 'sitio_db_version', 'sitio_poligonos', 'sitio_sync', 'sitio_resumo_cursor' ) as $sitio_opcao ) {
	delete_option( $sitio_opcao );
}
delete_metadata( 'user', 0, 'sitio_cp_alterado_em', '', true );
delete_metadata( 'user', 0, 'sitio_cp_anterior', '', true );
foreach ( array( 'administrator', 'editor' ) as $sitio_papel ) {
	$sitio_r = get_role( $sitio_papel );
	if ( $sitio_r ) {
		$sitio_r->remove_cap( 'sitio_moderar' );
	}
}
