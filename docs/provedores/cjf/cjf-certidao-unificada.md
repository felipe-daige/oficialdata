---
status: concluido
atualizado: 2026-09-29
owner: OficialData
tags: [rpa, cjf, justica-federal, certidao, caminho-direto, custo-zero]
---

# CJF — Certidão Unificada da Justiça Federal por robô próprio

## Contexto

`certidao_trf` (cível) e `certidao_trf_criminal` saíam pela revenda InfoSimples
(`tribunal/trf/cert-unificada`). Ledger `provedor_custos` em 2026-09-27: **33 chamadas de 31/08 a
24/09, média R$ 0,228, máx R$ 0,24, total R$ 7,52** (a criminal não tem linha no ledger). A certidão
é **gratuita na origem** (Res. CNJ 121/10 e CJF 680/2020). Faz parte da ordem (1) da escada nova de
planos: tirar da revenda toda certidão inclusa.

## Estado atual

- [x] Fase 0 — recon grátis pelo bundle (2026-09-27)
- [x] Viabilidade medida do IP de produção (PJ, cível e criminal)
- [x] Robô `POST /cjf/certidao` (`docker/rpa/src/cjf/certidao.js`) + teste de helpers
- [x] Laravel: `RpaCjfProvider`, `CertidaoTrfDiretaFonteBase` + 2 filhas, par no `CaminhoDiretoResolver`
- [x] E2E do módulo em contêiner descartável da imagem do RPA (PDF no volume, 61 s com repedido)
- [x] **NO AR em 2026-09-28** pelo nó `rpa-cjf` (sem recriar o `rpa-1` — ver §Deploy); liberadas em
      `advocacia.fontes_publicas_liberadas`, `config:cache` em app/scheduler/workers, workers com PID novo
