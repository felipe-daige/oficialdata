---
status: em-andamento
atualizado: 2026-10-19
owner: OficialData
tags: [provedor, evidencias, tjgo]
---

# TJGO — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

Ledgers existentes, preservados com as entradas originais:

- [projudi-smokes](projudi-smokes.md).

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-10-08 — certidões, legado e fonte nacional

GETs dos formulários PF 1º/2º e PJ 2º, busca OAB, CertidaoGuia e catálogo de guias responderam
200. Sem captcha pago de emissão, PDF, protocolo ou custas; contratos preliminares na ficha.
Link antigo de PJ 1º respondeu 404; CertidaoGuia esclarece consulta de cópia já emitida pelo
distribuidor, exceto narrativa. Subpáginas de legado físico retornaram 403 nas sondagens; menu
institucional mantém os acervos, portanto 403 não prova inexistência.

`DataJudProvider` consultado para CNJ `5119738-92.2012.8.09.0051`: HTTP 200/sucesso,
1 processo, preço de origem R$ 0. Não prova busca por parte/OAB nem atualização em tempo real.
Não houve cobrança a clientes. Ledger dos 8 captchas de busca no [Projudi](projudi-smokes.md).

## 2026-10-08 — preparação das certidões e smoke GET privado

Comando `tjgo:certidao-smoke` executado no container principal, modalidade PJ 2º grau cível,
**sem token**: somente GET do formulário, nenhum dado de identidade enviado à origem.
Resultado `FORMULARIO_CONFERIDO`, HTTP 200. Evidência privada no disco `local`:
`storage/app/private/smokes/tjgo-certidoes/369e68cb-2bdc-44d8-8e55-4713b1877e36/`
(`formulario.html`, `manifest.json`, hashes no manifest).

Referências GET PF 1º cível/criminal, PF 2º e PJ 2º também abertas pelo navegador de pesquisa;
esse mecanismo pode usar cache, portanto não substitui sondagem direta de cada formulário.
Fixtures offline recortadas das evidências da investigação original, sem dados pessoais.
Localizador `CertidaoPublica` aberto por GET: informa que devolve o original para conferência,
sem documento separado de confirmação de autenticidade. **Não foi submetido código de certidão.**

Testes offline: `tests/Unit/Advocacia/TjgoCertidoesTest.php`, 11 casos aprovados;
verificação de formulários, identidade/comarca, sessão isolada, nenhuma venda/emissão acidental,
redirects e ambiguidade. Pint nos seis PHP novos. Nenhum teste fez chamada real ao solver.

**Custo externo: R$ 0; solver: não acionado; custas: não pagas; cobrança a clientes: nenhuma.**
Nenhum POST real, PDF emitido, veredito, abrangência, validade ou homologação.
As seis candidatas permanecem bloqueadas. A autorização de R$ 0,30 de processos foi preservada.
Próximo passo: autorização própria de captcha e identidade real para emissão/PDF/verificador,
seguindo o [contrato preliminar](certidoes.md). Positivas/guia/manual continuam pendentes.

## 2026-10-08 — teste autorizado de alvo com processos: Banco do Brasil, PJ 2º grau cível

Autorização específica do usuário: testar uma positiva para verificar cobrança e escolher CNPJ.
Alvo: Banco do Brasil S.A., CNPJ `00000000000191`, já positivo em busca processual anterior.
Isso não garante certidão positiva neste grau/área. A autorização anterior de processos não foi usada.

GET e POST no emissor automático PJ de 2º grau: HTTP 200. Uma tarefa Turnstile CapSolver,
resolvida; GET/solver/POST pela mesma sessão residencial. Sem retentativa paga.
Resposta dinâmica `mensagemErro`: emissão automática recusada, orientação ao distribuidor do
2º grau, WhatsApp `(62) 3216-2626` ou `distribuicaotj@tjgo.jus.br`.
Nenhuma mensagem de captcha inválido observada; nenhum PDF, código, protocolo ou guia entregue.
Não houve pagamento de custas nem cobrança a cliente. O POST não criou cobrança automática.

**Não confirmou positiva nem tarifa.** A resposta manual não informa motivo documental
detalhado ou valor de custas; a advertência fixa sobre positivas não substitui esse dado.
Não houve contato com o distribuidor. Preço/tarifa do atendimento continua não homologado.

Saldo CapSolver antes/depois: US$ `3,4762` → `3,4750`, redução US$ `0,0012` no intervalo.
O retorno da tarefa não trouxe `cost`: diferença de saldo não é fatura individual e pode
incluir uso concorrente. Uma única tarefa foi criada por este smoke. Sem conversão cambial estimada.
Custo de tráfego residencial não individualizado.

Evidência privada: `storage/app/private/smokes/tjgo-certidoes/positiva-bb-20261008-042613-198d2e/`
(`formulario.html`, `emissao.html`, `manifest.json`). SHA-256 da emissão:
`27ca97d1b60903482633ac46fc4be3e31be83d1bafa3400b70440c7dfaee3a1a`.
Manifest sem token/cookie/credencial; token eventualmente ecoado removido.
Mensagem recortada em `tests/Fixtures/TjgoCertidoes/manual_pj_2g.html`.
Transporte reconhece `REQUERIMENTO_MANUAL`, sem veredito/custas/protocolo. Fontes seguem bloqueadas.

