---
status: em-andamento
atualizado: 2026-11-10
owner: OficialData
tags: [provedor, evidencias, sefaz-estaduais]
---

# Secretarias estaduais da Fazenda — seletor — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-11-10 — sondagem paga das 10 UFs sem caminho nosso, pela REVENDA

Autorizado pelo Felipe (*"permito smoke pago e as 10 UF sem caminho"*). Alvo **nosso** (CNPJ da
OficialData, `6311297…0107`). Objetivo: antes de pôr essas UFs em venda pela API, descobrir quais o
provedor de fato entrega — a frente inteira existiu para não anunciar cobertura que ninguém tem.

Comando: `php artisan consulta:smoke-fonte cnd_estadual --cnpj=… --uf=XX` (não cobra saldo, não
persiste). Slug sondado: `sefaz/{uf}/certidao-debitos`, chamada de UMA etapa.

| UF | `code` | `billable` | Desfecho | Em venda? |
|---|---|---|---|---|
| AC | 200 | **sim** | certidão entregue | ✅ |
| PA | 200 | **sim** | certidão entregue | ✅ |
| PE | 200 | **sim** | certidão entregue | ✅ |
| RJ | 200 | **sim** | certidão entregue | ✅ |
| RN | 200 | **sim** | certidão entregue | ✅ |
| RO | 200 | **sim** | certidão entregue | ✅ |
| TO | 200 | **sim** | certidão entregue | ✅ |
| **ES** | 615 | não | *"A API foi pausada temporariamente"* — pausa do PROVEDOR | ❌ |
| **PR** | 609 | não | tentativas à origem excedidas | ❌ |
| **PI** | 609 | não | tentativas à origem excedidas, na chamada de UMA etapa | ❌ |

**Custo da sondagem: 7 chamadas faturadas** (~R$ 0,22 cada, ≈ R$ 1,54). As três reprovadas não
faturaram — `609` e `615` são gratuitos, o que torna barato sondar justamente o que não serve.

### O que cada reprovação ensinou

- **ES** é pausa do provedor, não defeito nosso, e volta sozinha. Reacrescentar `ES` a
  `api.cnd_estadual_revenda_ufs` a põe em venda no mesmo instante — uma linha, sem deploy de código.
- **PR** combina com o que a classe própria dele já registrava: a SEFA-PR reprova a reputação do
  nosso egresso de datacenter e exige saída residencial. O `609` sugere que a revenda sofre do mesmo
  mal, o que é informação nova — até aqui a suspeita valia só para o caminho próprio.
- **PI** é o mais instrutivo: o `609` é da chamada de UMA etapa, exatamente o defeito do lote 1015
  (*"só solicitava e nunca entregava"*). Quem entrega no PI é a `CndEstadualPiFonte`, em DUAS etapas,
  com gate próprio aberto desde 19/10/2026. 🔴 O `CaminhoDiretoResolver` foi corrigido no mesmo dia
  para preferi-la neste canal — sem isso, autorizar o PI venderia a chamada que não entrega. O que
  falta para o PI entrar em venda é um ato real PELAS DUAS ETAPAS, que o `consulta:smoke-fonte` não
  exercita (ele chama a fonte do `FonteRegistry`, não a que o resolver escolhe).

### Preço

As sete em venda pagam a **faixa de REVENDA** da API: R$ 0,66 avulso, R$ 0,39 no Integrador — o
dobro das UFs de caminho nosso, e não é margem: o custo declarado da chave é R$ 0,28 por chamada
(`advocacia.custo_provedor.cnd_estadual`), que em MG/RS/MT não existe. Quem decide é
`FaixaPrecoApi`, perguntando ao resolver qual fonte roda naquele alvo (`api.faixa_por_uf_chaves`) —
não existe tabela de preço por UF escrita à mão. Contrato: `docs/plataforma/api/cnd-estadual.md`.

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-10-15 — identidade visual estadual, sem smoke fiscal

Brasões locais das 27 UFs associados ao lugar consultado no resultado, inclusive na CND própria de MG. Originais vetoriais com procedência e SHA-256 em `resources/data/marcas-cnd.json`; revisão compartilhada em 72 testes/630 asserções e Chromium 1440/390 px, claro/escuro. Evidências privadas em `assets-privados/marcas-cnd-20261015/`. Custo de consulta fiscal/origem/solver: R$ 0; nenhuma emissão, chamada InfoSimples ou autenticação MG executada. Somente downloads públicos de identidade institucional e testes sintéticos; não constitui homologação dos conectores.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/marcas-cnd-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/marcas-cnd-20261015`.

## 2026-10-18 — seleção explícita de várias UFs, sem smoke fiscal

Grade no modal padrão com27 brasões do acervo local, busca, múltipla seleção e confirmação por UF. Conector, contrato de origem, credenciais e gates mantidos; caminho próprio de MG resolvido por alvo. Cotação confere disponibilidade/janela por estado; UF excluída permanece visível sem cobrança.14 casos novos/60 asserções e30 regressões de marcas/MG/escopo/modais, banco exclusivo `oficialdata_test_cndufs_20261018`; inclui saldo/cota, repetição e rollback da fila database na segunda UF. Chromium1440/390/320px, claro/escuro, teclado e alternância;12 cenários cobrindo multi-UF e reedição dos parâmetros por dois acessos, com Blade/JS reais e transporte interceptado. Evidências privadas em `assets-privados/cnd-ufs-integrada-20261018/`. Custo fiscal/origem/solver R$0; nenhuma emissão ou autenticação externa executada. Não homologa emissão para CNPJ fora da sede nas27 origens.

## 2026-10-18 — regressão do lote991, leitura local e apresentação por UF

Rede central reúne os estados do grupo e conserva a marca estadual; ficha consolidada reúne os blocos por alvo. Leitura da página991 no servidor confirmou AC/AL/ES em uma ficha, usando exclusivamente os resultados persistidos.24 testes PHP/151 asserções no banco exclusivo `oficialdata_test_redeufs_20261018`;4 cenários Chromium1440/390px claro/escuro com Blade/JS reais e transporte interceptado, incluindo resposta do lote correto e atualização após encerrar o primeiro lote. Evidências em `assets-privados/rede-multiuf-20261018/`; navegação lateral isolada na fixture. Custo fiscal/origem/solver R$0; nenhuma reemissão, autenticação externa ou nova homologação.

Revisão final do mesmo dia: cadastro histórico exibido uma vez; novas seleções com CND Estadual não disparam cadastro implícito (seleção explícita preservada). Painel extra do topo removido.25 testes focados/166 asserções, incluindo allowlist/atributos dos jobs sem cadastro e consolidação sem duplicar alvo avulso; duas falhas antigas de disponibilidade do catálogo reproduzidas no bootstrap sem os três métodos alterados. `queue:restart` solicitado para aplicar a regra às próximas execuções. Nenhuma chamada à origem/solver nem débito nesta revisão.

Reaproveitamento aprovado em seguida: a ficha também mostra cadastro anterior da mesma conta/documento, datado e sem nova chamada; não entra na contagem de respostas da execução atual. Atualização explícita única para todas as UFs, com falha cadastral sem impedir os resultados estaduais. Prova sintética com banco exclusivo, sem nova emissão estadual ou chamada à Receita; custo externo R$0.

## 2026-10-19 — releitura local do incidente e gate PE

Lotes1010/1027 preservam MG403/fatal;1014 PE606/fatal/billable;1018/1028 RS620/erro_participante/billable e texto genérico com mojibake. Nenhuma chamada repetida. PE configurada com MG em ufs_govbr, credencial enviada apenas como parâmetros da próxima operação autorizada; teste sintético verifica indisponibilidade sem credencial e SP preservada. Conjunto relacionado:102 testes/237 asserções. Custo novo R$0; sem emissão, cobrança ou estorno. Propostas de MG/RS na ficha; causa de RS não comprovada.

Releitura do ledger via métodos reais do model: RS1018 e1028 sem estorno (`totalEstornado=0`), líquido R$4,90 cada. Somente leitura; eventual devolução R$9,80 depende de autorização expressa e não foi realizada.


## 02/11/2026 — implantação isolada AP/SP/PE com gates fechados

- Atendente novo`src/sefaz-estaduais/servidor.mjs` no nó RPA existente,release privada
  `91f087ce-414ae7ca5616`,token/fila existentes,porta3018 só na rede Docker,sem porta host
  ou Traefik. Unidade própria enabled/active;sem token401,com token200,estado não emite.
- Três URLs estaduais adicionadas ao `.env` montado e cache Laravel regenerado. Runtime
  GO/BA/MS/MT/MA/PR/AP/SP/PE todosfalse. Chave/preço/cota/sem fallback pago e decisão de
  abertura conjunta preservados;nenhum lote/saldo/worker/monitor alterado.
-14testes Node22 (5servidor+9ponteSP) passaram. Restart somente do atendente testado,
  Chrome1943430 e2193895 com mesmo início,sem reiniciar container ou navegador. Supervisor
  não inicia Chrome nem prepara login ao subir. Sem ensaio de reboot do host/container.
- AP:um ato próprio autorizado viaLaravel entregou original negativo6.784bytes em9,04s,
  controle3982.3278.9CBD.49A9,R$0;prova fiscal no ledger AP. SP:sondaGET do formulário
  retornou login/AGUARDANDO_HUMANO em1.159ms,sem500/emissão;PE conexão humana ainda pendente.
- Fotografia cgroup2629MiB/3072MiB;sem homologação de volume/concorrência com demais RPAs.
  Provas/manifestos em`assets-privados/sefaz-estaduais-implantacao-20261102/`.
  Rollback só da unidade nova e URLs estaduais;preservar perfis/Chromes/evidências/gates.


## 02/11/2026 — SP E2E e atualização passiva PE

- SP renovou QR humano após observação de403HTML/TypeError do acompanhamento,sem patch
  ou solver;formulário autenticado verificado pelo atendente em407ms. Novo ato próprio
  autorizado viaLaravel entregou original negativoB427F6B195C73,228.210bytes,2,30s,R$0;
  datas pareadas/ressalvas preservadas no ledgerSP.
- Release91f087ce-a130d02215d2 incluiu sondaPE só DOM já carregado,sem emitir ou navegar.
 21testesNode22 (6HTTP+9SP+6PE) passaram. Restart só do atendente,sem reiniciar Chrome ou
  container;PE pediu Permitir humano para conectar,sem novo ato. Não somar esses testes
  com o conjunto inicial14,pois se sobrepõem.
- AP/SP/PE continuam com URLs internas configuradas e gates fechados;abertura conjunta,
  preço/cota/chave/fallback preservados. Implantação de rota não homologa sessão,volume
  ou todos os alvos/desfechos. Provas nos ledgers/diretório privado da implantação.


## 02/11/2026 — conexão PE consentida e retomada regular, sem emissão

- Operador confirmou Permitir;atendente confirmouCONEXAO_EXISTENTE às12:21. Sonda sóDOM
  encontrou SSO PE sem formulário. Um GET da home canônica na mesma aba retornou
  `https://atendimento.sefaz.pe.gov.br/lowcode/public/form/frm_psfz_home/default`,Central
  de Serviços/“Login de usuário”. Leitura passiva12:26:45 confirmaSEM_PROVA_FUNCIONAL.
