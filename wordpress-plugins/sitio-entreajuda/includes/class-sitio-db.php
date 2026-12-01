<?php
/**
 * Camada de dados: tabelas, queries, códigos postais, denúncias e
 * importador CSV.
 *
 * Todas as queries com valores externos passam por $wpdb->prepare().
 * As atualizações de esquema são aditivas (dbDelta): nunca apagam dados.
 *
 * @package SitioEntreajuda
 */

defined( 'ABSPATH' ) || exit;

class Sitio_DB {

	/** Tipos de publicação aceites (chave => rótulo). */
	const TIPOS = array(
		'dou'     => 'Dou',
		'preciso' => 'Preciso',
		'procuro' => 'Procuro',
		'troco'   => 'Troco',
	);

	/** Estados que aparecem no feed. */
	const VISIVEIS = array( 'ativo', 'reservado' );

	/** Todos os estados. */
	const ESTADOS = array( 'ativo', 'reservado', 'concluido', 'oculto' );

	/** Motivos de denúncia. */
	const MOTIVOS = array(
		'spam'     => 'Spam ou publicidade',
		'ofensivo' => 'Conteúdo ofensivo',
		'burla'    => 'Possível burla',
		'outro'    => 'Outro motivo',
	);

	/** Limites de texto. */
	const MAX_TITULO = 80;
	const MAX_FRASE  = 280;
	const MAX_NOME   = 60;
	const MAX_MSG    = 1000;

	/** Gama de códigos postais da Região Autónoma da Madeira. */
	const CP4_MIN = 9000;
	const CP4_MAX = 9499;

	/* ---------------------------------------------------------------------
	 * Nomes de tabelas.
	 * ------------------------------------------------------------------ */

	public static function t_membros() {
		global $wpdb;
		return $wpdb->prefix . 'sitio_membros';
	}

	public static function t_publicacoes() {
		global $wpdb;
		return $wpdb->prefix . 'sitio_publicacoes';
	}

	/** Tabela auxiliar com os CPs da Madeira (CTT + coordenadas + freguesia). */
	public static function t_cps() {
		global $wpdb;
		return $wpdb->prefix . 'sitio_cps';
	}

	public static function t_denuncias() {
		global $wpdb;
		return $wpdb->prefix . 'sitio_denuncias';
	}

	/* ---------------------------------------------------------------------
	 * Instalação / atualização (dbDelta — só acrescenta).
	 * ------------------------------------------------------------------ */

	public static function instalar() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$m       = self::t_membros();
		$p       = self::t_publicacoes();
		$c       = self::t_cps();
		$d       = self::t_denuncias();

		// Nota: o dbDelta exige um campo por linha e dois espaços após PRIMARY KEY.
		dbDelta( "CREATE TABLE {$m} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  nome_sitio varchar(100) NOT NULL DEFAULT '',
  codigo_postal varchar(8) NOT NULL DEFAULT '',
  cp_numerico int(11) NOT NULL DEFAULT 0,
  localidade varchar(100) NOT NULL DEFAULT '',
  notificar tinyint(1) NOT NULL DEFAULT 1,
  resumo tinyint(1) NOT NULL DEFAULT 1,
  data_adesao datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  UNIQUE KEY user_id (user_id),
  KEY cp_numerico (cp_numerico)
) {$charset};" );

		dbDelta( "CREATE TABLE {$p} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  tipo enum('dou','preciso','procuro','troco') NOT NULL DEFAULT 'dou',
  titulo varchar(100) NOT NULL DEFAULT '',
  frase text NOT NULL,
  foto_id bigint(20) unsigned NOT NULL DEFAULT 0,
  cp_numerico int(11) NOT NULL DEFAULT 0,
  estado enum('ativo','reservado','concluido','oculto') NOT NULL DEFAULT 'ativo',
  denuncias smallint(5) unsigned NOT NULL DEFAULT 0,
  aviso_expiracao tinyint(1) NOT NULL DEFAULT 0,
  data_criacao datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  data_renovacao datetime DEFAULT NULL,
  data_edicao datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY user_id (user_id),
  KEY cp_numerico (cp_numerico),
  KEY data_criacao (data_criacao),
  KEY feed (estado,cp_numerico,data_criacao)
) {$charset};" );

		dbDelta( "CREATE TABLE {$c} (
  codigo_postal varchar(8) NOT NULL,
  cp_numerico int(11) NOT NULL DEFAULT 0,
  freguesia varchar(100) NOT NULL DEFAULT '',
  concelho varchar(100) NOT NULL DEFAULT '',
  localidade varchar(100) NOT NULL DEFAULT '',
  lat decimal(9,6) DEFAULT NULL,
  lon decimal(9,6) DEFAULT NULL,
  geo_estado tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (codigo_postal),
  KEY cp_numerico (cp_numerico),
  KEY geo (lat,lon)
) {$charset};" );

		dbDelta( "CREATE TABLE {$d} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  publicacao_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  motivo varchar(20) NOT NULL DEFAULT 'outro',
  data datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  UNIQUE KEY pub_user (publicacao_id,user_id),
  KEY user_id (user_id)
) {$charset};" );

		// Capacidade de moderação (administradores e editores).
		foreach ( array( 'administrator', 'editor' ) as $papel ) {
			$r = get_role( $papel );
			if ( $r && ! $r->has_cap( 'sitio_moderar' ) ) {
				$r->add_cap( 'sitio_moderar' );
			}
		}

