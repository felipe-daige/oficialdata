---
status: em-andamento
atualizado: 2026-09-29
owner: Felipe
tags: [produtos, monitoramento-processos, vigilancia, consulta, card]
---

# Monitorar a partir do card da consulta

> Pedido do dono em 2026-09-29, a partir do lote 795 (contas irregulares do TCU listando processos).
> Implementado em 2026-09-29 (ver "Como ficou"). Falta a conferência visual do modal no navegador.

## Contexto

Vários cards de resultado já **listam processos** (CNI e contas irregulares do TCU, STJ direta,
CEAT/TRT, certidões de TJ, TRF...), mas nenhum deles oferece acompanhar o que listou. O único atalho
existente é o botão **"Monitorar processos encontrados"** em
`resources/views/autenticado/consulta/partials/_resultado-acoes.blade.php`, que só aparece em lote de
**pesquisa processual** (`ConsultaController::loteTemPesquisaProcessual` →
`ResultadoDetalhePresenter::ehPesquisaProcessual`) e leva a `/app/processos/busca/{lote}`.

O pedido: **um botão "Monitorar" em cada processo listado num card**, que descobre sozinho o que é
possível — monitorar AQUELE processo e/ou vigiar o CPF/CNPJ do alvo no tribunal — perguntando às
fontes que existem **hoje**, para que fonte nova entre na oferta sem código novo.

## O que já existe (verificado no código em 2026-09-29)

| Peça | Onde | O que dá |
|---|---|---|
| Cobertura derivada do registry | `App\Services\Monitoramento\TribunalRouter` | mapa `J.TR → fonte` montado varrendo `FonteProcessual` no `FonteRegistry` — **sem lista fixa**; fonte nova registrada no `AppServiceProvider` já passa a cobrir |
| Processo coberto? | `TribunalRouter::cobre()` / `motivoNaoCobre()` | veredito por número CNJ (+ grau) |
| Documento coberto no tribunal? | `TribunalRouter::cobreDestinoPorDocumento($tribunal, $grau)` | se a vigilância por CPF/CNPJ roda ali |
| Prévia do processo | `POST /app/processos/verificar-cobertura` (`ProcessosController::verificarCobertura`) | `coberto`, `motivo`, `preco_verificacao`, `preco_inicial`, `ja_monitorado`, `processo_id`, `tribunal`, `portal_oficial_url` |
| Ligar processo | `POST /app/processos/monitorar` (`numero`, `cliente_id?`, `participante_id?`, `periodo?`, `preco_confirmado`) | refaz a prévia e recusa se o preço mudou |
| Tribunal do número | `Processo::tribunalDoNumero()`, `Processo::normalizarNumero()`, `Processo::formatarNumero()` | parse CNJ |
| Vigilância de partes | `POST /app/vigilancia` (`alvo = participante:ID\|cliente:ID`, `tribunal`, `grau?`, `frequencia_dias?`) + `VigilanciaPartes::precos()/precoMensal()` | processos NOVOS do documento no tribunal |

## Desenho aprovado

1. **Onde:** em cada linha de processo das `listas` de um card (hoje montadas em
   `ResultadoDetalhePresenter::blocoConsultaPublica` como STRING — `"Processo: X · Acórdão: …"`).
   O presenter passa a entregar também o **número CNJ detectado** da linha (campo estruturado ao lado
   do texto), e a view desenha o botão só quando há número.
2. **Um endpoint de prévia só** (novo, GET/POST leve, não cobra): recebe `numero` + o alvo do
   resultado (`participante_id`/`cliente_id`, que o card conhece) e devolve as OPÇÕES:
   - `processo`: o que `verificarCobertura` já devolve (reusar, não duplicar);
   - `vigilancia`: `cobreDestinoPorDocumento(tribunal, grau)` + preço mensal de `VigilanciaPartes`
     + se já existe vigilância ativa daquele alvo naquele tribunal.
