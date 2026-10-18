---
status: concluido
atualizado: 2026-10-16
owner: OficialData
tags: [consultas, resultado, interface, mesa-editorial]
---

# Resultado da consulta — Mesa Editorial aprovada

## Ajuste de cabeçalho — 16/10/2026

Correção: mover o modal de relatório para a mesa expôs seu checkbox de senha aos seletores genéricos de input, filtrando indevidamente o Panorama e desligando a busca real. Controles agora são selecionados pelas classes da mesa; a barra preserva a instância conectada ao restaurar snapshots, sem duplicar ações. Regressão: `tests/Frontend/consulta-mesa-controles.test.mjs`.

Removido também o breadcrumb “Consultas / Resultado”, por solicitação do usuário. Sem ações no topo, o cabeçalho vazio fica oculto, sem borda ou espaço reservado.

Ações Nova consulta e Gerar relatório passam à linha das abas Mesa de análise/Panorama no desktop e à linha seguinte no celular. Número/data da solicitação ficam no rodapé. Esta revisão substitui a posição das ações no cabeçalho descrita na composição original abaixo; sem mesa disponível, o cabeçalho mantém as ações.

## Decisão do usuário e referência visual

Em 14/10/2026, após ver três propostas completas, o usuário aprovou explicitamente a **opção 1 — Mesa Editorial**: “o 1 está incrivelmente perfeito”. A tarefa seguinte é implementar a **refatoração total da view de resultado**, fiel a essa composição. O usuário vai trocar de modelo; esta especificação conserva a decisão, não pede nova aprovação.

**Abrir a imagem antes de implementar:** [01 — Mesa Editorial](../../../assets-privados/consulta-redesign-conceitos/01-mesa-editorial.png).

Caminho absoluto: `/var/www/html/assets-privados/consulta-redesign-conceitos/01-mesa-editorial.png`.

A imagem é um mockup gerado, com dados fictícios. Ela é a autoridade para composição, hierarquia, espaçamento e intenção visual; os dados, estados e ações reais vêm do código. Textos, selos e documentos ilustrados não são conteúdo para copiar para produção. As opções 2 e 3 foram exploração; a recomendação anterior de misturar as três foi superada pela aprovação da **opção 1**.

**Rejeição já esclarecida:** não basta instalar uma mesa dentro da ficha antiga. O usuário achou a mesa interessante, mas pediu expressamente a página inteira como nos desenhos. Não apresentar o protótipo incremental como entrega desta especificação.

## Composição a implementar

