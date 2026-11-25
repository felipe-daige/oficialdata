---
status: em-andamento
atualizado: 2026-10-07
owner: OficialData
tags: [provedor, evidencias, trf3]
---

# TRF3 — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

As provas existentes permanecem nos contratos específicos deste diretório ou no ledger do
intermediário. Não há smoke positivo novo nesta reorganização; ausência de ledger próprio
não autoriza afirmar que o serviço nunca foi testado.

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.

## 2026-11-01 — revisão contratual das certidões PJ

`CertidaoTrf3DiretaFonte`/criminal, provider e leitor conferidos. Teste
`CertidaoTrf3Trf6DiretaFonteTest` referencia textos reais de 28/09: negativa própria e
positiva Mercado Livre (42 processos), mais criminal. PDF declara datas de início diferentes
para SP, MS e tribunal; não expandir o alcance por nome regional. Eleitoral PF adiado.
Sem consulta/emissão/custo novo ou comprovação de disponibilidade atual.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Cível/criminal/eleitoral são tipos distintos da região SP/MS; marcos históricos por seção/grau vêm do PDF. Revenda nominal está pausada no recorte e o resolver pode escolher a direta documental. Eleitoral é PF-only e atesta potencial de inelegibilidade, não ausência de qualquer processo/condenação.

Eleitoral PF negativa declarada na implementação de 29/09/2026. Essa prova não comprova PF cível/criminal, positivo ou carteira integral. Conferir artefato específico antes de ampliar homologação.

Referências: `CertidaoTrf3Fonte`/`CertidaoTrf3DiretaFonte`/`CertidaoTrf3EleitoralFonte` e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.

## 2026-11-15 — PJe consulta pública por documento, egresso de produção (R$ 0,00)

Frente: lacuna federal da busca processual nacional. Nenhuma fonte criada ou ligada.

- **Borda:** os hosts do PJe estão no Akamai e **seguram o TLS de cliente não navegador** — curl/Guzzle
  dão timeout sem byte, direto **e** pelo residencial. O Chrome honesto do `rpa-1` passa pelo datacenter.
- 🔴 `pje1g-consultapublica.trf3.jus.br` (a SPA 2.x medida em 19/09) responde `403` do nginx na raiz e no
  `env.js`, também com Chrome honesto + residencial. Corrige `plataforma/rpa/pje-consulta-publica-v2.md`.
- 🟢 **1º grau é PJe 1.x:** `pje1g.trf3.jus.br/pje/ConsultaPublica/listView.seam`, `executarReCaptcha(){ if (false) …}`,
  mesmo formulário do TJCE (`fPP:dpDec:documentoParte`, data de autuação). Pelo navegador: CNPJ do Banco do
  Brasil → 30 linhas com o aviso de corte, 19 s; CNPJ próprio → tabela vazia em 0,6 s.
- 🟢 **2º grau é PJe 2.x:** `pje2g.trf3.jus.br/pje/…` redireciona para `pje2g-consultapublica.trf3.jus.br`,
  `env.js` com `apiUrl: ''`. `GET /v1/processos?documento=…&size=300` pela aba: BB → 300 itens com o aviso
  "somente os 30 primeiros" (teto 300, como o TRF1), 29 s; CNPJ próprio → 0 em 0,1 s.

## 2026-11-15 — ponte do navegador honesto, 1º grau (R$ 0,00) — Akamai recusa em rajada

Fonte `trf3_pje_primeiro_grau` construída (portal `pje_legado.portais.trf3`, `via_navegador`) e ponte
`docker/rpa/ferramentas/pje-transporte-atendente.mjs` no `rpa-1`. **Nasce desligada** (`PJE_LEGADO_TRF3_HABILITADO`).

- Recon (uma aba): GET por navegação 200; POST da pesquisa por `fetch` dentro da aba → 30 linhas em 5 s;
  ficha por `fetch` 200; API do 2º grau por `fetch` 200.
- **Consulta real pela ponte, CNPJ do BB, até 12 fatias por `fetch`:** 3 fatias passaram (90 processos,
  146 s); a partir de ~25 s as seguintes deram `Failed to fetch` e depois **403 na própria página de
  entrada**. Aba nova logo depois: 200 numa leitura isolada, e 403 de novo na primeira consulta seguinte —
  já com a pesquisa feita por preenchimento + clique de mouse (versão "usuário" da ponte).
