---
status: pendente
atualizado: 2026-08-15
owner: OficialData
tags: [produtos, importacao-xml, modelagem]
---

# Modelagem do Acervo XML — schema-alvo

> 🔴 **NADA DESTE SCHEMA EXISTE — conferido no banco em 2026-08-15.** O doc declara a Fase 2 como
> `✅ 2026-05-05`, com cinco tabelas novas, rename de coluna, models e "suíte core 39/39 verde".
> Medido contra `pg_tables` e o repositório:
>
> | O doc declara entregue | Banco / repositório hoje |
> |---|---|
> | `xml_nfe_detalhes` (1:1) | **não existe** |
> | `xml_nfe_referencias`, `xml_nfe_duplicatas`, `xml_nfe_pagamentos`, `xml_nfe_volumes` | **não existem** |
> | rename `xml_notas_itens` → `xml_nfe_itens` | **não aconteceu** — a tabela ainda se chama `xml_notas_itens` (20 linhas) |
> | models novos | só `XmlNota`, `XmlNotaItem`, `XmlImportacao` |
> | `BackfillXmlItensCommand` estendido | o comando **nunca existiu** |
> | `XmlNfeDetalhesSchemaTest` (6 testes) | arquivo inexistente |
>
> Nenhuma migration menciona `xml_nfe`. O acervo XML em produção continua no schema anterior
> (`xml_notas` + `xml_notas_itens` + `payload` jsonb), que é o descrito em
> [`README.md`](README.md).
>
> **Este arquivo vale como DESENHO**, não como registro de entrega. As fases 3a/3b, além disso,
> dependiam do n8n, que saiu do produto em 2026-07-23 — se o schema tipado for retomado, o parser
> é Laravel (`NfeXmlParser`).
>
> **Status original:** desenho aprovado em 2026-05-05. **Plano B** vigente: NF-e é refatorado e tipado agora; **CT-e e NFS-e ficam adiados** até termos sample real e decisão de produto.

> **Decisão estrutural (vs proposta antiga do codex):** schema **único de cabeçalho** + **detalhes tipados 1:1 por tipo** + **tabelas filhas** pros grupos repetitivos. Sem jsonb genérico (`payload` mistureba) na operação — só como `payload_bruto` opt-in pra auditoria.

## Por que Plano B

| Tipo | Sample real | Decisão |
|---|---|---|
| NF-e | sim — 10 NF-e em `storage/app/arquivo-assets-20261015/historico-referencia/amostras-fiscais/documentos-fiscais/SPED/XML/` | **implementar agora** |
| CT-e | não há ZIP de teste; só JSON normalizado do clearance (`XmlNotaSefazCteAdapter`, n8n CT-e) | **pausar** — esperar sample antes de modelar |
| NFS-e | nada — módulo desabilitado no menu, layout municipal heterogêneo, padrão nacional ainda em transição | **pausar** — pendente sample + decisão de produto |

Modelar CT-e e NFS-e sem sample é o erro do codex original. Schemas detalhe ficam em **stub explícito com checklist do que precisa chegar** pra desbloquear.

## Arquitetura final

```
xml_notas                       — cabeçalho comum aos 3 tipos (1 linha por documento)
├── xml_nfe_detalhes            — 1:1 onde tipo='NFE'  ✅ a implementar agora
│   ├── xml_nfe_itens           — rename de xml_notas_itens
│   ├── xml_nfe_referencias     — NFref[]
│   ├── xml_nfe_duplicatas      — cobr.dup[]
│   ├── xml_nfe_pagamentos      — pag.detPag[]
│   └── xml_nfe_volumes         — transp.vol[]
├── xml_cte_detalhes            ⏸️ adiado — ver "Pendências CT-e"
└── xml_nfse_detalhes           ⏸️ adiado — ver "Pendências NFS-e"
```

## `xml_notas` — cabeçalho final (refatorado)

Vale pros 3 tipos. Plano B faz a refatoração do cabeçalho **agora**, mesmo CT-e e NFS-e ainda não tendo detalhes — assim o schema do header está estável quando os detalhes chegarem.

### Renomeações (vs schema atual)

- `nfe_id` → `chave_acesso`
- `emit_cnpj` → `emit_documento` (aceita CNPJ ou CPF zero-padded)
- `dest_cnpj` → `dest_documento` (idem)
- `numero_nota` (integer) → `numero_documento` (bigint)
- `serie` (smallint) → `serie` (varchar 5)
- `tipo_nota` (smallint 0/1) → `tipo_operacao` (varchar 7 — 'entrada'/'saida', alinhado com `efd_notas`)