1. **Cabeçalho da página:** retorno/breadcrumb para consultas, ações Nova consulta e Gerar relatório, hierarquia discreta. Geração continua apenas PDF, pelo componente e permissões existentes, com perfil automático pela visão ativa e proteção opcional por senha. Preservar o shell global autenticado; a sidebar desenhada é contexto visual, não autorização para redesenhar a navegação do sistema inteiro.
2. **Identidade como protagonista:** nome completo em Inter, documento formatado e sem quebra, localização quando disponível e data real com rótulo preciso. Régua azul vertical e respiro como na imagem. Eliminar caixas redundantes e repetição de nome/documento no cadastro. Não trocar data da solicitação por data da resposta.
3. **Faixa de síntese compacta:** contagens reais de fontes/respostas/pendências disponíveis no domínio, com ícones e texto. Não inventar um contador de “documentos para revisar” se não houver critério real. Não tratar sucesso de execução, documento disponível ou cadastro ativo como regularidade jurídica geral. Preferir síntese menor e verdadeira a reproduzir números fictícios da imagem.
4. **Navegação única:** abas Mesa de análise e Panorama, integradas por uma linha horizontal. Mesa de análise é a vista inicial desta direção aprovada. Seleção de fonte conserva seu contexto entre vistas. Fonte indicada por link direto tem precedência sobre a seleção inicial.
5. **Índice de fontes à esquerda:** busca, ícone institucional já existente, nome, resultado por extenso e seleção azul clara/contraste equivalente no escuro. Apenas fontes realmente consultadas/tentadas para o alvo. Incluir dados cadastrais nesta organização quando existirem. Sem placeholders de fontes que nunca participaram da consulta.
6. **Área de leitura ampla:** cabeçalho da fonte e órgão/origem quando essa informação existir; resultado principal, explicação e campos em grupos label/valor. A imagem mostra campos simples de certidão; a composição precisa acomodar também processos, listas longas, bens, registros e formulários especializados existentes. Não achatar tudo em quatro campos nem remover respostas para caber no desenho.
7. **Documentos ao lado da resposta:** trilho de evidências integrado ao painel selecionado, com nome e ação primária Abrir/Ver comprovante. Usar os documentos e componentes reais. Prévia apenas quando houver documento disponível e mecanismo existente seguro/compatível; não criar um PDF fictício, miniatura inventada ou iframe para URL arbitrária. Sem documento, o conteúdo ganha o espaço, com estado explicativo quando aplicável. Preservar documento em emissão, excluído, indisponível, múltiplos documentos e fallback de abertura/download.
8. **Dados usados na consulta:** seção secundária recolhível, com os parâmetros reais preservados. Dados essenciais para resolver falha ou completar entrada não podem ficar inacessíveis.
9. **Ações de apoio:** barra agrupada abaixo da área principal, com Organizar e Monitorar secundários e Consultar novamente destacado à direita; no celular, reconsulta ocupa a linha inferior. A expansão da equipe conserva a posição dos controles e abre seus links abaixo; processos encontrados mantêm sua ação própria. Reconsulta e retry mantêm confirmação, preços e fluxos atuais; nada é disparado ao alternar vistas ou escolher fonte.
10. **Panorama:** vista secundária coerente com a mesma identidade e dados. Cards resumidos com fonte, resultado explícito e ação que abre a fonte na mesa. Não manter uma segunda cópia funcional dos mesmos formulários/documentos.

## Responsividade e visual

- Inter herdada do sistema; texto principal 16 px, apoio no mínimo 14 px. Nenhum título serifado.
- Paleta navy/azul, neutros, regras finas e espaço para leitura como no desenho. Evitar pilhas de cards dentro de cards e cabeçalhos repetidos.
- Temas claro e escuro com tokens existentes; estados com palavras, não apenas cor. Fundos de badges em hex inline conforme design system.
- Desktop: índice + resposta + documentos. Se houver pouco espaço, documentos descem antes de comprimir a leitura.
- Celular: identidade, síntese compacta, vistas e seletor de fonte; depois resposta, campos, documento e parâmetros. A imagem de telefone é apenas enquadramento de apresentação, não elemento da interface.
- Toque mínimo de 44 px, foco visível, teclado, estados selecionado/hover/desabilitado e respeito a movimento reduzido. Nomes longos não truncam informação essencial.

## Histórico do código antes da implementação integral

Antes desta entrega, a refatoração total **não estava implementada**. O ponto de partida era o protótipo incremental da rodada anterior:

- `public/js/consulta-mesa.js` (arquivo novo, ainda não rastreado na última inspeção): busca, panorama/mesa, índice desktop, seletor mobile, reuso dos nós, inicialização e restauração SPA.
- `resources/views/autenticado/consulta/partials/_resultado-estilos.blade.php`: CSS original + estilos incrementais. Consolidar em vez de continuar acumulando overrides.
- `resources/views/autenticado/consulta/lote.blade.php`: carrega o script e despacha seleção para destaque por fonte. Há também mudanças de reconsulta de outras frentes; não revertê-las nem atribuí-las ao redesign.
- `resources/views/autenticado/consulta/partials/detalhe-blocos.blade.php`: pequeno fallback para badge vazio/traço, além dos renderizadores específicos já existentes.
- `_resultado-card.blade.php` ainda contém a ficha antiga; é parte central do trabalho restante.

O ensaio incompleto de recomposição feito antes da geração dos três desenhos foi retirado. Não procurar uma implementação pronta da opção 1. O repositório possui **muitas mudanças de outras tarefas**: inspecionar o diff atual antes de editar e preservar alterações alheias. Não usar restauração ampla para limpar o workspace.

## Arquivos e contratos para ler

Depois do protocolo de orientação/verificação de `AGENTS.md` e `docs/README.md`:

- `docs/plataforma/design-system/README.md`.
- `resources/views/autenticado/consulta/lote.blade.php`.
- `resources/views/autenticado/consulta/partials/_resultado-card.blade.php`.
- `resources/views/autenticado/consulta/partials/_resultado-estilos.blade.php`.
- `resources/views/autenticado/consulta/partials/_resultado-exportar.blade.php` e `_resultado-acoes.blade.php`.
- `resources/views/autenticado/consulta/partials/detalhe-blocos.blade.php` e `_comprovante-acoes.blade.php`.
- `public/js/consulta-mesa.js` e `public/js/consulta-lote-detalhe.js`.
- `app/Http/Controllers/Dashboard/ConsultaController.php` (`showLote`, paginação/status) e `app/Services/Consultas/ResultadoDetalhePresenter.php` para verificar o contrato disponível, não para reinventar classificação de fontes.

A partial de detalhes é compartilhada com outras telas. Preferir um envelope/composição específico do resultado e parâmetros explícitos quando necessário; mudanças globais no componente retrátil afetam outras features. Preservar a Rede Oficial no processamento, atualizações, transição para resultado, retry, deep links, paginação e isolamento entre alvos/contas.

## Execução sugerida — concluir sem nova rodada de aprovação visual

- [x] Abrir a imagem aprovada e inspecionar o diff atual; verificar rotas e contrato dos resultados.
- [x] Refazer o esqueleto **inteiro** da página e da ficha: identidade, síntese, vistas e área de trabalho.
- [x] Integrar índice, respostas especializadas, parâmetros e documentos reais. Cobrir fonte única, cadastro apenas, muitas fontes e múltiplos alvos.
- [x] Acabamento visual fiel à imagem, inclusive claro/escuro e celular. Comparar screenshots de página inteira com a referência, não apenas recortes da mesa.
- [x] Validar comportamento e testes; registrar limitações com precisão.
- [x] Mostrar ao usuário vários exemplos da implementação completa, com dados sintéticos, e atualizar este documento, README e uma linha do backlog.

## Implementação e verificação — 14/10/2026

A página inteira foi recomposta: breadcrumb, Nova consulta e Exportar PDF no topo; identidade com régua azul; síntese verdadeira de respostas, fontes com documento e fontes sem resposta concluída; Mesa de análise inicial e Panorama secundário. O índice contém somente os blocos do alvo, incluindo cadastro; preserva ícones institucionais e o contexto entre vistas. Link direto seleciona a fonte na entrada, e snapshots SPA conservam a escolha posterior.

A área ampla reutiliza os renderizadores e nós existentes. Documentos/autenticidade ficam ao lado da resposta no desktop e abaixo em telas menores; parâmetros são recolhíveis. Formulários de entrada, compra de páginas, acompanhamento, listas, reconsulta, retry e permissões seguem os contratos existentes. Listas repetidas têm IDs por alvo. O contador de sinalizações **é clicável**, alterna entre abrir e fechar a lista daquele alvo. Ao abrir, move o foco para seu cabeçalho; `aria-expanded` acompanha tanto o botão quanto o cabeçalho recolhível.

A referência foi comparada visualmente com o print da **página inteira**. Síntese não anuncia “documentos para revisar”: conta fontes com documento disponível. Não há miniatura/PDF fictício ou iframe novo para URL externa; a ação usa o visualizador existente e a alternativa nativa/download. O shell global e marcas institucionais existentes permanecem.

### Reprodução e evidências