- Leitura: o Akamai tolera pouca coisa por sessão/IP. Testes parados para não insistir contra o bloqueio.
  Próximo passo é decisão, não tentativa: ritmo de uma pesquisa por consulta (sem divisão por data),
  outro egresso, ou canal oficial com o TRF3.

## 2026-11-15 (noite) — ritmo de usuário: LIGADO para CNPJ (R$ 0,00)

Ponte refeita para agir como usuário: GET por navegação, pesquisa com o rádio do tipo, valores no
formulário e clique no botão só com o A4J carregado (clique antes dele não envia nada). Portal com UMA
pesquisa por consulta (sem divisão por data) e trava de ritmo de 90 s no sistema inteiro.

| hora (SP) | consulta | resultado | tempo |
|---|---|---|---|
| 22:58 | CNPJ próprio | `nao_encontrado` (o TRF3 avisa "não encontrou nenhum processo"; agora lido como nada consta) | 6,8 s |
| 23:01 | por número (processo do BB) | `sucesso`, ficha com foro, vara, partes e 59 movimentos | 17 s |
| 23:04 | CNPJ do BB | `sucesso`, 30 com o aviso de corte, lista incompleta declarada | 17,9 s |
| 23:07 | CNPJ próprio, pela fonte registrada em produção | `nao_encontrado` | 7,6 s |

Nenhum 403 no ritmo de ~3 min. **CPF fica fora:** a ficha mascara CPF/CNPJ das partes
(`00.0XX.XXX/XXXX-XX`), então não há laço fechado possível; a busca por CPF funciona tecnicamente, mas
sem prova não entra na varredura. 2º grau (PJe 2.x) não construído.

## 2026-11-16 — 2º grau pela API PJe 2.x, pela ponte (R$ 0,00) — LIGADO para CNPJ

`trf3_pje_segundo_grau` (provider `pje_consulta_publica`, portal `trf3.segundo-grau` com `via_navegador`):
`GET /v1/processos` e a ficha (`dados`, `movimentacoes`, `poloAtivo`, `poloPassivo`, `documentos`) por `fetch`
na aba do Chrome honesto. `idProcesso` é base64 seguro para URL (aceito pela ponte). Uma busca por consulta
(`janela_recente: false`), uma ficha, 2 s entre chamadas e trava de 90 s entre consultas.

| hora (SP) | consulta | resultado | tempo |
|---|---|---|---|
| 03:25 | CNPJ próprio | `nao_encontrado` | 4,4 s |
| 03:27 | nº `0001730-66.1977.4.03.6100` | `sucesso`, 53 movimentos, gabinete do relator | 14,4 s |
| 03:30 | CNPJ do BB | `sucesso`, 300 (teto, lista incompleta), 1 ficha | 39,3 s |

Nenhum 403. Limite: o monitoramento não passa do 1º grau (PJe 1.x) para o 2º (2.x) do TRF3 — o roteador
só liga graus do mesmo provider. CPF fora (a ficha do 1º grau mascara; o 2º grau não foi provado).

## 2026-11-22: prova das APIs de certidão por tribunal (OK do Felipe)

Emissão real no CNPJ da casa pelo `consulta:smoke-fonte --com-cadastro` (espelha o cadastro da Receita do lote), PDF conferido: CNPJ impresso e veredito no texto. Abre a API `/v1/consultas/certidao-...` correspondente (`config/api_tribunais.php`, chave `certidoes`).

| Chave | Resultado |
|---|---|
| `certidao_trf3_direta` | negativa ("NÃO CONSTAM"), `2026/000008090154` |
| `certidao_trf3_criminal` | negativa ("NÃO CONSTAM"), `2026/000008090156` |

O normalizado não traz `nada_consta` (só `status`); a doc da API o declara anulável.

Atualização 22/11/2026 (CPF do dono): `certidao_trf3_eleitoral` negativa, PDF com o CPF; API `certidao-trf3-eleitoral` aberta.
