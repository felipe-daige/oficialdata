---
status: concluido
atualizado: 2026-10-07
owner: Felipe
tags: [provedor, sollos, cadin, relatorios, spec]
---

# Sollos — CADIN Nacional na vitrine e no R1 (spec para a sessão na nuvem)

> Contrato: [`README.md`](README.md) · catálogo: [`catalogo.md`](catalogo.md) · ledger:
> [`smokes.md`](smokes.md) (Fase A de 2026-10-07 no fim). Padrão a copiar: commit `a5414959`
> (`SollosProvider`, `FonteSollosBase`, `ProtestosFonte`, `ProtestosResumoFonte`).

## 0. Onde isto roda e o que NÃO fazer

Esta spec é para uma sessão **sem acesso à produção e sem token da Sollos**. Portanto:

- **Nenhuma chamada à API da Sollos.** O formato já foi medido e está nas fixtures
  `tests/Fixtures/Sollos/cadin_59_pj_positivo.json` e `cadin_52_pf_nada_consta.json` (respostas
  reais, reduzidas e sem dado pessoal).
- Nada de docker, `artisan config:cache`, restart de worker, deploy ou banco de produção — isso é
  feito depois, no servidor, por quem trouxer o PR.
- Testes: rodar com Pest. Os unitários de normalizer (`tests/Unit/...`) não precisam de banco. Os de
  `tests/Feature/` usam PostgreSQL (`RefreshDatabase`); se o ambiente não tiver Postgres, rode só os
  unitários e diga quais Feature ficaram sem rodar.
- Abrir PR para a branch de origem. **Não tocar na `main`.**

## 1. O que a Fase A provou (2026-10-07)

| Consulta | Veredito | Motivo |
|---|---|---|
| **CADIN Nacional** #52 (PF, `cpf`) / #59 (PJ, `cnpj`), R$ 0,19 | ✅ **construir** | Formato rico; achou R$ 1,1 mi de dívida ativa parcelada num CNPJ onde a nossa `pgfn_devedores` (dados abertos PGFN, posição 06/2026) diz Negativa |
| Veículos #139 | ❌ não construir | 0 veículos em 3 alvos com veículo conhecido — aguardando a Sollos |
| Processos nacional #103/#104 | ❌ não construir | 0 processos para o Banco do Brasil — aguardando a Sollos |

## 2. Formato do CADIN (medido)

Envelope Sollos padrão (`success`, `resultados`). Em `resultados.dados`:

```json
"divida_ativa": {
  "total": 1108735.45,
  "anm": 0, "bacen": 0, "bb": 0, "fgts": 0, "previdencia": 0, "sida": 1108735.45,
  "detalhes": [{
    "data_informacao": "30/09/2024",
    "valor": 1108735.45,
    "observacoes": "DEVEDOR:PRINCIPAL\nUF:AL\nUNIDADE RESPONSAVEL:5ª REGIÃO\nNUMERO_INSCRICAO:4342403846605\nSITUAÇÃO:Benefício Fiscal\nESTADO:ATIVA NAO AJUIZAVEL NEGOCIADA NO SISPAR\nORIGEM:R D Ativa - Simples Nacional\nEM JUIZO:NAO\n",
    "origem": "sida"
  }]
}
```

Nada consta: `total: 0`, todas as origens `0`, `detalhes: []`. Os valores vêm como número (não
string). A resposta real traz junto o cadastro completo (RFB + QSA no PJ; nome, nascimento, pais, RG,
endereço e telefones no PF) — **a fonte só grava a dívida** (minimização: o resto é dado pessoal de
terceiro que o card não promete).

`sida` = dívida ativa da União (PGFN). As outras origens são FGTS, Previdência, Banco do Brasil,
Bacen e ANM (Agência Nacional de Mineração).

## 3. Fonte nova `cadin_nacional`

`App\Services\Consultas\Fontes\Advocacia\CadinNacionalFonte extends FonteSollosBase implements
FonteSemComprovanteDaOrigem` — gêmea de `ProtestosResumoFonte`:

- `chave()` = `cadin_nacional`; `idConsulta('PF')` = `52`, `('PJ')` = `59` (via
  `consultas.providers.sollos.consultas.cadin_nacional_pf|pj`); params `cpf`/`cnpj` (padrão da base).