- `tests/Frontend/consulta-mesa.test.mjs`: Blade e shell reais, dados sintéticos em `tests/Frontend/fixtures/consulta-mesa.php`, Chromium em **1440/1200/390/320 px**, claro/escuro, **36 combinações**. Busca, navegação por teclado, alternância de tema, seleção, Panorama, parâmetros, modal de documento, snapshot SPA, link direto e ausência de POST/overflow/erros JavaScript verificados. Exemplos: documento disponível, cadastro apenas, processos com nome longo/lista expansível, múltiplos alvos, documento pendente/excluído/indisponível e sinalização clicável.
- A fixture exige `oficialdata_test`, bloqueia HTTP externo e reverte a transação. Não executar geração da fixture simultaneamente a testes que recriam o mesmo banco.
- Bateria principal: `ConsultaLoteDetalheViewTest`, `ConsultaLoteResultadoEmFocoTest`, `ReconsultaTudoTest` e `CompletarEntradaFonteTest`: **44 testes aprovados**. O teste de comprovante/expansão SIGEF de `ExpansaoPaginasBotaoTest` também passou. Pint e sintaxe JS aprovados. CSS/JS próprios e estilos inline não exigem build Vite.
- A rodada ampliada de `ExpansaoPaginasBotaoTest` mantém **três falhas fora desta refatoração**: duas expectativas de preço R$ 1,00/página contra R$ 3,90 vigente, e o ID antigo do modal de cobertura na etapa Fontes. Preços, controller e cobertura não foram alterados nesta entrega; não declarar toda a suíte verde.
- Expectativas antigas da ficha foram alinhadas à página aprovada. O teste de nenhum resultado agora verifica o resultado visível, sem confundir seu estado com o vocabulário de falhas da Rede Oficial recolhida.

Screenshots completos e `validacao.json`: `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-mesa-editorial-20261014/`.

| Evidência | Arquivo |
|---|---|
| Referência × implementação | [Comparação lado a lado](../../../storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-mesa-editorial-20261014/comparacao-desktop.png) |
| Desktop claro | [Página inteira](../../../storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-mesa-editorial-20261014/1440-light-mesa.png) |
| Desktop escuro | [Página inteira](../../../storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-mesa-editorial-20261014/1440-dark-mesa.png) |
| Celular claro | [Página inteira](../../../storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-mesa-editorial-20261014/390-light-mesa.png) |
| Celular escuro | [Página inteira](../../../storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-mesa-editorial-20261014/390-dark-mesa.png) |
| Sinalizações | [Lista aberta](../../../storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-mesa-editorial-20261014/sinalizacoes-1440-light.png) |
| Processos | [Lista expansível](../../../storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-mesa-editorial-20261014/processos-390-dark.png) |

Limites: revisão com dados sintéticos e transporte interceptado, sem sessão de produção nem consulta paga. O modal e destinos de documento foram verificados; não foi feita homologação do conteúdo de um PDF real de fornecedor nesta revisão.

## Ajuste após prints do celular — 14/10/2026

Os prints do lote 930 confirmaram a versão nova, mas revelaram excesso de altura que a primeira revisão aceitou indevidamente. No celular, a troca de fonte agora ocupa a linha da busca, o status aparece junto ao título, o comprovante precede os campos e os campos usam duas colunas. Busca abre as opções correspondentes e a seta mantém o seletor nativo. A barra da conta rola com o conteúdo somente nesta tela; Organizar e Consultar ficam lado a lado. Ressalvas de alcance continuam visíveis.

O aviso geral do alvo fica dentro de Sinalizações quando há parecer; fontes não aplicadas têm disclosure próprio com indicação de ausência de cobrança. Nenhum conteúdo ou ação foi removido. Fixture adicional reproduz a densidade dos prints (ressalva MS/SC, certidão federal não emitida e fonte municipal não aplicada) com identidade sintética.

Evidências desta revisão: `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-mesa-mobile-20261014/`, incluindo `mobile_realista-390-light.png` e `mobile_realista-390-dark.png`, capturas de página inteira. Validação: 40 cenários no Chromium e 44 testes PHP aprovados; não representa uma sessão autenticada do lote 930 nem uma execução no Safari físico.

## Barra agrupada e Gerar relatório — 14/10/2026

Opção 3 de [propostas-botoes-consulta-20261014](../../../storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/propostas-botoes-consulta-20261014/03-barra-agrupada.png) aprovada pelo usuário e aplicada em código. Barra clara/escura abaixo dos resultados: Organizar e Monitorar como ações secundárias, reconsulta destacada em navy/azul; no celular, reconsulta na linha inferior. Links da equipe abrem abaixo da linha principal sem sobrepor controles. A ação de processos encontrados e a ausência de permissão para tarefas têm composição própria. Botão superior Gerar relatório com ícone de documento, altura mínima de 44 px e título equivalente no modal; formato PDF, presets e senha seguem o componente existente. Reconsulta à la carte continua na tela preenchida; plano legado conserva modal/confirmação.