### Colunas mantidas

`id`, `user_id`, `cliente_id`, `importacao_xml_id`, `tipo_documento`, `origem`, `data_emissao`, `natureza_operacao`, `valor_total`, `finalidade`, `chave_referenciada`, `emit_razao_social`, `emit_uf`, `emit_participante_id`, `emit_cliente_id`, `dest_razao_social`, `dest_uf`, `dest_participante_id`, `dest_cliente_id`, `icms_valor`, `icms_st_valor`, `pis_valor`, `cofins_valor`, `ipi_valor`, `tributos_total`, `validacao`, `consulta_lote_id`, `situacao_sefaz`, `verificado_sefaz_em`, `divergencia_severidade`, `divergencia_count`, `divergencia_resumo`, `comparado_em`, `created_at`, `updated_at`.

### Colunas novas

```sql
modelo                       varchar(8)   NOT NULL    -- '55','57','NFSE','NFSE_NAC'
id_alternativo               varchar(60)              -- pra NFS-e sem chave de 44 dígitos (RPS+município)
ambiente                     varchar(1)               -- '1'=produção, '2'=homologação
versao_layout                varchar(10)              -- 4.00 etc.
data_competencia             date                     -- NFS-e (NFe/CTe podem usar data_emissao::date)
municipio_fato_gerador_ibge  varchar(7)
valor_desconto               numeric(15,2)

emit_municipio_ibge          varchar(7)
emit_ie                      varchar(20)
emit_im                      varchar(20)

dest_municipio_ibge          varchar(7)
dest_ie                      varchar(20)
dest_im                      varchar(20)

valor_iss                    numeric(15,2)            -- NFS-e
valor_iss_retido             numeric(15,2)            -- NFS-e

protocolo_autorizacao        varchar(20)
data_autorizacao             timestamptz
status_autorizacao           varchar(4)               -- cStat (100=autorizado, 101=cancelado, 110=denegado, etc.)
motivo_autorizacao           varchar(255)             -- xMotivo

payload_bruto                jsonb                    -- opt-in, sem Signature (decisão pendente — ver abaixo)
```

### Colunas removidas

- `payload` jsonb genérico — substituído por colunas tipadas + `payload_bruto` opt-in.

### Decisões em aberto que afetam o cabeçalho

1. **Endereços (emit_endereco / dest_endereco) em coluna ou em jsonb?**
   - Hoje propus jsonb (estrutura singular, ninguém filtra por bairro).
   - Se quiser tipar (logradouro/numero/complemento/bairro/CEP/fone), são +6 colunas em emit + 6 em dest.
   - **Você decide.** Default deste doc: jsonb dentro de `xml_nfe_detalhes` (não no header, pra não inflar a tabela mais consultada).

2. **`payload_bruto` é obrigatório, opt-in ou descartado?**
   - Opt-in (default sugerido): grava só quando o user pediu auditoria/replay; senão null.
   - Obrigatório: ~30KB extra por linha (sem Signature). 1M de notas = 30GB.
   - Descartado: simples, mas perde rede de segurança pra reprocessar bug do parser.
   - **Você decide.**

## `xml_nfe_detalhes` — schema canônico

