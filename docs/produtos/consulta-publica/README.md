---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [produtos, consulta-publica, landing, seo, aquisicao]
---

# Consulta pública de CNPJ (`/consulta`)

> Ferramenta aberta — **sem login, sem saldo, sem cobrança** — que devolve o dossiê cadastral de
> qualquer CNPJ e permite baixá-lo. É porta de entrada de aquisição, não um produto pago.
> Entregue em 2026-08-16. Este é o documento vivo da feature.

---

## 1. O que está no ar

| Rota | Papel |
|---|---|
| `/consulta` | Formulário. `?cnpj=` válido redireciona para a URL canônica |
| `/consulta/{cnpj}` | Resultado. Aceita 14 dígitos. O limite `consulta-publica` é de 30 por minuto por IP, exceto buscador verificado |
| `/consulta/{cnpj}/remocao` | Formulário e envio de pedido de remoção de nome do quadro societário |
| `/consulta/{cnpj}/export/{pdf\|csv\|json}` | Download livre; throttle `10,1` por IP |
| `/consulta-cnpj`, `/consulta-cnpj/{cnpj}` | `301` para as novas — a URL nasceu assim e viveu algumas horas |

Código: `App\Services\Publico\ConsultaCnpjPublicaService` +
`App\Http\Controllers\Landing\ConsultaCnpjPublicaController` +
`resources/views/landing_page/paginas/consulta.blade.php` +
`resources/views/landing_page/partials/modal-catalogo.blade.php` (⚠️ **autossuficiente desde
2026-08-19**: estilo `.od-cat-*` e o IIFE do `<dialog>` moram DENTRO do parcial, não mais inline
nesta página — a `/precos` passou a incluir o mesmo modal, e inline aqui rendia lá um diálogo sem
estilo que não abria) +
`resources/views/reports/consulta-cnpj-publica.blade.php` (PDF).

O topo da home, o menu Plataforma e o rodapé levam a `/consulta`. O formulário da consulta
envia `GET /consulta?cnpj=`, que valida e redireciona para a URL canônica do resultado.

### Contato da empresa consultada

- [x] O cartão compacto coloca o telefone ao lado do rótulo quando há espaço. Em telas estreitas, cada campo do endereço ocupa uma linha com o valor ao lado, sem truncar o complemento.
- [x] **Contato** (`#contato`) abre o primeiro cartão do dossiê, antes do cadastro e do resumo
  no celular. **Localização** (`#localizacao`) leva ao endereço do mesmo cartão. Ícones com
  rótulos identificam telefone, e-mail e endereço. Os números permitem ligar tanto no topo
  quanto no cartão, uma vez por número em cada área. A página formata o CEP de oito dígitos
  com hífen e avisa quando o cadastro não tem endereço.
- [x] Em **Endereço**, a ficha separa tipo, logradouro, número, complemento, bairro, município,
  UF e CEP. `ConsultaCnpjPublicaController::camposEndereco` omite campos vazios e preserva o zero.
  “SN” e “S/N” aparecem como “Sem número”. O município usa a grafia da lista local do IBGE
  quando a UF e o nome conferem. Grupos repetidos de torre e sala ganham linhas próprias no
  complemento, mantendo os códigos. O botão **Copiar** leva só o endereço à área de transferência
  quando o navegador oferece essa função. O dado da fonte e os arquivos exportados ficam intactos.
- [x] O topo da ficha identifica os telefones do cadastro e explica o papel da OficialData.
  `ConsultaCnpjPublicaController::telefonesDoCadastro` valida os dois campos com a regra
  `TelefoneBr` antes de formatar. O número com DDI identifica cada link `tel:` e elimina
  duplicatas. Sem número utilizável, a ficha orienta a procurar o site oficial da empresa.
  O e-mail cadastral continua fora da página e dos arquivos.
- [x] `NavegacaoPublica::emConsultaCnpj()` separa os [canais da plataforma](../../plataforma/canais-de-contato.md)
  dos dados pesquisados. A busca, a ficha e a remoção dispensam o WhatsApp, o e-mail, o
  CNPJ institucional no rodapé, o atalho de agendamento e `systemSupportConfig`. As telas
  de erro desses caminhos também omitem o WhatsApp. Privacidade e remoção continuam acessíveis.

## 2. A origem é a mesma do produto pago

