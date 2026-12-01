<?php
/**
 * Notificações: sino do BuddyBoss (novas publicações perto de ti e aviso de
 * arquivo), resumo semanal por e-mail com cancelamento num clique.
 *
 * @package SitioEntreajuda
 */

defined( 'ABSPATH' ) || exit;

class Sitio_Notificacoes {

	const COMPONENTE = 'sitio';

	public static function init() {
		add_action( 'bp_setup_globals', array( __CLASS__, 'registar_componente' ), 20 );
		add_filter( 'bp_notifications_get_registered_components', array( __CLASS__, 'componentes' ) );

		add_action( 'sitio_publicacao_criada', array( __CLASS__, 'agendar_aviso' ), 10, 1 );
		add_action( 'sitio_notificar_publicacao', array( __CLASS__, 'notificar_vizinhos' ), 10, 1 );
		add_action( 'sitio_publicacao_removida', array( __CLASS__, 'limpar' ), 10, 1 );
		add_action( 'sitio_publicacao_renovada', array( __CLASS__, 'limpar_aviso' ), 10, 1 );

		add_action( 'sitio_cron_diario', array( __CLASS__, 'avisar_expiracao' ), 5 );
		add_action( 'sitio_cron_semanal', array( __CLASS__, 'iniciar_resumo' ) );
		add_action( 'sitio_resumo_lote', array( __CLASS__, 'resumo_lote' ) );

		add_action( 'init', array( __CLASS__, 'cancelar_resumo_link' ) );
	}

	/* ---------------------------------------------------------------------
	 * Componente de notificações do BuddyBoss.
	 * ------------------------------------------------------------------ */

	public static function registar_componente() {
		if ( ! function_exists( 'buddypress' ) ) {
			return;
		}
		$bp = buddypress();
		if ( ! isset( $bp->{self::COMPONENTE} ) || ! is_object( $bp->{self::COMPONENTE} ) ) {
			$bp->{self::COMPONENTE} = new stdClass();
		}
		$bp->{self::COMPONENTE}->id                    = self::COMPONENTE;
		$bp->{self::COMPONENTE}->notification_callback = array( __CLASS__, 'formatar' );
	}

	public static function componentes( $lista ) {
		$lista   = (array) $lista;
		$lista[] = self::COMPONENTE;
		return array_values( array_unique( $lista ) );
	}

	/**
	 * Texto/ligação das notificações.
	 *
	 * @return string|array
	 */
	public static function formatar( $acao, $item_id, $secundario, $total, $formato = 'string', $id = 0, $ecra = 'web' ) {
		$p    = Sitio_DB::get_publicacao( (int) $item_id );
		$link = trailingslashit( bp_core_get_user_domain( bp_loggedin_user_id() ) . SITIO_SLUG ) . '#sitio-pub-' . (int) $item_id;

		if ( 'sitio_expira' === $acao ) {
			$texto = $p
				/* translators: %s: título */
				? sprintf( __( 'A tua publicação «%s» vai ser arquivada em breve. Toca para a manter ativa.', 'sitio-entreajuda' ), $p->titulo )
				: __( 'Uma publicação tua vai ser arquivada em breve.', 'sitio-entreajuda' );
		} elseif ( (int) $total > 1 ) {
			/* translators: %d: nº */
			$texto = sprintf( __( 'Há %d novas publicações perto de ti no Sítio', 'sitio-entreajuda' ), (int) $total );
			$link  = trailingslashit( bp_core_get_user_domain( bp_loggedin_user_id() ) . SITIO_SLUG );
		} else {
			$texto = $p
				/* translators: 1: tipo, 2: título */
				? sprintf( __( 'Perto de ti — %1$s: «%2$s»', 'sitio-entreajuda' ), Sitio_DB::TIPOS[ $p->tipo ] ?? '', $p->titulo )
				: __( 'Nova publicação perto de ti no Sítio', 'sitio-entreajuda' );
		}

		if ( 'string' === $formato ) {
			return '<a href="' . esc_url( $link ) . '">' . esc_html( $texto ) . '</a>';
		}
		return array(
			'text'  => $texto,
			'link'  => $link,
			'title' => __( 'Sítio', 'sitio-entreajuda' ),
		);
	}

	private static function ativo() {
		return function_exists( 'bp_is_active' ) && bp_is_active( 'notifications' ) && function_exists( 'bp_notifications_add_notification' );
	}

	/* ---------------------------------------------------------------------
	 * Novas publicações.
	 * ------------------------------------------------------------------ */

	/** Corre em segundo plano para não atrasar a publicação. */
	public static function agendar_aviso( $id ) {
		wp_schedule_single_event( time(), 'sitio_notificar_publicacao', array( (int) $id ) );
	}