```sql
CREATE TABLE xml_nfe_detalhes (
    xml_nota_id              bigint PRIMARY KEY REFERENCES xml_notas(id) ON DELETE CASCADE,

    -- ide complementar (cabeçalho não cobre)
    cnf                      varchar(8)  NOT NULL,
    cdv                      varchar(1)  NOT NULL,
    id_destino               smallint    NOT NULL,         -- 1=interna, 2=interestadual, 3=exterior
    indicador_consumidor_final smallint  NOT NULL,
    indicador_presenca       smallint    NOT NULL,
    indicador_intermediador  smallint,                     -- NFCe
    processo_emissao         varchar(1)  NOT NULL,
    versao_processo          varchar(20),
    tipo_impressao           smallint    NOT NULL,
    tipo_emissao             smallint    NOT NULL,
    data_saida_entrada       timestamptz,                  -- ide.dhSaiEnt

    -- emit complementar
    emit_xfant               varchar(60),
    emit_crt                 smallint,                     -- 1=Simples, 2=Simples excesso, 3=Normal
    emit_cnae                varchar(7),
    emit_endereco            jsonb,                        -- decisão pendente: tipar ou jsonb

    -- dest complementar
    dest_ind_ie_destinatario smallint,
    dest_endereco            jsonb,
    dest_email               varchar(120),

    -- transporte (singular)
    modalidade_frete         smallint,
    transportadora_documento varchar(14),
    transportadora_nome      varchar(120),
    transportadora_ie        varchar(20),
    transportadora_endereco  jsonb,
    transportadora_uf        varchar(2),
    transportadora_municipio_ibge varchar(7),
    placa_veiculo            varchar(8),
    placa_uf                 varchar(2),
    rntc                     varchar(20),

    -- cobrança fatura (singular; dup[] em tabela filha)
    fatura_numero            varchar(60),
    fatura_valor_original    numeric(15,2),
    fatura_valor_desconto    numeric(15,2),
    fatura_valor_liquido     numeric(15,2),

    -- pagamento (vTroco singular; detPag[] em tabela filha)
    valor_troco              numeric(15,2),

    -- info adicional
    info_adic_fisco          text,
    info_adic_contribuinte   text,

    -- responsável técnico
    resp_tec_documento       varchar(14),
    resp_tec_contato         varchar(60),
    resp_tec_email           varchar(120),
    resp_tec_telefone        varchar(20),
    resp_tec_id_csrt         varchar(36),

    -- exportação
    uf_saida_pais            varchar(2),
    local_exportacao         varchar(60),
    local_despacho           varchar(60),

    -- compras
    nota_empenho             varchar(22),
    pedido_compra            varchar(60),
    contrato_compra          varchar(60),

    -- exóticos: cana, agropecuária, observações fiscais raras
    extras                   jsonb,

    created_at               timestamptz NOT NULL DEFAULT now(),
    updated_at               timestamptz NOT NULL DEFAULT now()
);
```

### Tabelas filhas NF-e

```sql
CREATE TABLE xml_nfe_referencias (
    id              bigserial PRIMARY KEY,
    xml_nota_id     bigint NOT NULL REFERENCES xml_notas(id) ON DELETE CASCADE,
    user_id         bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    tipo_referencia varchar(10) NOT NULL,           -- 'NFE'|'CTE'|'NF'|'NFP'|'ECF'
    chave_referenciada varchar(44),
    refnf_uf        varchar(2),
    refnf_anomes    varchar(4),
    refnf_documento varchar(14),
    refnf_modelo    varchar(2),
    refnf_serie     varchar(3),
    refnf_numero    varchar(9),
    metadados       jsonb                            -- refECF/refNFP raros
);
CREATE INDEX ON xml_nfe_referencias (chave_referenciada);

CREATE TABLE xml_nfe_duplicatas (
    id              bigserial PRIMARY KEY,
    xml_nota_id     bigint NOT NULL REFERENCES xml_notas(id) ON DELETE CASCADE,
    user_id         bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    numero          varchar(60) NOT NULL,
    data_vencimento date NOT NULL,
    valor           numeric(15,2) NOT NULL,
    UNIQUE (xml_nota_id, numero)
);

CREATE TABLE xml_nfe_pagamentos (
    id                    bigserial PRIMARY KEY,
    xml_nota_id           bigint NOT NULL REFERENCES xml_notas(id) ON DELETE CASCADE,
    user_id               bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    indicador_pagamento   smallint,                  -- 0=vista, 1=prazo
    forma_pagamento       varchar(2) NOT NULL,       -- 01..99 conforme tabela tPag
    valor                 numeric(15,2) NOT NULL,
    card_tipo_integracao  smallint,
    card_cnpj_credenciadora varchar(14),
    card_bandeira         smallint,
    card_autorizacao      varchar(20)
);

CREATE TABLE xml_nfe_volumes (
    id              bigserial PRIMARY KEY,
    xml_nota_id     bigint NOT NULL REFERENCES xml_notas(id) ON DELETE CASCADE,
    user_id         bigint NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    quantidade      integer,
    especie         varchar(60),
    marca           varchar(60),
    numeracao       varchar(60),
    peso_liquido    numeric(15,3),
    peso_bruto      numeric(15,3)
);
```

### Itens NF-e — rename `xml_notas_itens` → `xml_nfe_itens`

Schema fica como está, com 1 ajuste cosmético: `cfop` volta a ser `NOT NULL` (já que CT-e/NFS-e não usam essa tabela). Refletir o rename em `XmlNotaItem` (model), `BackfillXmlItensCommand`, `NotaItemUnificadoService`, testes.

## Pendências CT-e — checklist pra desbloquear

> Esta seção é **a memória externa do que pedir** quando for hora de tipar CT-e.

