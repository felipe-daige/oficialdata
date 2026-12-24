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

    -- Cadastro renomeado leva o nome novo à pessoa. Sem troca, fica o nome que ela tem.
    IF TG_OP = 'UPDATE' THEN
        BEGIN
            IF coalesce(nullif(OLD.razao_social, ''), nullif(OLD.nome, ''), nullif(OLD.nome_fantasia, ''))
                IS DISTINCT FROM coalesce(nullif(NEW.razao_social, ''), nullif(NEW.nome, ''), nullif(NEW.nome_fantasia, '')) THEN
                UPDATE pessoas
                   SET nome = coalesce(nullif(NEW.razao_social, ''), nullif(NEW.nome, ''), nullif(NEW.nome_fantasia, ''), nome)
                 WHERE user_id = NEW.user_id AND cliente_id = NEW.id;
            END IF;
        EXCEPTION WHEN OTHERS THEN
            RAISE WARNING 'nome da pessoa do cliente % não atualizado: % (%)', NEW.id, SQLERRM, SQLSTATE;
        END;
    END IF;
    RETURN NULL;
END
$$;

CREATE OR REPLACE FUNCTION oficialdata_pessoa_sync_participante()
RETURNS trigger
LANGUAGE plpgsql
AS $$
BEGIN
    PERFORM oficialdata_pessoa_de_participante(NEW.id);

    -- Cadastro renomeado leva o nome novo à pessoa. Sem troca, fica o nome que ela tem.
    IF TG_OP = 'UPDATE' THEN
        BEGIN
            IF coalesce(nullif(OLD.razao_social, ''), nullif(OLD.nome_fantasia, ''))
                IS DISTINCT FROM coalesce(nullif(NEW.razao_social, ''), nullif(NEW.nome_fantasia, '')) THEN
                UPDATE pessoas
                   SET nome = coalesce(nullif(NEW.razao_social, ''), nullif(NEW.nome_fantasia, ''), nome)
                 WHERE user_id = NEW.user_id AND participante_id = NEW.id;
            END IF;
        EXCEPTION WHEN OTHERS THEN
            RAISE WARNING 'nome da pessoa do participante % não atualizado: % (%)', NEW.id, SQLERRM, SQLSTATE;
        END;
    END IF;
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

-- Linhas dependentes (consultas, certidões, processos, alertas, bens, acompanhamento e cálculos):
-- cada uma leva o pessoa_id do cliente ou participante para o qual aponta.

-- Participante primeiro, senão cliente: na linha com os dois, o assunto é o participante (o cliente
-- é a carteira a que ele pertence). Com p_user, só vale cadastro daquela conta.
-- Lê antes de gravar: a ficha que já existe não é regravada nem travada a cada linha dependente.
-- A busca é por conta e documento do cadastro, o que cobre a ficha já vinculada a ele.
CREATE OR REPLACE FUNCTION oficialdata_pessoa_do_legado(p_cliente bigint, p_participante bigint, p_user bigint)
RETURNS bigint
LANGUAGE plpgsql
AS $$
DECLARE
    v_id bigint;
    v_doc text;
BEGIN
    IF p_participante IS NOT NULL THEN
        SELECT p.id, oficialdata_doc_pessoa(r.documento) INTO v_id, v_doc
          FROM participantes r
          LEFT JOIN pessoas p ON p.user_id = r.user_id AND p.documento = oficialdata_doc_pessoa(r.documento)
         WHERE r.id = p_participante AND (p_user IS NULL OR r.user_id = p_user);
        IF v_id IS NULL AND v_doc IS NOT NULL THEN
            v_id := oficialdata_pessoa_de_participante(p_participante);
        END IF;
        IF v_id IS NOT NULL THEN
            RETURN v_id;
        END IF;
    END IF;

    IF p_cliente IS NOT NULL THEN
        SELECT p.id, oficialdata_doc_pessoa(c.documento) INTO v_id, v_doc
          FROM clientes c
          LEFT JOIN pessoas p ON p.user_id = c.user_id AND p.documento = oficialdata_doc_pessoa(c.documento)
         WHERE c.id = p_cliente AND (p_user IS NULL OR c.user_id = p_user);
        IF v_id IS NULL AND v_doc IS NOT NULL THEN
            v_id := oficialdata_pessoa_de_cliente(p_cliente);
        END IF;
    END IF;

    RETURN v_id;
EXCEPTION WHEN OTHERS THEN
    RAISE WARNING 'pessoa do cliente % ou participante % não resolvida: % (%)', p_cliente, p_participante, SQLERRM, SQLSTATE;
    RETURN NULL;
END
$$;