- Solicitada só autenticação humana pelo botão oficial,com eventualQR/app,parando no
  retorno ao portal. Sem clicar Pesquisar/Emitir,limpar cookies,reiniciar perfil/Chrome,
  copiar sessão ou exportar credenciais. Conexão técnica não prova sessão fiscal autenticada.
- SP após reconexão técnica:formulário autenticado em705ms às12:26:59,sem novo login
  ou emissão. EstadoPREPARANDO anterior era conexão em andamento;não remover trava
  pertencente ao atendente nem interpretá-lo como TTL expirado.
- Provas sanitizadas:`assets-privados/sefaz-estaduais-implantacao-20261102/`. Zero novas
  submissões/custoR$0 nesta verificação;gates/preço/cota/chave/fallback preservados.


## 02/11/2026 — PE E2E via Laravel, uma submissão própria

- Autorização ampla vigente do operador para todos os UFs,sem novo pedido por ato;plano
  privado registrado antes da execução:CNPJ63112970000107/OficialData F D D,Portal de
  Atendimento → CNPJ → um Pesquisar → PDF original,R$0,sem retry/solver/proxy pago/fallback.
- Login humano renovado no mesmo perfil;às12:48:37 sonda confirmouCONTA_RECONHECIDA no
  iframe. Navegação regular pelo menuCertidões → Certidão Negativa abriu campo vazio/CNPJ.
  Sonda manteveCONTA_RECONHECIDA;essa classificação incompleta não era prova de form ausente.
- `cnd-estadual:smoke-direta PE --cnpj=63112970000107 --confirmo` acionou provider/ponte
  implantados,preflight específico antes do ato,marcador12:49:58.454BRT e um Pesquisar.
  ResultadoLaravel sucessoHTTP200 em**2,57s**,R$0,sem nova conexão/Permitir por pedido.
- Original**2026.000021515986-14**,**50.677bytes**,1página,CNPJ correto,emissão explícita
  **02/11/2026 12:49:59**,validade explícita**30/01/2027**,SHA256
  `cce8d92670ce3092b805467bcbf5c02b81779c8fb662061ecb36029bbce1e471`. Bytes/texto/visual
  conferidos. Escopo**dívida ativa**,alvo sem inscrição ativa e**Inválida para Licitação
  Pública** preservados no bloco normalizado;GCC não foi consultada. Número externo não validado.
- Provas/marker/plano/log/PDF/texto/manifesto em
  `assets-privados/sefaz-estaduais-implantacao-20261102/pe-ato01/`. Original01/11 preservado.
  Uma submissão nesta rodada,não provaTTL,terceiros,CPF/IE,positiva/restrição ou volume.
- Classificador da sonda exigia título e campo dentro de`form`;tela sem título não era
  reconhecida apesar do preflight específico funcionar. Correção preparada por estrutura
  Angular/handlers medidos,sem ler valores/executar funções. **12diagnóstico+6ponte=18testes
  Node22 passaram**,com caso sem título/form e recusa de handlers genéricos/outra origem.
  Esses6ponte se sobrepõem ao conjunto21 anterior. Correção **ainda não implantada**:manter
  a conexão consentida atual,aplicar na próxima manutenção do atendente. Sem novo ato para testá-la.
- Runtime permanece na release91f087ce-a130d02215d2;gates novos fechados,chave/preço/cota/card,
  ausência de fallback pago e abertura conjunta mantidos. Sem restart de Chrome/perfil/container.

## 02/11/2026 — observação de sessões e dois alvos AP

- Dois CNPJs autorizados:63.112.970/0001-07 e44.230.464/0001-60 (Brasil Salomão).
  AP emitiu um negativo correto por alvo/R$0 cada; dois pedidos chegaram simultaneamente,
  execução serial medida,6754ms/6829ms no nó, sem sobreposição;6,86s/13,65s no Laravel.
  Identidade/escopo/hash conferidos; detalhes no ledger AP. Não é prova de volume sustentado.
- SP autenticado12:26:59→login13:22:29, sem emissão/500. Intervalo entre observações não é
  TTL nominal. Recuperação humana pendente. PE DOM reconhecido não prova sessão no servidor.
- Monitor passivo limitado7amostras/30min, sem emissão/navegação/renovação, iniciado13:32:22.
- Guarda por `(UF,pedido_id)` e bloqueio durávelPE preparados/testados; UUID novo não resolve
  duplicidade de negócio entre jobs. SondaPE com aplicação/verificação documentadas para manutenção.
- PE equivalência vendida pendente: GPF anunciado versus Portal medido; negativos de dívida
  ativa inválidos para licitação preservados. Busca local nos dois alvos sem original históricoPE;
  sem chamada paga de descoberta.
- PB visitanteDIA_060 medido no Chromium em2,846s, reCAPTCHA observado/zeroPOST; ainda
  sem desafio humano demonstrado/PDF/provider. Contrato e ledger no novo diretório do órgão.
- Provas privadas em`assets-privados/sefaz-estaduais-reuso-20261102/`. Gates fechados,
  chave/preço/cota/card/ausência de fallback e abertura conjunta preservados; AC/PR intactos.

## 02/11/2026 — manutenção13:42 e guardas verificados sem emissão

- Release50ae8e6a-dd400a8b6df1, snapshot/manifesto conferidos; somente atendente estadual
  reiniciado, Chromes/perfis preservados. Gates AP/SP/PE/PB e demais novos fechados.
- Reserva por pedido e guardasPE implantados; replay e conflito recusados na infraestrutura
  para documento sintético rejeitado localmente por SP, sem visitar origem ou gerar documento.
  Recriação do registro em outro processo conservou recusa. Não generalizar isso a dedup de
  negócio com UUIDs novos; nem a ensaio de volume/concorrência entre processos RPA.
- SondaPE corrigida implantada, mas pontePE aguarda Permitir: solicitação voltou sem
  conexão confirmada/causa preservada, sem retry. Timeout/recusa são hipóteses; não há prova
  de expiração gov.br.
  SP reconectou tecnicamente; login humano/terceiro ainda pendentes. Nenhuma nova emissão.
- 54 testes Node e29 PHP/200asserções passaram, incluindo seis tarefas na fila real local com
  uma falha e isolamento de dois alvosSP em abas/arquivos distintos. São testes sem origem.
- Provas privadas: pre/pos-manutencao.json, manifestos e monitor-passivo-parcial.jsonl em
  `assets-privados/sefaz-estaduais-reuso-20261102/`.

## 02/11/2026 — observação passiva concluída14:02:23

- Sete amostras entre13:32:22 e14:02:23,1800,656s, zero navegação/emissão/renovação.
  ConexãoSP presente em todas; PE alternou conectado/aguardando consentimento/aguardando humano.
- Não prova autenticação de servidor/TTL ou reuso emissor. Ensaio limitado encerrado, supervisor
  ativo; não existe novo canário funcional24/7 homologado nesta rodada. CustoR$0, gates intactos.
- Originais de amostras/resultado e manifesto final em
  `assets-privados/sefaz-estaduais-reuso-20261102/`. Aguardando IP celular para VNC restrito;
  nenhuma nova tentativa CDP ou QR iniciada em loop para prolongar sessão.

## 02/11/2026 — SP/PE com terceiros e PB com dois originais

- SP: login humano conferido14:33:43,dois alvos/POSTs únicos em14:35/14:37,2,58/2,60sLaravel,
  R$0;originais/base/escopo/datas/hash conferidos. Replay/conflito recusados sem novos atos.
 17:16 sondaGET voltou gov.br/1188ms,sem500. TTL nominal desconhecido;sem emissão keep-alive.
- PE: Permitir confirmou ponte14:11,sonda corrigida reconheceu formulário;SSO recuperou conta
  sem QR/senha novos. Terceiro2026.000021516297-65 e própria2026.000021516321-21,
 2,52/2,51s/R$0;mesma conexão,IDs/bytes separados. Tentativa própria intermediária noSPA
  parou no preflight/0,11s,semmarker/POST;entrada regular nova isolou contexto. Replay recusado.
  Escopo dívida ativa/inválida licitação e equivalência comercial pendente preservados.
- PB: CLI próprio5796bytes/9,636s e adapter terceiro10,544s,R$0,umclique/POST por alvo,
  reCAPTCHA nativo sem desafio humano nas amostras. OriginaisREGULAR/ressalvas próprias.
  Provider/parser/fonte/resolvers/RpaClient/rota preparados,gatecomentado/URL vazia;
  sem implantação/E2E Laravel. Sem restart de atendente/Chrome humano nesta entregaPB.
- Provas detalhadas nos ledgers dos órgãos e em`assets-privados/sefaz-estaduais-reuso-20261102/`.
  Não homologar concorrência sustentada/outros alvos/desfechos. Monitor30min encerrado;
  supervisor técnico ativo,sem monitor funcional24/7 novo. AC/PR/gates/comercial preservados.

## 02/11/2026 — verificação final sem nova emissão

- 198testesPHP/869asserções e60Node passaram (zero cancelados/falhas), incluindo fontes
  estaduais anteriores/cardmultiUF, parsers de terceirosSP/PE/PB, sem retry/fallback e rotaPB
  com reserva antes da fila. Corrida no teste de replay corrigida com barreira explícita;
  execução anterior com testes cancelados não foi tratada como aprovação.
- Detector PB verifica iframeATF aninhado sem ler tokens/framesGoogle; não homologa ausência
  de desafio futuro. Dry-run ArtisanPB mostrou fonte/params e não enviou pedido.
- Release ativa50ae8e6a-dd400a8b6df1 preservada; novas peçasPB/diagnósticoPE aguardam
  manutenção. URLPB vazia e gate fechado. Nenhum reboot/restartChrome/container nesta etapa.