### Sample que precisamos obter

- [ ] **ZIP com 5–10 CT-e modal rodoviário** (modal `01`) — caso mais comum, ~80% do volume real.
- [ ] **Pelo menos 1 CT-e de cada outro modal** — aéreo (02), aquaviário (03), ferroviário (04), dutoviário (05), multimodal (06). Modais 02/05 são raros mas têm schema próprio que precisamos validar.
- [ ] **1 CT-e de cada `tipo_servico`** — Normal (0), Subcontratação (1), Redespacho (2), Redespacho Intermediário (3), Multimodal (4).
- [ ] **1 CT-e Complementar (`tpCTe=1`)** e **1 CT-e de Anulação (`tpCTe=2`)** — pra validar `chave_referenciada` e fluxo de complementação.
- [ ] **CT-e com tomador 4 (`toma4`)** e CT-e com tomador 0–3 (`toma3`) — testa o branch de tomador externo vs derivado.

### Decisões de produto pendentes

- [ ] Como fica a relação **CT-e ↔ NF-e transportada**? Quando o n8n parsear `infNFe[]` em `xml_cte_documentos_referenciados`, queremos cruzar automaticamente com `xml_notas` por chave (mostrar "CT-e #X transportou as NF-e A, B, C que estão na minha base")?
- [ ] **Modal-específico** (`<rodo>`, `<aereo>`, `<aquav>`, etc.) tipamos cada um em tabela própria, ou ficam em jsonb dentro de `xml_cte_detalhes.modal_dados` até virar feature concreta?
- [ ] **Tomador derivado vs explícito.** Quando `tomador_tipo` é 0–3, o tomador é uma das outras partes (rem/exped/receb/dest). Replicamos os campos `tomador_*` na tabela detalhe ou só persistimos `tomador_tipo` e a UI deriva?

### O que reaproveitar quando chegar

- `app/Services/Clearance/Comparacao/Adapters/XmlNotaSefazCteAdapter.php` — adapter que já lê CT-e do clearance (formato InfoSimples).
- ~~`docs/clearance/n8n/cte/`~~ — os code nodes do CT-e viraram arqueologia em `_arquivo/n8n/` quando o n8n saiu (2026-07-23).
- Convenção bipartite atual em `xml_notas` (CLAUDE.md > "Convenção CT-e em xml_notas") já cobre `emit_*` (transportadora) e `dest_*` (destinatário do transporte). Manter compatibilidade.

## Pendências NFS-e — checklist pra desbloquear

> Bloqueio mais profundo que CT-e. Não é só sample — é decisão de produto.

### Decisões de produto pendentes

- [ ] **NFS-e entra no roadmap?** Hoje o módulo está desabilitado no menu, e nenhum cliente pediu. Qual o caso de uso que justifica modelar?
- [ ] **Padrão nacional ou municipal?** O **Padrão Nacional NFSe** (DPS / chave de 50 dígitos) está em adoção desde 2026, mas a maioria das prefeituras ainda usa **ABRASF municipal** (RPS, schemas variando por município). Modelar um, dois ou os dois?
- [ ] **Quais municípios prioritários?** ABRASF tem 2000+ implementações divergentes. Sem priorização (ex: "atender SP, RJ, BH, Curitiba"), o schema vira lowest common denominator e nada fecha.

### Sample que precisamos obter

Bloqueado pelas decisões acima — só faz sentido coletar quando o escopo for definido. Quando a hora chegar:

- [ ] **5–10 NFS-e do padrão escolhido** (nacional ou de cada município prioritário).
- [ ] **1 NFS-e com retenções completas** (INSS, IR, CSLL, PIS, COFINS retidos) — pra validar quais campos viram coluna.
- [ ] **1 NFS-e com múltiplos itens** se o padrão escolhido permitir (DPS nacional sim; ABRASF municipal raramente).
- [ ] **1 NFS-e cancelada** — pra entender o fluxo de evento de cancelamento.
- [ ] **1 NFS-e de construção civil** — tem campos próprios (código de obra, ART) que mudam o schema.

### Schema speculative draft (não aplicar)

A versão tipada que esbocei na conversa de 2026-05-05 (`xml_nfse_detalhes` + `xml_nfse_servicos`) está rastreada no histórico de conversa. Quando os bloqueios resolverem, retomar a partir daquele esboço — mas **revalidando contra o sample real** primeiro. Não confiar cego no draft.

## Plano de migração — Plano B