`minhareceita.org` (dados abertos da RFB), o mesmo provedor da fonte `cadastro`, e a **mesma
normalização** — `CadastroFonte::normalizar`. Fonte única de propósito: se o mapeamento de campo
mudar lá, muda aqui. Página pública e consulta paga não podem divergir sobre o que a Receita diz do
mesmo CNPJ.

Cache de 12h por CNPJ (`consulta_cnpj_publica:v2:{cnpj}`). A versão muda quando o shape normalizado
ganha campo novo; a v2 invalidou os payloads antigos que ainda não continham `email`. A RFB
republica a base uma vez por mês.

🔴 **Falha de origem não entra no cache com validade cheia.** Seria transformar 30 segundos de
queda da minhareceita em 12 horas de "indisponível" para todo mundo.

🔴 **`503` e `404` são telas diferentes.** "A origem não respondeu" ≠ "a Receita não tem esse CNPJ".
Tratar as duas como "nada consta" produz decisão errada do outro lado da tela — é o defeito que a
busca de bens já pagou uma vez para aprender.

## 3. Decisões que não devem ser refeitas

- **CPF de sócio não sai na página nem no export.** A RFB publica mascarado (`***112108**`, 6
  dígitos do meio); republicar isso numa página aberta e indexável entrega o material de correlação
  em massa que o mascaramento existe para dificultar. Atrás de
  `config('consultas.publico.exibir_cpf_socio')`, padrão `false`.
- **E-mail cadastral continua fora da rota pública e dos exports.** O normalizador compartilhado
  passou a preservá-lo para a consulta autenticada e para o canvas de investigação, mas
  `ConsultaCnpjPublicaService::paraVisitante()` o remove na fronteira usada pela página e pelos
  exports. `consultar()` preserva o payload interno para não apagar o contato do canvas privado.
- **A página declara o que NÃO cobre**, na própria página e no PDF: não é certidão, não lista as
  filiais do mesmo CNPJ raiz (a base aberta é por estabelecimento), não traz CPF de sócio, não tem
  inscrição estadual nem municipal.
- **CNPJ inexistente responde `404` + `noindex`.** São 60 milhões de URLs possíveis; só as que
  existem de fato merecem ser rastreadas. O sitemap principal lista `/consulta` e o índice
  `/sitemap-empresas.xml` reúne uma seleção de fichas.
- **Export livre, sem cadastro** (PDF, CSV, JSON). É o que separa esta página de um cartão CNPJ que
  só se lê na tela. O directd gata o Excel atrás de conta; aqui não.
- **CSS autocontido nos blades**, como header e footer. `public-site.css` passa pelo build do Vite e
  classe nova exigiria `npm run build`; nenhum arquivo de `public/build` foi tocado.
- **Nada da primeira dobra usa `od-reveal`.** `.od-js .od-reveal` nasce com `opacity: 0` e só
  aparece quando o observer do `inicio.js` marca `--visible` — conteúdo de primeira dobra não pode
  depender de JS para existir.

## 4. Modal do catálogo

Bases classificadas como `privada` em `advocacia.esferas` não são divulgadas: `ResumoFontesPublicas` filtra cartões, grupos, contagens e kits antes de montar qualquer vitrine pública. Permanecem disponíveis no catálogo autenticado.

Botão no hero e na seção de sócios abrem **um modal único** com o catálogo pago: logo do órgão,
descrição, preço, grupo e quais documentos a fonte aceita. Cada cartão é um link para
`/cadastro?origem=catalogo&fonte={chave}` — visitante anônimo não tem saldo, alvo nem finalidade
declarada, então oferecer "consultar" ali só produziria um `401` disfarçado.

- **Modal único, não um por tipo de documento.** Sócio pode ser CPF **ou** CNPJ (holding no quadro
  societário é comum); duas janelas obrigavam o visitante a adivinhar em qual estava o que procura.
  Também tirou 41 cartões duplicados do HTML.
- Filtro no cliente: busca por texto (índice montado no servidor em `data-busca`, com acento
  normalizado dos dois lados) + segmentos `Todas` / `CNPJ` / `CPF`.
- `<dialog>` nativo com `showModal()`: foco preso, `Esc` e *top layer* vêm do navegador.
  Centralização é explícita (`position: fixed; inset: 0; margin: auto`) porque `max-height` menor
  que a viewport encosta o bloco no topo em parte dos navegadores.

