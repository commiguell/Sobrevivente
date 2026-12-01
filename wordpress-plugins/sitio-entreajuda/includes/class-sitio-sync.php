<?php
/**
 * Sincronização com dados abertos, em segundo plano (WP-Cron, por lotes):
 *
 *  1. ctt        — códigos postais da Madeira (base CTT republicada em
 *                  github.com/centraldedados/codigos_postais);
 *  2. poligonos  — limites das 54 freguesias (CAOP/DGT, via geoapi.pt);
 *  3. geo        — centro e freguesia de cada CP (moradas INE, via geoapi.pt);
 *  4. vizinhos   — preenche freguesias em falta por regras conservadoras;
 *  5. concluido.
 *
 * Nunca apaga dados: só acrescenta CPs e preenche campos vazios, a não ser
 * que «refazer» esteja ativo (nesse caso recalcula coordenadas e freguesias).
 *
 * @package SitioEntreajuda
 */

defined( 'ABSPATH' ) || exit;

class Sitio_Sync {

	const OPCAO   = 'sitio_sync';
	const HOOK    = 'sitio_sync_passo';
	const CTT_URL = 'https://raw.githubusercontent.com/centraldedados/codigos_postais/master/data/codigos_postais.csv';
	const MUN_URL = 'https://json.geoapi.pt/municipio/%s/freguesias';

