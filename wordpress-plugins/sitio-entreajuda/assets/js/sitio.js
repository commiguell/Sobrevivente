/**
 * Sítio - Entreajuda Local — interface (JavaScript Vanilla, sem dependências).
 *
 * Fala com a API REST (sitio/v1) e usa delegação de eventos no contentor
 * #sitio-app, por isso o HTML devolvido pelo servidor funciona sem voltar a
 * ligar eventos.
 */
( function () {
	'use strict';

	var cfg = window.SitioCfg || {};
	var txt = cfg.txt || {};
	var app = document.getElementById( 'sitio-app' );
	if ( ! app ) {
		return;
	}

	var conteudo   = document.getElementById( 'sitio-conteudo' );
	var dlgAdesao  = document.getElementById( 'sitio-dialogo' );
	var formAd     = document.getElementById( 'sitio-form-adesao' );
	var dlgMsg     = document.getElementById( 'sitio-dialogo-msg' );
	var formMsg    = document.getElementById( 'sitio-form-msg' );
	var dlgEditar  = document.getElementById( 'sitio-dialogo-editar' );
	var formEditar = document.getElementById( 'sitio-form-editar' );
	var dlgDen     = document.getElementById( 'sitio-dialogo-denuncia' );
	var formDen    = document.getElementById( 'sitio-form-denuncia' );
	var dlgConf    = document.getElementById( 'sitio-confirmar' );
	var toastEl    = app.querySelector( '.sitio-toast' );
	var filtroAtual = '';
	var fotos = new WeakMap(); // form => Blob (fotografia já reduzida).
	var toastTimer;

	/* -------------------------------------------------------------------
	 * API REST.
	 * ---------------------------------------------------------------- */

	function api( metodo, caminho, dados ) {
		var opcoes = {
			method: metodo,
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce }
		};
		if ( dados instanceof FormData ) {
			opcoes.body = dados;
		} else if ( dados ) {
			var fd = new FormData();
			Object.keys( dados ).forEach( function ( k ) { fd.append( k, dados[ k ] ); } );
			opcoes.body = fd;
		}
		return fetch( cfg.api + caminho, opcoes )
			.then( function ( r ) {
				return r.json().catch( function () { return {}; } ).then( function ( j ) {
					if ( ! r.ok ) {
						throw new Error( ( j && j.message ) ? j.message : txt.erro );
					}
					return j;
				} );
			} );
	}

	/* -------------------------------------------------------------------
	 * Utilitários.
	 * ---------------------------------------------------------------- */

	function toast( msg, erro, link ) {
		if ( ! toastEl ) { return; }
		clearTimeout( toastTimer );
		toastEl.textContent = msg;
		if ( link ) {
			var a = document.createElement( 'a' );
			a.href = link.url;
			a.textContent = link.texto;
			toastEl.appendChild( document.createTextNode( ' ' ) );
			toastEl.appendChild( a );
		}
		toastEl.classList.toggle( 'is-erro', !! erro );
		toastEl.hidden = false;
		toastEl.style.animation = 'none';
		void toastEl.offsetWidth;
		toastEl.style.animation = '';
		toastTimer = setTimeout( function () { toastEl.hidden = true; }, link ? 7000 : 3800 );
	}

	function mostrarErro( form, msg ) {
		var el = form && form.querySelector( '.sitio-erro' );
		if ( ! el ) { if ( msg ) { toast( msg, true ); } return; }
		el.textContent = msg || '';
		el.hidden = ! msg;
	}

	function ocupado( btn, sim ) {
		if ( ! btn ) { return; }
		btn.disabled = sim;
		btn.setAttribute( 'aria-busy', sim ? 'true' : 'false' );
	}

	function fragmento( html ) {
		var t = document.createElement( 'template' );
		t.innerHTML = ( html || '' ).trim();
		return t.content;
	}

	function atualizarContador( el ) {
		if ( ! el || ! el.id ) { return; }
		var cont = app.querySelector( '[data-sitio-contador="' + el.id + '"]' );
		if ( cont ) {
			var max = parseInt( el.getAttribute( 'maxlength' ), 10 ) || 0;
			cont.textContent = el.value.length + '/' + max;
			cont.classList.toggle( 'is-limite', !! max && el.value.length >= max * 0.9 );
		}
	}

	/* -------------------------------------------------------------------
	 * Modais: abrir/fechar com devolução do foco e confirmação própria.
	 * ---------------------------------------------------------------- */

	var suportaDialog = typeof HTMLDialogElement === 'function';

	function abrir( dlg, foco ) {
		if ( ! dlg ) { return; }
		dlg._opener = document.activeElement;
		if ( suportaDialog && dlg.showModal ) {
			if ( ! dlg.open ) { dlg.showModal(); }
		} else {
			dlg.classList.add( 'is-inline' );
			dlg.setAttribute( 'open', '' );
		}
		if ( foco ) { setTimeout( function () { foco.focus(); }, 30 ); }
	}

	function fechar( dlg ) {
		if ( ! dlg ) { return; }
		if ( suportaDialog && dlg.open && dlg.close ) {
			dlg.close();
		} else {
			dlg.removeAttribute( 'open' );
			devolverFoco( dlg );
		}
	}

	function devolverFoco( dlg ) {
		var o = dlg._opener;
		dlg._opener = null;
		if ( o && document.contains( o ) && o.focus ) { o.focus(); }
	}

	app.querySelectorAll( 'dialog' ).forEach( function ( d ) {
		d.addEventListener( 'close', function () { devolverFoco( d ); } );
		d.addEventListener( 'click', function ( e ) {
			if ( e.target === d ) { fechar( d ); } // Clique no fundo.
		} );
	} );

	function confirmar( msg ) {
		if ( ! dlgConf || ! suportaDialog ) {
			return Promise.resolve( window.confirm( msg ) );
		}
		dlgConf.querySelector( '.sitio-confirmar__msg' ).textContent = msg;
		return new Promise( function ( resolver ) {
			function fim( e ) {
				var b = e.target.closest( '[data-sitio-conf]' );
				if ( ! b && e.type === 'click' && e.target !== dlgConf ) { return; }
				dlgConf.removeEventListener( 'click', fim );
				dlgConf.removeEventListener( 'cancel', fim );
				fechar( dlgConf );
				resolver( !! b && b.getAttribute( 'data-sitio-conf' ) === 'sim' );
			}
			dlgConf.addEventListener( 'click', fim );
			dlgConf.addEventListener( 'cancel', fim );
			abrir( dlgConf, dlgConf.querySelector( '[data-sitio-conf="sim"]' ) );
		} );
	}

	/* -------------------------------------------------------------------
	 * Código postal: máscara 9XXX-XXX e validação (9000–9499).
	 * ---------------------------------------------------------------- */

	function mascaraCp( v ) {
		var d = String( v ).replace( /\D/g, '' ).slice( 0, 7 );
		return d.length > 4 ? d.slice( 0, 4 ) + '-' + d.slice( 4 ) : d;
	}

	function cpValido( v ) {
		var m = /^(9\d{3})-(\d{3})$/.exec( v );
		if ( ! m ) { return false; }
		var cp4 = parseInt( m[ 1 ], 10 );
		return cp4 >= 9000 && cp4 <= 9499;
	}

	app.addEventListener( 'input', function ( e ) {
		var el = e.target;
		if ( el.id === 'sitio-cp' ) {
			var pos = el.selectionStart;
			var antes = el.value.length;
			el.value = mascaraCp( el.value );
			if ( pos !== null && document.activeElement === el ) {
				var nova = pos + ( el.value.length - antes );
				try { el.setSelectionRange( nova, nova ); } catch ( err ) {}
			}
			if ( el.getAttribute( 'aria-invalid' ) === 'true' && cpValido( el.value ) ) {
				el.removeAttribute( 'aria-invalid' );
				mostrarErro( formAd, '' );
			}
		}
		if ( el.getAttribute( 'aria-invalid' ) === 'true' && el.value.trim().length >= 3 && el.id !== 'sitio-cp' ) {
			el.removeAttribute( 'aria-invalid' );
		}
		atualizarContador( el );
	} );

	/* -------------------------------------------------------------------
	 * Fotografias: reduzidas no dispositivo (≤1600 px, JPEG) — mais rápido
	 * em dados móveis e sem metadados. O servidor volta a limpar.
	 * ---------------------------------------------------------------- */

	function carregarImagem( ficheiro ) {
		if ( window.createImageBitmap ) {
			return createImageBitmap( ficheiro, { imageOrientation: 'from-image' } ).catch( function () {
				return createImageBitmap( ficheiro );
			} );
		}
		return new Promise( function ( ok, falha ) {
			var img = new Image();
			img.onload = function () { ok( img ); };
			img.onerror = falha;
			img.src = URL.createObjectURL( ficheiro );
		} );
	}

	function reduzir( ficheiro ) {
		return carregarImagem( ficheiro ).then( function ( img ) {
			var max = 1600;
			var w = img.width, h = img.height;
			var f = Math.min( 1, max / Math.max( w, h ) );
			var c = document.createElement( 'canvas' );
			c.width = Math.round( w * f );
			c.height = Math.round( h * f );
			var ctx = c.getContext( '2d' );
			ctx.fillStyle = '#fff';
			ctx.fillRect( 0, 0, c.width, c.height );
			ctx.drawImage( img, 0, 0, c.width, c.height );
			return new Promise( function ( ok ) { c.toBlob( ok, 'image/jpeg', 0.85 ); } );
		} );
	}

	function fotoCampo( form ) {
		return form ? form.querySelector( '[data-sitio-fotocampo]' ) : null;
	}

	function mostrarPrevia( form, url ) {
		var campo = fotoCampo( form );
		if ( ! campo ) { return; }
		var previa = campo.querySelector( '.sitio-fotocampo__previa' );
		var rotulo = campo.querySelector( '[data-sitio-foto-rotulo]' );
		previa.hidden = ! url;
		previa.querySelector( 'img' ).src = url || '';
		if ( rotulo ) { rotulo.textContent = url ? txt.fotoTrocar : txt.fotoAdd; }
	}

	function limparFoto( form ) {
		fotos.delete( form );
		var campo = fotoCampo( form );
		if ( campo ) { campo.querySelector( '[data-sitio-foto]' ).value = ''; }
		mostrarPrevia( form, '' );
	}

	app.addEventListener( 'change', function ( e ) {
		var el = e.target;

		if ( el.matches( '[data-sitio-foto]' ) && el.files && el.files[ 0 ] ) {
			var form = el.closest( 'form' );
			var f = el.files[ 0 ];
			if ( ! /^image\/(jpeg|png|webp|heic|heif)$/i.test( f.type ) && ! /\.(jpe?g|png|webp|heic|heif)$/i.test( f.name ) ) {
				mostrarErro( form, txt.fotoInvalida );
				el.value = '';
				return;
			}
			mostrarErro( form, '' );
			reduzir( f ).then( function ( blob ) {
				if ( ! blob ) { throw new Error( 'blob' ); }
				fotos.set( form, blob );
				mostrarPrevia( form, URL.createObjectURL( blob ) );
				var rem = form.querySelector( '[name="remover_foto"]' );
				if ( rem ) { rem.checked = false; }
			} ).catch( function () {
				// Não foi possível reduzir (ex.: HEIC no Chrome): envia o original.
				if ( f.size > ( cfg.fotoMaxMb || 8 ) * 1048576 ) {
					mostrarErro( form, txt.fotoGrande );
					el.value = '';
					return;
				}
				fotos.set( form, f );
				mostrarPrevia( form, URL.createObjectURL( f ) );
			} );
			return;
		}

		if ( el.name === 'tipo' && cfg.exemplos ) {
			var t = el.closest( 'form' ).querySelector( '[name="titulo"]' );
			if ( t && cfg.exemplos[ el.value ] ) { t.placeholder = cfg.exemplos[ el.value ]; }
		}
	} );

	/* -------------------------------------------------------------------
	 * Adesão / alteração.
	 * ---------------------------------------------------------------- */

	function definirModo( modo ) {
		if ( ! formAd ) { return; }
		formAd.modo.value = modo;
		var h = document.getElementById( 'sitio-dialogo-titulo' );
		var b = formAd.querySelector( 'button[type="submit"]' );
		var s = formAd.querySelector( '[data-sitio-sair]' );
		if ( h ) { h.textContent = h.getAttribute( 'data-titulo-' + modo ); }
		if ( b ) { b.textContent = b.getAttribute( 'data-rotulo-' + modo ); }
		if ( s ) { s.hidden = modo !== 'alterar'; }
	}

	if ( formAd ) {
		formAd.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var nome = formAd.nome.value.trim();
			var cp   = mascaraCp( formAd.cp.value );
			formAd.cp.value = cp;

			if ( nome.length < 2 ) {
				formAd.nome.setAttribute( 'aria-invalid', 'true' );
				formAd.nome.focus();
				return;
			}
			formAd.nome.removeAttribute( 'aria-invalid' );
			if ( ! cpValido( cp ) ) {
				formAd.cp.setAttribute( 'aria-invalid', 'true' );
				mostrarErro( formAd, txt.cpInvalido );
				formAd.cp.focus();
				return;
			}

			var btn  = formAd.querySelector( 'button[type="submit"]' );
			var modo = formAd.modo.value;
			var notif = formAd.querySelector( '[name="notificar"]' );
			var res   = formAd.querySelector( '[name="resumo"]' );
			ocupado( btn, true );
			mostrarErro( formAd, '' );

			api( 'POST', 'eu', {
				nome: nome,
				cp: cp,
				notificar: notif && notif.checked ? '1' : '0',
				resumo: res && res.checked ? '1' : '0'
			} ).then( function ( d ) {
				conteudo.innerHTML = d.html;
				fechar( dlgAdesao );
				definirModo( 'alterar' );
				formAd.nome.value = d.membro.nome;
				formAd.cp.value   = d.membro.codigo_postal;
				filtroAtual = '';
				toast( d.novo ? txt.aderiu : txt.guardado );
				if ( modo === 'aderir' ) {
					var t = document.getElementById( 'sitio-titulo' );
					if ( t ) { t.focus(); }
				}
			} ).catch( function ( err ) {
				mostrarErro( formAd, err.message );
			} ).then( function () { ocupado( btn, false ); } );
		} );
	}

	/* -------------------------------------------------------------------
	 * Publicar e editar.
	 * ---------------------------------------------------------------- */

	function validarPublicacao( form ) {
		var ok = true;
		[ form.titulo, form.frase ].forEach( function ( c ) {
			if ( c.value.trim().length < 3 ) {
				c.setAttribute( 'aria-invalid', 'true' );
				if ( ok ) { c.focus(); }
				ok = false;
			} else {
				c.removeAttribute( 'aria-invalid' );
			}
		} );
		return ok;
	}

	function dadosPublicacao( form ) {
		var fd = new FormData();
		var tipo = form.querySelector( 'input[name="tipo"]:checked' );
		fd.append( 'tipo', tipo ? tipo.value : 'dou' );
		fd.append( 'titulo', form.titulo.value.trim() );
		fd.append( 'frase', form.frase.value.trim() );
		var foto = fotos.get( form );
		if ( foto ) { fd.append( 'foto', foto, 'foto.jpg' ); }
		var rem = form.querySelector( '[name="remover_foto"]' );
		if ( rem && rem.checked ) { fd.append( 'remover_foto', '1' ); }
		return fd;
	}

	function substituirCartao( id, html ) {
		var antigo = document.getElementById( 'sitio-pub-' + id );
		var novo = fragmento( html );
		if ( antigo ) {
			antigo.replaceWith( novo );
		}
	}

	function removerCartao( card ) {
		if ( ! card ) { return; }
		card.classList.add( 'is-sair' );
		setTimeout( function () {
			card.remove();
			vazioSeNecessario();
		}, 260 );
	}

	app.addEventListener( 'submit', function ( e ) {
		var form = e.target;

		if ( form.id === 'sitio-form-publicar' ) {
			e.preventDefault();
			if ( ! validarPublicacao( form ) ) { return; }
			var btn = form.querySelector( 'button[type="submit"]' );
			var tipo = form.querySelector( 'input[name="tipo"]:checked' );
			ocupado( btn, true );
			mostrarErro( form, '' );

			api( 'POST', 'publicacoes', dadosPublicacao( form ) ).then( function ( d ) {
				var feed = document.getElementById( 'sitio-feed' );
				if ( feed ) {
					var vazio = feed.querySelector( '.sitio-vazio' );
					if ( vazio ) { vazio.remove(); }
					if ( ! filtroAtual || ( tipo && tipo.value === filtroAtual ) ) {
						feed.insertBefore( fragmento( d.html ), feed.firstChild );
					}
				}
				form.titulo.value = '';
				form.frase.value  = '';
				atualizarContador( form.titulo );
				atualizarContador( form.frase );
				limparFoto( form );
				toast( txt.publicado );
			} ).catch( function ( err ) {
				mostrarErro( form, err.message );
			} ).then( function () { ocupado( btn, false ); } );
			return;
		}

		if ( form.id === 'sitio-form-editar' ) {
			e.preventDefault();
			if ( ! validarPublicacao( form ) ) { return; }
			var b2 = form.querySelector( 'button[type="submit"]' );
			var id = form.id_pub;
			ocupado( b2, true );
			mostrarErro( form, '' );
			api( 'POST', 'publicacoes/' + id, dadosPublicacao( form ) ).then( function ( d ) {
				substituirCartao( id, d.html );
				fechar( dlgEditar );
				toast( txt.editado );
			} ).catch( function ( err ) {
				mostrarErro( form, err.message );
			} ).then( function () { ocupado( b2, false ); } );
			return;
		}

		if ( form.id === 'sitio-form-msg' ) {
			e.preventDefault();
			var texto = form.texto.value.trim();
			if ( texto.length < 2 ) {
				form.texto.setAttribute( 'aria-invalid', 'true' );
				form.texto.focus();
				return;
			}
			var b3 = form.querySelector( 'button[type="submit"]' );
			ocupado( b3, true );
			mostrarErro( form, '' );
			api( 'POST', 'publicacoes/' + form.id_pub + '/mensagem', { texto: texto } ).then( function ( d ) {
				form.texto.value = '';
				atualizarContador( form.texto );
				fechar( dlgMsg );
				toast( txt.enviada, false, { url: d.url, texto: txt.verConversa } );
			} ).catch( function ( err ) {
				mostrarErro( form, err.message );
			} ).then( function () { ocupado( b3, false ); } );
			return;
		}

		if ( form.id === 'sitio-form-denuncia' ) {
			e.preventDefault();
			var b4 = form.querySelector( 'button[type="submit"]' );
			var motivo = form.querySelector( 'input[name="motivo"]:checked' );
			var pid = form.id_pub;
			ocupado( b4, true );
			api( 'POST', 'publicacoes/' + pid + '/denuncia', { motivo: motivo ? motivo.value : 'outro' } ).then( function () {
				fechar( dlgDen );
				removerCartao( document.getElementById( 'sitio-pub-' + pid ) );
				toast( txt.denunciado );
			} ).catch( function ( err ) {
				mostrarErro( form, err.message );
			} ).then( function () { ocupado( b4, false ); } );
		}
	} );

	function abrirEditar( card ) {
		var d;
		try { d = JSON.parse( card.getAttribute( 'data-sitio-dados' ) ); } catch ( err ) { return; }
		formEditar.id_pub = d.id;
		var radio = formEditar.querySelector( 'input[name="tipo"][value="' + d.tipo + '"]' );
		if ( radio ) { radio.checked = true; }
		formEditar.titulo.value = d.titulo;
		formEditar.frase.value  = d.frase;
		atualizarContador( formEditar.titulo );
		atualizarContador( formEditar.frase );
		mostrarErro( formEditar, '' );
		fotos.delete( formEditar );
		var campo = fotoCampo( formEditar );
		if ( campo ) { campo.querySelector( '[data-sitio-foto]' ).value = ''; }
		mostrarPrevia( formEditar, d.foto || '' );
		var rem = formEditar.querySelector( '[data-sitio-remover-foto]' );
		if ( rem ) {
			rem.hidden = ! d.foto;
			rem.querySelector( 'input' ).checked = false;
		}
		abrir( dlgEditar, formEditar.titulo );
	}

	/* -------------------------------------------------------------------
	 * Cliques (delegação).
	 * ---------------------------------------------------------------- */

	app.addEventListener( 'click', function ( e ) {
		var el;

		// Fecha menus «⋯» abertos ao clicar fora.
		app.querySelectorAll( 'details.sitio-menu[open]' ).forEach( function ( m ) {
			if ( ! m.contains( e.target ) ) { m.removeAttribute( 'open' ); }
		} );

		if ( ( el = e.target.closest( '[data-sitio-abrir]' ) ) ) {
			var modo = el.getAttribute( 'data-sitio-abrir' );
			definirModo( modo );
			mostrarErro( formAd, '' );
			abrir( dlgAdesao, modo === 'alterar' ? formAd.cp : formAd.nome );
			return;
		}

		if ( ( el = e.target.closest( '[data-sitio-fechar]' ) ) ) {
			fechar( el.closest( 'dialog' ) );
			return;
		}

		if ( ( el = e.target.closest( '[data-sitio-sair]' ) ) ) {
			var botaoSair = el;
			confirmar( txt.confSair ).then( function ( sim ) {
				if ( ! sim ) { return; }
				ocupado( botaoSair, true );
				api( 'DELETE', 'eu' ).then( function ( d ) {
					conteudo.innerHTML = d.html;
					fechar( dlgAdesao );
					definirModo( 'aderir' );
					formAd.cp.value = '';
					toast( txt.saiu );
				} ).catch( function ( err ) {
					toast( err.message, true );
				} ).then( function () { ocupado( botaoSair, false ); } );
			} );
			return;
		}

		if ( ( el = e.target.closest( '[data-sitio-filtro]' ) ) ) {
			var tipo = el.getAttribute( 'data-sitio-filtro' );
			if ( tipo === filtroAtual ) { return; }
			filtroAtual = tipo;
			app.querySelectorAll( '[data-sitio-filtro]' ).forEach( function ( b ) {
				var ativo = b === el;
				b.classList.toggle( 'is-ativo', ativo );
				b.setAttribute( 'aria-pressed', ativo ? 'true' : 'false' );
			} );
			carregarFeed( 0 );
			return;
		}

		if ( ( el = e.target.closest( '[data-sitio-mais]' ) ) ) {
			carregarFeed( parseInt( el.getAttribute( 'data-offset' ), 10 ) || 0 );
			return;
		}

		if ( ( el = e.target.closest( '[data-sitio-foto-remover]' ) ) ) {
			var f = el.closest( 'form' );
			limparFoto( f );
			var rem = f.querySelector( '[name="remover_foto"]' );
			if ( rem && ! rem.closest( '[data-sitio-remover-foto]' ).hidden ) { rem.checked = true; }
			return;
		}

		if ( ( el = e.target.closest( '[data-sitio-editar]' ) ) ) {
			abrirEditar( el.closest( '.sitio-cartao' ) );
			return;
		}

		if ( ( el = e.target.closest( '[data-sitio-msg]' ) ) ) {
			formMsg.id_pub = el.getAttribute( 'data-sitio-msg' );
			dlgMsg.querySelector( '[data-msg-nome]' ).textContent = el.getAttribute( 'data-nome' );
			dlgMsg.querySelector( '[data-msg-titulo]' ).textContent = el.getAttribute( 'data-titulo' );
			dlgMsg.querySelector( '[data-msg-compor]' ).href = el.getAttribute( 'data-compor' );
			mostrarErro( formMsg, '' );
			abrir( dlgMsg, formMsg.texto );
			return;
		}

		if ( ( el = e.target.closest( '[data-sitio-denunciar]' ) ) ) {
			formDen.id_pub = el.getAttribute( 'data-sitio-denunciar' );
			mostrarErro( formDen, '' );
			el.closest( 'details' ).removeAttribute( 'open' );
			abrir( dlgDen, formDen.querySelector( 'input[name="motivo"]' ) );
			return;
		}

		if ( ( el = e.target.closest( '[data-sitio-acao]' ) ) ) {
			acaoCartao( el );
			return;
		}

		if ( ( el = e.target.closest( '[data-sitio-convidar]' ) ) ) {
			convidar();
		}
	} );

	function acaoCartao( el ) {
		var acao   = el.getAttribute( 'data-sitio-acao' );
		var id     = el.getAttribute( 'data-id' );
		var estado = el.getAttribute( 'data-estado' );
		var precisa  = acao === 'estado' && ( estado === 'concluido' || estado === 'oculto' );
		var pergunta = ( estado === 'oculto' ? txt.confOcultar : txt.confConcluir ) || '?';

		( precisa ? confirmar( pergunta ) : Promise.resolve( true ) ).then( function ( sim ) {
			if ( ! sim ) { return; }
			ocupado( el, true );
			var pedido = acao === 'renovar'
				? api( 'POST', 'publicacoes/' + id + '/renovar' )
				: api( 'POST', 'publicacoes/' + id + '/estado', { estado: estado } );
			pedido.then( function ( d ) {
				if ( d.visivel ) {
					substituirCartao( id, d.html );
				} else {
					removerCartao( document.getElementById( 'sitio-pub-' + id ) );
				}
				toast( acao === 'renovar' ? txt.renovado : ( txt[ estado ] || txt.guardado ) );
			} ).catch( function ( err ) {
				ocupado( el, false );
				toast( err.message, true );
			} );
		} );
	}

	function convidar() {
		var p = cfg.partilha || {};
		if ( navigator.share ) {
			navigator.share( { title: 'Sítio — madeirense.eu', text: p.texto, url: p.url } ).catch( function () {} );
			return;
		}
		var texto = p.texto + ' ' + p.url;
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( texto ).then( function () { toast( txt.copiado ); } );
		} else {
			window.prompt( '', texto );
		}
	}

	/* -------------------------------------------------------------------
	 * Feed (filtros e paginação).
	 * ---------------------------------------------------------------- */

	function carregarFeed( offset ) {
		var feed = document.getElementById( 'sitio-feed' );
		var mais = app.querySelector( '[data-sitio-mais]' );
		if ( ! feed ) { return; }

		if ( offset === 0 ) {
			feed.classList.add( 'is-carregar' );
			feed.setAttribute( 'aria-busy', 'true' );
		}
		ocupado( mais, true );

		var q = 'feed?formato=html&offset=' + offset + '&tipo=' + encodeURIComponent( filtroAtual );
		api( 'GET', q ).then( function ( d ) {
			if ( offset === 0 ) {
				feed.innerHTML = d.html;
			} else {
				feed.appendChild( fragmento( d.html ) );
			}
			if ( mais ) {
				mais.hidden = ! d.mais;
				mais.setAttribute( 'data-offset', d.offset );
			}
		} ).catch( function ( err ) {
			toast( err.message, true );
		} ).then( function () {
			feed.classList.remove( 'is-carregar' );
			feed.removeAttribute( 'aria-busy' );
			ocupado( mais, false );
		} );
	}

	function vazioSeNecessario() {
		var feed = document.getElementById( 'sitio-feed' );
		if ( feed && ! feed.querySelector( '.sitio-cartao' ) ) {
			carregarFeed( 0 );
		}
	}

	// Ligação direta a uma publicação (ex.: a partir de uma notificação).
	if ( /^#sitio-pub-\d+$/.test( location.hash ) ) {
		var alvo = document.querySelector( location.hash );
		if ( alvo ) {
			alvo.classList.add( 'is-destaque' );
			alvo.scrollIntoView( { behavior: 'smooth', block: 'center' } );
		}
	}
} )();