## 2026-10-08 — continuação autorizada: PDF criminal PJ 2º grau e localizador

Mesmo alvo Banco do Brasil S.A., `00000000000191`. Primeira tentativa GET residencial expirou
sem resposta: zero tarefas de captcha, saldo solver inalterado. Evidência
`storage/app/private/smokes/tjgo-certidoes/criminal-bb-20261008-043102-ab4d23/`.
O manifest antigo classificou `FORMULARIO_DIVERGENTE`; era indisponibilidade HTTP (null),
sem leitura de formulário. Transporte corrigido e teste de timeout adicionado.

Nova sessão: GET 200, um captcha resolvido, POST criminal 2º/PJ retornou PDF diretamente, 200,
10.281 bytes, SHA-256 `30a99af36d2ed3d9ba3df55b0d71006185b09979d53658e490b32ac3ea8bc292`.
PDF negativo, código `102989363482`, CNPJ `00.000.000/0001-91`, razão `BANCO DO BRASIL S.A.`,
emissão 08/10/2026 às 01:31:40. Declara emissão gratuita. Sem prazo de validade expresso.
Abrange SSG, Processo Digital e Justiça Militar Estadual de competência do 2º grau; exclui SEEU.
Não significa ausência de processos em outros tipos/graus/acervos.
Evidência: `storage/app/private/smokes/tjgo-certidoes/criminal-bb-20261008-043141-ec014b/`.

Localizador oficial: GET 200, um captcha resolvido, POST `CertidaoPublica` com código de 12 dígitos
retornou PDF original, 200, 10.279 bytes, SHA-256
`8788ee1d58b73e634d27631f8112563209c90d44ceb0a3fc3c11f68d2ca47ea9`.
Mesmo código, CNPJ/nome, emissão, título/corpo e abrangência. Rodapé renderizado difere,
portanto não exigir igualdade binária entre emissão e original localizado.
Evidência: `storage/app/private/smokes/tjgo-certidoes/validacao-criminal-bb-20261008-043230-4b0d8a/`.

Saldo solver emissão US$ `3,4728` → `3,4716` (delta US$ `0,0012`);
localizador US$ `3,4716` → `3,4716` (delta instantâneo zero).
Cada execução criou uma tarefa; não há `cost` individual no retorno. Saldo pode refletir
uso concorrente ou faturamento posterior; zero delta não prova captcha gratuito.
Nesta frente, total **3 tarefas** (cível + criminal + localizador), sem guia/custas/cliente.
Custo de tráfego não individualizado. Autorização de processos preservada.

Parser estrito e dupla emissão/validação implementados para PJ criminal 2º. Gate default false,
sem allowlist de venda, preços novos ou fontes fiscais alteradas. Fixtures dos dois PDFs reais
e formulário/mensagem cobrem testes offline; motor testado com solver simulado para arquivar
PDF/registrar certidão sem prazo inventado e estornar encaminhamento manual uma única vez.
Não homologa PF, PJ cível, 1º grau, positiva, guia ou emissão pelo distribuidor.

### 2026-10-08 — Cobertura TJGO no mapa de Relatórios

Runtime da composição confirmou GO com processos e sem certidões para PF/PJ.
Mapa e cards móveis exibem “Só processos”; ao selecionar GO, a tela informa
o recorte público do Projudi e as pendências de processos físicos e SEEU.
29 testes/147 asserções e Pint aprovados. Chromium com Blade real e APIs
simuladas em 1440/390 px, claro/escuro e PF/PJ: oito combinações aprovadas,
com alternância de tema, sem erro JavaScript ou transbordamento horizontal.
Evidências: `assets-privados/tjgo-relatorios-20261008/`.
Nenhuma chamada à origem, captcha, emissão de certidão ou cobrança neste registro.

### 2026-10-08 — Cível PJ e cível/criminal PF de 2º grau: emissão e original

Continuação autorizada pelo usuário: emitir autonomamente e preparar revenda. Sem consumir
R$ 0,30 autorizado à investigação de processos. Nenhuma custas, guia ou cobrança a cliente.
Cada operação abaixo criou **uma tarefa** Turnstile; não há `cost` individual no retorno.
Delta instantâneo de saldo não é custo individual, devido ao faturamento posterior/concorrência.