🔴 **O modal mostra o catálogo INTEIRO, inclusive fonte em manutenção ou indisponível, e sem marcar
o estado** — decisão do Felipe em 2026-08-16. A vitrine pública responde "o que a plataforma
cobre", não "o que está de pé neste minuto". Custo aceito: alguém pode criar conta por uma fonte
que hoje não emite. **Se virar reclamação, o conserto é marcar o estado no cartão, não voltar a
esconder a fonte.** `porGrupo()` e a vitrine autenticada seguem separando `disponivel` do resto —
disponibilidade real continua sendo dita antes de cobrar.

⚠️ O filtro de documento lê `tipos_pessoa_planejados`, não `tipos_pessoa`. Fonte em manutenção
**para PF** chega com `tipos_pessoa: ["PJ"]` e `planejados: ["PF","PJ"]` — pelo primeiro, a
manutenção que paramos de exibir voltaria pela porta dos fundos, sumindo a fonte do filtro CPF.
`pref_sp_divida_ativa` e `cade_processos` não declaram nenhum dos dois e só aparecem em "Todas".

## 5. Sócios: consultar e monitorar

Cada linha do quadro societário mostra o tipo por extenso (**Pessoa física · CPF** ou **Pessoa
jurídica · CNPJ**) e traz dois botões: **Consultar** (abre o modal já filtrado pelo tipo daquele
sócio) e **Monitorar** (`/cadastro?origem=monitorar-socio`). O mesmo par existe no hero para o CNPJ.

Para isso, `CadastroFonte::normalizar` passou a mapear `qsa[].tipo` a partir do
`identificador_de_socio` da RFB (`1` = PJ, `2` = PF, `3` = estrangeiro). **É o único campo que diz
por qual documento o sócio se consulta** — o documento em si vem mascarado e não serve para deduzir.
Adição pura ao normalizador compartilhado; nada foi removido.

## 5b. Celular: o que foi medido e por quê (16/08/2026)

O dossiê foi desenhado em 1440px e no celular tinha três problemas de layout, todos medidos a
390px reais (não a 500px — ver a armadilha do headless em §8).

- **Duas barras disputando o topo.** O header do site é `sticky top: 0` e a barra de seções também
  estava; ao voltar de uma âncora as duas empilhavam e liam como "dois headers". A barra agora
  gruda em `--od-header-h` e o `scroll-margin-top` das seções sai da mesma variável, para âncora e
  barra nunca saírem de sincronia.
- **A barra ficava por cima do rodapé.** `sticky` gruda até o fim do bloco que contém o elemento, e
  ela era irmã direta do `<body>`. Envolvida num wrapper que termina com o dossiê, sai de cena
  quando as seções acabam.
- **`scroll-padding-top` soma com `scroll-margin-top`.** Até 1023 px, `navegacao-publica.css` já
  reserva a altura do cabeçalho em `html`. A margem das âncoras desconta esse espaço com
  `--altura-cabecalho` para evitar contar o cabeçalho duas vezes no celular e no tablet.

**Decisões que não devem ser refeitas:**

- **A lista de sócios é cortada em 10 no celular**, com botão para abrir o resto. Não é preferência
  estética: com 212 sócios (44.230.464/0001-60) a página media **61.113px — 72 telas — e 91,5%
  disso era essa seção**. Tudo que vem depois (download do dossiê, CTA de certidões, rodapé) estava
  fora de alcance na prática. Com o corte, 8.391px. No desktop a tabela continua inteira.
- **O cartão "Resumo" vem logo após o contato no celular.** A coluna lateral desempilha por último, então
  ele caía a 97,5% da página — resumo no fim da página não é resumo. Feito com `display: contents`
  no `<aside>` + `order`, sem duplicar markup e sem tocar o desktop, onde a lateral segue `sticky`.
- **O quadro societário vira cartão empilhado abaixo de 768px**, com o cabeçalho da coluna virando
  rótulo (`data-rotulo`). Quatro colunas mediam 503px dentro de um cartão de 308px. Custo aceito: o
  cartão é mais alto que a linha, e foi por isso que o corte em 10 virou obrigatório junto.
