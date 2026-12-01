=== Sítio - Entreajuda Local ===
Contributors: madeirense
Tags: buddyboss, buddypress, comunidade, entreajuda, madeira
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later

Rede de entreajuda hiperlocal (Dou · Preciso · Procuro · Troco) para o madeirense.eu, ligada pela proximidade do Código Postal e integrada no perfil BuddyBoss.

== Descrição ==

* Aba «Sítio» no perfil de cada membro (só visível ao próprio).
* Adesão com nome de exibição e Código Postal da Madeira (9000-000 a 9499-999). A morada exata nunca é mostrada.
* Feed com as publicações do próprio CP e dos 10 CPs mais próximos (configurável).
* Cartões com avatar, categoria colorida, tempo relativo, «Na tua zona» / «Zona próxima», botão «Enviar Mensagem Privada» (fluxo nativo do BuddyBoss) e «Concluído / Arquivar» para o autor.
* wp-admin → Sítio: estatísticas, moderação (remover spam, concluir, reativar), importação CSV de códigos postais e definições.
* Respeita bloqueios entre membros e as restrições de mensagens do BuddyBoss.
* Sem dependências: CSS com as variáveis do BuddyBoss Theme e JavaScript Vanilla (fetch).

== Instalação ==

1. Envie a pasta `sitio-entreajuda` para `wp-content/plugins/` (ou Plugins → Adicionar novo → Carregar plugin, com o .zip).
2. Ative o plugin. As tabelas são criadas automaticamente.
3. (Opcional) Em Sítio → Códigos Postais, importe um CSV com `codigo_postal;freguesia;concelho;localidade` para mostrar o nome da freguesia. O ficheiro `exemplos/codigos-postais-madeira-exemplo.csv` é apenas ilustrativo — use a base oficial dos CTT para dados reais.

== Filtros para programadores ==

* `sitio_codigos_postais_proximos( int[] $lista, int $cp_numerico )` — substituir o cálculo de proximidade (ex.: coordenadas GPS dos CTT).
* `sitio_validar_publicacao( true|WP_Error $ok, array $dados )` — recusar publicações (ex.: filtro de palavras).
* `sitio_link_mensagem( string $url, int $autor )` — alterar a ligação de mensagem privada.
* Ações: `sitio_membro_guardado`, `sitio_publicacao_criada`.

== Changelog ==

= 1.0.0 =
* Versão inicial.
