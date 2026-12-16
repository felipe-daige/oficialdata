---
status: em-andamento
atualizado: 2026-12-16
owner: OficialData
tags: [tjto, certidoes, smoke, ledger]
---

# TJTO — ledger de certidões

Append-only. [Contrato](certidoes.md) · [Catálogo](certidoes-catalogo.md).
Provas privadas: `assets-privados/smokes/tjto-certidoes-20261007/`. Sem cookies/tokens nos docs.

## 2026-10-07 — Fase 1, antes de implementar

- Formulários oficiais 1º (1–7) e 2º (1–3), sem CAPTCHA/login. GET HTTP anônimo confirmado.
- INSS: consulta CNJ inoperante → consulta local pelo nome real. 1º cível/criminal/geral/tutela e
  2º cível/geral encaminham ao requerimento manual; 2º criminal emitiu `9a6747d1`.
- CNPJ da própria empresa, já utilizado em fixtures do projeto: 1º cível/criminal/geral/tutela e
  2º geral encaminham ao manual. 2º cível `bb292e87`; criminal `4be6b7ee`.
- HTTP isolado: 2º cível `965df408`, emissão 07/10/2026 23:04:28 Brasília; PDF de uma página,
  documento/título/grau conferidos; verificador `cj` reconheceu o código e ofereceu o mesmo PDF.
- PDF criminal `4be6b7ee` baixado e conferido; ambos declaram validade de 60 dias e só eproc.
- Nenhum pagamento, chamada InfoSimples, solver ou débito de cliente. Desembolso observado R$0;
  isso não elimina a ressalva de despesas PJ impressa no documento.
- Portal manual aberto pelo SSO existente; formulário/ListarDados e estados inspecionados.
  Lista do solicitante vazia; nenhum protocolo salvo, boleto pago ou documento manual obtido.
- Chrome `tjsp-eproc-processos` PID 517954 e atendente TJTO PID 804838 preservados; rpa-1 não
  recriado. Sonda própria corrigida após detectar que a tela local limpa documento/competência.

Não é homologação de produto. PF, custas, protocolo manual e PDFs de outras modalidades pendentes.

## 2026-10-07 — Matriz PF/PJ autorizada, sem pagamento

CPF do solicitante autorizado, sem publicar identidade pessoal: seis PDFs PF 1º e três PF 2º. Brasil Salomão (`44230464000160`): Cível/Criminal/Geral/Tutela 1º e Cível/Criminal/Geral 2º com PDF negativo. Originais privados em `assets-privados/smokes/tjto-certidoes-20261007/`; textos PF versionados sanitizados. Nove formatos negativos medidos; positivo/negativa com rol e documento manual não obtidos.

Brasil: 1º cível `4e93102b`, criminal `983c8e30`, geral `792f6d67`, tutela `83a46723`; 2º cível `c9da3b1f`, criminal `6ecc78d7`, geral `ceddf336`. Custo observado R$ 0; ressalva PJ não autoriza pagamento futuro.

## 2026-10-07 — produto em produção (lotes criados às 23h25 Brasília)

- Provider real: 16 capacidades com PDF e verificador, R$ 0 de origem; emissões em aproximadamente
  1,7–2,0 s. Uma cível PF 2º foi recusada por divergência e reemitida corretamente (`9e597e6c`);
  não mascarar a recusa. Registro e PDF privado em `producao/` no diretório de evidências.
- Lote **868**, PF autorizada: nove documentos negativos com PDF privado e registro de certidão.
- Lote **869**, Brasil Salomão: sete documentos negativos com PDF privado e registro de certidão.
- Ambos conferidos no verificador antes de entregar; emissão 07/10, vigência **06/12/2026**.
  Não há protocolo manual. Regra comercial real da conta/cota cobrou R$ 0, sem transação de débito.
- Lote **870**, INSS: Cível 1º e Geral 2º encaminhados ao manual, `nada_consta=null`, sem PDF,
  protocolo ou registro vigente fabricados. Cobrado R$ 0; teste transacional isolado prova estorno
  de R$ 1,25 exatamente uma vez para esse mesmo desfecho, com fechamento repetido.
- Gates env: 16 capacidades ligadas, PJ Falência/Execuções Fiscais desligadas; defaults false.
  Cache atualizado em app/workers/scheduler e `queue:restart` realizado. PIDs workers antes:
  1307252/1307588/1308293; depois: 1367918/1368004/1367666. Não foi reiniciado rpa-1/Chrome.