- **A barra mostra todos os atalhos sem rolagem lateral.** Com as oito seções, usa duas linhas
  a 390 px e três a 320 px. O `ResizeObserver` mede a barra para ajustar `--od-nav-h` ao mudar
  fonte ou orientação. As âncoras nativas continuam funcionando com as margens do CSS sem JS.
- **Estilo de tabela em classe, não em `style=` inline.** Declaração inline vence media query, e a
  versão celular precisa sobrepor padding e alinhamento das células.

## 6. SEO

O título, a descrição e o FAQ usam os dados do CNPJ. O JSON-LD da ficha tem uma única
`Organization`, a empresa consultada, com `mainEntityOfPage` apontando para a URL canônica e
`telephone` apenas se houver telefone válido. O layout omite `identidade-schema` nessas rotas
para evitar um segundo cadastro com o `contactPoint` da OficialData. O `llms.txt` institucional
contém contatos da plataforma e deixa de ser indicado como versão alternativa da consulta.
A ficha mantém `BreadcrumbList` e `FAQPage`. A trilha visível segue Início › Consulta CNPJ › UF › razão social.

## 7. Achados do code review (2026-08-16) — corrigidos

Cinco defeitos reais, todos com armadilha que vale lembrar:

- 🔴 **O filtro do modal não escondia nada.** `item.hidden = true` não vence
  `.od-cat-card { display: flex }`: declaração de autor ganha do `[hidden] { display: none }` da
  folha do agente de usuário, independente de especificidade. Só o contador mudava — e numa busca
  sem resultado a tela mostrava "Nenhuma fonte com esse termo" **e** a grade cheia embaixo.
  Corrigido com `.od-cat-card[hidden] { display: none; }`.
- 🔴 **Queda de origem virava 500, não 503.** `Http::get()` **lança** em DNS, conexão recusada e
  timeout; só devolve `RespostaProvider` quando alguma resposta HTTP chegou. A forma mais comum de
  "a minhareceita caiu" pulava o ramo `indisponivel` inteiro e deixava a tela de 503 inalcançável
  justamente no caso para o qual foi escrita. O caminho pago escapa por rodar em
  `ProcessarConsultaJob`, com retry de fila; esta chamada é síncrona e não tem essa rede.
- ⚠️ **`trim($texto, ' ·desde ')` comia o fim da qualificação no CSV.** O 2º argumento é lista de
  caracteres, não sufixo: sem data de entrada, `"Presidente"` virava `"President"` (medido).
  E `·` tem 2 bytes, que o `trim` byte a byte pode partir. Agora monta por partes.
- `Route::redirect` descarta a query — `/consulta-cnpj?cnpj=…` caía no formulário vazio.
- Entrada não numérica (`?cnpj=empresa xyz`) recarregava sem mensagem, porque o gate olhava o valor
  já filtrado por `Cnpj::digitos()`, que é `''`. Agora olha o bruto.

Fora do escopo desta feature, achado no mesmo review: **o alias POST de `/criar-conta` perde erros
de validação e o input** — `back()` cai no GET, que hoje é 301 para `/cadastro`, e o flash envelhece
no caminho. É da sessão do cadastro; ver `routes/web.php` e `AuthController::signup()`.

## 8. O que falta

0. ✅ ~~Sitemap de CNPJs bloqueado por origem~~ — resolvido em 2026-09-28, ver §9.

1. ~~Testes automatizados~~ — `tests/Feature/Landing/ConsultaPublicaTest.php` usa a origem simulada
   e cobre também o isolamento dos contatos, HTML completo e parcial, JSON-LD, privacidade,
   os três formatos de exportação e o 301 com query string.
2. **Medir peso da página.** O modal embute 85 cartões inline (~163 KB de HTML). Vale medir se
   compensa carregar o catálogo sob demanda.
3. **Reversa CPF → empresas e lista de filiais.** São as duas coisas que a minhareceita não faz por
   construção (é indexada por CNPJ) e que fechariam o dossiê. Ver a F5 de
   [`../busca-de-bens/estado-atual.md`](../busca-de-bens/estado-atual.md) — a pipeline magra de
   dados abertos da RFB serve às duas.
