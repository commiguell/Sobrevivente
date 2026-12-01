<?php
/**
 * Geografia: distância real entre códigos postais, vizinhança com raio
 * automático, rótulos de proximidade que protegem a privacidade e
 * classificação de pontos em freguesias (CAOP).
 *
 * @package SitioEntreajuda
 */

defined( 'ABSPATH' ) || exit;

class Sitio_Geo {

	const API = 'https://json.geoapi.pt/cp/';

	/** Distância em km (fórmula de Haversine). */
	public static function distancia( $lat1, $lon1, $lat2, $lon2 ) {
		$r    = 6371.0;
		$dlat = deg2rad( $lat2 - $lat1 );
		$dlon = deg2rad( $lon2 - $lon1 );
		$a    = sin( $dlat / 2 ) ** 2 + cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( $dlon / 2 ) ** 2;
		return 2 * $r * asin( min( 1, sqrt( $a ) ) );
	}

	/**
	 * Vizinhança de um CP.
	 *
	 * Com coordenadas: os N CPs mais próximos em linha reta (dentro do raio
	 * máximo). Se nesses CPs houver menos publicações do que o mínimo
	 * definido, o raio alarga-se automaticamente, CP a CP, até ao máximo.
	 * Sem coordenadas: método numérico da v1.0.
	 *
	 * @param int $cp_num CP numérico.
	 * @param int $limite Nº mínimo de CPs (0 = definição).
	 * @return array{cps:int[], dist:array<int,float>, raio:float, metodo:string}
	 */
	public static function vizinhanca( $cp_num, $limite = 0 ) {
		global $wpdb;

		$cp_num = (int) $cp_num;
		$limite = $limite > 0 ? (int) $limite : (int) sitio_opcao( 'limite_cps' );
		$limite = max( 1, min( 100, $limite ) );
		$chave  = 'viz_' . wp_cache_get_last_changed( 'sitio' ) . '_' . $cp_num . '_' . $limite;
		$res    = wp_cache_get( $chave, 'sitio' );

		if ( false === $res ) {
			$eu = Sitio_DB::get_cps_info( array( $cp_num ) );
			$eu = isset( $eu[ $cp_num ] ) ? $eu[ $cp_num ] : null;

			if ( ! $eu || null === $eu->lat ) {
				$res = array(
					'cps'    => Sitio_DB::proximos_numerico( $cp_num, $limite ),
					'dist'   => array(),
					'raio'   => 0,
					'metodo' => 'numerico',
				);
			} else {
				$lat  = (float) $eu->lat;
				$lon  = (float) $eu->lon;
				$rmax = max( 1, (float) sitio_opcao( 'raio_max' ) );
				$dlat = $rmax / 111.0;
				$dlon = $rmax / ( 111.0 * max( 0.2, cos( deg2rad( $lat ) ) ) );
				$box  = array( $lat - $dlat, $lat + $dlat, $lon - $dlon, $lon + $dlon );

				if ( 'todos' === sitio_opcao( 'fonte_proximidade' ) ) {
					$sql = $wpdb->prepare( 'SELECT cp_numerico, lat, lon FROM ' . Sitio_DB::t_cps() . ' WHERE lat BETWEEN %f AND %f AND lon BETWEEN %f AND %f', $box );
				} else {
					$sql = $wpdb->prepare(
						'SELECT DISTINCT c.cp_numerico, c.lat, c.lon FROM ' . Sitio_DB::t_membros() . ' m INNER JOIN ' . Sitio_DB::t_cps() . ' c ON c.cp_numerico = m.cp_numerico WHERE c.lat BETWEEN %f AND %f AND c.lon BETWEEN %f AND %f',
						$box
					);
				}

				$cand = array( $cp_num => 0.0 );
				foreach ( (array) $wpdb->get_results( $sql ) as $r ) { // phpcs:ignore
					$d = self::distancia( $lat, $lon, (float) $r->lat, (float) $r->lon );
					if ( $d <= $rmax ) {
						$cand[ (int) $r->cp_numerico ] = isset( $cand[ (int) $r->cp_numerico ] ) ? min( $d, $cand[ (int) $r->cp_numerico ] ) : $d;
					}
				}
				$cand[ $cp_num ] = 0.0;
				asort( $cand );
				$cand = array_slice( $cand, 0, 400, true );

				$sel = array_slice( $cand, 0, $limite, true );
				$min = (int) sitio_opcao( 'min_publicacoes' );

				if ( $min > 0 && count( $cand ) > count( $sel ) ) {
					$n_por_cp = Sitio_DB::contar_visiveis_por_cp( array_keys( $cand ) );
					$total    = 0;
					foreach ( $sel as $c => $d ) {
						$total += isset( $n_por_cp[ $c ] ) ? $n_por_cp[ $c ] : 0;
					}
					foreach ( array_slice( $cand, count( $sel ), null, true ) as $c => $d ) {
						if ( $total >= $min ) {
							break;
						}
						$sel[ $c ] = $d;
						$total    += isset( $n_por_cp[ $c ] ) ? $n_por_cp[ $c ] : 0;
					}
				}

				$res = array(
					'cps'    => array_map( 'intval', array_keys( $sel ) ),
					'dist'   => $sel,
					'raio'   => round( (float) max( $sel ), 1 ),
					'metodo' => 'geo',
				);
			}
			wp_cache_set( $chave, $res, 'sitio', 5 * MINUTE_IN_SECONDS );
		}

		/**
		 * Permite substituir/ajustar a lista de CPs próximos.
		 *
		 * @param int[] $lista  CPs numéricos.
		 * @param int   $cp_num CP de referência.
		 */
		$res['cps'] = array_values( array_unique( array_map( 'intval', (array) apply_filters( 'sitio_codigos_postais_proximos', $res['cps'], $cp_num ) ) ) );

		return $res;
	}

