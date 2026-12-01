<?php
/**
 * Integração com o BuddyBoss: aba «Sítio» no perfil, vistas e assets.
 * A lógica está em Sitio_Servico e os pedidos chegam pela API REST.
 *
 * @package SitioEntreajuda
 */

defined( 'ABSPATH' ) || exit;

class Sitio_BuddyBoss {

	public static function init() {
		add_action( 'bp_setup_nav', array( __CLASS__, 'registar_nav' ), 100 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 999 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/* ---------------------------------------------------------------------
	 * Navegação.
	 * ------------------------------------------------------------------ */

	/** URL da aba «Sítio» do utilizador autenticado. */
	public static function url() {
		return trailingslashit( bp_core_get_user_domain( get_current_user_id() ) . SITIO_SLUG );
	}

	public static function registar_nav() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		bp_core_new_nav_item(
			array(
				'name'                    => __( 'Sítio', 'sitio-entreajuda' ),
				'slug'                    => SITIO_SLUG,
				'position'                => 35,
				'screen_function'         => array( __CLASS__, 'ecra' ),
				'default_subnav_slug'     => SITIO_SLUG,
				'item_css_id'             => 'sitio',
				'show_for_displayed_user' => false,
			)
		);
	}

	public static function admin_bar( $wp_admin_bar ) {
		if ( ! is_user_logged_in() || ! $wp_admin_bar->get_node( 'my-account-buddypress' ) ) {
			return;
		}
		$wp_admin_bar->add_node(
			array(
				'parent' => 'my-account-buddypress',
				'id'     => 'my-account-sitio',
				'title'  => __( 'Sítio', 'sitio-entreajuda' ),
				'href'   => self::url(),
			)
		);
	}

	public static function ecra() {
		if ( ! bp_is_my_profile() ) {
			bp_core_redirect( self::url() );
		}

		// Ao abrir o Sítio, os avisos de novas publicações ficam lidos.
		if ( function_exists( 'bp_notifications_mark_notifications_by_type' ) ) {
			bp_notifications_mark_notifications_by_type( get_current_user_id(), 'sitio', 'sitio_nova' );
		}

		add_action( 'bp_template_content', array( __CLASS__, 'render' ) );
		bp_core_load_template( apply_filters( 'bp_core_template_plugin', 'members/single/plugins' ) );
	}

	private static function e_pagina_sitio() {
		return function_exists( 'bp_is_user' ) && bp_is_user() && bp_is_current_component( SITIO_SLUG ) && bp_is_my_profile();
	}

	public static function assets() {
		if ( ! self::e_pagina_sitio() ) {
			return;
		}

		$css = SITIO_DIR . 'assets/css/sitio.css';
		$js  = SITIO_DIR . 'assets/js/sitio.js';

		wp_enqueue_style( 'sitio-entreajuda', SITIO_URL . 'assets/css/sitio.css', array(), SITIO_VERSION . '.' . filemtime( $css ) );
		wp_enqueue_script( 'sitio-entreajuda', SITIO_URL . 'assets/js/sitio.js', array(), SITIO_VERSION . '.' . filemtime( $js ), true );

		wp_localize_script(
			'sitio-entreajuda',
			'SitioCfg',
			array(
				'api'       => esc_url_raw( rest_url( Sitio_REST::NS . '/' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'fotoMaxMb' => (int) sitio_opcao( 'foto_max_mb' ),
				'exemplos'  => self::exemplos(),
				'partilha'  => array(
					'url'   => home_url( '/' ),
					'texto' => __( 'Junta-te ao Sítio no madeirense.eu: entreajuda entre vizinhos — dou, preciso, procuro e troco.', 'sitio-entreajuda' ),
				),
				'txt'       => array(
					'erro'         => __( 'Algo correu mal. Tenta de novo.', 'sitio-entreajuda' ),
					'cpInvalido'   => __( 'Indica um código postal da Madeira (9000-000 a 9499-999).', 'sitio-entreajuda' ),
					'aderiu'       => __( 'Bem-vindo(a) ao teu Sítio!', 'sitio-entreajuda' ),
					'guardado'     => __( 'Alterações guardadas.', 'sitio-entreajuda' ),
					'publicado'    => __( 'Publicado no teu Sítio.', 'sitio-entreajuda' ),
					'editado'      => __( 'Publicação atualizada.', 'sitio-entreajuda' ),
					'concluido'    => __( 'Publicação arquivada.', 'sitio-entreajuda' ),
					'reservado'    => __( 'Marcada como reservada.', 'sitio-entreajuda' ),
					'ativo'        => __( 'Marcada como disponível.', 'sitio-entreajuda' ),
					'renovado'     => __( 'Publicação mantida ativa.', 'sitio-entreajuda' ),
					'oculto'       => __( 'Publicação ocultada (moderação).', 'sitio-entreajuda' ),
					'denunciado'   => __( 'Obrigado. A equipa vai rever esta publicação.', 'sitio-entreajuda' ),
					'enviada'      => __( 'Mensagem enviada.', 'sitio-entreajuda' ),
					'verConversa'  => __( 'Ver conversa', 'sitio-entreajuda' ),
					'copiado'      => __( 'Ligação copiada. Partilha com os teus vizinhos!', 'sitio-entreajuda' ),
					'confConcluir' => __( 'Marcar como concluída? Deixa de aparecer no feed.', 'sitio-entreajuda' ),
					'confSair'     => __( 'Sair do Sítio? As tuas publicações serão arquivadas.', 'sitio-entreajuda' ),
					'confOcultar'  => __( 'Ocultar esta publicação de todos os membros?', 'sitio-entreajuda' ),
					'saiu'         => __( 'Saíste do Sítio.', 'sitio-entreajuda' ),
					'fotoGrande'   => __( 'A fotografia é demasiado grande.', 'sitio-entreajuda' ),
					'fotoInvalida' => __( 'Escolhe uma fotografia JPG, PNG ou WebP.', 'sitio-entreajuda' ),
					'fotoAdd'      => __( 'Adicionar fotografia (opcional)', 'sitio-entreajuda' ),
					'fotoTrocar'   => __( 'Trocar fotografia', 'sitio-entreajuda' ),
				),
			)
		);
	}

	private static function exemplos() {
		return array(
			'dou'     => __( 'Ex.: Dou caixa de anonas do quintal', 'sitio-entreajuda' ),
			'preciso' => __( 'Ex.: Preciso de boleia para o Funchal na terça', 'sitio-entreajuda' ),
			'procuro' => __( 'Ex.: Procuro canalizador de confiança', 'sitio-entreajuda' ),
			'troco'   => __( 'Ex.: Empresto escadote em troca de berbequim', 'sitio-entreajuda' ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Utilitários de vista.
	 * ------------------------------------------------------------------ */

	public static function html( $callback ) {
		ob_start();
		call_user_func( $callback );
		return ob_get_clean();
	}

	/**
	 * Contexto de renderização: membro e informação dos CPs envolvidos
	 * (freguesias/coordenadas), obtida numa só query.
	 */
	public static function contexto( $membro, array $pubs ) {
		$cps = array();
		if ( $membro ) {
			$cps[] = (int) $membro->cp_numerico;
		}
		foreach ( $pubs as $p ) {
			$cps[] = (int) $p->cp_numerico;
		}
		return array(
			'membro' => $membro,
			'info'   => Sitio_DB::get_cps_info( $cps ),
		);
	}

	/** Ícones SVG inline (sem dependências). */
	public static function icone( $nome ) {
		$p = array(
			'casa'      => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
			'pin'       => '<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
			'escudo'    => '<path d="M12 3 4 6v6c0 4.4 3.4 8.3 8 9 4.6-.7 8-4.6 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
			'msg'       => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
			'check'     => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
			'mais'      => '<path d="M12 5v14M5 12h14"/>',
			'dou'       => '<path d="M20 12v8H4v-8M2 7h20v5H2zM12 21V7M12 7H8a2.5 2.5 0 1 1 0-5c3 0 4 5 4 5zm0 0h4a2.5 2.5 0 1 0 0-5c-3 0-4 5-4 5z"/>',
			'preciso'   => '<path d="M12 21s-8-4.7-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 6.3-8 11-8 11z"/>',
			'procuro'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
			'troco'     => '<path d="M7 7h13l-3-3M17 17H4l3 3"/>',
			'foto'      => '<rect x="3" y="6" width="18" height="14" rx="2"/><circle cx="12" cy="13" r="3.5"/><path d="M8.5 6 10 4h4l1.5 2"/>',
			'editar'    => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
			'reservar'  => '<path d="M7 3h10v18l-5-4-5 4z"/>',
			'relogio'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'bandeira'  => '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>',
			'pontos'    => '<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>',
			'partilhar' => '<circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="m8.2 10.8 7.6-4.4M8.2 13.2l7.6 4.4"/>',
			'olho'      => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><path d="m3 3 18 18"/>',
		);
		if ( ! isset( $p[ $nome ] ) ) {
			return '';
		}
		return '<svg class="sitio-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p[ $nome ] . '</svg>';
	}

	private static function i( $nome ) {
		echo self::icone( $nome ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG estático.
	}

	/* ---------------------------------------------------------------------
	 * Vistas.
	 * ------------------------------------------------------------------ */

	public static function render() {
		$uid    = get_current_user_id();
		$membro = Sitio_DB::get_membro( $uid );
		$classe = 'sitio' . ( 'sistema' === sitio_opcao( 'modo_escuro' ) ? ' sitio--auto-escuro' : '' );
		?>
		<div id="sitio-app" class="<?php echo esc_attr( $classe ); ?>">
			<div id="sitio-conteudo">
				<?php
				if ( $membro ) {
					self::render_painel( $membro );
				} else {
					self::render_boas_vindas();
				}
				?>
			</div>
			<?php
			self::render_dialogo_adesao( $uid, $membro );
			self::render_dialogo_mensagem();
			self::render_dialogo_editar();
			self::render_dialogo_denuncia();
			self::render_dialogo_confirmar();
			?>
			<div class="sitio-toast" role="status" aria-live="polite" hidden></div>
		</div>
		<?php
	}

	public static function render_boas_vindas() {
		?>
		<section class="sitio-boasvindas" aria-labelledby="sitio-bv-titulo">
			<div class="sitio-hero">
				<span class="sitio-hero__icone"><?php self::i( 'casa' ); ?></span>
				<p class="sitio-hero__pre"><?php esc_html_e( 'Entreajuda local', 'sitio-entreajuda' ); ?></p>
				<h2 id="sitio-bv-titulo"><?php esc_html_e( 'O teu Sítio', 'sitio-entreajuda' ); ?></h2>
				<p class="sitio-hero__lead"><?php esc_html_e( 'Entreajuda e partilha na tua zona, sem expor a tua morada exata nem telefone.', 'sitio-entreajuda' ); ?></p>
			</div>

			<ul class="sitio-pilares">
				<?php
				$pilares = array(
					'dou'     => __( 'Dá o que já não usas, da fruta do quintal aos livros.', 'sitio-entreajuda' ),
					'preciso' => __( 'Pede uma mão: boleias, recados, uma ajuda rápida.', 'sitio-entreajuda' ),
					'procuro' => __( 'Pede recomendações aos vizinhos ou procura um objeto.', 'sitio-entreajuda' ),
					'troco'   => __( 'Empresta e troca em vez de comprar.', 'sitio-entreajuda' ),
				);
				foreach ( $pilares as $tipo => $txt ) :
					?>
					<li class="sitio-pilar sitio-tipo--<?php echo esc_attr( $tipo ); ?>">
						<span class="sitio-pilar__icone"><?php self::i( $tipo ); ?></span>
						<span><strong><?php echo esc_html( Sitio_DB::TIPOS[ $tipo ] ); ?></strong> <?php echo esc_html( $txt ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>

			<p class="sitio-privacidade">
				<?php self::i( 'escudo' ); ?>
				<span><?php esc_html_e( 'A tua rua exata nunca é revelada. Apenas usamos os primeiros dígitos para ligar-te às zonas mais próximas.', 'sitio-entreajuda' ); ?></span>
			</p>

			<div class="sitio-cta">
				<button type="button" class="sitio-btn sitio-btn--primario sitio-btn--grande" data-sitio-abrir="aderir">
					<?php self::i( 'pin' ); ?>
					<?php esc_html_e( 'Aderir ao meu Sítio', 'sitio-entreajuda' ); ?>
				</button>
			</div>
		</section>
		<?php
	}

	public static function render_painel( $membro ) {
		$uid   = get_current_user_id();
		$viz   = Sitio_Geo::vizinhanca( (int) $membro->cp_numerico );
		$pubs  = Sitio_DB::get_feed( $viz['cps'], '', Sitio_Servico::POR_PAGINA + 1, 0, $uid );
		$mais  = count( $pubs ) > Sitio_Servico::POR_PAGINA;
		$pubs  = array_slice( $pubs, 0, Sitio_Servico::POR_PAGINA );
		$zonas = max( 0, count( $viz['cps'] ) - 1 );
		$ctx   = self::contexto( $membro, $pubs );
		?>
		<section class="sitio-painel">
			<header class="sitio-cabecalho">
				<span class="sitio-cabecalho__icone"><?php self::i( 'pin' ); ?></span>
				<div class="sitio-cabecalho__txt">
					<p class="sitio-cabecalho__pre"><?php esc_html_e( 'O teu Sítio', 'sitio-entreajuda' ); ?></p>
					<h2 class="sitio-cabecalho__titulo"><?php echo esc_html( $membro->localidade ? $membro->localidade : Sitio_DB::nome_localidade( $membro->codigo_postal ) ); ?></h2>
					<p class="sitio-cabecalho__meta">
						<?php
						$meta = sprintf(
							/* translators: 1: nome no Sítio, 2: nº de zonas próximas */
							_n( '%1$s · ligado(a) a %2$d zona próxima', '%1$s · ligado(a) a %2$d zonas próximas', $zonas, 'sitio-entreajuda' ),
							$membro->nome_sitio,
							$zonas
						);
						if ( 'geo' === $viz['metodo'] && $viz['raio'] > 0 ) {
							/* translators: %s: km */
							$meta .= ' · ' . sprintf( __( 'raio de ~%s km', 'sitio-entreajuda' ), number_format_i18n( max( 0.5, $viz['raio'] ), 1 ) );
						}
						echo esc_html( $meta );
						?>
					</p>
				</div>
				<button type="button" class="sitio-link" data-sitio-abrir="alterar"><?php esc_html_e( 'Alterar Código Postal', 'sitio-entreajuda' ); ?></button>
			</header>

			<?php self::render_compositor(); ?>

			<div class="sitio-filtros" role="toolbar" aria-label="<?php esc_attr_e( 'Filtrar publicações', 'sitio-entreajuda' ); ?>">
				<button type="button" class="sitio-filtro is-ativo" data-sitio-filtro="" aria-pressed="true"><?php esc_html_e( 'Tudo', 'sitio-entreajuda' ); ?></button>
				<?php foreach ( Sitio_DB::TIPOS as $tipo => $rotulo ) : ?>
					<button type="button" class="sitio-filtro sitio-tipo--<?php echo esc_attr( $tipo ); ?>" data-sitio-filtro="<?php echo esc_attr( $tipo ); ?>" aria-pressed="false"><?php echo esc_html( $rotulo ); ?></button>
				<?php endforeach; ?>
			</div>

			<ul id="sitio-feed" class="sitio-feed" aria-label="<?php esc_attr_e( 'Publicações perto de ti', 'sitio-entreajuda' ); ?>">
				<?php self::render_lista( $pubs, $ctx ); ?>
			</ul>

			<div class="sitio-mais">
				<button type="button" class="sitio-btn sitio-btn--secundario" data-sitio-mais data-offset="<?php echo esc_attr( Sitio_Servico::POR_PAGINA ); ?>" <?php echo $mais ? '' : 'hidden'; ?>>
					<?php esc_html_e( 'Ver mais', 'sitio-entreajuda' ); ?>
				</button>
			</div>
		</section>
		<?php
	}

	/** Campos comuns a publicar/editar. */
	private static function campos_publicacao( $prefixo, $legenda ) {
		$ex = self::exemplos();
		?>
		<fieldset class="sitio-tipos">
			<legend><?php echo esc_html( $legenda ); ?></legend>
			<?php
			$primeiro = true;
			foreach ( Sitio_DB::TIPOS as $tipo => $rotulo ) :
				?>
				<label class="sitio-tipo sitio-tipo--<?php echo esc_attr( $tipo ); ?>">
					<input type="radio" name="tipo" value="<?php echo esc_attr( $tipo ); ?>" <?php checked( $primeiro ); ?>>
					<span><?php self::i( $tipo ); ?><?php echo esc_html( $rotulo ); ?></span>
				</label>
				<?php
				$primeiro = false;
			endforeach;
			?>
		</fieldset>

		<div class="sitio-campo">
			<label for="<?php echo esc_attr( $prefixo ); ?>-titulo"><?php esc_html_e( 'Título', 'sitio-entreajuda' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $prefixo ); ?>-titulo" name="titulo" maxlength="<?php echo esc_attr( Sitio_DB::MAX_TITULO ); ?>" required placeholder="<?php echo esc_attr( $ex['dou'] ); ?>" autocomplete="off">
			<span class="sitio-contador" data-sitio-contador="<?php echo esc_attr( $prefixo ); ?>-titulo">0/<?php echo esc_html( Sitio_DB::MAX_TITULO ); ?></span>
		</div>

		<div class="sitio-campo">
			<label for="<?php echo esc_attr( $prefixo ); ?>-frase"><?php esc_html_e( 'Descrição curta', 'sitio-entreajuda' ); ?></label>
			<textarea id="<?php echo esc_attr( $prefixo ); ?>-frase" name="frase" rows="3" maxlength="<?php echo esc_attr( Sitio_DB::MAX_FRASE ); ?>" required placeholder="<?php esc_attr_e( 'Uma ou duas frases objetivas: o quê, quando, como combinar.', 'sitio-entreajuda' ); ?>"></textarea>
			<span class="sitio-contador" data-sitio-contador="<?php echo esc_attr( $prefixo ); ?>-frase">0/<?php echo esc_html( Sitio_DB::MAX_FRASE ); ?></span>
		</div>

		<?php if ( sitio_opcao( 'fotos' ) ) : ?>
			<div class="sitio-fotocampo" data-sitio-fotocampo>
				<input type="file" id="<?php echo esc_attr( $prefixo ); ?>-foto" class="sitio-ficheiro" accept="image/jpeg,image/png,image/webp" data-sitio-foto>
				<label for="<?php echo esc_attr( $prefixo ); ?>-foto" class="sitio-btn sitio-btn--secundario sitio-btn--peq">
					<?php self::i( 'foto' ); ?><span data-sitio-foto-rotulo><?php esc_html_e( 'Adicionar fotografia (opcional)', 'sitio-entreajuda' ); ?></span>
				</label>
				<div class="sitio-fotocampo__previa" hidden>
					<img src="" alt="<?php esc_attr_e( 'Pré-visualização da fotografia', 'sitio-entreajuda' ); ?>">
					<button type="button" class="sitio-fechar sitio-fechar--peq" data-sitio-foto-remover aria-label="<?php esc_attr_e( 'Remover fotografia', 'sitio-entreajuda' ); ?>">&times;</button>
				</div>
				<p class="sitio-ajuda"><?php esc_html_e( 'A localização e outros dados escondidos na fotografia são removidos automaticamente.', 'sitio-entreajuda' ); ?></p>
			</div>
		<?php endif; ?>

		<p class="sitio-erro" role="alert" hidden></p>
		<?php
	}

	private static function render_compositor() {
		?>
		<form class="sitio-compositor" id="sitio-form-publicar" novalidate>
			<?php self::campos_publicacao( 'sitio', __( 'O que queres partilhar?', 'sitio-entreajuda' ) ); ?>
			<div class="sitio-compositor__acoes">
				<button type="submit" class="sitio-btn sitio-btn--primario">
					<?php self::i( 'mais' ); ?>
					<?php esc_html_e( 'Publicar', 'sitio-entreajuda' ); ?>
				</button>
			</div>
		</form>
		<?php
	}

	/**
	 * Lista de cartões (ou estado vazio).
	 *
	 * @param object[] $pubs  Publicações.
	 * @param array    $ctx   Contexto (self::contexto).
	 * @param bool     $vazio Mostrar estado vazio se não houver cartões.
	 */
	public static function render_lista( array $pubs, $ctx, $vazio = true ) {
		$uid       = get_current_user_id();
		$mostrados = 0;

		foreach ( $pubs as $p ) {
			if ( Sitio_Servico::bloqueado( (int) $p->user_id, $uid ) ) {
				continue;
			}
			self::render_cartao( $p, $ctx );
			++$mostrados;
		}

		if ( ! $mostrados && $vazio ) {
			?>
			<li class="sitio-vazio">
				<?php self::i( 'casa' ); ?>
				<p><strong><?php esc_html_e( 'Ainda está tudo calmo por aqui.', 'sitio-entreajuda' ); ?></strong></p>
				<p><?php esc_html_e( 'Sê a primeira pessoa a publicar na tua zona. Quantos mais vizinhos aderirem, mais útil fica o Sítio.', 'sitio-entreajuda' ); ?></p>
				<button type="button" class="sitio-btn sitio-btn--secundario sitio-btn--peq" data-sitio-convidar>
					<?php self::i( 'partilhar' ); ?><?php esc_html_e( 'Convidar vizinhos', 'sitio-entreajuda' ); ?>
				</button>
			</li>
			<?php
		}
	}

	public static function render_cartao( $p, $ctx ) {
		$uid      = get_current_user_id();
		$autor    = (int) $p->user_id;
		$meu      = $autor === $uid;
		$moderar  = Sitio_Servico::pode_moderar();
		$tipo     = isset( Sitio_DB::TIPOS[ $p->tipo ] ) ? $p->tipo : 'dou';
		$membro   = $ctx['membro'];
		$prox     = $membro ? Sitio_Geo::rotulo( (int) $membro->cp_numerico, (int) $p->cp_numerico, $ctx['info'] ) : '';
		/* translators: %d: km */
		$perto    = in_array( $prox, array( __( 'Na tua freguesia', 'sitio-entreajuda' ), __( 'Na tua zona', 'sitio-entreajuda' ), sprintf( __( 'A menos de %d km', 'sitio-entreajuda' ), 1 ) ), true );
		$quando   = gmdate( 'c', (int) strtotime( $p->data_criacao . ' UTC' ) );
		$reserv   = 'reservado' === $p->estado;
		$pode_msg = ! $meu && Sitio_Servico::pode_mensagem( $uid, $autor );
		$expira   = Sitio_DB::expira_em( $p );
		$a_expir  = $meu && $expira && ( $p->aviso_expiracao || $expira - time() < (int) sitio_opcao( 'aviso_dias' ) * DAY_IN_SECONDS );
		$foto     = $p->foto_id ? wp_get_attachment_image_src( (int) $p->foto_id, 'medium_large' ) : false;
		$foto_g   = $p->foto_id ? wp_get_attachment_image_src( (int) $p->foto_id, 'large' ) : false;
		$avatar   = bp_core_fetch_avatar(
			array(
				'item_id' => $autor,
				'object'  => 'user',
				'type'    => 'thumb',
				'width'   => 48,
				'height'  => 48,
				'class'   => 'sitio-avatar',
				'alt'     => '',
				'html'    => true,
			)
		);
		$dados    = $meu ? wp_json_encode(
			array(
				'id'     => (int) $p->id,
				'tipo'   => $tipo,
				'titulo' => $p->titulo,
				'frase'  => $p->frase,
				'foto'   => $foto ? $foto[0] : '',
			)
		) : '';
		?>
		<li class="sitio-cartao sitio-tipo--<?php echo esc_attr( $tipo ); ?><?php echo $reserv ? ' is-reservado' : ''; ?>" id="sitio-pub-<?php echo esc_attr( $p->id ); ?>" data-id="<?php echo esc_attr( $p->id ); ?>"<?php echo $dados ? ' data-sitio-dados="' . esc_attr( $dados ) . '"' : ''; ?>>
			<article>
				<header class="sitio-cartao__topo">
					<a class="sitio-cartao__avatar" href="<?php echo esc_url( bp_core_get_user_domain( $autor ) ); ?>" tabindex="-1" aria-hidden="true"><?php echo $avatar; // phpcs:ignore -- HTML do BuddyBoss. ?></a>
					<div class="sitio-cartao__autor">
						<a href="<?php echo esc_url( bp_core_get_user_domain( $autor ) ); ?>" class="sitio-cartao__nome"><?php echo esc_html( $p->nome_sitio ); ?></a>
						<span class="sitio-cartao__meta">
							<time datetime="<?php echo esc_attr( $quando ); ?>"><?php echo esc_html( bp_core_time_since( $p->data_criacao ) ); ?></time>
							<?php if ( $prox ) : ?>
								<span aria-hidden="true">·</span>
								<span class="sitio-prox<?php echo $perto ? ' sitio-prox--perto' : ''; ?>"><?php echo esc_html( $prox ); ?></span>
							<?php endif; ?>
						</span>
					</div>
					<span class="sitio-etiquetas">
						<?php if ( $reserv ) : ?>
							<span class="sitio-etiqueta sitio-etiqueta--reservado"><?php esc_html_e( 'Reservado', 'sitio-entreajuda' ); ?></span>
						<?php endif; ?>
						<span class="sitio-etiqueta sitio-tipo--<?php echo esc_attr( $tipo ); ?>"><?php self::i( $tipo ); ?><?php echo esc_html( Sitio_DB::TIPOS[ $tipo ] ); ?></span>
					</span>
				</header>

				<h3 class="sitio-cartao__titulo"><?php echo esc_html( $p->titulo ); ?></h3>
				<p class="sitio-cartao__frase"><?php echo nl2br( esc_html( $p->frase ) ); ?></p>

				<?php if ( $foto ) : ?>
					<figure class="sitio-cartao__foto">
						<a href="<?php echo esc_url( $foto_g ? $foto_g[0] : $foto[0] ); ?>" target="_blank" rel="noopener">
							<?php /* translators: %s: título */ ?>
							<img src="<?php echo esc_url( $foto[0] ); ?>" width="<?php echo esc_attr( $foto[1] ); ?>" height="<?php echo esc_attr( $foto[2] ); ?>" alt="<?php echo esc_attr( sprintf( __( 'Fotografia: %s', 'sitio-entreajuda' ), $p->titulo ) ); ?>" loading="lazy" decoding="async">
						</a>
					</figure>
				<?php endif; ?>

				<footer class="sitio-cartao__acoes">
					<?php if ( $meu ) : ?>
						<span class="sitio-cartao__teu<?php echo $a_expir ? ' is-aviso' : ''; ?>">
							<?php
							if ( $a_expir ) {
								self::i( 'relogio' );
								/* translators: %s: data */
								echo esc_html( sprintf( __( 'Arquiva a %s', 'sitio-entreajuda' ), wp_date( 'd/m', $expira ) ) );
							} else {
								esc_html_e( 'A tua publicação', 'sitio-entreajuda' );
							}
							?>
						</span>
						<?php if ( $a_expir ) : ?>
							<button type="button" class="sitio-btn sitio-btn--primario sitio-btn--peq" data-sitio-acao="renovar" data-id="<?php echo esc_attr( $p->id ); ?>"><?php self::i( 'relogio' ); ?><?php esc_html_e( 'Manter ativa', 'sitio-entreajuda' ); ?></button>
						<?php endif; ?>
						<button type="button" class="sitio-btn sitio-btn--secundario sitio-btn--peq" data-sitio-editar="<?php echo esc_attr( $p->id ); ?>"><?php self::i( 'editar' ); ?><?php esc_html_e( 'Editar', 'sitio-entreajuda' ); ?></button>
						<button type="button" class="sitio-btn sitio-btn--secundario sitio-btn--peq" data-sitio-acao="estado" data-estado="<?php echo $reserv ? 'ativo' : 'reservado'; ?>" data-id="<?php echo esc_attr( $p->id ); ?>"><?php self::i( 'reservar' ); ?><?php echo $reserv ? esc_html__( 'Disponível', 'sitio-entreajuda' ) : esc_html__( 'Reservar', 'sitio-entreajuda' ); ?></button>
						<button type="button" class="sitio-btn sitio-btn--secundario sitio-btn--peq" data-sitio-acao="estado" data-estado="concluido" data-id="<?php echo esc_attr( $p->id ); ?>"><?php self::i( 'check' ); ?><?php esc_html_e( 'Concluído / Arquivar', 'sitio-entreajuda' ); ?></button>
					<?php else : ?>
						<?php if ( $pode_msg ) : ?>
							<button type="button" class="sitio-btn sitio-btn--primario sitio-btn--peq"
								data-sitio-msg="<?php echo esc_attr( $p->id ); ?>"
								data-nome="<?php echo esc_attr( $p->nome_sitio ); ?>"
								data-titulo="<?php echo esc_attr( $p->titulo ); ?>"
								data-compor="<?php echo esc_url( Sitio_Servico::link_compor( $uid, $autor ) ); ?>">
								<?php self::i( 'msg' ); ?><?php esc_html_e( 'Enviar Mensagem Privada', 'sitio-entreajuda' ); ?>
							</button>
						<?php else : ?>
							<span class="sitio-cartao__nota"><?php esc_html_e( 'Este membro não aceita mensagens de momento.', 'sitio-entreajuda' ); ?></span>
						<?php endif; ?>
						<details class="sitio-menu">
							<summary class="sitio-menu__botao" aria-label="<?php esc_attr_e( 'Mais opções', 'sitio-entreajuda' ); ?>"><?php self::i( 'pontos' ); ?></summary>
							<div class="sitio-menu__lista">
								<button type="button" data-sitio-denunciar="<?php echo esc_attr( $p->id ); ?>"><?php self::i( 'bandeira' ); ?><?php esc_html_e( 'Denunciar', 'sitio-entreajuda' ); ?></button>
								<?php if ( $moderar ) : ?>
									<button type="button" data-sitio-acao="estado" data-estado="oculto" data-id="<?php echo esc_attr( $p->id ); ?>"><?php self::i( 'olho' ); ?><?php esc_html_e( 'Ocultar (moderação)', 'sitio-entreajuda' ); ?></button>
								<?php endif; ?>
							</div>
						</details>
					<?php endif; ?>
				</footer>
			</article>
		</li>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Modais (<dialog> nativo).
	 * ------------------------------------------------------------------ */

	private static function topo_dialogo( $id, $titulo ) {
		?>
		<header class="sitio-dialogo__topo">
			<h2 id="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $titulo ); ?></h2>
			<button type="button" class="sitio-fechar" data-sitio-fechar aria-label="<?php esc_attr_e( 'Fechar', 'sitio-entreajuda' ); ?>">&times;</button>
		</header>
		<?php
	}

	private static function render_dialogo_adesao( $uid, $membro ) {
		$user = wp_get_current_user();
		$nome = $membro ? $membro->nome_sitio : ( function_exists( 'bp_core_get_user_displayname' ) ? bp_core_get_user_displayname( $uid ) : $user->display_name );
		$cp   = $membro ? $membro->codigo_postal : '';
		$dias = (int) sitio_opcao( 'dias_alterar_cp' );
		?>
		<dialog class="sitio-dialogo" id="sitio-dialogo" aria-labelledby="sitio-dialogo-titulo">
			<form id="sitio-form-adesao" class="sitio-dialogo__form" novalidate>
				<input type="hidden" name="modo" value="<?php echo $membro ? 'alterar' : 'aderir'; ?>">
				<header class="sitio-dialogo__topo">
					<h2 id="sitio-dialogo-titulo" data-titulo-aderir="<?php esc_attr_e( 'Aderir ao meu Sítio', 'sitio-entreajuda' ); ?>" data-titulo-alterar="<?php esc_attr_e( 'Alterar Código Postal', 'sitio-entreajuda' ); ?>">
						<?php echo $membro ? esc_html__( 'Alterar Código Postal', 'sitio-entreajuda' ) : esc_html__( 'Aderir ao meu Sítio', 'sitio-entreajuda' ); ?>
					</h2>
					<button type="button" class="sitio-fechar" data-sitio-fechar aria-label="<?php esc_attr_e( 'Fechar', 'sitio-entreajuda' ); ?>">&times;</button>
				</header>

				<div class="sitio-campo">
					<label for="sitio-nome"><?php esc_html_e( 'Nome de exibição no Sítio', 'sitio-entreajuda' ); ?></label>
					<input type="text" id="sitio-nome" name="nome" value="<?php echo esc_attr( $nome ); ?>" maxlength="<?php echo esc_attr( Sitio_DB::MAX_NOME ); ?>" required autocomplete="nickname">
				</div>

				<div class="sitio-campo">
					<label for="sitio-cp"><?php esc_html_e( 'Código Postal', 'sitio-entreajuda' ); ?></label>
					<input type="text" id="sitio-cp" name="cp" value="<?php echo esc_attr( $cp ); ?>" inputmode="numeric" autocomplete="postal-code" placeholder="9000-123" maxlength="8" pattern="9[0-4][0-9]{2}-[0-9]{3}" required aria-describedby="sitio-cp-ajuda">
					<span class="sitio-ajuda" id="sitio-cp-ajuda">
						<?php esc_html_e( 'Formato 9XXX-XXX (Madeira e Porto Santo).', 'sitio-entreajuda' ); ?>
						<?php
						if ( $dias > 0 ) {
							/* translators: %d: dias */
							echo esc_html( sprintf( __( 'Podes mudar de código postal uma vez a cada %d dias.', 'sitio-entreajuda' ), $dias ) );
						}
						?>
					</span>
				</div>

				<fieldset class="sitio-prefs">
					<legend><?php esc_html_e( 'Avisos', 'sitio-entreajuda' ); ?></legend>
					<label class="sitio-check"><input type="checkbox" name="notificar" value="1" <?php checked( ! $membro || $membro->notificar ); ?>> <span><?php esc_html_e( 'Avisar-me de novas publicações perto de mim', 'sitio-entreajuda' ); ?></span></label>
					<?php if ( sitio_opcao( 'resumo_semanal' ) ) : ?>
						<label class="sitio-check"><input type="checkbox" name="resumo" value="1" <?php checked( ! $membro || $membro->resumo ); ?>> <span><?php esc_html_e( 'Receber um resumo semanal por e-mail', 'sitio-entreajuda' ); ?></span></label>
					<?php endif; ?>
				</fieldset>

				<p class="sitio-privacidade sitio-privacidade--compacta">
					<?php self::i( 'escudo' ); ?>
					<span><?php esc_html_e( 'A tua rua exata nunca é revelada. Apenas usamos os primeiros dígitos para ligar-te às zonas mais próximas.', 'sitio-entreajuda' ); ?></span>
				</p>

				<p class="sitio-erro" role="alert" hidden></p>

				<footer class="sitio-dialogo__acoes">
					<button type="button" class="sitio-link sitio-link--perigo" data-sitio-sair <?php echo $membro ? '' : 'hidden'; ?>><?php esc_html_e( 'Sair do Sítio', 'sitio-entreajuda' ); ?></button>
					<button type="button" class="sitio-btn sitio-btn--secundario" data-sitio-fechar><?php esc_html_e( 'Cancelar', 'sitio-entreajuda' ); ?></button>
					<button type="submit" class="sitio-btn sitio-btn--primario" data-rotulo-aderir="<?php esc_attr_e( 'Aderir', 'sitio-entreajuda' ); ?>" data-rotulo-alterar="<?php esc_attr_e( 'Guardar', 'sitio-entreajuda' ); ?>">
						<?php echo $membro ? esc_html__( 'Guardar', 'sitio-entreajuda' ) : esc_html__( 'Aderir', 'sitio-entreajuda' ); ?>
					</button>
				</footer>
			</form>
		</dialog>
		<?php
	}

	private static function render_dialogo_mensagem() {
		?>
		<dialog class="sitio-dialogo" id="sitio-dialogo-msg" aria-labelledby="sitio-msg-titulo">
			<form class="sitio-dialogo__form" id="sitio-form-msg" novalidate>
				<header class="sitio-dialogo__topo">
					<h2 id="sitio-msg-titulo"><?php esc_html_e( 'Mensagem para', 'sitio-entreajuda' ); ?> <span data-msg-nome></span></h2>
					<button type="button" class="sitio-fechar" data-sitio-fechar aria-label="<?php esc_attr_e( 'Fechar', 'sitio-entreajuda' ); ?>">&times;</button>
				</header>
				<p class="sitio-contexto"><?php self::i( 'msg' ); ?><span><?php esc_html_e( 'Sobre:', 'sitio-entreajuda' ); ?> <strong data-msg-titulo></strong></span></p>
				<div class="sitio-campo">
					<label for="sitio-msg-texto"><?php esc_html_e( 'A tua mensagem', 'sitio-entreajuda' ); ?></label>
					<textarea id="sitio-msg-texto" name="texto" rows="4" maxlength="<?php echo esc_attr( Sitio_DB::MAX_MSG ); ?>" required placeholder="<?php esc_attr_e( 'Olá! Ainda está disponível? Posso passar aí amanhã ao fim da tarde.', 'sitio-entreajuda' ); ?>"></textarea>
					<span class="sitio-contador" data-sitio-contador="sitio-msg-texto">0/<?php echo esc_html( Sitio_DB::MAX_MSG ); ?></span>
				</div>
				<p class="sitio-ajuda"><?php esc_html_e( 'A mensagem chega às Mensagens do madeirense.eu com a publicação como contexto. Os teus contactos não são partilhados.', 'sitio-entreajuda' ); ?></p>
				<p class="sitio-erro" role="alert" hidden></p>
				<footer class="sitio-dialogo__acoes">
					<a class="sitio-link" href="#" data-msg-compor><?php esc_html_e( 'Abrir nas Mensagens', 'sitio-entreajuda' ); ?></a>
					<button type="button" class="sitio-btn sitio-btn--secundario" data-sitio-fechar><?php esc_html_e( 'Cancelar', 'sitio-entreajuda' ); ?></button>
					<button type="submit" class="sitio-btn sitio-btn--primario"><?php self::i( 'msg' ); ?><?php esc_html_e( 'Enviar', 'sitio-entreajuda' ); ?></button>
				</footer>
			</form>
		</dialog>
		<?php
	}

	private static function render_dialogo_editar() {
		?>
		<dialog class="sitio-dialogo sitio-dialogo--largo" id="sitio-dialogo-editar" aria-labelledby="sitio-editar-titulo">
			<form class="sitio-dialogo__form" id="sitio-form-editar" novalidate>
				<?php self::topo_dialogo( 'sitio-editar-titulo', __( 'Editar publicação', 'sitio-entreajuda' ) ); ?>
				<?php self::campos_publicacao( 'sitio-e', __( 'Tipo', 'sitio-entreajuda' ) ); ?>
				<label class="sitio-check" data-sitio-remover-foto hidden><input type="checkbox" name="remover_foto" value="1"> <span><?php esc_html_e( 'Remover a fotografia atual', 'sitio-entreajuda' ); ?></span></label>
				<footer class="sitio-dialogo__acoes">
					<button type="button" class="sitio-btn sitio-btn--secundario" data-sitio-fechar><?php esc_html_e( 'Cancelar', 'sitio-entreajuda' ); ?></button>
					<button type="submit" class="sitio-btn sitio-btn--primario"><?php esc_html_e( 'Guardar', 'sitio-entreajuda' ); ?></button>
				</footer>
			</form>
		</dialog>
		<?php
	}

	private static function render_dialogo_denuncia() {
		?>
		<dialog class="sitio-dialogo" id="sitio-dialogo-denuncia" aria-labelledby="sitio-den-titulo">
			<form class="sitio-dialogo__form" id="sitio-form-denuncia" novalidate>
				<?php self::topo_dialogo( 'sitio-den-titulo', __( 'Denunciar publicação', 'sitio-entreajuda' ) ); ?>
				<fieldset class="sitio-prefs">
					<legend><?php esc_html_e( 'Qual é o problema?', 'sitio-entreajuda' ); ?></legend>
					<?php
					$primeiro = true;
					foreach ( Sitio_DB::MOTIVOS as $k => $rotulo ) :
						?>
						<label class="sitio-check"><input type="radio" name="motivo" value="<?php echo esc_attr( $k ); ?>" <?php checked( $primeiro ); ?>> <span><?php echo esc_html( $rotulo ); ?></span></label>
						<?php
						$primeiro = false;
					endforeach;
					?>
				</fieldset>
				<p class="sitio-ajuda"><?php esc_html_e( 'O autor não sabe quem denunciou. A publicação deixa de te aparecer e a equipa do madeirense.eu revê-a.', 'sitio-entreajuda' ); ?></p>
				<p class="sitio-erro" role="alert" hidden></p>
				<footer class="sitio-dialogo__acoes">
					<button type="button" class="sitio-btn sitio-btn--secundario" data-sitio-fechar><?php esc_html_e( 'Cancelar', 'sitio-entreajuda' ); ?></button>
					<button type="submit" class="sitio-btn sitio-btn--primario"><?php self::i( 'bandeira' ); ?><?php esc_html_e( 'Enviar denúncia', 'sitio-entreajuda' ); ?></button>
				</footer>
			</form>
		</dialog>
		<?php
	}

	private static function render_dialogo_confirmar() {
		?>
		<dialog class="sitio-dialogo sitio-dialogo--peq" id="sitio-confirmar" aria-labelledby="sitio-conf-msg" role="alertdialog">
			<div class="sitio-dialogo__form">
				<p id="sitio-conf-msg" class="sitio-confirmar__msg"></p>
				<footer class="sitio-dialogo__acoes">
					<button type="button" class="sitio-btn sitio-btn--secundario" data-sitio-conf="nao"><?php esc_html_e( 'Cancelar', 'sitio-entreajuda' ); ?></button>
					<button type="button" class="sitio-btn sitio-btn--primario" data-sitio-conf="sim"><?php esc_html_e( 'Confirmar', 'sitio-entreajuda' ); ?></button>
				</footer>
			</div>
		</dialog>
		<?php
	}
}