-- Gatilho genérico. TG_ARGV[0] diz de onde vem o alvo (cliente_participante, participante, cliente
-- ou alvo) e TG_ARGV[1] se a tabela tem conta. Os campos são lidos um a um de NEW: serializar a
-- linha falha com \u0000 em coluna json. Nada que possa falhar fica no DECLARE, que o EXCEPTION
-- não cobre.
CREATE OR REPLACE FUNCTION oficialdata_ligar_pessoa()
RETURNS trigger
LANGUAGE plpgsql
AS $$
DECLARE
    v_cliente bigint;
    v_participante bigint;
    v_conta bigint;
    v_trocou boolean;
    v_apagado boolean;
    v_pessoa bigint;
BEGIN
    v_trocou := false;
    v_apagado := false;
    IF TG_ARGV[1] = 'conta' THEN
        v_conta := NEW.user_id;
    END IF;

    -- v_trocou: o UPDATE mudou o alvo sem escrever pessoa_id.
    IF TG_ARGV[0] = 'alvo' THEN
        IF NEW.alvo_tipo = 'cliente' THEN
            v_cliente := NEW.alvo_id;
        ELSIF NEW.alvo_tipo = 'participante' THEN
            v_participante := NEW.alvo_id;
        END IF;
        IF TG_OP = 'UPDATE' THEN
            v_trocou := NEW.alvo_tipo IS DISTINCT FROM OLD.alvo_tipo OR NEW.alvo_id IS DISTINCT FROM OLD.alvo_id;
        END IF;
    ELSIF TG_ARGV[0] = 'cliente' THEN
        v_cliente := NEW.cliente_id;
        IF TG_OP = 'UPDATE' THEN
            v_trocou := NEW.cliente_id IS DISTINCT FROM OLD.cliente_id;
            v_apagado := v_trocou AND NEW.cliente_id IS NULL
                AND NOT EXISTS (SELECT 1 FROM clientes WHERE id = OLD.cliente_id);
        END IF;
    ELSIF TG_ARGV[0] = 'participante' THEN
        v_participante := NEW.participante_id;
        IF TG_OP = 'UPDATE' THEN
            v_trocou := NEW.participante_id IS DISTINCT FROM OLD.participante_id;
        END IF;
    ELSE
        v_cliente := NEW.cliente_id;
        v_participante := NEW.participante_id;
        IF TG_OP = 'UPDATE' THEN
            v_trocou := NEW.cliente_id IS DISTINCT FROM OLD.cliente_id
                OR NEW.participante_id IS DISTINCT FROM OLD.participante_id;
            -- Apagado: toda coluna que mudou foi anulada porque o cadastro antigo não existe mais.
            v_apagado := v_trocou
                AND (NEW.cliente_id IS NOT DISTINCT FROM OLD.cliente_id
                    OR (NEW.cliente_id IS NULL AND NOT EXISTS (SELECT 1 FROM clientes WHERE id = OLD.cliente_id)))
                AND (NEW.participante_id IS NOT DISTINCT FROM OLD.participante_id
                    OR (NEW.participante_id IS NULL AND NOT EXISTS (SELECT 1 FROM participantes WHERE id = OLD.participante_id)));
        END IF;
    END IF;

    -- Pessoa de outra conta (a linha mudou de conta, ou pessoa_id gravado direto) se solta antes de
    -- tudo: a FK composta recusaria a gravação, e a linha sem pessoa é resolvida na conta nova.
    IF NEW.pessoa_id IS NOT NULL AND v_conta IS NOT NULL AND NOT EXISTS (
        SELECT 1 FROM pessoas WHERE id = NEW.pessoa_id AND user_id = v_conta
    ) THEN
        NEW.pessoa_id := NULL;
    END IF;

    -- A pessoa da linha só muda quando muda o cadastro para o qual ela aponta. No UPDATE sem troca
    -- de alvo, a linha que já tem pessoa não é resolvida de novo. Cadastro apagado (SET NULL da FK,
    -- como na consolidação de identidade) não é troca.
    IF TG_OP = 'UPDATE' AND (v_apagado OR (NOT v_trocou AND NEW.pessoa_id IS NOT NULL)) THEN
        v_trocou := false;
        v_cliente := NULL;
        v_participante := NULL;
    END IF;

    IF v_trocou THEN
        v_trocou := NEW.pessoa_id IS NOT DISTINCT FROM OLD.pessoa_id;
    END IF;

    IF v_cliente IS NOT NULL OR v_participante IS NOT NULL THEN
        v_pessoa := oficialdata_pessoa_do_legado(v_cliente, v_participante, v_conta);
    END IF;

    -- Alvo trocado vale o que resolver, mesmo nulo. Sem troca, o pessoa_id gravado direto fica.
    IF v_trocou THEN
        NEW.pessoa_id := v_pessoa;
    ELSE
        NEW.pessoa_id := coalesce(v_pessoa, NEW.pessoa_id);
    END IF;

    RETURN NEW;