	/**
	 * Rótulo de proximidade. Nunca revela «a mesma rua»: no mínimo diz
	 * «Na tua freguesia» ou «A menos de 1 km».
	 *
	 * @param int   $meu    CP numérico de quem vê.
	 * @param int   $outro  CP numérico da publicação.
	 * @param array $info   Mapa cp => info (Sitio_DB::get_cps_info).
	 * @return string
	 */
	public static function rotulo( $meu, $outro, array $info ) {
		$a = isset( $info[ $meu ] ) ? $info[ $meu ] : null;
		$b = isset( $info[ $outro ] ) ? $info[ $outro ] : null;

		if ( $a && $b && '' !== $a->freguesia && $a->freguesia === $b->freguesia && $a->concelho === $b->concelho ) {
			return __( 'Na tua freguesia', 'sitio-entreajuda' );
		}
		if ( $a && $b && null !== $a->lat && null !== $b->lat ) {
			$d = self::distancia( (float) $a->lat, (float) $a->lon, (float) $b->lat, (float) $b->lon );
			foreach ( array( 1, 2, 5, 10 ) as $km ) {
				if ( $d < $km ) {
					/* translators: %d: km */
					return sprintf( __( 'A menos de %d km', 'sitio-entreajuda' ), $km );
				}
			}
			return __( 'A mais de 10 km', 'sitio-entreajuda' );
		}
		return (int) $meu === (int) $outro ? __( 'Na tua zona', 'sitio-entreajuda' ) : __( 'Zona próxima', 'sitio-entreajuda' );
	}

	/* ---------------------------------------------------------------------
	 * Freguesias (CAOP) e dados abertos (geoapi.pt).
	 * ------------------------------------------------------------------ */

	/** Ponto [lon,lat] dentro de um anel (ray casting). */
	private static function no_anel( $x, $y, $anel ) {
		$dentro = false;
		$n      = count( $anel );
		for ( $i = 0, $j = $n - 1; $i < $n; $j = $i++ ) {
			$xi = $anel[ $i ][0];
			$yi = $anel[ $i ][1];
			$xj = $anel[ $j ][0];
			$yj = $anel[ $j ][1];
			if ( ( ( $yi > $y ) !== ( $yj > $y ) ) && ( $x < ( $xj - $xi ) * ( $y - $yi ) / ( ( $yj - $yi ) ? ( $yj - $yi ) : 1e-12 ) + $xi ) ) {
				$dentro = ! $dentro;
			}
		}
		return $dentro;
	}

