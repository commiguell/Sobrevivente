/**
 * Sítio - Entreajuda Local — interface (JavaScript Vanilla, sem dependências).
 *
 * Usa delegação de eventos no contentor #sitio-app, por isso o HTML devolvido
 * por AJAX (painel, cartões) funciona sem voltar a ligar eventos.
 */
( function () {
	'use strict';

	var cfg = window.SitioCfg || {};
	var txt = cfg.txt || {};
	var app = document.getElementById( 'sitio-app' );
	if ( ! app ) {
		return;
	}

	var conteudo = document.getElementById( 'sitio-conteudo' );
	var dialogo  = document.getElementById( 'sitio-dialogo' );
	var formAd   = document.getElementById( 'sitio-form-adesao' );
	var toastEl  = app.querySelector( '.sitio-toast' );
	var filtroAtual = '';
	var toastTimer;

	/* -------------------------------------------------------------------
	 * Utilitários.
	 * ---------------------------------------------------------------- */

	function pedir( acao, dados ) {
		var fd = dados instanceof FormData ? dados : new FormData();
		if ( ! ( dados instanceof FormData ) && dados ) {
			Object.keys( dados ).forEach( function ( k ) { fd.append( k, dados[ k ] ); } );
		}
		fd.append( 'action', 'sitio_' + acao );
		fd.append( 'nonce', cfg.nonce );

		return fetch( cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' } )
			.then( function ( r ) {
				return r.json().catch( function () { return { success: false }; } );
			} )
			.then( function ( j ) {
				if ( ! j || ! j.success ) {
					var msg = ( j && j.data && j.data.msg ) ? j.data.msg : txt.erro;
					throw new Error( msg );
				}
				return j.data;
			} );
	}

	function toast( msg, erro ) {
		if ( ! toastEl ) { return; }
		clearTimeout( toastTimer );
		toastEl.textContent = msg;
		toastEl.classList.toggle( 'is-erro', !! erro );
		toastEl.hidden = false;
		// Reinicia a animação.
		toastEl.style.animation = 'none';
		void toastEl.offsetWidth;
		toastEl.style.animation = '';
		toastTimer = setTimeout( function () { toastEl.hidden = true; }, 3800 );
	}

	function mostrarErro( form, msg ) {
		var el = form.querySelector( '.sitio-erro' );
		if ( ! el ) { toast( msg, true ); return; }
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
		t.innerHTML = html.trim();
		return t.content;
	}

	/* -------------------------------------------------------------------
	 * Código postal: máscara 9XXX-XXX e validação (gama 9000–9499).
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
			// Mantém o cursor numa posição sensata após inserir o hífen.
			if ( pos !== null && document.activeElement === el ) {
				var nova = pos + ( el.value.length - antes );
				try { el.setSelectionRange( nova, nova ); } catch ( err ) {}
			}
			if ( el.getAttribute( 'aria-invalid' ) === 'true' && cpValido( el.value ) ) {
				el.removeAttribute( 'aria-invalid' );
				mostrarErro( formAd, '' );
			}
		}

		// Contadores de caracteres.
		var cont = app.querySelector( '[data-sitio-contador="' + el.id + '"]' );
		if ( cont ) {
			var max = parseInt( el.getAttribute( 'maxlength' ), 10 ) || 0;
			cont.textContent = el.value.length + '/' + max;
			cont.classList.toggle( 'is-limite', max && el.value.length >= max * 0.9 );
		}
	} );

	/* -------------------------------------------------------------------
	 * Modal de adesão / alteração.
	 * ---------------------------------------------------------------- */

	var suportaDialog = dialogo && typeof dialogo.showModal === 'function';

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

	function abrir( modo ) {
		if ( ! dialogo ) { return; }
		definirModo( modo );
		mostrarErro( formAd, '' );

		if ( suportaDialog ) {
			dialogo.showModal();
		} else {
			// Fallback: expansão inline.
			dialogo.classList.add( 'is-inline' );
			dialogo.setAttribute( 'open', '' );
		}

		var alvo = modo === 'alterar' ? formAd.cp : formAd.nome;
		setTimeout( function () { alvo.focus(); }, 30 );
	}

	function fechar() {
		if ( ! dialogo ) { return; }
		if ( suportaDialog && dialogo.open ) {
			dialogo.close();
		} else {
			dialogo.removeAttribute( 'open' );
		}
	}

	if ( dialogo ) {
		// Fecha ao clicar fora do formulário (no backdrop).
		dialogo.addEventListener( 'click', function ( e ) {
			if ( e.target === dialogo ) { fechar(); }
		} );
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
			ocupado( btn, true );
			mostrarErro( formAd, '' );

			pedir( 'aderir', { nome: nome, cp: cp } )
				.then( function ( d ) {
					conteudo.innerHTML = d.html;
					fechar();
					definirModo( 'alterar' );
					formAd.nome.value = d.nome;
					formAd.cp.value   = d.cp;
					filtroAtual = '';
					toast( d.novo ? txt.aderiu : txt.guardado );
					var t = document.getElementById( 'sitio-titulo' );
					if ( t && modo === 'aderir' ) { t.focus(); }
				} )
				.catch( function ( err ) { mostrarErro( formAd, err.message ); } )
				.then( function () { ocupado( btn, false ); } );
		} );
	}

	/* -------------------------------------------------------------------
	 * Cliques (delegação).
	 * ---------------------------------------------------------------- */

	app.addEventListener( 'click', function ( e ) {
		var el;

		if ( ( el = e.target.closest( '[data-sitio-abrir]' ) ) ) {
			abrir( el.getAttribute( 'data-sitio-abrir' ) );
			return;
		}

		if ( e.target.closest( '[data-sitio-fechar]' ) ) {
			fechar();
			return;
		}

		if ( ( el = e.target.closest( '[data-sitio-sair]' ) ) ) {
			if ( ! window.confirm( txt.confSair ) ) { return; }
			ocupado( el, true );
			pedir( 'sair' )
				.then( function ( d ) {
					conteudo.innerHTML = d.html;
					fechar();
					definirModo( 'aderir' );
					formAd.cp.value = '';
					toast( txt.saiu );
				} )
				.catch( function ( err ) { toast( err.message, true ); } )
				.then( function () { ocupado( el, false ); } );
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

		if ( ( el = e.target.closest( '[data-sitio-concluir]' ) ) ) {
			if ( ! window.confirm( txt.confConcluir ) ) { return; }
			var id = el.getAttribute( 'data-sitio-concluir' );
			ocupado( el, true );
			pedir( 'concluir', { id: id } )
				.then( function () {
					var card = el.closest( '.sitio-cartao' );
					if ( card ) {
						card.classList.add( 'is-sair' );
						setTimeout( function () {
							card.remove();
							vazioSeNecessario();
						}, 260 );
					}
					toast( txt.concluido );
				} )
				.catch( function ( err ) { ocupado( el, false ); toast( err.message, true ); } );
		}
	} );

	// Troca o placeholder do título conforme o tipo escolhido.
	app.addEventListener( 'change', function ( e ) {
		if ( e.target.name === 'tipo' && cfg.exemplos ) {
			var t = document.getElementById( 'sitio-titulo' );
			if ( t && cfg.exemplos[ e.target.value ] ) {
				t.placeholder = cfg.exemplos[ e.target.value ];
			}
		}
	} );

	/* -------------------------------------------------------------------
	 * Publicar.
	 * ---------------------------------------------------------------- */

	app.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		if ( form.id !== 'sitio-form-publicar' ) { return; }
		e.preventDefault();

		var titulo = form.titulo.value.trim();
		var frase  = form.frase.value.trim();
		var tipoEl = form.querySelector( 'input[name="tipo"]:checked' );

		[ form.titulo, form.frase ].forEach( function ( c ) { c.removeAttribute( 'aria-invalid' ); } );

		if ( titulo.length < 3 ) {
			form.titulo.setAttribute( 'aria-invalid', 'true' );
			form.titulo.focus();
			return;
		}
		if ( frase.length < 3 ) {
			form.frase.setAttribute( 'aria-invalid', 'true' );
			form.frase.focus();
			return;
		}

		var btn = form.querySelector( 'button[type="submit"]' );
		ocupado( btn, true );
		mostrarErro( form, '' );

		pedir( 'publicar', { tipo: tipoEl ? tipoEl.value : 'dou', titulo: titulo, frase: frase } )
			.then( function ( d ) {
				var feed = document.getElementById( 'sitio-feed' );
				if ( feed ) {
					var vazio = feed.querySelector( '.sitio-vazio' );
					if ( vazio ) { vazio.remove(); }
					// Só aparece já se o filtro atual o incluir.
					if ( ! filtroAtual || ( tipoEl && tipoEl.value === filtroAtual ) ) {
						feed.insertBefore( fragmento( d.html ), feed.firstChild );
					}
				}
				form.titulo.value = '';
				form.frase.value  = '';
				form.querySelectorAll( '.sitio-contador' ).forEach( function ( c ) {
					c.textContent = '0/' + c.textContent.split( '/' )[ 1 ];
					c.classList.remove( 'is-limite' );
				} );
				toast( txt.publicado );
			} )
			.catch( function ( err ) { mostrarErro( form, err.message ); } )
			.then( function () { ocupado( btn, false ); } );
	} );

	/* -------------------------------------------------------------------
	 * Feed (filtros e paginação).
	 * ---------------------------------------------------------------- */

	function carregarFeed( offset ) {
		var feed = document.getElementById( 'sitio-feed' );
		var mais = app.querySelector( '[data-sitio-mais]' );
		if ( ! feed ) { return; }

		if ( offset === 0 ) { feed.classList.add( 'is-carregar' ); }
		ocupado( mais, true );

		pedir( 'feed', { tipo: filtroAtual, offset: offset } )
			.then( function ( d ) {
				if ( offset === 0 ) {
					feed.innerHTML = d.html;
				} else {
					feed.appendChild( fragmento( d.html ) );
				}
				if ( mais ) {
					mais.hidden = ! d.mais;
					mais.setAttribute( 'data-offset', d.offset );
				}
			} )
			.catch( function ( err ) { toast( err.message, true ); } )
			.then( function () {
				feed.classList.remove( 'is-carregar' );
				ocupado( mais, false );
			} );
	}

	function vazioSeNecessario() {
		var feed = document.getElementById( 'sitio-feed' );
		if ( feed && ! feed.querySelector( '.sitio-cartao' ) ) {
			carregarFeed( 0 );
		}
	}
} )();