	public static function notificar_vizinhos( $id ) {
		if ( ! self::ativo() ) {
			return;
		}
		$p = Sitio_DB::get_publicacao( (int) $id );
		if ( ! $p || 'ativo' !== $p->estado ) {
			return;
		}
		$tipos = (array) sitio_opcao( 'tipos_notificar' );
		if ( ! in_array( $p->tipo, $tipos, true ) ) {
			return;
		}

		// Vizinhos: membros dos CPs próximos do CP da publicação (relação simétrica aproximada).
		$viz     = Sitio_Geo::vizinhanca( (int) $p->cp_numerico );
		$membros = Sitio_DB::membros_em_cps( $viz['cps'], 300 );
		$autor   = (int) $p->user_id;

		foreach ( $membros as $m ) {
			$uid = (int) $m->user_id;
			if ( $uid === $autor || Sitio_Servico::bloqueado( $autor, $uid ) ) {
				continue;
			}
			bp_notifications_add_notification(
				array(
					'user_id'           => $uid,
					'item_id'           => (int) $p->id,
					'secondary_item_id' => $autor,
					'component_name'    => self::COMPONENTE,
					'component_action'  => 'sitio_nova',
					'date_notified'     => bp_core_current_time(),
					'is_new'            => 1,
					'allow_duplicate'   => false,
				)
			);
		}
	}

	/** Remove notificações de publicações que deixaram de estar visíveis. */
	public static function limpar( $id ) {
		if ( function_exists( 'bp_notifications_delete_all_notifications_by_type' ) ) {
			bp_notifications_delete_all_notifications_by_type( (int) $id, self::COMPONENTE );
		}
	}

	public static function limpar_aviso( $id ) {
		if ( function_exists( 'bp_notifications_delete_all_notifications_by_type' ) ) {
			bp_notifications_delete_all_notifications_by_type( (int) $id, self::COMPONENTE, 'sitio_expira' );
		}
	}

	/* ---------------------------------------------------------------------
	 * Aviso antes de arquivar.
	 * ------------------------------------------------------------------ */

	public static function avisar_expiracao() {
		$dias = (int) sitio_opcao( 'aviso_dias' );
		if ( $dias <= 0 ) {
			return;
		}
		foreach ( Sitio_DB::a_expirar( $dias ) as $p ) {
			if ( self::ativo() ) {
				bp_notifications_add_notification(
					array(
						'user_id'          => (int) $p->user_id,
						'item_id'          => (int) $p->id,
						'component_name'   => self::COMPONENTE,
						'component_action' => 'sitio_expira',
						'date_notified'    => bp_core_current_time(),
						'is_new'           => 1,
						'allow_duplicate'  => false,
					)
				);
			}
			Sitio_DB::marcar_aviso( (int) $p->id );
		}
	}

	/* ---------------------------------------------------------------------
	 * Resumo semanal por e-mail (por lotes de 50 membros).
	 * ------------------------------------------------------------------ */

	public static function iniciar_resumo() {
		if ( ! sitio_opcao( 'resumo_semanal' ) ) {
			return;
		}
		update_option( 'sitio_resumo_cursor', 0, false );
		wp_schedule_single_event( time() + 5, 'sitio_resumo_lote' );
	}

	public static function resumo_lote() {
		$cursor  = (int) get_option( 'sitio_resumo_cursor', 0 );
		$membros = Sitio_DB::membros_lote( $cursor, 50 );
		$desde   = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );

		foreach ( $membros as $m ) {
			$cursor = (int) $m->id;
			if ( ! $m->resumo ) {
				continue;
			}
			$user = get_userdata( (int) $m->user_id );
			if ( ! $user || ! is_email( $user->user_email ) ) {
				continue;
			}
			$viz   = Sitio_Geo::vizinhanca( (int) $m->cp_numerico );
			$novas = Sitio_DB::novas_desde( $viz['cps'], $desde, (int) $m->user_id, 5 );
			if ( ! $novas['total'] ) {
				continue;
			}
			self::enviar_resumo( $user, $m, $novas );
		}