- Testes direcionados/regressões: **37 passaram, 320 asserções**; Pint passou nos sete arquivos
  próprios. Guard global de renderização falhou apenas em duas chaves TJBA de trabalho concorrente
  (`tjba_carteira_cnpj`, `tjba_carteira_falencias_cnpj`); guard específico confirma as nove novas.

A homologação não inclui protocolo manual, positivo ou negativo com rol, custas PJ nem os acervos
manuais SPROC/SEEU/SICAP. Consulta anônima não demonstra duração do SSO; manual exige solicitante
real, sem identidade pessoal fixa por cliente. Não houve uso de OAB nem pagamento externo.

- Revisão visual: HTML renderizado real com CSS/JS/Inter locais em contexto isolado; claro/escuro, desktop 1440×1000 e celular 390×844. Cards institucionais, tipos PF/PJ, títulos e notas conferidos; sem overflow horizontal nem erros JS. Capturas privadas `visual/`. Não foi usado login pessoal como identidade de produto.

- Recarga final após ajuste de marca/entrada/ordem: workers 1390292/1390170/1390115; Chrome 517954, keepalive 781553 e atendente TJTO 804838 preservados. Alternância pelo botão de tema conferida no contexto isolado.

## 2026-10-07 — Composição dos relatórios e mapa de cobertura

Sem consulta externa, pedido, emissão ou custo adicional. Runtime de `ComposicaoEssencial` confirmou `certidoes=true` e `processos=true` para TO em PF/PJ. Composição: cível 1º/2º para ambos, criminal 1º/2º para PF; falência PJ fora por custas não homologadas. Dez testes existentes passaram (36 asserções). HTML real do controller revisado em Chromium isolado a 1440/390 px, claro/escuro, com alternância e sem overflow/erro JS; TO aparece em “Completo”. Chamadas de busca/orçamento foram simuladas somente na revisão visual; não prova emissão nova. Capturas privadas em `assets-privados/smokes/tjto-certidoes-20261007/visual/relatorios/`. Chrome compartilhado preservado.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/smokes/tjto-certidoes-20261007` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/tjto-certidoes-20261007`.

## 2026-11-22: prova das APIs de certidão por tribunal (OK do Felipe)

Emissão real no CNPJ da casa pelo `consulta:smoke-fonte --com-cadastro` (espelha o cadastro da Receita do lote), PDF conferido: CNPJ impresso e veredito no texto. Abre a API `/v1/consultas/certidao-...` correspondente (`config/api_tribunais.php`, chave `certidoes`).

As 7 de PJ voltaram `retry` em 1-2 s: "O TJTO não entregou o formulário da modalidade solicitada." APIs fechadas até a causa.

Atualização 22/11/2026 (CPF do dono): falência e execução fiscal 1º também `retry` ("não entregou o formulário da modalidade").

## 2026-11-23: causa das falhas das certidões

`externo_controlador.php?acao=cj_online` (1º grau) redireciona para `acao=tjto@md_tjto_logar_com_govbr/paginaLogin`: o emissor público passou a exigir login gov.br. O provider lê isso como "não entregou o formulário" (`retry`). As 9 linhas da API ficam com `sessao => govbr` (nunca abrem por esta via). Na tela as 9 fontes seguem ligadas e falham do mesmo jeito: pausar ou levar ao atendente gov.br do TJTO.

## 2026-11-23 (tarde): emissão pela sessão gov.br, primeira tentativa

Atendente relançado às 15h45 com a busca solta na aba (ação `PAGINA`). Cível 2º grau, CNPJ da casa: formulário e envio passaram, o PDF não veio em 165 s (`retry`, "O TJTO não entregou o PDF oficial"); o atendente registrou `Teto CDP Runtime.evaluate` na conferência. Nada emitido, nada cobrado. As 9 certidões do TJTO seguem pausadas (`CONSULTAS_FONTES_PAUSADAS`).

## 2026-12-15: emissão pela sessão gov.br (OK do Felipe)

Duas tentativas autorizadas, R$ 0 na origem, pela aba logada do `tjto-atendente` (1º grau; 2º grau com
sessão caída e relogin automático recusado pelo gov.br no mesmo período).

| Alvo | Resultado |
|---|---|
| CNPJ da casa, cível 1º grau | Formulário 2,8 a 4 s; envio e etapa do nome (`cj_online_off`, razão social) ~3,5 s cada; **requerimento manual**, sem protocolo nem certidão |
| CPF do dono, cível 1º grau | Emitida `a127c7ba`: **NEGATIVA**, documento, grau, modalidade e código conferidos, validade 60 dias, sem solicitante impresso |