- Manifesto final e verificações em`assets-privados/sefaz-estaduais-reuso-20261102/`.

## 02/11/2026 — PB isolada, recuperaçãoSP e API em manutenção

- [PB](../sefaz-pb/smokes.md):3019 exclusivo implantado sem reiniciar3018/Chromes;própria e
  terceiro em fila real/PDFs originais/R$0,replay/conflito/restart sem atos novos. API1068
  recusouUUID antes da origem;correçãoPB e1069 concluíram worker/arquivo/downloadHTTPS.
- [SP](../sefaz-sp/smokes.md):login semQR→callback500→reentradaSSO200 sem outro login;
  novo originalC283221B19508/2,974s/R$0,arquivo/identidade/hash conferidos. Frequência de
  autenticação humana observada registrada,sem inventarTTL/SLA ou correção do servidor.
- [PE](../sefaz-pe/smokes.md):equivalência revisada e ainda aberta;dívida ativa/inválida
  licitação preservadas,sem emissão ou descoberta paga. Excluída da API até resolver contrato.
- [API](../../plataforma/api/cnd-estadual.md):orçamento/execução/acompanhamento/download
  implementados em manutenção/admin;clientes404/sem token401,nenhum fallback pago. Não
  homologaCADDI/capacidade/ disponibilidade por extrapolação.3018 ainda precisa atualizar
  UUIDv5 AP/SP/PE e diagnósticoPE em manutenção preservando perfis. Gates fechados e abertura conjunta.

- Atualização19:31 —3018 recebeuUUIDv4/v5 e diagnósticoPE na release`ff588c6b-ec61fc992217`;
  mesmos Chromes/PIDs/inícios,SP reconectado,PE conectado apósPermitir humano e formulário
  reconhecido sem emissão. WorkerAPI ocioso recarregado,sem afetar outros workers ou RPAs.

## 02/11,20h25 — provas adicionais preservadas nos órgãos

MG1071/1073 eRS1070/1072 porHTTPS/filaapi/worker comercial/originais arquivados/download,
própria+BrasilSalomão,R$0 externo/cota usual;hashes/identidade/escopo nos ledgersMG/RS.
PEum atoGPF próprio20:18:57,original2026.000021519833-48,texto igual aoPortal exceto
controle/instante;mesma restrição licitação,sem equivalência geral ou troca deprovider.
SondaGPF aplicada19:52/release1fb8b2ce-e61d7201c3f9;Chromes/PIDs/inícios preservados.
Falha de socket anterior301s e conexão diagnóstica154s registradas,separadas deTTL/login.
Sem canário emissor/abertura de gate;sem volume sustentado/CADDI. Evidências privadas
em`assets-privados/sefaz-estaduais-pb-api-20261102/`;109PHP+1regressãoMG401/74Node aprovados.

## 02/11/2026,21h — CADDI em conta comum privada e custo

Quatro atos reais planejados/autorizados, própria63112970000107, um porMG/RS/AP/PB,R$0
externo,sem retentativa/solver/proxy/fallback pago. Conta semadmin em banco/KernelHTTP/fila
database exclusivos,providers reais;orçamento/débito fictícioR$0,30/UF,quatro originais
conferidos/download200,outra conta404. Controles/hashes nos quatro órgãos. Correções de
conferidor recuperaram sóGET nos mesmos protocolos,sem emissão adicional. Nenhuma conta,
financeiro ou gate persistido de produção alterado;porta pública continua somenteadmin.

45PHP/826asserções,2Node de carga ePint3arquivos aprovados. Carga localAP/PB porUF:
100intenções/200requestsRPA,90sucessos locais/10falhas injetadas,pico1,100duplicatas
simultâneas+100replays após recriar+100conflitos recusados;API20intenções em4ondas de5,
sexta429/sem débito,relógio virtual respeita60/min/token. Reserva em gravação falha fechada.
Não mede capacidade de origem/navegador/agregada. AP passa a expor validade calculada/escopo
por teste local,sem novo ato. RestriçãoMG/RS conclui cobrada semPDF;falha técnica das quatro
UFs estorna e não repete. AcordoCADDI deve definir cobrança de resposta restrita.

MonitorSP/PE20:32:56–21:02:57 encerrou7amostras com conexões presentes,zero intervenção
ou emissão;semTTL/autenticação no servidor/vigia funcional permanente. SP4logins no dia
observado,sem esforço ativo cronometrado ou promessa de autonomia. PE substituiCND vigente,
semCRF novo:GPF/Portal correspondem na negativa própria,18eventos históricos sem200 e
86PDFs estaduais locais semPE;não localizado original revendido para confronto. Licitação
sozinha não veta substituição equivalente.

SimulaçãoR$0,22 porPDF para500/1.000/5.000 efetivamente encaminhados:hipótesesinfraR$100
mensais,suporte1h aR$60/h e3s/tentativa aR$60/h;5%sem entrega produzR$0,3895/0,2211/0,0863
porPDF,antes de impostos/taxas/implantação. Não é tarifa alterada ou custo total medido.
Matriz e premissas em `../../plataforma/api/cnd-estadual.md`;provas privadas em
`assets-privados/sefaz-estaduais-caddi-20261102/`. Novos gates fechados,MG/RSweb preservados,
abertura comercial separada/conjunta pendente;AC/PR intactos.


## 02/11/2026,22h — cinco UFs na API e observação técnica recorrente

GO/BA/MT/MA concluíram orçamento → aceite → fila database/worker → origem real → arquivo →
download200 em conta comum, Kernel HTTP e banco exclusivos. Controles: GO77420642,
BA20265468274, MT0065626607, MA269601/26. Identidade, órgão, texto, visual e hashes dos
originais conferidos; outra conta404, replay202/mesmo protocolo, conflito422 e filas
finais vazias. MA devolveu emissão vigente de31/10 com novo rodapé; datas originais mantidas.
Não é admissão comercial, prova de terceiros novos, volume ou disponibilidade contínua.

MS: primeira preparação manual expirou após600s sem resposta OCR; o token privado também
venceu, portanto poll401 pertence ao piloto. Após autorização específica, uma nova intenção
com uma tarefa CapSolver reconhecida terminou retry/code0, sem PDF, com estorno integral
no banco privado e sem repetição. A etapa exata da falha não foi preservada: causa aberta.
Nenhuma tarefa ou submissão adicional para diagnosticar; obter trilha da etapa antes de
uma nova intenção. Provas detalhadas nos ledgers dos cinco órgãos.

Gasto externo observado: origens R$0. CapSolver enviou somente as imagens, uma tarefa MS
mais uma MA, após autorização explícita de destino/payload/custo. Ambas reconhecidas;
delta de saldo USD0 na precisão da consulta, custo individual não retornado. Não presumir
gratuidade nem converter para R$. O adaptador de arquivo do piloto reaproveitou o cliente
CapSolver existente; não alterou o solver padrão dos providers web ou sua configuração.

Acervo histórico pago comparado localmente: blocos tinham UFnull e a pesquisa inicial os
ocultava. PDFs GO990/1006, BA994/1002, MS853/930/941/949/954/1009/1026,
MT995/1008/1029 e MA1007 conferidos pelo conteúdo. Famílias negativas equivalentes com
as ressalvas de cada UF; positiva histórica não homologa positiva pelo executor próprio.
Nenhuma chamada paga de descoberta à revenda.

154 testes PHP/1329 asserções, 72 testes Node estaduais e Pint8arquivos aprovados. Testes
locais cobrem identidade/órgão/HTML, isolamento, replay, conflito, redelivery, estorno,
um único captcha API e MT sem reenviar POST interceptado. Os 12 testes da sonda SP e
3 da sonda passiva fazem parte dos72; não somar como amostras reais.

Timer técnico instalado a cada5min, release independente aab8278d74e19959, sem reiniciar
3018/3019 ou os Chromes. Heartbeat privado e trilha mensal, sem emissão/keep-alive/login.
Detecta silêncio superior a15min na coleta seguinte; não há alarme externo independente
se o próprio timer parar. Leitura de DOM/ponte não mede autenticação no servidor ou TTL.
SP: entrada regular22:27 chegou ao SSO sem500, sem confirmar o formulário final; correção
da espera DOM pronta para manutenção. PE: às22:50 erro de retorno/logout apesar da ponte
conectada, preservado para diagnóstico. Detalhes e condições de recuperação nos órgãos.

DF/RO/AM medidos em Chromium153 real no nó CJF, com TLS estrito, sem alvo ou emissão.
Contrato parcial e efeitos dos POSTs auxiliares bloqueados registrados nos diretórios
próprios; não inferir indisponibilidade ou necessidade de login por essas observações.
Provas privadas: `assets-privados/sefaz-estaduais-cinco-api-20261102/`.
Novos gates fechados, abertura conjunta e pendências anteriores preservadas. Nenhuma
alteração de preço, plano, cota ou proposta; apenas gastos reais desta rodada.


## 03/11/2026 — OCR nativo e retomada sem emissão

MS: novo ato autorizado pelo operador, própria63.112.970/0001-07, protocolo privado
9500000000001/conta comum/Kernel/fila/worker. Uma tarefaCapSolver reconhecida, uma validação
HTTP200/JSON e captcha recusado em621ms; zeroPOSTemissão/zeroPDF, estorno fictícioR$0,30,
tokens/jobs0 e sem repetição. Causa da recusa aberta; GETpúblico posterior confirmou campos.
OrigemR$0, custo individualOCR não retornado, sem consulta de saldo/recarga/cascata. Não
presumir gasto zero pela sentinela de custo do banco privado. Detalhe noledgerMS.
MA: seleção nativa suportada/testada somente local, nenhuma nova tarefa ou ato. Produção/web
mantêm padrão anterior; gate comercial continua independente da seleção do motor.
PE: formulário retomado00:10 sem outro login após humano23:55, sem alvo/Pesquisar/emissão;
DOM reconhecido02:42. Intervalo2h31m57s do formulário, sem inferir servidor/TTL. Monitor
passivo atualizado em release própriad85a837bec82352d, aviso de logout antigo preservado,
sem reiniciarponte/Chromes ou mudar gates. Não é canário emissor/disponibilidade funcional.
DF: GETbundleJavaScript200, menu públicoPOST200 permitido e demaisnãoGET bloqueados,
painel/radios expostos emChromium real; payload/relatórios estáticos não homologam retorno.
CPF/PJclique não comprovou mudança imediata; sem alvo/ato/solver. Detalhes noórgão.