	/** Freguesia de uma coordenada (restrita a um concelho quando indicado). */
	public static function freguesia_em( $lat, $lon, $concelho, array $poligonos ) {
		foreach ( $poligonos as $f ) {
			if ( $concelho && $f['m'] !== $concelho ) {
				continue;
			}
			if ( $lon < $f['bb'][0] || $lon > $f['bb'][2] || $lat < $f['bb'][1] || $lat > $f['bb'][3] ) {
				continue;
			}
			foreach ( $f['r'] as $anel ) {
				if ( self::no_anel( $lon, $lat, $anel ) ) {
					return $f['f'];
				}
			}
		}
		return null;
	}

	/** "Funchal (Sé)" => "Sé". */
	public static function limpar_freguesia( $nome ) {
		return preg_match( '/^.+ \((.+)\)$/u', (string) $nome, $m ) ? $m[1] : (string) $nome;
	}

	/**
	 * Interpreta a resposta do geoapi.pt para um CP: centro e freguesia da
	 * maioria das moradas.
	 *
	 * @param array  $j         JSON decodificado.
	 * @param string $concelho  Concelho conhecido (ou '').
	 * @param array  $poligonos Polígonos das freguesias (pode ser vazio).
	 * @return array{lat:?float, lon:?float, freguesia:string, concelho:string, localidade:string}
	 */
	public static function interpretar( array $j, $concelho, array $poligonos ) {
		$concelho = $concelho ? $concelho : ( isset( $j['Concelho'] ) ? (string) $j['Concelho'] : '' );
		$out      = array(
			'lat'        => null,
			'lon'        => null,
			'freguesia'  => '',
			'concelho'   => $concelho,
			'localidade' => isset( $j['Localidade'] ) && is_string( $j['Localidade'] ) ? $j['Localidade'] : '',
		);

		if ( ! empty( $j['centro'][0] ) ) {
			$out['lat'] = round( (float) $j['centro'][0], 6 );
			$out['lon'] = round( (float) $j['centro'][1], 6 );
		}

		if ( $poligonos ) {
			$votos = array();
			foreach ( ( isset( $j['pontos'] ) ? (array) $j['pontos'] : array() ) as $p ) {
				if ( empty( $p['coordenadas'][0] ) ) {
					continue;
				}
				$f = self::freguesia_em( (float) $p['coordenadas'][0], (float) $p['coordenadas'][1], $concelho, $poligonos );
				if ( $f ) {
					$votos[ $f ] = ( isset( $votos[ $f ] ) ? $votos[ $f ] : 0 ) + 1;
				}
			}
			if ( ! $votos && null !== $out['lat'] ) {
				$f = self::freguesia_em( $out['lat'], $out['lon'], $concelho, $poligonos );
				if ( $f ) {
					$votos[ $f ] = 1;
				}
			}
			if ( $votos ) {
				arsort( $votos );
				$out['freguesia'] = self::limpar_freguesia( (string) array_key_first( $votos ) );
			}
		}
		return $out;
	}

	/**
	 * Garante que um CP tem coordenadas (consulta rápida ao geoapi.pt na
	 * adesão, quando o CP ainda não foi sincronizado). Falhas são silenciosas:
	 * o plugin recorre ao método numérico.
	 */
	public static function garantir_cp( $cp ) {
		$linha = Sitio_DB::get_cp( $cp );
		if ( $linha && null !== $linha->lat ) {
			return;
		}
		$r = wp_remote_get( self::API . rawurlencode( $cp ), array( 'timeout' => 6 ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return;
		}
		$j = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( ! is_array( $j ) ) {
			return;
		}
		$i = self::interpretar( $j, $linha ? $linha->concelho : '', (array) get_option( 'sitio_poligonos', array() ) );
		Sitio_DB::guardar_cp(
			$cp,
			array(
				'freguesia'  => $linha && $linha->freguesia ? '' : $i['freguesia'],
				'concelho'   => $i['concelho'],
				'localidade' => $i['localidade'],
				'lat'        => $i['lat'],
				'lon'        => $i['lon'],
				'geo_estado' => null === $i['lat'] ? 2 : 1,
			)
		);
		Sitio_DB::limpar_cache();
	}
}
