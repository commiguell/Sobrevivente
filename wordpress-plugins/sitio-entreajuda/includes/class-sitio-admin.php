<?php
/**
 * wp-admin: estatísticas, moderação, importação CSV de CPs e definições.
 *
 * @package SitioEntreajuda
 */

defined( 'ABSPATH' ) || exit;

class Sitio_Admin {

	const CAP = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_head', array( __CLASS__, 'estilos' ) );

		add_action( 'admin_post_sitio_importar', array( __CLASS__, 'acao_importar' ) );
		add_action( 'admin_post_sitio_esvaziar_cps', array( __CLASS__, 'acao_esvaziar' ) );
		add_action( 'admin_post_sitio_moderar', array( __CLASS__, 'acao_moderar' ) );
		add_action( 'admin_post_sitio_opcoes', array( __CLASS__, 'acao_opcoes' ) );
		add_action( 'admin_post_sitio_modelo_csv', array( __CLASS__, 'acao_modelo_csv' ) );
	}

	public static function menu() {
		add_menu_page( __( 'Sítio - Entreajuda Local', 'sitio-entreajuda' ), __( 'Sítio', 'sitio-entreajuda' ), self::CAP, 'sitio', array( __CLASS__, 'pagina_painel' ), 'dashicons-location-alt', 58 );
		add_submenu_page( 'sitio', __( 'Painel', 'sitio-entreajuda' ), __( 'Painel', 'sitio-entreajuda' ), self::CAP, 'sitio', array( __CLASS__, 'pagina_painel' ) );
		add_submenu_page( 'sitio', __( 'Publicações', 'sitio-entreajuda' ), __( 'Publicações', 'sitio-entreajuda' ), self::CAP, 'sitio-publicacoes', array( __CLASS__, 'pagina_publicacoes' ) );
		add_submenu_page( 'sitio', __( 'Códigos Postais e Definições', 'sitio-entreajuda' ), __( 'Códigos Postais', 'sitio-entreajuda' ), self::CAP, 'sitio-cps', array( __CLASS__, 'pagina_cps' ) );
	}

	/** Estilo mínimo, alinhado com as cores do madeirense.eu. */
	public static function estilos() {
		$ecra = get_current_screen();
		if ( ! $ecra || false === strpos( (string) $ecra->id, 'sitio' ) ) {
			return;
		}
		?>
		<style>
			.sitio-adm{--s-p:#D97757;--s-t:#003952;--s-a:#176FA3;--s-s:#5B6B78;--s-l:#DCE5EC;--s-bg:#F2F6F9}
			.sitio-adm h1{color:var(--s-t)}
			.sitio-adm .sitio-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px;margin:18px 0}
			.sitio-adm .sitio-kpi{background:#fff;border:1px solid var(--s-l);border-radius:15px;padding:16px 18px}
			.sitio-adm .sitio-kpi b{display:block;font-size:30px;line-height:1.1;color:var(--s-t)}
			.sitio-adm .sitio-kpi span{color:var(--s-s)}
			.sitio-adm .sitio-caixa{background:#fff;border:1px solid var(--s-l);border-radius:15px;padding:18px 20px;margin:0 0 18px;max-width:960px}
			.sitio-adm .sitio-caixa h2{margin-top:0;color:var(--s-t)}
			.sitio-adm .sitio-barras{list-style:none;margin:0;padding:0}
			.sitio-adm .sitio-barras li{display:grid;grid-template-columns:90px 1fr 44px;gap:10px;align-items:center;margin:8px 0}
			.sitio-adm .sitio-barras i{display:block;height:10px;border-radius:10px;background:var(--s-bg);overflow:hidden}
			.sitio-adm .sitio-barras i em{display:block;height:100%;border-radius:10px}
			.sitio-adm .t-dou{background:#14866D}.sitio-adm .t-preciso{background:#D97757}.sitio-adm .t-procuro{background:#176FA3}.sitio-adm .t-troco{background:#7A5AC8}
			.sitio-adm .sitio-tag{display:inline-block;padding:2px 9px;border-radius:20px;color:#fff;font-size:12px;font-weight:600}
			.sitio-adm .button-primary{background:var(--s-p);border-color:var(--s-p);border-radius:15px}
			.sitio-adm .button-primary:hover,.sitio-adm .button-primary:focus{background:var(--s-t);border-color:var(--s-t)}
			.sitio-adm .estado-concluido{opacity:.6}
			.sitio-adm code{background:var(--s-bg)}
		</style>
		<?php
	}

	private static function aviso() {
		if ( empty( $_GET['sitio_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$msg = get_transient( 'sitio_msg_' . get_current_user_id() );
		delete_transient( 'sitio_msg_' . get_current_user_id() );
		if ( $msg ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $msg['tipo'] ), esc_html( $msg['txt'] ) );
		}
	}

	private static function redirecionar( $pagina, $txt, $tipo = 'success' ) {
		set_transient( 'sitio_msg_' . get_current_user_id(), array( 'txt' => $txt, 'tipo' => $tipo ), 120 );
		wp_safe_redirect( add_query_arg( array( 'page' => $pagina, 'sitio_msg' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function exigir( $acao ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sem permissões.', 'sitio-entreajuda' ), 403 );
		}
		check_admin_referer( $acao );
	}

	/* ---------------------------------------------------------------------
	 * Painel.
	 * ------------------------------------------------------------------ */

	public static function pagina_painel() {
		$e   = Sitio_DB::estatisticas();
		$max = max( 1, max( $e['por_tipo'] ) );
		?>
		<div class="wrap sitio-adm">
			<h1><?php esc_html_e( 'Sítio - Entreajuda Local', 'sitio-entreajuda' ); ?></h1>
			<?php self::aviso(); ?>

			<div class="sitio-kpis">
				<div class="sitio-kpi"><b><?php echo esc_html( number_format_i18n( $e['membros'] ) ); ?></b><span><?php esc_html_e( 'membros aderentes', 'sitio-entreajuda' ); ?></span></div>
				<div class="sitio-kpi"><b><?php echo esc_html( number_format_i18n( $e['ativas'] ) ); ?></b><span><?php esc_html_e( 'publicações ativas', 'sitio-entreajuda' ); ?></span></div>
				<div class="sitio-kpi"><b><?php echo esc_html( number_format_i18n( $e['concluidas'] ) ); ?></b><span><?php esc_html_e( 'concluídas / arquivadas', 'sitio-entreajuda' ); ?></span></div>
				<div class="sitio-kpi"><b><?php echo esc_html( number_format_i18n( $e['ultimos_7d'] ) ); ?></b><span><?php esc_html_e( 'publicações nos últimos 7 dias', 'sitio-entreajuda' ); ?></span></div>
				<div class="sitio-kpi"><b><?php echo esc_html( number_format_i18n( $e['cps'] ) ); ?></b><span><?php esc_html_e( 'códigos postais importados', 'sitio-entreajuda' ); ?></span></div>
			</div>

			<div class="sitio-caixa">
				<h2><?php esc_html_e( 'Publicações ativas por categoria', 'sitio-entreajuda' ); ?></h2>
				<ul class="sitio-barras">
					<?php foreach ( Sitio_DB::TIPOS as $tipo => $rotulo ) : $n = $e['por_tipo'][ $tipo ]; ?>
						<li>
							<strong><?php echo esc_html( $rotulo ); ?></strong>
							<i><em class="t-<?php echo esc_attr( $tipo ); ?>" style="width:<?php echo esc_attr( round( $n / $max * 100 ) ); ?>%"></em></i>
							<span><?php echo esc_html( number_format_i18n( $n ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>

			<?php if ( $e['top_zonas'] ) : ?>
				<div class="sitio-caixa">
					<h2><?php esc_html_e( 'Zonas com mais membros', 'sitio-entreajuda' ); ?></h2>
					<table class="widefat striped">
						<tbody>
						<?php foreach ( $e['top_zonas'] as $z ) : ?>
							<tr><td><?php echo esc_html( $z->localidade ); ?></td><td style="width:80px;text-align:right"><?php echo esc_html( number_format_i18n( $z->n ) ); ?></td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>

			<p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=sitio-publicacoes' ) ); ?>"><?php esc_html_e( 'Moderar publicações', 'sitio-entreajuda' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=sitio-cps' ) ); ?>"><?php esc_html_e( 'Importar códigos postais', 'sitio-entreajuda' ); ?></a>
			</p>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Moderação.
	 * ------------------------------------------------------------------ */

	public static function pagina_publicacoes() {
		// phpcs:disable WordPress.Security.NonceVerification
		$pagina   = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
		$estado   = isset( $_GET['estado'] ) ? sanitize_key( wp_unslash( $_GET['estado'] ) ) : '';
		$pesquisa = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$por      = 25;
		$dados    = Sitio_DB::listar_admin( $pagina, $por, $estado, $pesquisa );
		$paginas  = max( 1, (int) ceil( $dados['total'] / $por ) );
		$cores    = array( 'dou' => 't-dou', 'preciso' => 't-preciso', 'procuro' => 't-procuro', 'troco' => 't-troco' );
		?>
		<div class="wrap sitio-adm">
			<h1><?php esc_html_e( 'Publicações do Sítio', 'sitio-entreajuda' ); ?></h1>
			<?php self::aviso(); ?>

			<form method="get" style="margin:12px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:center">
				<input type="hidden" name="page" value="sitio-publicacoes">
				<select name="estado">
					<option value=""><?php esc_html_e( 'Todos os estados', 'sitio-entreajuda' ); ?></option>
					<option value="ativo" <?php selected( $estado, 'ativo' ); ?>><?php esc_html_e( 'Ativas', 'sitio-entreajuda' ); ?></option>
					<option value="concluido" <?php selected( $estado, 'concluido' ); ?>><?php esc_html_e( 'Concluídas', 'sitio-entreajuda' ); ?></option>
				</select>
				<input type="search" name="s" value="<?php echo esc_attr( $pesquisa ); ?>" placeholder="<?php esc_attr_e( 'Pesquisar título, texto ou nome', 'sitio-entreajuda' ); ?>">
				<button class="button"><?php esc_html_e( 'Filtrar', 'sitio-entreajuda' ); ?></button>
				<span style="color:#5B6B78"><?php echo esc_html( sprintf( _n( '%s publicação', '%s publicações', $dados['total'], 'sitio-entreajuda' ), number_format_i18n( $dados['total'] ) ) ); ?></span>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="sitio_moderar">
				<?php wp_nonce_field( 'sitio_moderar' ); ?>

				<div style="margin:0 0 8px;display:flex;gap:8px">
					<select name="operacao">
						<option value="apagar"><?php esc_html_e( 'Remover (spam)', 'sitio-entreajuda' ); ?></option>
						<option value="concluir"><?php esc_html_e( 'Marcar como concluídas', 'sitio-entreajuda' ); ?></option>
						<option value="reativar"><?php esc_html_e( 'Reativar', 'sitio-entreajuda' ); ?></option>
					</select>
					<button class="button" onclick="return confirm('<?php echo esc_js( __( 'Aplicar às publicações selecionadas?', 'sitio-entreajuda' ) ); ?>')"><?php esc_html_e( 'Aplicar', 'sitio-entreajuda' ); ?></button>
				</div>

				<table class="widefat striped">
					<thead>
					<tr>
						<td class="check-column"><input type="checkbox" onclick="document.querySelectorAll('.sitio-sel').forEach(c=>c.checked=this.checked)"></td>
						<th><?php esc_html_e( 'Publicação', 'sitio-entreajuda' ); ?></th>
						<th><?php esc_html_e( 'Autor', 'sitio-entreajuda' ); ?></th>
						<th><?php esc_html_e( 'Zona', 'sitio-entreajuda' ); ?></th>
						<th><?php esc_html_e( 'Data', 'sitio-entreajuda' ); ?></th>
						<th><?php esc_html_e( 'Estado', 'sitio-entreajuda' ); ?></th>
					</tr>
					</thead>
					<tbody>
					<?php if ( ! $dados['linhas'] ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'Sem publicações.', 'sitio-entreajuda' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $dados['linhas'] as $l ) : $user = get_userdata( (int) $l->user_id ); ?>
						<tr class="estado-<?php echo esc_attr( $l->estado ); ?>">
							<th class="check-column"><input type="checkbox" class="sitio-sel" name="ids[]" value="<?php echo esc_attr( $l->id ); ?>"></th>
							<td>
								<span class="sitio-tag <?php echo esc_attr( isset( $cores[ $l->tipo ] ) ? $cores[ $l->tipo ] : '' ); ?>"><?php echo esc_html( isset( Sitio_DB::TIPOS[ $l->tipo ] ) ? Sitio_DB::TIPOS[ $l->tipo ] : $l->tipo ); ?></span>
								<strong><?php echo esc_html( $l->titulo ); ?></strong><br>
								<span style="color:#5B6B78"><?php echo esc_html( $l->frase ); ?></span>
							</td>
							<td>
								<?php echo esc_html( $l->nome_sitio ? $l->nome_sitio : '—' ); ?><br>
								<?php if ( $user ) : ?>
									<a href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>"><?php echo esc_html( $user->user_login ); ?></a>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( $l->localidade ? $l->localidade : '—' ); ?><br><code><?php echo esc_html( $l->codigo_postal ? $l->codigo_postal : $l->cp_numerico ); ?></code></td>
							<td><?php echo esc_html( get_date_from_gmt( $l->data_criacao, 'd/m/Y H:i' ) ); ?></td>
							<td><?php echo 'ativo' === $l->estado ? esc_html__( 'Ativa', 'sitio-entreajuda' ) : esc_html__( 'Concluída', 'sitio-entreajuda' ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</form>

			<?php if ( $paginas > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $pagina,
								'total'   => $paginas,
							)
						)
					);
					?>
				</div></div>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function acao_moderar() {
		self::exigir( 'sitio_moderar' );
		$ids = isset( $_POST['ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ) : array();
		$op  = isset( $_POST['operacao'] ) ? sanitize_key( wp_unslash( $_POST['operacao'] ) ) : '';

		if ( ! $ids ) {
			self::redirecionar( 'sitio-publicacoes', __( 'Nenhuma publicação selecionada.', 'sitio-entreajuda' ), 'warning' );
		}

		foreach ( $ids as $id ) {
			if ( 'apagar' === $op ) {
				Sitio_DB::apagar_publicacao( $id );
			} elseif ( 'concluir' === $op ) {
				Sitio_DB::set_estado( $id, 'concluido' );
			} elseif ( 'reativar' === $op ) {
				Sitio_DB::set_estado( $id, 'ativo' );
			}
		}

		/* translators: %d: nº de publicações */
		self::redirecionar( 'sitio-publicacoes', sprintf( __( '%d publicação(ões) atualizada(s).', 'sitio-entreajuda' ), count( $ids ) ) );
	}

	/* ---------------------------------------------------------------------
	 * Códigos postais + definições.
	 * ------------------------------------------------------------------ */

	public static function pagina_cps() {
		$o = sitio_opcao();
		$n = Sitio_DB::estatisticas()['cps'];
		?>
		<div class="wrap sitio-adm">
			<h1><?php esc_html_e( 'Códigos Postais e Definições', 'sitio-entreajuda' ); ?></h1>
			<?php self::aviso(); ?>

			<div class="sitio-caixa">
				<h2><?php esc_html_e( 'Importar códigos postais da Madeira (CSV)', 'sitio-entreajuda' ); ?></h2>
				<p>
					<?php esc_html_e( 'Colunas:', 'sitio-entreajuda' ); ?>
					<code>codigo_postal</code>, <code>freguesia</code>, <code>concelho</code>, <code>localidade</code>.
					<?php esc_html_e( 'Separador «;» ou «,», UTF-8 ou Windows-1252. Também aceita o formato CTT com colunas cp4 / cp3. Só são importados CPs entre 9000-000 e 9499-999; os existentes são atualizados.', 'sitio-entreajuda' ); ?>
				</p>
				<p><?php echo esc_html( sprintf( __( 'Atualmente: %s códigos postais na tabela auxiliar.', 'sitio-entreajuda' ), number_format_i18n( $n ) ) ); ?></p>

				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
					<input type="hidden" name="action" value="sitio_importar">
					<?php wp_nonce_field( 'sitio_importar' ); ?>
					<input type="file" name="csv" accept=".csv,.txt,text/csv" required>
					<button class="button button-primary"><?php esc_html_e( 'Importar CSV', 'sitio-entreajuda' ); ?></button>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sitio_modelo_csv' ), 'sitio_modelo_csv' ) ); ?>"><?php esc_html_e( 'Descarregar modelo', 'sitio-entreajuda' ); ?></a>
				</form>

				<?php if ( $n ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px" onsubmit="return confirm('<?php echo esc_js( __( 'Apagar todos os códigos postais importados?', 'sitio-entreajuda' ) ); ?>')">
						<input type="hidden" name="action" value="sitio_esvaziar_cps">
						<?php wp_nonce_field( 'sitio_esvaziar_cps' ); ?>
						<button class="button-link" style="color:#DB222A"><?php esc_html_e( 'Esvaziar tabela de códigos postais', 'sitio-entreajuda' ); ?></button>
					</form>
				<?php endif; ?>
			</div>

			<div class="sitio-caixa">
				<h2><?php esc_html_e( 'Definições', 'sitio-entreajuda' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="sitio_opcoes">
					<?php wp_nonce_field( 'sitio_opcoes' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="limite_cps"><?php esc_html_e( 'Códigos postais próximos no feed', 'sitio-entreajuda' ); ?></label></th>
							<td><input type="number" id="limite_cps" name="limite_cps" min="1" max="100" value="<?php echo esc_attr( $o['limite_cps'] ); ?>" class="small-text">
								<p class="description"><?php esc_html_e( 'Inclui o próprio código postal. Padrão: 10.', 'sitio-entreajuda' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Fonte da proximidade', 'sitio-entreajuda' ); ?></th>
							<td>
								<label><input type="radio" name="fonte_proximidade" value="membros" <?php checked( $o['fonte_proximidade'], 'membros' ); ?>> <?php esc_html_e( 'Só códigos postais com membros (recomendado — o feed nunca fica vazio por causa de ruas sem aderentes)', 'sitio-entreajuda' ); ?></label><br>
								<label><input type="radio" name="fonte_proximidade" value="todos" <?php checked( $o['fonte_proximidade'], 'todos' ); ?>> <?php esc_html_e( 'Membros + tabela auxiliar importada (proximidade geográfica mais estrita)', 'sitio-entreajuda' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="limite_hora"><?php esc_html_e( 'Máximo de publicações por hora', 'sitio-entreajuda' ); ?></label></th>
							<td><input type="number" id="limite_hora" name="limite_hora" min="0" max="100" value="<?php echo esc_attr( $o['limite_hora'] ); ?>" class="small-text">
								<p class="description"><?php esc_html_e( 'Por utilizador. 0 = sem limite. Os moderadores não têm limite.', 'sitio-entreajuda' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="dias_expirar"><?php esc_html_e( 'Arquivar automaticamente após', 'sitio-entreajuda' ); ?></label></th>
							<td><input type="number" id="dias_expirar" name="dias_expirar" min="0" max="3650" value="<?php echo esc_attr( $o['dias_expirar'] ); ?>" class="small-text"> <?php esc_html_e( 'dias (0 = nunca)', 'sitio-entreajuda' ); ?></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Modo escuro', 'sitio-entreajuda' ); ?></th>
							<td>
								<label><input type="radio" name="modo_escuro" value="tema" <?php checked( $o['modo_escuro'], 'tema' ); ?>> <?php esc_html_e( 'Seguir as cores do tema BuddyBoss', 'sitio-entreajuda' ); ?></label><br>
								<label><input type="radio" name="modo_escuro" value="sistema" <?php checked( $o['modo_escuro'], 'sistema' ); ?>> <?php esc_html_e( 'Seguir o modo claro/escuro do dispositivo', 'sitio-entreajuda' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Desinstalação', 'sitio-entreajuda' ); ?></th>
							<td><label><input type="checkbox" name="apagar_dados" value="1" <?php checked( $o['apagar_dados'], 1 ); ?>> <?php esc_html_e( 'Apagar tabelas e dados ao desinstalar o plugin', 'sitio-entreajuda' ); ?></label></td>
						</tr>
					</table>
					<p><button class="button button-primary"><?php esc_html_e( 'Guardar definições', 'sitio-entreajuda' ); ?></button></p>
				</form>
			</div>
		</div>
		<?php
	}

	public static function acao_importar() {
		self::exigir( 'sitio_importar' );

		if ( empty( $_FILES['csv'] ) || ! isset( $_FILES['csv']['error'], $_FILES['csv']['tmp_name'], $_FILES['csv']['name'], $_FILES['csv']['size'] ) || UPLOAD_ERR_OK !== (int) $_FILES['csv']['error'] ) {
			self::redirecionar( 'sitio-cps', __( 'Falha no envio do ficheiro.', 'sitio-entreajuda' ), 'error' );
		}

		$tmp  = $_FILES['csv']['tmp_name']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$nome = sanitize_file_name( wp_unslash( $_FILES['csv']['name'] ) );
		$ext  = strtolower( pathinfo( $nome, PATHINFO_EXTENSION ) );

		if ( ! is_uploaded_file( $tmp ) || ! in_array( $ext, array( 'csv', 'txt' ), true ) ) {
			self::redirecionar( 'sitio-cps', __( 'Envia um ficheiro .csv válido.', 'sitio-entreajuda' ), 'error' );
		}
		if ( (int) $_FILES['csv']['size'] > 20 * MB_IN_BYTES ) {
			self::redirecionar( 'sitio-cps', __( 'Ficheiro demasiado grande (máx. 20 MB).', 'sitio-entreajuda' ), 'error' );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore
		}

		$r = Sitio_DB::importar_csv( $tmp );

		if ( $r['erros'] ) {
			self::redirecionar( 'sitio-cps', implode( ' ', $r['erros'] ), 'error' );
		}

		self::redirecionar(
			'sitio-cps',
			/* translators: 1: importados, 2: ignorados */
			sprintf( __( 'Importação concluída: %1$s códigos postais importados/atualizados, %2$s linhas ignoradas (fora da Madeira ou inválidas).', 'sitio-entreajuda' ), number_format_i18n( $r['importados'] ), number_format_i18n( $r['ignorados'] ) )
		);
	}

	public static function acao_esvaziar() {
		self::exigir( 'sitio_esvaziar_cps' );
		Sitio_DB::esvaziar_cps();
		self::redirecionar( 'sitio-cps', __( 'Tabela de códigos postais esvaziada.', 'sitio-entreajuda' ) );
	}

	public static function acao_opcoes() {
		self::exigir( 'sitio_opcoes' );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput
		$novo = array(
			'limite_cps'        => max( 1, min( 100, absint( $_POST['limite_cps'] ?? 10 ) ) ),
			'fonte_proximidade' => 'todos' === sanitize_key( wp_unslash( $_POST['fonte_proximidade'] ?? '' ) ) ? 'todos' : 'membros',
			'limite_hora'       => min( 100, absint( $_POST['limite_hora'] ?? 5 ) ),
			'dias_expirar'      => min( 3650, absint( $_POST['dias_expirar'] ?? 60 ) ),
			'modo_escuro'       => 'sistema' === sanitize_key( wp_unslash( $_POST['modo_escuro'] ?? '' ) ) ? 'sistema' : 'tema',
			'apagar_dados'      => empty( $_POST['apagar_dados'] ) ? 0 : 1,
		);
		// phpcs:enable
		update_option( 'sitio_opcoes', $novo, false );
		Sitio_DB::limpar_cache();
		self::redirecionar( 'sitio-cps', __( 'Definições guardadas.', 'sitio-entreajuda' ) );
	}

	/** Descarrega um CSV modelo com alguns exemplos. */
	public static function acao_modelo_csv() {
		self::exigir( 'sitio_modelo_csv' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=sitio-codigos-postais-modelo.csv' );
		echo "\xEF\xBB\xBF"; // BOM para o Excel abrir em UTF-8.
		readfile( SITIO_DIR . 'exemplos/codigos-postais-madeira-exemplo.csv' ); // phpcs:ignore
		exit;
	}
}
