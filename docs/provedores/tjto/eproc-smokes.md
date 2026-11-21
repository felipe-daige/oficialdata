---
status: concluido
atualizado: 2026-10-19
owner: OficialData
tags: [provedor, tjto, eproc, processos, govbr]
---

# Smokes — TJTO eproc

Ledger append-only. Sem consulta à OAB do Felipe, sem InfoSimples, sem débito de cliente.

## 2026-10-05/06 — Fase 1

- Gov.br encadeado no Chrome existente `tjsp-eproc-processos`, consentimento autorizado pelo usuário; 2º reutilizou o SSO sem novo consentimento.
- CNPJ INSS `29.979.036/0001-40`: 1º **24.636** registros, 25 na página; 2º **142**, 25 na página; HTTP 200 JSON.
- Número 1º `0000001-02.2008.8.27.2742`: capa, partes e **94 eventos**, sequência 1–94.
- Número 2º `0000059-23.2025.8.27.2705`: Apelação Cível, relator MARCO ANTHONY STEVESON VILLAS BOAS, **1 evento**.
- Número do 1º no 2º: mensagem ambígua “não existe ou exige chave”; não é prova negativa.
- Solver na medição: reCAPTCHA v2 2Captcha; tentativas/valor ainda dependem de reconciliação, não declarar fatura fechada.
- Fixtures em `tests/Fixtures/Eproc/tjto_*`; originais e sonda v2 em `assets-privados/smokes/eproc-expansao-20261005/`.

## 2026-10-06 — ativação e workers

Gates TJTO ligados após regressão (64 testes/289 asserções). `config:cache` app + três workers + scheduler; `queue:restart`. PIDs anteriores `882389/882342/882517`, depois `928313/928288/928579`. Parser/normalização corrigidos depois com teste adicional (9 testes TJTO/26 asserções) e novo restart; conferir PIDs finais abaixo. Sem rota nova nem migration.

## 2026-10-06 — duração da sessão

Sonda inicial inválida: marcador lido antes da renderização. Sonda v2: 1º vivo às 03:47:11–04:01:32 UTC, caído às 04:03:34. Janela 14–16 min desde a reentrada observada, apesar de keep-alive 2min. Reentrada pelo broker recuperou 1º às 04:41 UTC sem login humano. 2º permaneceu vivo por cerca de duas horas após encadeamento; não medida a expiração final. Atendente tenta broker uma vez e retira grau da venda quando não autenticado.

## 2026-10-06 — primeiro smoke de produção

Via FonteRegistry + ProviderResolver, sem override de gate, portal ou sessão: número 2º sucesso, 1 processo, 1 evento, custo R$0 (`tjto-prod-segundo-processo-044010`). Smokes finais abaixo.


## 2026-10-06 — smokes finais pelo motor de produção

Sem override de gate, portal ou sessão, via FonteRegistry + ProviderResolver; sem débito de cliente.

| Entrada | Resposta | Prova privada |
|---|---|---|
| Número 1º `0000001-02.2008.8.27.2742` | sucesso, 1 ficha, 94 eventos, custo R$0 | `tjto-prod-primeiro-processo-044125` |
| CNPJ INSS 1º, página 1 | sucesso, **24.636 total**, 100 na página, primeira ficha 94 eventos; estimativa solver R$0,015 | `tjto-prod-primeiro-documento-044723` |
| Número 2º `0000059-23.2025.8.27.2705` | sucesso, 1 ficha, 1 evento, custo R$0 | `tjto-prod-segundo-processo-044736` |
| CNPJ INSS 2º, **página 2** | sucesso, **142 total**, 42 na página, primeiro `0016790-75.2026.8.27.2700`, 23 eventos; estimativa solver R$0,015 | `tjto-prod-segundo-documento-044956` |

Arquivados sob `assets-privados/smokes/eproc-expansao-20261005/`. A página 2 prova continuação com deslocamento 100, sem duplicar a primeira página. Truncamento da captura declarado separadamente do total; não há teto presumido de 100.

