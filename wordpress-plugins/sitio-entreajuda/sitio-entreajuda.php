<?php
/**
 * Plugin Name:       Sítio - Entreajuda Local
 * Plugin URI:        https://madeirense.eu/
 * Description:       Rede de entreajuda hiperlocal para a Madeira: dou, preciso, procuro e troco entre vizinhos, ligados pela proximidade do Código Postal e integrada no perfil BuddyBoss.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            madeirense.eu
 * Text Domain:       sitio-entreajuda
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 *
 * @package SitioEntreajuda
 */

defined( 'ABSPATH' ) || exit;

define( 'SITIO_VERSION', '1.0.0' );
define( 'SITIO_DB_VERSION', '1.0.0' );
define( 'SITIO_FILE', __FILE__ );
define( 'SITIO_DIR', plugin_dir_path( __FILE__ ) );
define( 'SITIO_URL', plugin_dir_url( __FILE__ ) );
define( 'SITIO_SLUG', 'sitio' );

require_once SITIO_DIR . 'includes/class-sitio-db.php';
require_once SITIO_DIR . 'includes/class-sitio-buddyboss.php';
require_once SITIO_DIR . 'includes/class-sitio-admin.php';

/**
 * Definições do plugin com valores por omissão.
 *
 * @param string|null $chave Chave concreta ou null para todas.
 * @return mixed
 */
function sitio_opcao( $chave = null ) {
	$padrao = array(
		'limite_cps'        => 10,        // Nº de códigos postais próximos no feed (incluindo o próprio).
		'fonte_proximidade' => 'membros', // 'membros' = só CPs com aderentes; 'todos' = inclui a tabela auxiliar.
		'limite_hora'       => 5,         // Máximo de publicações por utilizador por hora.
		'dias_expirar'      => 60,        // Publicações ativas passam a concluídas após N dias (0 = nunca).
		'modo_escuro'       => 'tema',    // 'tema' (segue o BuddyBoss) ou 'sistema' (prefers-color-scheme).
		'apagar_dados'      => 0,         // Apagar tabelas ao desinstalar.
	);
	$opcoes = wp_parse_args( (array) get_option( 'sitio_opcoes', array() ), $padrao );

	if ( null === $chave ) {
		return $opcoes;
	}
	return isset( $opcoes[ $chave ] ) ? $opcoes[ $chave ] : null;
}

/**
 * Wrapper modular pedido na especificação: devolve os N códigos postais
 * (numéricos) mais próximos, incluindo o próprio.
 *
 * @param int $cp_numerico Ex.: 9000123.
 * @param int $limite      Nº de CPs.
 * @return int[]
 */
function sitio_get_proximos_cps( $cp_numerico, $limite = 10 ) {
	return Sitio_DB::get_proximos_cps( $cp_numerico, $limite );
}

/* -------------------------------------------------------------------------
 * Ativação / desativação / atualização do esquema.
 * ---------------------------------------------------------------------- */

register_activation_hook( __FILE__, 'sitio_ativar' );
function sitio_ativar() {
	Sitio_DB::instalar();
	if ( ! wp_next_scheduled( 'sitio_cron_diario' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'sitio_cron_diario' );
	}
}

register_deactivation_hook( __FILE__, 'sitio_desativar' );
function sitio_desativar() {
	wp_clear_scheduled_hook( 'sitio_cron_diario' );
}

// Atualiza as tabelas quando a versão do esquema muda (ex.: atualização por FTP).
add_action( 'plugins_loaded', function () {
	if ( get_option( 'sitio_db_version' ) !== SITIO_DB_VERSION ) {
		Sitio_DB::instalar();
	}
	load_plugin_textdomain( 'sitio-entreajuda', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
} );

// Arquivo automático das publicações antigas.
add_action( 'sitio_cron_diario', array( 'Sitio_DB', 'expirar_publicacoes' ) );

// Limpeza de dados quando uma conta é apagada (RGPD).
add_action( 'deleted_user', array( 'Sitio_DB', 'apagar_dados_utilizador' ) );
add_action( 'bp_core_deleted_account', array( 'Sitio_DB', 'apagar_dados_utilizador' ) );

/* -------------------------------------------------------------------------
 * Arranque dos módulos.
 * ---------------------------------------------------------------------- */

add_action( 'bp_loaded', array( 'Sitio_BuddyBoss', 'init' ) );

if ( is_admin() ) {
	add_action( 'plugins_loaded', array( 'Sitio_Admin', 'init' ) );
}

// Aviso no wp-admin se o BuddyBoss Platform não estiver ativo.
add_action( 'admin_notices', function () {
	if ( function_exists( 'buddypress' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'O plugin «Sítio - Entreajuda Local» precisa do BuddyBoss Platform ativo para mostrar a aba «Sítio» nos perfis.', 'sitio-entreajuda' ) . '</p></div>';
} );

// Ligação rápida às definições na lista de plugins.
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=sitio' ) ) . '">' . esc_html__( 'Painel', 'sitio-entreajuda' ) . '</a>' );
	return $links;
} );
