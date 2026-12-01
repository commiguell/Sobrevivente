<?php
/**
 * Regras de negócio partilhadas pela interface e pela API REST.
 * Cada método valida, aplica permissões e devolve dados ou WP_Error.
 *
 * @package SitioEntreajuda
 */

defined( 'ABSPATH' ) || exit;

class Sitio_Servico {

	const POR_PAGINA = 15;

	private static function erro( $codigo, $msg, $status = 400 ) {
		return new WP_Error( $codigo, $msg, array( 'status' => $status ) );
	}

	public static function pode_moderar() {
		return current_user_can( 'sitio_moderar' ) || current_user_can( 'manage_options' );
	}

	/* ---------------------------------------------------------------------
	 * Adesão.
	 * ------------------------------------------------------------------ */

	/**
	 * Aderir ou alterar nome/CP/preferências.
	 *
	 * @return object|WP_Error Membro.
	 */
	public static function aderir( $uid, $nome, $cp_bruto, $notificar = 1, $resumo = 1 ) {
		$nome = mb_substr( trim( sanitize_text_field( (string) $nome ) ), 0, Sitio_DB::MAX_NOME );
		$cp   = Sitio_DB::normalizar_cp( sanitize_text_field( (string) $cp_bruto ) );

		if ( mb_strlen( $nome ) < 2 ) {
			return self::erro( 'sitio_nome', __( 'Indica um nome com pelo menos 2 caracteres.', 'sitio-entreajuda' ) );
		}
		if ( ! $cp ) {
			return self::erro( 'sitio_cp', __( 'Indica um código postal da Madeira (9000-000 a 9499-999).', 'sitio-entreajuda' ) );
		}

		// Limite de mudanças de código postal (protege a privacidade das zonas).
		$membro  = Sitio_DB::get_membro( $uid );
		$antes   = $membro ? $membro->codigo_postal : (string) get_user_meta( $uid, 'sitio_cp_anterior', true );
		$quando  = (int) get_user_meta( $uid, 'sitio_cp_alterado_em', true );
		$muda    = $antes && $antes !== $cp;
		$dias    = (int) sitio_opcao( 'dias_alterar_cp' );

		if ( $muda && $quando && $dias > 0 && ! self::pode_moderar() && ( time() - $quando ) < $dias * DAY_IN_SECONDS ) {
			return self::erro(
				'sitio_cp_limite',
				sprintf(
					/* translators: 1: nº de dias, 2: data */
					__( 'Só podes mudar de código postal uma vez a cada %1$d dias. Próxima alteração possível a %2$s.', 'sitio-entreajuda' ),
					$dias,
					wp_date( 'd/m/Y', $quando + $dias * DAY_IN_SECONDS )
				),
				429
			);
		}

		Sitio_Geo::garantir_cp( $cp );

		$novo = Sitio_DB::guardar_membro( $uid, $nome, $cp, array( 'notificar' => $notificar, 'resumo' => $resumo ) );
		if ( ! $novo ) {
			return self::erro( 'sitio_bd', __( 'Não foi possível guardar. Tenta de novo.', 'sitio-entreajuda' ), 500 );
		}

		if ( ! $antes || $muda ) {
			update_user_meta( $uid, 'sitio_cp_alterado_em', time() );
			update_user_meta( $uid, 'sitio_cp_anterior', $cp );
		}

		$novo->era_membro = (bool) $membro;
		return $novo;
	}

	/* ---------------------------------------------------------------------
	 * Feed.
	 * ------------------------------------------------------------------ */