3. **Modal** com só as opções reais, lado a lado (**decisão 2026-09-29: as duas JUNTAS**, não a
   vigilância só como plano B — é ela que avisa de processo NOVO):
   - *Monitorar este processo* — preço antes do clique;
   - *Vigiar este CPF/CNPJ no {tribunal}* — preço mensal e cadência;
   - *Já monitorado* → link para `/app/processos/{id}`;
   - *Ainda não cobrimos este tribunal* → link `portal_oficial_url` (sem `data-link`: rota externa).
4. **Confirmar = rotas existentes** (`/app/processos/monitorar` e `/app/vigilancia`), com
   `preco_confirmado`. Nenhum caminho novo de cobrança.

## Como ficou (2026-09-29)

| Peça | Onde |
|---|---|
| Número CNJ no texto, com **dígito verificador** (mod 97) | `App\Support\Monitoramento\NumeroCnj::extrair()` — 20 dígitos que não fecham o DV (matrícula, protocolo) e número do TCU não viram botão |
| Número estruturado por linha | `ResultadoDetalhePresenter::comProcessosMonitoraveis()` — passo FINAL do `blocos()`, não por construtor: `listas[i].processos[j] = {numero, numero_formatado, resultado_id}` (esparso, alinhado a `linhas`). Toda fonte que lista processo ganha o botão sem código novo |
| Botões | **"Cotar monitoramento processual"** por linha com processo (`_registro-acoes.blade.php`, recebe `processoRegistro`) e **"Cotar monitoramento de partes"** UMA vez por lista (`detalhe-blocos`, `vigilancia_resultado_id`) — a vigilância é do alvo, não da linha. `onclick` inline; cada um abre só a sua oferta |
| Processo fora do CNJ | `NumeroCnj::rotulado()` lê o campo `Processo:` (TCU `015.398/2002-5`): a linha ganha o botão com `cnj: false`, e a prévia responde "ainda não acompanhamos esse órgão". Decisão do dono em 2026-09-29, a partir do lote 795 — sem isso o card do TCU ficava sem saída nenhuma |
| Prévia | `POST /app/processos/opcoes-do-card` (`ProcessosController::opcoesDoCard`) — `numero` + `resultado_id`; alvo lido do resultado com posse no WHERE (404 se alheio). `numero` opcional (atalho de partes). `processo` = a própria resposta de `verificarCobertura`; `vigilancia.destinos` = TODOS os pares tribunal × instância de `coberturaPorDocumento()`, cada um com `precoMensal` da cadência padrão e `ja_ativa`; `sugerido` = o tribunal do processo (1º grau) quando está entre eles |
| Modal | `public/js/monitorar-do-card.js`, carregado no LAYOUT (o card também chega por AJAX em perfil/clearance/EFD) — esqueleto do `modal-painel`, as duas opções lado a lado |
| Confirmação | `/app/processos/monitorar` e `/app/vigilancia`, ambos com `preco_confirmado`. **A vigilância passou a aceitar `preco_confirmado`** (opcional; a tela de vigilância não manda) e devolve 409 quando o preço mudou |
| Pedir cobertura | `suporte_url` da prévia: WhatsApp **comercial** (`support.comercial_whatsapp_url` — pedido de cobertura não é defeito, `config/support.php`) com o pedido já escrito (processo, órgão, parte). Aparece no processo não coberto e no rodapé da vigilância. O pedido é o sinal de qual tribunal abrir primeiro |
| Ficha do processo | Topo do modal processual, COM ou SEM cobertura: `identificacao` da prévia (`NumeroCnj::identificar` — CNJ: justiça, tribunal, estado, ano, unidade de origem; TCU: órgão, natureza, ano) + `campos` da própria linha (`ResultadoDetalhePresenter::camposDaLinha`: UF, município, classe, vara…, até 8, via `data-campos`) |
| Testes | `tests/Feature/Monitoramento/MonitorarDoCardTest.php` (13) |