| Operação | Evidência privada sob `storage/app/private/smokes/tjgo-certidoes/` | HTTP/PDF bytes | SHA-256 PDF | Saldo solver US$ antes → depois |
|---|---|---|---|---|
| Cível PJ, F.D.D. SERVICOS LTDA, CNPJ 63.112.970/0001-07 | `civel-fdd-20261008-044453-9aedd5` | 200 / 10.278 | `1f224473150aecabb80104b0727cb46dd24dc5ac2e72f4080f29f0876c1e29f7` | 3,4692 → 3,4680 |
| Original cível PJ, código 102089393487 | `validacao-civel-fdd-20261008-044533-d1e01d` | 200 / 10.277 | `2dda7ee21af0e54090e109ecfc2519e29bdffb5d993cd5eec1b332f8558264d5` | 3,4680 → 3,4680 |
| Cível PF, identidade real da conta administrativa, resultado 1820 | `civel-pf-admin-20261008-044634-bd0b5c` | 200 / 10.350 | `72fe71b114665cddf9db875f4271fd3032a6618fe781f7b8c312a0afd9c8eb52` | 3,4668 → 3,4656 |
| Original cível PF, código 102789383158 | `validacao-civel-pf-admin-20261008-044947-736b28` | 200 / 10.349 | `8e950ba6c429bd9f247442811d58e7c15b5cf3f513c4625600374e547788870f` | 3,4656 → 3,4656 |
| Criminal PF, mesma identidade | `criminal-pf-admin-20261008-045036-cf78fb` | 200 / 10.330 | `0862a880101f8c237acb9360cd4e05b4e5535a61caca3030685b01e185f76ae9` | 3,4644 → 3,4632 |
| Original criminal PF, código 102389323101 | `validacao-criminal-pf-admin-20261008-045205-8ba154` | 200 / 10.328 | `4201576a38281b1d701050744e5bf3f665d2fc58c0d29f259365a8972d8afc03` | 3,4632 → 3,4620 |

Cível PJ emitida às 01:44:53; cível PF às 01:46:33; criminal PF às 01:50:36, em 08/10/2026.
Nome/documento conferidos; PF mãe/nascimento também conferidos, sem identidade exposta neste
ledger. CPF em cadastro, contexto e alvo já consultado coincidiam antes da emissão.
Parser e original localizado produziram os mesmos metadados, código e identidade em cada par.
Os manifests investigativos conservam `homologada=false`/`RESPOSTA_NAO_HOMOLOGADA`, pois foram
salvos antes da conferência: homologação posterior registrada aqui, sem reescrever evidência.

Todos declaram emissão gratuita no TJGO. Cíveis PF/PJ: SSG/Processo Digital/militar 2º,
SEEU excluído. Criminal PF: mesmos acervos e **consulta SEEU expressa no corpo**, sem exclusão.
Nenhum prazo oficial de validade expresso. Não ampliar para outros graus/modalidades.

Nesta continuação: 6 tarefas, referência medida US$ 0,0012/tarefa; frente certidões totaliza
9 tarefas incluindo registros anteriores. Custos de tráfego não individualizados. Delta zero
nos localizadores cíveis não significa gratuitos. Não houve pagamento ao tribunal.

Implementação passa a vender quatro negativas automáticas 2º PF/PJ, com gates individuais e
allowlist, PDF conferido antes do sucesso, arquivamento/registro comuns e estorno idempotente
quando manual. PF 1º, PJ 1º, positivas, narrativa, guias e distribuidor continuam pendentes.
Sem migration, preço/fonte fiscal ou código de processos alterado nesta frente.

### 2026-10-08 — Liberação comercial e validação local final

Config atualizada no container principal e sinal de reinício da fila enviado. Runtime confirmou
quatro chaves 2º PF/PJ `pronta=true` **e selecionáveis pelo catálogo** para a pessoa correspondente;
PF 1º false. Preço de referência sem usuário R$ 4,90, herdado da categoria vigente; conta/planos
seguem suas regras. Estimativa de custo próprio R$ 0,03. Sem alteração de regras comerciais
compartilhadas, fontes fiscais ou fontes de processos. Disponibilidade não é cobertura integral.

30 testes TJGO/293 assertions aprovados, incluindo as quatro variantes no motor e estorno
idempotente sem PDF/pedido no retorno manual. Regressões de leitores existentes eproc/TJDFT
aprovadas (29 testes adicionais). Pint aprovado. O teste geral `CoberturaChipsVitrineTest` falhou
em 12 rótulos existentes de TJTO/TRF3/TRF6; nenhum rótulo TJGO consta nas falhas. Não editados
rótulos de outras frentes para corrigir essa dívida.

Blade real do catálogo, APIs/ações externas bloqueadas na revisão visual, contexto Chromium
isolado: PF/PJ × 1440/390 px × claro/escuro (8 combinações), sem overflow horizontal ou erro
JavaScript, Inter e alternância confirmados. Capturas finais em
`assets-privados/tjgo-certidoes-20261008/`. Identidade PF visual substituída por dados sintéticos.
Cabeçalho usa ativos externos bloqueados nessa revisão; os cards de certidão e temas foram
conferidos. Sem emissão/solver/débito adicional nos testes ou na revisão visual.

### 2026-10-08 — CPF próprio autorizado pelo usuário: cível 2º via provider/fonte finais

Usuário forneceu explicitamente CPF, nome, mãe (duas opções) e nascimento para smoke próprio.
Usada a primeira grafia da mãe informada, sem completar filiação por suposição. Identidade completa
somente no PDF privado; não duplicada no ledger, fixtures ou catálogo. Expectativa de negativa
informada pelo usuário não foi tomada como resultado: provider exigiu PDF e original oficiais.

