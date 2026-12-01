<?php
/**
 * RGPD: exportação e apagamento de dados pessoais (Ferramentas → Privacidade)
 * e sugestão de texto para a política de privacidade.
 *
 * @package SitioEntreajuda
 */

defined( 'ABSPATH' ) || exit;

class Sitio_Privacidade {

	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exportadores' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'apagadores' ) );
		add_action( 'admin_init', array( __CLASS__, 'politica' ) );
	}

	public static function exportadores( $lista ) {
		$lista['sitio-entreajuda'] = array(
			'exporter_friendly_name' => __( 'Sítio - Entreajuda Local', 'sitio-entreajuda' ),
			'callback'               => array( __CLASS__, 'exportar' ),
		);
		return $lista;
	}

	public static function apagadores( $lista ) {
		$lista['sitio-entreajuda'] = array(
			'eraser_friendly_name' => __( 'Sítio - Entreajuda Local', 'sitio-entreajuda' ),
			'callback'             => array( __CLASS__, 'apagar' ),
		);
		return $lista;
	}

	public static function exportar( $email, $pagina = 1 ) {
		global $wpdb;
		$user  = get_user_by( 'email', $email );
		$dados = array();
		if ( $user ) {
			$m = Sitio_DB::get_membro( $user->ID );
			if ( $m ) {
				$dados[] = array(
					'group_id'    => 'sitio-membro',
					'group_label' => __( 'Sítio: adesão', 'sitio-entreajuda' ),
					'item_id'     => 'sitio-membro-' . $user->ID,
					'data'        => array(
						array( 'name' => __( 'Nome no Sítio', 'sitio-entreajuda' ), 'value' => $m->nome_sitio ),
						array( 'name' => __( 'Código postal', 'sitio-entreajuda' ), 'value' => $m->codigo_postal ),
						array( 'name' => __( 'Zona', 'sitio-entreajuda' ), 'value' => $m->localidade ),
						array( 'name' => __( 'Avisos de novas publicações', 'sitio-entreajuda' ), 'value' => $m->notificar ? 'sim' : 'não' ),
						array( 'name' => __( 'Resumo semanal', 'sitio-entreajuda' ), 'value' => $m->resumo ? 'sim' : 'não' ),
						array( 'name' => __( 'Data de adesão (UTC)', 'sitio-entreajuda' ), 'value' => $m->data_adesao ),
					),
				);
			}
			$pubs = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Sitio_DB::t_publicacoes() . ' WHERE user_id = %d ORDER BY id', $user->ID ) );
			foreach ( (array) $pubs as $p ) {
				$item = array(
					array( 'name' => __( 'Tipo', 'sitio-entreajuda' ), 'value' => Sitio_DB::TIPOS[ $p->tipo ] ?? $p->tipo ),
					array( 'name' => __( 'Título', 'sitio-entreajuda' ), 'value' => $p->titulo ),
					array( 'name' => __( 'Descrição', 'sitio-entreajuda' ), 'value' => $p->frase ),
					array( 'name' => __( 'Estado', 'sitio-entreajuda' ), 'value' => $p->estado ),
					array( 'name' => __( 'Data (UTC)', 'sitio-entreajuda' ), 'value' => $p->data_criacao ),
				);
				if ( $p->foto_id && wp_get_attachment_url( (int) $p->foto_id ) ) {
					$item[] = array( 'name' => __( 'Fotografia', 'sitio-entreajuda' ), 'value' => wp_get_attachment_url( (int) $p->foto_id ) );
				}
				$dados[] = array(
					'group_id'    => 'sitio-publicacoes',
					'group_label' => __( 'Sítio: publicações', 'sitio-entreajuda' ),
					'item_id'     => 'sitio-pub-' . $p->id,
					'data'        => $item,
				);
			}
			$dens = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Sitio_DB::t_denuncias() . ' WHERE user_id = %d', $user->ID ) );
			foreach ( (array) $dens as $d ) {
				$dados[] = array(
					'group_id'    => 'sitio-denuncias',
					'group_label' => __( 'Sítio: denúncias feitas', 'sitio-entreajuda' ),
					'item_id'     => 'sitio-den-' . $d->id,
					'data'        => array(
						array( 'name' => __( 'Publicação', 'sitio-entreajuda' ), 'value' => '#' . $d->publicacao_id ),
						array( 'name' => __( 'Motivo', 'sitio-entreajuda' ), 'value' => Sitio_DB::MOTIVOS[ $d->motivo ] ?? $d->motivo ),
						array( 'name' => __( 'Data (UTC)', 'sitio-entreajuda' ), 'value' => $d->data ),
					),
				);
			}
		}
		return array( 'data' => $dados, 'done' => true );
	}

	public static function apagar( $email, $pagina = 1 ) {
		$user = get_user_by( 'email', $email );
		$tem  = $user && ( Sitio_DB::get_membro( $user->ID ) || Sitio_DB::contar_recentes( $user->ID, 100 * YEAR_IN_SECONDS ) );
		if ( $user ) {
			Sitio_DB::apagar_dados_utilizador( $user->ID );
		}
		return array(
			'items_removed'  => (bool) $tem,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	public static function politica() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Sítio - Entreajuda Local', 'sitio-entreajuda' ),
			wp_kses_post(
				'<p>' . __( 'Quando aderes ao Sítio guardamos o nome de exibição que escolhes, o teu código postal e as tuas preferências de avisos. O código postal serve apenas para calcular as zonas próximas: nunca é mostrado a outros membros, que veem apenas indicações aproximadas como «Na tua freguesia» ou «A menos de 2 km».', 'sitio-entreajuda' ) . '</p>'
				. '<p>' . __( 'As publicações (texto e fotografia opcional) ficam visíveis para os membros das zonas próximas até as arquivares ou até serem arquivadas automaticamente. As fotografias são guardadas sem metadados (incluindo localização GPS).', 'sitio-entreajuda' ) . '</p>'
				. '<p>' . __( 'As coordenadas aproximadas dos códigos postais são obtidas de dados abertos (CTT, INE e DGT, via geoapi.pt). Podes exportar ou apagar os teus dados do Sítio a qualquer momento através do pedido de dados pessoais do site, ou saindo do Sítio.', 'sitio-entreajuda' ) . '</p>'
			)
		);
	}
}
