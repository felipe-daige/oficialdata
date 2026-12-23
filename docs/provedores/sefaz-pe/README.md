---
status: em-andamento
atualizado: 2026-12-21
owner: OficialData
tags: [provedor, origem, sefaz-pe, cnd-estadual, govbr]
---

# SEFAZ-PE: certidões estaduais

[Origens](../origens.md) · [Spec estadual](../sefaz-estaduais/caminho-proprio.md)

## Retomada de 15/12/2026: Certidão de Regularidade Fiscal

O caminho próprio novo emite a Certidão de Regularidade Fiscal (CRF) da Central de Serviços.
O gate `cnd_estadual_direta_pe` fica fechado. Web e API continuam na revenda InfoSimples
`sefaz/pe/certidao-debitos`, que entrega negativa de dívida ativa com ressalva de licitação.
O histórico abaixo trata da negativa GPF/Portal e da ponte humana na porta 3018.

### Contrato da CRF

- Origem `https://atendimento.sefaz.pe.gov.br/`. A CRF abre uma aba própria no
  Chrome do SP e reaproveita a sessão existente do Login Único. Se o PE cair no
  login, o atendente confere a sessão SIDEB com a sonda do serviço SP e lê o
  mesmo `estado()` de `GET /sefaz-sp/estado`. Com `sessao_valida=true`, devolve
  `SESSAO_SP_VIVA_PE_SEM_LOGIN`, sem relogin nem cobrança. Se a leitura for
  inconclusiva, devolve `SESSAO_SP_NAO_CONFERIDA`, também sem relogin.
- Com `sessao_valida=false` e a opção de certificado presente, o PE pode
  relogar pelo e-CNPJ via `criarReloginComFreio`, grupo `sefaz-pe` e livro
  `/estado/govbr-manter/relogin-livro.jsonl`. Uma variante sem certificado
  admite uma única entrada em nova aba. Só a tela de consentimento do gov.br
  que identifica **e-Fisco - Sefaz PE** permite clicar **Autorizar**. A aba do
  PE bloqueia as URLs de logout do portal e do gov.br.
- Em **Certidões e Cadastro**, o formulário `frm_psfz_cert_regularidade_fiscal` usa 2
  para CNPJ e 3 para CPF, ambos numéricos e com dígitos válidos. **Pesquisar** abre
  `#modalBso`. O Turnstile invisível libera **Prosseguir** no Chrome em 11 a 25 s nas
  medições. O robô espera o botão habilitar e clica uma vez, sem solver para o Turnstile.
- A origem chama `POST /lowcode/faas/run/IntegracaoSefazCertidao` com
  `{execute: "certidaoRegularidadeFiscal", data: {tp, nuDoc, tokenBso}}`.
  A resposta medida traz `context.response.data` com `base64PDF`,
  `listIrregularidades` e `protocolo`. Um `response.status=500`, mesmo dentro de HTTP
  200, significa indisponibilidade, sem cobrança ao cliente nem veredito.
- O atendente recebe `POST /sefaz-pe/certidao` com Bearer interno, `documento` e
  `pedido_id` UUID v4/v5. A reserva em disco precede o atendimento. Repetir o ID
  devolve a indicação de pedido já recebido, inclusive após reiniciar o serviço.
  O robô só clica uma vez pelo mesmo ID.
- `SUCESSO` devolve PDF original em `pdf_base64`, `sha256`, `protocolo`,
  `irregularidades` e `situacao` extraída do PDF. Se a origem listar irregularidades
  sem PDF, retorna `IRREGULARIDADES_SEM_PDF` com o protocolo disponível, sem situação
  de certidão. O Laravel devolve o motivo e estorna a consulta nesse desfecho.