4. ~~Verificação visual em 390px~~ — **feita em 16/08/2026**, e a premissa estava errada duas
   vezes. O headless **fotografa** estado rolado: o que não funciona é `--screenshot` de linha de
   comando, não CDP (`Runtime.evaluate` para rolar, depois `Page.captureScreenshot`). E
   `--window-size` abaixo de ~500px é **ignorado** — pedir 390 devolve `innerWidth: 500`, então
   toda medida "em 390px" feita assim é mentira: cai no mesmo breakpoint com 110px a mais de
   largura, e overflow horizontal não aparece. Para 390 real,
   `Emulation.setDeviceMetricsOverride`. Achados e correções em §5b.

   Duas armadilhas de medição que valem para a próxima página: `<link>` do Google Fonts deixa o PNG
   inteiro branco mesmo com `--virtual-time-budget`; e `/consulta/{cnpj}` é `throttle:30,1`, com
   `retry-after` de ~200-270s quando estoura — juntar todas as medidas e prints numa carga por URL.

## 9. Segundo code review (2026-08-16) — corrigidos

- 🔴 **`</script>` escapava do JSON-LD.** `JSON_UNESCAPED_SLASHES` remove o escape de `/`, e esse
  escape era a única coisa impedindo que um `</script>` dentro de um valor fechasse o bloco. Os
  valores vêm da resposta da minhareceita (razão social, nome fantasia, endereço) numa página
  pública, sem autenticação e indexável de propósito. `JSON_HEX_TAG` nos três blocos — dois aqui e
  um em `partials/breadcrumb-schema.blade.php`, que esta página alimenta com a razão social.
- 🔴 **`decodeURIComponent` sem guarda derrubava o SPA inteiro.** Um `%` solto no fragmento
  (`/precos#desconto-50%`) lança `URIError` dentro do handler de `DOMContentLoaded`, e tudo que é
  registrado depois no mesmo handler morre junto.
- ⚠️ **`/consulta` sem entrada em `_spaScriptOverrides`** fazia o boot derivar `/js/consulta.js`,
  que não existe: um 404 de script em toda visita ao dossiê.
- ⚠️ Gravação da posição de scroll rodava a cada frame junto de uma varredura O(n) do
  `sessionStorage`. Passou a 200ms, com a varredura no `pagehide`.

- ⚠️ **Título e canonical não acompanhavam o Back** entre dois CNPJs: o swap do SPA troca só o
  `#app` e o `<head>` continua o da primeira carga. Resolvido com um elemento oculto
  `[data-spa-meta]` que a resposta XHR carrega (título + canonical vindos do `$seo`) e que o
  `renderizar()` do `spa.js` aplica e remove. **O mecanismo é genérico** — qualquer view que emita
  o elemento passa a ser atendida, então é o caminho para as outras páginas da landing quando
  precisarem.

Todos os achados dos dois reviews estão fechados. Nenhum pendente conhecido nesta página.

## 10. Rolagem travada no celular (2026-08-20) — corrigido

Relato: tocar nos atalhos de seção do dossiê pelo celular levava à seção certa, mas depois a página
não rolava; o F5 desfazia. Reproduzido em Chromium com emulação de toque (390×844) e fechado em
duas frentes, nenhuma delas nesta view:

- 🔴 **`popstate` de fragmento fazia o SPA refazer a página.** Tocar em `#socios` disparava
  `hashchange` **e** `popstate`; o handler de volta do histórico não distinguia os dois e chamava
  `navegar()`, que rebaixava 212 KB de HTML e trocava o `#app` inteiro no meio da rolagem que o
  atalho acabara de disparar. Guarda por `pathname+search` em `resources/js/spa.js` — decisão e
  medição em [`docs/plataforma/spa.md`](../../plataforma/spa.md).
- 🔴 **Menu mobile aberto congelava a página.** O menu põe `overflow-hidden` no `body` e só fechava
  pelo botão ou por link de dentro: tocar no conteúdo (o gesto natural de dispensar) deixava a
  trava de pé sobre um dossiê de 8.500px. Agora fecha também por toque fora, `Esc` e ao cruzar
  ≥1024px — ver [`docs/comercial/landing/header-desktop-menu-mobile.md`].

## Log de progresso

- 2026-12-21 — Cartão de contato mais baixo no computador e no celular, com áreas de toque de 44 px para ligar e copiar.
- 2026-12-21 — Endereço organizado por campo, com complemento em linhas, município na grafia do IBGE e cópia do endereço completo.
- 2026-12-21 — Contato e Localização abrem a barra de seções e levam ao primeiro cartão, com ícones, telefones clicáveis e endereço do cadastro.
- 2026-12-21 — Telefones do cadastro no topo, orientação quando faltam e retirada dos contatos da OficialData da consulta pública e dos metadados. Campo de busca com contraste ajustado nos dois temas.