- `custoCreditos()` = `consultas.fontes.cadin_nacional` (0.19).
- `mapearSucesso($r)`: ler `$r['dados']['divida_ativa']`. Ausente → `INDETERMINADO` (não vender nada
  consta sobre silêncio). `total > 0` → `Positiva`; senão `Negativa`. Bloco:
  `status`, `nada_consta`, `total_registros` (= nº de `detalhes`), `valor_total` (`R$ 1.108.735,45`),
  `por_origem` (só as origens > 0, com rótulo: SIDA→"Dívida ativa da União (PGFN)", FGTS,
  Previdência, Banco do Brasil, Bacen, ANM), `registros` (um por `detalhes[]`: `origem` rotulada,
  `data_informacao`, `valor` em R$, e de `observacoes` extrair `inscricao` (NUMERO_INSCRICAO),
  `situacao` (SITUAÇÃO), `estado` (ESTADO), `em_juizo` (EM JUIZO), `uf`), `mensagem`.
- `colunasComprovante()`: origem, inscrição, situação, data, valor.
- Registrar no `AppServiceProvider` ao lado de `ProtestosResumoFonte`.

**Config** (copiar como `protestos_resumo` foi feito — `git show a5414959`):

| Arquivo | O quê |
|---|---|
| `config/consultas.php` | `providers.sollos.consultas.cadin_nacional_pf => '52'`, `..._pj => '59'`; `providers.sollos.precos` `'52' => 0.19, '59' => 0.19`; `fontes.cadin_nacional => 0.19`; `fonte_nome.cadin_nacional => 'Dívida ativa — CADIN Nacional (União, FGTS, Previdência)'`; `fonte_etapa.cadin_nacional => 'passivo'` |
| `config/advocacia.php` | `$fontesPublicasValidadas[] = 'cadin_nacional'`; `precos.cadin_nacional => 2.99`; `custo_provedor_tabela.cadin_nacional => 0.19`; esfera `federal`; descrição ("Dívidas inscritas em dívida ativa da União, do FGTS e da Previdência, com o número de cada inscrição e se está parcelada ou em juízo. Base agregada, não é certidão."); `tipos_pessoa` PF/PJ; palavras-chave; entrar na lista do grupo de passivo (ao lado de `pgfn_devedores`) |
| `config/orgaos.php` | `cadin_nacional => 'pgfn'` |
| `ResultadoDetalhePresenter` | incluir a chave nas listas onde `protestos_resumo` aparece (sigla `CADIN`, origem "A base nacional de dívida ativa", relação em lista) e rótulos das colunas novas: `origem`, `inscricao`, `situacao`, `estado`, `em_juizo`, `data_informacao`, `valor` (chave sem rótulo é descartada em silêncio) |

`sollos` já está em `advocacia.provedores_pagos` — não remover.

## 4. R1 Essencial

- `config/relatorios.php` → `composicao.dividas.PJ` e `.PF`: `['pgfn_devedores', 'cadin_nacional']`.
- `LeitorResultados::GRUPOS`: `cadin_nacional => 'divida'` (positivo acende amarelo pelo grupo).
- PDF (`resources/views/reports/relatorio/essencial.blade.php`, seção "Dívidas e protestos"): para
  `cadin_nacional` positivo, mostrar o total e o detalhe por origem. Quando `pgfn_devedores` der
  Negativa e o CADIN mostrar `sida > 0`, uma linha de aviso: "A base de dados abertos da PGFN não
  traz esta inscrição; o CADIN Nacional traz (pode estar parcelada)".
- Custo extra por relatório: R$ 0,19.

## 5. Testes mínimos

- Unit (`tests/Unit/Advocacia/CadinNacionalFonteTest.php`): slug PF/PJ; positivo da fixture →
  `Positiva`, `valor_total` `R$ 1.108.735,45`, `por_origem` só com SIDA, 1 registro com
  `inscricao` `4342403846605`, `estado` contendo `SISPAR`, `em_juizo` `NAO`; nada consta →
  `Negativa`; sem `divida_ativa` → `INDETERMINADO`; o bloco **não** contém nome, RG, telefone nem
  endereço.
- Feature: card renderiza no detalhe do resultado (`FontesNovasRenderizamCardTest`, dataset novo com
  a fixture positiva, esperando `4342403846605`); R1 compõe `cadin_nacional` nas dívidas
  (`ComposicaoEssencialTest`); semáforo amarelo com CADIN positivo.
- Pint nos arquivos tocados.

## 6. Ao terminar

- Atualizar `README.md` §7 desta pasta (fonte no ar), `catalogo.md`, `docs/produtos/relatorios/r1-pessoa-empresa.md`
  §14 (1 linha) e `docs/backlog.md` (1 linha).
- No PR, listar o que precisa ser feito no servidor: `config:cache` (www-data) em app, worker-1..3 e
  scheduler; `docker restart` dos três workers; conferir `chavesDisponiveis()` contém `cadin_nacional`;
  um smoke pago `consulta:smoke-fonte cadin_nacional --cnpj=06007841000107` (R$ 0,19); validação
  visual do card (claro/escuro, desktop/celular).