Regressão final181PHP/1440asserções,73Node/Pint8arquivos. Primeira rodada falhou em cinco
asserções novas por coleçãoHTTPfiltrada com índices preservados; corrigido parafirst(),
sem retocar implementação para esconder falha. Nova proteçãoformHTTPMS também testada.
Provas/hashes privados em `assets-privados/sefaz-estaduais-continuacao-20261103/`.
Gates novos fechados/abertura conjunta, sem preços/planos/cotas/proposta. Pendências anteriores
mantidas porUF; testes locais e supervisor não substituem homologação funcional.


Encerramento técnico desta rodada: evidências exportadas/manifesto conferido, tokens/jobs MS
zerados. Os bancos temporários `oficialdata_test_sefaz_20261103_msreal` e
`oficialdata_test_sefaz_20261103_continuacao` foram preservados: revisão automática rejeitou
sua remoção irreversível sem autorização específica. Pedido separado pendente, sem afetar
implementação/homologação ou o banco de produção. Não repetir atos para concluir a limpeza.


## 03/11/2026,03h — provas reais MA/DF e investigação MS sem repetir

Autorização do operador renovada a todasUFs para os atos limitados desta rodada; cada alvo,
operação, custo e limite foram apresentados. Somente CNPJ próprio63.112.970/0001-07.
MA: uma tarefa CapSolver, um rádioA4J/preparação, uma açãoEmissãoA4J e POSTdownload.
Protocolo privado9600000000001 completo em conta comum/fila/worker, PDF4023bytes,
controle269601/26,emissão31/10/validade29/01/2027/rodapé03/11 03:00:12,
SHA256`227a8597b0948105d9e7def6bddcf4b191c5c053b765deecdb346b5c449d546d`.
Outra conta404/replay202 mesmo protocolo/conflito422 sem ato extra. OrigemR$0; custo
individual solver não retornado. Nenhum fallback, recarga ou mudança de padrão produção.

DF: atoRPA321200823012026/21,026s e nova intenção específicaAPI321200823022026/17,933s,
ambos um POST emissor/um relatório, sem solver pago e R$0 externo. SegundoPDF5283bytes,
SHA256`4da9935d32572fda765139fc0fdfdc6f09de326a3125cedd2fc559b26a37b6ad`,
emissão03/11/2026 03:09:36/validade01/02/2027. NegativaPJ/JuntoGDF inclui dívida ativa,
CNPJ não cadastrado/cobrança futura ressalvada; identidade/texto/visual conferidos.
Protocolo privado9700000000001/fila/worker/RPA3020/arquivo/download200, outro dono404,
replay/conflito semato. Fonte/provider/resolver/API implementados em manutenção, sem gate.
Serviço isoladoCJFreleaseb61ed1786bb4de45, sem restart deChromes/perfis/3018/3019.

MS: nenhuma nova tarefa/validação/emissão. Imagem/OCR preservados são de22:37 anterior,
validação não íntegra; recusa00:31 temtempos mas faltaimagem/OCR. Não misturar intenções.
Leitura visual antiga nãohomologada, não provar erroOCR ou expiração por esse confronto.
SondaGETform/imagem200 conservou2cookies em354ms sem exportar valores. Observador privado
opcional corrigiu captura para futuro teste, sem mudar solver/letras/caso. Causa pendente.
PE: somenteDOM, formulário reconhecido até03:12:42, sem emitir/renovar; não provaTTLservidor.

Regressão197PHP/1597asserções e78Node aprovados. LoteDF local12, dois alvos alternados,
fila serial/pico1/isolamento/replay/conflito; não é capacidade real de órgão/navegador nem
concorrência agregadaCJF. Primeira regressãoDF detectou colunas intercaladas no extrator;
correção conferida contra mesmooriginal, sem emitir para diagnosticar. DFsódois atos reais.
HistóricosDF3eventos200 eram recibos sintetizados com emissãofalse, sem original oficial;
mesmo portal/campos públicos confirmados, confronto documental histórico segue aberto.

Bancos privados MA/DF auditados com tokens0/jobs0; financeiro produção inalterado. Limpeza
permanece pendente por instrução do usuário. Gastos individuais reais e limites nos ledgers.
Evidências privadas `assets-privados/sefaz-estaduais-rodada0300-20261103/`; nenhum token/cookie
em logs de diagnóstico. Gates fechados, abertura conjunta, pendências anteriores preservadas.
Sem trabalho em preços, planos, cotas ou proposta nesta rodada.


## 03/11,03:47–03:58 — sequência MS→API→saúde→sessões→RO

- MS: um ato autorizado pareado. OCR/validação aceitos, sessão preservada, umaEmissaook;
  Imprimir302 semPDF com redirects bloqueados no piloto. Sem repetir; destino/recuperação
  pendentes, não falhaOCR. CapturaDOWNLOAD sanitizada/teste local acrescentados.
- GO/BA/MT: hashes/provasAPI com conta comum reconferidos sem nova emissão; lote local20
  porUF/teto5/pressão429 sem débito extra. Não extrapolar vazão da origem.
- DF/MA: timer5min atualizado, GET200 nas duas amostras e estadoDF3020 respondendo; última
  entrega privada datada separada de disponibilidade atual. ZeroOCR/emissão/login.
- SP: quatro abas atuais sem500, três formulários; fora da janela publicada. Nenhuma
  quinta autenticação confirmada, manutenção/recuperação continuam pendentes.
- PE: formulário observado por3h47m42 entre leituras, sem provarTTL/servidor; equivalência
  e negativaDA/inválida licitação explícitas. Nenhum ato para sustentar sessão.
- RO: próxima implementação escolhida; contrato público refinado, captchaPNG embutido,
  zeroPOST àorigem. Falta entrega/PDF e equivalência, sem provider/API inventados.