- 15/12/2026: o ExaSearchBot varreu `/consulta/{cnpj}` a ~2 pedidos por segundo, de muitos IPs (o limite `consulta-publica` é por IP), e derrubou a produção com a CPU limitada pela Hostinger. Bloqueado no Traefik com 403 (serviço `bloqueio-robos` do compose; sobe à mão com `docker run` igual) e no `robots.txt` (grupo próprio, rota e cópia estática). Depois do deploy, a cópia estática só aparece no app com `docker compose up -d --no-deps --force-recreate app`.
- **2026-11-29**: Página e modal do catálogo passam a seguir o tema escuro. Antes os cartões ficavam brancos (cor inline) com o resto do site escuro, e o que não tinha cor própria herdava o texto claro do tema: a tabela "Forma de tributação por ano" ficava branco sobre branco (contraste 1,19). Agora a página vive em `.od-consulta`, e um `<style>` no fim da view troca, só sob `[data-theme="dark"]`, cada cor inline pelo token do tema (seletor pelo valor, `[style*="color:#111827;"]`). Cor nova em `style=` dentro da página precisa de linha nesse mapa. O modal (`partials/modal-catalogo`, também usado em `/precos`) ganhou as mesmas cores escuras da vitrine da home, no próprio parcial para não depender de build. Selo "principal" do CNAE foi de 4,25 para acima de 4,5 no claro. Varredura de contraste nos dois temas, desktop e celular: zero textos abaixo de 4,5.

- **2026-12-13** — Firma individual e MEI: quando a razão social ou o nome fantasia contém o nome oculto (palavra por palavra), a página mostra "Nome oculto a pedido do titular", título incluído.

- **2026-12-11** — Pedido LGPD oculta na hora, só nas páginas públicas, e vale para as filiais (raiz do CNPJ); admin desfaz e oculta em lote os pedidos por e-mail.

- **2026-12-15** — O 503 do freio de robôs sai do log como `NOTICE`; investigação dos ~7 mil por dia na §9.

- **2026-11-20** — Matrícula no mesmo campo: "matrícula 12345", "mat. 12.345" ou CNM de 16 dígitos vira prévia `/consultar` (visualização e inteiro teor, preço a partir de, aviso de depósito) e, depois do cadastro/login, `/app/consultas?matricula=` abre o modal "Consultar matrícula" com o número. Ver seção 11.

- **2026-11-20** — Consulta pretendida: CPF digitado na home vai por POST para `/consultar` (prévia de fontes e preços, CPF mascarado, nada na URL, nenhuma origem chamada) e o documento fica na sessão até o cadastro/login, que abrem `/app/consultas?documento=`. O dossiê CNPJ também guarda o documento. Ver seção 11.

- 2026-10-19 — Pedido LGPD deixa de duplicar: reenvio do mesmo e-mail para o mesmo sócio, com pedido pendente, atualiza o existente e preserva a data do primeiro (prazo). Os dois pendentes do caso real de 15/10 foram fundidos no mais antigo.

- 2026-10-08 — PDF de consulta pública usa ficha canônica de empresa e QSA compartilhado, preservando a minimização de documentos e os campos já disponíveis; testes de consulta pública aprovados.

- **2026-10-05** — Formulário público de CNPJ adicionado à home e à página de Consultas, reutilizando a rota canônica sem chamada adicional.
- **2026-08-24** — O e-mail cadastral passou a alimentar somente superfícies autenticadas; a
  remoção ficou em `paraVisitante()` (HTML e exports), com teste simultâneo de preservação interna
  e não exposição pública.

## 9. Indexação das páginas de CNPJ e canal LGPD (2026-09-28)

Decisão do dono: oferecer ao buscador um **subconjunto curado** das páginas `/consulta/{cnpj}` e
abrir um **canal de remoção** para sócio pessoa física, que passa a aparecer no Google.

