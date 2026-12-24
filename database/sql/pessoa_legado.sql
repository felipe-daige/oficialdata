-- Pessoa como ficha única, enquanto clientes e participantes continuam sendo gravados.
-- Cada gravação de cliente ou participante cria ou atualiza a pessoa da conta pelo documento.
-- Carregado pela migration de `pessoas` e aplicado à mão em bases existentes: reaplicável sem erro.
-- Os gatilhos saem na etapa 4, quando os escritores passam a gravar só a pessoa.

ALTER TABLE pessoas
    ADD COLUMN IF NOT EXISTS cadastro jsonb NOT NULL DEFAULT '{}'::jsonb,
    ADD COLUMN IF NOT EXISTS propria boolean NOT NULL DEFAULT false;

-- Uma empresa própria por conta.
CREATE UNIQUE INDEX IF NOT EXISTS pessoas_propria ON pessoas (user_id) WHERE propria;

-- Mesma chave de Documento::sqlChave, só no formato aceito por `pessoas`. Não usar
-- oficialdata_documento_normalizado, que apaga as letras do CNPJ alfanumérico.
CREATE OR REPLACE FUNCTION oficialdata_doc_pessoa(valor text)
RETURNS text
LANGUAGE sql
IMMUTABLE
PARALLEL SAFE
AS $$
    SELECT CASE WHEN chave ~ '^([0-9]{11}|[A-Z0-9]{12}[0-9]{2})$' THEN chave END
      FROM (SELECT regexp_replace(upper(coalesce(valor, '')), '[^0-9A-Z]', '', 'g') AS chave) AS d
$$;

-- O cliente manda na pessoa: dados oficiais, vínculo e marca de empresa própria.
CREATE OR REPLACE FUNCTION oficialdata_pessoa_de_cliente(p_id bigint)
RETURNS bigint
LANGUAGE plpgsql
AS $$
DECLARE
    c clientes%ROWTYPE;
    v_doc text;
    v_id bigint;
BEGIN
    SELECT * INTO c FROM clientes WHERE id = p_id;
    IF NOT FOUND THEN
        RETURN NULL;
    END IF;
    v_doc := oficialdata_doc_pessoa(c.documento);

    -- O documento mudou: a pessoa anterior deixa de ser deste cliente.
    UPDATE pessoas SET cliente_id = NULL, propria = false
     WHERE user_id = c.user_id AND cliente_id = c.id AND documento IS DISTINCT FROM v_doc;

    IF v_doc IS NULL THEN
        RETURN NULL;
    END IF;

    IF c.is_empresa_propria THEN
        UPDATE pessoas SET propria = false
         WHERE user_id = c.user_id AND propria AND documento <> v_doc;
    END IF;

    INSERT INTO pessoas AS p (user_id, documento, nome, cadastro, propria, cliente_id, created_at)
    VALUES (
        c.user_id,
        v_doc,
        coalesce(nullif(c.razao_social, ''), nullif(c.nome, ''), nullif(c.nome_fantasia, '')),
        jsonb_strip_nulls(jsonb_build_object(
            'razao_social', nullif(c.razao_social, ''),
            'nome_fantasia', nullif(c.nome_fantasia, ''),
            'situacao_cadastral', nullif(c.situacao_cadastral, ''),
            'uf', nullif(c.uf, ''),
            'municipio', nullif(c.municipio, ''),
            'codigo_municipal', nullif(c.codigo_municipal, ''),
            'cep', nullif(c.cep, ''),
            'endereco', nullif(c.endereco, ''),
            'numero', nullif(c.numero, ''),
            'complemento', nullif(c.complemento, ''),
            'bairro', nullif(c.bairro, ''),
            'telefone', nullif(c.telefone, ''),
            'email', nullif(c.email, ''),
            'inscricao_estadual', nullif(c.inscricao_estadual, ''),
            'inscricao_municipal', nullif(c.inscricao_municipal, ''),
            'crt', c.crt,
            'regime_tributario', nullif(c.regime_tributario, ''),
            'data_inicio_atividade', c.data_inicio_atividade,
            'natureza_juridica', nullif(c.natureza_juridica, ''),
            'porte', nullif(c.porte, ''),
            'capital_social', c.capital_social,
            'cnae_principal', nullif(c.cnae_principal, ''),
            'cnae_principal_descricao', nullif(c.cnae_principal_descricao, ''),
            'cnpj_matriz', nullif(c.cnpj_matriz, ''),
            'lgpd', c.origem_ref -> 'lgpd'
        )),
        c.is_empresa_propria,
        c.id,
        -- A data do cadastro, para a carga do legado não virar a ficha mais recente do Início.
        -- O Laravel grava created_at em UTC sem fuso; o padrão now() da coluna grava a hora
        -- local da sessão. A conversão põe as duas na mesma convenção (só no INSERT; o
        -- participante faz o mesmo).
        coalesce((c.created_at AT TIME ZONE 'UTC') AT TIME ZONE current_setting('TimeZone'), localtimestamp)
    )
    ON CONFLICT (user_id, documento) DO UPDATE SET
        nome = coalesce(p.nome, excluded.nome),
        cadastro = excluded.cadastro,
        cliente_id = excluded.cliente_id,
        participante_id = NULL,
        propria = excluded.propria
    RETURNING id INTO v_id;

    RETURN v_id;
