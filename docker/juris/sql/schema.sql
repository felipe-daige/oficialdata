-- Schema do banco `juris` — spec: docs/produtos/jurisprudencia/README.md § Modelo de dados.
-- IDEMPOTENTE: aplicado a cada boot da API. Mudança de schema = editar ESTE arquivo (sem migration
-- numerada), sempre com IF NOT EXISTS / ADD COLUMN IF NOT EXISTS.
-- Banco próprio, fora do `oficialdata`: aqui os instantes são timestamptz.

CREATE EXTENSION IF NOT EXISTS vector;

-- Uma linha por decisão publicada. Particionada por tribunal: tribunal novo = partição nova
-- (garantirParticao), e reindexar um tribunal não toca os outros.
CREATE TABLE IF NOT EXISTS decisoes (
    id               bigint GENERATED ALWAYS AS IDENTITY,
    tribunal         text        NOT NULL,
    id_origem        text        NOT NULL,   -- STJ: SeqDocumento · TJSP: cdAcordao · TJRS: cod_ementa
    tipo             text        NOT NULL CHECK (tipo IN ('acordao', 'monocratica')),
    numero_cnj       char(20),               -- 20 dígitos; ponte com o acervo da OficialData (uso C)
    classe           text,
    orgao_julgador   text,
    relator          text,
    data_julgamento  date,
    data_publicacao  date,
    ementa           text,
    inteiro_teor     text,                   -- texto extraído; o PDF não é guardado
    url_origem       text,
    hash_conteudo    text        NOT NULL,   -- recoleta idempotente
    versao_parser    integer     NOT NULL,
    coletado_em      timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (tribunal, id),
    UNIQUE (tribunal, id_origem)
) PARTITION BY LIST (tribunal);

CREATE INDEX IF NOT EXISTS decisoes_numero_cnj ON decisoes (numero_cnj);
CREATE INDEX IF NOT EXISTS decisoes_publicacao ON decisoes (tribunal, data_publicacao);

-- Análise do GPT (1:1 com a decisão). STJ/STF: todas; TJs: sob demanda.
CREATE TABLE IF NOT EXISTS analises (
    tribunal             text        NOT NULL,
    decisao_id           bigint      NOT NULL,
    julgou_merito        boolean     NOT NULL,
    resultado            text        NOT NULL CHECK (resultado IN
                             ('provido', 'desprovido', 'parcial', 'nao_conhecido', 'concedido', 'denegado')),
    teses                jsonb       NOT NULL DEFAULT '[]',
    ramo                 text,
    temas                text[]      NOT NULL DEFAULT '{}',
    leis_citadas         jsonb       NOT NULL DEFAULT '[]',
    precedentes_citados  jsonb       NOT NULL DEFAULT '[]',
    modelo               text        NOT NULL,
    versao               integer     NOT NULL,
    analisado_em         timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (tribunal, decisao_id),
    FOREIGN KEY (tribunal, decisao_id) REFERENCES decisoes (tribunal, id) ON DELETE CASCADE
);

-- Unidade da busca. STJ/STF: ementa + voto em trechos; TJs: só a ementa (voto sob demanda).
-- O índice HNSW NÃO é criado aqui: nasce depois da carga da F1 (ver plano-f0.md).
CREATE TABLE IF NOT EXISTS trechos (
    id                bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    tribunal          text     NOT NULL,
    decisao_id        bigint   NOT NULL,
    ordem             integer  NOT NULL,
    tipo              text     NOT NULL CHECK (tipo IN ('ementa', 'voto')),
    texto             text     NOT NULL,
    tsv               tsvector GENERATED ALWAYS AS (to_tsvector('portuguese', texto)) STORED,
    embedding         halfvec(1024),
    modelo_embedding  text,
    UNIQUE (tribunal, decisao_id, tipo, ordem),
    FOREIGN KEY (tribunal, decisao_id) REFERENCES decisoes (tribunal, id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS trechos_tsv ON trechos USING gin (tsv);
CREATE INDEX IF NOT EXISTS trechos_decisao ON trechos (tribunal, decisao_id);

-- Prova de completude: o portal diz quanto há na janela; comparamos com o que gravamos.
CREATE TABLE IF NOT EXISTS coletas (
    id               bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    tribunal         text    NOT NULL,
    janela_de        date    NOT NULL,
    janela_ate       date    NOT NULL,
    modo             text    NOT NULL CHECK (modo IN ('diario', 'retroativo')),
    total_no_portal  integer,
    total_gravado    integer NOT NULL DEFAULT 0,
    status           text    NOT NULL DEFAULT 'pendente'
                         CHECK (status IN ('pendente', 'rodando', 'ok', 'divergente', 'erro')),
    erro             text,
    iniciado_em      timestamptz,
    terminado_em     timestamptz,
    UNIQUE (tribunal, janela_de, janela_ate, modo),
    CHECK (janela_de <= janela_ate)
);