- A sessão do 1º grau caiu às 19:59:20 UTC, 14 s depois do envio. O pedido do PDF pelo atendente voltou
  "login humano necessário".
- O mesmo link do PDF, por HTTP direto e sem cookie: 200, `application/pdf`, 25.610 bytes, 1,8 s.
  O verificador `acao=cj` sem sessão: 302 para o login.
- PDF privado em `assets-privados/smokes/tjto-20261215/`.

## 2026-12-16 (UTC): prova depois do relogin sob demanda, envio cai no login

Autorizado pelo Felipe: até duas certidões cíveis no CPF do dono, uma por grau. Atendente do #463 no ar, as duas
sessões vivas, sem relogin.

| Tentativa | Resultado |
|---|---|
| Provider, 1º grau | Formulário e envio passaram; a etapa do nome voltou sem página aproveitável. Nada confirmado |
| Provider, 2º grau | Formulário passou; o envio voltou sem página aproveitável. Nada confirmado |
| Passo a passo, 1º grau | Envio passou e pediu o nome; a etapa do nome não saiu (`Teto CDP Page.navigate`, servidor com carga 11 a 12) |
| Passo a passo, 1º grau | Formulário logado; o envio, 3 s depois, voltou em `paginaLogin` |

Oito aberturas do formulário seguidas vieram logadas; só o envio cai, e volta a passar sozinho. Causa do lado do
tribunal não isolada. Correção: tela de login no envio significa pedido não processado, então o atendente reentra
pela sessão viva e reenvia, até três vezes. Qualquer outra resposta não é repetida.

### Prova aprovada, depois do #464

00:46 UTC, caminho completo (provider e `TjtoCertidaoFonte::normalizar`), CPF do dono, R$ 0:

| Grau | Código | Veredito | Verificador | Tempo | Reentradas |
|---|---|---|---|---|---|
| 1º | `46ba0127` | Negativa, válida até 13/02/2027 | confirmou | 24 s | 1 |
| 2º | `f4978e37` | Negativa, válida até 13/02/2027 | confirmou | 31 s | 2 |

Os dois PDFs cobrem só o e-Proc da própria instância e excluem PROJUDI, SPROC, SEEU e segredo. Originais privados em
`assets-privados/smokes/tjto-20261215/`. O relogin sob demanda não foi exercitado aqui: as duas sessões estavam vivas.

Reabertas para PF: `certidao_tjto_civel_1g` e `certidao_tjto_civel_2g` (saíram da pausa do ambiente e voltaram ao
controle automático). As outras sete seguem fora, até uma emissão conferida de cada.

### Criminal, 1º e 2º grau (16/12, UTC)

Autorizado pelo Felipe, CPF do dono, R$ 0. A 1ª rodada (01:01) não emitiu nada: as duas sessões estavam vivas, mas a
consulta do tribunal não mostrava o campo `#cpf` em 10 s; voltou sozinha às 01:10, sem relogin. A 2ª rodada passou:

| Grau | Código | Veredito | Verificador | Tempo |
|---|---|---|---|---|
| 1º | `322d88e4` | Negativa, válida até 13/02/2027 | confirmou | 268 s |
| 2º | `197d95cc` | Negativa, válida até 13/02/2027 | confirmou | 209 s |

Lentidão do tribunal naquela hora, com a VPS sob limite de CPU da Hostinger. PDFs cobrem só o e-Proc da instância
("AÇÕES E EXECUÇÕES CRIMINAIS"). Reabertas para PF: `certidao_tjto_criminal_1g` e `certidao_tjto_criminal_2g`.

### As cinco que faltam, 1ª rodada (16/12, 13:53 a 14:02 UTC): nada emitido

Autorizado pelo Felipe, CPF do dono, R$ 0 de origem. Antes, sem emitir: o formulário logado (`cj_online`) mostrou as
competências 1 a 7 no 1º grau e 1 a 3 no 2º; o aviso de boleto só aparece para CNPJ em Falência e Execuções Fiscais.
As duas sessões estavam vivas às 13:44.