EXCEPTION WHEN OTHERS THEN
    -- A gravação do cliente nunca cai por causa da pessoa.
    RAISE WARNING 'pessoa do cliente % não sincronizada: % (%)', p_id, SQLERRM, SQLSTATE;
    RETURN NULL;
END
$$;

-- Dados oficiais do participante, nas chaves de pessoas.cadastro.
CREATE OR REPLACE FUNCTION oficialdata_cadastro_participante(p_id bigint)
RETURNS jsonb
LANGUAGE sql
STABLE
AS $$
    SELECT jsonb_strip_nulls(jsonb_build_object(
        'razao_social', nullif(r.razao_social, ''),
        'nome_fantasia', nullif(r.nome_fantasia, ''),
        'situacao_cadastral', nullif(r.situacao_cadastral, ''),
        'uf', nullif(r.uf, ''),
        'municipio', nullif(r.municipio, ''),
        'codigo_municipal', nullif(r.codigo_municipal, ''),
        'cep', nullif(r.cep, ''),
        'endereco', nullif(r.endereco, ''),
        'numero', nullif(r.numero, ''),
        'complemento', nullif(r.complemento, ''),
        'bairro', nullif(r.bairro, ''),
        'telefone', nullif(r.telefone, ''),
        'inscricao_estadual', nullif(r.inscricao_estadual, ''),
        'inscricao_municipal', nullif(r.inscricao_municipal, ''),
        'crt', r.crt,
        'regime_tributario', nullif(r.regime_tributario, ''),
        'data_inicio_atividade', r.data_inicio_atividade,
        'natureza_juridica', nullif(r.natureza_juridica, ''),
        'porte', nullif(r.porte, ''),
        'capital_social', r.capital_social,
        'cnae_principal', nullif(r.cnae_principal, ''),
        'cnae_principal_descricao', nullif(r.cnae_principal_descricao, ''),
        'cnpj_matriz', nullif(r.cnpj_matriz, ''),
        -- Em participantes a coluna é json: só o trecho da LGPD passa a jsonb.
        'lgpd', (r.origem_ref -> 'lgpd')::jsonb
    ))
      FROM participantes AS r
     WHERE r.id = p_id
$$;

-- O participante só liga e só escreve o cadastro de pessoa que não é de cliente.
CREATE OR REPLACE FUNCTION oficialdata_pessoa_de_participante(p_id bigint)
RETURNS bigint
LANGUAGE plpgsql
AS $$
DECLARE
    r participantes%ROWTYPE;
    v_doc text;
    v_id bigint;
BEGIN
    SELECT * INTO r FROM participantes WHERE id = p_id;
    IF NOT FOUND THEN
        RETURN NULL;
    END IF;
    v_doc := oficialdata_doc_pessoa(r.documento);

    -- O documento mudou: a pessoa anterior deixa de ser deste participante.
    UPDATE pessoas SET participante_id = NULL
     WHERE user_id = r.user_id AND participante_id = r.id AND documento IS DISTINCT FROM v_doc;

    IF v_doc IS NULL THEN
        RETURN NULL;
    END IF;

    INSERT INTO pessoas AS p (user_id, documento, nome, cadastro, participante_id, created_at)
    VALUES (
        r.user_id,
        v_doc,
        coalesce(nullif(r.razao_social, ''), nullif(r.nome_fantasia, '')),
        oficialdata_cadastro_participante(r.id),
        r.id,
        coalesce((r.created_at AT TIME ZONE 'UTC') AT TIME ZONE current_setting('TimeZone'), localtimestamp)
    )
    ON CONFLICT (user_id, documento) DO UPDATE SET
        nome = coalesce(p.nome, excluded.nome),
        cadastro = CASE WHEN p.cliente_id IS NULL THEN excluded.cadastro ELSE p.cadastro END,
        participante_id = CASE WHEN p.cliente_id IS NULL THEN excluded.participante_id ELSE p.participante_id END
    RETURNING id INTO v_id;

    RETURN v_id;
EXCEPTION WHEN OTHERS THEN
    -- A gravação do participante nunca cai por causa da pessoa.
    RAISE WARNING 'pessoa do participante % não sincronizada: % (%)', p_id, SQLERRM, SQLSTATE;
    RETURN NULL;
END
$$;