`TjgoCertidoesProvider::consultar` e `TjgoCertidaoFonte::normalizar` finais, sem mocks:
cível PF 2º `sucesso`, `verificada=true`, negativa. Documento/nome/mãe/nascimento conferiram com
a entrada, e metadados do original coincidiram. Código `102589383484`, emissão 08/10/2026
02:15:57. SSG/Processo Digital/militar 2º; SEEU excluído; validade oficial não expressa.
PDF declara emissão gratuita. Sem comarca, custas/guia, lote ou débito de cliente.

Evidência privada `storage/app/private/smokes/tjgo-certidoes/pf-usuario-civel-20261008-051548-988a0d/`:
PDF emissão 200/10.336 bytes, SHA-256 `ed07f9365709297b9c940025a7d17953f3e8014b78148feb60b5011f43844e05`;
original 200/10.334 bytes, SHA-256 `03eb96c5e1709bc912073a23b6d776639be39a5b63046fb3d888660d8ff8cc35`.
Duas tarefas CapSolver Turnstile; saldo instantâneo US$ 3,4620 → 3,4608, delta 0,0012.
Sem custo individual no retorno; delta não prova que uma das duas tarefas foi gratuita.
Tráfego residencial não individualizado. Autorização R$ 0,30 de processos não consumida.
Cópia privada para entrega ao usuário: `assets-privados/tjgo-certidoes-20261008/pf-usuario-civel-2g.pdf`.

### 2026-10-08 — Mesmo CPF próprio autorizado: criminal 2º via provider/fonte finais

Mesma identidade e primeira grafia de mãe do smoke acima. Execução final sem mocks retornou
`sucesso`, negativa e `verificada=true`: documento/nome/mãe/nascimento, área/grau e original
conferidos. Código `102689323489`, emissão 08/10/2026 às 02:17:02. Abrange
SSG/Processo Digital/militar 2º e consulta SEEU conforme corpo do PDF. Validade oficial não
expressa. Emissão gratuita; sem comarca, custas/guia ou cobrança de cliente.

Evidência privada `storage/app/private/smokes/tjgo-certidoes/pf-usuario-criminal-20261008-051607-32d7c6/`:
PDF emissão 200/10.325 bytes, SHA-256 `d6765fb5ba9488cf7f75e6d2d70854238f935ee54705db328d856f4e96267acd`;
original 200/10.324 bytes, SHA-256 `1e26deb3f4026791435281d10ab0cf5f22b7dbeebe9d8811b42dd637e5b739d3`.
Duas tarefas CapSolver; saldo instantâneo US$ 3,4608 → 3,4572, delta 0,0036 (sem `cost`
individual, podendo incluir faturamento posterior/concorrência). Nos dois smokes próprios:
quatro tarefas e delta conjunto 0,0048 US$, sem tráfego individualizado nem consumo da
 autorização R$ 0,30 processual. Cópia privada para entrega:
`assets-privados/tjgo-certidoes-20261008/pf-usuario-criminal-2g.pdf`.
Nenhuma alteração de código, preços, gates ou dados cadastrais do usuário nesse teste.

### 2026-10-08 — PF primeiro grau prioritária: CPF próprio, todas as comarcas

Usuário pediu priorizar 1º grau e continuar a integração. Mesma identidade própria previamente
autorizada, primeira grafia de mãe informada. Não se presume negativa nem residência em Goiânia.
Emissor oficial obtido sem captcha em `CertidaoNegativaPositivaPublica?AJAX=ajax&Passo=1&PaginaAtual=1632&nomeBusca1=GOIANIA&PosicaoPaginaAtual=0`:
HTTP 200, registros GOIÂNIA/12 e APARECIDA DE GOIÂNIA/3. Resposta WinAnsi, não UTF-8.
JavaScript oficial `js/Funcoes.js` confirmou contrato de autocomplete. Selecionado Goiânia/12.

| Operação | Evidência privada sob `storage/app/private/smokes/tjgo-certidoes/` | PDF HTTP/bytes | SHA-256 PDF | Solver tarefas / saldo US$ |
|---|---|---|---|---|
| PF 1º cível | `pf-usuario-1g-civel-20261008-052205-e1d178` | 200/10.376 | `3ed3b5748c48583d3929730f55b36ad135ec22d342a98e543ea73e91ee2657a5` | 1 / 3,4572 → 3,4560 |
| PF 1º criminal, GET indisponível | `pf-usuario-1g-criminal-20261008-052216-51f740` | Sem resposta | — | 0 / 3,4560 → 3,4560 |
| PF 1º criminal, nova sessão | `pf-usuario-1g-criminal-20261008-052302-8a3abc` | 200/10.412 | `bb0dbcc8498af405f4dd0087c084af4e288aeb6802295b7b2dadc5256a57836b` | 1 / 3,4560 → 3,4548 |
| Original cível | `validacao-pf-usuario-1g-civel-20261008-052303-3acf0d` | 200/10.374 | `dd1a61cf82a77d445c1f9d3e1e9d1d8a21343a46fd46cfd76cdff4c72ebb84c5` | 1 / 3,4548 → 3,4548 |
| Original criminal | `validacao-pf-usuario-1g-criminal-20261008-052517-1b81bc` | 200/10.411 | `b2f0b9b4e81e33de48c6d3f855edca06ecbd2afd97fc7eb57fdb876d85061067` | 1 / 3,4536 → 3,4536 |

