<?php
/**
 * Integração com o BuddyBoss: aba «Sítio» no perfil, vistas e endpoints AJAX.
 *
 * @package SitioEntreajuda
 */

defined( 'ABSPATH' ) || exit;

class Sitio_BuddyBoss {

	const NONCE = 'sitio_ajax';
	const POR_PAGINA = 15;

	public static function init() {
		add_action( 'bp_setup_nav', array( __CLASS__, 'registar_nav' ), 100 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 999 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );

		foreach ( array( 'aderir', 'publicar', 'feed', 'concluir', 'sair' ) as $acao ) {
			// Apenas utilizadores autenticados (sem wp_ajax_nopriv_).
			add_action( 'wp_ajax_sitio_' . $acao, array( __CLASS__, 'ajax_' . $acao ) );
		}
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
				// O Sítio é pessoal: a aba só aparece no próprio perfil.
				'show_for_displayed_user' => false,
			)
		);
	}

	/** Atalho no menu da conta (dropdown do avatar no cabeçalho). */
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
		// Quem abrir /membros/outro/sitio/ é levado para o seu próprio Sítio.
		if ( ! bp_is_my_profile() ) {
			bp_core_redirect( self::url() );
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
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( self::NONCE ),
				'maxTitulo' => Sitio_DB::MAX_TITULO,
				'maxFrase'  => Sitio_DB::MAX_FRASE,
				'exemplos'  => self::exemplos(),
				'txt'       => array(
					'erro'        => __( 'Algo correu mal. Tenta de novo.', 'sitio-entreajuda' ),
					'cpInvalido'  => __( 'Indica um código postal da Madeira (9000-000 a 9499-999).', 'sitio-entreajuda' ),
					'aderiu'      => __( 'Bem-vindo(a) ao teu Sítio!', 'sitio-entreajuda' ),
					'guardado'    => __( 'Código postal atualizado.', 'sitio-entreajuda' ),
					'publicado'   => __( 'Publicado no teu Sítio.', 'sitio-entreajuda' ),
					'concluido'   => __( 'Publicação arquivada.', 'sitio-entreajuda' ),
					'confConcluir'=> __( 'Marcar como concluída? Deixa de aparecer no feed.', 'sitio-entreajuda' ),
					'confSair'    => __( 'Sair do Sítio? As tuas publicações serão arquivadas.', 'sitio-entreajuda' ),
					'saiu'        => __( 'Saíste do Sítio.', 'sitio-entreajuda' ),
					'aCarregar'   => __( 'A carregar…', 'sitio-entreajuda' ),
				),
			)
		);
	}

	/** Placeholders do título por tipo. */
	private static function exemplos() {
		return array(
			'dou'     => __( 'Ex.: Dou caixa de anonas do quintal', 'sitio-entreajuda' ),
			'preciso' => __( 'Ex.: Preciso de boleia para o Funchal na terça', 'sitio-entreajuda' ),
			'procuro' => __( 'Ex.: Procuro canalizador de confiança', 'sitio-entreajuda' ),
			'troco'   => __( 'Ex.: Empresto escadote em troca de berbequim', 'sitio-entreajuda' ),
		);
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
			<?php self::render_dialogo( $uid, $membro ); ?>
			<div class="sitio-toast" role="status" aria-live="polite" hidden></div>
		</div>
		<?php
	}

	/** Ícones SVG inline (sem dependências). */
	private static function icone( $nome ) {
		$p = array(
			'casa'     => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
			'pin'      => '<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
			'escudo'   => '<path d="M12 3 4 6v6c0 4.4 3.4 8.3 8 9 4.6-.7 8-4.6 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
			'msg'      => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
			'check'    => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
			'mais'     => '<path d="M12 5v14M5 12h14"/>',
			'dou'      => '<path d="M20 12v8H4v-8M2 7h20v5H2zM12 21V7M12 7H8a2.5 2.5 0 1 1 0-5c3 0 4 5 4 5zm0 0h4a2.5 2.5 0 1 0 0-5c-3 0-4 5-4 5z"/>',
			'preciso'  => '<path d="M12 21s-8-4.7-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 6.3-8 11-8 11z"/>',
			'procuro'  => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
			'troco'    => '<path d="M7 7h13l-3-3M17 17H4l3 3"/>',
		);
		if ( ! isset( $p[ $nome ] ) ) {
			return '';
		}
		return '<svg class="sitio-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p[ $nome ] . '</svg>';
	}

	public static function render_boas_vindas() {
		?>
		<section class="sitio-boasvindas" aria-labelledby="sitio-bv-titulo">
			<div class="sitio-hero">
				<span class="sitio-hero__icone"><?php echo self::icone( 'casa' ); // phpcs:ignore ?></span>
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
						<span class="sitio-pilar__icone"><?php echo self::icone( $tipo ); // phpcs:ignore ?></span>
						<span><strong><?php echo esc_html( Sitio_DB::TIPOS[ $tipo ] ); ?></strong> <?php echo esc_html( $txt ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>

			<p class="sitio-privacidade">
				<?php echo self::icone( 'escudo' ); // phpcs:ignore ?>
				<span><?php esc_html_e( 'A tua rua exata nunca é revelada. Apenas usamos os primeiros dígitos para ligar-te às zonas mais próximas.', 'sitio-entreajuda' ); ?></span>
			</p>

			<div class="sitio-cta">
				<button type="button" class="sitio-btn sitio-btn--primario sitio-btn--grande" data-sitio-abrir="aderir">
					<?php echo self::icone( 'pin' ); // phpcs:ignore ?>
					<?php esc_html_e( 'Aderir ao meu Sítio', 'sitio-entreajuda' ); ?>
				</button>
			</div>
		</section>
		<?php
	}

	public static function render_painel( $membro ) {
		$cps   = Sitio_DB::get_proximos_cps( (int) $membro->cp_numerico );
		$pubs  = Sitio_DB::get_feed( $cps, '', self::POR_PAGINA + 1, 0 );
		$mais  = count( $pubs ) > self::POR_PAGINA;
		$pubs  = array_slice( $pubs, 0, self::POR_PAGINA );
		$zonas = max( 0, count( $cps ) - 1 );
		?>
		<section class="sitio-painel" data-cp="<?php echo esc_attr( $membro->cp_numerico ); ?>">
			<header class="sitio-cabecalho">
				<span class="sitio-cabecalho__icone"><?php echo self::icone( 'pin' ); // phpcs:ignore ?></span>
				<div class="sitio-cabecalho__txt">
					<p class="sitio-cabecalho__pre"><?php esc_html_e( 'O teu Sítio', 'sitio-entreajuda' ); ?></p>
					<h2 class="sitio-cabecalho__titulo"><?php echo esc_html( $membro->localidade ? $membro->localidade : Sitio_DB::nome_localidade( $membro->codigo_postal ) ); ?></h2>
					<p class="sitio-cabecalho__meta">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: nome no Sítio, 2: nº de zonas próximas */
								_n( '%1$s · ligado(a) a %2$d zona próxima', '%1$s · ligado(a) a %2$d zonas próximas', $zonas, 'sitio-entreajuda' ),
								$membro->nome_sitio,
								$zonas
							)
						);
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

			<ul id="sitio-feed" class="sitio-feed" aria-live="polite">
				<?php self::render_lista( $pubs, $membro ); ?>
			</ul>

			<div class="sitio-mais">
				<button type="button" class="sitio-btn sitio-btn--secundario" data-sitio-mais data-offset="<?php echo esc_attr( self::POR_PAGINA ); ?>" <?php echo $mais ? '' : 'hidden'; ?>>
					<?php esc_html_e( 'Ver mais', 'sitio-entreajuda' ); ?>
				</button>
			</div>
		</section>
		<?php
	}

	private static function render_compositor() {
		$ex = self::exemplos();
		?>
		<form class="sitio-compositor" id="sitio-form-publicar" novalidate>
			<fieldset class="sitio-tipos">
				<legend><?php esc_html_e( 'O que queres partilhar?', 'sitio-entreajuda' ); ?></legend>
				<?php
				$primeiro = true;
				foreach ( Sitio_DB::TIPOS as $tipo => $rotulo ) :
					?>
					<label class="sitio-tipo sitio-tipo--<?php echo esc_attr( $tipo ); ?>">
						<input type="radio" name="tipo" value="<?php echo esc_attr( $tipo ); ?>" <?php checked( $primeiro ); ?>>
						<span><?php echo self::icone( $tipo ); // phpcs:ignore ?><?php echo esc_html( $rotulo ); ?></span>
					</label>
					<?php
					$primeiro = false;
				endforeach;
				?>
			</fieldset>

			<div class="sitio-campo">
				<label for="sitio-titulo"><?php esc_html_e( 'Título', 'sitio-entreajuda' ); ?></label>
				<input type="text" id="sitio-titulo" name="titulo" maxlength="<?php echo esc_attr( Sitio_DB::MAX_TITULO ); ?>" required placeholder="<?php echo esc_attr( $ex['dou'] ); ?>" autocomplete="off">
				<span class="sitio-contador" data-sitio-contador="sitio-titulo">0/<?php echo esc_html( Sitio_DB::MAX_TITULO ); ?></span>
			</div>

			<div class="sitio-campo">
				<label for="sitio-frase"><?php esc_html_e( 'Descrição curta', 'sitio-entreajuda' ); ?></label>
				<textarea id="sitio-frase" name="frase" rows="3" maxlength="<?php echo esc_attr( Sitio_DB::MAX_FRASE ); ?>" required placeholder="<?php esc_attr_e( 'Uma ou duas frases objetivas: o quê, quando, como combinar.', 'sitio-entreajuda' ); ?>"></textarea>
				<span class="sitio-contador" data-sitio-contador="sitio-frase">0/<?php echo esc_html( Sitio_DB::MAX_FRASE ); ?></span>
			</div>

			<p class="sitio-erro" role="alert" hidden></p>

			<div class="sitio-compositor__acoes">
				<button type="submit" class="sitio-btn sitio-btn--primario">
					<?php echo self::icone( 'mais' ); // phpcs:ignore ?>
					<?php esc_html_e( 'Publicar', 'sitio-entreajuda' ); ?>
				</button>
			</div>
		</form>
		<?php
	}

	/** Lista de cartões (ou estado vazio). */
	public static function render_lista( array $pubs, $membro, $vazio = true ) {
		$uid       = get_current_user_id();
		$mostrados = 0;

		foreach ( $pubs as $p ) {
			if ( self::bloqueado( (int) $p->user_id, $uid ) ) {
				continue;
			}
			self::render_cartao( $p, $membro );
			++$mostrados;
		}

		if ( ! $mostrados && $vazio ) {
			?>
			<li class="sitio-vazio">
				<?php echo self::icone( 'casa' ); // phpcs:ignore ?>
				<p><strong><?php esc_html_e( 'Ainda está tudo calmo por aqui.', 'sitio-entreajuda' ); ?></strong></p>
				<p><?php esc_html_e( 'Sê a primeira pessoa a publicar na tua zona e convida os teus vizinhos para o madeirense.eu.', 'sitio-entreajuda' ); ?></p>
			</li>
			<?php
		}
	}

	/** Respeita os bloqueios entre membros do BuddyBoss (em ambos os sentidos). */
	private static function bloqueado( $autor, $eu ) {
		if ( $autor === $eu || ! function_exists( 'bp_moderation_is_user_blocked' ) ) {
			return false;
		}
		return bp_moderation_is_user_blocked( $autor, $eu ) || bp_moderation_is_user_blocked( $eu, $autor );
	}

	public static function render_cartao( $p, $membro ) {
		$uid     = get_current_user_id();
		$autor   = (int) $p->user_id;
		$meu     = $autor === $uid;
		$tipo    = isset( Sitio_DB::TIPOS[ $p->tipo ] ) ? $p->tipo : 'dou';
		$perto   = (int) $p->cp_numerico === (int) $membro->cp_numerico;
		$quando  = gmdate( 'c', (int) strtotime( $p->data_criacao . ' UTC' ) );
		$link_pm = $meu ? '' : self::link_mensagem( $autor );
		$avatar  = bp_core_fetch_avatar(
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
		?>
		<li class="sitio-cartao sitio-tipo--<?php echo esc_attr( $tipo ); ?>" data-id="<?php echo esc_attr( $p->id ); ?>">
			<article>
				<header class="sitio-cartao__topo">
					<a class="sitio-cartao__avatar" href="<?php echo esc_url( bp_core_get_user_domain( $autor ) ); ?>" tabindex="-1" aria-hidden="true"><?php echo $avatar; // phpcs:ignore -- HTML do BuddyBoss. ?></a>
					<div class="sitio-cartao__autor">
						<a href="<?php echo esc_url( bp_core_get_user_domain( $autor ) ); ?>" class="sitio-cartao__nome"><?php echo esc_html( $p->nome_sitio ); ?></a>
						<span class="sitio-cartao__meta">
							<time datetime="<?php echo esc_attr( $quando ); ?>"><?php echo esc_html( bp_core_time_since( $p->data_criacao ) ); ?></time>
							<span aria-hidden="true">·</span>
							<span class="sitio-prox<?php echo $perto ? ' sitio-prox--perto' : ''; ?>"><?php echo esc_html( $perto ? __( 'Na tua zona', 'sitio-entreajuda' ) : __( 'Zona próxima', 'sitio-entreajuda' ) ); ?></span>
						</span>
					</div>
					<span class="sitio-etiqueta sitio-tipo--<?php echo esc_attr( $tipo ); ?>"><?php echo self::icone( $tipo ); // phpcs:ignore ?><?php echo esc_html( Sitio_DB::TIPOS[ $tipo ] ); ?></span>
				</header>

				<h3 class="sitio-cartao__titulo"><?php echo esc_html( $p->titulo ); ?></h3>
				<p class="sitio-cartao__frase"><?php echo nl2br( esc_html( $p->frase ) ); ?></p>

				<footer class="sitio-cartao__acoes">
					<?php if ( $meu ) : ?>
						<span class="sitio-cartao__teu"><?php esc_html_e( 'A tua publicação', 'sitio-entreajuda' ); ?></span>
						<button type="button" class="sitio-btn sitio-btn--secundario sitio-btn--peq" data-sitio-concluir="<?php echo esc_attr( $p->id ); ?>">
							<?php echo self::icone( 'check' ); // phpcs:ignore ?>
							<?php esc_html_e( 'Concluído / Arquivar', 'sitio-entreajuda' ); ?>
						</button>
					<?php elseif ( $link_pm ) : ?>
						<a class="sitio-btn sitio-btn--primario sitio-btn--peq" href="<?php echo esc_url( $link_pm ); ?>">
							<?php echo self::icone( 'msg' ); // phpcs:ignore ?>
							<?php esc_html_e( 'Enviar Mensagem Privada', 'sitio-entreajuda' ); ?>
						</a>
					<?php else : ?>
						<span class="sitio-cartao__nota"><?php esc_html_e( 'Este membro não aceita mensagens de momento.', 'sitio-entreajuda' ); ?></span>
					<?php endif; ?>
				</footer>
			</article>
		</li>
		<?php
	}

	/**
	 * Ligação nativa «compor mensagem» do BuddyBoss para um destinatário.
	 * Equivale a bp_get_send_private_message_link(), mas para um autor que não
	 * é o utilizador exibido. O envio, notificações e e-mails ficam a cargo do
	 * fluxo nativo de mensagens — o plugin não interfere.
	 *
	 * @param int $autor ID do destinatário.
	 * @return string URL ou '' se não for possível enviar.
	 */
	private static function link_mensagem( $autor ) {
		if ( ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'messages' ) ) {
			return '';
		}

		$eu = get_current_user_id();

		if ( function_exists( 'bb_messages_user_can_send_message' ) ) {
			$pode = bb_messages_user_can_send_message(
				array(
					'sender_id'     => $eu,
					'recipients_id' => array( (int) $autor ),
				)
			);
			if ( ! $pode ) {
				return '';
			}
		}

		$url = wp_nonce_url( trailingslashit( bp_core_get_user_domain( $eu ) ) . bp_get_messages_slug() . '/compose/?r=' . bp_core_get_username( $autor ) );

		/**
		 * Filtra a ligação de mensagem privada de um cartão do Sítio.
		 *
		 * @param string $url   URL.
		 * @param int    $autor Destinatário.
		 */
		return apply_filters( 'sitio_link_mensagem', $url, $autor );
	}

	/** Modal de adesão / alteração do código postal (<dialog> nativo). */
	private static function render_dialogo( $uid, $membro ) {
		$user = wp_get_current_user();
		$nome = $membro ? $membro->nome_sitio : ( function_exists( 'bp_core_get_user_displayname' ) ? bp_core_get_user_displayname( $uid ) : $user->display_name );
		$cp   = $membro ? $membro->codigo_postal : '';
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
					<span class="sitio-ajuda" id="sitio-cp-ajuda"><?php esc_html_e( 'Formato 9XXX-XXX (Madeira e Porto Santo).', 'sitio-entreajuda' ); ?></span>
				</div>

				<p class="sitio-privacidade sitio-privacidade--compacta">
					<?php echo self::icone( 'escudo' ); // phpcs:ignore ?>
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

	/* ---------------------------------------------------------------------
	 * AJAX.
	 * ------------------------------------------------------------------ */

	/** Verificações comuns: nonce + sessão. */
	private static function verificar() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'msg' => __( 'Inicia sessão para continuar.', 'sitio-entreajuda' ) ), 401 );
		}
		return get_current_user_id();
	}

	private static function membro_ou_erro( $uid ) {
		$membro = Sitio_DB::get_membro( $uid );
		if ( ! $membro ) {
			wp_send_json_error( array( 'msg' => __( 'Ainda não aderiste ao teu Sítio.', 'sitio-entreajuda' ) ), 403 );
		}
		return $membro;
	}

	private static function html( $callback ) {
		ob_start();
		call_user_func( $callback );
		return ob_get_clean();
	}

	public static function ajax_aderir() {
		$uid  = self::verificar();
		$nome = isset( $_POST['nome'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['nome'] ) ) ) : '';
		$cp   = isset( $_POST['cp'] ) ? Sitio_DB::normalizar_cp( sanitize_text_field( wp_unslash( $_POST['cp'] ) ) ) : false;
		$nome = mb_substr( $nome, 0, Sitio_DB::MAX_NOME );

		if ( mb_strlen( $nome ) < 2 ) {
			wp_send_json_error( array( 'msg' => __( 'Indica um nome com pelo menos 2 caracteres.', 'sitio-entreajuda' ) ), 400 );
		}
		if ( ! $cp ) {
			wp_send_json_error( array( 'msg' => __( 'Indica um código postal da Madeira (9000-000 a 9499-999).', 'sitio-entreajuda' ) ), 400 );
		}

		$ja_era = (bool) Sitio_DB::get_membro( $uid );
		$membro = Sitio_DB::guardar_membro( $uid, $nome, $cp );
		if ( ! $membro ) {
			wp_send_json_error( array( 'msg' => __( 'Não foi possível guardar. Tenta de novo.', 'sitio-entreajuda' ) ), 500 );
		}

		wp_send_json_success(
			array(
				'html'   => self::html( function () use ( $membro ) {
					self::render_painel( $membro );
				} ),
				'novo'   => ! $ja_era,
				'nome'   => $membro->nome_sitio,
				'cp'     => $membro->codigo_postal,
			)
		);
	}

	public static function ajax_publicar() {
		$uid    = self::verificar();
		$membro = self::membro_ou_erro( $uid );

		$tipo   = isset( $_POST['tipo'] ) ? sanitize_key( wp_unslash( $_POST['tipo'] ) ) : '';
		$titulo = isset( $_POST['titulo'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['titulo'] ) ) ) : '';
		$frase  = isset( $_POST['frase'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['frase'] ) ) ) : '';

		if ( ! isset( Sitio_DB::TIPOS[ $tipo ] ) ) {
			wp_send_json_error( array( 'msg' => __( 'Escolhe o tipo: Dou, Preciso, Procuro ou Troco.', 'sitio-entreajuda' ) ), 400 );
		}
		if ( mb_strlen( $titulo ) < 3 || mb_strlen( $titulo ) > Sitio_DB::MAX_TITULO ) {
			/* translators: %d: máximo de caracteres */
			wp_send_json_error( array( 'msg' => sprintf( __( 'O título deve ter entre 3 e %d caracteres.', 'sitio-entreajuda' ), Sitio_DB::MAX_TITULO ) ), 400 );
		}
		if ( mb_strlen( $frase ) < 3 || mb_strlen( $frase ) > Sitio_DB::MAX_FRASE ) {
			/* translators: %d: máximo de caracteres */
			wp_send_json_error( array( 'msg' => sprintf( __( 'A descrição deve ter entre 3 e %d caracteres.', 'sitio-entreajuda' ), Sitio_DB::MAX_FRASE ) ), 400 );
		}

		$limite = (int) sitio_opcao( 'limite_hora' );
		if ( $limite > 0 && ! current_user_can( 'moderate_comments' ) && Sitio_DB::contar_recentes( $uid ) >= $limite ) {
			wp_send_json_error( array( 'msg' => __( 'Já publicaste bastante na última hora. Tenta mais tarde.', 'sitio-entreajuda' ) ), 429 );
		}

		/**
		 * Permite bloquear uma publicação (ex.: filtro de palavras).
		 * Devolver WP_Error para recusar.
		 */
		$verif = apply_filters( 'sitio_validar_publicacao', true, compact( 'uid', 'tipo', 'titulo', 'frase' ) );
		if ( is_wp_error( $verif ) ) {
			wp_send_json_error( array( 'msg' => $verif->get_error_message() ), 400 );
		}

		$id = Sitio_DB::criar_publicacao( $uid, $tipo, $titulo, $frase, (int) $membro->cp_numerico );
		if ( ! $id ) {
			wp_send_json_error( array( 'msg' => __( 'Não foi possível publicar. Tenta de novo.', 'sitio-entreajuda' ) ), 500 );
		}

		$pub             = Sitio_DB::get_publicacao( $id );
		$pub->nome_sitio = $membro->nome_sitio;

		wp_send_json_success(
			array(
				'html' => self::html( function () use ( $pub, $membro ) {
					self::render_cartao( $pub, $membro );
				} ),
			)
		);
	}

	public static function ajax_feed() {
		$uid    = self::verificar();
		$membro = self::membro_ou_erro( $uid );
		$tipo   = isset( $_POST['tipo'] ) ? sanitize_key( wp_unslash( $_POST['tipo'] ) ) : '';
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;

		$cps  = Sitio_DB::get_proximos_cps( (int) $membro->cp_numerico );
		$pubs = Sitio_DB::get_feed( $cps, $tipo, self::POR_PAGINA + 1, $offset );
		$mais = count( $pubs ) > self::POR_PAGINA;
		$pubs = array_slice( $pubs, 0, self::POR_PAGINA );

		wp_send_json_success(
			array(
				'html'   => self::html( function () use ( $pubs, $membro, $offset ) {
					self::render_lista( $pubs, $membro, 0 === $offset );
				} ),
				'mais'   => $mais,
				'offset' => $offset + self::POR_PAGINA,
			)
		);
	}

	public static function ajax_concluir() {
		$uid = self::verificar();
		$id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$pub = $id ? Sitio_DB::get_publicacao( $id ) : null;

		if ( ! $pub || ( (int) $pub->user_id !== $uid && ! current_user_can( 'moderate_comments' ) ) ) {
			wp_send_json_error( array( 'msg' => __( 'Não podes alterar esta publicação.', 'sitio-entreajuda' ) ), 403 );
		}

		Sitio_DB::set_estado( $id, 'concluido' );
		wp_send_json_success( array( 'id' => $id ) );
	}

	public static function ajax_sair() {
		$uid = self::verificar();
		Sitio_DB::sair( $uid );
		wp_send_json_success(
			array(
				'html' => self::html( array( __CLASS__, 'render_boas_vindas' ) ),
			)
		);
	}
}