CREATE OR REPLACE FUNCTION oficialdata_pessoa_sync_cliente()
RETURNS trigger
LANGUAGE plpgsql
AS $$
BEGIN
    PERFORM oficialdata_pessoa_de_cliente(NEW.id);
    RETURN NULL;
END
$$;

CREATE OR REPLACE FUNCTION oficialdata_pessoa_sync_participante()
RETURNS trigger
LANGUAGE plpgsql
AS $$
BEGIN
    PERFORM oficialdata_pessoa_de_participante(NEW.id);
    RETURN NULL;
END
$$;

-- Par de pessoas_religar_cliente: a pessoa que perde o cliente (exclusão, rebaixamento, troca
-- de documento ou de conta) passa ao participante do mesmo documento na conta, se houver, com o
-- cadastro dele. Sem cliente, deixa de ser a empresa própria.
CREATE OR REPLACE FUNCTION oficialdata_religar_pessoa_participante()
RETURNS trigger
LANGUAGE plpgsql
AS $$
DECLARE
    v_participante bigint;
    v_cadastro jsonb;
BEGIN
    SELECT id INTO v_participante
      FROM participantes
     WHERE user_id = NEW.user_id AND oficialdata_doc_pessoa(documento) = NEW.documento
     ORDER BY id
     LIMIT 1;
    IF v_participante IS NOT NULL THEN
        v_cadastro := oficialdata_cadastro_participante(v_participante);
        NEW.participante_id := v_participante;
        NEW.cadastro := v_cadastro;
    END IF;
    NEW.propria := false;
    RETURN NEW;
EXCEPTION WHEN OTHERS THEN
    RAISE WARNING 'pessoa % não religada ao participante: % (%)', NEW.id, SQLERRM, SQLSTATE;
    NEW.propria := false;
    RETURN NEW;
END
$$;

DROP TRIGGER IF EXISTS pessoas_religar_participante ON pessoas;
CREATE TRIGGER pessoas_religar_participante
BEFORE UPDATE OF cliente_id ON pessoas
FOR EACH ROW
WHEN (OLD.cliente_id IS NOT NULL AND NEW.cliente_id IS NULL AND NEW.participante_id IS NULL)
EXECUTE FUNCTION oficialdata_religar_pessoa_participante();

-- Cadastro que muda de conta: a pessoa da conta anterior se solta antes de a FK composta
-- (user_id, cliente_id|participante_id) conferir a troca, que de outro modo recusaria a gravação.
-- O gatilho AFTER liga depois a pessoa da conta nova.
CREATE OR REPLACE FUNCTION oficialdata_pessoa_soltar_conta()
RETURNS trigger
LANGUAGE plpgsql
AS $$
BEGIN
    IF TG_TABLE_NAME = 'clientes' THEN
        UPDATE pessoas SET cliente_id = NULL, propria = false
         WHERE user_id = OLD.user_id AND cliente_id = OLD.id;
    ELSE
        UPDATE pessoas SET participante_id = NULL
         WHERE user_id = OLD.user_id AND participante_id = OLD.id;
    END IF;
    RETURN NEW;
EXCEPTION WHEN OTHERS THEN
    RAISE WARNING 'pessoa do % % não solta da conta %: % (%)', TG_TABLE_NAME, OLD.id, OLD.user_id, SQLERRM, SQLSTATE;
    RETURN NEW;
END
$$;

DROP TRIGGER IF EXISTS clientes_pessoa_conta ON clientes;
CREATE TRIGGER clientes_pessoa_conta
BEFORE UPDATE OF user_id ON clientes
FOR EACH ROW
WHEN (OLD.user_id IS DISTINCT FROM NEW.user_id)
EXECUTE FUNCTION oficialdata_pessoa_soltar_conta();

DROP TRIGGER IF EXISTS participantes_pessoa_conta ON participantes;
CREATE TRIGGER participantes_pessoa_conta
BEFORE UPDATE OF user_id ON participantes
FOR EACH ROW
WHEN (OLD.user_id IS DISTINCT FROM NEW.user_id)
EXECUTE FUNCTION oficialdata_pessoa_soltar_conta();

-- O nome começa com "p" para disparar depois de clientes_identidade_exclusiva_merge, que pode
-- consolidar um participante neste cliente na mesma gravação.
DROP TRIGGER IF EXISTS clientes_pessoa_sync ON clientes;
CREATE TRIGGER clientes_pessoa_sync
AFTER INSERT OR UPDATE ON clientes
FOR EACH ROW
EXECUTE FUNCTION oficialdata_pessoa_sync_cliente();

DROP TRIGGER IF EXISTS participantes_pessoa_sync ON participantes;
CREATE TRIGGER participantes_pessoa_sync
AFTER INSERT OR UPDATE ON participantes
FOR EACH ROW
EXECUTE FUNCTION oficialdata_pessoa_sync_participante();
