---
status: em-andamento
atualizado: 2026-11-09
owner: OficialData
tags: [provedor, evidencias, trf6]
---

# TRF6 — provas e smokes

[Visão geral](README.md) · [Catálogo](catalogo-operacional.md)

## 2026-10-07 — organização, sem nova consulta

Foi verificada a presença das classes, providers e entradas comerciais. Não foi executada
consulta externa, emissão, protocolo ou débito. Essa verificação não é smoke do serviço.

Ledgers existentes, preservados com as entradas originais:

- [eproc-smokes](eproc-smokes.md).

## Novas medições

Acrescentar, sem reescrever entradas anteriores: data, operação e escopo, referência de evidência
privada, resultado, custo de origem/solver e limitações. Nunca salvar segredo ou sessão aqui.


## 2026-11-09 — eproc 1º grau PROVADO, e a causa da seca era nossa

Smoke autorizado pelo responsável, alvo próprio (CNPJ da OficialData e, quando PF, CPF do dono).

**O que estava acontecendo.** `trf6_eproc_processos` devolvia `retry` ("o eproc não respondeu ao
formulário") em toda corrida e não tinha UMA linha em `provedor_custos` no histórico inteiro.
Parecia borda do tribunal. Não era: a allowlist da ponte do Chrome honesto
(`docker/rpa/ferramentas/eproc-transporte-atendente.mjs`) não listava `eproc1g.trf6.jus.br`, então
`NavegadorTransporte::requisitar()` devolvia `null` e `EprocProvider::formulario()` virava `null`.
O `config/consultas.php` já declarava `navegador_honesto` para este grau por causa do F5/Shape — o
transporte estava declarado num lado e recusado no outro.

**Medido no caminho simples, para registrar a borda.** `GET` do formulário por HTTP com User-Agent
de Chrome: `200` com 7.489 bytes do desafio F5 (`window["bobcmn"]`, cookies `TSPD`, `DOSL7`), sem
`divInfraCaptcha`. O mesmo `GET` com User-Agent de `curl`: `200` com ~58 KB e `divInfraCaptcha` ×5.
Os dois nós do balanceador (`56.124.28.229`, `54.233.168.51`) se comportam igual — não é nó, é
regra de borda por identidade do cliente.

**Depois da correção, duas corridas:**

1. Relação por documento (CNPJ próprio): completou em `nao_encontrado` / `Negativa`. Alvo de outro
   estado, então isto prova a PORTA, não a cobertura.
2. Leitura por número no `6024237-62.2025.4.06.3800`: `sucesso`, 1 registro, `Positiva`, com classe
   (Execução Fiscal), vara, juiz, valor da ação, distribuição e **96 movimentações** — última do
   próprio dia da medição.

Custo: token de captcha por consulta (~R$ 0,015, `EPROC_CUSTO_CAPTCHA`). As duas corridas que
morreram no formulário ANTES da correção não gastaram token — o captcha nunca foi pedido.

Evidência privada: `assets-privados/conferencias/trf6_eproc_processos/`.

Limitação: a cobertura do acervo não foi medida aqui (um número e um CNPJ de fora do estado não são
censo). O que esta entrada homologa é a porta.

## 2026-11-01 — revisão das certidões PJ PJe/eproc

`CertidaoTrf6DiretaFonteBase`, filhas e leitores revisados. Textos reais de 28/09 e
RPA simulado em `CertidaoTrf3Trf6DiretaFonteTest` validam identidade/natureza e combinação
de portas: negativa exige ambas; porta ilegível não vira negativa. Prazo do código não é
validade documental. Não preencher pedido de análise manual por padrão. Sem emissão,
consulta/captcha/custo novo; eleitoral PF adiado.

## 2026-11-02 — revisão local de certidões PF, sem emissão

Cinco chaves cível/criminal/eleitoral, com caminhos alternativos. Própria consulta PJe e eproc: negativa exige ambos e positivo conhecido persiste diante de falha do outro. Revenda antiga é PJe, sem somar como cobertura integral. Eleitoral PF-only tem finalidade própria; prazo de autenticação de 90 dias não inventa validade da certidão.

Eleitoral PF com folhas PJe/eproc negativa declarada em 29/09/2026. Não promover essa prova às naturezas cível/criminal PF sem seus PDFs.

Referências: `CertidaoTrf6DiretaFonteBase`/`CertidaoTrf6EleitoralFonte` e [ledger](smokes.md). Métodos de contrato/params e caminho efetivo inspecionados localmente; nenhum HTTP, CPF novo, protocolo, emissão, solver, gasto ou ativação. Provas citadas são históricas, não smokes novos.

## 2026-11-22: prova das APIs de certidão por tribunal (OK do Felipe)

Emissão real no CNPJ da casa pelo `consulta:smoke-fonte --com-cadastro` (espelha o cadastro da Receita do lote), PDF conferido: CNPJ impresso e veredito no texto. Abre a API `/v1/consultas/certidao-...` correspondente (`config/api_tribunais.php`, chave `certidoes`).

| Chave | Resultado |
|---|---|
| `certidao_trf6_civel_direta` | negativa ("NÃO CONSTAM"), `17897014/2026` |
| `certidao_trf6_criminal_direta` | negativa ("NÃO CONSTAM"), `17897015/2026` |

O normalizado não traz `nada_consta` (só `status`); a doc da API o declara anulável.

Atualização 22/11/2026 (CPF do dono): `certidao_trf6_eleitoral` negativa ("NÃO CONSTAM"), PDF com o CPF; API `certidao-trf6-eleitoral` aberta.
