=== Sítio - Entreajuda Local ===
Contributors: madeirense
Tags: buddyboss, buddypress, comunidade, entreajuda, madeira
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later

Rede de entreajuda hiperlocal (Dou · Preciso · Procuro · Troco) para o madeirense.eu, ligada pela proximidade do Código Postal e integrada no perfil BuddyBoss.

== Descrição ==

* Aba «Sítio» no perfil de cada membro (só visível ao próprio).
* Adesão com nome de exibição e Código Postal da Madeira (9000-000 a 9499-999). A morada exata nunca é mostrada; os outros membros só veem «Na tua freguesia» ou «A menos de N km».
* Feed por distância real entre códigos postais, com raio que alarga sozinho até haver publicações suficientes (configurável).
* Publicações Dou / Preciso / Procuro / Troco com fotografia opcional (reduzida e sem metadados GPS), edição, «Reservado», «Manter ativa» e arquivo automático com aviso prévio.
* Mensagem privada enviada pelo fluxo nativo do BuddyBoss, com a publicação como contexto.
* Notificações no sino do BuddyBoss e resumo semanal por e-mail (com cancelamento num clique).
* Denúncias com ocultação automática, palavras proibidas, limites anti-abuso e moderação para administradores e editores (capacidade sitio_moderar).
* API REST sitio/v1 (web e apps), exportação/apagamento de dados (RGPD).
* wp-admin → Sítio: estatísticas, moderação, códigos postais (CSV e sincronização com dados abertos CTT/INE/CAOP via geoapi.pt) e definições.
* Sem dependências: CSS com as variáveis do BuddyBoss Theme e JavaScript Vanilla.

== Instalação ==

1. Envie a pasta `sitio-entreajuda` para `wp-content/plugins/` (ou carregue o .zip) e ative.
2. Em Sítio → Códigos Postais, clique em «Sincronizar agora» para obter códigos postais, coordenadas e freguesias (corre em segundo plano).
3. Atualizações de versão são aditivas: as tabelas ganham colunas novas sem perder dados.

== Testes ==

`wp eval-file wp-content/plugins/sitio-entreajuda/tests/teste-fumo.php` — corre num prefixo de tabelas temporário e repõe tudo no fim.

== Filtros para programadores ==

* `sitio_codigos_postais_proximos( int[] $lista, int $cp_numerico )` — ajustar a vizinhança.
* `sitio_validar_publicacao( true|WP_Error $ok, array $dados )` — recusar publicações.
* `sitio_link_mensagem( string $url, int $autor )` — ligação «Abrir nas Mensagens».
* Ações: `sitio_membro_guardado`, `sitio_publicacao_criada`, `sitio_publicacao_removida`, `sitio_publicacao_renovada`, `sitio_publicacao_denunciada`, `sitio_mensagem_enviada`.

== Changelog ==

= 1.1.0 =
* Distância real, raio automático, rótulos de proximidade privados e limite de mudança de CP.
* Notificações, resumo semanal e aviso antes de arquivar.
* Mensagens com contexto, denúncias e moderação, palavras proibidas.
* Fotografias, edição, reservado, manter ativa.
* API REST, RGPD, sincronização com dados abertos, teste de fumo, melhorias de acessibilidade.

= 1.0.0 =
* Versão inicial.