	/**
	 * @return array{itens:object[], mais:bool, offset:int, viz:array}|WP_Error
	 */
	public static function feed( $uid, $tipo = '', $offset = 0 ) {
		$membro = Sitio_DB::get_membro( $uid );
		if ( ! $membro ) {
			return self::erro( 'sitio_nao_membro', __( 'Ainda não aderiste ao teu Sítio.', 'sitio-entreajuda' ), 403 );
		}
		$tipo = isset( Sitio_DB::TIPOS[ $tipo ] ) ? $tipo : '';
		$viz  = Sitio_Geo::vizinhanca( (int) $membro->cp_numerico );
		$pubs = Sitio_DB::get_feed( $viz['cps'], $tipo, self::POR_PAGINA + 1, (int) $offset, $uid );
		$mais = count( $pubs ) > self::POR_PAGINA;

		return array(
			'membro' => $membro,
			'itens'  => array_slice( $pubs, 0, self::POR_PAGINA ),
			'mais'   => $mais,
			'offset' => (int) $offset + self::POR_PAGINA,
			'viz'    => $viz,
		);
	}

	/* ---------------------------------------------------------------------
	 * Publicações.
	 * ------------------------------------------------------------------ */

	/** Valida e normaliza tipo/título/frase. */
	private static function validar_campos( $uid, $tipo, $titulo, $frase ) {
		$tipo   = sanitize_key( (string) $tipo );
		$titulo = trim( sanitize_text_field( (string) $titulo ) );
		$frase  = trim( sanitize_textarea_field( (string) $frase ) );

		if ( ! isset( Sitio_DB::TIPOS[ $tipo ] ) ) {
			return self::erro( 'sitio_tipo', __( 'Escolhe o tipo: Dou, Preciso, Procuro ou Troco.', 'sitio-entreajuda' ) );
		}
		if ( mb_strlen( $titulo ) < 3 || mb_strlen( $titulo ) > Sitio_DB::MAX_TITULO ) {
			/* translators: %d: máximo de caracteres */
			return self::erro( 'sitio_titulo', sprintf( __( 'O título deve ter entre 3 e %d caracteres.', 'sitio-entreajuda' ), Sitio_DB::MAX_TITULO ) );
		}
		if ( mb_strlen( $frase ) < 3 || mb_strlen( $frase ) > Sitio_DB::MAX_FRASE ) {
			/* translators: %d: máximo de caracteres */
			return self::erro( 'sitio_frase', sprintf( __( 'A descrição deve ter entre 3 e %d caracteres.', 'sitio-entreajuda' ), Sitio_DB::MAX_FRASE ) );
		}
		if ( self::texto_proibido( $titulo . ' ' . $frase ) ) {
			return self::erro( 'sitio_palavras', __( 'A publicação contém palavras que não são permitidas no Sítio.', 'sitio-entreajuda' ) );
		}

		/**
		 * Permite bloquear uma publicação (ex.: filtro externo).
		 * Devolver WP_Error para recusar.
		 */
		$verif = apply_filters( 'sitio_validar_publicacao', true, compact( 'uid', 'tipo', 'titulo', 'frase' ) );
		if ( is_wp_error( $verif ) ) {
			return $verif;
		}
		return compact( 'tipo', 'titulo', 'frase' );
	}