- 58 testes PHP/425 asserções aprovados: resultado, reconsulta à la carte e componente compartilhado de exportação.
- `MESA_SOMENTE_ACOES=1 node tests/Frontend/consulta-mesa.test.mjs`: 20 cenários Chromium, em 1440/1024/390/320 px nos dois temas. Conferidos área de toque, foco/hover, troca de tema, equipe, conta sem ações de equipe, processos, reconsulta legada e montagem da URL de PDF com modelo/senha. Sem sobreposição, overflow ou erros de JavaScript.
- Blade/shell reais, dados sintéticos em transação revertida no banco `oficialdata_test`; HTTP externo bloqueado. Download interceptado para conferir o contrato da URL, sem gerar novo PDF nem consultar fontes pagas. CSS inline não exige build Vite.
- Capturas de página inteira e `validacao.json`: `storage/app/evidencias-frontend/consulta-barra-agrupada-20261014/`. Principais: `editorial-1440-light.png`, `editorial-1440-dark.png`, `editorial-390-light.png`, `editorial-390-dark.png`; também há equipe aberta, modal de relatório e variantes.

## Log

- 2026-10-14 — Prévia autenticada da primeira página integrada ao trilho documental, sob seleção/visibilidade, sem carregar o PDF completo; “Gerar relatório” padronizado e perfil ativo automático, sem seletor. EFD só em perfil contador com dados; fontes/resultados e originais preservados. Contrato e evidências na seção seguinte.

- 2026-10-14 — Barra agrupada (opção 3 aprovada) implementada e botão Gerar relatório com ícone próprio, preservando destinos, permissões, PDF/modelo/senha e cobrança. Validação e capturas na seção abaixo.

- 2026-10-14 — Revisão final dos status preservando a composição: “Não encontrado” passa a categoria neutra cinza com sinal de ausência; indeterminação, indisponibilidade e falha permanecem âmbar e são discriminadas no histórico. Histórico reutiliza o classificador dos blocos para todas as fontes, lê todos os alvos, deduplica documento×fonte e chave comercial/caminho direto. Selos legados incompatíveis com o resultado efetivo são corrigidos; mensagens e cobrança preservadas. 132 testes PHP/544 asserções e 20 cenários Chromium aprovados em 1440/390 px, claro/escuro, com dados sintéticos e sem chamada paga. Capturas completas e `validacao.json`: `storage/app/evidencias-frontend/consulta-status-revisao-20261014/`.

- 2026-10-14 — Tentativa de altura adaptativa com índice rolável rejeitada e desfeita a pedido do usuário. Restaurada a composição anterior; status e histórico preservados.