Matriz27UFs atualizada em [portais-uf](portais-uf.md#matriz-atual-das-27-ufs).
Gates novos fechados, abertura conjunta e semfallbackpago; nenhuma alteração comercial.
Gasto desta sequência: origemR$0, uma tarefaCapSolverMS de custo individual não informado,
sem recarga/cascata/novo solver. Bancos privados preservados, limpeza permanece pendente.
Provas/manifestos: `assets-privados/sefaz-estaduais-sequencia0347-20261103/`. Ledgers locaisMS/GO/BA/MT/DF/MA/SP/PE/RO no mesmo commit.


Validação final da sequência03:47: 89 testes PHP/1618 asserções (API63 + MS26),10 Node no
runtime22.23.2 e Pint3arquivos aprovados. Subconjunto API/MS também revalidado após a captura
DOWNLOAD.30arquivos privados selados pelo manifestoSHA256
`53d98841f9dd1c7cfecdd3716bc308f62455eccaf92eb6aeba2c7ce924457e15`.
Auditoria MS: jobs0/tokens0, estorno fictício0,30, nenhumPDF. PIDs/inícios dos dois Chromes
conferidos04:04:33 e idênticos; sem limpeza de cookies, restart ou alteração de gate.


## 03/11/2026,15h17–15h27 — retomada MS/RO e sessão SP

- MS: impossível recuperar o download da mesma tentativa sem o checkpoint que não foi salvo;
  processo encerrado/Location, CookieJar e chaves ausentes. Resultado indeterminado, zero
  nova rede/emissão. Custo individual da tarefaOCR anterior permanece desconhecido.
- RO: dois testes próprios controlados, cada um com um POST; primeiro60,375s e segundo11,283s
  entre imagem/envio. Ambos302/formulário tipo=erro, sem PDF ou mensagem. Segundo preserva
  pedido/headers/Location/cookies pareados; não diagnosticarOCR/TTL sem resposta específica.
  Captura com guardas preparada e seis testes locais aprovados, sem provider/API inventados.
- SP: entrada regular dentro da janela15:17 termina em login, sem500; autenticação humana
  especificamente solicitada pelo VNC temporário. Sem emissão; pedido de login não conta
  como autenticação confirmada. Perfis/PIDs/inícios preservados.
- PE: originais própriosGPF/Portal reconferidos, mesma negativaDA/restrição licitação;
  equivalência parcial preservada, semCRF ou novo ato. DOM atual sem formulárioPortal não
  confirma expiração; histórico/desfechos e recuperação continuam pendentes.
- GO/BA/MT eDF/MA: provas/limites anteriores preservados, sem repetir testes ou emissões.
  Timer técnico existente ativo/últimoResultsuccess, sem canário emissor ou prova24/7.

Matriz27UFs atualizada; pendênciasAC/PR/demais mantidas, RO aguarda diagnóstico do resultado
antes de terceiroPOST e AM permanece na sequência. Gates novos fechados, abertura conjunta
e sem fallback pago. Gasto externo desta rodadaR$0; MS anterior desconhecido. Provas privadas
em `assets-privados/sefaz-estaduais-retomada1517-20261103/`, sem binários/segredos emdocs/git.

Selagem:38arquivos, manifestoSHA256
`a5e94de9534176db0cfcfcddc8cf3897541085c94391db5addf541ff7d23ee99`, todos conferidos.
Cookies/headers RO ficam somente no arquivo privado0700/0600; scripts já consumiram as
reservas e não devem ser reexecutados para repetir atos. Os seis testes Node22 aprovados
validam proteção de transporte/captura local, sem substituir as provas funcionais pendentes.


## 03/11/2026,15h47–15h52 — SP recuperado sem emitir

Humano relatou login/captcha, sem2FA. Aba atualSSOestadual mostrouProblema(20) no acesso;
entrada regular única recuperouSIDEB/EmitirECND200/formulário/Sair em4,362s sem novo login.
Reuso200 em2,009s; guarda descartável bloqueou inicialização e foi corrigido antes de
qualificar prontidão. Leitura final2,599s confirmounegotiate/canalBlazor200, formulário
vazio/CSRF/sem aviso, sem handshakeWebSocket101 observado. Três entradas regulares limitadas,
zero emissão/download, R$0. Causa do erro20 e dispensa de2FA abertas; não atribuir à confiança
no navegador. Uma intervenção humana03/11, separada das quatro confirmadas02/11; semTTL ou
esforço ativo cronometrado. Perfis/PIDs/inícios preservados, VNC expirou automaticamente.
DemaisUFs/pendências e gates fechados preservados na matriz27; ausência de fallback pago e
abertura conjunta mantidas. Prova/limites completos no ledgerSP e diretório privado próprio.


## 03/11/2026 — preparação documental da retomada, sem nova operação

Atualizados spec e READMEs MS/RO/SP/PE nos arquivos existentes: objetivo, autorizações e
restrição atual de não emitir, matriz/pendências das 27 UFs, ordem RO por diagnóstico →
AM independente, plano MS de checkpoint, critérios de interrupção e preservação de perfis.
Nenhum POST, OCR/solver, login, navegação externa, manutenção ou limpeza nesta preparação.

Verificação offline dos SHA256SUMS: retomada1517 com 37 entradas, recuperação SP1547 com
11 e sequência0347 com 30; todas conferem. Contagens anteriores de 38/12 arquivos incluem
o manifesto. Evidência mais recente continua 03/11,15h52; não foi revalidada saúde/sessão.
Código das guardas RO, evento DOWNLOAD MS e gates comentados MS/SP/PE conferidos localmente,
sem executar os motores. Ledgers anteriores preservados, sem apresentar teste local como
homologação externa. Custo individual OCR MS anterior continua desconhecido.

[Retomada na spec](caminho-proprio.md#retomada-para-sessão-nova--03112026) e fichas dos órgãos
registram próxima ação/sucesso/interrupção. AC bloqueado/PR congelado e demais UFs intactos;
gates novos fechados/abertura conjunta, MG/RS web preservados, sem fallback pago ou mudança
comercial. Commits-base: 59ba0426, 3383b5c8, 497ec15e, c787f46c e 07a64de3.


## 03/11/2026,16h — retomada técnica RO/MS/SP/PE/AM

ROauditado offline: imagem/hash/texto/pedido/sessão pareados; erro302/corpo0 sem explicação ou
referênciaPDF, **sem terceiroPOST**. MScheckpoint cifrado/atômico com trava e recuperação
exclusivaGET testados entre instâncias; tentativa antiga permanece indeterminada. SPguarda
de sonda/erro20 testados, fora3018; leitura pela release atual indeterminada eDOMseparado
sem prova de servidor, sem restartPE ou novo login. PEequivalência parcialDA/licitação e
exclusãoAPI preservadas; AMscripts de máscara/CNDcompleta/callback medidos sem submeter.
Detalhes/limites nos ledgers[RO](../sefaz-ro/smokes.md),[MS](../sefaz-ms/smokes.md),
[SP](../sefaz-sp/smokes.md),[PE](../sefaz-pe/smokes.md),[AM](../sefaz-am/smokes.md).

97PHP/1675asserções na regressãoMS/API e checkpoint final adicional;34Node locais (14SP,6RO,
3monitor,4passivo,7servidor). Gasto externoR$0, zero emissão/OCR/login real. Gates resolvidos
MS/SP/PEfalse, mesmas chaves/cotas/abertura conjunta, sem fallback pago ou mudança comercial.
Matriz27UFs preservada, limpeza de bancos adiada e nenhum novo handoff. Provas privadas em
`assets-privados/sefaz-estaduais-retomada-tecnica-20261103/`.


## 03/11/2026,17h45 — consolidação da prova MS e sonda SP já executadas

- MS: nova intenção9900000000001/conta comum concluiuAPI→fila/worker→checkpoint antes doPOST→
  Imprimir302→recuperação sóGETImpressao200→original/arquivo/API/download200. Original
 210059/2026/CNPJ próprio/datas07/10→06/12; antiga9800000000001 continua indeterminada.
  Replay17h37 sem rede/novoOCR/POST, outra conta404/jobs0/tokens0. Custo individualOCR
  desconhecido; origemR$0. Código e evidência real que estavam fora do commit consolidados.
- SP: sonda corrigida implantada em unidadeisoladaoneshot, sem restart3018/PE; leituras
 16:47/17:37 confirmam login necessário, VNC restrito reaberto para humano até18h07.
  Solicitação não é login concluído; nenhuma emissão para sustentar sessão/medirTTL.
- RO: pedido/sessão/imagem/headers públicos da segunda captura conferem, retornoerro genérico
  sem mensagem/PDF; Sec-Fetch não preservado não prova ausência na rede. Sem hipótese
  discriminante não houve terceiroPOST. Mantida descoberta sem impedir MS/SP.
- PE: ponte/perfis preservados, negativaDA/equivalência parcial e ausênciaPDFhistórico
  explícitas, semCRF. Apenas leitura passiva17:43; nada de Pesquisar/emissão.

Matriz27 atualizada sem remover pendênciasAC/PR/AM/demaisUFs. GO/BA/MT eDF/MA sem nova emissão.
99testesPHP de regressão passaram; dois novos casos de falha da recuperação passaram no
subconjunto3/52asserções;17NodeSP ePint4arquivos passaram. SeisRO locais anteriores preservados.
Não confundir101casosPHP distintos validados com101emissões, capacidade ou SLA. Gates/API
novos continuam fechados, abertura conjunta/sem fallback pago e limpeza adiada preservados.
Provas cifradas/originais/logs em `assets-privados/sefaz-estaduais-consolidacao1745-20261103/`.

Selagem complementar:40arquivos, manifestoSHA256
`a9221ab8540cfaa54997f8c59d995f579c396947b63a557178c986664557bb10`, todos conferidos;
diretórios0700/arquivos0600. Não reexecutar o piloto emissor consumido. A prova MS foi
reutilizada após inspeção do estado atual, sem um novoPOST desnecessário nesta conferência.


## 03/11/2026,19h30 — lacuna de preservação SP corrigida

Login humano informado, retornoIDPSP “Cookie not found”; uma entrada regular recuperou
SIDEB200 sem outra autenticação/ato. Playbook conferido: manter a aplicação, medir renovação
e teto, sem confundir o tempo do gov.br com o doSIDEB. Existia apenas monitor passivo e
sonda sob demanda, nenhum mantenedor periódicoSP.

MantenedorGET autenticado implantado19h25/timer5min experimental, sem emissão/download/
login automático, pausando quando exigehumano ou diagnóstico. Mesmo perfil, aba própria
em segundo plano, guardas de identidade/ociosidade/reserva e emissão; runtime3018/PE intacto.
Monitor existente integrado19h27 com estado datado/expiração do sinal. PrimeirosGETs200;
renovação efetiva/TTL/teto fixo/capacidade ainda em medição, sem prometer24/7.
17testesNode locais aprovados. RO/MS/PE/demaisUFs e seus limites preservados; nenhuma nova
emissão, gasto externo, mudança comercial, fallback pago ou abertura individual. Provas no
ledgerSP e `assets-privados/sefaz-sp-manter-20261103/`.

## 03/11/2026,19h52 — SP observado, MS reuso e AM negativa HTML

SP: oitoGETs autenticados/25min54s entre19:25:50.596 e19:51:45.206; mesma rota/formulário/Sair
e ausênciaerro/login explícitos na releaseisolada atual. Timer continua ativo, sem emissão/
login/humano no intervalo. PilotoChromium sólocal recusou login200/DOManterior. Sem expiração
observada; não éTTL/renovação/capacidade comprovada. PerfisSP/PE e3018 preservados.

MS: auditoria19h41 da intenção9900000000001 com rede bloqueada confirmou recuperação/replay,
status/download200 e original119843bytes idêntico, outra conta404/jobs0/tokens0/ledger intocado.
Nenhum novo ato/OCR, intenção antigaindeterminada e custo individualOCR desconhecido.

AM: alvoOficialData/CNPJ63.112.970/0001-07, um desafio nativo/umPOST19h44, negativa59141963
HTML oficial/identidade/datas/SEFAZ+DA/PGE. Impresso localmente emPDF derivado sem rede;
não chamar de PDF original. Capturas prévias e resultado incorreto do coletorPDF preservados,
correção documentada no órgão. Semlogin/desafio humano/solver pago; gasto externo realR$0.
Provider/API/equivalência/fila/capacidade ainda pendentes, sem confundir ato comhomologação.

RO: capturaNetworkExtraInfo integrada/testada e pilotoChromium sóloopback, nenhum terceiro
POSTSEFAZ. Dois erros antigos seguem semcausa/referênciaPDF.36casosNode distintos aprovados;
seteAM revalidados após bloquear callback tardio emfalha. Provas privadas:
`assets-privados/sefaz-estaduais-observacao1955-20261103/`. Gates novos fechados e abertura
conjunta; nenhuma chamada pagaInfoSimples, preços/planos/cotas alterados ou limpeza de bancos.

Fechamento19h57: SPnove leituras autenticadas até19:56:46.467/30min55,871s desde primeira,
sem expiração/recusa/emissão/intervenção no intervalo; timer permanece ativo. Pacote privado
com72artefatos mais manifesto, diretórios0700/arquivos0600, SHA256do manifesto
`6d0e737dd2f1bca524b6b72db8254377d216e7ec549d063712984e45c7249efe`, conferido.
Horário19h50 do registro de gates é referência à rodada, sem precisão de segundos;
os intervalosSP utilizam timestamps originais do coletor. Nenhum pacote anterior regravado.

## 03/11/2026,21h55 — AM ponta a ponta, MS atribuído, SP pausa e CE contrato

[AM](../sefaz-am/smokes.md): um ato de terceiro autorizado emAPIprivada/fila/worker/RPA3021,
negativa59142062/HTMLoriginal eimpressãoPDFderivada. Falha deparser615 diagnosticada/corrigida;
recuperação21h44 da mesma intenção/protocolo9900000000002 concluiuarquivo/status/downloads200,
outra conta404/replay/jobs0/tokensrevogados/ledgerintocado, semnovoPOST. Equivalência negativa
comPDFhistóricoInfoSimples comprovada, semchamada paga. ServiçoAM teve conflito comNodeórfão
na atualização, corrigido porparada segura; reinício real21h55 preservouarquivos eisolamento.
Processoativo, origem alcançada noato e entrega funcional são evidências separadas.

[MS](../sefaz-ms/smokes.md): atribuição conferida das provas. Nova intenção9900000000001
validou recuperação realGET naorigem16h41 eAPI/download; replays17h37/19h41 somente locais.
Negativa vigente210059/2026, datada07out/validade06dez, não criada em03/11. Só antiga9800000000001
permanece indeterminada; custoOCR individual desconhecido. Nenhum novo ato nesta atribuição.

[SP](../sefaz-sp/smokes.md):13sucessos autenticados19h25→20h17, login20h22 apesar dacadência.
Cookies/processos preservados, causa não determinada. Pausa semrede; telemetria implantada
empausa e arquitetura isolada/trava emissora preparadas. Autonomia24/7 não atendida, sem novo
login apenas para restabelecer. Nenhuma certidão emitida para sustentação. PEpreservado.

[CE](../sefaz-ce/smokes.md): Chromium200/contratoJS/formulário, zeroato/solver; próxima medição
controlada exige reserva antes dePesquisar. ROsegue semcausa discriminante/terceiroPOST.
74PHP/1622asserções e79Node locais aprovados; loteAM20serial nãoé20emissões nemthroughput.
Gasto externo adicionalR$0. Gates novos/APIpública continuam fechados, abertura conjunta e
bancos temporários preservados. Pacoteprivado:
`assets-privados/sefaz-estaduais-am-api-sp-diagnostico-20261103/`.

Selagem complementar:88artefatos maisSHA256SUMS, todos conferidos, diretórios0700/arquivos0600;
SHA256do manifesto`c0b9ff52e5dcd955f0b83deb3fc9be815105e02f3dba9d210f908c4f7ae6dc0a`.
PerfisSP2193895/80983903 ePE1943430/73636973 iguais nafotografia final; AMactive/NRestarts0,
3018/DF preservados. Campo dehelper`timer_ativo_apos_atualizacao=false` tinha rótulo inadequado:
refletia autenticação pausada; systemd/nota do pacote confirmam timerSP ativo e semrelogin.

## 03/11/2026,22h40 — CE original/reusoAPI eSP porcamada

[CE](../sefaz-ce/smokes.md): um POST22h19/um GET22h21, negativa CADINE 202626503910/HTML original,
PDF offline derivado; CNPJ/datas/escopo/equivalência histórica vinculada conferidos. Falhas de
preparo/máscara e importação local preservadas. Provider/APIconta comum 9900000000003,
RPA 3023/arquivo/status e dois downloads200, outra conta404/replay/conflito/fila0/tokens0,
recuperação e reinício22h38 sem novoato. Documento antecede protocolo API: **reuso deartefato
real**, não emissão nova pelojob. LoteHTTP local de 20/pico 1 serial não prova capacidade externa.
EmissãoRPAfalse, URL global vazia/gate fechado; supervisor não homologa disponibilidade.

[SP](../sefaz-sp/smokes.md): metadados das quatro camadas inspecionados sem rede; telemetria
antes/depois implantada empausa22h32,28ciclossem rede22h39/mesmosprocessosSP/PE. A perda
20h17→20h22 segue semcausa/TTL/recuperação24/7; nenhum novoVNC/login/emissão.
AM/MS mantidos concluídos no escopo medido (HTML original/PDF derivadoAM; vigente de 07/10MS,
só antiga indeterminada), sem novos atos. ROsemterceiroPOST; próxima descobertaAL.

79PHP/1683asserções e62Node finais aprovados. Gasto externo realadicionalR$ 0. Gates novos
fechados/abertura conjunta/sem fallback pago, bancos temporários pendentes de limpeza.
Provas:`assets-privados/sefaz-ce-api-sp-camadas-20261103/`. Nenhuma mudança comercial.

Selagem22h44: 110 artefatos privados mais `SHA256SUMS`, diretórios0700/arquivos0600.
SHA256 do manifesto: `f5f747a9065a4e97b385f58947734bd2d696cf0ce3209cdf776726a712458279`.
Nenhuma credencial temporária API ou chave RPA no pacote; sessões somente cifradas.

## 03/11,22h55 — CE também emitiu pelo fluxo completo da API

[LedgerCE](../sefaz-ce/smokes.md): nova negativa202626504607/protocolo9900000000004/conta comum,
provider→fila→RPA→SEFAZ→arquivo privado→status/PDF/HTML200 na primeira execução. Reserva
anterior ao desafio/POST, umPOST/umGET, identidade/escopo/datas/hashes/isolamento/replay e
recuperação local pelo3023 conferidos. É emissão nova da intenção; protocolo anterior
9900000000003 permanece reuso de artefato pré-existente. Não somar as provas como capacidade.
Atendente temporário3024 encerrou, permanenteemissãofalse/URLglobal vazia/gates fechados.

Pacote novo44artefatos0700/0600+SHA256SUMS:
`assets-privados/sefaz-ce-api-real-20261103/`, manifesto
`61db7fe38626655e8850dd4ba15c7e4fb7ad649c69084742ec9662f83228ebbd`. Gasto externo realadicionalR$0.
CEainda requer terceiro/desfechos/escala/monitor funcional; SP24/7/causa/recuperação eROhipótese
mantidos, AM/MS escopo concluído. Próxima descobertaAL; sem mudanças comerciais.

## 03/11,23h50 — CE terceiro/monitor, AL original automático e SP experimento

[CE](../sefaz-ce/smokes.md): terceiro202626504739/protocolo9900000000005, umaemissãoAPI,
arquivos/datas/identidade/404outra conta/replay/conflito/recuperação local conferidos. Monitor
5min integrado eativo, trêsníveis maisúltimaentrega, sememissões; R$0 externo.
[AL](../sefaz-al/smokes.md): primeira emissãooriginal56AC-A0C2-B761-49C4, uma validação ePOST200,
classificaçãoautomática emduas CoordinatesTask autorizadas, **US$0,012real** (nãoR$0).
Contrato/retorno cifrado/PDF/identidade/escopo/datas/equivalência negativa históricos medidos.
API9900000000006 entrega porreuso/recuperação doPDFpreexistente, após correções documentadas;
novapedidoAPI orquestrando emissor+solver ainda não validado. Sem nova tarefa paga na recuperação.
[SP](../sefaz-sp/smokes.md): captura ampliada aplicada empausa, umexperimento marcado04/11
06h05BRT comguardas/sememissão/login; não foi executado nohorário noturno. Causa/TTL/24/7
abertos. AM/MS/PE preservados, ROsemterceiroPOST. Gatesfechados/abertura conjunta/semfallback.

Selagem da frente23h55: 227 artefatos mais`SHA256SUMS`, diretórios0700/arquivos0600.
Pacote `assets-privados/sefaz-ce-al-sp-20261103/`, SHA256 do manifesto
`472e0cd21d1e7b71649183dcb00a86b7a79452bb9c89e4cc1b999a2164da2678`. Nenhuma chave de solver/RPA ou credencial temporáriaAPI incluída.
80PHP/1688asserções passaram na base anterior; a execução compartilhada posterior sofreu
perda da tabelausers no meio da suíte (32falhas,49passaram) e não vale como aprovação final.
Repetição relevante em banco exclusivo:6testes/48asserções aprovados;37Node relevantes aprovados.
Limpeza de bancos temporários continua pendente, nenhum banco existente apagado.


## Continuidade04/11,01h BRT — AL integrado; SC original e API por recuperação

[AL](../sefaz-al/README.md): job único, checkpoint cifrado, exclusão e recuperação implementados;
prova real nova não entregouPDF:4tarefas autorizadas/US$0,024,0validações/0emissões. Imagens
revelaram classificação contrária ao enunciado; correções testadas sem repetir às cegas. Original
03/11 recuperado no novo3027 sem origem, com proveniência mantida. Monitor/escala ainda pendentes.

[SC](../sefaz-sc/README.md): descoberta → captcha assistido local →1POST → original porGET pareado,
controle260140514066776/CNPJ/nome/escopo/datas conferidos. API comum privada por **reuso posterior**
até download, outra conta404/replay/conflito conferidos. Custo externoR$0; não é emissão autônoma
pelojob. Equivalência negativaPJ semICMS confirmada em2PDFs históricos; demais desfechos pendentes.
ES continua com timeout de acesso medido, sem classificar inviabilidade permanente.

[SP](../sefaz-sp/README.md):06h05 ainda futuro na conferência01h02, timerativo/semresultado,
sem falha de disparo ou reagendamento. Causa/TTL/renovação e24/7 continuam abertos; nenhum login
solicitado, perfisSP/PE intactos. CE mantém monitor de processo/origem/arquivos própria+terceiro,
sem nova emissão. AM/MS no escopo comprovado e RO sem hipótese para terceiroPOST preservados.

Regressão final41Node/10PHP/86verificações, bancos exclusivos sem limpeza das provas. Todos os
gates novos/URLs globaisAL/SC/CE fechados; chave comercial, abertura conjunta e ausência de
fallback pago preservadas. Sem mudanças comerciais. Próximo avanço: confiabilidade do desafioAL
e emissor nativoSC no job, conservando as demais pendências da matriz27UFs.

Provas seladas04/11: `/var/www/html/assets-privados/sefaz-al-sc-sp-20261104` — 198artefatos+SHA256SUMS, SHA256 do manifesto`80f301ab0be1e13b0432ed7a72f4d8bf0cd6251ee4f41c1a490b1acf6c58f923`. Anexo de gates/configuração real`assets-privados/sefaz-al-sc-sp-20261104-gates.json`, SHA256`d22fb442e567ccd94e23239e3e0a36f1792ea7b3d235cb963e1247d2a3ca7456`. Pacotes anteriores preservados; sem credenciais temporárias ou chave solver nos anexos.


04/11,01h57 — [SC](../sefaz-sc/smokes.md): nova260140514072741 pelo job/API/fila/RPA/arquivo/
download, um Buscar+uma Solicitar nova+umGET; captcha assistido local/R$0, autonomia pendente.
Recuperação local sem rede do novo original conferida. [AL](../sefaz-al/smokes.md): comparação
pareada revelou HTTP200/success:false no callback03/11 e erros de classificação04/11;
zero gasto adicional. [RR](../sefaz-rr/smokes.md): GET/script/formulário medidos, semPOST.
SP06h05 ainda futuro01h57; CE monitorado/sem nova emissão, gates fechados/abertura conjunta.


04/11,06h05 BRT — [experimentoSP](../sefaz-sp/smokes.md) executou uma entrada regular
reservada: cookies adequados enviados, SIDEB302/SSO/IDP até gov.br/login200; zero bloqueios,
sem recuperação silenciosa/login/emissão/reagendamento. TTL/causa original ainda abertos.
Análise17h40BRT; requisito24/7 permanece não atendido. Gasto externo novoR$0.


Provas privadas seladas: `/var/www/html/assets-privados/sefaz-sc-job-al-rr-20261104` — 133 artefatos+SHA256SUMS,
SHA256 do manifesto `7e18139a46cb6f440d24923c579bd7067df96a995e0fd680bc1c8fd6e662eac7`. Inclui original/atos/capturas cifradasSC,
API isolada, comparaçãoAL, descobertaRR e resultadoSP06h05. Pacotes anteriores preservados;
sem chave de solver, token interno ou credenciais temporáriasAPI em claro.


Anexo final de verificação: `/var/www/html/assets-privados/sefaz-sc-job-al-rr-20261104-verificacao-final` —6artefatos+SHA256SUMS,
manifestoSHA256`a0c3a29a68dbaf37a8499dd9e0b8b99c3d8ce52a1a06a7b1b7344775480f863c`. Guarda a regressãoNode35, código adicional
conferido, gates efetivos fechados e leitura final de processo/perfilSP/PE e monitorCE.
Não altera o pacote selado original nem representa nova emissão.


04/11/2026,20h14 — RR0170E6 original eAPI por recuperação/arquivo/download/protocolo9 emconta
comum/banco isolado comprovados, com família negativa histórica, replay/isolamento e sem
segundaemissão. SC: automática local/paga integrada e protocolo dinâmico corrigido; tarefas
84328210139/84328249753,US$0,006 cada/US$0,012total, sem token ou emissão; limite2/2encerrado.
AL: success:true obrigatório e pareamento deimagem antes do clique, semnova tarefa. SP: reentrada
06h05 falhou e mecanismos públicos de refresh do broker/upstream não concedem autonomiaSIDEB,
semnovo login. CE monitorpassivo20h10 GET200/1122ms e doisarquivos conferidos, semato novo;
SP/PEmesmosPIDs/perfis20h14. AM/MS/RO/PE e outraspendências mantidas nos escopos anteriores.
93Node e91PHP/1792asserções, Pint10arquivos. Gates/API fechados, abertura conjunta, sem fallback
pago ou alteração comercial. Pacote208artefatos`assets-privados/sefaz-rr-sc-al-sp-20261104-1750`
e anexo65artefatos`assets-privados/sefaz-rr-sc-al-sp-20261104-1750-anexo-grid`; manifestos nos
ledgers dosórgãos. Não confundir recuperação/entrega com emissão autônoma ou vazão sustentada.

04/11,21h20 — [RR](../sefaz-rr/smokes.md): novo015134 emitido porOCR local no job17; timeoutCDP
após retorno200, recuperado somenteGET pendente→provider→arquivo/API/download, hash/identidade/
escopo/datas/isolamento/replay conferidos. Protocolo9 permanece reuso0170E6. Nove jobs10–18,
umPOST emissor, demais falhas preservadas; job direto corrigido ainda sem prova real. R$0 externo,
zero tarefa pagaRR, experimento nominal preparado/aguardando autorização. SC/AL sem novos gastos;
SP sem login/reagenda, CE passivo21h16/200/arquivos própria+terceiro íntegros. Perfis/gates preservados.

PacoteRR desta rodada: `assets-privados/sefaz-rr-job-20261104-2117`,538artefatos,
manifestoSHA256`8405126ede45da75564aa2a9c15ed8b06f9e75b9b9d4214d9f751c13cc714adf`.
103Node e cincoPHP/43asserções aprovados; evidências anteriores intactas. Recuperação real
RR015134 permanece separada de replay local e de conclusão direta do job ainda pendente.

04/11,21h48 — [RR](../sefaz-rr/smokes.md): protocolo19/conta comum, jobcorrigido integral sem
intervenção manual→origem→novo00131E/PDForiginal7033bytes→arquivo privado→downloadAPI200.
Uma tarefa2Captcha84328936448/US$0,0055, uma confirmação/umPOST emissor/umGET. Preflight/checkpoint,
identidade/escopo/datas/hash/isolamento/replay/fila e recuperação local conferidos. Limite1/1
consumido, nenhuma compra adicional. Gates fechados; capacidade/terceiro/monitor ainda pendentes.

04/11,21h50–21h56 — [SE](../sefaz-se/smokes.md): quatro navegaçõesChromium públicas, iframe antigo
404 e rota isoladaSSO400 distinguidos da entrada oficialServiçosOnline→login200. Zero alvo/POST/
emissão/solver/custo; provider aguarda autenticação/contrato suficiente. RJ conserva a recusa,
SP/PE perfis preservados, CE passivo ativo. Pacote `assets-privados/sefaz-rr-pago-se-20261104-1`,
138artefatos/manifestoSHA256`005045185544cb5a73c70738c2a963f3ec74b0e2c74fedaa5c1287f8d8455c79`.

## 05/11 — SP dedicado e autenticação SE, nenhuma nova emissão

[SP](../sefaz-sp/smokes.md): novo perfil/processo exclusivo, queda/reconexão/exclusão reais sem
sessão autenticada; telemetria e diagnóstico único05/11,06h05 preparados, semlogin/emissão.
28registros antigos não contêm prazosSAML. Sóe-CNPJ disponível, autonomiaSIDEB ainda pendente.
[SE](../sefaz-se/smokes.md): A1PJ próprio/broker/callback/refresh/contexto medidos realmente;
iframeEmissão200, coletaDOMTargetcrashed. SemPOST emissor/documento/provider/API homologados.
[RR](../sefaz-rr/smokes.md): nenhuma nova tarefa/ato; guardas de provisionamento testadas, piloto
não configurado. Basecard/resolver em workingtree fora doHEAD preservada separadamente.
SC limite propagado/AL resposta pareada: testes locais, zero gasto/ato novo.127Node e38PHP/
235asserções, visualRRclaro/escurodesktop/celular. CE monitor ativo, sem emissão para sustentar sessão.

Pacote `assets-privados/sefaz-sp-dedicado-se-certificado-20261105`,376artefatos,
manifestoSHA256 `cf791a64d77f6f36f6bf38bfd70bde07c4220b03b457a608326eac855f22d8f1`.
Gasto externo incrementalR$0; novos gates públicos fechados/abertura conjunta, perfisSP/PE e
pendências27UFs preservados, sem fallback pago ou mudanças comerciais.

## 05/11,02h44 — SE719570 original/API20; SP06h05 ainda futuro

[SE](../sefaz-se/smokes.md): umaemissão201 real, PDF original211289bytes/hash/identidade/escopo/
datas conferidos. Recuperação real porGET (primeiro500 parâmetroindevido, corrigido200)→worker/
provider/arquivo privado/downloadAPI20 porcontacomum/isolamento/replay, semreemissão. Emissão
controladaforadoworker, nãojobintegral autônomo. CustonovoR$0/zero solver; outrasfamílias e
capacidade/equivalência histórica pendentes.

[SP](../sefaz-sp/smokes.md): às02h44 serviço06h05nãoiniciado, timeractive/mesmaocorrência. RPA
separado/restart comcookiesintético eA1readonly, semnovalogin/emissão ouTTL. Cliente mTLS
preparado/testado, nãoexecutado; FAQoficial confirma modalidadee-CNPJ. NenhumVNC solicitado.
86Node/12PHP/46asserções finais; perfisSP/PE eCEpassivo conferidos.

Provas: `assets-privados/sefaz-se-api-sp-isolado-20261105`,610artefatos, manifestoSHA256
`af65be827bc44f8fe7326d56649f21534bb7edef94219ad602bffea14d26fb7c`.
Verificação final: `assets-privados/sefaz-se-api-sp-isolado-20261105-verificacao`,31artefatos, manifestoSHA256
`b8a28675afe08eb2eff10d219d0e9b81c4bcd519c6bcbf79911f5894ad14c9e3`.
Gatesnovosfechados/aberturaconjunta, pendências27UFs eausênciadefallbackpago preservados.

## 05/11,15h49 — SP06h05 executou; SE autenticador integrado real, zero nova emissão

[SP](../sefaz-sp/smokes.md): journal/chain06h05 conferidos, perfilnovo→login200 com
wfresh0/max_age3600/promptvazio; nãoTTL/causa. ExperimentoA1 abriu hCaptcha nogov.br e parou
antes domTLS; widgetrecusado/zeroimagem,0POSTcertificado/solver/emissão, VNC encerrado.
[SE](../sefaz-se/smokes.md): autenticadorcomponível aojob/A1 emChrome novo→contexto204/refreshPOST200→
formulário próprio pronto,29,457s/semhumano. Corrigidos RUMopcional/esperaDOM/OPTIONS/204;
init aplicado somenteSE após207zumbis/limitePIDs. Zerozumbis/novasrecusas/OOM apósmanutenção,
original719570 íntegro/replaylocal semrede; novaemissão integral dojob permanecependente.

40Node locais, sete execuçõesSE instrumentadas/quatroGETsmTLS/doisPOSTscontexto, nenhuma
emissão nova ou solver. Custo externo incrementalR$0. Pacote privado188artefatos:
`assets-privados/sefaz-sp-entrada-se-autenticacao-20261105-1515`, manifestoSHA256
`e8a19bf7c3802b88a758fd1662108af1912bdcc0cc2f0dbe128f14bde9fe2390`.
Matriz27UFs/perfis humanosSP/PE/CEpassivo preservados; gates fechados/abertura conjunta,
semfallbackpago e sem trabalho comercial.

Anexo final11artefatos `assets-privados/sefaz-sp-entrada-se-autenticacao-20261105-1515-verificacao`,
manifestoSHA256`73314a0c65dae00f9c018a7e593a1c06e3fdcf5f600c7128be0e6bcccf170b7b`;
replaySE local pósrestart, códigos e gates/perfis conferidos; pacote188anterior íntegro.


## 05/11,17h58 — SP captcha aprovado/recusa gov.br; SE report401 e recuperação limitada

[SP](../sefaz-sp/smokes.md): confirmação humana capturada passivamente, hCaptcha200/pass:true
→POSTgov.br400 comtokenpareado/CPF/CSRF presentes; DOMERL0000900. Causa interna desconhecida,
sem repetir solver. Monitor1747 corrigido/CDP limitado/timeout dentro docontainer, registra
recusa/admissãofalse sem iniciar navegação; VNC encerrado,0POSTA1SP/emissão/solver.
[SE](../sefaz-se/smokes.md): umGET do719570 comcredencial anunciada vencida→401. RecuperaçãoA1
opcional implementada; prova autenticou mas não disparou POSTcontexto, zeroGETadicional/PDF/
emissão. Job721856/API21 anterior preservado; não confundir teste local com recuperação real.

96Node/23arquivos passaram. Pacote54artefatos
`assets-privados/sefaz-sp-erl-se-report-20261105-1750`, manifestoSHA256
`822b0f1d37072d2172d5d942e1bf821ef2cbd5e7a32ce4a0db37c82698218a1b`.
Gasto externo incrementalR$0, gates públicos fechados/abertura conjunta, perfisSP/PE/demaisUFs
preservados, semfallbackpago e sem alterações comerciais.


## 2026-11-05,18h50 — recuperação SE e auditoria SP

05/11,18h50 — SE concluiu recuperação real após401 por A1/contexto204/refresh200/GETreport
719570→API22/arquivo privado/download; zero emissão nova/humano/solver. Bytes do report
regenerados com apenas rodapé/data de impressão diferentes; certidão/identidade/datas fiscais
preservadas. SP auditou contexto/pareamento: falha antes do certificado;400 é final da cadeia,
não comprovadamente direto do POST. Captura futura preparada, rascunho de suporte não enviado.
100Node/23arquivos passaram; custo externoR$0. Gates fechados/abertura conjunta, sem fallback;
perfis SP/PE e demais UFs preservados. [SP](../sefaz-sp/README.md), [SE](../sefaz-se/README.md).

Provas: `assets-privados/sefaz-sp-auditoria-se-recuperacao-20261105-1840`, 78 artefatos, manifesto SHA256
`6c565289a9036dcc205e97211d37018da9676f4db65939d0f84829e2b7c592c1`.
100 testes Node em 23 arquivos passaram; regressões locais não medem capacidade da origem.
Zero emissão nova, solver ou gasto externo nesta rodada. Gates públicos fechados, abertura
conjunta, perfis SP/PE e pendências das demais UFs preservados; sem fallback pago.

SE: API22/719570 existente; arquivo/download200/isolamento404/replay/ledger conferidos,
zeroPOSTemissor. Recuperação origem não é replay local posterior. SP: correção da atribuição
HTTP400 final sem redirects capturados; sem novo captcha/login, suporte não enviado.
Ledgers e limites completos nos diretórios dos órgãos; não amplia disponibilidade comercial.


## 2026-11-05,19h15 — recuperação após reinício e observação noturna

**05/11,19h15:** [SE](../sefaz-se/README.md) confirmou offline a emissão nova721856/API21
anterior e recuperou719570 porA1 após reinício completo às19h08, sem humano; PFX local corrigido,
reentradaSSO falha preservada. Observação noturna única06/11,06h10 preparada/ativa, ainda futura,
sem tráfego de manutenção nem emissão. [SP](../sefaz-sp/README.md): erro já existia17h40; primeira
resposta falha capturada é400final17h48, sem redirects intermediários. Hipótese discriminante e
diagnóstico/canal oficial apresentados, sem novo captcha/login/envio.31Node,0novaemissão/solver/
gasto; gates públicos fechados, abertura conjunta/perfis/pendências restantes preservados.

SE: três observações preservadas,4GETreport/2HTTPmTLS reais/0POSTemissor; sucesso final com
PDF719570 conferido, não nova emissão.1910 falhou suportePFX local,1915 reentradaSSO não
explicada,1920 sucesso; não inferir taxa/capacidade dessas amostras. API21/721856201 relida
offline. SP: cadeia auditada sem rede e suporte preparado não enviado.

Evidências: `assets-privados/sefaz-se-reinicio-sp-cadeia-20261105-1920`,126artefatos, manifestoSHA256
`60614f53b86cc41f89358ff79539209c1af038908853749870eb7af54a998ef9`.
31testesNode/8arquivos na release final passaram. Zero emissão nova/solver/gasto externo.
Gates públicos fechados/abertura conjunta, semfallbackpago; perfis SP/PE e demais pendências preservados.


## 2026-11-05,20h35 — recuperação normal SE, entrada SP e alcance RN

**05/11,20h35:** [SE](../sefaz-se/README.md) discriminou reentrada(GETdocument idêntico durante
mTLS) e favicon indevidamente fatal; correções seguidas de **API25 normal**401→A1→contexto204→
report200→arquivo privado/download/isolamento, sem nova emissão. API23/24 falhas preservadas.
Noite06/11,06h10 ainda futura, mesma credencial19h08/limites, release corrigida; conta usada até20h31.
[SP](../sefaz-sp/README.md) capturou entradaSIDEB→SSO→gov.br/login200 em contexto novo, semERL,
cliques/captcha/certificado. Hipótese de contexto recusado segue parcial; suporte para revisão/não
enviado. RN:Chromium semresultado no limite65s; DNSresolvido/TCP443timeout8s direto, semcontrato
emissor medido.38Node,0novaemissão/solver/proxy/gasto; gates/perfis/abertura conjunta preservados.

SE:4GETreport(3×401+1×200),3mTLS302,0POSTemissor nesta rodada; API23 falha/contexto204 posterior
antes da correção, API24 falha/favicon, API25 entrega conferida. Contagens não são capacidade/taxaOCR.
SP: uma navegação oficial, redirects cifrados, login200/contexto novo,0ERL/0bloqueios; nenhuma
interação de autenticação/captcha nem consumo de token antigo. Diagnóstico para revisão/não enviado.
RN: executorChromium semfinal65s; teste independente DNSresolvido/TCP8stimeout, nenhum contrato
emissor concluído. Só Chrome próprio da sonda encerrado, sem mexer em perfis humanos.

Provas: `assets-privados/sefaz-sp-entrada-se-job-20261105-2035`,225artefatos, manifestoSHA256
`fa3aeb5bf3104a048bc6fc8f04a98cf97d7bbb5dd2e30a9e9bf0121d7b9a877a`.
38testesNode/10arquivos (36SE+2SP) passaram. Nenhuma emissão nova, solver, proxy ou gasto externo.
Gates públicos fechados, abertura conjunta, perfisSP/PE e demais pendências preservados.


## 2026-11-05,21h05 — experimento novo preparado, janela encerrou sem submissão

Suporte externo retirado por instrução do usuário; nenhum contato enviado. Experimento único
SP partiu da entrada oficial na mesma sessão/perfil, captura pronta20h57. ConexãoPuppeteer
inicial travou antes dereserva/rede e foi corrigida sem reiniciarChrome; primeiro cliente próprio
encerrado porPID/argv/ausência dereserva conferidos. Release2058 executou a entrada e parou
**21:00:00.727BRT**:0POSTCPF/0confirmaçãocaptcha/0A1/0emissão/0solver, falhascaptura0. Não é
prova de recusa/correção apóscaptcha nem de autonomia; não atribuir a causa ao contexto antigo.
HTML comERL0010000 não comprova exibição. VNC semconexão de cliente registrada foi fechado junto
àsregras temporárias; apenasaba própriadaintenção encerrada, Chrome/perfis/abas anteriores intactos.
Preparação2105 agoraaguardaVNC efetivo antesdecriar transação; testada, semnovaentrada deorigem.
SEaguarda06/11,06h10, semrepetirprovas. Não reexecutar reserva2055nemreutilizar contexto/token.

Provas: `assets-privados/sefaz-sp-transacao-nova-20261105-2055`,224artefatos, manifestoSHA256
`c6d920ea35488e17adf43f4d3c36380a7d9c0fae6e1a59ab88a8fe734ebbbabb`.
16testesNode/3arquivos passaram.0POSTidentificação/0confirmaçãohCaptcha/0certificado/0emissão/
0solver/gasto externoR$0. PerfisSP/PE e gates públicosfechados/abertura conjunta preservados.


## 2026-11-05,21h50 — contexto403, controles comprometidos e reinícioSP

403 atual matched authorization17h40; GET novo21h13→login200/semERL. AutenticaçãoGov.br separada
do emissor após21h, sem sondar/emissõesSIDEB.2115: umcheckcaptcha200/pass:true, POSTobservado,
interceptorRuntime.callFunctionOn timeout;token/CSRF não pareados, inspeção posterior HTTP400/
ERL0000900 no contexto novo.2120: confirmação adicional autorizada, captura guardouoperação
recusada semcorpo; contadoresaceitos0 não significamzeroPOST nativo. Usuário relatouCPF/QR,
DOMqrcode-login não prova operação enviada. Não repetir automaticamente ou declarar causa remota.
Correção deobservação síncrona→pilotoChromium loopback/POST303/CSRFpareado1289ms; passivoGov
semFetch preparado e testado, ainda não executado no órgão. Script público oficial conferido,
sem alteração deJS, pagamento, solver ou envio asuporte.
Browser.close sóChromeSP66→Z/semCDP; antiga detecção confundiaZ comativo. Corrigida e retomou
Chrome82025/início114286556 no mesmo perfil/Xvfb, container ePEpreservados.16→3cookies,
SessionGovProd ausente após encerramentonormal; nenhuma limpeza manual. Leitura apósrestart→
login200, semtestepós-captcha/autenticação. Monitor2150aplicado:21h46admissãofalse/0rede.

Provas: `assets-privados/sefaz-sp-403-govbr-20261105-2120`,483artefatos, manifestoSHA256
`47b62eb1545f7e2d80d9a7556dc69e8faad01bcf8f8860089d9d29e1dd5bc00b`.
24testesNode/4arquivos passaram; pilotoChromium local separado, não prova login gov.br.
Zero emissões, solver, proxy ou gasto externo. Suporte retirado; gates públicos fechados,
abertura conjunta, perfis humanosSP/PE e pendências das demaisUFs preservados. SE aguarda06/11,06h10.


## 2026-11-05,23h25 — passivo real, QRauxiliar e recuperação doexecutor

2305: captura desdeSIDEB sem interceptaçãoGov/hCaptcha; doisPOSTs foramgenerate-qrcode200 e
verify-qrcode-status401, não duas submissões humanas. Contador encerrou23:09:30; classificador
corrigido. Código nativo usaAUTHORIZATION_PENDING/SLOW_DOWN comoespera;JSONstatus daquele401
não foi salvo. Inspeção posterior mostrou400/ERL0039300; usuário relatouCPFposterior0000900,
fora dacaptura. Não atribuir causa remota nemtratar comoCPFpareado.
2315: nova transaçãoCPF inicialmentesemERL, conectadaVNC,0POSTaté23:22:42.609; terminou portempo,
sem captchaconfirmado/certificado. VNC/aba daintenção encerrados; perfis/abas antigas preservados.
RecuperaçãoExecutorSP implantada2335: restart/perdacookie exigem GET/reentradaoficial única e
reserva durável najanela, semloop/reimportarcookies; autenticador nãohomologado continua false.
Rodada23h23admissãofalse/0rede; semnovo restartouemissão.36Node passaram,SEaguarda06h10.

Provas: `assets-privados/sefaz-sp-passivo-recuperacao-20261105-2305`,495artefatos,
manifestoSHA256`5ceef6b231bed1b2d97fe7c82b6762335bbb94d8d703d24db5558ddcc4cdd15d`.
36testesNode/6arquivos passaram.0emissão/solver/proxy/gasto externo e nenhum novo reinício.
PerfisSP/PE preservados, gates públicos fechados/abertura conjunta e suporte externo excluído.