		update_option( 'sitio_db_version', SITIO_DB_VERSION, false );
	}

	/* ---------------------------------------------------------------------
	 * Códigos postais.
	 * ------------------------------------------------------------------ */

	/**
	 * Valida e normaliza um CP da Madeira para o formato "9XXX-XXX".
	 *
	 * @param string $cp Valor introduzido (aceita "9000123", "9000-123", "9000 123").
	 * @return string|false
	 */
	public static function normalizar_cp( $cp ) {
		$cp = preg_replace( '/[^0-9]/', '', (string) $cp );
		if ( ! preg_match( '/^(9\d{3})(\d{3})$/', $cp, $m ) ) {
			return false;
		}
		$cp4 = (int) $m[1];
		if ( $cp4 < self::CP4_MIN || $cp4 > self::CP4_MAX ) {
			return false;
		}
		return $m[1] . '-' . $m[2];
	}

	/** "9000-123" => 9000123. */
	public static function cp_para_int( $cp ) {
		return (int) preg_replace( '/[^0-9]/', '', (string) $cp );
	}

	/** 9000123 => "9000-123". */
	public static function int_para_cp( $n ) {
		$n = str_pad( (string) (int) $n, 7, '0', STR_PAD_LEFT );
		return substr( $n, 0, 4 ) . '-' . substr( $n, 4 );
	}

	/**
	 * Concelho aproximado pelo prefixo de 4 dígitos (só usado quando o CP
	 * não existe na tabela auxiliar).
	 */
	public static function concelho_por_prefixo( $cp_numerico ) {
		$cp4   = (int) floor( $cp_numerico / 1000 );
		$gamas = array(
			array( 9000, 9099, 'Funchal' ),
			array( 9100, 9199, 'Santa Cruz' ),
			array( 9200, 9229, 'Machico' ),
			array( 9230, 9239, 'Santana' ),
			array( 9240, 9269, 'São Vicente' ),
			array( 9270, 9299, 'Porto Moniz' ),
			array( 9300, 9349, 'Câmara de Lobos' ),
			array( 9350, 9359, 'Ribeira Brava' ),
			array( 9360, 9369, 'Ponta do Sol' ),
			array( 9370, 9399, 'Calheta' ),
			array( 9400, 9499, 'Porto Santo' ),
		);
		foreach ( $gamas as $g ) {
			if ( $cp4 >= $g[0] && $cp4 <= $g[1] ) {
				return $g[2];
			}
		}
		return 'Madeira';
	}

	/** Linha da tabela auxiliar para um CP ("9XXX-XXX") ou null. */
	public static function get_cp( $cp ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . self::t_cps() . ' WHERE codigo_postal = %s', $cp )
		);
	}

	/**
	 * Informação (freguesia, coordenadas) de vários CPs numéricos.
	 *
	 * @param int[] $cps CPs numéricos.
	 * @return array<int,object>
	 */
	public static function get_cps_info( array $cps ) {
		global $wpdb;
		$cps = array_values( array_unique( array_filter( array_map( 'intval', $cps ) ) ) );
		if ( ! $cps ) {
			return array();
		}
		$marc = implode( ',', array_fill( 0, count( $cps ), '%d' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT cp_numerico, freguesia, concelho, localidade, lat, lon FROM ' . self::t_cps() . " WHERE cp_numerico IN ({$marc})", $cps ) ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->cp_numerico ] = $r;
		}
		return $out;
	}

	/**
	 * Insere/atualiza um CP sem apagar informação existente (campos vazios
	 * nunca substituem campos preenchidos).
	 */
	public static function guardar_cp( $cp, $dados ) {
		global $wpdb;
		$d = wp_parse_args(
			$dados,
			array( 'freguesia' => '', 'concelho' => '', 'localidade' => '', 'lat' => null, 'lon' => null, 'geo_estado' => 0 )
		);
		$lat = null === $d['lat'] ? 'NULL' : $wpdb->prepare( '%f', $d['lat'] );
		$lon = null === $d['lon'] ? 'NULL' : $wpdb->prepare( '%f', $d['lon'] );

		$sql = $wpdb->prepare(
			'INSERT INTO ' . self::t_cps() . ' (codigo_postal, cp_numerico, freguesia, concelho, localidade, lat, lon, geo_estado) VALUES (%s, %d, %s, %s, %s, ' . $lat . ', ' . $lon . ', %d)
			ON DUPLICATE KEY UPDATE
				freguesia  = IF(VALUES(freguesia) <> \'\', VALUES(freguesia), freguesia),
				concelho   = IF(VALUES(concelho) <> \'\', VALUES(concelho), concelho),
				localidade = IF(VALUES(localidade) <> \'\', VALUES(localidade), localidade),
				lat        = IFNULL(VALUES(lat), lat),
				lon        = IFNULL(VALUES(lon), lon),
				geo_estado = GREATEST(geo_estado, VALUES(geo_estado))',
			$cp,
			self::cp_para_int( $cp ),
			mb_substr( (string) $d['freguesia'], 0, 100 ),
			mb_substr( (string) $d['concelho'], 0, 100 ),
			mb_substr( (string) $d['localidade'], 0, 100 ),
			(int) $d['geo_estado']
		);
		return false !== $wpdb->query( $sql ); // phpcs:ignore
	}

	/**
	 * Nome do Sítio a mostrar para um CP: "Freguesia · Concelho" quando
	 * existir na tabela auxiliar; senão, o concelho aproximado.
	 */
	public static function nome_localidade( $cp ) {
		$linha = self::get_cp( $cp );

		if ( $linha ) {
			$zona     = $linha->freguesia ? $linha->freguesia : $linha->localidade;
			$concelho = $linha->concelho;
			if ( $zona && $concelho && 0 !== strcasecmp( $zona, $concelho ) ) {
				return $zona . ' · ' . $concelho;
			}
			if ( $zona || $concelho ) {
				return $zona ? $zona : $concelho;
			}
		}

		return self::concelho_por_prefixo( self::cp_para_int( $cp ) );
	}

	/**
	 * CPs próximos (incluindo o próprio). Usa distância real quando há
	 * coordenadas (ver Sitio_Geo) e, em alternativa, a diferença numérica.
	 * Mantém o filtro "sitio_codigos_postais_proximos".
	 *
	 * @param int $cp_numerico Ex.: 9000123.
	 * @param int $limite      Nº mínimo de CPs (padrão: definição do plugin).
	 * @return int[]
	 */
	public static function get_proximos_cps( $cp_numerico, $limite = 0 ) {
		$v = Sitio_Geo::vizinhanca( (int) $cp_numerico, (int) $limite );
		return $v['cps'];
	}

	/**
	 * Método numérico (v1.0): os N CPs com aderentes mais próximos dentro do
	 * mesmo prefixo de 4 dígitos. Usado quando não há coordenadas.
	 *
	 * @return int[]
	 */
	public static function proximos_numerico( $cp_numerico, $limite ) {
		global $wpdb;

		$cp_numerico = (int) $cp_numerico;
		$min         = (int) floor( $cp_numerico / 1000 ) * 1000;
		$max         = $min + 999;

		if ( 'todos' === sitio_opcao( 'fonte_proximidade' ) ) {
			$sql = $wpdb->prepare(
				'SELECT cp FROM (
					SELECT DISTINCT cp_numerico AS cp FROM ' . self::t_membros() . ' WHERE cp_numerico BETWEEN %d AND %d
					UNION
					SELECT cp_numerico AS cp FROM ' . self::t_cps() . ' WHERE cp_numerico BETWEEN %d AND %d
				) t
				ORDER BY ABS(cp - %d) ASC, cp ASC
				LIMIT %d',
				$min, $max, $min, $max, $cp_numerico, $limite
			);
		} else {
			$sql = $wpdb->prepare(
				'SELECT DISTINCT cp_numerico AS cp FROM ' . self::t_membros() . '
				WHERE cp_numerico BETWEEN %d AND %d
				ORDER BY ABS(cp_numerico - %d) ASC, cp_numerico ASC
				LIMIT %d',
				$min, $max, $cp_numerico, $limite
			);
		}

		$lista = array_map( 'intval', (array) $wpdb->get_col( $sql ) ); // phpcs:ignore

		if ( ! in_array( $cp_numerico, $lista, true ) ) {
			array_unshift( $lista, $cp_numerico );
			$lista = array_slice( $lista, 0, $limite );
		}
		return $lista;
	}

	/** Nº de publicações visíveis por CP (para alargar o raio automaticamente). */
	public static function contar_visiveis_por_cp( array $cps ) {
		global $wpdb;
		$cps = array_values( array_filter( array_map( 'intval', $cps ) ) );
		if ( ! $cps ) {
			return array();
		}
		$marc = implode( ',', array_fill( 0, count( $cps ), '%d' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT cp_numerico, COUNT(*) n FROM ' . self::t_publicacoes() . " WHERE estado IN ('ativo','reservado') AND cp_numerico IN ({$marc}) GROUP BY cp_numerico", $cps ) ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->cp_numerico ] = (int) $r->n;
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Membros.
	 * ------------------------------------------------------------------ */

	public static function get_membro( $user_id ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . self::t_membros() . ' WHERE user_id = %d', (int) $user_id )
		);
	}

	/**
	 * Cria ou atualiza a adesão de um utilizador.
	 *
	 * @param int        $user_id Utilizador.
	 * @param string     $nome    Nome de exibição no Sítio.
	 * @param string     $cp      CP já normalizado ("9XXX-XXX").
	 * @param array|null $prefs   ['notificar'=>0|1, 'resumo'=>0|1] (null mantém).
	 * @return object|false Linha do membro.
	 */
	public static function guardar_membro( $user_id, $nome, $cp, $prefs = null ) {
		global $wpdb;

		$user_id    = (int) $user_id;
		$cp_num     = self::cp_para_int( $cp );
		$localidade = self::nome_localidade( $cp );
		$existe     = self::get_membro( $user_id );

		$dados   = array(
			'nome_sitio'    => $nome,
			'codigo_postal' => $cp,
			'cp_numerico'   => $cp_num,
			'localidade'    => mb_substr( $localidade, 0, 100 ),
		);
		$formato = array( '%s', '%s', '%d', '%s' );

		if ( is_array( $prefs ) ) {
			$dados['notificar'] = empty( $prefs['notificar'] ) ? 0 : 1;
			$dados['resumo']    = empty( $prefs['resumo'] ) ? 0 : 1;
			$formato[]          = '%d';
			$formato[]          = '%d';
		}

		if ( $existe ) {
			$ok = $wpdb->update( self::t_membros(), $dados, array( 'user_id' => $user_id ), $formato, array( '%d' ) );

			// As publicações visíveis acompanham a nova zona do autor.
			if ( (int) $existe->cp_numerico !== $cp_num ) {
				$wpdb->query(
					$wpdb->prepare(
						'UPDATE ' . self::t_publicacoes() . " SET cp_numerico = %d WHERE user_id = %d AND estado IN ('ativo','reservado')",
						$cp_num,
						$user_id
					)
				);
			}
		} else {
			$dados['user_id']     = $user_id;
			$dados['data_adesao'] = current_time( 'mysql', true );
			$formato[]            = '%d';
			$formato[]            = '%s';
			$ok                   = $wpdb->insert( self::t_membros(), $dados, $formato );
		}

		if ( false === $ok ) {
			return false;
		}

		self::limpar_cache();
		do_action( 'sitio_membro_guardado', $user_id, $cp, (bool) $existe );

		return self::get_membro( $user_id );
	}

	/** Atualiza só as preferências de notificação. */
	public static function set_prefs( $user_id, $notificar, $resumo ) {
		global $wpdb;
		return false !== $wpdb->update(
			self::t_membros(),
			array( 'notificar' => $notificar ? 1 : 0, 'resumo' => $resumo ? 1 : 0 ),
			array( 'user_id' => (int) $user_id ),
			array( '%d', '%d' ),
			array( '%d' )
		);
	}

	/** Sair do Sítio: remove a adesão e arquiva as publicações. */
	public static function sair( $user_id ) {
		global $wpdb;
		$user_id = (int) $user_id;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t_publicacoes() . " SET estado = 'concluido' WHERE user_id = %d AND estado IN ('ativo','reservado')", $user_id ) );
		$wpdb->delete( self::t_membros(), array( 'user_id' => $user_id ), array( '%d' ) );
		self::limpar_cache();
	}

	/** Remove todos os dados de um utilizador (conta apagada / RGPD). */
	public static function apagar_dados_utilizador( $user_id ) {
		global $wpdb;
		$user_id = (int) $user_id;
		$ids     = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::t_publicacoes() . ' WHERE user_id = %d', $user_id ) );
		foreach ( (array) $ids as $id ) {
			self::apagar_publicacao( (int) $id );
		}
		$wpdb->delete( self::t_denuncias(), array( 'user_id' => $user_id ), array( '%d' ) );
		$wpdb->delete( self::t_membros(), array( 'user_id' => $user_id ), array( '%d' ) );
		delete_user_meta( $user_id, 'sitio_cp_alterado_em' );
		delete_user_meta( $user_id, 'sitio_cp_anterior' );
		self::limpar_cache();
	}

	/** Lista de membros (para o resumo semanal), por lotes. */
	public static function membros_lote( $depois_de_id, $limite = 50 ) {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM ' . self::t_membros() . ' WHERE id > %d ORDER BY id ASC LIMIT %d', (int) $depois_de_id, (int) $limite )
		);
	}

	/** Membros (ativos nas notificações) com CP numa lista. */
	public static function membros_em_cps( array $cps, $limite = 500 ) {
		global $wpdb;
		$cps = array_values( array_filter( array_map( 'intval', $cps ) ) );
		if ( ! $cps ) {
			return array();
		}
		$marc   = implode( ',', array_fill( 0, count( $cps ), '%d' ) );
		$args   = $cps;
		$args[] = (int) $limite;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t_membros() . " WHERE notificar = 1 AND cp_numerico IN ({$marc}) LIMIT %d", $args ) ); // phpcs:ignore
	}

	/* ---------------------------------------------------------------------
	 * Publicações.
	 * ------------------------------------------------------------------ */

	/**
	 * @return int|false ID da publicação.
	 */
	public static function criar_publicacao( $user_id, $tipo, $titulo, $frase, $cp_numerico, $foto_id = 0 ) {
		global $wpdb;
		$ok = $wpdb->insert(
			self::t_publicacoes(),
			array(
				'user_id'      => (int) $user_id,
				'tipo'         => $tipo,
				'titulo'       => $titulo,
				'frase'        => $frase,
				'foto_id'      => (int) $foto_id,
				'cp_numerico'  => (int) $cp_numerico,
				'estado'       => 'ativo',
				'data_criacao' => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
		);
		if ( ! $ok ) {
			return false;
		}
		$id = (int) $wpdb->insert_id;
		do_action( 'sitio_publicacao_criada', $id, (int) $user_id );
		return $id;
	}

	/** Edita tipo, título, frase e (opcionalmente) a foto. */
	public static function editar_publicacao( $id, $tipo, $titulo, $frase, $foto_id = null ) {
		global $wpdb;
		$dados = array(
			'tipo'        => $tipo,
			'titulo'      => $titulo,
			'frase'       => $frase,
			'data_edicao' => current_time( 'mysql', true ),
		);
		$fmt   = array( '%s', '%s', '%s', '%s' );
		if ( null !== $foto_id ) {
			$dados['foto_id'] = (int) $foto_id;
			$fmt[]            = '%d';
		}
		return false !== $wpdb->update( self::t_publicacoes(), $dados, array( 'id' => (int) $id ), $fmt, array( '%d' ) );
	}

	public static function get_publicacao( $id ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT p.*, m.nome_sitio FROM ' . self::t_publicacoes() . ' p LEFT JOIN ' . self::t_membros() . ' m ON m.user_id = p.user_id WHERE p.id = %d',
				(int) $id
			)
		);
	}

	/** Nº de publicações do utilizador nos últimos N segundos (anti-spam). */
	public static function contar_recentes( $user_id, $segundos = HOUR_IN_SECONDS ) {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . self::t_publicacoes() . ' WHERE user_id = %d AND data_criacao >= %s',
				(int) $user_id,
				gmdate( 'Y-m-d H:i:s', time() - (int) $segundos )
			)
		);
	}

	public static function set_estado( $id, $estado ) {
		global $wpdb;
		if ( ! in_array( $estado, self::ESTADOS, true ) ) {
			return false;
		}
		$ok = false !== $wpdb->update( self::t_publicacoes(), array( 'estado' => $estado ), array( 'id' => (int) $id ), array( '%s' ), array( '%d' ) );
		if ( $ok && ! in_array( $estado, self::VISIVEIS, true ) ) {
			do_action( 'sitio_publicacao_removida', (int) $id );
		}
		return $ok;
	}

	/** Prolonga a validade de uma publicação. */
	public static function renovar( $id ) {
		global $wpdb;
		return false !== $wpdb->update(
			self::t_publicacoes(),
			array( 'data_renovacao' => current_time( 'mysql', true ), 'aviso_expiracao' => 0 ),
			array( 'id' => (int) $id ),
			array( '%s', '%d' ),
			array( '%d' )
		);
	}

	/** Apaga a publicação, a foto, as denúncias e as notificações associadas. */
	public static function apagar_publicacao( $id ) {
		global $wpdb;
		$p = self::get_publicacao( $id );
		if ( ! $p ) {
			return false;
		}
		if ( $p->foto_id ) {
			wp_delete_attachment( (int) $p->foto_id, true );
		}
		$wpdb->delete( self::t_denuncias(), array( 'publicacao_id' => (int) $id ), array( '%d' ) );
		do_action( 'sitio_publicacao_removida', (int) $id );
		return (bool) $wpdb->delete( self::t_publicacoes(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Feed hiperlocal: publicações visíveis (ativas ou reservadas) nos CPs
	 * indicados, excluindo as que o próprio utilizador denunciou.
	 *
	 * @param int[]  $cps    CPs numéricos.
	 * @param string $tipo   '' ou um dos TIPOS.
	 * @param int    $limite Nº de resultados.
	 * @param int    $offset Deslocamento.
	 * @param int    $uid    Utilizador que vê o feed (0 = ninguém).
	 * @return object[]
	 */
	public static function get_feed( array $cps, $tipo = '', $limite = 15, $offset = 0, $uid = 0 ) {
		global $wpdb;

		$cps = array_values( array_filter( array_map( 'intval', $cps ) ) );
		if ( empty( $cps ) ) {
			return array();
		}

		$marcadores = implode( ',', array_fill( 0, count( $cps ), '%d' ) );
		$args       = $cps;
		$extra      = '';

		if ( $tipo && isset( self::TIPOS[ $tipo ] ) ) {
			$extra .= ' AND p.tipo = %s';
			$args[] = $tipo;
		}
		if ( $uid ) {
			$extra .= ' AND NOT EXISTS (SELECT 1 FROM ' . self::t_denuncias() . ' d WHERE d.publicacao_id = p.id AND d.user_id = %d)';
			$args[] = (int) $uid;
		}

		$args[] = max( 1, min( 50, (int) $limite ) );
		$args[] = max( 0, (int) $offset );

		$sql = 'SELECT p.*, m.nome_sitio
			FROM ' . self::t_publicacoes() . ' p
			INNER JOIN ' . self::t_membros() . ' m ON m.user_id = p.user_id
			WHERE p.estado IN (\'ativo\',\'reservado\') AND p.cp_numerico IN (' . $marcadores . ')' . $extra . '
			ORDER BY p.data_criacao DESC, p.id DESC
			LIMIT %d OFFSET %d';

		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** Publicações visíveis num conjunto de CPs criadas depois de uma data. */
	public static function novas_desde( array $cps, $desde_gmt, $excluir_uid, $limite = 5 ) {
		global $wpdb;
		$cps = array_values( array_filter( array_map( 'intval', $cps ) ) );
		if ( ! $cps ) {
			return array( 'total' => 0, 'itens' => array() );
		}
		$marc = implode( ',', array_fill( 0, count( $cps ), '%d' ) );
		$base = ' FROM ' . self::t_publicacoes() . " p WHERE p.estado IN ('ativo','reservado') AND p.cp_numerico IN ({$marc}) AND p.data_criacao >= %s AND p.user_id <> %d";
		$args = array_merge( $cps, array( $desde_gmt, (int) $excluir_uid ) );

		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*)' . $base, $args ) ); // phpcs:ignore
		$itens = $total ? (array) $wpdb->get_results( $wpdb->prepare( 'SELECT p.*' . $base . ' ORDER BY p.data_criacao DESC LIMIT %d', array_merge( $args, array( (int) $limite ) ) ) ) : array(); // phpcs:ignore
		return array( 'total' => $total, 'itens' => $itens );
	}

	/** Data a partir da qual as publicações expiram ("validade" = criação ou renovação). */
	private static function corte_expiracao( $dias ) {
		return gmdate( 'Y-m-d H:i:s', time() - (int) $dias * DAY_IN_SECONDS );
	}

	/** Arquiva publicações visíveis sem renovação há mais de N dias (cron diário). */
	public static function expirar_publicacoes() {
		global $wpdb;
		$dias = (int) sitio_opcao( 'dias_expirar' );
		if ( $dias <= 0 ) {
			return;
		}
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM ' . self::t_publicacoes() . " WHERE estado IN ('ativo','reservado') AND COALESCE(data_renovacao, data_criacao) < %s",
				self::corte_expiracao( $dias )
			)
		);
		foreach ( (array) $ids as $id ) {
			self::set_estado( (int) $id, 'concluido' );
		}
	}

	/** Publicações que expiram nos próximos N dias e ainda não foram avisadas. */
	public static function a_expirar( $dias_aviso ) {
		global $wpdb;
		$dias = (int) sitio_opcao( 'dias_expirar' );
		if ( $dias <= 0 ) {
			return array();
		}
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . self::t_publicacoes() . " WHERE estado IN ('ativo','reservado') AND aviso_expiracao = 0 AND COALESCE(data_renovacao, data_criacao) < %s LIMIT 500",
				self::corte_expiracao( max( 0, $dias - (int) $dias_aviso ) )
			)
		);
	}

	public static function marcar_aviso( $id ) {
		global $wpdb;
		$wpdb->update( self::t_publicacoes(), array( 'aviso_expiracao' => 1 ), array( 'id' => (int) $id ), array( '%d' ), array( '%d' ) );
	}

	/** Data (timestamp) em que a publicação expira, ou 0 se nunca. */
	public static function expira_em( $p ) {
		$dias = (int) sitio_opcao( 'dias_expirar' );
		if ( $dias <= 0 ) {
			return 0;
		}
		$base = $p->data_renovacao ? $p->data_renovacao : $p->data_criacao;
		return (int) strtotime( $base . ' UTC' ) + $dias * DAY_IN_SECONDS;
	}

	/* ---------------------------------------------------------------------
	 * Denúncias.
	 * ------------------------------------------------------------------ */

	/**
	 * Regista uma denúncia. Oculta a publicação ao atingir o limite.
	 *
	 * @return int|WP_Error Nº de denúncias da publicação.
	 */
	public static function denunciar( $pub_id, $user_id, $motivo ) {
		global $wpdb;
		$motivo = isset( self::MOTIVOS[ $motivo ] ) ? $motivo : 'outro';
		$ok     = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO ' . self::t_denuncias() . ' (publicacao_id, user_id, motivo, data) VALUES (%d, %d, %s, %s)',
				(int) $pub_id,
				(int) $user_id,
				$motivo,
				current_time( 'mysql', true )
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'sitio_ja_denunciado', __( 'Já tinhas denunciado esta publicação.', 'sitio-entreajuda' ), array( 'status' => 409 ) );
		}
		$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t_denuncias() . ' WHERE publicacao_id = %d', (int) $pub_id ) );
		$wpdb->update( self::t_publicacoes(), array( 'denuncias' => $n ), array( 'id' => (int) $pub_id ), array( '%d' ), array( '%d' ) );

		$limite = (int) sitio_opcao( 'limite_denuncias' );
		if ( $limite > 0 && $n >= $limite ) {
			self::set_estado( $pub_id, 'oculto' );
		}
		do_action( 'sitio_publicacao_denunciada', (int) $pub_id, (int) $user_id, $motivo, $n );
		return $n;
	}

	/** Aprova (limpa denúncias) e repõe a publicação se estava oculta. */
	public static function aprovar( $pub_id ) {
		global $wpdb;
		$wpdb->delete( self::t_denuncias(), array( 'publicacao_id' => (int) $pub_id ), array( '%d' ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t_publicacoes() . " SET denuncias = 0, estado = IF(estado = 'oculto', 'ativo', estado) WHERE id = %d", (int) $pub_id ) );
	}

	/** Resumo dos motivos ("spam ×2, burla ×1") para várias publicações. */
	public static function motivos_por_publicacao( array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$marc = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT publicacao_id, motivo, COUNT(*) n FROM ' . self::t_denuncias() . " WHERE publicacao_id IN ({$marc}) GROUP BY publicacao_id, motivo", $ids ) ); // phpcs:ignore
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->publicacao_id ][] = ( isset( self::MOTIVOS[ $r->motivo ] ) ? self::MOTIVOS[ $r->motivo ] : $r->motivo ) . ' ×' . (int) $r->n;
		}
		return $out;
	}

	public static function contar_pendentes() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t_publicacoes() . " WHERE denuncias > 0 AND estado <> 'concluido'" );
	}

	/* ---------------------------------------------------------------------
	 * Administração: estatísticas e moderação.
	 * ------------------------------------------------------------------ */

	public static function estatisticas() {
		global $wpdb;
		$p = self::t_publicacoes();

		$por_tipo = array_fill_keys( array_keys( self::TIPOS ), 0 );
		foreach ( (array) $wpdb->get_results( "SELECT tipo, COUNT(*) AS n FROM {$p} WHERE estado IN ('ativo','reservado') GROUP BY tipo" ) as $l ) {
			$por_tipo[ $l->tipo ] = (int) $l->n;
		}

		return array(
			'membros'    => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t_membros() ),
			'ativas'     => array_sum( $por_tipo ),
			'reservadas' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p} WHERE estado = 'reservado'" ),
			'concluidas' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p} WHERE estado = 'concluido'" ),
			'ocultas'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p} WHERE estado = 'oculto'" ),
			'pendentes'  => self::contar_pendentes(),
			'com_foto'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p} WHERE foto_id > 0" ),
			'ultimos_7d' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p} WHERE data_criacao >= %s", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ),
			'por_tipo'   => $por_tipo,
			'cps'        => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t_cps() ),
			'cps_geo'    => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t_cps() . ' WHERE lat IS NOT NULL' ),
			'cps_freg'   => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t_cps() . " WHERE freguesia <> ''" ),
			'top_zonas'  => (array) $wpdb->get_results( 'SELECT localidade, COUNT(*) AS n FROM ' . self::t_membros() . " WHERE localidade <> '' GROUP BY localidade ORDER BY n DESC LIMIT 8" ),
		);
	}

	/**
	 * Lista paginada para moderação.
	 *
	 * @param string $estado '' | um dos ESTADOS | 'denunciadas'.
	 * @return array{linhas: object[], total: int}
	 */
	public static function listar_admin( $pagina = 1, $por_pagina = 20, $estado = '', $pesquisa = '' ) {
		global $wpdb;

		$where = array( '1=1' );
		$args  = array();

		if ( 'denunciadas' === $estado ) {
			$where[] = "p.denuncias > 0 AND p.estado <> 'concluido'";
		} elseif ( in_array( $estado, self::ESTADOS, true ) ) {
			$where[] = 'p.estado = %s';
			$args[]  = $estado;
		}
		if ( '' !== $pesquisa ) {
			$like    = '%' . $wpdb->esc_like( $pesquisa ) . '%';
			$where[] = '(p.titulo LIKE %s OR p.frase LIKE %s OR m.nome_sitio LIKE %s)';
			array_push( $args, $like, $like, $like );
		}

		$base = ' FROM ' . self::t_publicacoes() . ' p LEFT JOIN ' . self::t_membros() . ' m ON m.user_id = p.user_id WHERE ' . implode( ' AND ', $where );

		$total_sql = 'SELECT COUNT(*)' . $base;
		$total     = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $total_sql, $args ) ) : $wpdb->get_var( $total_sql ) ); // phpcs:ignore

		$ordem  = 'denunciadas' === $estado ? 'p.denuncias DESC, p.data_criacao DESC' : 'p.data_criacao DESC, p.id DESC';
		$args_l = array_merge( $args, array( (int) $por_pagina, max( 0, ( (int) $pagina - 1 ) * (int) $por_pagina ) ) );
		$linhas = $wpdb->get_results( $wpdb->prepare( 'SELECT p.*, m.nome_sitio, m.codigo_postal, m.localidade' . $base . ' ORDER BY ' . $ordem . ' LIMIT %d OFFSET %d', $args_l ) ); // phpcs:ignore

		return array(
			'linhas' => (array) $linhas,
			'total'  => $total,
		);
	}

	/* ---------------------------------------------------------------------
	 * Importador CSV de códigos postais da Madeira.
	 * ------------------------------------------------------------------ */

	/**
	 * Importa um CSV com as colunas codigo_postal, freguesia, concelho,
	 * localidade. Aceita ";", "," ou TAB, UTF-8 ou Windows-1252, com ou sem
	 * cabeçalho, e também o formato CTT com colunas separadas cp4 / cp3.
	 * Campos vazios no CSV nunca apagam dados existentes.
	 *
	 * @param string $caminho Ficheiro temporário.
	 * @return array{importados:int, ignorados:int, erros:string[]}
	 */
	public static function importar_csv( $caminho ) {
		global $wpdb;

		$res = array( 'importados' => 0, 'ignorados' => 0, 'erros' => array() );

		$fh = fopen( $caminho, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			$res['erros'][] = 'Não foi possível abrir o ficheiro.';
			return $res;
		}

		$primeira = (string) fgets( $fh );
		$primeira = preg_replace( '/^\xEF\xBB\xBF/', '', $primeira );
		$sep      = ';';
		$max      = 0;
		foreach ( array( ';', ',', "\t" ) as $s ) {
			$n = substr_count( $primeira, $s );
			if ( $n > $max ) {
				$max = $n;
				$sep = $s;
			}
		}
		rewind( $fh );

		$mapa   = array( 'codigo_postal' => 0, 'freguesia' => 1, 'concelho' => 2, 'localidade' => 3 );
		$cp4col = null;
		$cp3col = null;
		$lote   = array();
		$linha  = 0;

		while ( false !== ( $col = fgetcsv( $fh, 0, $sep, '"', '\\' ) ) ) {
			++$linha;
			if ( array( null ) === $col ) {
				continue;
			}

			$col = array_map( array( __CLASS__, 'utf8' ), $col );

			if ( 1 === $linha ) {
				$col[0]    = preg_replace( '/^\xEF\xBB\xBF/', '', $col[0] );
				$cabecalho = array_map( array( __CLASS__, 'chave_coluna' ), $col );
				$achou     = false;

				foreach ( $cabecalho as $i => $nome ) {
					if ( in_array( $nome, array( 'codigo_postal', 'codigopostal', 'cp', 'cod_postal', 'postal' ), true ) ) {
						$mapa['codigo_postal'] = $i;
						$achou                 = true;
					} elseif ( in_array( $nome, array( 'freguesia', 'nome_freguesia' ), true ) ) {
						$mapa['freguesia'] = $i;
						$achou             = true;
					} elseif ( in_array( $nome, array( 'concelho', 'nome_concelho', 'municipio' ), true ) ) {
						$mapa['concelho'] = $i;
						$achou            = true;
					} elseif ( in_array( $nome, array( 'localidade', 'nome_localidade', 'desig_postal', 'designacao_postal', 'local' ), true ) ) {
						$mapa['localidade'] = $i;
						$achou              = true;
					} elseif ( in_array( $nome, array( 'cp4', 'num_cod_postal' ), true ) ) {
						$cp4col = $i;
						$achou  = true;
					} elseif ( in_array( $nome, array( 'cp3', 'ext_cod_postal' ), true ) ) {
						$cp3col = $i;
						$achou  = true;
					}
				}

				if ( $achou ) {
					continue;
				}
			}

			if ( null !== $cp4col && null !== $cp3col ) {
				$bruto = ( isset( $col[ $cp4col ] ) ? $col[ $cp4col ] : '' ) . ( isset( $col[ $cp3col ] ) ? str_pad( $col[ $cp3col ], 3, '0', STR_PAD_LEFT ) : '' );
			} else {
				$bruto = isset( $col[ $mapa['codigo_postal'] ] ) ? $col[ $mapa['codigo_postal'] ] : '';
			}

			$cp = self::normalizar_cp( $bruto );
			if ( ! $cp ) {
				++$res['ignorados'];
				continue;
			}

			$campo = function ( $k ) use ( $col, $mapa ) {
				$i = $mapa[ $k ];
				return isset( $col[ $i ] ) ? mb_substr( sanitize_text_field( $col[ $i ] ), 0, 100 ) : '';
			};

			$lote[] = $wpdb->prepare( '(%s,%d,%s,%s,%s)', $cp, self::cp_para_int( $cp ), $campo( 'freguesia' ), $campo( 'concelho' ), $campo( 'localidade' ) );

			if ( count( $lote ) >= 500 ) {
				$res['importados'] += self::inserir_lote_cps( $lote );
				$lote               = array();
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		if ( $lote ) {
			$res['importados'] += self::inserir_lote_cps( $lote );
		}

		self::atualizar_localidades_membros();
		self::limpar_cache();

		return $res;
	}

	/** Insere um lote já preparado; campos vazios não substituem os existentes. */
	private static function inserir_lote_cps( array $valores ) {
		global $wpdb;
		$sql = 'INSERT INTO ' . self::t_cps() . ' (codigo_postal, cp_numerico, freguesia, concelho, localidade) VALUES '
			. implode( ',', $valores )
			. " ON DUPLICATE KEY UPDATE
				freguesia  = IF(VALUES(freguesia) <> '', VALUES(freguesia), freguesia),
				concelho   = IF(VALUES(concelho) <> '', VALUES(concelho), concelho),
				localidade = IF(VALUES(localidade) <> '', VALUES(localidade), localidade)";
		$wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- cada tuplo foi preparado.
		return count( $valores );
	}

	/** Recalcula o nome da zona dos membros (após importação/sincronização). */
	public static function atualizar_localidades_membros() {
		global $wpdb;
		$membros = $wpdb->get_results( 'SELECT user_id, codigo_postal FROM ' . self::t_membros() );
		foreach ( (array) $membros as $m ) {
			$wpdb->update(
				self::t_membros(),
				array( 'localidade' => mb_substr( self::nome_localidade( $m->codigo_postal ), 0, 100 ) ),
				array( 'user_id' => (int) $m->user_id ),
				array( '%s' ),
				array( '%d' )
			);
		}
	}

	public static function esvaziar_cps() {
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . self::t_cps() ); // phpcs:ignore
		self::atualizar_localidades_membros();
		self::limpar_cache();
	}

	/** Invalida a cache de proximidade (compatível com qualquer object cache). */
	public static function limpar_cache() {
		wp_cache_delete( 'last_changed', 'sitio' );
	}

	/** Converte Windows-1252/ISO-8859-1 para UTF-8 quando necessário. */
	private static function utf8( $txt ) {
		$txt = trim( (string) $txt );
		if ( '' === $txt || mb_check_encoding( $txt, 'UTF-8' ) ) {
			return $txt;
		}
		return mb_convert_encoding( $txt, 'UTF-8', 'Windows-1252' );
	}

	/** "Código Postal" => "codigo_postal". */
	private static function chave_coluna( $txt ) {
		$txt = strtolower( remove_accents( trim( (string) $txt ) ) );
		$txt = preg_replace( '/[^a-z0-9]+/', '_', $txt );
		return trim( $txt, '_' );
	}
}