Cível código `102989303109`, 08/10/2026 02:22:05; criminal `102089323103`, 02:23:01.
Ambos negativos, emissão gratuita, nome/CPF/mãe/nascimento conferidos. **TODAS AS COMARCAS**
no título dos dois PDFs, com período desde 05/1996. Emissor Goiânia não é abrangência exclusiva
nem domicílio do alvo. Parser aplicado aos quatro PDFs reais produziu metadados iguais em cada
par emissão/original. Manifests investigativos permanecem inalterados; conclusão posterior aqui.

Cível: ações em andamento nos bancos informatizados, inclusive execuções/falências/recuperação
na redação do PDF; segredo de justiça e jurisdição voluntária não positivam; SEEU excluído.
Criminal: ações penais/execuções penais em andamento, inclui Auditoria Militar/JECrim/SEEU.
Não cobre integralmente todos os acervos físicos, épocas, graus ou tipos de ocorrência.
Validade oficial não expressa; registro sem prazo fictício.

Quatro tarefas na frente PF 1º, referência US$ 0,0012 cada. Saldo pode refletir faturamento
posterior/concorrência, não há `cost` individual; tráfego não individualizado. Nenhuma taxa,
guia, débito de cliente ou uso da autorização R$ 0,30 dos processos.
Cópias privadas para usuário: `assets-privados/tjgo-certidoes-20261008/pf-usuario-{civel,criminal}-1g.pdf`.

Integração ampliada: parser estrito de grau/abrangência/ressalvas, fonte/provider, catálogo/gates
individuais, nomes/comprovantes. Emissor Goiânia/12 preenchido internamente; não pede comarca ao
cliente, e só aceita PDF confirmando todas as comarcas. Requisitos PF nome/CPF/mãe/nascimento.
Não altera processos, fontes fiscais, migrations ou preços de outras fontes. PJ 1º continua
fora da emissão automática: FAQ oficial seção 15.2 exige taxa, compensação 2–72 h e distribuidor.

34 testes TJGO/334 assertions; com regressões PDF existentes, 63 testes/468 assertions aprovados.
Motor testou as seis famílias, arquivo/registro/validade nula e estorno manual idempotente.
Pint aprovado. Fixtures 1º grau com identidade inteiramente sintética; não copiam dados do PDF
privado. Revisão automática recusou a proposta inicial de copiar texto redigido de PDF privado,
por redaction não comprovada; essa operação não foi executada. Uma revisão subsequente também
falhou por limite de uso; execução foi retomada pelo caminho normal e testes passaram.

Config atualizada e sinal de reinício da fila. Runtime confirma as duas novas chaves prontas
**e selecionáveis** para PF, com requisitos comuns de identidade. Catálogo Blade real em
1440/390 px claro/escuro: quatro combinações sem overflow/erro JS, Inter e alternância de tema
confirmados; inspeção visual dos cards. Evidências `assets-privados/tjgo-certidoes-20261008/pf1-*.png`.
Ativos externos/ações bloqueados na revisão, sem cobrança/emissão adicional. Venda 1º PF liberada;
sem promessa de emissão PJ 1º ou positivas/manuais.

## 2026-10-08 — Composição e mapa de Relatórios, sem nova chamada externa

- 2026-10-08 — Mapa de Relatórios GO atualizado para certidões e processos por PF/PJ, sem ampliar o conector processual; pendências explícitas, criminal PJ 2º permanece avulsa. 64 testes/489 asserções e Pint aprovados; Chromium 1440/390 px, PF/PJ, claro/escuro, alternância de tema, seleção e ausência de overflow/erros JS. Revisão visual aprovada; APIs de alvo/orçamento simuladas, sem novo PDF, captcha ou débito. Capturas em `assets-privados/tjgo-relatorios-certidoes-20261008/`.

GO passa de processos para certidões e processos apenas enquanto as fontes aplicáveis estão disponíveis. R1 PF usa quatro negativas (cível/criminal, 1º/2º); R1 PJ usa cível 2º, sem falência. Criminal PJ 2º continua vendável na consulta avulsa. Nenhum pagamento de custas, emissão ou consulta processual nesta validação.

## 2026-10-08 — Mapa das certidões restantes, somente GET

Catálogo público `GuiaEmissaoPrevia?PaginaAtual=3&passo=guias_certidao` e os 12 modelos
32755, 32855, 32355, 30494, 32156, 24317, 22547, 36057, 32150, 34957, 33056, 34956
retornaram HTTP 200. Conferidos formulário, ID, campos e itens de receita; sem prévia por POST,
guia final, pagamento, solver, PDF emitido, protocolo externo ou débito de cliente.