| Fase | Entrega | Critério | Status |
|---|---|---|---|
| 1a | Renames: `nfe_id`→`chave_acesso`, `emit_cnpj`/`dest_cnpj`→`*_documento`, `numero_nota`→`numero_documento` (int→bigint), `serie` smallint→varchar(5) nullable. Refactor mecânico em 49 arquivos. | suíte core verde, zero regressão na suíte ampliada | ✅ 2026-05-05 (commit `795ead5`) |
| 1b | Aditivas no header: `modelo`, `id_alternativo`, `ambiente`, `versao_layout`, `data_competencia`, `municipio_fato_gerador_ibge`, `valor_desconto`, `*_municipio_ibge`/`*_ie`/`*_im` em emit/dest, `iss_valor`/`iss_retido_valor`, `protocolo`/`data`/`status`/`motivo_autorizacao`. Indexes em `modelo` e `status_autorizacao`. | model fillable + casts atualizados | ✅ 2026-05-05 (commit `795ead5`) |
| 2 | Tabelas: `xml_nfe_detalhes` (1:1) + `xml_nfe_referencias` + `xml_nfe_duplicatas` + `xml_nfe_pagamentos` + `xml_nfe_volumes`. Rename `xml_notas_itens` → `xml_nfe_itens`. Models novos. Backfill estendido (aceita 2 shapes: legado flat e wrapper `NFe.infNFe` do n8n). | suíte core 39/39, schema test 6/6, integração com wrapper n8n 1/1 | ✅ 2026-05-05 |
| 3a | Atualizar `pipeline-n8n.md` pra refletir tipagem cheia (cada Code node alimenta sua tabela detalhe; SQL de upsert com novas colunas; strip de `Signature` virou regra dura; mapeamento bate 1:1 com `BackfillXmlItensCommand`). | doc reflete schema da Fase 2 | ✅ 2026-05-06 |
| 3b | Implementar branch NF-e no workflow real do n8n (no editor n8n, fora do repo Laravel). | subir ZIP do sample (`storage/app/arquivo-assets-20261015/historico-referencia/amostras-fiscais/documentos-fiscais/SPED/XML/`) e ver tudo populado em tempo real; **diff zero** contra backfill | ⏳ próxima |
| 3c | Strip de `NFe.Signature` aplicado também no `BackfillXmlItensCommand` + considerar migration de cleanup do legado em `payload`. | paridade entre os dois caminhos; tamanho médio do `payload` jsonb cai ~30% nas notas novas | ⏳ |
| ⏸️ 4 | `xml_cte_detalhes` + filhas | **bloqueado por sample CT-e** | ⏸️ |
| ⏸️ 5 | `xml_nfse_detalhes` + filhas | **bloqueado por decisão de produto + sample NFS-e** | ⏸️ |

### Decisões em aberto que ficam pra rodadas futuras (não bloqueiam Fase 3)

1. **`payload` do `xml_notas`** — hoje continua como `payload` jsonb mistureba (a renomeação pra `payload_bruto` opt-in foi descartada na Fase 1 pra simplificar; vira decisão da Fase 5 quando `xml_nfe_detalhes` + filhas estiverem maduras o bastante pra dispensar o cru).
2. **Endereços (`emit_endereco`/`dest_endereco`/`transportadora_endereco`)** — hoje em jsonb dentro de `xml_nfe_detalhes`. Promover pra colunas tipadas só se aparecer demanda concreta de filtro por bairro/CEP (não é o caso hoje).
3. **`reboque[]` em `xml_nfe_detalhes.extras`** — vai pra jsonb. Promover pra tabela filha se virar feature.

## Como obter os samples (lembrete operacional)

- **NF-e:** já tem (`storage/app/arquivo-assets-20261015/historico-referencia/amostras-fiscais/documentos-fiscais/SPED/XML/`). Se virar necessário mais cobertura (Simples Nacional, importação, exportação, devolução grande), pedir ao contador parceiro.
- **CT-e:** pedir ao contador qualquer ZIP de transportadora cliente; ou exportar do clearance os JSONs já consultados (`xml_notas` onde `tipo_documento='CTE'`) e fazer parse reverso pro XML — caminho menos limpo, mas funciona como fallback.
- **NFS-e:** pedir antes ao contador exemplos do(s) município(s) que aparecem mais nos clientes atuais. Sem priorização explícita do produto, **não vale a pena coletar** (vai virar massa que nunca será usada).

## Referências

