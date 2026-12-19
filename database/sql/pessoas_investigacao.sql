-- Executar em transação antes da publicação. Nenhuma alteração de dados legados.
CREATE TABLE IF NOT EXISTS pessoas (
 id bigserial PRIMARY KEY, user_id bigint NOT NULL REFERENCES users ON DELETE CASCADE,
 documento varchar(14) NOT NULL CHECK (documento ~ '^([0-9]{11}|[A-Z0-9]{12}[0-9]{2})$'),
 nome text, created_at timestamp NOT NULL DEFAULT now(),
 UNIQUE(user_id,documento), UNIQUE(user_id,id)
);
ALTER TABLE pessoas ADD COLUMN IF NOT EXISTS perfil jsonb NOT NULL DEFAULT '{}';
ALTER TABLE pessoas ADD COLUMN IF NOT EXISTS perfil_revisao integer NOT NULL DEFAULT 0;
CREATE UNIQUE INDEX IF NOT EXISTS investigacoes_conta_id ON investigacoes(user_id,id);
CREATE TABLE IF NOT EXISTS investigacao_pessoa (
 user_id bigint NOT NULL, investigacao_id bigint NOT NULL, pessoa_id bigint NOT NULL,
 raiz boolean NOT NULL DEFAULT false, created_at timestamp NOT NULL DEFAULT now(),
 PRIMARY KEY(user_id,investigacao_id,pessoa_id),
 FOREIGN KEY(user_id,investigacao_id) REFERENCES investigacoes(user_id,id) ON DELETE CASCADE,
 FOREIGN KEY(user_id,pessoa_id) REFERENCES pessoas(user_id,id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS pessoa_origens (
 id bigserial PRIMARY KEY, user_id bigint NOT NULL, pessoa_id bigint NOT NULL,
 investigacao_id bigint, tipo text NOT NULL, referencia text NOT NULL, fonte text NOT NULL,
 papel text NOT NULL, partida bigint, evento char(64) NOT NULL, created_at timestamp NOT NULL DEFAULT now(),
 UNIQUE(user_id,evento),
 FOREIGN KEY(user_id,pessoa_id) REFERENCES pessoas(user_id,id) ON DELETE CASCADE,
 FOREIGN KEY(user_id,partida) REFERENCES pessoas(user_id,id) ON DELETE CASCADE,
 FOREIGN KEY(user_id,investigacao_id) REFERENCES investigacoes(user_id,id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS pessoa_origens_busca ON pessoa_origens(user_id,pessoa_id,created_at DESC);
CREATE TABLE IF NOT EXISTS investigacao_relacoes (
 id bigserial PRIMARY KEY, user_id bigint NOT NULL, investigacao_id bigint NOT NULL,
 evento char(64) NOT NULL, de text NOT NULL, para text NOT NULL, tipo text NOT NULL,
 natureza text NOT NULL CHECK (natureza IN ('origem','cruzamento','manual')),
 evidencia jsonb NOT NULL, created_at timestamp NOT NULL DEFAULT now(), encerrada_em timestamp,
 FOREIGN KEY(user_id,investigacao_id) REFERENCES investigacoes(user_id,id) ON DELETE CASCADE
);
CREATE UNIQUE INDEX IF NOT EXISTS investigacao_relacoes_ativas ON investigacao_relacoes(user_id,investigacao_id,evento) WHERE encerrada_em IS NULL;
CREATE INDEX IF NOT EXISTS investigacao_relacoes_contato ON investigacao_relacoes(user_id,para) WHERE natureza='origem' AND encerrada_em IS NULL;
CREATE TABLE IF NOT EXISTS investigacao_painel (
 user_id bigint NOT NULL, investigacao_id bigint NOT NULL, layout jsonb NOT NULL DEFAULT '{}',
 revisao integer NOT NULL DEFAULT 0, PRIMARY KEY(user_id,investigacao_id),
 FOREIGN KEY(user_id,investigacao_id) REFERENCES investigacoes(user_id,id) ON DELETE CASCADE
);
