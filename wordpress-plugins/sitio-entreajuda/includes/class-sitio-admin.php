<?php
/**
 * wp-admin: estatísticas, moderação (denúncias), códigos postais
 * (CSV + sincronização com dados abertos) e definições.
 *
 * Moderação: capacidade «sitio_moderar» (administradores e editores).
 * Códigos postais e definições: «manage_options».
 *
 * @package SitioEntreajuda
 */

defined( 'ABSPATH' ) || exit;

class Sitio_Admin {

	const CAP_MOD = 'sitio_moderar';
	const CAP_ADM = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_head', array( __CLASS__, 'estilos' ) );

		add_action( 'admin_post_sitio_importar', array( __CLASS__, 'acao_importar' ) );
		add_action( 'admin_post_sitio_esvaziar_cps', array( __CLASS__, 'acao_esvaziar' ) );
		add_action( 'admin_post_sitio_moderar', array( __CLASS__, 'acao_moderar' ) );
		add_action( 'admin_post_sitio_opcoes', array( __CLASS__, 'acao_opcoes' ) );
		add_action( 'admin_post_sitio_modelo_csv', array( __CLASS__, 'acao_modelo_csv' ) );
		add_action( 'admin_post_sitio_sync', array( __CLASS__, 'acao_sync' ) );
	}

	private static function cap_mod() {
		return current_user_can( self::CAP_MOD ) ? self::CAP_MOD : self::CAP_ADM;
	}

	public static function menu() {
		$n     = Sitio_DB::contar_pendentes();
		$bolha = $n ? ' <span class="awaiting-mod count-' . (int) $n . '"><span class="pending-count">' . (int) $n . '</span></span>' : '';

		add_menu_page( __( 'Sítio - Entreajuda Local', 'sitio-entreajuda' ), __( 'Sítio', 'sitio-entreajuda' ) . $bolha, self::cap_mod(), 'sitio', array( __CLASS__, 'pagina_painel' ), 'dashicons-location-alt', 58 );
		add_submenu_page( 'sitio', __( 'Painel', 'sitio-entreajuda' ), __( 'Painel', 'sitio-entreajuda' ), self::cap_mod(), 'sitio', array( __CLASS__, 'pagina_painel' ) );
		add_submenu_page( 'sitio', __( 'Publicações', 'sitio-entreajuda' ), __( 'Publicações', 'sitio-entreajuda' ) . $bolha, self::cap_mod(), 'sitio-publicacoes', array( __CLASS__, 'pagina_publicacoes' ) );
		add_submenu_page( 'sitio', __( 'Códigos Postais e Definições', 'sitio-entreajuda' ), __( 'Códigos Postais', 'sitio-entreajuda' ), self::CAP_ADM, 'sitio-cps', array( __CLASS__, 'pagina_cps' ) );
	}

	public static function estilos() {
		$ecra = get_current_screen();
		if ( ! $ecra || false === strpos( (string) $ecra->id, 'sitio' ) ) {
			return;
		}
		?>
		<style>
			.sitio-adm{--s-p:#D97757;--s-t:#003952;--s-a:#176FA3;--s-s:#5B6B78;--s-l:#DCE5EC;--s-bg:#F2F6F9}
			.sitio-adm h1{color:var(--s-t)}
			.sitio-adm .sitio-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin:18px 0}
			.sitio-adm .sitio-kpi{background:#fff;border:1px solid var(--s-l);border-radius:15px;padding:16px 18px}
			.sitio-adm .sitio-kpi b{display:block;font-size:28px;line-height:1.1;color:var(--s-t)}
			.sitio-adm .sitio-kpi span{color:var(--s-s)}
			.sitio-adm .sitio-kpi.is-alerta{border-color:#D97757;background:#FFF8F4}
			.sitio-adm .sitio-caixa{background:#fff;border:1px solid var(--s-l);border-radius:15px;padding:18px 20px;margin:0 0 18px;max-width:980px}
			.sitio-adm .sitio-caixa h2{margin-top:0;color:var(--s-t)}
			.sitio-adm .sitio-barras{list-style:none;margin:0;padding:0}
			.sitio-adm .sitio-barras li{display:grid;grid-template-columns:90px 1fr 44px;gap:10px;align-items:center;margin:8px 0}
			.sitio-adm .sitio-barras i{display:block;height:10px;border-radius:10px;background:var(--s-bg);overflow:hidden}
			.sitio-adm .sitio-barras i em{display:block;height:100%;border-radius:10px}
			.sitio-adm .t-dou{background:#14866D}.sitio-adm .t-preciso{background:#D97757}.sitio-adm .t-procuro{background:#176FA3}.sitio-adm .t-troco{background:#7A5AC8}
			.sitio-adm .sitio-tag{display:inline-block;padding:2px 9px;border-radius:20px;color:#fff;font-size:12px;font-weight:600}
			.sitio-adm .sitio-estado{display:inline-block;padding:2px 9px;border-radius:20px;font-size:12px;background:var(--s-bg);color:var(--s-t)}
			.sitio-adm .sitio-estado--oculto{background:#FDECEC;color:#B4161E}.sitio-adm .sitio-estado--reservado{background:#FFF4E0;color:#9A5B00}
			.sitio-adm .sitio-den{color:#B4161E;font-weight:600}
			.sitio-adm .button-primary{background:var(--s-p);border-color:var(--s-p);border-radius:15px}
			.sitio-adm .button-primary:hover,.sitio-adm .button-primary:focus{background:var(--s-t);border-color:var(--s-t)}
			.sitio-adm .estado-concluido{opacity:.6}
			.sitio-adm code{background:var(--s-bg)}
			.sitio-adm .sitio-progresso{height:10px;background:var(--s-bg);border-radius:10px;overflow:hidden;margin:10px 0}
			.sitio-adm .sitio-progresso i{display:block;height:100%;background:var(--s-a)}
			.sitio-adm .sitio-thumb{width:56px;height:56px;object-fit:cover;border-radius:8px;float:right;margin-left:8px}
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

	private static function redirecionar( $pagina, $txt, $tipo = 'success', $extra = array() ) {
		set_transient( 'sitio_msg_' . get_current_user_id(), array( 'txt' => $txt, 'tipo' => $tipo ), 120 );
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $pagina, 'sitio_msg' => 1 ), $extra ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function exigir( $acao, $cap ) {
		if ( ! current_user_can( $cap ) ) {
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
				<div class="sitio-kpi"><b><?php echo esc_html( number_format_i18n( $e['ativas'] ) ); ?></b><span><?php esc_html_e( 'publicações visíveis', 'sitio-entreajuda' ); ?></span></div>
				<div class="sitio-kpi"><b><?php echo esc_html( number_format_i18n( $e['reservadas'] ) ); ?></b><span><?php esc_html_e( 'reservadas', 'sitio-entreajuda' ); ?></span></div>
				<div class="sitio-kpi"><b><?php echo esc_html( number_format_i18n( $e['concluidas'] ) ); ?></b><span><?php esc_html_e( 'concluídas / arquivadas', 'sitio-entreajuda' ); ?></span></div>
				<div class="sitio-kpi"><b><?php echo esc_html( number_format_i18n( $e['ultimos_7d'] ) ); ?></b><span><?php esc_html_e( 'novas nos últimos 7 dias', 'sitio-entreajuda' ); ?></span></div>
				<div class="sitio-kpi<?php echo $e['pendentes'] ? ' is-alerta' : ''; ?>"><b><?php echo esc_html( number_format_i18n( $e['pendentes'] ) ); ?></b><span><?php esc_html_e( 'denunciadas por rever', 'sitio-entreajuda' ); ?></span></div>
				<div class="sitio-kpi"><b><?php echo esc_html( number_format_i18n( $e['com_foto'] ) ); ?></b><span><?php esc_html_e( 'com fotografia', 'sitio-entreajuda' ); ?></span></div>
			</div>

			<div class="sitio-caixa">
				<h2><?php esc_html_e( 'Publicações visíveis por categoria', 'sitio-entreajuda' ); ?></h2>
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

			<div class="sitio-caixa">
				<h2><?php esc_html_e( 'Dados geográficos', 'sitio-entreajuda' ); ?></h2>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: total, 2: com coordenadas, 3: com freguesia */
							__( '%1$s códigos postais · %2$s com coordenadas · %3$s com freguesia.', 'sitio-entreajuda' ),
							number_format_i18n( $e['cps'] ),
							number_format_i18n( $e['cps_geo'] ),
							number_format_i18n( $e['cps_freg'] )
						)
					);
					?>
				</p>
				<?php if ( $e['cps'] && $e['cps_geo'] < $e['cps'] * 0.9 && current_user_can( self::CAP_ADM ) ) : ?>
					<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=sitio-cps#sitio-sync' ) ); ?>"><?php esc_html_e( 'Sincronizar coordenadas (distância real)', 'sitio-entreajuda' ); ?></a></p>
				<?php endif; ?>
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
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=sitio-publicacoes' . ( $e['pendentes'] ? '&estado=denunciadas' : '' ) ) ); ?>"><?php esc_html_e( 'Moderar publicações', 'sitio-entreajuda' ); ?></a>
				<?php if ( current_user_can( self::CAP_ADM ) ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=sitio-cps' ) ); ?>"><?php esc_html_e( 'Códigos postais e definições', 'sitio-entreajuda' ); ?></a>
				<?php endif; ?>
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
		$por     = 25;
		$dados   = Sitio_DB::listar_admin( $pagina, $por, $estado, $pesquisa );
		$paginas = max( 1, (int) ceil( $dados['total'] / $por ) );
		$motivos = Sitio_DB::motivos_por_publicacao( wp_list_pluck( $dados['linhas'], 'id' ) );
		$estados = array(
			'ativo'     => __( 'Ativa', 'sitio-entreajuda' ),
			'reservado' => __( 'Reservada', 'sitio-entreajuda' ),
			'concluido' => __( 'Concluída', 'sitio-entreajuda' ),
			'oculto'    => __( 'Oculta', 'sitio-entreajuda' ),
		);
		?>
		<div class="wrap sitio-adm">
			<h1><?php esc_html_e( 'Publicações do Sítio', 'sitio-entreajuda' ); ?></h1>
			<?php self::aviso(); ?>

			<form method="get" style="margin:12px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:center">
				<input type="hidden" name="page" value="sitio-publicacoes">
				<select name="estado">
					<option value=""><?php esc_html_e( 'Todos os estados', 'sitio-entreajuda' ); ?></option>
					<option value="denunciadas" <?php selected( $estado, 'denunciadas' ); ?>><?php esc_html_e( 'Denunciadas (por rever)', 'sitio-entreajuda' ); ?></option>
					<?php foreach ( $estados as $k => $r ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $estado, $k ); ?>><?php echo esc_html( $r ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="search" name="s" value="<?php echo esc_attr( $pesquisa ); ?>" placeholder="<?php esc_attr_e( 'Pesquisar título, texto ou nome', 'sitio-entreajuda' ); ?>">
				<button class="button"><?php esc_html_e( 'Filtrar', 'sitio-entreajuda' ); ?></button>
				<span style="color:#5B6B78"><?php echo esc_html( sprintf( _n( '%s publicação', '%s publicações', $dados['total'], 'sitio-entreajuda' ), number_format_i18n( $dados['total'] ) ) ); ?></span>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="sitio_moderar">
				<input type="hidden" name="voltar" value="<?php echo esc_attr( $estado ); ?>">
				<?php wp_nonce_field( 'sitio_moderar' ); ?>

				<div style="margin:0 0 8px;display:flex;gap:8px">
					<select name="operacao">
						<option value="aprovar"><?php esc_html_e( 'Aprovar (limpar denúncias e repor)', 'sitio-entreajuda' ); ?></option>
						<option value="ocultar"><?php esc_html_e( 'Ocultar', 'sitio-entreajuda' ); ?></option>
						<option value="apagar"><?php esc_html_e( 'Remover definitivamente (spam)', 'sitio-entreajuda' ); ?></option>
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
								<?php if ( $l->foto_id ) : ?>
									<a href="<?php echo esc_url( (string) wp_get_attachment_url( (int) $l->foto_id ) ); ?>" target="_blank"><?php echo wp_get_attachment_image( (int) $l->foto_id, 'thumbnail', false, array( 'class' => 'sitio-thumb' ) ); ?></a>
								<?php endif; ?>
								<span class="sitio-tag t-<?php echo esc_attr( $l->tipo ); ?>"><?php echo esc_html( Sitio_DB::TIPOS[ $l->tipo ] ?? $l->tipo ); ?></span>
								<strong><?php echo esc_html( $l->titulo ); ?></strong><br>
								<span style="color:#5B6B78"><?php echo esc_html( $l->frase ); ?></span>
								<?php if ( (int) $l->denuncias > 0 ) : ?>
									<br><span class="sitio-den">
										<?php
										/* translators: 1: nº, 2: motivos */
										echo esc_html( sprintf( _n( '%1$d denúncia: %2$s', '%1$d denúncias: %2$s', (int) $l->denuncias, 'sitio-entreajuda' ), (int) $l->denuncias, implode( ', ', $motivos[ (int) $l->id ] ?? array() ) ) );
										?>
									</span>
								<?php endif; ?>
							</td>
							<td>
								<?php echo esc_html( $l->nome_sitio ? $l->nome_sitio : '—' ); ?><br>
								<?php if ( $user ) : ?>
									<a href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>"><?php echo esc_html( $user->user_login ); ?></a>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( $l->localidade ? $l->localidade : '—' ); ?><br><code><?php echo esc_html( $l->codigo_postal ? $l->codigo_postal : Sitio_DB::int_para_cp( $l->cp_numerico ) ); ?></code></td>
							<td><?php echo esc_html( get_date_from_gmt( $l->data_criacao, 'd/m/Y H:i' ) ); ?></td>
							<td><span class="sitio-estado sitio-estado--<?php echo esc_attr( $l->estado ); ?>"><?php echo esc_html( $estados[ $l->estado ] ?? $l->estado ); ?></span></td>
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
		self::exigir( 'sitio_moderar', self::cap_mod() );
		$ids    = isset( $_POST['ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) ) : array();
		$op     = isset( $_POST['operacao'] ) ? sanitize_key( wp_unslash( $_POST['operacao'] ) ) : '';
		$voltar = isset( $_POST['voltar'] ) ? sanitize_key( wp_unslash( $_POST['voltar'] ) ) : '';
		$extra  = $voltar ? array( 'estado' => $voltar ) : array();

		if ( ! $ids ) {
			self::redirecionar( 'sitio-publicacoes', __( 'Nenhuma publicação selecionada.', 'sitio-entreajuda' ), 'warning', $extra );
		}

		foreach ( $ids as $id ) {
			switch ( $op ) {
				case 'apagar':
					Sitio_DB::apagar_publicacao( $id );
					break;
				case 'aprovar':
					Sitio_DB::aprovar( $id );
					break;
				case 'ocultar':
					Sitio_DB::set_estado( $id, 'oculto' );
					break;
				case 'concluir':
					Sitio_DB::set_estado( $id, 'concluido' );
					break;
				case 'reativar':
					Sitio_DB::set_estado( $id, 'ativo' );
					break;
			}
		}

		/* translators: %d: nº de publicações */
		self::redirecionar( 'sitio-publicacoes', sprintf( __( '%d publicação(ões) atualizada(s).', 'sitio-entreajuda' ), count( $ids ) ), 'success', $extra );
	}

	/* ---------------------------------------------------------------------
	 * Códigos postais + sincronização + definições.
	 * ------------------------------------------------------------------ */

	public static function pagina_cps() {
		$o    = sitio_opcao();
		$e    = Sitio_DB::estatisticas();
		$sync = Sitio_Sync::estado();
		$corr = Sitio_Sync::a_correr();
		$pct  = $sync['total'] ? min( 100, round( $sync['feitos'] / $sync['total'] * 100 ) ) : 0;
		?>
		<div class="wrap sitio-adm">
			<h1><?php esc_html_e( 'Códigos Postais e Definições', 'sitio-entreajuda' ); ?></h1>
			<?php self::aviso(); ?>

			<div class="sitio-caixa" id="sitio-sync">
				<h2><?php esc_html_e( 'Sincronizar com dados abertos', 'sitio-entreajuda' ); ?></h2>
				<p><?php esc_html_e( 'Atualiza os códigos postais da Madeira (CTT), as coordenadas de cada código (moradas do INE) e a freguesia (limites oficiais CAOP/DGT), via geoapi.pt. Corre em segundo plano por lotes. Sem «refazer», só acrescenta códigos novos e preenche dados em falta — nada do que existe é apagado.', 'sitio-entreajuda' ); ?></p>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: total, 2: com coordenadas, 3: com freguesia */
							__( 'Estado atual: %1$s códigos postais · %2$s com coordenadas · %3$s com freguesia.', 'sitio-entreajuda' ),
							number_format_i18n( $e['cps'] ),
							number_format_i18n( $e['cps_geo'] ),
							number_format_i18n( $e['cps_freg'] )
						)
					);
					?>
				</p>
				<?php if ( $sync['etapa'] ) : ?>
					<p><strong><?php esc_html_e( 'Última sincronização:', 'sitio-entreajuda' ); ?></strong> <?php echo esc_html( $sync['msg'] ); ?></p>
					<?php if ( $corr && 'geo' === $sync['etapa'] ) : ?>
						<div class="sitio-progresso"><i style="width:<?php echo esc_attr( $pct ); ?>%"></i></div>
					<?php endif; ?>
				<?php endif; ?>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
					<input type="hidden" name="action" value="sitio_sync">
					<?php wp_nonce_field( 'sitio_sync' ); ?>
					<?php if ( $corr ) : ?>
						<button class="button button-primary" name="op" value="passo"><?php esc_html_e( 'Processar um lote agora', 'sitio-entreajuda' ); ?></button>
						<button class="button" name="op" value="cancelar"><?php esc_html_e( 'Cancelar', 'sitio-entreajuda' ); ?></button>
						<span class="description"><?php esc_html_e( 'A sincronização continua sozinha (WP-Cron). Recarrega a página para ver o progresso.', 'sitio-entreajuda' ); ?></span>
					<?php else : ?>
						<button class="button button-primary" name="op" value="iniciar"><?php esc_html_e( 'Sincronizar agora', 'sitio-entreajuda' ); ?></button>
						<label><input type="checkbox" name="refazer" value="1"> <?php esc_html_e( 'Refazer tudo (recalcula coordenadas e freguesias existentes)', 'sitio-entreajuda' ); ?></label>
					<?php endif; ?>
				</form>
				<p class="description"><?php esc_html_e( 'Fontes: CTT (base republicada em github.com/centraldedados/codigos_postais), INE e DGT/CAOP através de geoapi.pt.', 'sitio-entreajuda' ); ?></p>
			</div>

			<div class="sitio-caixa">
				<h2><?php esc_html_e( 'Importar códigos postais (CSV)', 'sitio-entreajuda' ); ?></h2>
				<p>
					<?php esc_html_e( 'Colunas:', 'sitio-entreajuda' ); ?>
					<code>codigo_postal</code>, <code>freguesia</code>, <code>concelho</code>, <code>localidade</code>.
					<?php esc_html_e( 'Separador «;» ou «,», UTF-8 ou Windows-1252. Também aceita o formato CTT com colunas cp4 / cp3. Só são importados CPs entre 9000-000 e 9499-999. Campos vazios no CSV não apagam dados existentes.', 'sitio-entreajuda' ); ?>
				</p>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
					<input type="hidden" name="action" value="sitio_importar">
					<?php wp_nonce_field( 'sitio_importar' ); ?>
					<input type="file" name="csv" accept=".csv,.txt,text/csv" required>
					<button class="button button-primary"><?php esc_html_e( 'Importar CSV', 'sitio-entreajuda' ); ?></button>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sitio_modelo_csv' ), 'sitio_modelo_csv' ) ); ?>"><?php esc_html_e( 'Descarregar modelo', 'sitio-entreajuda' ); ?></a>
				</form>

				<?php if ( $e['cps'] ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px" onsubmit="return confirm('<?php echo esc_js( __( 'Apagar TODOS os códigos postais, coordenadas e freguesias importados? Esta ação não pode ser desfeita.', 'sitio-entreajuda' ) ); ?>')">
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
						<tr><th colspan="2"><h3 style="margin:0"><?php esc_html_e( 'Proximidade', 'sitio-entreajuda' ); ?></h3></th></tr>
						<tr>
							<th scope="row"><label for="limite_cps"><?php esc_html_e( 'Códigos postais próximos no feed', 'sitio-entreajuda' ); ?></label></th>
							<td><input type="number" id="limite_cps" name="limite_cps" min="1" max="100" value="<?php echo esc_attr( $o['limite_cps'] ); ?>" class="small-text">
								<p class="description"><?php esc_html_e( 'Mínimo, incluindo o próprio. Padrão: 10.', 'sitio-entreajuda' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="min_publicacoes"><?php esc_html_e( 'Alargar o raio até haver', 'sitio-entreajuda' ); ?></label></th>
							<td><input type="number" id="min_publicacoes" name="min_publicacoes" min="0" max="100" value="<?php echo esc_attr( $o['min_publicacoes'] ); ?>" class="small-text"> <?php esc_html_e( 'publicações no feed (0 = não alargar)', 'sitio-entreajuda' ); ?></td>
						</tr>
						<tr>
							<th scope="row"><label for="raio_max"><?php esc_html_e( 'Raio máximo', 'sitio-entreajuda' ); ?></label></th>
							<td><input type="number" id="raio_max" name="raio_max" min="1" max="80" value="<?php echo esc_attr( $o['raio_max'] ); ?>" class="small-text"> km</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Fonte da proximidade', 'sitio-entreajuda' ); ?></th>
							<td>
								<label><input type="radio" name="fonte_proximidade" value="membros" <?php checked( $o['fonte_proximidade'], 'membros' ); ?>> <?php esc_html_e( 'Só códigos postais com membros (recomendado)', 'sitio-entreajuda' ); ?></label><br>
								<label><input type="radio" name="fonte_proximidade" value="todos" <?php checked( $o['fonte_proximidade'], 'todos' ); ?>> <?php esc_html_e( 'Todos os códigos postais da tabela (vizinhança geográfica estrita)', 'sitio-entreajuda' ); ?></label>
							</td>
						</tr>

						<tr><th colspan="2"><h3 style="margin:0"><?php esc_html_e( 'Publicações', 'sitio-entreajuda' ); ?></h3></th></tr>
						<tr>
							<th scope="row"><label for="limite_hora"><?php esc_html_e( 'Máximo de publicações por hora', 'sitio-entreajuda' ); ?></label></th>
							<td><input type="number" id="limite_hora" name="limite_hora" min="0" max="100" value="<?php echo esc_attr( $o['limite_hora'] ); ?>" class="small-text">
								<p class="description"><?php esc_html_e( 'Por utilizador. 0 = sem limite. Os moderadores não têm limite.', 'sitio-entreajuda' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="dias_expirar"><?php esc_html_e( 'Arquivar automaticamente após', 'sitio-entreajuda' ); ?></label></th>
							<td><input type="number" id="dias_expirar" name="dias_expirar" min="0" max="3650" value="<?php echo esc_attr( $o['dias_expirar'] ); ?>" class="small-text"> <?php esc_html_e( 'dias sem renovação (0 = nunca)', 'sitio-entreajuda' ); ?></td>
						</tr>
						<tr>
							<th scope="row"><label for="aviso_dias"><?php esc_html_e( 'Avisar o autor', 'sitio-entreajuda' ); ?></label></th>
							<td><input type="number" id="aviso_dias" name="aviso_dias" min="0" max="30" value="<?php echo esc_attr( $o['aviso_dias'] ); ?>" class="small-text"> <?php esc_html_e( 'dias antes de arquivar (0 = não avisar)', 'sitio-entreajuda' ); ?></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Fotografias', 'sitio-entreajuda' ); ?></th>
							<td><label><input type="checkbox" name="fotos" value="1" <?php checked( $o['fotos'], 1 ); ?>> <?php esc_html_e( 'Permitir uma fotografia por publicação', 'sitio-entreajuda' ); ?></label>
								&nbsp; <?php esc_html_e( 'máx.', 'sitio-entreajuda' ); ?> <input type="number" name="foto_max_mb" min="1" max="20" value="<?php echo esc_attr( $o['foto_max_mb'] ); ?>" class="small-text"> MB
								<p class="description"><?php esc_html_e( 'As fotografias são reduzidas a 1600 px e guardadas sem metadados (incluindo GPS).', 'sitio-entreajuda' ); ?></p></td>
						</tr>

						<tr><th colspan="2"><h3 style="margin:0"><?php esc_html_e( 'Privacidade e moderação', 'sitio-entreajuda' ); ?></h3></th></tr>
						<tr>
							<th scope="row"><label for="dias_alterar_cp"><?php esc_html_e( 'Mudança de código postal', 'sitio-entreajuda' ); ?></label></th>
							<td><?php esc_html_e( 'uma vez a cada', 'sitio-entreajuda' ); ?> <input type="number" id="dias_alterar_cp" name="dias_alterar_cp" min="0" max="365" value="<?php echo esc_attr( $o['dias_alterar_cp'] ); ?>" class="small-text"> <?php esc_html_e( 'dias (0 = sem limite)', 'sitio-entreajuda' ); ?></td>
						</tr>
						<tr>
							<th scope="row"><label for="limite_denuncias"><?php esc_html_e( 'Ocultar automaticamente com', 'sitio-entreajuda' ); ?></label></th>
							<td><input type="number" id="limite_denuncias" name="limite_denuncias" min="0" max="50" value="<?php echo esc_attr( $o['limite_denuncias'] ); ?>" class="small-text"> <?php esc_html_e( 'denúncias (0 = nunca)', 'sitio-entreajuda' ); ?></td>
						</tr>
						<tr>
							<th scope="row"><label for="palavras_proibidas"><?php esc_html_e( 'Palavras proibidas', 'sitio-entreajuda' ); ?></label></th>
							<td><textarea id="palavras_proibidas" name="palavras_proibidas" rows="4" cols="40" class="large-text code"><?php echo esc_textarea( $o['palavras_proibidas'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Uma por linha. Ignora maiúsculas e acentos; só bloqueia palavras inteiras.', 'sitio-entreajuda' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="limite_mensagens_hora"><?php esc_html_e( 'Mensagens pelo Sítio', 'sitio-entreajuda' ); ?></label></th>
							<td><input type="number" id="limite_mensagens_hora" name="limite_mensagens_hora" min="0" max="200" value="<?php echo esc_attr( $o['limite_mensagens_hora'] ); ?>" class="small-text"> <?php esc_html_e( 'por hora, por utilizador (0 = sem limite)', 'sitio-entreajuda' ); ?></td>
						</tr>

						<tr><th colspan="2"><h3 style="margin:0"><?php esc_html_e( 'Notificações', 'sitio-entreajuda' ); ?></h3></th></tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Avisar vizinhos (sino) quando há', 'sitio-entreajuda' ); ?></th>
							<td>
								<?php foreach ( Sitio_DB::TIPOS as $k => $r ) : ?>
									<label style="margin-right:12px"><input type="checkbox" name="tipos_notificar[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, (array) $o['tipos_notificar'], true ) ); ?>> <?php echo esc_html( $r ); ?></label>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'Cada membro pode desligar os avisos nas suas preferências.', 'sitio-entreajuda' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Resumo semanal', 'sitio-entreajuda' ); ?></th>
							<td><label><input type="checkbox" name="resumo_semanal" value="1" <?php checked( $o['resumo_semanal'], 1 ); ?>> <?php esc_html_e( 'Enviar ao domingo um e-mail com as novidades da semana (só a quem tem novidades e aceitou)', 'sitio-entreajuda' ); ?></label></td>
						</tr>

						<tr><th colspan="2"><h3 style="margin:0"><?php esc_html_e( 'Aspeto e dados', 'sitio-entreajuda' ); ?></h3></th></tr>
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

	public static function acao_sync() {
		self::exigir( 'sitio_sync', self::CAP_ADM );
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( 'iniciar' === $op ) {
			Sitio_Sync::iniciar( ! empty( $_POST['refazer'] ) );
			Sitio_Sync::passo();
			self::redirecionar( 'sitio-cps', __( 'Sincronização iniciada. Continua em segundo plano.', 'sitio-entreajuda' ) );
		} elseif ( 'passo' === $op ) {
			Sitio_Sync::passo();
			self::redirecionar( 'sitio-cps', Sitio_Sync::estado()['msg'] );
		} elseif ( 'cancelar' === $op ) {
			Sitio_Sync::cancelar();
			self::redirecionar( 'sitio-cps', __( 'Sincronização cancelada. Os dados já obtidos foram mantidos.', 'sitio-entreajuda' ), 'warning' );
		}
		self::redirecionar( 'sitio-cps', __( 'Operação desconhecida.', 'sitio-entreajuda' ), 'error' );
	}

	public static function acao_importar() {
		self::exigir( 'sitio_importar', self::CAP_ADM );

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
		self::exigir( 'sitio_esvaziar_cps', self::CAP_ADM );
		Sitio_DB::esvaziar_cps();
		self::redirecionar( 'sitio-cps', __( 'Tabela de códigos postais esvaziada.', 'sitio-entreajuda' ) );
	}

	public static function acao_opcoes() {
		self::exigir( 'sitio_opcoes', self::CAP_ADM );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput
		$int   = function ( $k, $min, $max, $pad ) {
			return isset( $_POST[ $k ] ) ? max( $min, min( $max, absint( $_POST[ $k ] ) ) ) : $pad;
		};
		$tipos = isset( $_POST['tipos_notificar'] ) ? array_values( array_intersect( array_keys( Sitio_DB::TIPOS ), array_map( 'sanitize_key', (array) wp_unslash( $_POST['tipos_notificar'] ) ) ) ) : array();
		$novo  = array(
			'limite_cps'            => $int( 'limite_cps', 1, 100, 10 ),
			'raio_max'              => $int( 'raio_max', 1, 80, 15 ),
			'min_publicacoes'       => $int( 'min_publicacoes', 0, 100, 5 ),
			'fonte_proximidade'     => 'todos' === sanitize_key( wp_unslash( $_POST['fonte_proximidade'] ?? '' ) ) ? 'todos' : 'membros',
			'limite_hora'           => $int( 'limite_hora', 0, 100, 5 ),
			'dias_expirar'          => $int( 'dias_expirar', 0, 3650, 60 ),
			'aviso_dias'            => $int( 'aviso_dias', 0, 30, 3 ),
			'fotos'                 => empty( $_POST['fotos'] ) ? 0 : 1,
			'foto_max_mb'           => $int( 'foto_max_mb', 1, 20, 8 ),
			'dias_alterar_cp'       => $int( 'dias_alterar_cp', 0, 365, 30 ),
			'limite_denuncias'      => $int( 'limite_denuncias', 0, 50, 3 ),
			'palavras_proibidas'    => sanitize_textarea_field( wp_unslash( $_POST['palavras_proibidas'] ?? '' ) ),
			'limite_mensagens_hora' => $int( 'limite_mensagens_hora', 0, 200, 20 ),
			'tipos_notificar'       => $tipos,
			'resumo_semanal'        => empty( $_POST['resumo_semanal'] ) ? 0 : 1,
			'modo_escuro'           => 'sistema' === sanitize_key( wp_unslash( $_POST['modo_escuro'] ?? '' ) ) ? 'sistema' : 'tema',
			'apagar_dados'          => empty( $_POST['apagar_dados'] ) ? 0 : 1,
		);
		// phpcs:enable
		update_option( 'sitio_opcoes', $novo, false );
		Sitio_DB::limpar_cache();
		self::redirecionar( 'sitio-cps', __( 'Definições guardadas.', 'sitio-entreajuda' ) );
	}

	public static function acao_modelo_csv() {
		self::exigir( 'sitio_modelo_csv', self::CAP_ADM );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=sitio-codigos-postais-modelo.csv' );
		echo "\xEF\xBB\xBF";
		readfile( SITIO_DIR . 'exemplos/codigos-postais-madeira-exemplo.csv' ); // phpcs:ignore
		exit;
	}
}