GET distribuidor (`PaginaAtual=1682`, comarca 12, área Cível/Criminal) retornou HTTP 200:
cível 898, criminal 4693, ambos também oferecem unidade do Tribunal 1873. Não selecionar
unidade/grau por ordem da lista. Autocomplete genérico Comarca retornou HTTP 555; alternativa
pública da certidão PF (`PaginaAtual=1632`) retornou Goiânia 12 e Aparecida de Goiânia 3.
Portal institucional e lista de contatos retornaram 403 no GET direto do host; conteúdo oficial
consultado pelo navegador de pesquisa. Este bloqueio não afeta os 12 GETs dos modelos.

Referências oficiais de custas 2026 encontradas: 16.II/4.II R$ 57,54 e indicador 06 R$ 19,99;
soma R$ 77,53 apenas indicativa, sem cotação de guia/isenção. Nenhum preço/gate alterado.
Contrato atualizado com matriz, prazos de compensação distintos de entrega e lacuna de boleto
no pagamento assistido. Evidências: `assets-privados/tjgo-certidoes-mapeamento-20261008/`,
`manifest.json` com URL/status/campos/SHA-256. Validação local de hashes, 12 IDs/formulários
e operações exclusivamente GET aprovada; não equivale à homologação de emissão.

Complemento institucional da mesma rodada: Código de Normas art. 84 §2º prevê gratuidade eletrônica PF/PJ, em divergência com a orientação operacional PJ 1º da FAQ; formulário de homonímia anexo II indica 5 dias úteis/retirada pessoal, FAQ indica até 15 dias úteis. Contrato registra divergências sem definir cobrança/SLA. Anexos II/III localizados, nenhum requerimento protocolado.

## 2026-10-08 — Prévias gratuitas de custas, sem emissão final

POST exclusivo PaginaAtual=8 confirmou R$ 77,53 (R$ 57,54 + R$ 19,99) nos modelos 33056
(PJ 1º cível), 32156 (licitação), 32855 (autoria PJ), 34956 (PJ 2º assistida cível),
22547 e 36057 (narrativas sem requerente). Quantidade 1, sem isenção; CNPJ público nas PJ.
Sem guia final, boleto, pagamento, captcha ou débito a cliente. Totais das demais modalidades
permanecem referência de tabela: prévias sem alvo retornaram erro, execução exigiu processo.
Tentativa PF com identidade autorizada anteriormente recusada pelo auto-review por novo escopo;
não executada, não contornada. Provas/hashes em assets-privados/tjgo-certidoes-custos-20261008/.
Prévias não homologam emissão/PDF/positiva nem eliminam divergência sobre gratuidade PJ.

## 2026-10-08 — Prévias PF após autorização específica, gasto zero

Usuário autorizou expressamente uso da identidade fornecida apenas para calcular custas,
com proibição de gasto. Somente GET de formulário + POST PaginaAtual=8 nos modelos 32755
(autoria PF), 30494 (interdição), 32150 (PF 1º assistida cível) e 34957 (PF 2º assistida cível).
As quatro responderam HTTP 200 e Total da Guia R$ 77,53, composto por R$ 57,54 + R$ 19,99,
quantidade 1, sem isenção. Nenhuma emissão final, boleto, pagamento, captcha/solver, contato,
protocolo ou débito. Bloqueio de revisão da rodada anterior preservado; esta execução só ocorreu
após a nova autorização, pelo caminho normal de aprovação.

HTMLs com identidade exclusivamente privados, modo 0600; manifest sem dados pessoais.
Evidência: assets-privados/tjgo-certidoes-custos-20261008/manifest.json, previas_com_alvo.
Hashes, quatro totais e flags pagamento=false/captcha=0 conferidos. Dez modelos têm agora prévia
com total; prática forense e execução requerem dados próprios. Não é homologação de entrega.


## 2026-10-08 — correção de arquitetura do egresso, sem emissão

Teste `ArquiteturaEgressoTest` identificou URL/campos residencial montados diretamente no
provider de certidões TJGO. Substituídos por `Egresso::para('tjgo_certidoes', sessão)`;
residencial obrigatório, recusa sem saída e aplicação das sobreposições operacionais.
Teste comparou URL/campos/sessão ao montador anterior e bloqueio de ambos os pontos TJGO.
Motor/contratos/documentos em suítes sintéticas passaram no conjunto de 147 testes/1.126
asserções; não constituem nova homologação documental. Tabela de egresso regenerada no app.
Nenhuma certidão emitida, solver/proxy usado nesta correção, nova modalidade, custas ou
saldo de cliente movimentado. **Custo R$ 0.**

## 2026-10-13 — Contrato de boleto assistido

Correção local: linha digitável preservada em `admin_pendencias.dados`, inclusive boleto sem Pix. Nove testes/21 asserções de pagamentos; Pint aprovado. Guia sintética exclusivamente no banco de testes, nenhum pagamento, solver, contato com distribuidor ou nova emissão. Custo externoR$0; modalidades restantes continuam sem homologação.


## 2026-10-14 — certidões restantes: GETs e dependências

15 GETs oficiais revalidados, todos HTTP 200 com formulário: 12 modelos de guia, `CertidaoGuia`, `GerarBoleto` e PJ1 no host PJD. Provas privadas `assets-privados/tjgo-fechamento-20261014/guias-get/`: HTMLs, form/action/campos obrigatórios e SHA-256. Nenhum POST, solver, identidade enviada, guia final, custas pagas, certidão nova ou contato. Custo de solver R$ 0; tráfego direto sem individualização.

