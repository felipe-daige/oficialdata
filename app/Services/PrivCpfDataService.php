<?php

namespace App\Services;

use App\Models\PrivCpfCadastro;
use App\Models\PrivCpfOperacao;
use App\Models\PrivCpfRelacionamento;
use App\Services\Investigacao\IdentificacaoDaPessoa;
use App\Support\DataInformada;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PrivCpfDataService
{
    /**
     * Insere ou atualiza cadastro de CPF (só preenche campos vazios).
     * Usa lógica de COALESCE: só atualiza se o valor atual for NULL e o novo valor for NOT NULL.
     *
     * @param  array  $data  Dados do cadastro (cpf, nome, uf, endereco, etc)
     */
    public function upsertCadastro(array $data): PrivCpfCadastro
    {
        $cpf = preg_replace('/\D/', '', $data['cpf'] ?? '');

        if (empty($cpf) || strlen($cpf) !== 11) {
            throw new \InvalidArgumentException('CPF inválido: deve conter 11 dígitos');
        }

        // Normalizar dados
        $normalized = [
            'cpf' => $cpf,
            'nome' => $data['nome'] ?? null,
            'cod_pais' => $data['cod_pais'] ?? '1058',
            'uf' => $data['uf'] ?? null,
            'codigo_municipal' => $data['codigo_municipal'] ?? null,
            'municipio_nome' => $data['municipio_nome'] ?? null,
            'cep' => preg_replace('/\D/', '', $data['cep'] ?? '') ?: null,
            'bairro' => $data['bairro'] ?? null,
            'endereco' => $data['endereco'] ?? null,
            'numero' => $data['numero'] ?? null,
            'complemento' => $data['complemento'] ?? null,
            'inscricao_estadual' => $data['inscricao_estadual'] ?? null,
            'suframa' => $data['suframa'] ?? null,
        ];

        // Usar UPSERT com COALESCE via SQL raw para PostgreSQL
        $sql = '
            INSERT INTO priv_cpf_cadastro (
                cpf, nome, cod_pais, uf, codigo_municipal, municipio_nome,
                cep, bairro, endereco, numero, complemento,
                inscricao_estadual, suframa, created_at, updated_at
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ON CONFLICT (cpf) DO UPDATE SET
                nome = COALESCE(priv_cpf_cadastro.nome, EXCLUDED.nome),
                cod_pais = COALESCE(priv_cpf_cadastro.cod_pais, EXCLUDED.cod_pais),
                uf = COALESCE(priv_cpf_cadastro.uf, EXCLUDED.uf),
                codigo_municipal = COALESCE(priv_cpf_cadastro.codigo_municipal, EXCLUDED.codigo_municipal),
                municipio_nome = COALESCE(priv_cpf_cadastro.municipio_nome, EXCLUDED.municipio_nome),
                cep = COALESCE(priv_cpf_cadastro.cep, EXCLUDED.cep),
                bairro = COALESCE(priv_cpf_cadastro.bairro, EXCLUDED.bairro),
                endereco = COALESCE(priv_cpf_cadastro.endereco, EXCLUDED.endereco),
                numero = COALESCE(priv_cpf_cadastro.numero, EXCLUDED.numero),
                complemento = COALESCE(priv_cpf_cadastro.complemento, EXCLUDED.complemento),
                inscricao_estadual = COALESCE(priv_cpf_cadastro.inscricao_estadual, EXCLUDED.inscricao_estadual),
                suframa = COALESCE(priv_cpf_cadastro.suframa, EXCLUDED.suframa),
                updated_at = NOW()
        ';

        DB::statement($sql, [
            $normalized['cpf'],
            $normalized['nome'],
            $normalized['cod_pais'],
            $normalized['uf'],
            $normalized['codigo_municipal'],
            $normalized['municipio_nome'],
            $normalized['cep'],
            $normalized['bairro'],
            $normalized['endereco'],
            $normalized['numero'],
            $normalized['complemento'],
            $normalized['inscricao_estadual'],
            $normalized['suframa'],
        ]);

        return PrivCpfCadastro::where('cpf', $cpf)->firstOrFail();
    }

    /**
     * Lembra (persiste durável) os campos de IDENTIDADE PF que o usuário informou numa consulta —
     * nascimento, sexo, filiação, UF de nascimento, UF de domicílio, título eleitoral. Chave por CPF (global, como o
     * cadastro): resolve 1× e reutiliza pra sempre, no padrão da inscrição municipal. Acessório —
     * nunca derruba a consulta.
     *
     * 🔴 **O valor NOVO vence; vazio preserva o antigo** (`COALESCE(EXCLUDED, tabela)`). A ordem
     * inversa (`COALESCE(tabela, EXCLUDED)`) tornava o primeiro valor gravado IMUTÁVEL: um
     * nascimento parcial do `<input type="date">` (`0002-04-08`) ou um nome da mãe errado ficavam
     * para sempre, o usuário corrigia na tela, o back ignorava e reenviava o valor podre — e cada
     * repetição voltava `608` FATURADO. Os dois chamadores são input do usuário
     * (`ConsultaController::perfilPfSalvar` e `::executarFontes`), então "novo vence" é o
     * comportamento esperado de um campo editável. A promessa antiga continua de pé: vazio já vira
     * `null` acima e o `COALESCE` devolve o valor guardado.
     */
    public function lembrarIdentidade(string $cpf, array $dados, ?int $conta = null): void
    {
        $cpf = preg_replace('/\D/', '', $cpf);
        if (strlen($cpf) !== 11) {
            return;
        }
        // RG, estado civil e os outros dados do documento ficam só na conta de quem digitou.
        if ($conta !== null) {
            app(IdentificacaoDaPessoa::class)->lembrar($conta, $cpf, $dados);
        }

        // A regex antiga (`^\d{4}-\d{2}-\d{2}$`) só olhava a FORMA: `0002-04-08` e `2002-02-31`
        // passavam. Janela civil + round-trip vivem em `DataInformada`, com a validação do controller.
        $birthdate = DataInformada::normalizar($dados['birthdate'] ?? null);

        $valores = [
            'nome' => trim((string) ($dados['nome'] ?? '')) ?: null,
            'birthdate' => $birthdate,
            'sexo' => mb_strtoupper(trim((string) ($dados['sexo'] ?? ''))) ?: null,
            'nome_mae' => trim((string) ($dados['nome_mae'] ?? '')) ?: null,
            'nome_pai' => trim((string) ($dados['nome_pai'] ?? '')) ?: null,
            'uf_nascimento' => strtoupper(trim((string) ($dados['uf_nascimento'] ?? ''))) ?: null,
            // UF de DOMICÍLIO — distinta da de nascimento. É o que define o recorte territorial
            // das fontes (PRT do MPT), e o cadastro do participante PF não tem endereço.
            'uf' => strtoupper(trim((string) ($dados['uf'] ?? ''))) ?: null,
            'titulo_eleitoral' => preg_replace('/\D/', '', (string) ($dados['titulo_eleitoral'] ?? '')) ?: null,
        ];

        // Nada de útil informado → não cria linha vazia.
        if (! array_filter($valores)) {
            return;
        }

        try {
            DB::statement('
                INSERT INTO priv_cpf_cadastro (cpf, nome, birthdate, sexo, nome_mae, nome_pai, uf_nascimento, uf, titulo_eleitoral, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                ON CONFLICT (cpf) DO UPDATE SET
                    nome = COALESCE(EXCLUDED.nome, priv_cpf_cadastro.nome),
                    birthdate = COALESCE(EXCLUDED.birthdate, priv_cpf_cadastro.birthdate),
                    sexo = COALESCE(EXCLUDED.sexo, priv_cpf_cadastro.sexo),
                    nome_mae = COALESCE(EXCLUDED.nome_mae, priv_cpf_cadastro.nome_mae),
                    nome_pai = COALESCE(EXCLUDED.nome_pai, priv_cpf_cadastro.nome_pai),
                    uf_nascimento = COALESCE(EXCLUDED.uf_nascimento, priv_cpf_cadastro.uf_nascimento),
                    uf = COALESCE(EXCLUDED.uf, priv_cpf_cadastro.uf),
                    titulo_eleitoral = COALESCE(EXCLUDED.titulo_eleitoral, priv_cpf_cadastro.titulo_eleitoral),
                    updated_at = NOW()
            ', [
                $cpf, $valores['nome'], $valores['birthdate'], $valores['sexo'], $valores['nome_mae'],
                $valores['nome_pai'], $valores['uf_nascimento'], $valores['uf'],
                $valores['titulo_eleitoral'],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Falha ao lembrar identidade PF', ['cpf' => $cpf, 'erro' => $e->getMessage()]);
        }
    }

    /**
     * Identidade PF já conhecida (durável) para prefill — só os campos preenchidos. Vazio se
     * nunca foi resolvido. birthdate em Y-m-d.
     *
     * @return array<string, string>
     */
    public function identidadeConhecida(string $cpf): array
    {
        $cpf = preg_replace('/\D/', '', $cpf);
        if (strlen($cpf) !== 11) {
            return [];
        }

        $linha = PrivCpfCadastro::where('cpf', $cpf)->first([
            'nome', 'nome_oficial', 'birthdate', 'sexo', 'nome_mae', 'nome_pai', 'uf_nascimento', 'uf', 'titulo_eleitoral',
        ]);
        if (! $linha) {
            return [];
        }

        return $this->identidadeDaLinha($linha);
    }

    /**
     * Carrega identidades de vários CPFs em uma única consulta, para evitar N requests/queries
     * quando a seleção de alvos é feita em lote.
     *
     * Com `$conta`, soma a identificação que a conta guardou na ficha: o digitado nela vence, e o que veio de fonte
     * só preenche o que falta.
     *
     * @param  array<int, string>  $cpfs
     * @return array<string, array{dados_pf: array<string, string>, nome_oficial_conhecido: bool}>
     */
    public function identidadesConhecidas(array $cpfs, ?int $conta = null): array
    {
        $normalizados = collect($cpfs)
            ->map(fn ($cpf) => preg_replace('/\D/', '', (string) $cpf))
            ->filter(fn (string $cpf) => strlen($cpf) === 11)
            ->unique()
            ->values();

        if ($normalizados->isEmpty()) {
            return [];
        }

        $linhas = PrivCpfCadastro::whereIn('cpf', $normalizados)
            ->get([
                'cpf', 'nome', 'nome_oficial', 'birthdate', 'sexo', 'nome_mae', 'nome_pai',
                'uf_nascimento', 'uf', 'titulo_eleitoral',
            ])
            ->keyBy('cpf');

        $daConta = $conta === null ? [] : app(IdentificacaoDaPessoa::class)->conhecidas($conta, $normalizados->all());

        return $normalizados->mapWithKeys(function (string $cpf) use ($linhas, $daConta): array {
            $linha = $linhas->get($cpf);
            $grupos = $daConta[$cpf] ?? ['informado' => [], 'fonte' => []];

            return [$cpf => [
                'dados_pf' => array_diff_key($grupos['informado'], IdentificacaoDaPessoa::SO_DA_FICHA) + ($linha ? $this->identidadeDaLinha($linha) : []) + $grupos['fonte'],
                'nome_oficial_conhecido' => $linha !== null
                    && trim((string) ($linha->nome_oficial ?? '')) !== '',
            ]];
        })->all();
    }

    /** @return array<string, string> */
    private function identidadeDaLinha(PrivCpfCadastro $linha): array
    {
        // O nome oficial (RFB) tem precedência no prefill: é o que o antecedentes criminais exige
        // EXATO. Quando já resolvido, o formulário abre com ele e a fonte não toma 608.
        $nome = trim((string) ($linha->nome_oficial ?? '')) ?: (string) ($linha->nome ?? '');

        $out = [
            'nome' => $nome,
            // Filtra o que já está gravado, não só o que entra: perfis criados antes da janela
            // civil guardam nascimento parcial (`0002-04-08`), e devolvê-lo no prefill fazia o
            // usuário reexecutar a mesma consulta faturada com a mesma data podre. Sem valor o
            // campo abre vazio e ele digita — que é o desfecho certo.
            'birthdate' => (string) DataInformada::normalizar(
                $linha->birthdate ? $linha->birthdate->format('Y-m-d') : null
            ),
            'nome_mae' => (string) ($linha->nome_mae ?? ''),
            'sexo' => (string) ($linha->sexo ?? ''),
            'nome_pai' => (string) ($linha->nome_pai ?? ''),
            'uf_nascimento' => (string) ($linha->uf_nascimento ?? ''),
            'uf' => (string) ($linha->uf ?? ''),
            'titulo_eleitoral' => (string) ($linha->titulo_eleitoral ?? ''),
        ];

        return array_filter($out, fn ($v) => $v !== '');
    }

    /**
     * Nome civil oficial (RFB) já resolvido para este CPF, ou null. Duplo papel: valor a usar no
     * antecedentes E flag "já verificado" — enquanto null, o painel oferece a verificação paga
     * (cadastro_pf); preenchido, reutiliza de graça. Resolve 1× por CPF (padrão da IM).
     */
    public function nomeOficialConhecido(string $cpf): ?string
    {
        $cpf = preg_replace('/\D/', '', $cpf);
        if (strlen($cpf) !== 11) {
            return null;
        }

        $nome = trim((string) PrivCpfCadastro::where('cpf', $cpf)->value('nome_oficial'));

        return $nome !== '' ? $nome : null;
    }

    /**
     * Nome que dá para tratar como IDENTIDADE conhecida deste CPF: o oficial da Receita, ou o
     * guardado quando tem nome e sobrenome. Um nome solto ("Gabriel") pode ter sido digitado às
     * pressas num formulário; devolvê-lo como "já conhecido" pulava a descoberta paga e deixava a
     * investigação inteira com o primeiro nome (bug de 2026-09-24).
     */
    public function nomeConfiavel(string $cpf): ?string
    {
        if (($oficial = $this->nomeOficialConhecido($cpf)) !== null) {
            return $oficial;
        }

        $nome = trim((string) ($this->identidadeConhecida($cpf)['nome'] ?? ''));

        return \App\Services\Consultas\NomeOficialNaFicha::completo($nome) ? $nome : null;
    }

    /**
     * Persiste (durável) a identidade OFICIAL vinda do `cadastro_pf` (Receita Federal).
     *
     * NÃO-DESTRUTIVO por decisão (opção A): o `nome_oficial` é autoritativo e SOBRESCREVE (é o que
     * o antecedentes exige exato), mas o `nome` DIGITADO é preservado (COALESCE) — fica de rótulo/
     * fallback e não some no meio de um lote que já usa o nome digitado em busca nominal.
     *
     * 🔴 O nascimento da RFB **SOBRESCREVE** o digitado. Antes só entrava em perfil sem nascimento,
     * e era justamente o perfil com data errada que precisava dele: a data podre bloqueava a
     * correção vinda da própria fonte oficial, e as fontes seguintes queimavam `608` faturado com
     * ela. Aqui a Receita é a verdade; quando ela não devolve nada, `null` preserva o guardado.
     * Acessório — nunca derruba a consulta.
     */
    public function registrarNomeOficial(string $cpf, ?string $nomeOficial, ?string $birthdate = null): void
    {
        $cpf = preg_replace('/\D/', '', $cpf);
        $nomeOficial = trim((string) $nomeOficial);
        if (strlen($cpf) !== 11 || $nomeOficial === '') {
            return;
        }

        $birthdate = DataInformada::normalizar($birthdate);

        try {
            DB::statement('
                INSERT INTO priv_cpf_cadastro (cpf, nome, nome_oficial, birthdate, created_at, updated_at)
                VALUES (?, ?, ?, ?, NOW(), NOW())
                ON CONFLICT (cpf) DO UPDATE SET
                    nome_oficial = EXCLUDED.nome_oficial,
                    nome = COALESCE(priv_cpf_cadastro.nome, EXCLUDED.nome),
                    birthdate = COALESCE(EXCLUDED.birthdate, priv_cpf_cadastro.birthdate),
                    updated_at = NOW()
            ', [$cpf, $nomeOficial, $nomeOficial, $birthdate]);
        } catch (\Throwable $e) {
            Log::warning('Falha ao registrar nome oficial PF', ['cpf' => $cpf, 'erro' => $e->getMessage()]);
        }
    }

    /**
     * Registra uma operação/documento fiscal.
     * Valida se nfe_id já existe para evitar duplicatas.
     *
     * @param  array  $data  Dados da operação
     * @return PrivCpfOperacao|null Retorna null se nfe_id já existe
     */
    public function registrarOperacao(array $data): ?PrivCpfOperacao
    {
        // Validar se nfe_id já existe (se fornecida)
        if (! empty($data['nfe_id'])) {
            $exists = PrivCpfOperacao::where('nfe_id', $data['nfe_id'])->exists();
            if ($exists) {
                Log::debug('Operação já registrada (nfe_id duplicada)', [
                    'nfe_id' => $data['nfe_id'],
                ]);

                return null;
            }
        }

        // Normalizar valores decimais
        $normalized = $data;
        foreach (['valor_total', 'valor_mercadorias', 'valor_frete', 'valor_desconto'] as $field) {
            if (isset($normalized[$field])) {
                $normalized[$field] = is_numeric($normalized[$field]) ? (float) $normalized[$field] : null;
            }
        }

        // Normalizar CNPJ
        if (isset($normalized['cnpj_empresa'])) {
            $normalized['cnpj_empresa'] = Documento::normalizar($normalized['cnpj_empresa']);
        }

        return PrivCpfOperacao::create($normalized);
    }

    /**
     * Atualiza ou cria relacionamento CPF ↔ CNPJ (incrementa contadores).
     *
     * @param  int  $cpfId  ID do cadastro CPF
     * @param  string  $cnpj  CNPJ do parceiro comercial
     * @param  string  $razaoSocial  Nome da empresa
     * @param  string  $tipoRelacao  'FORNECEDOR', 'CLIENTE', 'TRANSPORTADOR'
     * @param  float  $valor  Valor da operação
     * @param  string  $dataOperacao  Data da operação (formato Y-m-d)
     */
    public function atualizarRelacionamento(
        int $cpfId,
        string $cnpj,
        string $razaoSocial,
        string $tipoRelacao,
        float $valor,
        string $dataOperacao
    ): PrivCpfRelacionamento {
        $cnpj = Documento::normalizar($cnpj);

        if (empty($cnpj) || strlen($cnpj) !== 14) {
            throw new \InvalidArgumentException('CNPJ inválido: deve conter 14 dígitos');
        }

        if (! in_array($tipoRelacao, ['FORNECEDOR', 'CLIENTE', 'TRANSPORTADOR'], true)) {
            throw new \InvalidArgumentException('Tipo de relação inválido: '.$tipoRelacao);
        }

        // Validar formato da data
        $dataObj = \DateTime::createFromFormat('Y-m-d', $dataOperacao);
        if (! $dataObj) {
            throw new \InvalidArgumentException('Data inválida: '.$dataOperacao);
        }

        // Usar UPSERT com incremento via SQL raw para PostgreSQL
        $sql = '
            INSERT INTO priv_cpf_relacionamentos (
                cpf_id, cnpj, razao_social, tipo_relacao,
                total_operacoes, valor_total, primeira_operacao, ultima_operacao,
                created_at, updated_at
            )
            VALUES (?, ?, ?, ?, 1, ?, ?, ?, NOW(), NOW())
            ON CONFLICT (cpf_id, cnpj, tipo_relacao) DO UPDATE SET
                total_operacoes = priv_cpf_relacionamentos.total_operacoes + 1,
                valor_total = priv_cpf_relacionamentos.valor_total + EXCLUDED.valor_total,
                primeira_operacao = COALESCE(
                    LEAST(priv_cpf_relacionamentos.primeira_operacao, EXCLUDED.primeira_operacao),
                    EXCLUDED.primeira_operacao
                ),
                ultima_operacao = GREATEST(priv_cpf_relacionamentos.ultima_operacao, EXCLUDED.ultima_operacao),
                razao_social = COALESCE(EXCLUDED.razao_social, priv_cpf_relacionamentos.razao_social),
                updated_at = NOW()
        ';

        DB::statement($sql, [
            $cpfId,
            $cnpj,
            $razaoSocial ?: null,
            $tipoRelacao,
            $valor,
            $dataOperacao,
            $dataOperacao,
        ]);

        return PrivCpfRelacionamento::where('cpf_id', $cpfId)
            ->where('cnpj', $cnpj)
            ->where('tipo_relacao', $tipoRelacao)
            ->firstOrFail();
    }

    /**
     * Processa um participante completo do EFD (cadastro + operação + relacionamento).
     * Método de conveniência que orquestra os 3 anteriores.
     *
     * @param  array  $participante  Dados do registro 0150 (cadastro)
     * @param  array  $operacao  Dados do documento fiscal (C100, C170, D100)
     */
    public function processarParticipanteEfd(array $participante, array $operacao): void
    {
        try {
            // 1. Upsert cadastro
            $cadastro = $this->upsertCadastro($participante);

            // 2. Registrar operação
            $operacao['cpf_id'] = $cadastro->id;
            $operacaoRegistrada = $this->registrarOperacao($operacao);

            // Se a operação já existia (nfe_id duplicada), não atualiza relacionamento
            if (! $operacaoRegistrada) {
                return;
            }

            // 3. Atualizar relacionamento
            $cnpjEmpresa = Documento::normalizar($operacao['cnpj_empresa'] ?? '');
            $tipoRelacao = $this->mapearTipoParticipacao($operacao['tipo_participacao'] ?? '');
            $valor = (float) ($operacao['valor_total'] ?? 0);
            $dataOperacao = $operacao['data_operacao'] ?? $operacao['data_emissao'] ?? date('Y-m-d');

            if (! empty($cnpjEmpresa) && ! empty($tipoRelacao) && $valor > 0) {
                $this->atualizarRelacionamento(
                    $cadastro->id,
                    $cnpjEmpresa,
                    $operacao['razao_social_empresa'] ?? '',
                    $tipoRelacao,
                    $valor,
                    $dataOperacao
                );
            }
        } catch (\Exception $e) {
            Log::error('Erro ao processar participante EFD', [
                'participante' => $participante,
                'operacao' => $operacao,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    /**
     * Mapeia tipo_participacao para tipo_relacao.
     */
    private function mapearTipoParticipacao(string $tipoParticipacao): string
    {
        $tipo = strtoupper(trim($tipoParticipacao));

        return match ($tipo) {
            'FORNECEDOR', 'FORN' => 'FORNECEDOR',
            'CLIENTE', 'CLI' => 'CLIENTE',
            'TRANSPORTADOR', 'TRANSP' => 'TRANSPORTADOR',
            default => 'CLIENTE', // Default
        };
    }
}
