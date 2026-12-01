<?php
/**
 * Plugin Name:       Sítio - Entreajuda Local
 * Plugin URI:        https://madeirense.eu/
 * Description:       Rede de entreajuda hiperlocal para a Madeira: dou, preciso, procuro e troco entre vizinhos, ligados pela proximidade real do Código Postal e integrada no perfil BuddyBoss.
 * Version:           1.1.0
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

define( 'SITIO_VERSION', '1.1.0' );
define( 'SITIO_DB_VERSION', '1.1.0' );
define( 'SITIO_FILE', __FILE__ );
define( 'SITIO_DIR', plugin_dir_path( __FILE__ ) );
define( 'SITIO_URL', plugin_dir_url( __FILE__ ) );
define( 'SITIO_SLUG', 'sitio' );

require_once SITIO_DIR . 'includes/class-sitio-db.php';
require_once SITIO_DIR . 'includes/class-sitio-geo.php';
require_once SITIO_DIR . 'includes/class-sitio-sync.php';
require_once SITIO_DIR . 'includes/class-sitio-servico.php';
require_once SITIO_DIR . 'includes/class-sitio-rest.php';
require_once SITIO_DIR . 'includes/class-sitio-buddyboss.php';
require_once SITIO_DIR . 'includes/class-sitio-notificacoes.php';
require_once SITIO_DIR . 'includes/class-sitio-privacidade.php';
require_once SITIO_DIR . 'includes/class-sitio-admin.php';

/**
 * Definições do plugin com valores por omissão.
 *
 * @param string|null $chave Chave concreta ou null para todas.
 * @return mixed
 */
function sitio_opcao( $chave = null ) {
	$padrao = array(
		// Proximidade.
		'limite_cps'            => 10,        // Nº mínimo de códigos postais próximos no feed (inclui o próprio).
		'raio_max'              => 15,        // Raio máximo (km) para alargar automaticamente.
		'min_publicacoes'       => 5,         // Alarga o raio até haver pelo menos N publicações (0 = não alarga).
		'fonte_proximidade'     => 'membros', // 'membros' = só CPs com aderentes; 'todos' = inclui a tabela auxiliar.
		// Publicações.
		'limite_hora'           => 5,         // Máximo de publicações por utilizador por hora.
		'dias_expirar'          => 60,        // Arquivo automático após N dias sem renovação (0 = nunca).
		'aviso_dias'            => 3,         // Avisa o autor N dias antes de arquivar (0 = não avisa).
		'fotos'                 => 1,         // Permitir fotografias.
		'foto_max_mb'           => 8,         // Tamanho máximo do envio.
		// Privacidade e moderação.
		'dias_alterar_cp'       => 30,        // Intervalo mínimo entre mudanças de CP (0 = sem limite).
		'limite_denuncias'      => 3,         // Oculta automaticamente com N denúncias (0 = nunca).
		'palavras_proibidas'    => '',        // Uma por linha.
		'limite_mensagens_hora' => 20,        // Mensagens enviadas pelo Sítio por hora.
		// Notificações.
		'tipos_notificar'       => array( 'preciso' ),
		'resumo_semanal'        => 1,
		// Aspeto e dados.
		'modo_escuro'           => 'tema',    // 'tema' (segue o BuddyBoss) ou 'sistema' (prefers-color-scheme).
		'apagar_dados'          => 0,         // Apagar tabelas ao desinstalar.
	);
	$opcoes = wp_parse_args( (array) get_option( 'sitio_opcoes', array() ), $padrao );

	if ( null === $chave ) {
		return $opcoes;
	}
	return isset( $opcoes[ $chave ] ) ? $opcoes[ $chave ] : null;
}

/**
 * Wrapper modular: códigos postais (numéricos) próximos, incluindo o próprio.
 *
 * @param int $cp_numerico Ex.: 9000123.
 * @param int $limite      Nº de CPs.
 * @return int[]
 */
function sitio_get_proximos_cps( $cp_numerico, $limite = 10 ) {
	return Sitio_DB::get_proximos_cps( $cp_numerico, $limite );
}

/* -------------------------------------------------------------------------
 * Ativação / desativação / atualização.
 * ---------------------------------------------------------------------- */

/** Agenda as tarefas periódicas (idempotente). */
function sitio_agendar() {
	if ( ! wp_next_scheduled( 'sitio_cron_diario' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'sitio_cron_diario' );
	}
	if ( ! wp_next_scheduled( 'sitio_cron_semanal' ) ) {
		// Domingo às 18h (hora da Madeira).
		$quando = new DateTime( 'next sunday 18:00', wp_timezone() );
		wp_schedule_event( $quando->getTimestamp(), 'weekly', 'sitio_cron_semanal' );
	}
}

register_activation_hook( __FILE__, 'sitio_ativar' );
function sitio_ativar() {
	Sitio_DB::instalar();
	sitio_agendar();
}

register_deactivation_hook( __FILE__, 'sitio_desativar' );
function sitio_desativar() {
	foreach ( array( 'sitio_cron_diario', 'sitio_cron_semanal', 'sitio_resumo_lote', 'sitio_sync_passo' ) as $h ) {
		wp_clear_scheduled_hook( $h );
	}
}

// Atualiza as tabelas quando a versão do esquema muda (aditivo, sem perda de dados).
add_action( 'plugins_loaded', function () {
	if ( get_option( 'sitio_db_version' ) !== SITIO_DB_VERSION ) {
		Sitio_DB::instalar();
		sitio_agendar();
	}
	load_plugin_textdomain( 'sitio-entreajuda', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
} );

// Garante o agendamento mesmo que uma corrida no WP-Cron o tenha perdido.
add_action( 'admin_init', 'sitio_agendar' );

// Arquivo automático das publicações antigas.
add_action( 'sitio_cron_diario', array( 'Sitio_DB', 'expirar_publicacoes' ) );

// Limpeza de dados quando uma conta é apagada (RGPD).
add_action( 'deleted_user', array( 'Sitio_DB', 'apagar_dados_utilizador' ) );
add_action( 'bp_core_deleted_account', array( 'Sitio_DB', 'apagar_dados_utilizador' ) );

/* -------------------------------------------------------------------------
 * Arranque dos módulos.
 * ---------------------------------------------------------------------- */

Sitio_Sync::init();
Sitio_REST::init();
Sitio_Privacidade::init();
add_action( 'bp_loaded', array( 'Sitio_BuddyBoss', 'init' ) );
add_action( 'bp_loaded', array( 'Sitio_Notificacoes', 'init' ) );

if ( is_admin() ) {
	add_action( 'plugins_loaded', array( 'Sitio_Admin', 'init' ) );
}

add_action( 'admin_notices', function () {
	if ( function_exists( 'buddypress' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'O plugin «Sítio - Entreajuda Local» precisa do BuddyBoss Platform ativo para mostrar a aba «Sítio» nos perfis.', 'sitio-entreajuda' ) . '</p></div>';
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=sitio' ) ) . '">' . esc_html__( 'Painel', 'sitio-entreajuda' ) . '</a>' );
	return $links;
} );