- [x] E2E pelo `RpaClient` do app-1 e fonte→provider→normalizar dentro do `worker-1`
- [x] Consulta real pelo `ProcessarConsultaJob`: lotes 782 (CNPJ, parcial → reconsulta recuperou TRF3) e 784 (CPF, 3 tipos em paralelo, 17 s, 5/5)
- [x] Pedido em paralelo das certidões do mesmo alvo (`AnteciparCertidoesCjf`) e trilha com resultado por TRF
- [ ] Commit (arquivos compartilhados com WIP de outras sessões — separar por hunk)
- [ ] TRF4 (e TRF2 no cível) não saem para CNPJ desde 27/09 à noite (CPF sai 5/5); reconsultas de 05:02 também falharam. Próximo: ver 28/09 17:03/18:39; se falhar, comparar com 1 smoke InfoSimples (R$ 0,24) no mesmo CNPJ — ela entregou TRF4 em 25/30 PJs
- [x] PF provada (CPF autorizado `08403652178`, 2026-09-28): cível, criminal e eleitoral, 5/5 regiões, 7–9 s
- [x] **Eleitoral** (`certidao_trf_eleitoral`, `tipo=ELE`) — fonte nova, sem gêmea paga, **só CPF** (CJF: `400` "Não é
      possível emitir uma certidão eleitoral para um CNPJ"). No catálogo e liberada
- [x] Resultado **por região** no bloco (`regioes`) e no card (tabela "Resultado por tribunal", badge `Parcial (n de 5)`)
- [x] Reconsulta automática das regiões faltantes (`ComplementarCertidaoCjfJob`: +30 min, +3 h, +12 h), juntando ao
      MESMO PDF (`orgaos` + `anexar_a` no robô). Provada no lote 782: TRF3 recuperado nas duas certidões

## Contrato (medido no bundle `main-es2015.2be12d0c3b7b27353f5b.js`)

Front `https://certidao-unificada.cjf.jus.br/#/solicitacao-certidao` (Angular). API
`https://certidao-unificada-backend.cjf.jus.br/api`:

| Verbo | Rota | O que é |
|---|---|---|
| GET | `/orgaos` | TRFs com `status` (`UP`/`UNKNOWN`) e `habilitado`. TRF-6 vem `UNKNOWN`/`false` |
| GET | `/certidoes/prazo-envio-resposta` | `{"prazoSegundos":21600}` — 6 h de prazo do e-mail |
| POST | `/certidoes` | corpo `{nomeSocial, cpfCnpj, tipo: CIV\|CRIM\|ELE, orgaos:[…], emailSolicitante}` + header `g-recaptcha-response` → `{id, dataHoraCriacao}` |
| GET | `/certidoes/{id}/sse/pdf` | SSE: **uma** mensagem `data:` = o PDF em base64 |
| GET | `/certidoes/validacao/{codigo}` | PDF da validação (exige header de reCAPTCHA no front) |

## Medições (2026-09-27, IP `179.199.144.223`, proxy do RPA desligado)

| Pergunta | Resposta |
|---|---|
| Captcha? | reCAPTCHA **v3**, sitekey `6LfB_HgsAAAAAIC6JQs3osYIuxfXfFJJpyb3DYv6`, mas **`enabled:!1` no front** — o header vai vazio e o backend aceita. R$ 0 de solver |
| Bloqueio de datacenter? | Não para o navegador. **Sim para HTTP puro:** borda F5 ASM. `curl` lê `/orgaos`; o POST com corpo real leva "Solicitação Rejeitada" (HTML com `200`), e após 3 recusas **o IP inteiro** passa a ser recusado por minutos, inclusive em GETs que passavam. Do Chrome do RPA, mesmo IP, `fetch` de dentro da página: 5/5 aceitos |
| PJ | ✅ Criminal (`63112970000107`, pedido 4404999/2026): **5/5 regiões NEGATIVA, PDF pelo SSE em 10 s**, 7 páginas. Cível (4404996 e 4405014/2026): **só TRF1/3/5** em 20–24 s; TRF2 e TRF4 "não foi possível gerar" nas duas vezes, e no repedido só delas o SSE não entregou em 28 s |
| PF | ⚠️ **Não testada** — sem CPF autorizado. Mesmo endpoint (o front só troca o validador). A fonte direta aceita só CNPJ; PF segue na revenda |
| Alvo com processos | Cível de `33000167000101` (4404988/2026): SSE sem PDF; o e-mail chegou em 24 s dizendo "não foi possível gerar" para os 5 TRFs, sem anexo |
| Latência | 10–24 s até o PDF; 17–61 s de ponta a ponta no robô (com o repedido) |
| E-mail | Sempre chega ao `emailSolicitante` (`nao-responda@cjf.jus.br`, assunto genérico), com a lista de regiões não geradas e o PDF quando houve. Corpo é parte `text/html` |
| SSE | Gateway corta com `504` aos 30 s; o front trata como "vai por e-mail" |

**Custo medido do caminho direto: R$ 0,00 de provedor por certidão** (sem captcha, sem proxy),
contra R$ 0,228 médio da revenda. O custo que sobra é o nó de RPA (uma aba de Chrome por 10–60 s).

## Desenho

- **RPA** (`cjf/certidao.js`, fila `captura`): abre o front, lê `/orgaos` e faz o POST por `fetch` de
  dentro da página; espera o SSE até 28 s. PDF sem alguma região → **um** repedido só das que
  faltaram, e `pdfunite` junta as partes. Sem PDF → `pdf:false` (não é falha). Devolve texto
  (`pdftotext`) e regiões; não decide veredito.
- **Laravel**: `RpaCjfProvider` (`rpa_cjf`) → `CertidaoTrfCivelDiretaFonte` (`certidao_trf_direta`) /
  `CertidaoTrfCriminalDiretaFonte` (`certidao_trf_criminal_direta`). Veredito por FOLHA de região:
  "NÃO CONSTAM" = negativa; "CONSTAM" = feito → Positiva; região ausente/ilegível →
  **INDETERMINADO** com as regiões nomeadas; classe do PDF diferente da pedida → INDETERMINADO.
  `pdf:false` → `EM_ANDAMENTO` e o motor abre o pedido por e-mail (`FonteEntregaEmail`), correlacionado
  pelo endereço de sistema do pedido — a família `certidao_trf*` do ingestor já casa as chaves diretas.
- **Troca**: ramo explícito em `CaminhoDiretoResolver::efetiva()` para `CertidaoTrfFonteBase`, com
  `pronta()` (liberação + RPA configurado) e alvo CNPJ. Preço = o da chave vendida.

## Deploy (2026-09-28)

🔴 **A imagem do `rpa-1` não foi construída deste working tree** — tem `src/pje/`, que a árvore não
tem, e 8 arquivos diferentes; a árvore tem `duc/` e `proxy-local.js` que ela não tem. Um
`docker compose build rpa` reverteria produção. E recriar o `rpa-1` mataria o Chrome do login humano
gov.br (keep-alive JUCEES/JUCEMG/CCC) e a sessão eproc.

Saída: imagem **delta** `rpa-20260928-cjf-amd64` = `FROM rpa-20260923-a-amostra-amd64` + `src/cjf/` +
o `servidor.js` DELA com a rota + `testes/cjf.test.js`, num serviço próprio `rpa-cjf` (compose, sem o
volume `rpa_estado`). O Laravel roteia `/cjf/*` para ele por `rpa.cjf.base_url`
(`RpaClient::baseUrlDe`). Quando o `rpa` for reconstruído com a rota, apagar o serviço e zerar
`RPA_CJF_BASE_URL`. Subir/recriar só ele: `docker compose --profile rpa up -d --no-deps rpa-cjf`.

⚠️ Desde 2026-09-29 a imagem do nó é `rpa-20260928-cjf-h-amd64`, que soma a certidão do MPF
(`src/mpf/`, [`mpf-certidao.md`](../mpf/mpf-certidao.md)) e as do TRF3/TRF6 (`src/trf3/`, `src/trf6/`,
[`trf3-trf6-certidao.md`](../../plataforma/rpa/trf3-trf6-certidao.md)). Rebuild do CJF parte dela, não da `f`.

Ajuste achado no delta: disparar o `fetch` assim que o Angular monta dava `Failed to fetch` (recusa do
F5 sem CORS). O robô agora espera a própria chamada do front a `/orgaos` responder.

## Resultado por região e reconsulta (2026-09-28)

O lote 782 (CNPJ próprio, 01:30) mostrou o problema: cível sem TRF2/3/4, criminal sem TRF3/4, e o
card dizia só "Indeterminada". Agora:

- Cada folha do PDF vira uma linha em `regioes` (`nada_consta` · `consta` · `nao_emitida` · `ilegivel`),
  com o número e o código de validação DAQUELA folha — depois da reconsulta o PDF junta dois pedidos.
- 🔴 **O TRF3 falta sem aviso**: no lote 782 ele não estava no PDF e o e-mail do CJF listava só TRF2/TRF4
  como falhos. Por isso a região faltante sai do PDF, nunca do e-mail.
- O repedido imediato saiu do robô (0 de 6). Quem insiste é o `ComplementarCertidaoCjfJob`, horas depois,
  sem custo para o cliente. Esgotadas as 3 tentativas, o card aponta o site do próprio TRF
  (`CertidaoTrfDiretaFonteBase::SITE_DO_TRF`, lido de `/orgaos`).
- Completou para veredito → registra em `certidoes` (vigência), o que INDETERMINADO não faz.
- PDF anterior fica em `comprovantes_anteriores` (comprovante não se apaga).
- **Folhas sempre TRF1 → TRF5** (`ordenarPorRegiao` no robô, imagem `rpa-20260928-cjf-c-amd64`): a reconsulta
  juntava a folha nova no fim. Página sem cabeçalho acompanha a folha anterior (continuação).
- **Vários números**: cada pedido ao CJF tem número próprio. O card mostra "Certidões nº: 4405094/2026
  (TRF1 e TRF5) · 4405115/2026 (TRF3)", e cada linha de TRF o número da sua folha.

## Latência (medida 2026-09-28, CPF, criminal)

| Etapa | Tempo | De quem |
|---|---|---|
| Abrir Chrome (só a 1ª vez; depois é reaproveitado) | ~1,3 s | nosso |
| Carregar o front do CJF | ~1,0 s | misto |
| POST do pedido | ~3,3 s | CJF |
| SSE até o PDF (TRFs respondendo) | 4–8 s | CJF |
| pdftotext + ordenação + gravação | <1 s | nosso |

Removidos na imagem `rpa-20260928-cjf-d-amd64`: a espera fixa de 1,5 s e a 2ª leitura de `/orgaos` (o
robô reaproveita a resposta que o próprio front leu) — ~1,8 s por certidão. Resultado: **10–14 s** de
ponta a ponta com navegador aquecido, ~80% do CJF. O que sobra de ganho é estrutural: as certidões do
mesmo alvo rodavam em sequência no job (cível + criminal + eleitoral ≈ 3 × 12 s).

**Paralelo (2026-09-28, imagem `rpa-20260928-cjf-e-amd64`):** medido direto no CJF, 3 tipos simultâneos
levam 9,7–10,5 s contra 20,3–24,6 s em sequência — ganho real, a origem não fica mais lenta. O robô
aceita `pedidos: [{tipo, email}]` e roda todos na mesma página (13,8 s para CPF com os 3; cada tipo
falha sozinho, ex.: eleitoral de CNPJ). No Laravel, `AnteciparCertidoesCjf` roda ANTES do laço do
`ProcessarConsultaJob` quando o alvo tem 2+ certidões do CJF liberadas e aplicáveis; o
`RpaCjfProvider` guarda as respostas (consumidas uma vez, válidas por 10 min) e o laço segue igual.
Qualquer falha → nada guardado, fontes uma a uma como antes. Reconsulta de região nunca usa o
antecipado. Testes: `tests/Unit/Advocacia/CertidaoTrfParaleloTest.php` (8).

## Gaps

- 🔴 **A revenda grava parcial como Negativa.** Nos 30 PDFs mais recentes arquivados de
  `certidao_trf`, 5 vieram sem uma região (TRF3 ×3, TRF4, TRF5) e os 5 estão como Negativa —
  `CertidaoTrfFonteBase::mapearSucesso()` trata região vazia como "ruído do unificado", e o e-mail do
  CJF desmente. A direta não repete isso; corrigir a vendida é decisão à parte (muda veredito de
  certidão já entregue).
- Positiva real não foi vista: a regra "CONSTAM sem NÃO" vem da redação da negativa, não de um PDF
  positivo. O alvo com processos testado não gerou certidão nenhuma pela internet.
- `reCAPTCHA enabled` é uma flag do lado deles: virou, o POST passa a falhar como `DESAFIO_ANTIBOT`
  (retry) e a saída é tirar as diretas da liberação.
- **TRF4 recusou em série na madrugada de 2026-09-28** (4405059/60/64/65: "não foi possível gerar", e-mail
  em 3 s) — nesses casos a certidão sai INDETERMINADO. O repedido só das regiões faltantes nunca
  ajudou em 5 tentativas; se continuar assim, trocar por RETRY do motor mais tarde.
- Parcial INDETERMINADO é cobrado como sucesso, como qualquer INDETERMINADO do motor hoje.

## Testes

- `docker/rpa/testes/cjf.test.js` — regiões, órgãos UP, recusa do F5 (5/5)
- `tests/Unit/Advocacia/CertidaoTrfDiretaFonteTest.php` — veredito sobre os textos reais
  (`tests/Fixtures/Cjf/`), resolver, registry, provider (16/16; mutação da regra de região faltante
  derruba 1)

## Log

- 2026-09-27 — recon, viabilidade do IP de produção, robô + fontes + resolver com gate desligado.
  4 pedidos reais ao CJF (R$ 0): 4404988, 4404996, 4404999, 4405014/2026.
- 2026-09-28 — no ar pelo nó `rpa-cjf` (imagem delta), liberadas as duas diretas. 5 pedidos a mais ao
  CJF (R$ 0): 4405059, 4405060, 4405064, 4405065, 4405066/2026.
- 2026-09-28 — PF + eleitoral provadas; resultado por região no card; reconsulta automática; imagem
  `rpa-20260928-cjf-b-amd64`. Lote 782 migrado ao formato novo e reconsultado (TRF3 recuperado;
  TRF2/TRF4 agendados). Pedidos ao CJF (R$ 0): 4405111–4405116/2026.
- 2026-09-28 — Lote 784 (CPF, cível + criminal + eleitoral): **17 s de ponta a ponta**, as 3 num pedido
  paralelo (16,3 s), 5/5 regiões nas três. Trilha do admin passa a mostrar o resultado por TRF e o
  desfecho `parcial` quando a chamada deu 200 mas alguma região não foi emitida.
- 2026-09-28 — Lote 786 (CNPJ Magazine Luiza): o CJF recusou o cível para os 5 TRFs por e-mail sem PDF em
  28 s (mesmo caso da Petrobras), e o pedido ficava 3 dias "em andamento". Agora o leitor de e-mail
  reconhece a recusa (só pelo sub-endereço do pedido), fecha na hora, devolve o que foi COBRADO (lote
  sem débito não devolve — nada se inventa) e o card mostra "Não emitida" com o site de cada TRF
  (`CertidaoPedidoService::naoEmitidaPelaOrigem`). Fonte excluída pela compra (eleitoral p/ CNPJ)
  aparece "Não se aplica" com o motivo, não "Não consultada".