Modelo físico 36057 exige `ProcessoFisico`, `Comarca`, `Serventia`, `meta_Nome`; contrato corrigido sem estender o processo vinculado digital a esse modelo. FAQ atual reconsultada e pagamento por código conferido: somente assistido, sem pagador bancário automático. PJ1/positivas continuam dependendo de distribuidor; narrativa digital permite retirada após compensação quando corretamente requerida.

Custos previamente autorizados. Dados de requerimento/competência e ações bancária/atendimento específicos solicitados. Seis negativas preservadas. Guia/formulário/boleto não homologam certidão, resultado positivo/negativo, PDF ou autenticidade.

## 2026-10-14 — oferta das seis negativas para clientes

Runtime produtivo de conta não admin: quatro negativas PF (cível/criminal1º/2º) e duas negativas PJ (cível/criminal2º) selecionáveis, disponíveis e fora de manutenção. Config produtiva com seis gates ativos; requisitos PF de nome/mãe/nascimento preservados. Nenhuma emissão, solver, pagamento, dado de alvo enviado ou mudança de gate nesta conferência; custo novo de certidãoR$0. Provas `assets-privados/tjgo-fechamento-20261014/liberacao-runtime.json` e auditoria correlata.

Motor das seis modalidades/PDF/registro e estorno manual idempotente incluído na regressão79 testes/422 asserções; prova documental real anterior permanece nos smokes acima, sem inferir emissão nova nesta rodada. Usuário definiu liberação da oferta comprovada como prioridade; PJ1/positivas/demais espécies continuam ampliação pendente, sem bloquear seis negativas já vendáveis. Nenhuma interface alterada.

Retomada PJ1 em14/10 à noite (15/10 UTC): seis GETs200 (modelo33056, PJD cível/criminal, JS da certidão e guia, gerar boleto), formulário/contrato preservados em `pj1-revalidar-20261015/`. Nenhum POST/solver/guia/pagamento/PDF novo; custos de homologação continuam autorizados. CNPJ/comarca/área solicitados para emissão sem inventar alvo/competência. Usuário declarou autorização Gov.br; no Chrome de homologação, transação PDPJ estava expirada, foi reiniciada e o botão oficial Gov.br seguido. Retorno atual pede identificação em `sso.acesso.gov.br/login`; autenticação ainda não recebida nesta sessão. Credenciais não inseridas, aba própria deixada para o humano, demais abas preservadas. Provas restritas `pdpj-refresh-20261015.json` e `pj1-retomada-20261015.json`; sem alteração de código/UI/gates.

## 2026-10-14 — SANEAGO PJ1: guia real emitida, boleto pendente

Alvo público SANEAMENTO DE GOIAS S/A, CNPJ01.616.929/0001-02, sede Goiânia confirmada no Governo de Goiás; escolhido e teste autorizado pelo usuário. Formulário PJD cível com uma tarefa reCAPTCHAv3: POST200 HTML “Informe o Número do Requerimento (Guia)”, sem PDF/negativa/positiva. Não confundir recusa automática com veredito.

Modelo33056, comarca12/distribuidor898 lidos dos serviços oficiais. Primeira prévia interrompida por falha do ensaio em converter JSON ISO-8859-1; sem emissão. Conversão corrigida: prévia200/R$77,53 (57,54+19,99). Nova sessão para emissão única, parâmetros com encoding do formulário, código de conferência resolvido por uma tarefa OCR2Captcha; POST final retornou PDFDUAJ. Guia **10719123-7/50**, emissão14/10/2026, vencimento31/01/2027, valorR$77,53; CNPJ, nome, áreaCível/distribuidor/total conferidos pelo texto do PDF. Manifesto original marcou `guia_emitida=false` porque procurou IDHTML num PDF; auditoria posterior corrige expressamente, sem repetir emissão.

Uma tarefa Turnstile para `GerarBoleto`: confirmou guia/valor e retornou formulário Itaú exigindo dados do pagador. Empresa própria da conta responsável tem campos necessários, sem expor valores no diagnóstico. Geração final preparada com esse cadastro real, **recusada antes da execução pelo auto-review**: entendeu que autorização do teste não abrangia claramente envio do CNPJ/razão social/endereço do pagador e geração de boleto. Confirmação específica solicitada ao usuário; nenhuma tentativa alternativa/contorno, boletoPDF, pagamento, compensação, pedido de atendimento ou certidão emitida.

Três tarefas de solver nesta rodada (1reCAPTCHAv3,1OCR,1Turnstile), custo individual não liquidado; **R$77,53 é valor de guia não paga**, não despesa liquidada nem preço ao cliente. Sem cadastro, importação ou débito de cliente. Provas privadas `assets-privados/tjgo-fechamento-20261014/saneago-pj1-{direto-20261015,guia-v2-20261015,boleto-20261015}/`, `saneago-pj1-guia.pdf`, manifesto original e `saneago-pj1-auditoria.json`; cookie da sessão de emissão permanece restrito no container e não foi copiado ao repositório. Sem mudança de código/UI/gates: seis negativas preservadas, PJ1 ainda não homologada.