- [`README.md`](README.md) — panorama do módulo
- [`pipeline-n8n.md`](../../_arquivo/n8n/pipeline-n8n.md) — desenho do fluxo n8n (atualizado em 2026-05-06 pro schema da Fase 2)
- [`../catalogo-itens/conversao-xml-tipada.md`](../catalogo-itens/conversao-xml-tipada.md) — entrega anterior (`xml_notas_itens`); a Fase 2 supersede a parte de itens daquele doc
- `app/Console/Commands/BackfillXmlItensCommand.php` — golden master do mapeamento NF-e
- `app/Services/Clearance/Comparacao/Adapters/XmlNotaSefazCteAdapter.php` — referência de partida pra CT-e quando desbloquear
- `CLAUDE.md` > "Convenção CT-e em xml_notas" — convenção bipartite atual

## Log

- 2026-05-05 — doc criado consolidando o desenho conversado. Plano B aprovado: NF-e agora, CT-e/NFS-e adiados com checklists explícitos. Substitui (e versão correta de) o `modelagem-acervo-xml.md` do codex que foi removido em 2026-05-05.
- 2026-05-05 — Fase 1 entregue (commit `795ead5`):
  - 1a: renames `nfe_id`→`chave_acesso`, `emit_cnpj`→`emit_documento`, `dest_cnpj`→`dest_documento`, `numero_nota`→`numero_documento` (int→bigint), `serie` smallint→varchar(5) nullable. Sed em 49 arquivos. Migration `2026_02_06_000001` reduzida (manteve só rename de `priv_cpf_operacoes`).
  - 1b: 19 colunas novas no header (identificação, emit/dest IE/IM/município, NFS-e ISS, autorização). 2 índices novos.
  - Suíte core 30/30 verde. Suíte ampliada com mesmas 19 falhas pré-existentes do baseline (rota `/app/clearance/notas` inexistente, infra SQLite). Zero regressão.
- 2026-05-05 — Fase 2 entregue:
  - Migration `2026_02_05_000001` estendida com `xml_nfe_detalhes` + 4 filhas, e rename `xml_notas_itens`→`xml_nfe_itens`. ALTER TABLE/RENAME aplicados nos 2 bancos (fiscaldock e oficialdata_test).
  - Models novos: `XmlNfeDetalhes`, `XmlNfeReferencia`, `XmlNfeDuplicata`, `XmlNfePagamento`, `XmlNfeVolume`. Rename `XmlNotaItem`→`XmlNfeItem`. Relations adicionadas em `XmlNota`.
  - `BackfillXmlItensCommand` estendido pra popular tudo. Aceita os 2 shapes de payload: legado flat e wrapper n8n `NFe.infNFe` (`extrairInfNFe()`). Idempotente: detalhe via upsert por `xml_nota_id`; filhas via DELETE+INSERT no escopo da nota; header via UPDATE seletivo de NULLs (não sobrescreve dado já gravado, especialmente snapshot SEFAZ).
  - Filtro do backfill mudou: `whereNotExists xml_nfe_itens` → `whereNotExists xml_nfe_detalhes` (detalhe é o sinal de "nota processada na Fase 2"). Filtro também restrito a `tipo_documento='NFE'`.
  - Normalização: `cEAN: "SEM"` e `cEAN: "SEM GTIN"` → `null` (gap do legado corrigido).
  - Cobertura: `XmlNfeDetalhesSchemaTest` (6 testes / 14 assertions) + `BackfillXmlItensCommandTest` estendido (3 testes novos cobrindo wrapper n8n end-to-end, preservação de header já populado, `--force` reprocessa filhas sem duplicar). Total core: 39/39 verde, 185 assertions.
- 2026-05-06 — Fase 3a entregue:
  - `pipeline-n8n.md` reescrito pra refletir schema da Fase 2 — renames de coluna em todo o doc, novas etapas pra `xml_nfe_detalhes` (1:1 upsert) e 4 filhas (DELETE+INSERT por nota; `xml_nfe_duplicatas` upsert por `(xml_nota_id, numero)`), SQL completo do upsert de `xml_notas` com `COALESCE` em metadados de identificação fiscal (modelo/ambiente/IE/IM/município) pra preservar dado já populado.
  - Strip de `NFe.Signature` virou regra dura no n8n (era decisão em aberto).
  - Plano de fases substituído por 3a (doc) ✅, 3b (workflow real no n8n) ⏳ próxima, 3c (signature no backfill + cleanup do legado) ⏳.
  - Gap `cEAN: "SEM GTIN"` removido do log de pendências (corrigido na Fase 2).
  - `README.md` atualizado pra refletir schema entregue. 