		update_option( 'sitio_resumo_cursor', $cursor, false );
		if ( count( $membros ) === 50 ) {
			wp_schedule_single_event( time() + 30, 'sitio_resumo_lote' );
		}
	}

	public static function link_cancelar( $uid ) {
		return add_query_arg(
			array(
				'sitio_resumo' => 'off',
				'u'            => (int) $uid,
				'k'            => hash_hmac( 'sha256', 'sitio-resumo-' . (int) $uid, wp_salt( 'auth' ) ),
			),
			home_url( '/' )
		);
	}

	private static function enviar_resumo( $user, $m, $novas ) {
		$url    = trailingslashit( bp_core_get_user_domain( (int) $m->user_id ) . SITIO_SLUG );
		$cores  = array( 'dou' => '#14866D', 'preciso' => '#C4633F', 'procuro' => '#176FA3', 'troco' => '#6E4FBF' );
		$info   = Sitio_DB::get_cps_info( array_merge( array( (int) $m->cp_numerico ), wp_list_pluck( $novas['itens'], 'cp_numerico' ) ) );
		$titulo = sprintf(
			/* translators: %d: nº */
			_n( '%d novidade no teu Sítio esta semana', '%d novidades no teu Sítio esta semana', $novas['total'], 'sitio-entreajuda' ),
			$novas['total']
		);

		$itens = '';
		foreach ( $novas['itens'] as $p ) {
			$cor    = $cores[ $p->tipo ] ?? '#176FA3';
			$itens .= '<tr><td style="padding:12px 0;border-bottom:1px solid #DCE5EC">'
				. '<span style="display:inline-block;padding:2px 10px;border-radius:20px;background:' . $cor . ';color:#fff;font-size:12px;font-weight:600">' . esc_html( Sitio_DB::TIPOS[ $p->tipo ] ?? '' ) . '</span> '
				. '<span style="color:#5B6B78;font-size:13px">' . esc_html( Sitio_Geo::rotulo( (int) $m->cp_numerico, (int) $p->cp_numerico, $info ) ) . '</span>'
				. '<div style="font-size:16px;font-weight:600;color:#003952;margin-top:6px">' . esc_html( $p->titulo ) . '</div>'
				. '<div style="font-size:14px;color:#3D4B57">' . esc_html( $p->frase ) . '</div></td></tr>';
		}

		$html = '<!doctype html><html lang="pt"><body style="margin:0;background:#F7F9FB;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#fff;border:1px solid #DCE5EC;border-radius:15px">'
			. '<tr><td style="padding:24px;background:#003952;border-radius:15px 15px 0 0;color:#fff">'
			. '<div style="font-size:12px;letter-spacing:.06em;text-transform:uppercase;opacity:.85">' . esc_html__( 'O teu Sítio', 'sitio-entreajuda' ) . ' · ' . esc_html( $m->localidade ) . '</div>'
			. '<div style="font-size:22px;font-weight:600;margin-top:4px">' . esc_html( $titulo ) . '</div></td></tr>'
			. '<tr><td style="padding:8px 24px"><table role="presentation" width="100%">' . $itens . '</table></td></tr>'
			. '<tr><td style="padding:16px 24px 24px" align="center"><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:12px 24px;background:#D97757;color:#fff;border-radius:15px;text-decoration:none;font-weight:600">' . esc_html__( 'Abrir o meu Sítio', 'sitio-entreajuda' ) . '</a></td></tr>'
			. '</table>'
			. '<p style="font-size:12px;color:#5B6B78;margin:16px 0 0">' . esc_html__( 'Recebes este resumo porque aderiste ao Sítio no madeirense.eu.', 'sitio-entreajuda' ) . ' <a href="' . esc_url( self::link_cancelar( (int) $m->user_id ) ) . '" style="color:#176FA3">' . esc_html__( 'Deixar de receber', 'sitio-entreajuda' ) . '</a></p>'
			. '</td></tr></table></body></html>';

		wp_mail(
			$user->user_email,
			$titulo,
			$html,
			array(
				'Content-Type: text/html; charset=UTF-8',
				'List-Unsubscribe: <' . esc_url_raw( self::link_cancelar( (int) $m->user_id ) ) . '>',
			)
		);
	}

	/** Cancelamento do resumo num clique (ligação assinada no e-mail). */
	public static function cancelar_resumo_link() {
		// phpcs:disable WordPress.Security.NonceVerification -- autenticado por HMAC.
		if ( empty( $_GET['sitio_resumo'] ) || 'off' !== $_GET['sitio_resumo'] ) {
			return;
		}
		$uid = isset( $_GET['u'] ) ? absint( $_GET['u'] ) : 0;
		$k   = isset( $_GET['k'] ) ? sanitize_text_field( wp_unslash( $_GET['k'] ) ) : '';
		// phpcs:enable
		$ok = $uid && hash_equals( hash_hmac( 'sha256', 'sitio-resumo-' . $uid, wp_salt( 'auth' ) ), $k );
		$m  = $ok ? Sitio_DB::get_membro( $uid ) : null;
		if ( $m ) {
			Sitio_DB::set_prefs( $uid, (bool) $m->notificar, false );
		}
		wp_die(
			esc_html( $ok ? __( 'Pronto: deixas de receber o resumo semanal do Sítio. Podes voltar a ativá-lo em «Alterar Código Postal» no teu Sítio.', 'sitio-entreajuda' ) : __( 'Ligação inválida ou expirada.', 'sitio-entreajuda' ) ),
			esc_html__( 'Sítio — resumo semanal', 'sitio-entreajuda' ),
			array( 'response' => $ok ? 200 : 400, 'link_url' => home_url( '/' ), 'link_text' => 'madeirense.eu' )
		);
	}
}