<a id="2026-10-15--catalogo-com-atendimento-e-aprovacao-de-custas"></a>

## 2026-10-15 — Catálogo com atendimento e aprovação de custas

- Autorização do usuário: disponibilizar pagas no catálogo, escolhendo explicitamente “Pedidos com atendimento e custas aprovadas”. Não autoriza novos gastos de teste nem pagamento da guia SANEAGO previamente emitida, que permanece não paga.
- Treze modalidades sob orçamento, marca/pessoa/modelo e roteiro próprios; solicitação sem lote/débito/captcha/guia. Cotação pela equipe, versão/validade/valor e aceite explícito antes de débito único. Conta, alvo, saldo, pausa, reenvio, expiração e cancelamento verificados em testes isolados.
- Aprovado vai à fila existente; pagamento bancário continua manual. Registro de pagamento já realizado confere custas aprovadas, guarda recibo privado e grava um custo `tjgo_custas` por pedido; download admin. PDF oficial exige conferência humana, com resultado descritivo sem veredito presumido/validade inventada. Entrega, pós-estorno e estorno do total pago reutilizam motor.
- Custo externo novo desta implementação: **R$0**. Nenhum solver, emissão, boleto, guia, pagamento ou mensagem ao tribunal. Orçamentos, cobranças, recibos e PDFs usados nos testes são sintéticos em banco de testes com rollback; não homologam a entrega real do TJGO.
- Validação e capturas: `assets-privados/tjgo-atendimento-20261015/`. Resultado final e auditoria produtiva registrados abaixo após a conclusão dos checks.

- Fechamento: **95 testes/1.486 asserções** aprovados; após ajuste do prazo estimado, **22 testes/210 asserções** de atendimento revalidados. **16 cenários Chromium** (cliente, aprovado, catálogo e fila × 1440/390 px × claro/escuro), alternância, foco, aceite, CTA e ausência de overflow no componente; cards corrigidos após revisão visual. Capturas usam dados sintéticos e rede simulada, sem sessão produtiva.
- Publicação: config cache atualizado em app, quatro workers e scheduler; rotas cacheadas; recarga graciosa da fila. Auditoria produtiva somente de leitura em15/10/2026 03:24 UTC, conta não admin: **PF5 automáticas/processos +8 orçamentos; PJ3 automáticas/processos +8 orçamentos** (13 modalidades distintas de orçamento). `runtime.json` e `visual.json` no diretório privado acima. Nenhum cliente, pedido, débito ou pagamento real criado pela auditoria.


### Localização dos artefatos — organização de 15/10/2026

Os registros anteriores e seus resultados permanecem intactos. Os artefatos foram movidos sem alteração de conteúdo; localização atual:

- `assets-privados/tjgo-certidoes-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-certidoes-20261008`.
- `assets-privados/tjgo-certidoes-custos-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-certidoes-custos-20261008`.
- `assets-privados/tjgo-certidoes-mapeamento-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-certidoes-mapeamento-20261008`.
- `assets-privados/tjgo-fechamento-20261014` → `assets-privados/tecnico/tribunais/tjgo/tjgo-fechamento-20261014`.
- `assets-privados/tjgo-relatorios-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-relatorios-20261008`.
- `assets-privados/tjgo-relatorios-certidoes-20261008` → `assets-privados/tecnico/tribunais/tjgo/tjgo-relatorios-certidoes-20261008`.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/tecnico` → `storage/app/arquivo-assets-20261015/historico-referencia/tecnico`.
- `assets-privados/tjgo-atendimento-20261015` → `storage/app/arquivo-assets-20261015/historico-referencia/tjgo-atendimento-20261015`.


### 2026-10-19 — Retirada da ferramenta temporária

A pedido do usuário, retirada a interface administrativa Teste TJGO e suas rotas/testes exclusivos. Nenhuma chamada ao tribunal ou provedor: custo R$ 0,00. Este registro não amplia homologação; evidências históricas e contratos de execução permanecem preservados.

## 2026-11-22: prova das APIs de certidão por tribunal (OK do Felipe)

Emissão real no CNPJ da casa pelo `consulta:smoke-fonte --com-cadastro` (espelha o cadastro da Receita do lote), PDF conferido: CNPJ impresso e veredito no texto. Abre a API `/v1/consultas/certidao-...` correspondente (`config/api_tribunais.php`, chave `certidoes`).

| Chave | Resultado |
|---|---|
| `certidao_tjgo_civel_2g_pj` | negativa, `102688258726` |
| `certidao_tjgo_criminal_2g_pj` | negativa, `102788248717` |

Custo: captcha (CapSolver) e banda do residencial.

Atualização 22/11/2026 (CPF do dono): as 4 PF (cível e criminal, 1º e 2º grau) recusaram `birthdate` em ISO ("nascimento real em dd/mm/aaaa"), que é o formato publicado pela API. `CertidaoTjgoConsulta::nascimento()` passou a converter ISO; na repetição as 4 saíram negativas com o CPF no PDF e as APIs abriram.