| Peça | Onde |
|---|---|
| Lista curada (view `cnpj_indexavel`, banco `rfb`) | `App\Services\Rfb\ImportadorCnpjIndexavel` + `SincronizacaoCnpjIndexavel`, comando `rfb:cnpj-indexavel-sync` |
| Sitemap-índice + arquivos de 50 mil | `/sitemap-empresas.xml`, `/sitemap-empresas-{n}.xml` — `SitemapEmpresasController` + leitor `CnpjIndexavel` |
| Anúncio | `Sitemap:` na rota `/robots.txt` **e** no `public/robots.txt` estático (bind de arquivo `:ro` — acrescentar sem trocar o inode) |
| Robô verificado | `App\Support\Seo\RastreadorVerificado` (DNS reverso + direto, cache de 1 dia por IP) |
| Limite por IP | limiter nomeado `consulta-publica` (AppServiceProvider): 30/min por IP, **sem limite** para buscador verificado |
| Orçamento da origem | `ConsultaCnpjPublicaController::adiarRoboSemOrcamento` |
| Pedido LGPD | `/consulta/{cnpj}/remocao` (noindex) → tabela `consulta_publica_remocoes` → `/app/admin/remocoes-lgpd` |
| Corte | `App\Services\Publico\RemocaoSocioPublico::aplicar`, chamado em `paraVisitante` (página e os três exports) |
| Poda do cache | `cache:limpar-vencidas`, diário 02:10 |

**Critério da lista:** matriz (`identificador = 1`) ATIVA (`situação = 02`), porte `05` ("demais" —
nem ME nem EPP), natureza que não é empresário individual (`2135`) nem pessoa física (`4xxx`),
ordenada por capital social com desempate por CNPJ; ficam as `rfb.cnpj_indexavel.limite` maiores
(padrão 100 mil). `lastmod` = fim da carga publicada. A carga baixa `Empresas*.zip` (~1,3 GB) e
`Estabelecimentos*.zip` (~5,3 GB) um por vez, apagando cada zip; a view só troca no fim.

**Primeira carga (2026-09-28, competência 2026-09):** 100.000 CNPJs publicados, 20 zips, 6.447 MB,
43 min (`rfb_carga` id 12). Elegíveis em `Empresas*`: ~7,5 milhões; matrizes ativas em
`Estabelecimentos*`: ~26,9 milhões. A 100.000ª tem R$ 5,6 milhões de capital — o critério equivale
a "empresa ativa com capital ≥ R$ 5,6 mi". ⚠️ **Capital social é declaratório e tem lixo:** o topo
da lista é de empresas obscuras com capital absurdo (a 3ª declara R$ 450.980.480.001,12, os
próprios dígitos do CNPJ). Não afeta o sitemap — a ordem não importa, só quem entra, e o lixo é
uma fração pequena —, mas **não usar `posicao` como ranking de relevância** em nenhuma tela.

**Por que a página continua lendo a minhareceita** (e não a base local): a base `rfb` não tem regime
tributário, CNAEs secundários nem endereço, e reconstruir o dossiê inteiro offline é outro projeto.
O que protege a origem é o **orçamento de robôs**: cada robô que chega a um CNPJ fora do cache gasta
uma unidade de um balde GLOBAL por minuto — buscador verificado 10/min
(`consultas.publico.origem_por_minuto_robos`), qualquer outro robô 3/min (`…_outros_robos`, para que
um rastreador de SEO não consuma o do Googlebot). Esgotado: `503` + `Retry-After: 120`, que o
buscador entende como "volte depois", sem desindexar. Teto: ~19 mil chamadas/dia à minhareceita.
No log, essa recusa sai como `NOTICE` (`LogHttpRequests::NIVEL`), não `ERROR`: em 15/12/2026 eram ~7 mil por dia,
quase todas de Applebot e Meta-webindexer (o balde de 3/min), e respondiam por 14 mil das 14,2 mil linhas ERROR do
dia. Googlebot levou menos de 1% e pessoas, nenhuma. O 503 de origem fora do ar segue `ERROR`.
Visitante humano não passa pelo orçamento; página já em cache também não.

🔴 **Não trocar o orçamento por "confiar no User-Agent".** O UA é texto livre; sem a verificação por
DNS, qualquer um fura o limite por IP escrevendo "Googlebot".