EXCEPTION WHEN OTHERS THEN
    RAISE WARNING 'linha de % não ligada à pessoa (cliente %, participante %): % (%)',
        TG_TABLE_NAME, v_cliente, v_participante, SQLERRM, SQLSTATE;
    -- Sem pessoa a FK composta não tem o que recusar.
    IF TG_ARGV[1] = 'conta' THEN
        NEW.pessoa_id := NULL;
    END IF;
    RETURN NEW;
END
$$;

-- Coluna, índice, chave e gatilho por tabela. A chave com user_id impede pessoa de outra conta;
-- as duas tabelas sem user_id usam a chave simples.
DO $$
DECLARE
    t record;
BEGIN
    FOR t IN
        SELECT * FROM (VALUES
            ('consulta_resultados', 'pessoa_id', 'SET NULL', 'cliente_id, participante_id', 'cliente_participante'),
            ('consulta_lote_participantes', 'pessoa_id', 'CASCADE', 'participante_id', 'participante'),
            ('certidoes', 'user_id, pessoa_id', 'SET NULL (pessoa_id)', 'cliente_id, participante_id', 'cliente_participante'),
            ('certidao_pedidos', 'user_id, pessoa_id', 'SET NULL (pessoa_id)', 'cliente_id, participante_id', 'cliente_participante'),
            ('processos', 'user_id, pessoa_id', 'SET NULL (pessoa_id)', 'cliente_id, participante_id', 'cliente_participante'),
            ('monitoramento_consultas', 'user_id, pessoa_id', 'SET NULL (pessoa_id)', 'cliente_id, participante_id', 'cliente_participante'),
            ('alertas', 'user_id, pessoa_id', 'CASCADE', 'cliente_id, participante_id', 'cliente_participante'),
            ('bens_encontrados', 'user_id, pessoa_id', 'CASCADE', 'cliente_id, participante_id', 'cliente_participante'),
            ('monitoramento_assinaturas', 'user_id, pessoa_id', 'CASCADE', 'cliente_id, participante_id', 'cliente_participante'),
            ('vigilancias_parte', 'user_id, pessoa_id', 'CASCADE', 'cliente_id, participante_id', 'cliente_participante'),
            ('calculos_atualizacao', 'user_id, pessoa_id', 'SET NULL (pessoa_id)', 'cliente_id', 'cliente'),
            ('calculos_custo_processo', 'user_id, pessoa_id', 'SET NULL (pessoa_id)', 'cliente_id', 'cliente'),
            ('consulta_pendencias', 'user_id, pessoa_id', 'SET NULL (pessoa_id)', 'alvo_tipo, alvo_id', 'alvo'),
            ('relatorio_pedidos', 'user_id, pessoa_id', 'SET NULL (pessoa_id)', 'alvo_tipo, alvo_id', 'alvo')
        ) AS l (tabela, chave, ao_apagar, colunas, modo)
    LOOP
        EXECUTE format('ALTER TABLE %I ADD COLUMN IF NOT EXISTS pessoa_id bigint', t.tabela);
        EXECUTE format('CREATE INDEX IF NOT EXISTS %I ON %I (pessoa_id)', t.tabela || '_pessoa', t.tabela);

        IF NOT EXISTS (SELECT 1 FROM pg_constraint
                        WHERE conname = t.tabela || '_pessoa_fk' AND conrelid = t.tabela::regclass) THEN
            EXECUTE format(
                'ALTER TABLE %I ADD CONSTRAINT %I FOREIGN KEY (%s) REFERENCES pessoas (%s) ON DELETE %s',
                t.tabela, t.tabela || '_pessoa_fk', t.chave, replace(t.chave, 'pessoa_id', 'id'), t.ao_apagar
            );
        END IF;

        EXECUTE format('DROP TRIGGER IF EXISTS %I ON %I', t.tabela || '_ligar_pessoa', t.tabela);
        EXECUTE format(
            'CREATE TRIGGER %I BEFORE INSERT OR UPDATE OF %s ON %I FOR EACH ROW EXECUTE FUNCTION oficialdata_ligar_pessoa(%L, %L)',
            t.tabela || '_ligar_pessoa',
            -- Com conta na chave, a troca de conta também dispara.
            t.colunas || CASE WHEN t.chave LIKE 'user_id%' THEN ', user_id' ELSE '' END,
            t.tabela, t.modo,
            CASE WHEN t.chave LIKE 'user_id%' THEN 'conta' ELSE 'sem_conta' END
        );
    END LOOP;
END
$$;