- 2026-10-14 — Cores semânticas de resultado: irregular/positiva vermelha, negativa/regular verde, integração/indeterminação âmbar; não encontrado separado em âmbar. Histórico usa contagem por fonte×alvo e discrimina resultados, sem confundir retorno técnico com disponibilidade. Positiva com efeitos de negativa conserva classificação canônica regular. 48 testes PHP e 20 cenários de navegador aprovados (desktop/celular, claro/escuro), incluindo histórico com seis fontes mistas; evidências de navegador em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-status-20261014/`.

- 2026-10-14 — Revisão desktop contra a referência: selo verde para os mesmos estados positivos do celular, indicadores no índice, faixa de síntese e espaçamentos menores, proporções das três colunas ajustadas e área visual do documento. Sem miniatura fictícia; o arquivo real continua nas ações existentes. Validação focada: 12 cenários aprovados no Chromium (1440/390 px, claro/escuro), incluindo selo Regular, sinalizações e navegação. Evidências em `storage/app/arquivo-assets-20261015/historico-referencia/tecnico/validacoes/consulta-mesa-desktop-20261014/`.

- 2026-10-14 — Selo verde com check restaurado junto ao status no celular para documento disponível, regularidade, certidão negativa e cadastro ativo; demais estados mantêm o texto original.

- 2026-10-14 — Ajuste mobile após prints do usuário: redução da altura, documento no início da leitura e avisos recolhíveis; conteúdo e ressalvas preservados.

- 2026-10-14 — Refatoração integral Mesa Editorial implementada; contador de sinalizações clicável, composição comparada à referência aprovada e 36 cenários de navegador validados. Alterações de outras tarefas preservadas.
- 2026-10-14 — Opção 1 Mesa Editorial aprovada explicitamente; especificação registrada antes da troca de modelo. O protótipo incremental anterior foi superado pela implementação integral acima.

## Prévia do documento e perfil automático — 14/10/2026

- `ConsultaComprovanteController?miniatura=1` valida dono do lote e arquivo local do usuário em cada acesso, inclusive cache. Só documento da origem: excluído, sintético, ausente ou inválido retorna 404 sem redirecionar nem buscar na origem. Abrir/baixar mantêm o contrato anterior.
- `ComprovantePrevia` rasteriza a primeira página com `pdftoppm` já instalado (JPEG de até 640 px; timeout de 12 s). Imagens locais são reduzidas; HTML arquivado usa Dompdf sem PHP/JS/recursos remotos e com chroot temporário. Cache interno por caminho/mtime/tamanho por seis horas; resposta privada sem cache HTTP. Originais não são substituídos.
- Mesa carrega a miniatura quando a fonte selecionada está visível; Panorama e demais fontes não disparam carga. Cache limitado no cliente, restauração SPA sem duplicação, miniatura clicável e fallback com abertura preservada. No celular fica compacta acima das ações existentes.
- “Gerar relatório” é o padrão compartilhado de `export-menu`, incluindo chamadas legadas, e dos botões CSV/Excel/PNG avulsos. Formatos, filtros, seleção, senha, permissões, destinos e cobrança preservados.
- Consulta PDF usa `visaoNavegacao()` no servidor e ignora override `preset` na URL; não há seletor de modelo. Advogado e imobiliária não incluem EFD mesmo se existir acervo; contador inclui dados existentes, sem seção fiscal vazia. A mesma condição vale para o bloco de dossiê compartilhado de cliente/participante/BI; certidões e respostas permanecem disponíveis.
- Chromium: oito cenários de prévia/relatório em 1440/1024/390/320 px, claro/escuro, e oito do botão/modal compartilhado em lista/ficha de cliente (1440/390 px). Seleção, visibilidade, falha, cache, SPA, teclado, hover, alternância de tema e ausência de overflow/POST verificados. Página/shell reais com dados sintéticos e banco isolado revertido; sem chamada paga. Não substitui homologação com sessão de produção.
- Regressão final PHP: **152 testes/760 asserções aprovados** (comprovantes, consulta PDF, downloads, componente compartilhado, dossiês de cliente/participante, Clearance, BI, EFD, classificador, histórico e resultado); Pint aprovado nos sete arquivos PHP centrais desta alteração. Regressão Chromium adicional de status/histórico/sinalizações: 20 cenários aprovados, com as capturas completas em `storage/app/evidencias-frontend/consulta-status-revisao-20261014/`.
- Barra agrupada revalidada em mais 20 cenários, incluindo equipe/permissões, processos, reconsulta legada e senha, agora com PDF automático sem seletor ou `preset` na URL. Capturas de página inteira atualizadas em `storage/app/evidencias-frontend/consulta-barra-agrupada-20261014/`. Total desta revisão: **56 cenários Chromium aprovados** (prévia, menus, estados e ações).
- Capturas completas: `storage/app/evidencias-frontend/consulta-previas-relatorios-20261014/`, arquivos `previa-{1440,1024,390,320}-{light,dark}.png`, `relatorio-*`, `relatorios_cliente*`; resultados em `validacao.json` e `validacao-menus.json`. Scripts: `MESA_SOMENTE_PREVIAS=1` ou `MESA_SOMENTE_MENUS=1 node tests/Frontend/consulta-mesa.test.mjs`. CSS inline e JS público com filemtime não exigem build Vite.
