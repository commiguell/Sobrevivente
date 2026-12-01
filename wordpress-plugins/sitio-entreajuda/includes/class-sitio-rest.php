<?php
/**
 * API REST (namespace sitio/v1). Usada pela interface web (cookie + nonce
 * wp_rest) e disponível para apps (ex.: BuddyBoss App, com autenticação
 * da própria app). Todas as rotas exigem sessão iniciada.
 *
 * Respostas de publicações trazem os dados (JSON) e, por conveniência da
 * interface web, o HTML do cartão em "html".
 *
 * @package SitioEntreajuda
 */

defined( 'ABSPATH' ) || exit;

class Sitio_REST {

	const NS = 'sitio/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'rotas' ) );
	}

	public static function autenticado() {
		return is_user_logged_in()
			? true
			: new WP_Error( 'rest_forbidden', __( 'Inicia sessão para continuar.', 'sitio-entreajuda' ), array( 'status' => 401 ) );
	}

	public static function rotas() {
		$auth = array( __CLASS__, 'autenticado' );
		$id   = array( 'id' => array( 'validate_callback' => function ( $v ) { return is_numeric( $v ); } ) );

		register_rest_route( self::NS, '/eu', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'eu' ), 'permission_callback' => $auth ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'aderir' ), 'permission_callback' => $auth ),
			array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'sair' ), 'permission_callback' => $auth ),
		) );
		register_rest_route( self::NS, '/feed', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'feed' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( self::NS, '/publicacoes', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'publicar' ),
			'permission_callback' => $auth,
		) );
		register_rest_route( self::NS, '/publicacoes/(?P<id>\d+)', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'editar' ),
			'permission_callback' => $auth,
			'args'                => $id,
		) );
		foreach ( array( 'estado', 'renovar', 'denuncia', 'mensagem' ) as $acao ) {
			register_rest_route( self::NS, '/publicacoes/(?P<id>\d+)/' . $acao, array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, $acao ),
				'permission_callback' => $auth,
				'args'                => $id,
			) );
		}
	}

	/* ---------------------------------------------------------------------
	 * Serialização.
	 * ------------------------------------------------------------------ */

	private static function membro_json( $m ) {
		if ( ! $m ) {
			return null;
		}
		return array(
			'nome'          => $m->nome_sitio,
			'codigo_postal' => $m->codigo_postal,
			'zona'          => $m->localidade,
			'notificar'     => (bool) $m->notificar,
			'resumo'        => (bool) $m->resumo,
		);
	}

	/** Publicação em JSON (sem dados de localização exata). */
	public static function pub_json( $p, $ctx ) {
		$uid   = get_current_user_id();
		$autor = (int) $p->user_id;
		$foto  = $p->foto_id ? wp_get_attachment_image_src( (int) $p->foto_id, 'medium_large' ) : false;
		return array(
			'id'            => (int) $p->id,
			'tipo'          => $p->tipo,
			'titulo'        => $p->titulo,
			'frase'         => $p->frase,
			'estado'        => $p->estado,
			'foto'          => $foto ? $foto[0] : null,
			'autor'         => array(
				'id'     => $autor,
				'nome'   => $p->nome_sitio,
				'avatar' => bp_core_fetch_avatar( array( 'item_id' => $autor, 'object' => 'user', 'type' => 'thumb', 'html' => false ) ),
				'perfil' => bp_core_get_user_domain( $autor ),
			),
			'proximidade'   => Sitio_Geo::rotulo( (int) $ctx['membro']->cp_numerico, (int) $p->cp_numerico, $ctx['info'] ),
			'data'          => gmdate( 'c', (int) strtotime( $p->data_criacao . ' UTC' ) ),
			'relativo'      => bp_core_time_since( $p->data_criacao ),
			'meu'           => $autor === $uid,
			'pode_mensagem' => $autor !== $uid && ! Sitio_Servico::bloqueado( $autor, $uid ) && Sitio_Servico::pode_mensagem( $uid, $autor ),
			'expira'        => Sitio_DB::expira_em( $p ) ? gmdate( 'c', Sitio_DB::expira_em( $p ) ) : null,
		);
	}

	private static function resposta_pub( $p ) {
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$ctx = Sitio_BuddyBoss::contexto( Sitio_DB::get_membro( get_current_user_id() ), array( $p ) );
		if ( ! $ctx['membro'] ) {
			return new WP_Error( 'sitio_nao_membro', __( 'Ainda não aderiste ao teu Sítio.', 'sitio-entreajuda' ), array( 'status' => 403 ) );
		}
		return rest_ensure_response(
			array(
				'publicacao' => self::pub_json( $p, $ctx ),
				'visivel'    => in_array( $p->estado, Sitio_DB::VISIVEIS, true ),
				'html'       => Sitio_BuddyBoss::html( function () use ( $p, $ctx ) {
					Sitio_BuddyBoss::render_cartao( $p, $ctx );
				} ),
			)
		);
	}

	private static function ficheiro_foto( WP_REST_Request $r ) {
		$f = $r->get_file_params();
		return ! empty( $f['foto']['tmp_name'] );
	}

	/* ---------------------------------------------------------------------
	 * Rotas.
	 * ------------------------------------------------------------------ */

	public static function eu() {
		$m = Sitio_DB::get_membro( get_current_user_id() );
		$v = $m ? Sitio_Geo::vizinhanca( (int) $m->cp_numerico ) : null;
		return rest_ensure_response(
			array(
				'membro' => self::membro_json( $m ),
				'zonas'  => $v ? max( 0, count( $v['cps'] ) - 1 ) : 0,
				'raio'   => $v ? $v['raio'] : 0,
			)
		);
	}

	public static function aderir( WP_REST_Request $r ) {
		$uid = get_current_user_id();
		$m   = Sitio_Servico::aderir(
			$uid,
			$r->get_param( 'nome' ),
			$r->get_param( 'cp' ),
			rest_sanitize_boolean( $r->get_param( 'notificar' ) ?? true ),
			rest_sanitize_boolean( $r->get_param( 'resumo' ) ?? true )
		);
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		return rest_ensure_response(
			array(
				'membro' => self::membro_json( $m ),
				'novo'   => empty( $m->era_membro ),
				'html'   => Sitio_BuddyBoss::html( function () use ( $m ) {
					Sitio_BuddyBoss::render_painel( $m );
				} ),
			)
		);
	}

	public static function sair() {
		Sitio_DB::sair( get_current_user_id() );
		return rest_ensure_response(
			array(
				'ok'   => true,
				'html' => Sitio_BuddyBoss::html( array( 'Sitio_BuddyBoss', 'render_boas_vindas' ) ),
			)
		);
	}

	public static function feed( WP_REST_Request $r ) {
		$uid    = get_current_user_id();
		$offset = absint( $r->get_param( 'offset' ) );
		$f      = Sitio_Servico::feed( $uid, sanitize_key( (string) $r->get_param( 'tipo' ) ), $offset );
		if ( is_wp_error( $f ) ) {
			return $f;
		}
		$ctx   = Sitio_BuddyBoss::contexto( $f['membro'], $f['itens'] );
		$itens = array();
		foreach ( $f['itens'] as $p ) {
			if ( ! Sitio_Servico::bloqueado( (int) $p->user_id, $uid ) ) {
				$itens[] = self::pub_json( $p, $ctx );
			}
		}
		$out = array(
			'itens'  => $itens,
			'mais'   => $f['mais'],
			'offset' => $f['offset'],
			'raio'   => $f['viz']['raio'],
		);
		if ( 'html' === $r->get_param( 'formato' ) ) {
			$out['html'] = Sitio_BuddyBoss::html( function () use ( $f, $ctx, $offset ) {
				Sitio_BuddyBoss::render_lista( $f['itens'], $ctx, 0 === $offset );
			} );
		}
		return rest_ensure_response( $out );
	}

	public static function publicar( WP_REST_Request $r ) {
		return self::resposta_pub(
			Sitio_Servico::publicar(
				get_current_user_id(),
				array(
					'tipo'   => $r->get_param( 'tipo' ),
					'titulo' => $r->get_param( 'titulo' ),
					'frase'  => $r->get_param( 'frase' ),
				),
				self::ficheiro_foto( $r )
			)
		);
	}

	public static function editar( WP_REST_Request $r ) {
		return self::resposta_pub(
			Sitio_Servico::editar(
				get_current_user_id(),
				(int) $r['id'],
				array(
					'tipo'   => $r->get_param( 'tipo' ),
					'titulo' => $r->get_param( 'titulo' ),
					'frase'  => $r->get_param( 'frase' ),
				),
				self::ficheiro_foto( $r ),
				rest_sanitize_boolean( $r->get_param( 'remover_foto' ) )
			)
		);
	}

	public static function estado( WP_REST_Request $r ) {
		return self::resposta_pub( Sitio_Servico::mudar_estado( get_current_user_id(), (int) $r['id'], sanitize_key( (string) $r->get_param( 'estado' ) ) ) );
	}

	public static function renovar( WP_REST_Request $r ) {
		return self::resposta_pub( Sitio_Servico::renovar( get_current_user_id(), (int) $r['id'] ) );
	}

	public static function denuncia( WP_REST_Request $r ) {
		$n = Sitio_Servico::denunciar( get_current_user_id(), (int) $r['id'], $r->get_param( 'motivo' ) );
		return is_wp_error( $n ) ? $n : rest_ensure_response( array( 'ok' => true ) );
	}

	public static function mensagem( WP_REST_Request $r ) {
		$res = Sitio_Servico::mensagem( get_current_user_id(), (int) $r['id'], $r->get_param( 'texto' ) );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}
}