	const CONCELHOS = array(
		'31' => array( '01' => 'Calheta', '02' => 'Câmara de Lobos', '03' => 'Funchal', '04' => 'Machico', '05' => 'Ponta do Sol', '06' => 'Porto Moniz', '07' => 'Ribeira Brava', '08' => 'Santa Cruz', '09' => 'Santana', '10' => 'São Vicente' ),
		'32' => array( '01' => 'Porto Santo' ),
	);

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'passo' ) );
	}

	public static function estado() {
		return wp_parse_args(
			(array) get_option( self::OPCAO, array() ),
			array( 'etapa' => '', 'refazer' => 0, 'cursor' => '', 'feitos' => 0, 'total' => 0, 'msg' => '', 'inicio' => 0, 'fim' => 0, 'erro' => '' )
		);
	}

	private static function guardar( $e ) {
		update_option( self::OPCAO, $e, false );
	}

	public static function a_correr() {
		$e = self::estado();
		return $e['etapa'] && 'concluido' !== $e['etapa'] && 'cancelado' !== $e['etapa'];
	}

	public static function iniciar( $refazer = false ) {
		self::guardar(
			array(
				'etapa'   => 'ctt',
				'refazer' => $refazer ? 1 : 0,
				'cursor'  => '',
				'feitos'  => 0,
				'total'   => 0,
				'msg'     => __( 'A iniciar…', 'sitio-entreajuda' ),
				'inicio'  => time(),
				'fim'     => 0,
				'erro'    => '',
			)
		);
		self::agendar( 1 );
	}

	public static function cancelar() {
		$e          = self::estado();
		$e['etapa'] = 'cancelado';
		$e['msg']   = __( 'Cancelado.', 'sitio-entreajuda' );
		self::guardar( $e );
		wp_clear_scheduled_hook( self::HOOK );
		delete_transient( 'sitio_sync_lock' );
	}

	private static function agendar( $seg = 5 ) {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + $seg, self::HOOK );
		}
	}

	/**
	 * Executa um passo (máx. ~25 s) e agenda o seguinte.
	 */
	public static function passo() {
		if ( ! self::a_correr() || get_transient( 'sitio_sync_lock' ) ) {
			return;
		}
		set_transient( 'sitio_sync_lock', 1, 90 );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore
		}

		$e = self::estado();
		try {
			switch ( $e['etapa'] ) {
				case 'ctt':
					$e = self::etapa_ctt( $e );
					break;
				case 'poligonos':
					$e = self::etapa_poligonos( $e );
					break;
				case 'geo':
					$e = self::etapa_geo( $e );
					break;
				case 'vizinhos':
					$e = self::etapa_vizinhos( $e );
					break;
			}
		} catch ( Throwable $t ) {
			$e['erro'] = $t->getMessage();
		}

		if ( $e['erro'] ) {
			$e['msg'] = __( 'Erro: ', 'sitio-entreajuda' ) . $e['erro'] . ' ' . __( '(nova tentativa dentro de 1 minuto)', 'sitio-entreajuda' );
			$e['erro'] = '';
			self::guardar( $e );
			delete_transient( 'sitio_sync_lock' );
			wp_schedule_single_event( time() + 60, self::HOOK );
			return;
		}

		self::guardar( $e );
		delete_transient( 'sitio_sync_lock' );

		if ( self::a_correr() ) {
			self::agendar( 3 );
		}
	}

	/** 1. Base CTT (só Madeira e Porto Santo). */
	private static function etapa_ctt( $e ) {
		$tmp = wp_tempnam( 'sitio-ctt' );
		$r   = wp_remote_get( self::CTT_URL, array( 'timeout' => 120, 'stream' => true, 'filename' => $tmp ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			@unlink( $tmp ); // phpcs:ignore
			throw new Exception( 'download CTT' );
		}

		$fh = fopen( $tmp, 'r' ); // phpcs:ignore
		fgetcsv( $fh, 0, ',', '"', '\\' );
		$cps = array();
		while ( false !== ( $c = fgetcsv( $fh, 0, ',', '"', '\\' ) ) ) {
			if ( ! isset( $c[16] ) || ! isset( self::CONCELHOS[ $c[0] ][ $c[1] ] ) ) {
				continue;
			}
			$cp = Sitio_DB::normalizar_cp( $c[14] . $c[15] );
			if ( ! $cp ) {
				continue;
			}
			$cps[ $cp ]['c']           = self::CONCELHOS[ $c[0] ][ $c[1] ];
			$loc                       = trim( $c[3] );
			$cps[ $cp ]['l'][ $loc ]   = ( isset( $cps[ $cp ]['l'][ $loc ] ) ? $cps[ $cp ]['l'][ $loc ] : 0 ) + 1;
			$la                        = trim( $c[10] );
			if ( $la ) {
				$cps[ $cp ]['a'][ $la ] = ( isset( $cps[ $cp ]['a'][ $la ] ) ? $cps[ $cp ]['a'][ $la ] : 0 ) + 1;
			}
		}
		fclose( $fh ); // phpcs:ignore
		@unlink( $tmp ); // phpcs:ignore

		foreach ( $cps as $cp => $v ) {
			arsort( $v['l'] );
			$zona = (string) array_key_first( $v['l'] );
			if ( 0 === strcasecmp( $zona, $v['c'] ) && ! empty( $v['a'] ) ) {
				arsort( $v['a'] );
				$zona = (string) array_key_first( $v['a'] );
			}
			Sitio_DB::guardar_cp( $cp, array( 'concelho' => $v['c'], 'localidade' => $zona ) );
		}

		$e['etapa'] = 'poligonos';
		/* translators: %d: nº de CPs */
		$e['msg'] = sprintf( __( 'Base CTT: %d códigos postais verificados.', 'sitio-entreajuda' ), count( $cps ) );
		return $e;
	}

	/** 2. Limites das freguesias (CAOP). */
	private static function etapa_poligonos( $e ) {
		$out = array();
		foreach ( self::CONCELHOS as $dist ) {
			foreach ( $dist as $m ) {
				$r = wp_remote_get( sprintf( self::MUN_URL, rawurlencode( $m ) ), array( 'timeout' => 60 ) );
				$j = json_decode( wp_remote_retrieve_body( $r ), true );
				if ( empty( $j['geojsons']['freguesias'] ) ) {
					throw new Exception( 'freguesias de ' . $m );
				}
				foreach ( $j['geojsons']['freguesias'] as $f ) {
					$p     = $f['properties'];
					$nome  = isset( $p['Freguesia'] ) ? $p['Freguesia'] : ( isset( $p['freguesia'] ) ? $p['freguesia'] : '' );
					$g     = $f['geometry'];
					$polys = 'Polygon' === $g['type'] ? array( $g['coordinates'] ) : $g['coordinates'];
					$aneis = array();
					$xs    = array();
					$ys    = array();
					foreach ( $polys as $poly ) {
						$anel = array();
						foreach ( $poly[0] as $pt ) {
							$anel[] = array( round( $pt[0], 6 ), round( $pt[1], 6 ) );
							$xs[]   = $pt[0];
							$ys[]   = $pt[1];
						}
						$aneis[] = $anel;
					}
					$out[] = array( 'm' => $m, 'f' => $nome, 'bb' => array( min( $xs ), min( $ys ), max( $xs ), max( $ys ) ), 'r' => $aneis );
				}
			}
		}
		update_option( 'sitio_poligonos', $out, false );

		global $wpdb;
		$e['etapa']  = 'geo';
		$e['cursor'] = '';
		$e['feitos'] = 0;
		$e['total']  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Sitio_DB::t_cps() . ( $e['refazer'] ? '' : ' WHERE geo_estado = 0' ) );
		/* translators: %d: nº de freguesias */
		$e['msg'] = sprintf( __( 'Limites de %d freguesias carregados.', 'sitio-entreajuda' ), count( $out ) );
		return $e;
	}

	/** 3. Coordenadas e freguesia, 25 CPs em paralelo, durante ~25 s. */
	private static function etapa_geo( $e ) {
		global $wpdb;
		$poligonos = (array) get_option( 'sitio_poligonos', array() );
		$t0        = microtime( true );

		while ( microtime( true ) - $t0 < 25 ) {
			if ( $e['refazer'] ) {
				$linhas = $wpdb->get_results( $wpdb->prepare( 'SELECT codigo_postal, concelho, freguesia FROM ' . Sitio_DB::t_cps() . ' WHERE codigo_postal > %s ORDER BY codigo_postal LIMIT 25', (string) $e['cursor'] ) );
			} else {
				$linhas = $wpdb->get_results( 'SELECT codigo_postal, concelho, freguesia FROM ' . Sitio_DB::t_cps() . ' WHERE geo_estado = 0 ORDER BY codigo_postal LIMIT 25' );
			}
			if ( ! $linhas ) {
				$e['etapa'] = 'vizinhos';
				$e['msg']   = __( 'Coordenadas e freguesias calculadas.', 'sitio-entreajuda' );
				return $e;
			}

			$pedidos = array();
			foreach ( $linhas as $l ) {
				$pedidos[ $l->codigo_postal ] = array( 'url' => Sitio_Geo::API . $l->codigo_postal, 'type' => 'GET' );
			}
			$respostas = self::pedir_varios( $pedidos );
			if ( ! $respostas ) {
				throw new Exception( 'geoapi.pt indisponível' );
			}

			foreach ( $linhas as $l ) {
				$e['cursor'] = $l->codigo_postal;
				$r           = isset( $respostas[ $l->codigo_postal ] ) ? $respostas[ $l->codigo_postal ] : null;

				if ( null === $r ) {
					continue; // Falha de rede: fica para a próxima passagem.
				}
				if ( 200 !== $r['code'] ) {
					$wpdb->update( Sitio_DB::t_cps(), array( 'geo_estado' => 2 ), array( 'codigo_postal' => $l->codigo_postal ), array( '%d' ), array( '%s' ) );
					++$e['feitos'];
					continue;
				}
				$j = json_decode( $r['body'], true );
				$i = is_array( $j ) ? Sitio_Geo::interpretar( $j, $l->concelho, $poligonos ) : array( 'lat' => null, 'lon' => null, 'freguesia' => '' );

				$dados = array( 'geo_estado' => null === $i['lat'] ? 2 : 1 );
				$fmt   = array( '%d' );
				if ( null !== $i['lat'] ) {
					$dados['lat'] = $i['lat'];
					$dados['lon'] = $i['lon'];
					array_push( $fmt, '%f', '%f' );
				}
				if ( '' !== $i['freguesia'] && ( $e['refazer'] || '' === $l->freguesia ) ) {
					$dados['freguesia'] = $i['freguesia'];
					$fmt[]              = '%s';
				}
				$wpdb->update( Sitio_DB::t_cps(), $dados, array( 'codigo_postal' => $l->codigo_postal ), $fmt, array( '%s' ) );
				++$e['feitos'];
			}
		}
		/* translators: 1: feitos, 2: total */
		$e['msg'] = sprintf( __( 'A calcular coordenadas e freguesias: %1$d de %2$d.', 'sitio-entreajuda' ), $e['feitos'], $e['total'] );
		return $e;
	}

	/** Pedidos HTTP em paralelo (Requests), com alternativa sequencial. */
	private static function pedir_varios( array $pedidos ) {
		$out = array();
		if ( class_exists( '\WpOrg\Requests\Requests' ) ) {
			$resp = \WpOrg\Requests\Requests::request_multiple( $pedidos, array( 'timeout' => 15, 'connect_timeout' => 8 ) );
			foreach ( $resp as $k => $r ) {
				if ( $r instanceof \WpOrg\Requests\Response ) {
					$out[ $k ] = array( 'code' => (int) $r->status_code, 'body' => $r->body );
				}
			}
			return $out;
		}
		foreach ( $pedidos as $k => $p ) {
			$r = wp_remote_get( $p['url'], array( 'timeout' => 10 ) );
			if ( ! is_wp_error( $r ) ) {
				$out[ $k ] = array( 'code' => (int) wp_remote_retrieve_response_code( $r ), 'body' => wp_remote_retrieve_body( $r ) );
			}
		}
		return $out;
	}

	/**
	 * Coordenadas estimadas (geo_estado = 3) para CPs sem moradas no INE
	 * (apartados, grandes clientes): média dos CPs vizinhos com coordenadas,
	 * dentro do mesmo prefixo de 4 dígitos e do mesmo concelho.
	 *
	 * @return int Nº de CPs estimados.
	 */
	public static function estimar_coordenadas() {
		global $wpdb;
		$t      = Sitio_DB::t_cps();
		$linhas = $wpdb->get_results( "SELECT codigo_postal, cp_numerico, concelho, lat, lon FROM {$t} ORDER BY cp_numerico" );
		$n      = count( $linhas );
		$feitos = 0;

		for ( $i = 0; $i < $n; $i++ ) {
			$l = $linhas[ $i ];
			if ( null !== $l->lat ) {
				continue;
			}
			$cp4  = (int) floor( $l->cp_numerico / 1000 );
			$viz  = array();
			foreach ( array( -1, 1 ) as $dir ) {
				for ( $k = $i + $dir; $k >= 0 && $k < $n; $k += $dir ) {
					$o = $linhas[ $k ];
					if ( (int) floor( $o->cp_numerico / 1000 ) !== $cp4 || $o->concelho !== $l->concelho ) {
						break;
					}
					if ( null !== $o->lat ) {
						$viz[] = $o;
						break;
					}
				}
			}
			if ( ! $viz ) {
				continue;
			}
			$lat = array_sum( array_map( function ( $v ) { return (float) $v->lat; }, $viz ) ) / count( $viz );
			$lon = array_sum( array_map( function ( $v ) { return (float) $v->lon; }, $viz ) ) / count( $viz );
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET lat = %f, lon = %f, geo_estado = 3 WHERE codigo_postal = %s AND lat IS NULL", $lat, $lon, $l->codigo_postal ) );
			++$feitos; // A linha em memória fica sem coordenadas: estimativas não alimentam outras.
		}
		return $feitos;
	}

	/**
	 * 4. Freguesias em falta: concelho com freguesia única; localidade com o
	 * nome de uma freguesia do concelho; CP anterior e seguinte concordam.
	 */
	private static function etapa_vizinhos( $e ) {
		global $wpdb;
		$t         = Sitio_DB::t_cps();
		$poligonos = (array) get_option( 'sitio_poligonos', array() );
		$por_conc  = array();
		foreach ( $poligonos as $f ) {
			$por_conc[ $f['m'] ][] = Sitio_Geo::limpar_freguesia( $f['f'] );
		}

		$linhas = $wpdb->get_results( "SELECT codigo_postal, concelho, localidade, freguesia FROM {$t} ORDER BY cp_numerico" );
		$fr     = array();
		foreach ( $linhas as $l ) {
			if ( '' !== $l->freguesia ) {
				$fr[ $l->codigo_postal ] = $l->freguesia;
			}
		}
		$novos = array();
		foreach ( $linhas as $l ) {
			if ( isset( $fr[ $l->codigo_postal ] ) ) {
				continue;
			}
			$lista = isset( $por_conc[ $l->concelho ] ) ? $por_conc[ $l->concelho ] : array();
			if ( 1 === count( $lista ) ) {
				$novos[ $l->codigo_postal ] = $lista[0];
				continue;
			}
			foreach ( $lista as $fn ) {
				if ( 0 === strcasecmp( remove_accents( $fn ), remove_accents( $l->localidade ) ) ) {
					$novos[ $l->codigo_postal ] = $fn;
					break;
				}
			}
		}
		$fr = array_merge( $fr, $novos );
		$n  = count( $linhas );
		for ( $i = 0; $i < $n; $i++ ) {
			$l = $linhas[ $i ];
			if ( isset( $fr[ $l->codigo_postal ] ) ) {
				continue;
			}
			$a = null;
			$b = null;
			for ( $k = $i - 1; $k >= 0 && $linhas[ $k ]->concelho === $l->concelho; $k-- ) {
				if ( isset( $fr[ $linhas[ $k ]->codigo_postal ] ) ) {
					$a = $fr[ $linhas[ $k ]->codigo_postal ];
					break;
				}
			}
			for ( $k = $i + 1; $k < $n && $linhas[ $k ]->concelho === $l->concelho; $k++ ) {
				if ( isset( $fr[ $linhas[ $k ]->codigo_postal ] ) ) {
					$b = $fr[ $linhas[ $k ]->codigo_postal ];
					break;
				}
			}
			if ( null !== $a && $a === $b ) {
				$novos[ $l->codigo_postal ] = $a;
			}
		}
		foreach ( $novos as $cp => $f ) {
			$wpdb->update( $t, array( 'freguesia' => $f ), array( 'codigo_postal' => $cp, 'freguesia' => '' ), array( '%s' ), array( '%s', '%s' ) );
		}

		$estimados = self::estimar_coordenadas();

		Sitio_DB::atualizar_localidades_membros();
		Sitio_DB::limpar_cache();

		$e['etapa'] = 'concluido';
		$e['estimados'] = $estimados;
		$e['fim']   = time();
		/* translators: 1: freguesias preenchidas, 2: coordenadas estimadas */
		$e['msg'] = sprintf( __( 'Concluído. %1$d freguesias preenchidas por regras de vizinhança; %2$d coordenadas estimadas a partir de códigos vizinhos.', 'sitio-entreajuda' ), count( $novos ), $estimados );
		return $e;
	}
}