**Canal LGPD (política de 11/12/2026, Felipe):** quem pede **sai na hora**, só das páginas
públicas (este CNPJ e as filiais da mesma raiz, HTML e exports); a área logada e a API seguem com o
dado. Motivo: recusar gerava reclamação e risco de denúncia, e a página pública é só aquisição. O
operador pode **desfazer** em `/app/admin/remocoes-lgpd`, e pedido que chega por e-mail para várias
empresas entra pelo bloco "Ocultar em vários CNPJs" (cola a lista; a matriz basta). O texto abaixo
descreve a regra antiga (até 11/12/2026), em que o formulário só registrava e o
operador aceitava. O pedido só aceita um sócio PF que está na página daquele CNPJ. Aceito, o nome sai da
página e dos exports, e a página diz "N sócio(s) oculto(s) a pedido do titular" em vez de fingir
quadro completo. O corte casa por nome canônico dentro do CNPJ — a página não tem CPF para casar.
Prazo legal de resposta: 15 dias (a tela do admin marca o vencido); a resposta sai por e-mail.
Reenvio do mesmo e-mail para o mesmo sócio enquanto há pedido pendente **atualiza** esse pedido
(relação, nome, mensagem não vazia), sem abrir outro; pedido decidido não reabre. Caso real de
15/10/2026: o titular mandou o mesmo sócio como "titular" e, 30 s depois, como "representante".

Testes: `tests/Unit/Rfb/ImportadorCnpjIndexavelTest.php`, `tests/Feature/Landing/SitemapEmpresasTest.php`,
`ConsultaPublicaRastreamentoTest.php`, `RemocaoSocioPublicoTest.php`, `tests/Feature/Cache/LimparCacheVencidoTest.php`.

## 11. Consulta pretendida: o documento sobrevive ao cadastro (2026-11-20)

Medido nos 30 dias anteriores: 1.653 visitantes chegaram à etapa 1 do cadastro, 59 à etapa 2, 42
contas criadas e **2** com consulta. A busca da home mandava CPF direto para `/cadastro?origem=home-cpf`
e o documento se perdia; a conta nascia num painel vazio.

- `POST /consultar` (throttle 30/min): CPF válido → sessão `consulta_pretendida` + `url.intended`
  → `GET /consultar`. CNPJ → dossiê `/consulta/{cnpj}`. Inválido → `/consulta`.
- `GET /consultar` (noindex): CPF mascarado `***.982.247-**`, vitrine `catalogoPublico('PF')` e CTA
  de cadastro/login. **Decisão (opção A, Felipe 20/11):** nenhum dado do titular e nenhuma chamada
  de origem antes do cadastro — confirmar nome exigiria fonte paga por visita anônima e abre LGPD.
- O CPF **nunca** vai na URL (log de acesso, Referer, analytics).
- Cadastro (`AuthController::createTrialAccount`) e login (`url.intended`) levam a
  `/app/consultas?documento=`, que já traduz para a etapa de alvos com o documento no campo.
  Consumido uma vez.
- `/consulta/{cnpj}` guarda o CNPJ (exceto robô) só para o pós-cadastro; login não é desviado.
- Vitrine dentro de `.od-home-catalog`: é o único invólucro com regras de tema escuro.
- **Matrícula (mesmo dia):** prefixo explícito (`matrícula`, `matr.`, `mat.`, `cnm`) ou CNM de 16
  dígitos; número curto solto NÃO vira matrícula (é o começo de um CPF sendo digitado — a dica
  ensina o prefixo). O JS manda `tipo=matricula`; o servidor também reconhece o prefixo. "Mateus"
  não casa (exige delimitador). Prévia: `registradores_matricula` + `registradores_certidao` com
  preço "a partir de" do catálogo e o aviso de `ExigeDeposito` (cartório só depois do primeiro
  depósito ou com plano pago). Destino: `/app/consultas?matricula=` → `/consultas?matricula=`
  (`ConsultaAlvosController::matriculaInicial`) → `especifica.abrir('imovel')` com o número e a
  empresa própria; serviço, UF, município e cartório seguem no modal. Endereço ainda não entra.

Código: `App\Support\Publico\ConsultaPretendida`, `Landing\ConsultaPretendidaController`,
`landing_page/paginas/consultar.blade.php`, `public/js/home-ao-vivo.js` (`data-consultar`).
Teste: `tests/Feature/Publico/ConsultaPretendidaTest.php` (13).

Próximos passos: endereço no mesmo campo; Pix na 1ª consulta; funil das etapas 3–5 e da
1ª consulta.