	/** Lista de palavras proibidas (definições), com fronteiras de palavra. */
	public static function texto_proibido( $txt ) {
		$lista = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', (string) sitio_opcao( 'palavras_proibidas' ) ) ) );
		if ( ! $lista ) {
			return false;
		}
		$norm = remove_accents( mb_strtolower( (string) $txt ) );
		foreach ( $lista as $p ) {
			$p = remove_accents( mb_strtolower( $p ) );
			if ( '' !== $p && preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $p, '/' ) . '(?![\p{L}\p{N}])/u', $norm ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array $dados  tipo, titulo, frase.
	 * @param bool  $tem_foto Se há ficheiro em $_FILES['foto'].
	 * @return object|WP_Error Publicação.
	 */
	public static function publicar( $uid, array $dados, $tem_foto = false ) {
		$membro = Sitio_DB::get_membro( $uid );
		if ( ! $membro ) {
			return self::erro( 'sitio_nao_membro', __( 'Ainda não aderiste ao teu Sítio.', 'sitio-entreajuda' ), 403 );
		}
		$c = self::validar_campos( $uid, $dados['tipo'] ?? '', $dados['titulo'] ?? '', $dados['frase'] ?? '' );
		if ( is_wp_error( $c ) ) {
			return $c;
		}

		$limite = (int) sitio_opcao( 'limite_hora' );
		if ( $limite > 0 && ! self::pode_moderar() && Sitio_DB::contar_recentes( $uid ) >= $limite ) {
			return self::erro( 'sitio_limite', __( 'Já publicaste bastante na última hora. Tenta mais tarde.', 'sitio-entreajuda' ), 429 );
		}

		$foto = 0;
		if ( $tem_foto ) {
			$foto = self::processar_foto( $uid );
			if ( is_wp_error( $foto ) ) {
				return $foto;
			}
		}

		$id = Sitio_DB::criar_publicacao( $uid, $c['tipo'], $c['titulo'], $c['frase'], (int) $membro->cp_numerico, $foto );
		if ( ! $id ) {
			if ( $foto ) {
				wp_delete_attachment( $foto, true );
			}
			return self::erro( 'sitio_bd', __( 'Não foi possível publicar. Tenta de novo.', 'sitio-entreajuda' ), 500 );
		}
		if ( $foto ) {
			wp_update_post( array( 'ID' => $foto, 'post_title' => 'Sítio #' . $id ) );
		}
		return Sitio_DB::get_publicacao( $id );
	}

	/** Publicação que o utilizador pode alterar (autor ou moderador). */
	private static function minha( $uid, $id, $moderador_pode = true ) {
		$p = Sitio_DB::get_publicacao( (int) $id );
		if ( ! $p || ( (int) $p->user_id !== (int) $uid && ! ( $moderador_pode && self::pode_moderar() ) ) ) {
			return self::erro( 'sitio_permissao', __( 'Não podes alterar esta publicação.', 'sitio-entreajuda' ), 403 );
		}
		return $p;
	}

	/** @return object|WP_Error */
	public static function editar( $uid, $id, array $dados, $tem_foto = false, $remover_foto = false ) {
		$p = self::minha( $uid, $id );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$c = self::validar_campos( $uid, $dados['tipo'] ?? '', $dados['titulo'] ?? '', $dados['frase'] ?? '' );
		if ( is_wp_error( $c ) ) {
			return $c;
		}

		$foto = null;
		if ( $tem_foto ) {
			$foto = self::processar_foto( $uid );
			if ( is_wp_error( $foto ) ) {
				return $foto;
			}
			wp_update_post( array( 'ID' => $foto, 'post_title' => 'Sítio #' . (int) $id ) );
		} elseif ( $remover_foto ) {
			$foto = 0;
		}
		if ( null !== $foto && $p->foto_id && (int) $p->foto_id !== (int) $foto ) {
			wp_delete_attachment( (int) $p->foto_id, true );
		}

		Sitio_DB::editar_publicacao( $id, $c['tipo'], $c['titulo'], $c['frase'], $foto );
		return Sitio_DB::get_publicacao( $id );
	}

	/**
	 * Autor: ativo | reservado | concluido. Moderador: também oculto.
	 *
	 * @return object|WP_Error
	 */
	public static function mudar_estado( $uid, $id, $estado ) {
		$p = self::minha( $uid, $id );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$permitidos = array( 'ativo', 'reservado', 'concluido' );
		if ( self::pode_moderar() ) {
			$permitidos[] = 'oculto';
		}
		if ( ! in_array( $estado, $permitidos, true ) ) {
			return self::erro( 'sitio_estado', __( 'Estado inválido.', 'sitio-entreajuda' ) );
		}
		if ( 'oculto' === $p->estado && ! self::pode_moderar() ) {
			return self::erro( 'sitio_oculto', __( 'Esta publicação está em revisão pela moderação.', 'sitio-entreajuda' ), 403 );
		}
		Sitio_DB::set_estado( $id, $estado );
		return Sitio_DB::get_publicacao( $id );
	}

	/** @return object|WP_Error */
	public static function renovar( $uid, $id ) {
		$p = self::minha( $uid, $id, false );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		if ( ! in_array( $p->estado, Sitio_DB::VISIVEIS, true ) ) {
			return self::erro( 'sitio_estado', __( 'Só podes manter ativas publicações visíveis.', 'sitio-entreajuda' ) );
		}
		Sitio_DB::renovar( $id );
		do_action( 'sitio_publicacao_renovada', (int) $id );
		return Sitio_DB::get_publicacao( $id );
	}

	/** @return int|WP_Error */
	public static function denunciar( $uid, $id, $motivo ) {
		$p = Sitio_DB::get_publicacao( (int) $id );
		if ( ! $p || ! in_array( $p->estado, Sitio_DB::VISIVEIS, true ) ) {
			return self::erro( 'sitio_inexistente', __( 'Esta publicação já não está disponível.', 'sitio-entreajuda' ), 404 );
		}
		if ( (int) $p->user_id === (int) $uid ) {
			return self::erro( 'sitio_propria', __( 'Não podes denunciar a tua própria publicação.', 'sitio-entreajuda' ) );
		}
		if ( ! Sitio_DB::get_membro( $uid ) ) {
			return self::erro( 'sitio_nao_membro', __( 'Ainda não aderiste ao teu Sítio.', 'sitio-entreajuda' ), 403 );
		}
		return Sitio_DB::denunciar( $id, $uid, sanitize_key( (string) $motivo ) );
	}

	/* ---------------------------------------------------------------------
	 * Mensagens privadas (fluxo nativo do BuddyBoss).
	 * ------------------------------------------------------------------ */

	/** Pode $de enviar mensagem a $para? (memorizado por pedido) */
	public static function pode_mensagem( $de, $para ) {
		static $cache = array();
		$k = $de . ':' . $para;
		if ( isset( $cache[ $k ] ) ) {
			return $cache[ $k ];
		}
		$ok = function_exists( 'bp_is_active' ) && bp_is_active( 'messages' ) && function_exists( 'messages_new_message' ) && (int) $de !== (int) $para;
		if ( $ok && function_exists( 'bb_messages_user_can_send_message' ) ) {
			$ok = (bool) bb_messages_user_can_send_message( array( 'sender_id' => (int) $de, 'recipients_id' => array( (int) $para ) ) );
		}
		$cache[ $k ] = $ok;
		return $ok;
	}

	/** Bloqueio entre membros do BuddyBoss, nos dois sentidos (memorizado). */
	public static function bloqueado( $autor, $eu ) {
		static $cache = array();
		if ( (int) $autor === (int) $eu || ! function_exists( 'bp_moderation_is_user_blocked' ) ) {
			return false;
		}
		$k = $autor . ':' . $eu;
		if ( ! isset( $cache[ $k ] ) ) {
			$cache[ $k ] = bp_moderation_is_user_blocked( (int) $autor, (int) $eu ) || bp_moderation_is_user_blocked( (int) $eu, (int) $autor );
		}
		return $cache[ $k ];
	}

	/** Ligação «compor mensagem» nativa (alternativa ao envio rápido). */
	public static function link_compor( $de, $para ) {
		$url = wp_nonce_url( trailingslashit( bp_core_get_user_domain( $de ) ) . bp_get_messages_slug() . '/compose/?r=' . bp_core_get_username( $para ) );
		return apply_filters( 'sitio_link_mensagem', $url, $para );
	}

	/**
	 * Envia uma mensagem privada ao autor, com a publicação como contexto.
	 *
	 * @return array{thread:int, url:string}|WP_Error
	 */
	public static function mensagem( $uid, $id, $texto ) {
		$p = Sitio_DB::get_publicacao( (int) $id );
		if ( ! $p || ! in_array( $p->estado, Sitio_DB::VISIVEIS, true ) ) {
			return self::erro( 'sitio_inexistente', __( 'Esta publicação já não está disponível.', 'sitio-entreajuda' ), 404 );
		}
		$autor = (int) $p->user_id;
		if ( ! Sitio_DB::get_membro( $uid ) ) {
			return self::erro( 'sitio_nao_membro', __( 'Ainda não aderiste ao teu Sítio.', 'sitio-entreajuda' ), 403 );
		}
		if ( self::bloqueado( $autor, $uid ) || ! self::pode_mensagem( $uid, $autor ) ) {
			return self::erro( 'sitio_msg_restrita', __( 'Este membro não aceita mensagens de momento.', 'sitio-entreajuda' ), 403 );
		}

		$texto = trim( sanitize_textarea_field( (string) $texto ) );
		if ( mb_strlen( $texto ) < 2 || mb_strlen( $texto ) > Sitio_DB::MAX_MSG ) {
			/* translators: %d: máximo de caracteres */
			return self::erro( 'sitio_msg_texto', sprintf( __( 'A mensagem deve ter entre 2 e %d caracteres.', 'sitio-entreajuda' ), Sitio_DB::MAX_MSG ) );
		}

		$limite = (int) sitio_opcao( 'limite_mensagens_hora' );
		$chave  = 'sitio_msgs_' . $uid;
		$n      = (int) get_transient( $chave );
		if ( $limite > 0 && $n >= $limite && ! self::pode_moderar() ) {
			return self::erro( 'sitio_msg_limite', __( 'Enviaste muitas mensagens na última hora. Tenta mais tarde.', 'sitio-entreajuda' ), 429 );
		}

		$contexto = sprintf(
			/* translators: 1: tipo, 2: título */
			__( 'Sobre a tua publicação no Sítio — %1$s: «%2$s»', 'sitio-entreajuda' ),
			Sitio_DB::TIPOS[ $p->tipo ] ?? '',
			$p->titulo
		);
		$conteudo = wpautop( esc_html( $contexto . "\n\n" . $texto ) );

		$thread = messages_new_message(
			array(
				'sender_id'  => (int) $uid,
				'recipients' => array( $autor ),
				'subject'    => mb_substr( sprintf( 'Sítio: %s', $p->titulo ), 0, 100 ),
				'content'    => $conteudo,
				'error_type' => 'wp_error',
			)
		);
		if ( is_wp_error( $thread ) ) {
			return self::erro( 'sitio_msg_falhou', $thread->get_error_message(), 400 );
		}
		if ( ! $thread ) {
			return self::erro( 'sitio_msg_falhou', __( 'Não foi possível enviar a mensagem.', 'sitio-entreajuda' ), 500 );
		}

		set_transient( $chave, $n + 1, HOUR_IN_SECONDS );
		do_action( 'sitio_mensagem_enviada', (int) $thread, (int) $uid, $autor, (int) $id );

		$url = function_exists( 'bp_get_message_thread_view_link' )
			? bp_get_message_thread_view_link( (int) $thread, (int) $uid )
			: trailingslashit( bp_core_get_user_domain( $uid ) ) . bp_get_messages_slug() . '/view/' . (int) $thread . '/';

		return array( 'thread' => (int) $thread, 'url' => $url );
	}

	/* ---------------------------------------------------------------------
	 * Fotografias.
	 * ------------------------------------------------------------------ */

	/**
	 * Valida, limpa (remove EXIF/GPS, corrige orientação, reduz a 1600 px) e
	 * guarda a fotografia enviada em $_FILES['foto'].
	 *
	 * @return int|WP_Error ID do anexo.
	 */
	public static function processar_foto( $uid ) {
		if ( ! sitio_opcao( 'fotos' ) ) {
			return self::erro( 'sitio_foto_off', __( 'As fotografias estão desativadas.', 'sitio-entreajuda' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification -- validado pelo REST (wp_rest nonce).
		if ( empty( $_FILES['foto']['tmp_name'] ) || UPLOAD_ERR_OK !== (int) ( $_FILES['foto']['error'] ?? 1 ) ) {
			return self::erro( 'sitio_foto_envio', __( 'Falha no envio da fotografia.', 'sitio-entreajuda' ) );
		}
		$max = max( 1, (int) sitio_opcao( 'foto_max_mb' ) ) * MB_IN_BYTES;
		if ( (int) $_FILES['foto']['size'] > $max ) {
			/* translators: %d: MB */
			return self::erro( 'sitio_foto_grande', sprintf( __( 'A fotografia é demasiado grande (máx. %d MB).', 'sitio-entreajuda' ), (int) sitio_opcao( 'foto_max_mb' ) ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		$tipos = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' );
		$tmp   = $_FILES['foto']['tmp_name']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$nome  = sanitize_file_name( wp_unslash( $_FILES['foto']['name'] ?? 'foto.jpg' ) );
		$check = wp_check_filetype_and_ext( $tmp, $nome, $tipos );
		if ( empty( $check['type'] ) || ! @getimagesize( $tmp ) ) { // phpcs:ignore
			return self::erro( 'sitio_foto_tipo', __( 'Envia uma fotografia JPG, PNG ou WebP.', 'sitio-entreajuda' ) );
		}

		self::limpar_imagem( $tmp, $check['type'] );
		clearstatcache( true, $tmp );
		$_FILES['foto']['size'] = filesize( $tmp );
		$_FILES['foto']['name'] = 'sitio-' . $uid . '-' . time() . '.' . ( $check['ext'] ? $check['ext'] : 'jpg' );
		// phpcs:enable

		$att = media_handle_upload( 'foto', 0, array( 'post_title' => 'Sítio', 'post_author' => (int) $uid ), array( 'test_form' => false, 'mimes' => $tipos ) );
		if ( is_wp_error( $att ) ) {
			return self::erro( 'sitio_foto_falhou', $att->get_error_message() );
		}
		update_post_meta( $att, '_sitio_foto', 1 );
		return (int) $att;
	}

	/** Reescreve a imagem sem metadados (EXIF/GPS), com orientação correta e ≤1600 px. */
	private static function limpar_imagem( $caminho, $mime ) {
		$lado = 1600;

		if ( class_exists( 'Imagick' ) ) {
			try {
				$im = new Imagick( $caminho );
				switch ( $im->getImageOrientation() ) {
					case Imagick::ORIENTATION_BOTTOMRIGHT:
						$im->rotateImage( '#000', 180 );
						break;
					case Imagick::ORIENTATION_RIGHTTOP:
						$im->rotateImage( '#000', 90 );
						break;
					case Imagick::ORIENTATION_LEFTBOTTOM:
						$im->rotateImage( '#000', -90 );
						break;
				}
				$im->setImageOrientation( Imagick::ORIENTATION_TOPLEFT );
				$im->stripImage();
				if ( $im->getImageWidth() > $lado || $im->getImageHeight() > $lado ) {
					$im->thumbnailImage( $lado, $lado, true );
				}
				$im->setImageCompressionQuality( 82 );
				$im->writeImage( $caminho );
				$im->clear();
				return true;
			} catch ( Exception $e ) {
				// Tenta com GD.
			}
		}

		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			return false;
		}
		$img = @imagecreatefromstring( (string) file_get_contents( $caminho ) ); // phpcs:ignore
		if ( ! $img ) {
			return false;
		}
		if ( 'image/jpeg' === $mime && function_exists( 'exif_read_data' ) ) {
			$exif = @exif_read_data( $caminho ); // phpcs:ignore
			$o    = isset( $exif['Orientation'] ) ? (int) $exif['Orientation'] : 1;
			$rot  = array( 3 => 180, 6 => -90, 8 => 90 );
			if ( isset( $rot[ $o ] ) ) {
				$img = imagerotate( $img, $rot[ $o ], 0 );
			}
		}
		$w = imagesx( $img );
		$h = imagesy( $img );
		$f = min( 1, $lado / max( $w, $h ) );
		if ( $f < 1 ) {
			$img = imagescale( $img, (int) round( $w * $f ), (int) round( $h * $f ) );
		}
		if ( 'image/png' === $mime ) {
			imagepng( $img, $caminho, 6 );
		} elseif ( 'image/webp' === $mime && function_exists( 'imagewebp' ) ) {
			imagewebp( $img, $caminho, 82 );
		} else {
			imagejpeg( $img, $caminho, 82 );
		}
		return true;
	}
}
