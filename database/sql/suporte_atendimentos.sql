BEGIN;

CREATE TABLE IF NOT EXISTS suporte_atendimentos (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    titular_id BIGINT NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    consulta_lote_id BIGINT REFERENCES consulta_lotes (id) ON DELETE SET NULL,
    categoria VARCHAR(32) NOT NULL,
    assunto VARCHAR(150) NOT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'em_andamento',
    resolvido_por BIGINT REFERENCES users (id) ON DELETE SET NULL,
    resolvido_em TIMESTAMP(0) WITHOUT TIME ZONE,
    created_at TIMESTAMP(0) WITHOUT TIME ZONE,
    updated_at TIMESTAMP(0) WITHOUT TIME ZONE
);
CREATE INDEX IF NOT EXISTS suporte_atendimentos_user_id_status_id_index ON suporte_atendimentos (user_id, status, id);
CREATE INDEX IF NOT EXISTS suporte_atendimentos_status_id_index ON suporte_atendimentos (status, id);

CREATE TABLE IF NOT EXISTS suporte_mensagens (
    id BIGSERIAL PRIMARY KEY,
    atendimento_id BIGINT NOT NULL REFERENCES suporte_atendimentos (id) ON DELETE CASCADE,
    autor_id BIGINT REFERENCES users (id) ON DELETE SET NULL,
    equipe BOOLEAN NOT NULL DEFAULT FALSE,
    texto TEXT NOT NULL,
    anexo VARCHAR(255),
    anexo_nome VARCHAR(255),
    created_at TIMESTAMP(0) WITHOUT TIME ZONE,
    updated_at TIMESTAMP(0) WITHOUT TIME ZONE
);
CREATE INDEX IF NOT EXISTS suporte_mensagens_atendimento_id_id_index ON suporte_mensagens (atendimento_id, id);

COMMIT;
