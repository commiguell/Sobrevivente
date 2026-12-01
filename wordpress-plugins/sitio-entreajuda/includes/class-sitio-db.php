<?php
/**
 * Camada de dados: tabelas, queries, proximidade de códigos postais e
 * importador CSV.
 *
 * Todas as queries com valores externos passam por $wpdb->prepare().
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

	/** Limites de texto. */
	const MAX_TITULO = 80;
	const MAX_FRASE  = 280;
	const MAX_NOME   = 60;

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

	/** Tabela auxiliar opcional com os CPs da Madeira (importada via CSV). */
	public static function t_cps() {
		global $wpdb;
		return $wpdb->prefix . 'sitio_cps';
	}

	/* ---------------------------------------------------------------------
	 * Instalação (dbDelta).
	 * ------------------------------------------------------------------ */

	public static function instalar() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$m       = self::t_membros();
		$p       = self::t_publicacoes();
		$c       = self::t_cps();

		// Nota: o dbDelta exige um campo por linha e dois espaços após PRIMARY KEY.
		$sql_membros = "CREATE TABLE {$m} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  nome_sitio varchar(100) NOT NULL DEFAULT '',
  codigo_postal varchar(8) NOT NULL DEFAULT '',
  cp_numerico int(11) NOT NULL DEFAULT 0,
  localidade varchar(100) NOT NULL DEFAULT '',
  data_adesao datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  UNIQUE KEY user_id (user_id),
  KEY cp_numerico (cp_numerico)
) {$charset};";

		$sql_publicacoes = "CREATE TABLE {$p} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  tipo enum('dou','preciso','procuro','troco') NOT NULL DEFAULT 'dou',
  titulo varchar(100) NOT NULL DEFAULT '',
  frase text NOT NULL,
  cp_numerico int(11) NOT NULL DEFAULT 0,
  estado enum('ativo','concluido') NOT NULL DEFAULT 'ativo',
  data_criacao datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY user_id (user_id),
  KEY cp_numerico (cp_numerico),
  KEY data_criacao (data_criacao),
  KEY feed (estado,cp_numerico,data_criacao)
) {$charset};";

		$sql_cps = "CREATE TABLE {$c} (
  codigo_postal varchar(8) NOT NULL,
  cp_numerico int(11) NOT NULL DEFAULT 0,
  freguesia varchar(100) NOT NULL DEFAULT '',
  concelho varchar(100) NOT NULL DEFAULT '',
  localidade varchar(100) NOT NULL DEFAULT '',
  PRIMARY KEY  (codigo_postal),
  KEY cp_numerico (cp_numerico)
) {$charset};";

		dbDelta( $sql_membros );
		dbDelta( $sql_publicacoes );
		dbDelta( $sql_cps );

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

	/**
	 * Concelho aproximado pelo prefixo de 4 dígitos (usado quando o CP ainda
	 * não existe na tabela auxiliar importada).
	 *
	 * @param int $cp_numerico CP de 7 dígitos.
	 * @return string
	 */
	public static function concelho_por_prefixo( $cp_numerico ) {
		$cp4    = (int) floor( $cp_numerico / 1000 );
		$gamas  = array(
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

	/**
	 * Nome do Sítio a mostrar para um CP: "Freguesia · Concelho" quando
	 * existir na tabela auxiliar; senão, o concelho aproximado.
	 *
	 * @param string $cp "9XXX-XXX".
	 * @return string
	 */
	public static function nome_localidade( $cp ) {
		global $wpdb;
		$linha = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT freguesia, concelho, localidade FROM ' . self::t_cps() . ' WHERE codigo_postal = %s',
				$cp
			)
		);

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
	 * Os N códigos postais mais próximos (incluindo o próprio), dentro do
	 * mesmo prefixo de 4 dígitos, ordenados pela menor diferença absoluta.
	 *
	 * Os CPs portugueses de 7 dígitos são atribuídos sequencialmente por
	 * arruamentos, por isso a diferença numérica é uma boa aproximação de
	 * vizinhança. O filtro "sitio_codigos_postais_proximos" permite, no
	 * futuro, substituir este cálculo por coordenadas GPS dos CTT.
	 *
	 * @param int $cp_numerico Ex.: 9000123.
	 * @param int $limite      Nº de CPs (padrão: definição do plugin).
	 * @return int[]
	 */
	public static function get_proximos_cps( $cp_numerico, $limite = 0 ) {
		global $wpdb;

		$cp_numerico = (int) $cp_numerico;
		$limite      = (int) $limite > 0 ? (int) $limite : (int) sitio_opcao( 'limite_cps' );
		$limite      = max( 1, min( 100, $limite ) );

		$cache_chave = 'proximos_' . wp_cache_get_last_changed( 'sitio' ) . '_' . $cp_numerico . '_' . $limite . '_' . sitio_opcao( 'fonte_proximidade' );
		$lista       = wp_cache_get( $cache_chave, 'sitio' );

		if ( false === $lista ) {
			$min = (int) floor( $cp_numerico / 1000 ) * 1000;
			$max = $min + 999;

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

			$lista = array_map( 'intval', (array) $wpdb->get_col( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- preparado acima.

			// Garante que o próprio CP está sempre incluído.
			if ( ! in_array( $cp_numerico, $lista, true ) ) {
				array_unshift( $lista, $cp_numerico );
				$lista = array_slice( $lista, 0, $limite );
			}

			wp_cache_set( $cache_chave, $lista, 'sitio', 5 * MINUTE_IN_SECONDS );
		}

		/**
		 * Permite substituir/ajustar a lista de CPs próximos (ex.: GPS dos CTT).
		 *
		 * @param int[] $lista       CPs numéricos.
		 * @param int   $cp_numerico CP de referência.
		 */
		$lista = apply_filters( 'sitio_codigos_postais_proximos', $lista, $cp_numerico );

		return array_values( array_unique( array_map( 'intval', (array) $lista ) ) );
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
	 * @param int    $user_id Utilizador.
	 * @param string $nome    Nome de exibição no Sítio.
	 * @param string $cp      CP já normalizado ("9XXX-XXX").
	 * @return object|false Linha do membro.
	 */
	public static function guardar_membro( $user_id, $nome, $cp ) {
		global $wpdb;

		$user_id    = (int) $user_id;
		$cp_num     = self::cp_para_int( $cp );
		$localidade = self::nome_localidade( $cp );
		$existe     = self::get_membro( $user_id );

		$dados = array(
			'nome_sitio'    => $nome,
			'codigo_postal' => $cp,
			'cp_numerico'   => $cp_num,
			'localidade'    => mb_substr( $localidade, 0, 100 ),
		);

		if ( $existe ) {
			$ok = $wpdb->update( self::t_membros(), $dados, array( 'user_id' => $user_id ), array( '%s', '%s', '%d', '%s' ), array( '%d' ) );

			// As publicações ativas acompanham a nova zona do autor.
			if ( (int) $existe->cp_numerico !== $cp_num ) {
				$wpdb->update(
					self::t_publicacoes(),
					array( 'cp_numerico' => $cp_num ),
					array( 'user_id' => $user_id, 'estado' => 'ativo' ),
					array( '%d' ),
					array( '%d', '%s' )
				);
			}
		} else {
			$dados['user_id']     = $user_id;
			$dados['data_adesao'] = current_time( 'mysql', true );
			$ok                   = $wpdb->insert( self::t_membros(), $dados, array( '%s', '%s', '%d', '%s', '%d', '%s' ) );
		}

		if ( false === $ok ) {
			return false;
		}

		self::limpar_cache();
		do_action( 'sitio_membro_guardado', $user_id, $cp, (bool) $existe );

		return self::get_membro( $user_id );
	}

	/** Sair do Sítio: remove a adesão e arquiva as publicações. */
	public static function sair( $user_id ) {
		global $wpdb;
		$user_id = (int) $user_id;
		$wpdb->update( self::t_publicacoes(), array( 'estado' => 'concluido' ), array( 'user_id' => $user_id ), array( '%s' ), array( '%d' ) );
		$wpdb->delete( self::t_membros(), array( 'user_id' => $user_id ), array( '%d' ) );
		self::limpar_cache();
	}

	/** Remove todos os dados de um utilizador (conta apagada). */
	public static function apagar_dados_utilizador( $user_id ) {
		global $wpdb;
		$wpdb->delete( self::t_publicacoes(), array( 'user_id' => (int) $user_id ), array( '%d' ) );
		$wpdb->delete( self::t_membros(), array( 'user_id' => (int) $user_id ), array( '%d' ) );
		self::limpar_cache();
	}

	/* ---------------------------------------------------------------------
	 * Publicações.
	 * ------------------------------------------------------------------ */

	/**
	 * @return int|false ID da publicação.
	 */
	public static function criar_publicacao( $user_id, $tipo, $titulo, $frase, $cp_numerico ) {
		global $wpdb;
		$ok = $wpdb->insert(
			self::t_publicacoes(),
			array(
				'user_id'      => (int) $user_id,
				'tipo'         => $tipo,
				'titulo'       => $titulo,
				'frase'        => $frase,
				'cp_numerico'  => (int) $cp_numerico,
				'estado'       => 'ativo',
				'data_criacao' => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
		if ( ! $ok ) {
			return false;
		}
		$id = (int) $wpdb->insert_id;
		do_action( 'sitio_publicacao_criada', $id, (int) $user_id );
		return $id;
	}

	public static function get_publicacao( $id ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . self::t_publicacoes() . ' WHERE id = %d', (int) $id )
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
		if ( ! in_array( $estado, array( 'ativo', 'concluido' ), true ) ) {
			return false;
		}
		return false !== $wpdb->update( self::t_publicacoes(), array( 'estado' => $estado ), array( 'id' => (int) $id ), array( '%s' ), array( '%d' ) );
	}

	public static function apagar_publicacao( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( self::t_publicacoes(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Feed hiperlocal: publicações ativas nos CPs indicados.
	 *
	 * @param int[]  $cps    CPs numéricos.
	 * @param string $tipo   '' ou um dos TIPOS.
	 * @param int    $limite Nº de resultados.
	 * @param int    $offset Deslocamento.
	 * @return object[]
	 */
	public static function get_feed( array $cps, $tipo = '', $limite = 15, $offset = 0 ) {
		global $wpdb;

		$cps = array_filter( array_map( 'intval', $cps ) );
		if ( empty( $cps ) ) {
			return array();
		}

		$marcadores = implode( ',', array_fill( 0, count( $cps ), '%d' ) );
		$args       = $cps;
		$where_tipo = '';

		if ( $tipo && isset( self::TIPOS[ $tipo ] ) ) {
			$where_tipo = ' AND p.tipo = %s';
			$args[]     = $tipo;
		}

		$args[] = max( 1, min( 50, (int) $limite ) );
		$args[] = max( 0, (int) $offset );

		$sql = 'SELECT p.*, m.nome_sitio
			FROM ' . self::t_publicacoes() . ' p
			INNER JOIN ' . self::t_membros() . ' m ON m.user_id = p.user_id
			WHERE p.estado = \'ativo\' AND p.cp_numerico IN (' . $marcadores . ')' . $where_tipo . '
			ORDER BY p.data_criacao DESC, p.id DESC
			LIMIT %d OFFSET %d';

		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** Arquiva publicações ativas mais antigas que N dias (cron diário). */
	public static function expirar_publicacoes() {
		global $wpdb;
		$dias = (int) sitio_opcao( 'dias_expirar' );
		if ( $dias <= 0 ) {
			return;
		}
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . self::t_publicacoes() . " SET estado = 'concluido' WHERE estado = 'ativo' AND data_criacao < %s",
				gmdate( 'Y-m-d H:i:s', time() - $dias * DAY_IN_SECONDS )
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Administração: estatísticas e moderação.
	 * ------------------------------------------------------------------ */

	public static function estatisticas() {
		global $wpdb;
		$p = self::t_publicacoes();

		$por_tipo = array_fill_keys( array_keys( self::TIPOS ), 0 );
		foreach ( (array) $wpdb->get_results( "SELECT tipo, COUNT(*) AS n FROM {$p} WHERE estado = 'ativo' GROUP BY tipo" ) as $l ) {
			$por_tipo[ $l->tipo ] = (int) $l->n;
		}

		return array(
			'membros'     => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t_membros() ),
			'ativas'      => array_sum( $por_tipo ),
			'concluidas'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p} WHERE estado = 'concluido'" ),
			'ultimos_7d'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p} WHERE data_criacao >= %s", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ),
			'por_tipo'    => $por_tipo,
			'cps'         => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::t_cps() ),
			'top_zonas'   => (array) $wpdb->get_results( 'SELECT localidade, COUNT(*) AS n FROM ' . self::t_membros() . " WHERE localidade <> '' GROUP BY localidade ORDER BY n DESC LIMIT 8" ),
		);
	}

	/**
	 * Lista paginada para moderação.
	 *
	 * @return array{linhas: object[], total: int}
	 */
	public static function listar_admin( $pagina = 1, $por_pagina = 20, $estado = '', $pesquisa = '' ) {
		global $wpdb;

		$where = array( '1=1' );
		$args  = array();

		if ( in_array( $estado, array( 'ativo', 'concluido' ), true ) ) {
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

		$args_l   = array_merge( $args, array( (int) $por_pagina, max( 0, ( (int) $pagina - 1 ) * (int) $por_pagina ) ) );
		$linhas   = $wpdb->get_results( $wpdb->prepare( 'SELECT p.*, m.nome_sitio, m.codigo_postal, m.localidade' . $base . ' ORDER BY p.data_criacao DESC, p.id DESC LIMIT %d OFFSET %d', $args_l ) ); // phpcs:ignore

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

		// Deteta o separador a partir da primeira linha.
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
				continue; // Linha vazia.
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
					continue; // Era cabeçalho.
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

	/** Insere um lote já preparado, atualizando entradas existentes. */
	private static function inserir_lote_cps( array $valores ) {
		global $wpdb;
		$sql = 'INSERT INTO ' . self::t_cps() . ' (codigo_postal, cp_numerico, freguesia, concelho, localidade) VALUES '
			. implode( ',', $valores )
			. ' ON DUPLICATE KEY UPDATE freguesia = VALUES(freguesia), concelho = VALUES(concelho), localidade = VALUES(localidade)';
		$wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- cada tuplo foi preparado.
		return count( $valores );
	}

	/** Recalcula o nome da zona dos membros após uma importação. */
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