| Fonte | Resultado |
|---|---|
| `certidao_tjto_falencia_1g` | Formulário passou; o envio caiu no login e a reentrada achou a sessão morta (`login humano necessário`). `retry`, 27 s |
| `certidao_tjto_execucao_fiscal_1g` | `GARANTIR` relogou: 6 rodadas do desafio do gov.br, 2 sem solução no 2Captcha, "gov.br não liberou", **R$ 0,12**. `retry`, 236 s |
| `certidao_tjto_geral_1g` e `certidao_tjto_tutela_curatela_1g` | Freio do relogin (30 min entre tentativas). `retry` |
| `certidao_tjto_geral_2g` | Envio caiu no login às 14:00 e a reentrada achou a sessão morta; repetida às 14:02, freio. `retry` |

Nada cobrado de cliente, nenhuma certidão emitida. As duas sessões ficaram caídas: as quatro certidões já abertas e
os processos do eproc do TJTO devolvem `retry` sem cobrança até um relogin passar. As cinco seguem pausadas.

Relogin pedido de novo às 14:26 UTC, autorizado pelo Felipe, assim que o freio liberou: 6 rodadas, "gov.br não
liberou", **R$ 0,12**. Total do dia no TJTO: R$ 0,24, nenhuma sessão de volta. No mesmo dia o relogin também falhou
no PDPJ (principal e reserva) e nas certidões eproc do TJMS; só a SEFAZ-PE passou. As cinco não foram tentadas de novo.

### Causa do relogin recusado e as cinco emitidas (16/12, 18:17 a 18:31 UTC)

Gasto liberado pelo Felipe. As evidências do relogin (`/estado/govbr-manter/relogin/*-grade.png`) mostraram a causa:
na 1ª tentativa as seis grades enviadas ao 2Captcha eram **brancas** (1 kB); na 2ª, **deslocadas** (cabeçalho do desafio em
cima, 3ª linha cortada). `foto(clip)` passava o retângulo do `getBoundingClientRect` (coordenada da janela) ao
`Page.captureScreenshot`, que recorta em coordenada do documento, e a página do Login Único estava rolada. Os cliques
(`Input.dispatchMouseEvent`, coordenada da janela) iam ao lugar certo, mas nos quadros que o solver escolheu sobre a
imagem errada. Correção: somar `pageX/pageY` de `Page.getLayoutMetrics`, como o Puppeteer. Arquivo copiado ao `rpa-1` com o
atendente TJTO reiniciado; os outros robôs que usam o módulo pegam a correção quando reiniciarem.

Relogin seguinte: **aceito em 2 rodadas, R$ 0,04, 82 s**, grade alinhada; o 2º grau voltou em 4 s pelo SSO do tribunal.

| Fonte | Código | Veredito | Verificador | Tempo |
|---|---|---|---|---|
| `certidao_tjto_falencia_1g` | `90cc69fd` | Negativa, válida até 14/02/2027 | confirmou | 37 s |
| `certidao_tjto_execucao_fiscal_1g` | `3b35bada` | Negativa, válida até 14/02/2027 | confirmou | 30 s |
| `certidao_tjto_geral_1g` | `289a92cf` | Negativa, válida até 14/02/2027 | confirmou | 25 s |
| `certidao_tjto_geral_2g` | `628684e8` | Negativa, válida até 14/02/2027 | confirmou | 24 s |
| `certidao_tjto_tutela_curatela_1g` | `29bc66c5` | Negativa, válida até 14/02/2027 | confirmou | 27 s |

- Tutela falhou duas vezes antes (`Teto CDP Runtime.evaluate`, 160 s e 88 s). Passo a passo: o envio pede o nome
  (`cj_online_off`, consulta ao CNJ indisponível para essa competência) e a etapa do nome emitiu em 8,9 s (`896a804c`,
  sem PDF arquivado). Lentidão passageira do tribunal, não da modalidade.
- A 1ª Geral 2º recusou em 0 s ("sessão não está disponível"): o `status.json` passou de 180 s sem publicar enquanto o
  atendente estava preso na Tutela. Repetida, passou.
- Os PDFs trazem o CPF do alvo, a instância, "NÃO CONSTAM", as exclusões de acervo (PROJUDI, SPROC, SEEU) e nenhum
  solicitante. Originais em `assets-privados/smokes/tjto-20261216/`.

Reabertas para PF: as cinco saíram de `CONSULTAS_FONTES_PAUSADAS` (cópia em `/root/env-backup-20261216-tjto-reabre`),
`config:cache` em 15 contêineres, 11 workers com PID novo, `automatizar` nas cinco (`operacional/auto`).