Durante homologação houve retries antes do solver por formulário ainda não inicializado e por heartbeat ainda ausente no início do atendente. Corrigida carga via `eproc.ajax.load` oficial, espera do iframe e reserva durante solver. Não converteram em negativa nem debitaram cliente. Valor R$0,015 é referência operacional do provider, não fatura reconciliada.

Regressão final: **65 testes / 291 asserções; reforço do normalizer TJTO: 9 testes / 30 asserções** em `tests/phpunit-eproc.xml`; Node **16 testes** da ponte/catálogo gov.br. Pint passou. Workers finais: `1023185/1023141/1023048`, diferentes dos PIDs anteriores. Sem rota nova, portanto sem route:cache necessário; sem migration. Chrome compartilhado e rpa-1 preservados.

## 2026-10-06 — Reconhecimento dos acervos fora do eproc

SPROC público HTTP200: busca nominal INSS, 119 cadastros de partes (primeira página 100); cadastro 1645185/CNPJ filial 29.979.036/0538-56 declara 209 processos. Ficha 2009.0005.5892-8/0 com 22 movimentos, sem CNJ, baixa por digitalização. Sem busca por OAB.

SEEU principal e integra HTTP405; Chrome honesto direto/residencial confirma captcha AWS. Dois vouchers AmazonTask aplicados, desafio persiste às 13:44 UTC; custo não reconciliado, zero débito de cliente/InfoSimples e sem resultado processual. SICAP: porta não localizada, hostname presumido sem DNS não é prova de extinção. Provas privadas em assets-privados/smokes/tjto-integral-20261006/. [Contrato e limites](eproc.md#tjto-além-do-eproc--fase-1-em-2026-10-06).

## 2026-10-09 — Religação do atendente após o incidente de CPU

Sem chamada paga e sem consulta de cliente. Atendente morto às 09:46 (`Network.enable timed out`);
6 abas órfãs dele fechadas por `/json/close` (listar 1º/2º e duas fichas); `cj_online_off` e
`paginaLogin`, de origem incerta, preservadas. Versão nova religada às 11:05 por `tjto-atendente.sh`:
keep-alive das 11:05:50 e 11:08:00 com **1º grau autenticado** (reentrada pelo broker) e **2º grau
"login humano necessário"**; em cada ciclo a aba de keep-alive abre e fecha, registro volta a `[]`.
Ensaio ponta a ponta em Chrome descartável (DNS do TJTO bloqueado): órfã do registro fechada na
partida, aba alheia congelada intocada, FICHA presa em "carregando" encerrada por timeout com a aba
fechada, SIGTERM sai com 0 e remove o `status.json`.

## 2026-10-15 — Verificação operacional dos dois graus

Leitura às 05:51:31 BRT de `/dados/app/private/rpa/tjto/status.json` no
`oficialdata-rpa-1`: `ts=2026-10-15T08:50:48.629Z`,
`graus={"1":true,"2":true}`. Heartbeat com aproximadamente 43 segundos de idade:
ambos os graus autenticados, superando a pendência de login registrada em 09/10.
Verificação somente de leitura, sem abrir abas, executar consulta de cliente ou chamada paga.
Não é nova homologação de resultados nem prova de duração da sessão.


### Arquivo histórico dos artefatos — 15/10/2026

Material preservado integralmente, com SHA-256 conferido, fora da pasta de ativos. Os registros de execução anteriores permanecem intactos. Caminhos atuais:

- `assets-privados/smokes/eproc-expansao-20261005` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/eproc-expansao-20261005`.
- `assets-privados/smokes/tjto-integral-20261006` → `storage/app/arquivo-assets-20261015/historico-referencia/smokes/tjto-integral-20261006`.

## 2026-10-19 — gate local de sessões/processos

Vigia ligado ao breaker conforme [ficha](README.md#sessões-e-processos-bloqueiam-a-venda--19102026). Testes isolados de vigia/breaker: 90 aprovados, 205 asserções, notificações simuladas. Preserva decisão manual, queda por voto e revenda. Sem consulta externa, emissão, solver, cobrança ou estorno; custo novo R$ 0. Valida bloqueio local, não homologação integral da origem.


## Infraestrutura central — 20/10/2026, retomada noturna

Duas abordagens sem consulta: navegação Chrome a entrada oficial (erro de rede1G, timeout2G) e fetch Node às raízes HTTPS (TimeoutError em10005/10001ms). Não prova queda global do tribunal. Sem alteração de sessão, credenciais, suspensão ou regras comerciais.
Contrato, limites e rollback: [serviço central](../../plataforma/rpa/contrato-sessoes.md). Sem emissão, solver, pagamento ou alteração comercial.


## 20/10 — Continuação de conectividade, sem consulta

TCP do container: eproc1/eproc2 em177.0.107.33 excederam6009/6006ms; www.tjto respondeu em7ms. HTTPS eproc1 direto do host excedeu5001ms. Sem inferir queda global ou contornar bloqueio. Suspensões preservadas.


## 21/10 — Comparação de rede independente

VPS: DNS local e1.1.1.1 concordam177.0.107.33; eproc1/eproc2 sem registroAAAA (ENODATA).
OUTPUT IPv4/IPv6 ACCEPT; rota via179.199.144.254/eth0; traceroute TCP sai da rede local
e alcança trânsito externo, sem resposta final até18saltos. Isso não identifica o responsável.
Nó próprio juris/Hetzner: TCP/TLS eproc1 e2 expiraram6502/6506ms; www.tjto completou
TLS1.3 em860ms. Sem HTTP de processo, login ou proxy. Falha impede avaliar certificado
TLS dos eproc: handshake não estabelecido. Não prova indisponibilidade global nem bloqueio
específico. Nenhuma alteração de DNS/firewall/rota/suspensão comercial.


## 2026-10-30 — TCP/TLS recuperados, autenticação pendente

Às02:02BRT, GET anônimo às raízes HTTPS eproc1/eproc2 pelo host devolveu302 em1,22/1,26s;
fetch Node no rpa-1 devolveu302 em1,20/0,31s para `/eprocV2_prod_1grau/` e
`/eprocV2_prod_2grau/`. Antigo timeout TCP não se reproduziu. Atendente existente
registra `login humano necessário` nos dois graus; heartbeat graus=false não representa
agora timeout de rede. Nenhuma consulta de processo/documento, login, solver ou emissão.
Nove certidões fora/manual confirmadas no banco; recuperação comercial não autorizada.
Causa da interrupção/retorno não determinada; sem promessa de estabilidade global.

## 2026-11-01 — classificação documental PF do kit

Dois graus eproc têm provas CNPJ/OAB/número nos registros examinados; positivo CPF não localizado. Sessão/acesso e gates próprios continuam independentes da prova histórica. SPROC histórico PJ e PDFs de certidões PF não homologam descoberta processual por CPF no eproc.

Referências: [contrato eproc](eproc.md) e [ledger](eproc-smokes.md). Revisão local; nenhuma nova chamada/consulta/emissão ou gasto. Preset PF não foi habilitado.

## 2026-11-16 — revalidação por CNPJ depois do relogin

Autorização do Felipe por chamada. `consulta:conferir-tribunal --permitir-paga`, CNPJ 29.979.036/0001-40 (INSS, controle local), sem lote e sem débito de saldo. 1º grau: `sucesso`, 25 linhas, 44 s. 2º grau: `sucesso`, 25 linhas, 88 s. Custo: reCAPTCHA v2 pelo 2Captcha, ~R$ 0,015 cada. Duas tentativas anteriores pararam antes do solver (chave do reCAPTCHA trocada na origem), R$ 0,00.