- `CndEstadualDiretaPeFonte` usa `sefaz_pe_regularidade` e continua
  `FonteNaoIdempotente`. O Laravel confere hash, identidade e situação, extrai
  validade e eventual ressalva de licitação do texto e arquiva o PDF no disco privado
  do responsável. Prazo ou regra de licitação ausente no texto fica sem confirmação.
  Ressalvas limitadas a determinados objetos da licitação são preservadas no resultado,
  conforme o [formato de CRF publicado](https://cachoeirinhaprev.pe.gov.br/wp-content/uploads/2025/11/14.02.2026-Certidao-de-Regularidade-Fiscal.pdf#page=1).

### Operação

O atendente estadual no container `oficialdata-rpa-1` mantém SP e AP na porta 3018. Desde
21/12/2026, com `RPA_SEFAZ_PE_REGULARIDADE=1`, a ponte legada do PE não sobe mais na 3018
(`ufsDoAtendentePrincipal`). A CRF escuta na porta **3033** do mesmo processo. Ela usa o CDP local :9346 e o perfil já provisionado de SP em
`/estado/chromes/sefaz-sp-isolado-20261102/perfil`. A conexão CDP do PE
fecha suas próprias abas e preserva a última aba do navegador.

A fila dá prioridade ao SP, e a trava
`/estado/sefaz-sp/sonda-isolada/operacao.lock` aplica a exclusão também
aos outros processos. O PE cede antes de relogar ou emitir se chegar
um pedido do SP. A chave do 2Captcha vem de
`/etc/oficialdata-sefaz-estaduais.env`. O livro compartilhado limita
o gasto e cada pedido admite até cinco rodadas (R$ 0,10 estimados).

Para a virada, publicar a release e aplicar
`docker/rpa/infra/oficialdata-sefaz-estaduais-pe.conf.in` como drop-in de
`oficialdata-sefaz-estaduais.service`. A atualização do atendente precisa
de uma janela de manutenção do SP. Preparar `/estado/sefaz-pe/regularidade`
para `www-data` com modo 0700 e conferir as portas 3018 e 3033,
configurar `RPA_SEFAZ_PE_BASE_URL=http://rpa:3033` e abrir o gate somente
após conferir o PDF real e aprovar a troca de escopo. Os contratos por UF
e da unificada continuam sob a chave `cnd_estadual`. As tentativas com
perfil separado são históricas. [Ledger de 15/12](smokes.md#15122026-regularidade-fiscal).

Diagnóstico de falha (16/12/2026): o registro do pedido em
`/estado/sefaz-pe/regularidade/pedidos/<sha256>.json` guarda o `codigo` do robô quando o
estado fica `CONFERIR_RESULTADO`, e o provider grava `sefaz_pe.sem_pdf` no `laravel.log` com
`estado`, `codigo`, `relogins` e `custo_estimado_brl`. O cliente continua vendo só a mensagem
genérica. Depois de Autorizar, o portal volta em branco em `/portalsefaz/lowcode/form/...`; o
robô trata esse retorno como portal autenticado e abre o formulário pelo endereço direto (PR #480).

- [x] Robô da CRF, integração Laravel, idempotência e parser cobertos com testes locais.
- [x] Emissão e PDF da CRF pelo caminho completo no atendente compartilhado (17/12/2026, nº 2026.000022873482-53). Gate `cnd_estadual_direta_pe` aberto; `RPA_SEFAZ_PE_BASE_URL=http://rpa:3033`.

## Retomada para sessão nova — 03/11/2026

**Última evidência:** comparação offline GPF/Portal e leitura de 15h24–15h26, [ledger](smokes.md)
e [contrato](certidao-debitos.md). Arquivos `pe-equivalencia.json`/`pe-dom.json` em
`assets-privados/sefaz-estaduais-retomada1517-20261103/`, manifesto conferido nesta preparação.
Login humano 23h55 de 02/11 e formulário 00h10–03h58 são evidências anteriores, não sessão atual.

**Comprovado:** dois alvos com PDF Portal; original GPF próprio corresponde à negativa
Portal desta amostra CNPJ sem IE ativa. Escopo dívida ativa, **inválida para licitação**,
validade 30/01/2027. Às 15h25 havia abas logout/GPF e não o formulário Portal. **Hipóteses:**
expiração no servidor, causa ligada à confiança no navegador, TTL/recuperação automática e
equivalência integral ao PDF efetivamente revendido. Ausência de formulário não prova logout;
domínio/slug iguais e dois originais próprios não substituem prova histórica da revenda.

**Tentativas e freios:** histórico contém falha QR/SSO, recuperação humana, consentimento
de inspeção, reuso SPA recusado pelo preflight e entrada regular posterior funcional.
Login 23h55 foi relatado sem captcha/2FA; não eliminar intervenções futuras por essa amostra.
Não repetir QR/login/Pesquisar, atualizar aba de logout, apagar marker/reserva ou emitir
como keep-alive. `Pesquisar` já solicita documento. Não repetir descoberta paga InfoSimples
nem ampliar a investigação para novo produto CRF por causa da ressalva de licitação.

**Próxima ação:** buscar original histórico já contratado do mesmo alvo/desfecho ou
confirmação verificável do contrato GPF→Portal, e confrontar escopo/ressalvas/validade.
Sucesso: equivalência sustentada por essa prova, com lacunas dos demais desfechos explícitas.
Sem original/confirmação, manter equivalência parcial e PE excluído da API. Em retomada
operacional posterior, entrada regular sem alvo/Pesquisar deve comprovar acesso ao formulário;
login/consentimento exigido interrompe para humano, sem loop. Nova operação após recuperação,
CPF/IE/IE ativa/positiva/narrativa/capacidade continuam pendentes; nenhuma emissão nesta etapa.

**Preservar:** `/estado/chromes/sefaz-humano-20261101-2/perfil`, display 95, Chrome PID
1943430/início 73636973, além do perfil gov.br anterior. Manter SP PID 2193895/início
80983903, ponte/conector comum e atendente 3018/release `16dee0cb-a834f7617ce8`, PB 3019,
DF/CJF 3020 e timer passivo. Conferir identidade do processo antes de manutenção; não
copiar perfil vivo/cookies, limpar locks nem reiniciar Chrome/container. Consentimento
nativo permanece humano quando exigido, sem copiar credenciais para a retomada.
Gate fechado/abertura conjunta, sem fallback pago. [Ordem e autorizações](../sefaz-estaduais/caminho-proprio.md#retomada-para-sessão-nova--03112026).

- [x] Equivalência parcial e estado da última leitura registrados sem nova operação.
- [ ] Prova histórica/contrato equivalente, recuperação/nova operação e integração API.

Log 03/11/2026 — Retomada consolidada sem emissão, preservando escopo DA e pendências PE.

Log03/11,16h — retomada técnica preservou negativaDA/ressalva licitação e exclusãoAPI, semCRF
ou nova busca paga/histórica já esgotada. Último batimento existente16h12: ponte conectada,
DOMlogout/sem prova funcional; não mede expiração. MesmoPID/início, sem login/restart/emissão.
- [ ] Recuperação/equivalência geral continuam abertas; [ledger](smokes.md) registra a leitura.

Log03/11,16h47 — sondaSP implantada em unidadeoneshot separada: não importaPE nem reinicia
3018; ponte ePID/inícioPE preservados. Sem navegação/Pesquisar/login/solver/emissãoPE.
Equivalência parcialDA/ressalva licitação e exclusãoAPI mantidas, semCRF ou manutenção emissora.

## Continuidade delimitada — 03/11, 15h25

Originais próprios GPF e Portal reconferidos offline por bytes/hash/texto. Correspondem
nesta negativa de dívida ativa para CNPJ sem IE ativa após normalizar somente controle,
horário e espaços; validade30/01/2027 e restrição para licitação mantidas. Contrato público
do slug reconferido sem API paga continua apontando o mesmo GPF. Isso conserva equivalência
parcial; não demonstra original histórico da revenda, CPF/IE/narrativa/positiva ou CRF.

Leitura passiva15:24–15:26 encontrou abas de logout e GPF sem prova funcional; o formulário
Portal antes observado já não consta. Não inferir expiração do servidor por essa ausência.
Perfis e sessões não foram reiniciados/limpos e nenhum novo login/emissão foi solicitado
para sustentar sessão. Recuperação para nova operação permanece pendente, sem ampliar produto.
Log03/11 — R$0; evidência e dúvidas concretas no [contrato](certidao-debitos.md) e [ledger](smokes.md).

## Documentos neste diretório

- Este README: contrato de navegação medido e dependência de autenticação.
- [Catálogo operacional](catalogo-operacional.md): executor da chave vendida.
- [Contrato medido](certidao-debitos.md): GPF/Portal, originais, equivalência e limites da substituição.
- [Smokes](smokes.md): ledger de navegação, atos autorizados e PDFs originais.

## Estado verificado — 02/11, sonda aplicada e terceiro concluído

### Contrato e equivalência — atualização02/11,21h

[Contrato medido e busca histórica](certidao-debitos.md): substituição daCND vigente, sem produtoCRF novo; negativa de dívida ativa/ressalvas preservadas, gate fechado/API ainda em manutenção.

**Inspeção separada de autenticação:** tentativa anterior falhou no socket aos301.025ms,
antes deBrowser.getVersion; não demonstra expiração do login nem primeiro comando lento.
Diagnóstico isolado com`ws`/handshake600s conectou em154.084ms apósPermitir humano, no
mesmo perfil. Correção de transporte sóPE testada/aplicada20:28, release`16dee0cb-a834f7617ce8`;
conector comum e tetos de comandos preservados. Só o handshake usa orçamento600s com
bibliotecaws já presente/declarada explicitamente.74testesNode aprovados, incluindo
upgradeWebSocket atrasado local. MesmoPID/início dosChromes. CLI encerrou liberando a
trava;pontePE aguardaPermitir humano,SP reconectou. Até consentir, não há monitoramentoPE
ativo nessa ponte;sem vigilância funcional permanente. DOM não medeTTL no servidor.
SondaGPF de leitura foi implantada19:52 na release`1fb8b2ce-e61d7201c3f9`, preservando
PIDs/inícios dos Chromes. Não confundir essa implantação com a correção posterior do socket.

Log02/11,20h25 — OriginalGPF ePortal correspondem nesta negativa; limites comerciais e
restrição licitação explícitos. Um ato/R$0;sem gate, fallback ou alteração de preço/cota.

**Manutenção19:26 aplicada:** diagnóstico adicional da ponte separa primeiro comandoCDP
expirado/perfil em inspeção/conexão não confirmada. PIDs/inícios dos Chromes preservados;
PE reconectou após umPermitir humano e sonda19:31 reconheceuFORMULARIO_PORTAL_NEGATIVA.
Sem login/navegação/emissão nessa etapa. Falha de monitoramento remanescente:DOM não afere
TTL/autenticação no servidor, sem canário funcional24/7 ou alarme de silêncio novo.

**Equivalência reavaliada19h — permanece aberta:** a
[fonte vendida](https://infosimples.com/consultas/sefaz-pe-certidao-debitos/) declara o caminho
GPF`PREmitirCertidaoNegativaNarrativaDebitoFiscal`; sua captura pública mostra esse formulário.
GET sem login ainda redireciona aoSSO. O caminho novo é a negativa do Portal de Atendimento.
A [orientação oficial](https://www.sefaz.pe.gov.br/Servicos/Paginas/Forms/DispForm.aspx?ID=3)
distingue negativa de débitos inscritos em dívida ativa de regularidade fiscal/CRF para
licitações. Correspondência de família é indício; endpoint/nome/captura pública não comprovam
igualdade do PDF efetivamente vendido para estes alvos. Não há original anterior da revenda
para os dois CNPJs autorizados no acervo conferido; nenhum ato pago de descoberta foi feito.
Pendência concreta: comparar original já contratado da fonte vendida e mesmo alvo/desfecho,
ou obter confirmação oficial verificável do contratoGPF→Portal, preservando abrangência,
ressalvas e validade. Documento próprio é **dívida ativa, inválido para licitação pública**.
PE fica explicitamente excluído da API estadual própria, mesmo em manutenção, até resolver
essa equivalência; a integração técnica não encerra a pendência. Perfil/ponte não reiniciados.

Às14:11:10BRT, após **Permitir humano** pelo VNC, ponte conectou e sonda corrigida reconheceu
`FORMULARIO_PORTAL_NEGATIVA` na tela real. Correção aplicada/verificada; leitura sem valores,
handlers executados, navegação ou emissão. Isso não prova sessão no servidor.

Entrada regular pública às14:11:54 mostrou botão Login; um clique oficial recuperou a conta
às14:12:32 **sem QR/senha/consentimento humano de login novos**. A home pública mostrar
Login não prova expiração: o SSO ainda pôde recuperar a sessão. Último ato próprio anterior
às12:49:59, terceiro às14:13:57; esse intervalo não mede TTL, pois houve navegações/SSO.

| Alvo autorizado | Número | Bytes | Laravel | SHA256 |
|---|---|---|---|---|
| Brasil Salomão44.230.464/0001-60 |2026.000021516297-65|50680|2,52s|`2899b74aaae63ebc8c2b05e681739f937dbb989429ca3f17fe2b15042d398c43`|
| OficialData63.112.970/0001-07 |2026.000021516321-21|50677|2,51s|`04e5658f1f0b0ad20cdc2073373a47ee072f045f7e14b8a632d8d66b7b9066bc`|

Um POST por alvo/R$0 cada, mesma ponte e perfil. PDF confere CNPJ completo, sem razão social;
portal mostrou razão social Brasil Salomão esperada. Validade explícita30/01/2027 e escopo
**dívida ativa/sem inscrição ativa/Inválida para Licitação Pública** preservados. Equivalência
com `sefaz/pe/certidao-debitos` continua aberta; segundo alvo não transforma essa pendência
em concluída, nem substitui GCC/regularidade fiscal.

**Limite real de reuso da SPA:** voltar pelo breadcrumb abriu campo vazio, mas o pedido
próprio às14:16:16 foi recusado pelo preflight antes do marker/POST (0,11s). Diretório vazio
e ausência de marker obrigatório confirmados. Não repetir em loop. A entrada regular nova,
seguida do fluxo oficial até formulário vazio, permitiu o único POST próprio às14:23:04,
sem remover marker JavaScript. Piloto Chromium inteiramente interceptado reproduziu bloqueio
no contexto SPA e liberação apenas em novo documento, sem requisições à origem. Não declarar
reuso comercial automático de formulário: a preparação entre operações ainda é manual.

Replay do ID terceiro e conflito de CNPJ recusados antes da fila, sem novos atos/diretórios
ou PDF no retorno. Capacidade provada: dois atos sequenciais, sem benchmark de volume ou
concorrência agregada. Às17:16 só DOM permaneceu reconhecido; autenticação atual de servidor
não conferida. Monitor30min encerrou; atendente/ponte ativos, sem canário funcional24/7 novo.
Não é necessário novo Permitir por pedido; humano apenas se conexão/login realmente exigir.
Provas: `assets-privados/sefaz-estaduais-reuso-20261102/pe-*/` e `pe-replay-real-20261102.json`.

## Estado atual — E2E próprio concluído em02/11,gate fechado

Login humano renovado no mesmo Chrome/perfil;portal reconheceu a conta às12:48.
Menu **Certidões → Certidão Negativa** abriu campo vazio/CNPJ selecionado. Um único ato
pelo smoke Laravel e atendente implantado concluiu em **2,57s**,custo externo **R$0**,
sem nova conexão/consentimento por pedido,solver,proxy pago ou retry.

Original **2026.000021515986-14**,50.677bytes,emissão **02/11/2026 12:49:59**,
validade explícita **30/01/2027**,SHA256
`cce8d92670ce3092b805467bcbf5c02b81779c8fb662061ecb36029bbce1e471`.
CNPJ próprio **63.112.970/0001-07**,identidade/texto/visual/hash conferidos. Escopo continua
**dívida ativa**,alvo sem inscrição ativa e **“Inválida para Licitação Pública”**;não equivale
à regularidade fiscalGCC. Original anterior preservado. Provas privadas:
`assets-privados/sefaz-estaduais-implantacao-20261102/pe-ato01/`.

O gate permanece fechado;chave/preço/cota/card/ausência de fallback e abertura conjunta
preservados. Próximos passos:TTL/renovação controlada,fila/concorrência,terceiros e demais
identificadores/desfechos,além de conferência externa do número. Nenhuma emissão adicional
é necessária só para provar disponibilidade técnica. AC bloqueado e PR congelado seguem
com evidências e condições de retomada.

**Sonda (antes da manutenção13:42):** a release anterior reconheceu a conta,mas omitiu o formulário. Seu classificador
exigia título visível e campo dentro de`form`;a tela não mostrava o título. Provider fez
preflight próprio e concluiu. Correção do
classificador preparada para reconhecer exclusivamente a estrutura Angular/handlers medidos,
sem ler valores ou executá-los;**12testes diagnóstico+6ponte Node22 passaram**. Mudança aplicada na manutenção13:42 junto aos guardas de pedidos,
na release50ae8e6a-dd400a8b6df1. Verificação real do classificador aguarda conexão PE
consentida; ponte voltou a AGUARDANDO_HUMANO sem causa preservada, sem retry automático. Estado técnico não substitui o preflight do ato.

## Reuso, terceiros e equivalência — atualização02/11 após13h22

Usuário autorizou OficialData e **BRASIL SALOMAO E MATTHES ADVOCACIA,
44.230.464/0001-60**, identificado em comprovante local anterior. Provider/adapter passam
por lista fechada desses dois CNPJs; isso autoriza experimento, não declara homologação do
segundo alvo. Resposta do próprio entregue para o terceiro é recusada pelo parser/teste.

Às13:22, DOM ainda reconhecia conta; isso não comprova autenticação atual no servidor.
Monitor passivo iniciado13:32 por30min não navega, limpa formulário/resultado, reloga ou
emite. Duração efetiva e reuso de dois atos continuam pendentes. A guarda persistente de ato
ambíguo está preparada/testada, inclusive após reinício e troca de alvo, para a manutenção
junto à sonda. Procedimento e limites no [atendente estadual](../sefaz-estaduais/README.md#procedimento-de-manutenção-da-sonda-e-guardas).
A manutenção13:42 aplicou a sonda e a proteção persistente global PE. A ponte de
reconexão não conectou e não informou a causa; validação funcional pendente, sem relogar ou emitir. Não declarar volume ou atendimento geral.

**Equivalência comercial continua aberta.** Código da fonte vendida resolve PE para
`sefaz/pe/certidao-debitos`. A [página pública do fornecedor](https://infosimples.com/consultas/sefaz-pe-certidao-debitos/)
aponta ao GPF do e-Fisco, aceita CPF/CNPJ/IE e login/A1; o nosso ato veio do novo Portal de
Atendimento. Coincidência de nome ou origem institucional não prova igualdade de cobertura.
A [orientação oficial](https://www.sefaz.pe.gov.br/Servicos/Paginas/Forms/DispForm.aspx?ID=3)
diferencia dívida ativa (negativa) de irregularidades/uso em licitação (regularidade fiscal).
O PDF próprio mantém dívida ativa, sem inscrição ativa, exclusão de exigibilidade suspensa,
ressalva de cobrança futura e **Inválida para Licitação Pública**.

Busca local restrita aos dois CNPJs não encontrou resultados PE no bloco `cnd_estadual` nem
certidão PE arquivada para comparação; não houve chamada paga de descoberta. O resultado
antigo606 do lote1014 já documentado não contém PDF e não resolve equivalência. Fechar a
pendência exige comparar documento/comprovante anterior do slug vendido ou comprovar a
relação GPF→Portal e escopos medidos, sem substituir GCC nem inventar abrangência por IE.

### Diagnóstico de consentimento preparado para a próxima manutenção

O conector atual distingue orçamento do handshake (`consentimentoMs=600000` nesta ponte)
e orçamento de cada comando (`tetoMs=20000` padrão). Piloto com socket simulado reproduziu
primeiro comando expirando antes do orçamento de consentimento; **não prova que essa foi
a causa da falha real**. A tela antiga pode continuar mostrando Permitir sem conexão confirmada.
Não automatizar sua aprovação nem repetir em loop.

Preparada instrumentação na ponte PE para expor somente motivos fechados:
`PRIMEIRO_COMANDO_CDP_EXPIRADO`, `PERFIL_EM_INSPECAO`, `CONEXAO_NAO_CONFIRMADA`.
Testes recusam mensagens/endpoint/segredos no retorno e impedem segunda instância de
assumir ou destravar o perfil original. **Essa instrumentação ainda não está
na release50ae8e6a-dd400a8b6df1**; próxima manutenção deverá incluir o hunk e testar a causa
sem classificar falha técnica como sessão gov.br expirada. Não alterar o conector compartilhado
sem a coordenação de [infraestrutura](../../plataforma/rpa/infraestrutura-chromes.md).

Em13:54, após nova disponibilidade do operador, aviso antigo foi cancelado com Escape,
sem aprovação, e uma nova conexão solicitada uma vez. Às13:57 ainda aguardava consentimento;
VNC restrito preparado, adaptação para celular depende do IP público informado pelo usuário.

## Contrato parcial e distinção dos serviços

Em31/10/2026, Chromium153 real no nó RPA existente visitou:
`https://efisco.sefaz.pe.gov.br/sfi_trb_gpf/PREmitirCertidaoNegativaNarrativaDebitoFiscal`.
Sequência medida: e-Fisco302 → `sso.sefaz.pe.gov.br/auth/realms/sefazpe/` (cliente
`efisco-cli`)303 → broker`govbr`303 → `sso.acesso.gov.br/authorize` → `/login`200.
Querystrings com estado, nonce e códigos são efêmeras e não fazem parte do contrato persistido.
O login traz hCaptcha invisível; não houve interação, solver nem preenchimento.

No perfil gov.br existente (`/estado/chromes/govbr-recuperacao/perfil`), abas próprias tanto
na rota GPF acima quanto em
`/sfi_trb_gcc/PREmitirCertidaoRegularidadeFiscal` chegaram ao login gov.br.
Não há sessão reutilizável confirmada nem formulário/documento medido nessa rodada.

**Não equiparar os serviços:** a [FAQ oficial](https://www.sefaz.pe.gov.br/Transparencia/transparencia%20ativa/Paginas/Perguntas-Frequentes.aspx)
separa negativa/narrativa de débitos (GPF) de regularidade fiscal (GCC). O link de GCC no
README estadual anterior era pista de autenticação, não prova de equivalência com o produto.
O contrato da revenda `sefaz/pe/certidao-debitos` não é descoberto por chamada paga.
Antes de integrar, conferir escopo do documento retornado e identidade do alvo.

## Diagnóstico do login — 01/11/2026, 04:31–04:34 BRT

Inspeção somente por leitura da aba visível e em foco, preservando Chrome90 e perfil
`govbr-recuperacao`: domínio **`sso.acesso.gov.br`**, caminho **`/login`**, mensagem
**“Captcha inválido. Tente novamente. (ERL0000900)”**. Navegação atual registrada pelo Chrome
com HTTP400. Usuário confirmou a ação **digitar CPF → Continuar**, antes da senha;
o campo CPF estava vazio na inspeção. Nenhum valor digitado/credencial foi lido ou registrado.

API/execute do hCaptcha e seus dois frames estão carregados; handler`onSubmit` chama
`hcaptcha.execute`, e o callback submete`loginData`. Isso comprova código carregado, **não**
validação bem-sucedida do desafio. Cookies habilitados, contexto HTTPS seguro e NTP sincronizado.
O navegador informa`webdriver=true`; é observação, não causa confirmada. Nenhum sinal alterado.

O QR oficial usa`showQrCode`, handler distinto que chama XHR/modal e polling sem referência
direta a`hcaptcha`/`onSubmit` em seu corpo. **Não demonstra dispensa de outras verificações**
nem resolve a causa por si. Usuário se ofereceu para usar QR; orientado um único teste humano
no fluxo oficial, parando no retorno ao e-Fisco ou em novo erro. Ainda sem resultado confirmado.

**Atualização04:44–04:50BRT:** usuário confirmou que o QR também falhou na tela já em erro e
pediu atualização. Foi feito **um GET** da entrada GPF oficial na mesma aba, sem recarregar o POST:
login voltouHTTP200, sem ERL0000900. Na tentativa humana seguinte, o QR apareceu, foi escaneado
e **confirmado no aplicativo**, mas o navegador retornou ao login com **“Captcha inválido.
Tente novamente. (ERL0039300)”**, HTTP400. O agente não repetiu: antes de acionar QR já encontrou
o novo erro e interrompeu. Isso localiza a falha após confirmação humana, antes do retorno ao PE;
não prova a causa nem que trocar QR/perfil resolverá.

Preparada comparação **humana**, sem CDP/atendente, em Chrome de mesmo binário/egresso,
perfil novo`/estado/chromes/sefaz-humano-20261101-2/perfil`, display95, no nó RPA existente.
Perfil original e PID322 preservados, sem limpar/copiar cookies. Sem stealth, alteração de UA,
sinais ou proxy. VNC5907 restrito ao IP autorizado por30min, até05:19:54BRT, mesma credencial;
conexão conferida. Um teste humano QR orientado, sem resultado ainda. Mudam perfil e conexão
de automação em conjunto: eventual sucesso não isola um deles como causa. Essa comparação
não é homologação, abertura de gate ou nova emissão.

O [diagnóstico de19/10](../../plataforma/rpa/README.md#login-humano-govbr-em-diagnóstico--19102026)
registra erro semelhante e sucesso manual em outro perfil; não foi comparação que isolasse
IP, perfil ou CDP como causa. Não repetir esse experimento alterando a sessão atual sem evidência.
Não houve reinício, navegação/reload pela inspeção, limpeza de cookies, solver, alteração de
egresso ou tentativa automatizada de login. Provas sanitizadas e hash no [ledger](smokes.md).

## Condição para retomar

### Integração e ponte implantada, gate fechado — atualização02/11

Implementados `SefazPeCertidaoProvider`, `SefazPe/CertidaoPeDocumento` e
`CndEstadualDiretaPeFonte`, ligados aos resolvers por UF, `RpaClient`, configuração e smoke
Artisan existentes. Mesma chave **`cnd_estadual`**, preço/cota/card preservados. Fonte fora do
registry, gate**`cnd_estadual_direta_pe` comentado**, `RPA_SEFAZ_PE_BASE_URL=http://rpa:3018`: nenhuma
troca comercial ocorreu. Provider/RPA recusam alvos diferentes do CNPJ próprio medido antes de
consultar, inclusive CPF/IE/alfanumérico. Abrir gate por si não homologa terceiros/desfechos.

O parser exige o contrato negativo medido: alvo, número, datas explícitas válidas, texto de dívida
ativa/sem inscrição ativa e ressalva de licitação. Resposta desconhecida, GCC, positiva, datas ou
hash divergentes falham sem veredito. O leitor interno do PDF iText/RReport devolve datas antes
ou depois de seus labels; parser cobre as **duas extrações medidas** (interna/layout), sem
deduzir prazo. Normalização mantém`escopo=divida_ativa`, `invalida_licitacao=true` e o aviso
explícito, sem a frase genérica “nada consta na Receita Estadual”. Não inventar autenticação:
o original traz número de certidão, não código de controle separado.

**Ponte RPA implantada02/11:** `docker/rpa/src/sefaz-pe/servico.mjs`,servida pelo
[atendente estadual separado](../sefaz-estaduais/README.md#atendente-estadual-isolado--implantação02112026),
token/fila existentes,sem restart do container ou Chrome. O servidor antigo3000 permanece:

| Rota interna | Limite |
|---|---|
| `POST /sefaz-pe/preparar` | Operador inicia uma conexão consentida; não emite, não reloga, não reinicia Chrome |
| `GET /sefaz-pe/estado` | Estado técnico da conexão; não declara disponibilidade comercial |
| `POST /sefaz-pe/sondar` | Só lê DOM já carregado nas abas PE; não navega, limpa resultado, autentica ou emite |
| `POST /sefaz-pe/certidao` | Reutiliza conexão preparada, trava/captura exclusiva e um clique; ausente/expirada pede humano sem reconectar |

O serviço exige `RPA_SEFAZ_PE_PERFIL` absoluto, `RPA_SEFAZ_PE_CDP_MODULO` absoluto apontando
para cópia controlada do conector existente e diretório privado`RPA_SEFAZ_PE_ATOS_DIR`.
Configurações aplicadas só ao processo estadual,perfil`/estado/chromes/sefaz-humano-20261101-2/perfil`;
conector versionado na release privada. **Conexão consentida confirmada às12:21** após
Permitir humano. A leitura passiva encontrou login PE, sem formulário de certidão. Um GET
da home canônica na mesma aba retornou a Central de Serviços, em “Login de usuário”;
login humano concluído às12:48 e ato E2E às12:49:58–12:50:00, descrito acima.
Trava por perfil impede simultaneidade
com inspeção/smoke; consultas usam conexão única e fila serial. Falha/timeout não chama revenda,
não repete e não cria pendência (`FonteNaoIdempotente`, ver testes do job). Limpeza/reuso de form
após um ato e recuperação da sessão ainda precisam de medição; a ponte não apaga resultado
anterior para permitir emissão nova. Não usar esse rascunho como serviço em volume.

**Validação offline:** regressão das UFs próprias/card único **158 testes/609asserções** passou;
após guarda adicional da fonte, PE isolado **9testes/64asserções** passou. **22testes Node**
(11diagnóstico+6ato+5ponte), pilotos Chromium de coleta/ato já registrados e Pint aprovados.
Prévia Artisan PE sem`--confirmo` validada, sem rede. Runtime conferido: GO/BA/MS/MT/MA/PR/AP/PE
fechados, basePE vazia. Nenhum rebuild, restart, nova emissão ou implantação nesta etapa.

**Pendências preservadas:** medir lease/TTL/fila em operação,
terceiros e demais tipos/desfechos, autenticação do número
existente e transporte HTTP observável sem tokens. SP tem perfil exclusivo e seu próprio
contrato/ledger,sem confundir sucesso pontual fora da janela com24/7. AC/PR continuam
bloqueados com suas provas.
Autorização ampla do operador01/11 substitui novo pedido por ato nesta migração; registrar
alvo/operação/custo/limite e manter guardas,sem loop ou abertura de gate.

### Primeiro ato PE concluído — 01/11, 18:37:58–18:38:00 BRT

Autorização expressa do operador para uma tentativa da própria OficialData/F D D,
CNPJ**63.112.970/0001-07**, R$0 previsto, sem reenvio. Mesmo Chrome/perfil consentido:
preflight, preenchimento validado e **um clique Pesquisar** às18:37:58.571; original capturado
às18:38:00.649. Nenhum segundo pedido. Nenhum solver/proxy pago ou chamada ao intermediário.

**PDF real conferido por texto e visualização:** Certidão Negativa de Débitos Fiscais
**2026.000021511881-06**, emissão**01/11/2026,18:37:59**, validade explícita**29/01/2027**,
CNPJ correto,50.676bytes,1página, SHA256
`2a9477330d9e9dbef32a597127e94ea9830c8d69821cb3bf20bc3542ceb34228`.
Retorno do controller trouxe apenas a chave`base64`, cujos bytes foram preservados.

**Escopo e ressalvas obrigatórios:** ausência de débitos em situação irregular **inscritos na
Dívida Ativa de Pernambuco**; o alvo não possui inscrição ativa no cadastro estadual. O texto
exclui débitos com exigibilidade suspensa e preserva a cobrança futura. Documento declara
**“Inválida para Licitação Pública”**; para licitação aponta **Certidão de Regularidade Fiscal**.
Não normalizar como regularidade fiscal geral ou omitir essa ressalva. Não emitir GCC sem novo
ato autorizado. Autenticidade deve ser conferida no ARE Virtual segundo o próprio documento;
validação externa do número ainda não realizada.

Originais, texto, JSONs do ato e manifesto:
`assets-privados/sefaz-pe-20261101/ato01/`. PDF e timestamp provam este ato próprio, não a
emissão para terceiro, positividade/restrição, TTL, renovação da sessão ou dedup. Falha nunca
autoriza reenvio. **Gate fechado/baseURL ainda ausente; provider/integração com escopo fiel e
testes offline preparados**, sem nova emissão. Perfil separado existe para a
descoberta PE; serviço persistente com fila/lease, TTL e recuperação humana ainda por homologar
antes de uso em volume. Não conectar e pedir consentimento novo a cada consulta comercial.

### Contrato do botão medido — coleta17:57BRT, preparação18:27BRT

Execução única consentida concluiu e salvou DOM/fontes antes de desconectar. Controller
referenciado e lido comHTTP200:
`/lowcode/forms/portal_sfz/Frm_psfz_cert_negativaFormController.js` (13.082caracteres).
**Correção da atribuição anterior:** `formatarCpnjCpfIe` apenas formata uma string. O botão
**Pesquisar** chama **`filtrar()`**, que valida seleção/documento e chama **`certidaoNegativa()`**.
Não foi executado nenhum desses handlers durante a descoberta.

Contrato estático observado, ainda sem resposta real:

| Peça | Código publicado no controller |
|---|---|
| Integração | `executeFaaS("IntegracaoSefazCertidao", request)` |
| Operação | `request.params.execute = "certidaoNegativa"` |
| Autenticação | `request.params.input_token = LOWCODE_CONFIG.jwtToken()`; somente referência do código, nenhum valor lido/exportado |
| Entrada | `request.data.tp = selectedOption`; `request.data.nuDoc = filtro.replace(/[.\-\/]/g, "")` |
| Tipos | CNPJ`2`, CPF`3`, IE`1`, conforme ramificações de máscara do controller |
| Retorno esperado | Após validação de erro, `scope.result = result.response.data` |
| PDF esperado | `scope.result.base64`; Visualizar/Imprimir apenas abrem/baixam essa base64 |

Logo **Pesquisar já solicita o documento** e exige autorização por ato. O método/endpoint HTTP
do transporte FaaS ainda não foi medido; não chamar a API diretamente nem presumirPOST/GET
pelo form externo. Não há prova de escopo do PDF, terceiro, veredito, validade ou custo real PE.

**Ato preparado, não executado:** `docker/rpa/src/sefaz-pe/{ato,smoke}.mjs` limita o smoke
à própria OficialData/F D D, CNPJ63.112.970/0001-07. Sem`--confirmo`, só prévia, sem abrir
perfil/rede. Com autorização específica: sessão existente consentida, preflight, preenchimento
e validação Angular nativos, **um único clique Pesquisar**, captura dos bytes PDF/hash em
diretório privado exclusivo. Marcador no disco antes do clique e no browser impedem reenvio;
resposta sem PDF, captcha ativo, máscara divergente, ambiguidade ou falha interrompem. Nenhum
cookie/token sai do browser. O capture lê apenas a base64 do resultado dessa operação.

**17 testes Node aprovados (11diagnóstico+6ato)** e piloto Chromium com respostas interceptadas:
1submissão local, PDF original preservado após remoção do form, reenvio recusado,0requisições
liberadas para origem. Apenas transporte sintético; não homologa emissão PE. Guardar o PDF real
e conferir alvo/escopo/datas/desfecho antes de provider/fonte/resolver. Gate continua fechado.

### Handler identificado e coleta única — 01/11, 17:49–17:55 BRT

Consentimento da inspeção detalhada chegou às17:49:59; evidência salva recuperada depois do
processo interativo encerrar. Um binding inicialmente atribuído a **Pesquisar** traz
`formatarCpnjCpfIe('37903370A10C00')`; a definição lida depois confirmou ser somente máscara,
e o clique real é`filtrar()`. O campo visível usa modelo Angular`filtro` com
`ng-change="filtro = aplicarMascaraDocumento(filtro)"`. Radios usam`selectedOption` e
`onRadioButtonChange()`. O argumento literal não comprova endpoint ou significado; o handler
não foi executado. O formulário continua vazio, conta reconhecida, sem nova consulta/emissão.

Preparado modo`--uma-leitura` na CLI: uma conexão consentida salva **DOM e contrato estático**
antes de desconectar, sem depender de terminal/stdin permanecer aberto entre turnos. A coleta
lê definições de quatro funções públicas (`formatarCpnjCpfIe`, `filtrar`,
`onRadioButtonChange`, `aplicarMascaraDocumento`) sem invocá-las ou ler modelos. GETs continuam
limitados a JavaScript já referenciado na mesma origem. Conector comum/perfil preservados.

**11 testes Node e piloto Chrome real descartável aprovados**, incluindo saída antes de EOF,
permissões0600, definição de handler lida sem pesquisa e fontes estáticas interceptadas.
Uma execução independente do terminal está aguardando o diálogo nativo, sem reconexão
automática. Não pedir novamente login/cadastro: o próximo requisito é apenas consentir à
conexão atual para obter a definição do handler. Payload/endpoint/documento PE ainda pendentes.

### Cadastro liberou Certidões — 01/11, 17:42–17:44 BRT

Operador informou conclusão do cadastro; inspeção consentida confirmou, no iframe da mesma
sessão, que o aviso de primeiro acesso desapareceu e a conta permanece reconhecida. O menu
**Certidões** ficou acessível. Aberta apenas **Certidão Negativa**, separada da opção
**Certidão de Regularidade Fiscal**. Nenhum dado do cadastro preenchido pelo usuário foi lido
ou persistido pelo agente.

**Formulário medido no Portal de Atendimento:** título “Certidão Negativa”, três opções
**CNPJ / CPF / Inscrição Estadual**, CNPJ inicialmente selecionado, campo vazio
“Pesquise pelo CNPJ” e botão **Pesquisar**. Nenhum captcha visível nessa etapa; não prova
dispensa nas etapas seguintes. Não preencher alvo ou clicar em Pesquisar antes de conferir
se a operação já emite e apresentar alvo/operação/custo/tentativas para autorização específica.

O formulário pertence ao iframe`/lowcode/form/frm_psfz_home/default`, sob estrutura
`/portalsefaz/lowcode/form/frm_psfz_home/default`, HTTP200. Nessa renderização, inputs radio
têm nomes`929`, `930`, `931`; input de pesquisa`id=input-search`, sem`name`; botão inicial
é`type=submit`. O form genérico declara`method=get`, mas **Angular pode interceptar**:
isso não homologa método, endpoint, payload ou retorno do serviço. Leitura de bindings e
JavaScript referenciado preparada, sem executar rotina de pesquisa. Não extrapolar contrato
do GPF legado nem equiparar os dois documentos pelo nome.

Aba antiga gov.br403, logout400 e erro GPF permanecem independentes desta sessão funcional
de **acesso ao formulário**, sem confundir essa prova com emissão. Nova ferramenta reconhece
`FORMULARIO_PORTAL_NEGATIVA`, preserva a rota pública longa GPF e permite apenas GETs de
JavaScript já referenciado da mesma origem, sem query/cookies/tokens exportados. **9 testes
Node aprovados**; nova inspeção com bindings aguarda consentimento nativo, sem repetir login.

### Retomada — 01/11, 16:49–16:50 BRT

Chrome humano e original continuam vivos. Aba atual mostrou **“Parâmetros ausentes:
id_token_hint”** em `sso.transdigital.ati.pe.gov.br/auth/realms/sefaz-prd/protocol/openid-connect/logout`.
Endereço conferido por OCR em memória, sem query/valores. Não há prova do que causou a transição,
de cadastro concluído ou de TTL; não preencher o parâmetro com token extraído como correção.

Diálogo de depuração permaneceu aberto após o solicitante encerrar; processo da CLI conferido
ausente. O agente clicou **Cancelar**, sem aprovar consentimento, e abriu um GET da home pública
em nova aba: portal carregou com **Login com gov.br**. Demais abas/perfil preservados.
VNC5907 preparado até17:20BRT, mesma credencial/IP autorizado. Retomar login pelo botão oficial
com o operador e, se ainda exigido, concluir o pré-cadastro descrito abaixo. Não iniciar nova
conexão CDP enquanto o operador não estiver disponível para consentir; nenhum retry automático.

O diagnóstico local agora também distingue esse erro de logout: **7 testes Node e piloto Chrome
descartável aprovados**. Isso corrige leitura/classificação, não o serviço externo ou sua causa.
Não há garantia de sessão permanente; medir TTL e acesso GPF após resolver cadastro/login.

### Pré-cadastro medido — 01/11, 06:20–06:32 BRT

**Pré-requisito medido: pré-cadastro humano no Portal de Atendimento.** Nova inspeção visual
do mesmo Chrome/perfil mostrou a conta reconhecida no cabeçalho. Abrir **Certidões** exibiu
**“Este é seu primeiro acesso”**, com exigência de pré-cadastro de endereço. O botão **“Seguir
para cadastro”** abriu **“Cadastro de Novo Contribuinte”**: nome, CPF, CEP, logradouro, número,
complemento, bairro, cidade/município, UF, e-mail e telefone, botão **“Cadastrar”**. Campos vazios
conferidos às06:32. O agente só abriu o formulário; não preencheu, salvou nem aceitou condições.

O reconhecimento da conta **não comprova acesso GPF ou emissão**. A medição anterior da página
principal era incompleta para esse portal: o conteúdo fica em iframe, e a estrutura carregada
não permitia concluir bloqueio externo ou ausência permanente de sessão. TELESEFAZ passa a ser
escalonamento **condicional**, caso o retorno GPF continue falhando após o pré-cadastro. Os
erros/ocorrências anteriores permanecem no histórico; não há causa ERL/403 confirmada ou garantia
de que não se repitam.

VNC5907 reaberto às06:22 até06:52BRT, somente ao IP autorizado e mesma credencial. Chrome e
perfil originais preservados. Operador orientado a preencher/conferir seus dados e concluir o
cadastro, parando antes de emissão. Não pedir QR/CPF novamente para resolver esse pré-requisito.

**Prevenção corrigível localmente:** `docker/rpa/src/sefaz-pe/diagnostico.mjs` lê os iframes
acessíveis da mesma origem, distingue cadastro/login/erro/formulário por documento e mantém
uma aba antiga gov.br403 independente do estado atual do portal. A CLI local
`docker/rpa/ferramentas/sefaz-pe-inspecionar.mjs` usa uma conexão consentida, trava por perfil,
prazo de10min para o diálogo e comandos apenas`ler`/`sair`; sem reconexão, navegação ou emissão.
Não modifica o conector comum ou os mantenedores das demais fontes. A trava é específica desta
CLI, não substitui leases da infraestrutura para uso comercial. Trava órfã exige revisão manual.

Validação inicial: **6 testes Node aprovados** (`docker/rpa/testes/sefaz-pe-diagnostico.test.mjs`),
incluindo concorrência, exclusão de valores, classificação e limites de iframe; piloto Chromium
real com respostas interceptadas aprovou2documentos/iframe/valores excluídos, sem requisição
liberada para origem ou submissão (`docker/rpa/testes/sefaz-pe-piloto.mjs`). Não é prova de emissão
PE. Inspeção nova do perfil real aguarda consentimento nativo, sem aprová-lo automaticamente.

### Inspeção consentida e Portal de Atendimento — 01/11, 05:43–05:49 BRT

Consentimento recebido no mesmo Chrome humano, sem reinício. Leitura atual confirmou
**`sso.acesso.gov.br/login`, HTTP403**, texto “Erro: 403 Forbidden”, sem formulário ou código ERL.
O erro já existia antes da conexão CDP; sua causa continua indeterminada.

Um GET GPF em nova aba do mesmo perfil respondeu **HTTP200 com erro de aplicação**, não com
formulário: “Desculpe! Não foi possível concluir a operação com sucesso.” Ocorrência
**`20261101054346332756471-Producao`**. Não houve novo CPF/QR, emissão ou retry de autenticação.
Autorização humana anterior não comprova sessão funcional do e-Fisco.

A [orientação oficial sobre débitos fiscais](https://www.sefaz.pe.gov.br/Servicos/ICMS/Paginas/Forms/DispForm.aspx?ID=9)
publica GPF com IE/CNPJ/CPF e CAPTCHA, dizendo dispensar certificado/conta gov.br. É requisito
**publicado**, divergente da navegação medida; não é formulário homologado. No portal oficial
`atendimento.sefaz.pe.gov.br`, a home pública abriuHTTP200, mas o card **Certidões** mostrou
“Necessário estar logado / Para consumir este serviço é necessário estar logado no GovBr”.

O botão oficial Login aponta para `sso.transdigital.ati.pe.gov.br`, realm`sefaz-prd`, distinto
do realm`sefazpe` do e-Fisco. Um clique no botão abriu a estrutura Portal SEFAZ-PE em
`/portalsefaz/lowcode/form/frm_psfz_home/default`, HTTP200, com iframe
`/lowcode/form/frm_psfz_home/default`, sem formulário visível. Abrir o endereço do iframe em
aba própria levou à estrutura`/portalsefaz`; selecionar “Portal de serviços” voltou ao mesmo
iframe. Nenhum CPF, QR, 2FA ou consentimento adicional solicitado/acionado nessa navegação.
Isso mede carregamento da estrutura, **não autenticação completa nem equivalência de serviços**.

**Intervenção concreta se a entrada continuar nessa condição:** TELESEFAZ precisa identificar
a ocorrência acima e indicar como alcançar hoje a função GPF publicada sem gov.br, ou como
regularizar o retorno ao formulário nesse perfil. Informar horário, URL sem query, mensagem e
ocorrência; não enviar cookies/tokens. Não pedir repetição de QR/CPF como diagnóstico. Não foi
aberto chamado ou enviado contato pelo agente. Naquela rodada, formulário e documento ainda
não tinham contrato suficiente; o portal novo e o PDF próprio foram medidos depois, acima.
Autorização de terceiros segue pendente. Provas sanitizadas no [ledger](smokes.md).

- [x] Navegação Chromium real e infraestrutura gov.br existente conferidas, sem emissão.
- [x] ERL0000900 inspecionado na aba atual, com domínio/mensagem/etapa e limites registrados.
- [x] Inspeção consentida do mesmo Chrome e entrada alternativa do Portal de Atendimento medidas.
- [x] Conta reconhecida no Portal de Atendimento e pré-requisito de primeiro acesso medidos.
- [x] Operador concluiu pré-cadastro; menu Certidões e formulário Certidão Negativa acessíveis
  na mesma sessão, com leitura consentida do iframe. Não é prova de emissão/GPF legado.
- [ ] Identificar contrato de Pesquisar e obtenção do documento no portal novo, incluindo
  transporte HTTP e operação para terceiro. Chamada FaaS/entrada/base64 e PDF real próprio
  conferidos; escopo negativo de dívida ativa, distinto de regularidade fiscal GCC.
- [ ] Medir formulário GPF, campos, elegibilidade de terceiro, eventual janela de atendimento,
  ponto que emite e obtenção do original. Não assumir os campos do GCC.
- [x] Autorização ampla do operador vigente;alvo/operação/custo/limite registrados antes de cada ato.
- [x] Provider, fonte, resolvers e testes com o PDF real, restritos ao contrato próprio
  medido; ponte implantada e E2E comprovado em02/11,gate fechado.
- [x] Uma emissão real própria autorizada, original/identidade/escopo/validade/hash conferidos.

Sessão compartilhada serve à descoberta. Uso comercial exige medir TTL, fila e concorrência;
perfil persistente dedicado se a autenticação ou operação disputar estado com outras fontes,
adotando a infraestrutura existente de leases. Login/captcha não provam inviabilidade.

## Log

- 2026-12-15. CRF passa a reutilizar o Chrome do SP sob a mesma trava e lê o estado do SIDEB antes de relogar.

- 2026-12-15. CRF própria integrada com gate fechado. Observações e smoke do atendente no [ledger](smokes.md#15122026-regularidade-fiscal).

- 2026-11-02 — Sonda aplicada validada após Permitir;SSO recuperou semQR. Dois alvos reais
 2,52/2,51s/R$0,bytes/IDs isolados e replay recusado. SPA protegeu o ato anterior antes doPOST;
  entrada nova funcionou. Equivalência comercial continua pendente;gates fechados.

- 2026-11-02 — Sonda/guardas implantados na release50ae8e6a-dd400a8b6df1; Chrome preservado.
  PontePE voltou sem conexão/causa preservada, sem diagnosticar expiração de login ou emitir.
  Verificação da sonda e terceiro ainda dependem de conexão humana; equivalência comercial aberta.

- 2026-11-02 — Login humano renovado,formulário acessível e um atoPE viaLaravel concluiu
  em2,57s/R$0;original2026.000021515986-14/validade30/01/2027 conferido. Ressalva licitação
  preservada,gate fechado;sonda corrigida/testada,implantação na próxima manutenção.

- 2026-11-02 — Permitir humano confirmado;sondaDOM leu loginPE,sem formulário. Home
  canônica aberta uma vez na mesma aba: Central de Serviços,Login de usuário. Sessão/perfil
  preservados;autenticação humana pendente,nenhum novo atoPE.

- 2026-11-02 — Sonda PE sem emissão implantada e validada com mocks;21testes Node do
  atendente/SP/PE passaram. Preparação da conexão pediu consentimento nativo ao humano,
  sem login,reset de formulário ou nova emissão. SP/AP avançaram independentemente.
- 2026-11-02 — Ponte implantada no atendente estadual interno e URL configurada,sem
  restart de perfil/Chrome/container. Conexão humana pendente,nenhum novo ato ou gate.
- 2026-11-01 — Provider/parser/fonte/resolvers/RpaClient e ponte de sessão preparados, sem
  implantar/reemitir. Escopo/ressalva preservados;158testes de regressão, PE9/64 após guarda,
  22Node e Pint aprovados. Gates novos fechados/basePE vazia; TTL/terceiros/implantação pendentes.
- 2026-11-01 — Único ato PE autorizado concluiu18:38: PDF negativo2026.000021511881-06,
  próprio CNPJ, válido29/01/2027,50.676bytes/hash conferidos. Escopo dívida ativa e invalidez
  para licitação preservados. Sem reenvio/custo externo/gate aberto; integração e sessão contínua pendentes.
- 2026-11-01 — Coleta17:57 concluiu: Pesquisar→filtrar→certidaoNegativa solicita FaaS e espera
  base64. Máscara inicialmente confundida corrigida. Ato próprio preparado sem executar,
  17testes/piloto Chromium aprovados; autorização específica/PDF/contrato do retorno pendentes.
- 2026-11-01 — Às17:49–17:55BRT, recuperada leitura consentida de bindings: Pesquisar chama
  `formatarCpnjCpfIe` com argumento literal; handler não executado. CLI recebeu modo de coleta
  única sem dependência do terminal,11testes/piloto Chrome aprovados; definição do handler pendente.
- 2026-11-01 — Às17:42–17:44BRT, cadastro humano removeu pré-requisito e liberou menu/formulário
  Certidão Negativa, CNPJ/CPF/IE e Pesquisar. Sem alvo, pesquisa, captcha resolvido ou emissão.
  Bindings/fontes estáticas em descoberta;9testes aprovados, gates/condições comerciais intactos.
- 2026-11-01 — Às17:38BRT, VNC5907 reaberto a pedido do operador até18:08, somente IP/32
  autorizado e mesma credencial. Home do portal conferida com Login; Chrome/perfil preservados,
  sem nova navegação, login, conexão CDP ou emissão. Operador pode coordenar Astra em paralelo.
- 2026-11-01 — Às16:49–16:50BRT, erro de logout sem`id_token_hint` e diálogo órfão conferidos;
  diálogo cancelado, home oficial aberta em nova aba com Login. VNC até17:20;7testes/piloto Chrome
  aprovados. Perfil preservado, login/cadastro humanos pendentes, sem novo ato ou gate.
- 2026-11-01 — Às06:20–06:32BRT, conta reconhecida no portal; Certidões exige pré-cadastro
  humano de endereço, aberto sem salvar. VNC temporário até06:52. Diagnóstico de iframes corrigido,
  6 testes e piloto Chromium offline aprovados; suporte passa a escalonamento condicional.
- 2026-11-01 — Às05:43–05:49BRT, inspeção consentida confirmou gov.brHTTP403 e GPFHTTP200
  com erro/ocorrência, sem formulário. Portal alternativo exige login no card; botão abriu
  estrutura sem formulário. Divergência com orientação pública e intervenção TELESEFAZ
  especificadas; sem novo QR/CPF, emissão, provider ou gate aberto.
- 2026-11-01 — Às05:40–05:43BRT, recurso de depuração habilitado pelo operador, mas conexão
  ainda sem consentimento: diálogo nativo “Permitir a depuração remota?” observado sobre a
  tela gov.br/403. Duas solicitações expiraram sem conexão; prazo ajustado para10min.
  Nenhum consentimento automatizado, login repetido ou perfil reiniciado. Prova no ledger.
- 2026-11-01 — Às05:29–05:34BRT, tela atual e endereço conferidos: `sso.acesso.gov.br/login`,
  “Erro: 403 Forbidden”. Barra lida por OCR em memória, sem registrar query. Configuração de
  depuração aberta em nova aba, caixa desmarcada aguardando humano; erro/perfil preservados.
- 2026-11-01 — Às05:27BRT, reaberto somente o VNC5907 a pedido do operador, até05:57BRT,
  mesmo IP/credencial. Chrome1943430 e perfil continuavam vivos; nenhum restart ou novo login.
- 2026-11-01 — Operador informou autorização e-Fisco no Chrome humano separado. Tela PE mostrou
  erro com ocorrência2026110104584410761467452-Producao; depois marca gov.br/403 antes de qualquer
  clique do agente. Sessão autenticada não confirmada; inspeção consentida solicitada sem reinício.
- 2026-11-01 — Erro na etapa humana CPF→Continuar: captcha inválido no login gov.br,
  HTTP400. Perfil/sessão preservados; prova sanitizada e leitura do handler QR registradas,
  sem atribuir causa a IP/navegador. Um teste humano QR orientado, resultado pendente.
- 2026-11-01 — Atualização única autorizada removeu erro da tela; QR humano confirmado no app
  voltouERL0039300/400. Comparação humana isolada preparada no display95/VNC5907, sem CDP,
  com perfil anterior preservado; aguardando resultado, sem retry automatizado/gate/emissão.
- 2026-11-01 — A pedido do operador, VNC direto reaberto por30min apenas ao IP informado,
  com a credencial preservada e encerramento automático. Chrome/perfil mantidos; aguardando
  login/2FA/consentimento humanos, sem emissão nem alteração de gate.
- 2026-10-31 — GPF/SSO e GCC medidos em navegador e perfil existente; ambos no login.
  Dependência concreta de humano registrada; distinção dos documentos preservada. Sem ato/gasto.

### Reconexão confirmada20:32 e observação passiva

ApósPermitir humano,pontePE confirmouCONEXAO_EXISTENTE e sondaLEITURA_CONCLUIDA com
FORMULARIO_PORTAL_NEGATIVA;SP tambémCONEXAO_EXISTENTE. Sem login,navegação ou emissão.
GPF está na tela de sucesso do ato anterior;SEM_PROVA_FUNCIONAL nesse resultado não é
login expirado nem falha da emissão. Correção de transporte validada em produção.
Monitor passivo existente iniciado20:32:56,7amostras/30min,previsão até21:02:56BRT;
primeira amostra positiva para ambas as conexões. Só estado técnico/DOM,sem renovar login
ou manter sessão viva por documentos. Resultado final/TTL no servidor ainda não medidos.
Provas:`assets-privados/sefaz-estaduais-pb-api-20261102/verificacao-apos-permitir-2032-20261102.json`;
coleta privada`/estado/sefaz-estaduais/evidencias/monitor-pos-gpf-2033-20261102/`.
Log02/11,20:32 — conexãoPE reconfirmada após manutenção; monitor passivo limitado ativo,
sem necessidade dePermitir por pedido e sem promessa de disponibilidade permanente.

## Observação recorrente02/11,22h

Timer técnico a cada5min implantado em release separada, sem emissão ou renovação de login.
Às22:50, a ponte permanecia conectada, mas o DOM mostrou erro de retorno/logout. Recuperação
funcional ainda pendente; esse erro isolado não prova expiração. Diagnóstico e próxima ação
no [ledger](smokes.md); procedimento no [atendente estadual](../sefaz-estaduais/README.md).
Mantidas as pendências de equivalência histórica/desfechos/API, dívida ativa e restrição
para licitação, sem exigir CRF novo. Log02/11: monitor recorrente aplicado; perfis preservados.


Atualização02/11,23:55: login humano por CPF/senha concluído, sem captcha nem2FA segundo
relato do operador. Tela e sonda confirmaram `CONTA_RECONHECIDA` na home PE; recuperação
interativa confirmada, sem emissão. Confiança prévia no navegador é hipótese do operador,
não causa comprovada das dispensas; renovação automática, TTL e nova operação permanecem
não medidos. A aba antiga de logout continua visível para a sonda, sem invalidar a home.
Log02/11,23:55 — conta reconhecida após login humano; perfil e gates preservados.


## Retomada03/11 — formulário sem outro login

- [x] Login humano02/11,23:55 reconhecido; navegação regular por Serviços → Certidões →
  Certidão Negativa chegou ao formulário03/11,00:10, sem nova autenticação, alvo ou emissão.
- [x] Sonda confirmou `FORMULARIO_PORTAL_NEGATIVA` às00:10:38 e02:42:35. Permanência do
  DOM observado por2h31m57s desde a primeira leitura do formulário; não é TTL no servidor.
- [x] Monitor passivo atualizado sem reiniciar3018/Chromes: erro em aba antiga de logout
  fica como aviso separado quando há formulário reconhecido; outros erros/login continuam
  exigindo diagnóstico. Release `d85a837bec82352d`, coleta5min, sem renovação/login/emissão.
- [ ] Nova operação após recuperação, autenticação no servidor e equivalência histórica/API
  permanecem pendentes. Não emitir para manter sessão viva nem ampliar cobertura para CRF.

Log03/11 — retomada do formulário e monitor corrigido comprovados; nenhuma nova certidão PE,
gastoR$0, perfis preservados e gate fechado. Procedimento/provas no [ledger](smokes.md).


Observação03/11,03:12:42: formulárioPortal ainda reconhecido por leituraDOM, sem navegação,
login ou emissão nesta rodada. Intervalo desde00:10:38 é3h02m04s, nãoTTL/autorização atual
no servidor. Perfis/PIDs/inícios preservados; nova operação e equivalência/API pendentes.
Log03/11 — monitor passivo segue sem emitir para sustentar sessão.


## Observação03/11,03:58

- [x] Formulário ainda reconhecido,3h47m42 entre observações desde00:10:38; nenhum login,
  refresh ou emissão nesta rodada. Não é medição deTTL/autenticação atual no servidor.
- [ ] Recuperação funcional para nova operação e equivalência histórica do slug vendido
  continuam pendentes; negativaDA/inválida licitação não foi ampliada paraCRF.

Log03/11 — timer existente atualizado para também observarDF/MA, sem restart das sessões;
nenhuma açãoVNC necessária nesta leitura. Provas e limites no [ledger](smokes.md).