- Grau: o número CNJ não diz a instância. A prévia e a vigilância usam 1º grau, como `TribunalRouter::resolver()`.
- Medido em prod (leitura, 2026-09-29): botão aparece em TJMG eproc, TJSP e-SAJ, TJMS e-SAJ e CEAT/TRT; no TRT não há `sugerido` e a tela avisa que ali não se vigia por documento. Lote 795 (TCU): processual explica o órgão, partes oferece 25 destinos.

## Fora de escopo / depois

- **Processos do TCU** (`015.398/2002-5`) não são CNJ: `tribunalDoNumero()` devolve `null` e o botão
  mostra "ainda não cobrimos". Monitorar TCU exige uma origem nova (o `linkAcompanhamentoProcesso`
  do `conecta-tcu` vem na lista pública — fazer reconhecimento R$ 0 antes). Quando existir, o parse
  de número precisa reconhecer o formato TCU; o resto do botão não muda.
- Seleção múltipla dentro do card: continua sendo papel de `/app/processos/busca/{lote}`.

## Armadilhas conhecidas (ler antes de codar)

- 🔴 `blocoConsultaPublica` descarta chave sem rótulo; a linha hoje é texto — não fazer regex no
  Blade, o número sai ESTRUTURADO do presenter.
- 🔴 Preço exibido tem de ser o que cobra (`preco_confirmado` já trava divergência).
- 🔴 Alvo da vigilância é `participante:ID|cliente:ID` — ler do resultado, nunca do payload do
  cliente sem conferir dono (`ResolveAccountContext`: ator × dono).
- Botão/badge seguem o DS DANFE (cor por `style` hex, nunca classe Tailwind de cor em badge).
- Link para rota pública/externa sem `data-link` (`docs/plataforma/spa.md`).
- Listener JS novo registra cleanup em `window._cleanupFunctions` (SPA).

## Testes planejados

- Presenter: linha com CNJ expõe o número; linha TCU não expõe.
- Prévia: tribunal coberto × não coberto × já monitorado × vigilância ativa; fonte processual
  registrada em teste passa a aparecer SEM mudar código do botão (prova do "futuro").
- Confirmação reaproveita as rotas e respeita `preco_confirmado`.

## Log

- **2026-09-29** — Spec criada (pedido do dono sobre o lote 795). Decisão: modal mostra processo e
  vigilância juntos.
- **2026-09-29** — Implementado (presenter, prévia, botão, modal, `preco_confirmado` na vigilância).
  11 testes verdes. Pendente: conferência visual do modal no navegador.
- **2026-09-29** — Dois botões ("Cotar monitoramento processual" por linha, "Cotar monitoramento de
  partes" por lista), processo não-CNJ (TCU) também ganha botão, vigilância escolhe entre todos os
  tribunais cobertos por documento. 13 testes.
- **2026-09-29** — Botão "Pedir cobertura ao suporte" (WhatsApp comercial, mensagem pronta) onde não
  cobrimos: o que falta pode ser aberto sob demanda.
- **2026-09-29** — Ficha do processo no modal (justiça, tribunal, estado, ano + campos da linha),
  exibida mesmo sem cobertura.
- **2026-09-29** — Modal redesenhado com CSS próprio por token (dark mode): bottom sheet no celular
  com ação fixa no rodapé, pílula de status, ficha em grade, preço em destaque. Linha da certidão do
  TRF3 passa a sair rotulada (Classe · Situação · Juízo · Posição da parte), inclusive nas já gravadas.
- **2026-09-29** — Carregamento visível: spinner + esqueleto com a forma do resultado enquanto a
  prévia calcula (aviso após 6 s), e spinner no botão de confirmar enquanto liga/assina.
- **2026-09-29** — Prévia de 1,4 s para ~0,25 s: dono da conta e assinatura carregados uma vez antes
  de precificar os ~25 destinos (eram ~750 queries repetidas, agora ~100). Preços idênticos.
