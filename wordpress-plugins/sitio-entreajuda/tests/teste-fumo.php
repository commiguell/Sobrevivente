<?php
/**
 * Teste de fumo do Sítio. Corre num prefixo de tabelas temporário e repõe
 * tudo no fim (tabelas, opções e metadados de utilizador).
 *
 * Uso: wp eval-file wp-content/plugins/sitio-entreajuda/tests/teste-fumo.php
 *
 * Não envia mensagens nem notificações reais.
 *
 * @package SitioEntreajuda
 */

defined( 'ABSPATH' ) || exit;
if ( ! defined( 'WP_CLI' ) && ! defined( 'SITIO_TESTE' ) ) {
	return;
}

/**
 * @return array{ok:int, falhas:string[], avisos:string[], info:array}
 */
function sitio_teste_fumo() {
	global $wpdb;

	$r      = array( 'ok' => 0, 'falhas' => array(), 'avisos' => array(), 'info' => array() );
	$check  = function ( $nome, $cond, $extra = '' ) use ( &$r ) {
		if ( $cond ) {
			++$r['ok'];
		} else {
			$r['falhas'][] = $nome . ( '' !== $extra ? ' → ' . ( is_scalar( $extra ) ? $extra : wp_json_encode( $extra ) ) : '' );
		}
	};

	// Recolhe avisos/deprecações do PHP durante o teste.
	set_error_handler(
		function ( $n, $msg, $f, $l ) use ( &$r ) {
			if ( false !== stripos( (string) $f, 'sitio' ) || false !== strpos( (string) $f, 'eval' ) ) {
				$r['avisos'][] = $msg . ' @' . basename( (string) $f ) . ':' . $l;
			}
			return true;
		}
	);

	// Isola o teste: nenhuma notificação real é criada ou apagada.
	foreach ( array( 'sitio_publicacao_criada', 'sitio_publicacao_removida', 'sitio_publicacao_renovada', 'sitio_publicacao_denunciada', 'sitio_membro_guardado', 'sitio_mensagem_enviada' ) as $acao ) {
		remove_all_actions( $acao );
	}

	$prefixo_orig = $wpdb->prefix;
	$dbv_orig     = get_option( 'sitio_db_version', null );
	$uid_orig     = get_current_user_id();

	// Utilizadores reais: um administrador e dois membros sem privilégios.
	$admin = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 );
	$subs  = array_map( 'intval', get_users( array( 'role__not_in' => array( 'administrator', 'editor' ), 'number' => 3, 'fields' => 'ID' ) ) );
	$todos = array_merge( array( $admin ), $subs );
	$metas = array();
	foreach ( $todos as $u ) {
		$metas[ $u ] = array( get_user_meta( $u, 'sitio_cp_alterado_em', true ), get_user_meta( $u, 'sitio_cp_anterior', true ) );
	}

	// Definições de teste (sem tocar na opção real).
	$filtro = function ( $o ) {
		return array_merge(
			(array) $o,
			array(
				'limite_cps' => 3, 'min_publicacoes' => 2, 'raio_max' => 15, 'limite_hora' => 3,
				'dias_alterar_cp' => 30, 'limite_denuncias' => 2, 'palavras_proibidas' => "burlaxpto\nproibido",
				'dias_expirar' => 60, 'aviso_dias' => 3, 'fonte_proximidade' => 'membros',
			)
		);
	};
	add_filter( 'option_sitio_opcoes', $filtro );
	add_filter( 'default_option_sitio_opcoes', $filtro );

	$wpdb->prefix = 'wp_sitiotst_';
	$tabs         = array( 'sitio_denuncias', 'sitio_publicacoes', 'sitio_membros', 'sitio_cps' );
	foreach ( $tabs as $t ) {
		$wpdb->query( 'DROP TABLE IF EXISTS wp_sitiotst_' . $t ); // phpcs:ignore
	}

	try {
		/* ---------- 1. Migração v1.0 → v1.1 sem perda de dados ---------- */
		$wpdb->query( "CREATE TABLE wp_sitiotst_sitio_membros (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, user_id bigint(20) unsigned NOT NULL, nome_sitio varchar(100) NOT NULL DEFAULT '', codigo_postal varchar(8) NOT NULL DEFAULT '', cp_numerico int(11) NOT NULL DEFAULT 0, localidade varchar(100) NOT NULL DEFAULT '', data_adesao datetime NOT NULL DEFAULT '0000-00-00 00:00:00', PRIMARY KEY (id), UNIQUE KEY user_id (user_id), KEY cp_numerico (cp_numerico))" );
		$wpdb->query( "CREATE TABLE wp_sitiotst_sitio_publicacoes (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, user_id bigint(20) unsigned NOT NULL, tipo enum('dou','preciso','procuro','troco') NOT NULL DEFAULT 'dou', titulo varchar(100) NOT NULL DEFAULT '', frase text NOT NULL, cp_numerico int(11) NOT NULL DEFAULT 0, estado enum('ativo','concluido') NOT NULL DEFAULT 'ativo', data_criacao datetime NOT NULL DEFAULT '0000-00-00 00:00:00', PRIMARY KEY (id), KEY user_id (user_id))" );
		$wpdb->query( "CREATE TABLE wp_sitiotst_sitio_cps (codigo_postal varchar(8) NOT NULL, cp_numerico int(11) NOT NULL DEFAULT 0, freguesia varchar(100) NOT NULL DEFAULT '', concelho varchar(100) NOT NULL DEFAULT '', localidade varchar(100) NOT NULL DEFAULT '', PRIMARY KEY (codigo_postal))" );
		$wpdb->query( "INSERT INTO wp_sitiotst_sitio_cps VALUES ('9000-001',9000001,'São Martinho','Funchal','Funchal')" );
		$wpdb->query( $wpdb->prepare( "INSERT INTO wp_sitiotst_sitio_publicacoes (user_id,tipo,titulo,frase,cp_numerico,estado,data_criacao) VALUES (%d,'dou','Antiga','Publicação v1.0',9000001,'ativo',%s)", $subs[0], gmdate( 'Y-m-d H:i:s' ) ) );

		Sitio_DB::instalar();
		$cols_p = $wpdb->get_col( 'DESCRIBE wp_sitiotst_sitio_publicacoes', 0 );
		$cols_c = $wpdb->get_col( 'DESCRIBE wp_sitiotst_sitio_cps', 0 );
		$check( 'migração: tabela de denúncias criada', (bool) $wpdb->get_var( "SHOW TABLES LIKE 'wp_sitiotst_sitio_denuncias'" ) );
		$check( 'migração: novas colunas em publicações', ! array_diff( array( 'foto_id', 'denuncias', 'data_renovacao', 'aviso_expiracao' ), $cols_p ), $cols_p );
		$check( 'migração: lat/lon em cps', ! array_diff( array( 'lat', 'lon', 'geo_estado' ), $cols_c ), $cols_c );
		$check( 'migração: dados preservados (publicação)', 'Antiga' === $wpdb->get_var( 'SELECT titulo FROM wp_sitiotst_sitio_publicacoes WHERE id = 1' ) );
		$check( 'migração: dados preservados (freguesia)', 'São Martinho' === $wpdb->get_var( "SELECT freguesia FROM wp_sitiotst_sitio_cps WHERE codigo_postal = '9000-001'" ) );
		$wpdb->query( "UPDATE wp_sitiotst_sitio_publicacoes SET estado = 'reservado' WHERE id = 1" );
		$check( 'migração: novo estado «reservado» aceite', 'reservado' === $wpdb->get_var( 'SELECT estado FROM wp_sitiotst_sitio_publicacoes WHERE id = 1' ) );
		$wpdb->query( 'DELETE FROM wp_sitiotst_sitio_publicacoes' );

		/* ---------- 2. Códigos postais ---------- */
		$check( 'cp: normaliza', '9000-123' === Sitio_DB::normalizar_cp( '9000 123' ) );
		$check( 'cp: recusa fora da Madeira', false === Sitio_DB::normalizar_cp( '9500-000' ) );
		Sitio_DB::guardar_cp( '9000-001', array( 'freguesia' => '', 'concelho' => '', 'lat' => 32.6500, 'lon' => -16.9200, 'geo_estado' => 1 ) );
		$c = Sitio_DB::get_cp( '9000-001' );
		$check( 'cp: guardar_cp não apaga freguesia', 'São Martinho' === $c->freguesia );
		$check( 'cp: guardar_cp grava coordenadas', abs( (float) $c->lat - 32.65 ) < 0.0001 );

		// Rede de teste à volta do Funchal (~0,5 km entre pontos) + um longe (Porto Santo).
		$pontos = array(
			'9000-002' => array( 32.6505, -16.9205, 'São Martinho' ),
			'9000-003' => array( 32.6550, -16.9250, 'São Martinho' ),
			'9000-004' => array( 32.6600, -16.9300, 'Santo António' ),
			'9000-005' => array( 32.6800, -16.9500, 'Santo António' ),
			'9400-001' => array( 33.0600, -16.3400, 'Porto Santo' ),
		);
		foreach ( $pontos as $cp => $p ) {
			Sitio_DB::guardar_cp( $cp, array( 'freguesia' => $p[2], 'concelho' => '9400-001' === $cp ? 'Porto Santo' : 'Funchal', 'lat' => $p[0], 'lon' => $p[1], 'geo_estado' => 1 ) );
		}

		/* ---------- 3. Adesão e limite de mudança de CP ---------- */
		wp_set_current_user( $subs[0] );
		$m0 = Sitio_Servico::aderir( $subs[0], 'Teste Zero', '9000-001', 1, 1 );
		$check( 'aderir: membro criado', ! is_wp_error( $m0 ) && 'Teste Zero' === $m0->nome_sitio, is_wp_error( $m0 ) ? $m0->get_error_message() : '' );
		$check( 'aderir: zona com freguesia', ! is_wp_error( $m0 ) && 'São Martinho · Funchal' === $m0->localidade, is_wp_error( $m0 ) ? '' : $m0->localidade );
		$mx = Sitio_Servico::aderir( $subs[0], 'Teste Zero', '9000-004', 1, 1 );
		$check( 'aderir: limite de 30 dias para mudar CP', is_wp_error( $mx ) && 'sitio_cp_limite' === $mx->get_error_code() );
		$mn = Sitio_Servico::aderir( $subs[0], 'Novo Nome', '9000-001', 0, 1 );
		$check( 'aderir: mudar só o nome/preferências é permitido', ! is_wp_error( $mn ) && 'Novo Nome' === $mn->nome_sitio && 0 === (int) $mn->notificar );

		wp_set_current_user( $subs[1] );
		Sitio_Servico::aderir( $subs[1], 'Teste Um', '9000-003', 1, 1 );
		wp_set_current_user( $subs[2] ?? $admin );
		Sitio_Servico::aderir( $subs[2] ?? $admin, 'Teste Dois', '9000-005', 1, 1 );
		wp_set_current_user( $admin );
		Sitio_Servico::aderir( $admin, 'Admin Longe', '9400-001', 1, 1 );

		/* ---------- 4. Vizinhança com distância real ---------- */
		$v = Sitio_Geo::vizinhanca( 9000001 );
		$check( 'geo: método por distância', 'geo' === $v['metodo'], $v['metodo'] );
		$check( 'geo: próprio CP primeiro', 9000001 === $v['cps'][0], $v['cps'] );
		$check( 'geo: ordena por distância', array( 9000001, 9000003, 9000005 ) === array_slice( $v['cps'], 0, 3 ), $v['cps'] );
		$check( 'geo: exclui Porto Santo (fora do raio)', ! in_array( 9400001, $v['cps'], true ) );
		$info = Sitio_DB::get_cps_info( array( 9000001, 9000003, 9000005, 9400001 ) );
		$check( 'rótulo: mesma freguesia', 'Na tua freguesia' === Sitio_Geo::rotulo( 9000001, 9000003, $info ) );
		$check( 'rótulo: distância em escalões', 0 === strpos( Sitio_Geo::rotulo( 9000001, 9000005, $info ), 'A menos de' ), Sitio_Geo::rotulo( 9000001, 9000005, $info ) );
		$check( 'rótulo: longe', 'A mais de 10 km' === Sitio_Geo::rotulo( 9000001, 9400001, $info ) );

		/* ---------- 5. Publicar, validar, limites ---------- */
		wp_set_current_user( $subs[0] );
		$e1 = Sitio_Servico::publicar( $subs[0], array( 'tipo' => 'xx', 'titulo' => 'Olá mundo', 'frase' => 'Frase' ) );
		$check( 'publicar: tipo inválido', is_wp_error( $e1 ) );
		$e2 = Sitio_Servico::publicar( $subs[0], array( 'tipo' => 'dou', 'titulo' => 'Isto é proibido', 'frase' => 'Frase ok' ) );
		$check( 'publicar: palavras proibidas', is_wp_error( $e2 ) && 'sitio_palavras' === $e2->get_error_code() );
		$e3 = Sitio_Servico::publicar( $subs[0], array( 'tipo' => 'dou', 'titulo' => 'Proibidões não', 'frase' => 'Palavra parecida passa' ) );
		$check( 'publicar: só bloqueia palavras inteiras', ! is_wp_error( $e3 ), is_wp_error( $e3 ) ? $e3->get_error_message() : '' );
		$p1 = Sitio_Servico::publicar( $subs[0], array( 'tipo' => 'dou', 'titulo' => 'Dou anonas <b>x</b>', 'frase' => 'Maduras.' ) );
		$p2 = Sitio_Servico::publicar( $subs[0], array( 'tipo' => 'preciso', 'titulo' => 'Boleia terça', 'frase' => 'Para o hospital.' ) );
		$e4 = Sitio_Servico::publicar( $subs[0], array( 'tipo' => 'dou', 'titulo' => 'Mais uma', 'frase' => 'Excede o limite.' ) );
		$check( 'publicar: limite por hora', is_wp_error( $e4 ) && 'sitio_limite' === $e4->get_error_code() );
		$check( 'publicar: HTML removido do título', ! is_wp_error( $p1 ) && false === strpos( $p1->titulo, '<b>' ), is_wp_error( $p1 ) ? $p1->get_error_message() : $p1->titulo );

		wp_set_current_user( $subs[1] );
		$p3 = Sitio_Servico::publicar( $subs[1], array( 'tipo' => 'procuro', 'titulo' => 'Canalizador', 'frase' => 'Recomendações?' ) );

		/* ---------- 6. Editar, reservar, renovar, expirar ---------- */
		wp_set_current_user( $subs[1] );
		$x = Sitio_Servico::editar( $subs[1], $p1->id, array( 'tipo' => 'dou', 'titulo' => 'Hack', 'frase' => 'Não devia' ) );
		$check( 'editar: só o autor', is_wp_error( $x ) );
		wp_set_current_user( $subs[0] );
		$ed = Sitio_Servico::editar( $subs[0], $p1->id, array( 'tipo' => 'troco', 'titulo' => 'Troco anonas', 'frase' => 'Por limões.' ) );
		$check( 'editar: autor altera', ! is_wp_error( $ed ) && 'troco' === $ed->tipo && $ed->data_edicao );
		$rs = Sitio_Servico::mudar_estado( $subs[0], $p1->id, 'reservado' );
		$check( 'estado: reservado', ! is_wp_error( $rs ) && 'reservado' === $rs->estado );
		$oc = Sitio_Servico::mudar_estado( $subs[0], $p1->id, 'oculto' );
		$check( 'estado: autor não pode ocultar', is_wp_error( $oc ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE wp_sitiotst_sitio_publicacoes SET data_criacao = %s WHERE id = %d', gmdate( 'Y-m-d H:i:s', time() - 58 * DAY_IN_SECONDS ), $p2->id ) );
		$aexp = wp_list_pluck( Sitio_DB::a_expirar( 3 ), 'id' );
		$check( 'expiração: deteta a expirar em 3 dias', in_array( (string) $p2->id, array_map( 'strval', $aexp ), true ), $aexp );
		Sitio_Servico::renovar( $subs[0], $p2->id );
		$check( 'renovar: deixa de estar a expirar', ! in_array( (string) $p2->id, array_map( 'strval', wp_list_pluck( Sitio_DB::a_expirar( 3 ), 'id' ) ), true ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE wp_sitiotst_sitio_publicacoes SET data_criacao = %s, data_renovacao = NULL WHERE id = %d', gmdate( 'Y-m-d H:i:s', time() - 61 * DAY_IN_SECONDS ), $p2->id ) );
		Sitio_DB::expirar_publicacoes();
		$check( 'expiração: arquiva após 60 dias', 'concluido' === Sitio_DB::get_publicacao( $p2->id )->estado );

		/* ---------- 7. Feed e denúncias ---------- */
		wp_set_current_user( $subs[1] );
		$f = Sitio_Servico::feed( $subs[1] );
		$check( 'feed: inclui reservadas e vizinhos', ! is_wp_error( $f ) && in_array( (string) $p1->id, array_map( 'strval', wp_list_pluck( $f['itens'], 'id' ) ), true ) );
		$check( 'feed: não inclui concluídas', ! in_array( (string) $p2->id, array_map( 'strval', wp_list_pluck( $f['itens'], 'id' ) ), true ) );
		$d0 = Sitio_Servico::denunciar( $subs[1], $p3->id, 'spam' );
		$check( 'denúncia: não pode denunciar a própria', is_wp_error( $d0 ) );
		$d1 = Sitio_Servico::denunciar( $subs[1], $p1->id, 'spam' );
		$check( 'denúncia: registada', 1 === $d1 );
		$check( 'denúncia: duplicada recusada', is_wp_error( Sitio_Servico::denunciar( $subs[1], $p1->id, 'burla' ) ) );
		$f2 = Sitio_Servico::feed( $subs[1] );
		$check( 'denúncia: some do feed de quem denunciou', ! in_array( (string) $p1->id, array_map( 'strval', wp_list_pluck( $f2['itens'], 'id' ) ), true ) );
		wp_set_current_user( $subs[2] ?? $admin );
		Sitio_Servico::denunciar( $subs[2] ?? $admin, $p1->id, 'burla' );
		$check( 'denúncia: oculta ao atingir o limite', 'oculto' === Sitio_DB::get_publicacao( $p1->id )->estado );
		$check( 'denúncia: motivos resumidos', ! empty( Sitio_DB::motivos_por_publicacao( array( $p1->id ) )[ $p1->id ] ) );
		Sitio_DB::aprovar( $p1->id );
		$check( 'moderação: aprovar repõe e limpa', 'ativo' === Sitio_DB::get_publicacao( $p1->id )->estado && 0 === (int) Sitio_DB::get_publicacao( $p1->id )->denuncias );

		/* ---------- 8. Mensagens (só validação — nada é enviado) ---------- */
		wp_set_current_user( $subs[0] );
		$m1 = Sitio_Servico::mensagem( $subs[0], $p1->id, 'Olá' );
		$check( 'mensagem: não envia para si próprio', is_wp_error( $m1 ) );
		wp_set_current_user( $subs[1] );
		$m2 = Sitio_Servico::mensagem( $subs[1], $p1->id, 'x' );
		$check( 'mensagem: texto demasiado curto', is_wp_error( $m2 ) );
		$m3 = Sitio_Servico::mensagem( $subs[1], $p2->id, 'Olá, ainda tens?' );
		$check( 'mensagem: publicação arquivada recusada', is_wp_error( $m3 ) && 'sitio_inexistente' === $m3->get_error_code() );

		/* ---------- 9. Vistas (HTML) ---------- */
		wp_set_current_user( $subs[1] );
		$mb   = Sitio_DB::get_membro( $subs[1] );
		$html = Sitio_BuddyBoss::html( function () use ( $mb ) {
			Sitio_BuddyBoss::render_painel( $mb );
		} );
		$check( 'vista: painel com raio', false !== strpos( $html, 'raio de ~' ), substr( wp_strip_all_tags( $html ), 0, 200 ) );
		$check( 'vista: cartão com rótulo de proximidade', false !== strpos( $html, 'sitio-prox' ) );
		$check( 'vista: escapa HTML', false === strpos( $html, '<b>x</b>' ) );
		$check( 'vista: menu denunciar em cartões alheios', false !== strpos( $html, 'data-sitio-denunciar' ) );
		wp_set_current_user( $subs[0] );
		$h0 = Sitio_BuddyBoss::html( function () use ( $subs ) {
			Sitio_BuddyBoss::render_painel( Sitio_DB::get_membro( $subs[0] ) );
		} );
		$check( 'vista: ações do autor (editar/reservar)', false !== strpos( $h0, 'data-sitio-editar' ) && false !== strpos( $h0, 'data-estado="reservado"' ) );

		/* ---------- 10. REST ---------- */
		add_action( 'rest_api_init', array( 'Sitio_REST', 'rotas' ) );
		$srv = rest_get_server();
		if ( did_action( 'rest_api_init' ) && ! isset( $srv->get_routes()['/sitio/v1/feed'] ) ) {
			Sitio_REST::rotas();
		}
		$rotas = $srv->get_routes();
		$check( 'rest: rotas registadas', isset( $rotas['/sitio/v1/feed'], $rotas['/sitio/v1/eu'], $rotas['/sitio/v1/publicacoes/(?P<id>\d+)/mensagem'] ), array_keys( array_filter( $rotas, function ( $k ) { return 0 === strpos( $k, '/sitio' ); }, ARRAY_FILTER_USE_KEY ) ) );
		if ( isset( $rotas['/sitio/v1/feed'] ) ) {
			wp_set_current_user( $subs[1] );
			$res = rest_do_request( new WP_REST_Request( 'GET', '/sitio/v1/feed' ) );
			$check( 'rest: GET /feed devolve JSON', 200 === $res->get_status() && isset( $res->get_data()['itens'] ), $res->get_status() );
			wp_set_current_user( 0 );
			$res = rest_do_request( new WP_REST_Request( 'GET', '/sitio/v1/feed' ) );
			$check( 'rest: exige sessão', 401 === $res->get_status(), $res->get_status() );
		}

		/* ---------- 11. Notificações e RGPD ---------- */
		Sitio_Notificacoes::registar_componente();
		$check( 'notificações: componente registado', in_array( 'sitio', Sitio_Notificacoes::componentes( array() ), true ) && is_callable( buddypress()->sitio->notification_callback ?? null ) );
		wp_set_current_user( $subs[1] );
		$txt = Sitio_Notificacoes::formatar( 'sitio_nova', $p3->id, $subs[1], 1, 'object' );
		$check( 'notificações: texto formatado', is_array( $txt ) && false !== strpos( $txt['text'], 'Canalizador' ), $txt );
		$u0  = get_userdata( $subs[0] );
		$exp = Sitio_Privacidade::exportar( $u0->user_email );
		$check( 'rgpd: exportação inclui adesão e publicações', count( $exp['data'] ) >= 2, count( $exp['data'] ) );
		$check( 'resumo: ligação de cancelamento assinada', false !== strpos( Sitio_Notificacoes::link_cancelar( $subs[0] ), 'k=' ) );

		/* ---------- 12. Fotografia: limpeza e redução ---------- */
		if ( function_exists( 'imagecreatetruecolor' ) || class_exists( 'Imagick' ) ) {
			$tmp = wp_tempnam( 'sitio-img' );
			if ( class_exists( 'Imagick' ) ) {
				$im = new Imagick();
				$im->newImage( 2400, 1200, new ImagickPixel( '#D97757' ) );
				$im->setImageFormat( 'jpeg' );
				$im->setImageProperty( 'comment', 'GPS teste' );
				$im->writeImage( $tmp );
			} else {
				$g = imagecreatetruecolor( 2400, 1200 );
				imagejpeg( $g, $tmp );
			}
			$m = new ReflectionMethod( 'Sitio_Servico', 'limpar_imagem' );
			if ( PHP_VERSION_ID < 80100 ) {
				$m->setAccessible( true );
			}
			$m->invoke( null, $tmp, 'image/jpeg' );
			$tam = getimagesize( $tmp );
			$check( 'foto: reduzida a 1600 px', $tam && 1600 === (int) $tam[0], $tam ? $tam[0] . 'x' . $tam[1] : 'erro' );
			$check( 'foto: metadados removidos', false === strpos( (string) file_get_contents( $tmp ), 'GPS teste' ) );
			@unlink( $tmp ); // phpcs:ignore
		}

		/* ---------- 13. Sair e apagar dados ---------- */
		Sitio_DB::sair( $subs[0] );
		$check( 'sair: remove adesão e arquiva', ! Sitio_DB::get_membro( $subs[0] ) && 'concluido' === Sitio_DB::get_publicacao( $p1->id )->estado );
		Sitio_DB::apagar_dados_utilizador( $subs[1] );
		$check( 'rgpd: apagar remove publicações', ! Sitio_DB::get_publicacao( $p3->id ) );

		$r['info']['vizinhanca'] = $v;
	} catch ( Throwable $t ) {
		$r['falhas'][] = 'EXCEÇÃO: ' . $t->getMessage() . ' @' . basename( $t->getFile() ) . ':' . $t->getLine();
	}

	/* ---------- Limpeza ---------- */
	// Remove também tabelas que outros plugins criem com o prefixo temporário.
	foreach ( (array) $wpdb->get_col( "SHOW TABLES LIKE 'wp\\_sitiotst\\_%'" ) as $t ) {
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $t ) . '`' ); // phpcs:ignore
	}
	$wpdb->prefix = $prefixo_orig;
	remove_filter( 'option_sitio_opcoes', $filtro );
	remove_filter( 'default_option_sitio_opcoes', $filtro );
	null === $dbv_orig ? delete_option( 'sitio_db_version' ) : update_option( 'sitio_db_version', $dbv_orig, false );
	foreach ( $metas as $u => $mm ) {
		'' === $mm[0] ? delete_user_meta( $u, 'sitio_cp_alterado_em' ) : update_user_meta( $u, 'sitio_cp_alterado_em', $mm[0] );
		'' === $mm[1] ? delete_user_meta( $u, 'sitio_cp_anterior' ) : update_user_meta( $u, 'sitio_cp_anterior', $mm[1] );
		delete_transient( 'sitio_msgs_' . $u );
	}
	wp_clear_scheduled_hook( 'sitio_notificar_publicacao' );
	wp_set_current_user( $uid_orig );
	restore_error_handler();
	$r['info']['tabelas_restantes'] = $wpdb->get_col( "SHOW TABLES LIKE 'wp_sitiotst_%'" );

	return $r;
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	$sitio_r = sitio_teste_fumo();
	WP_CLI::log( sprintf( '%d verificações OK, %d falhas, %d avisos PHP', $sitio_r['ok'], count( $sitio_r['falhas'] ), count( $sitio_r['avisos'] ) ) );
	foreach ( array_merge( $sitio_r['falhas'], $sitio_r['avisos'] ) as $sitio_l ) {
		WP_CLI::log( ' - ' . $sitio_l );
	}
}
