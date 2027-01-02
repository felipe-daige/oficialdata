<?php

namespace App\Http\Controllers\Dashboard;

use App\Models\Investigacao;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Investigacao\AcervoInvestigativo;
use App\Services\Investigacao\AlvosSemDocumento;
use App\Services\Investigacao\CadastroPessoaEstudio;
use App\Services\Investigacao\ComplementarCnpjEstudio;
use App\Services\Investigacao\DescobrirIdentidadePorCpf;
use App\Services\Investigacao\DesfazerAlvo;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Investigacao\IdentificacaoDaPessoa;
use App\Services\Monitoramento\LoteColadoCnj;
use App\Services\PricingCatalogService;
use App\Services\PrivCpfDataService;
use App\Services\Relatorios\DescobrirAlvoRelatorio;
use App\Support\BuscaBens;
use App\Support\Cnpj;
use App\Support\ConsultaPorAlvo;
use App\Support\Cpf;
use App\Support\DataInformada;
use App\Support\Investigacao\ReconhecerAlvo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EstudioAlvoController
{
    private const LIMITE = 500;

    private const ESCOLHA = 'O número pode ser CPF ou celular. Escolha um dos dois para continuar.';

    private const SEM_CADASTRO = [
        'placa' => 'Reconheci uma placa.',
        'telefone' => 'Reconheci um telefone.',
        'email' => 'Reconheci um e-mail.',
        'nome' => 'Reconheci um nome.',
    ];

    public function __construct(
        private PricingCatalogService $pricing,
        private EstudioController $estudio,
        private CadastroPessoaEstudio $cadastro,
        private ComplementarCnpjEstudio $empresa,
        private DesfazerAlvo $desfazer,
        private LoteColadoCnj $processos,
    ) {}

    public function reconhecer(Request $request): JsonResponse
    {
        $conta = $this->estudio->conta();
        $this->caso($request, $conta);

        return $this->json(['itens' => $this->itens($request)]);
    }

    /**
     * O que a gaveta única mostra enquanto a pessoa digita, sem gravar, cobrar ou chamar fonte paga:
     * a ficha que já existe na conta, a prévia da busca de identidade do CPF, a ficha pública do
     * CNPJ (MinhaReceita, grátis e em cache), a oferta da busca de CPF pelo nome e o caso aberto do
     * mesmo documento, placa ou telefone.
     */
    public function previa(Request $request, DescobrirIdentidadePorCpf $identidade, FichaCadastralPublica $publica,
        DescobrirAlvoRelatorio $descoberta): JsonResponse
    {
        $conta = $this->estudio->conta();
        $dados = $request->validate(['valor' => 'required|string|max:255', 'tipo' => 'nullable|string|in:cpf,telefone']);
        $alvo = ReconhecerAlvo::reconhecer($dados['valor']);
        if (isset($alvo['ambiguo'])) {
            $alvo = array_column($alvo['candidatos'], null, 'tipo')[$dados['tipo'] ?? 'cpf'] ?? [];
        }
        $tipo = $alvo['tipo'] ?? null;
        $resposta = ['tipo' => $tipo];
        // Aviso de caso repetido: a gaveta mostra o caso aberto do mesmo alvo e nunca bloqueia.
        if (in_array($tipo, ['cpf', 'cnpj', 'placa', 'telefone'], true)
            && $caso = $this->estudio->casoAberto($request->user(), $tipo, $alvo['valor'])) {
            $resposta['caso_aberto'] = $caso;
        }

        if (in_array($tipo, ['cpf', 'cnpj'], true)) {
            $pessoa = DB::table('pessoas')->where(['user_id' => $conta, 'documento' => $alvo['valor']])->first(['id', 'nome', 'documento']);
            if ($pessoa) {
                $casos = DB::table('investigacao_pessoa')->where(['user_id' => $conta, 'pessoa_id' => $pessoa->id])->count();

                return $this->json($resposta + ['existente' => (array) $pessoa + ['casos' => $casos]]);
            }
        }
        if ($tipo === 'cpf') {
            $resposta['identidade'] = $this->ofertaIdentidade($request, $identidade, $alvo['valor'], DescobrirIdentidadePorCpf::aberta());
        } elseif ($tipo === 'cnpj') {
            // A ficha pública roda fora de `ConsultaLote`: a ida à origem conta nas grátis do dia, o
            // cache não. Esgotadas, a prévia não busca e o alvo segue podendo ser criado.
            $liberada = $this->pricing->gratuitaEstudioLiberada($request->user(), $alvo['valor']) || $publica->emCache($alvo['valor']);
            $ficha = $liberada ? $publica->consultar($alvo['valor']) : ['status' => 'esgotado'];
            $lida = ($ficha['status'] ?? '') === 'sucesso' && is_array($ficha['dados'] ?? null);
            if ($lida && ! ($ficha['do_cache'] ?? false)) {
                $this->pricing->contarGratuitaEstudio($request->user(), $alvo['valor']);
            }
            $empresa = $lida ? $publica->paraGrafo($ficha['dados']) : [];
            $resposta['empresa'] = $empresa ? array_intersect_key($empresa, array_flip(['razao_social', 'situacao_cadastral', 'data_inicio_atividade'])) : null;
            $resposta['socios'] = $lida ? $this->socios($ficha['dados']['qsa'] ?? []) : null;
            // Criar lê a mesma ficha do cache. Só quando a prévia não leu, criar ainda busca na origem
            // e gasta 1: `sobram` já desconta essa ida.
            $gratis = $this->pricing->gratuitoCapStatus($request->user(), ! $lida && $liberada ? 1 : 0);
            $resposta['gratis'] = $liberada ? array_diff_key($gratis, ['mensagem' => 0])
                : ['bloqueado' => true, 'mensagem' => PricingCatalogService::mensagemGratisEsgotado($gratis['limite'])] + $gratis;
        } elseif ($tipo === 'nome') {
            $resposta['busca'] = ConsultaPorAlvo::liberada()
                ? $descoberta->ofertaNome($request->user()->accountOwner(), (int) $request->user()->id)
                : ['disponivel' => false];
            $resposta['mesmo_nome'] = AlvosSemDocumento::mesmoNome($conta, $alvo['valor']);
        }

        return $this->json($resposta);
    }

    /**
     * O quadro societário da mesma ficha pública, só para mostrar na gaveta. Não grava nada: a ficha
     * da empresa já deriva os sócios sozinha, e as empresas sócias com CNPJ completo entram em
     * Pessoas quando a ficha abre, como em toda empresa. O CPF segue mascarado como a Receita
     * publica; nunca vira documento.
     *
     * @return array{total: int, itens: list<array{nome: string, qualificacao: ?string, tipo: ?string, documento: ?string}>}
     */
    private function socios(mixed $qsa): array
    {
        $itens = [];
        foreach (is_array($qsa) ? $qsa : [] as $socio) {
            $nome = is_array($socio) && is_string($socio['nome'] ?? null) ? trim($socio['nome']) : '';
            if ($nome === '') {
                continue;
            }
            $bruto = is_string($socio['cpf_cnpj'] ?? null) ? strtoupper(preg_replace('/[^0-9A-Za-z*]/', '', $socio['cpf_cnpj'])) : '';
            $documento = match (true) {
                ($socio['tipo'] ?? null) === 'PJ' && Cnpj::valido($bruto) => Cnpj::normalizar($bruto),
                (bool) preg_match('/^\*{3}\d{6}\*{2}$/', $bruto) => $bruto,
                default => null,
            };
            $itens[] = [
                'nome' => $nome,
                'qualificacao' => is_string($socio['qualificacao'] ?? null) ? trim($socio['qualificacao']) ?: null : null,
                'tipo' => in_array($socio['tipo'] ?? null, ['PF', 'PJ', 'estrangeiro'], true) ? $socio['tipo'] : null,
                'documento' => $documento,
            ];
        }

        return ['total' => count($itens), 'itens' => array_slice($itens, 0, 50)];
    }

    public function cadastrar(Request $request): JsonResponse
    {
        $conta = $this->estudio->conta();
        $caso = $this->caso($request, $conta);
        $dados = $request->validate([
            'valor' => 'required|string|max:255',
            'tipo' => 'nullable|string|max:20',
            'nome' => 'nullable|string|max:120',
            'nascimento' => 'nullable|string|max:10',
            'selecao_token' => 'nullable|string|size:48|alpha_num',
        ]);
        $alvo = ReconhecerAlvo::reconhecer($dados['valor']);
        if (isset($alvo['erro'])) {
            throw ValidationException::withMessages(['valor' => $alvo['erro']]);
        }

        $tipo = $dados['tipo'] ?? null;
        if (isset($alvo['ambiguo'])) {
            if ($tipo === null) {
                return $this->json($alvo + ['codigo' => 'tipo_ambiguo', 'mensagem' => self::ESCOLHA], 422);
            }
            $alvo = array_column($alvo['candidatos'], null, 'tipo')[$tipo] ?? null;
        }
        if (! $alvo || ($tipo !== null && $tipo !== $alvo['tipo'])) {
            throw ValidationException::withMessages(['tipo' => 'O tipo escolhido não corresponde ao valor. Confira o dado colado.']);
        }

        $tipo = $alvo['tipo'];
        if (isset(self::SEM_CADASTRO[$tipo])) {
            return $this->json($alvo + ['codigo' => 'tipo_sem_cadastro',
                'mensagem' => self::SEM_CADASTRO[$tipo].' Para criar uma ficha, informe o CPF ou CNPJ.'], 422);
        }
        if ($tipo === 'processo') {
            $conferencia = $this->processos->conferir($request->user(), $alvo['valor']);
            $item = $conferencia['itens'][0];

            return $this->json($alvo + [
                'preco' => $conferencia['custo_agora'],
                'custo_mensal_estimado' => $conferencia['custo_mensal_estimado'],
                'grupo' => $item['grupo'],
                'motivo' => $item['motivo'],
            ]);
        }

        $nome = $tipo === 'cpf' ? ($dados['nome'] ?? null) : null;
        $identidade = $tipo === 'cpf' ? $this->identidade($request, $conta, $alvo['valor'], $dados) : [];
        $nome = $identidade['nome'] ?? $nome;
        $ficha = $this->cadastro->cadastrar($conta, $alvo['valor'], $nome, $caso);
        if ($identidade) {
            app(PrivCpfDataService::class)->lembrarIdentidade($alvo['valor'], $identidade);
            $this->guardarNascimentoDigitado($conta, $alvo['valor'], $dados);
        }
        if ($ficha['criada'] && $tipo === 'cnpj') {
            $ficha += $this->empresa->executar($request->user(), $conta, $ficha['id'], $alvo['valor']);
        }

        return $this->json($ficha + ['tipo' => $tipo], $ficha['criada'] ? 201 : 200);
    }

    /**
     * O homônimo escolhido na busca de CPF pelo nome entra com o NOME COMPLETO e o nascimento que a
     * busca devolveu, lidos do servidor pelo `selecao_token` (nunca do navegador). Sem a busca, o
     * nascimento digitado só preenche o perfil PF que ainda não tem data: nunca troca uma data
     * que veio de fonte.
     *
     * @return array{nome?: string, birthdate?: string, sexo?: string}
     */
    private function identidade(Request $request, int $conta, string $cpf, array $dados): array
    {
        if (! empty($dados['selecao_token'])) {
            $selecao = Cache::get('consultas:descoberta:selecao:'.$dados['selecao_token']);
            $candidato = is_array($selecao) && (int) $selecao['owner_id'] === $conta && (int) $selecao['ator_id'] === (int) $request->user()->id
                ? collect($selecao['candidatos'])->firstWhere('documento', $cpf) : null;
            if (! $candidato) {
                throw ValidationException::withMessages(['selecao_token' => 'A busca expirou ou não devolveu este CPF. Busque de novo.']);
            }

            return array_filter([
                'nome' => trim((string) $candidato['nome']),
                'birthdate' => DataInformada::normalizar($candidato['nascimento'] ?? null),
                'sexo' => $candidato['sexo'] ?? null,
            ]);
        }
        if (empty($dados['nascimento'])) {
            return [];
        }
        $data = DataInformada::normalizar($dados['nascimento']);
        if ($data === null) {
            throw ValidationException::withMessages(['nascimento' => 'Confira a data de nascimento, no formato dd/mm/aaaa.']);
        }

        return empty(app(PrivCpfDataService::class)->identidadeConhecida($cpf)['birthdate']) ? ['birthdate' => $data] : [];
    }

    public function guardar(Request $request, AlvosSemDocumento $alvos): JsonResponse
    {
        $conta = $this->estudio->conta();
        $dados = $request->validate([
            'tipo' => 'required|string|in:placa,telefone,email,imovel,nome',
            'caso_id' => 'nullable|integer|min:1',
            'apelido' => 'nullable|string|max:120',
            'finalidade' => 'nullable|string|max:2000',
            'pessoa_id' => 'prohibited',
            'outra' => 'sometimes|boolean',
        ] + ($request->input('tipo') === 'imovel' ? [
            'valor' => 'required|array:uf,municipio,cartorio,valor',
            'valor.uf' => 'required|string|size:2',
            'valor.municipio' => 'required|string|max:120',
            'valor.cartorio' => 'required|integer|min:1|max:9999',
            'valor.valor' => 'required|string|max:40',
        ] : ['valor' => 'required|string|max:255']));
        $alvo = $alvos->guardar($conta, $dados);

        return $this->json($alvo, $alvo['criado'] ? 201 : 200);
    }

    public function guardados(Request $request): JsonResponse
    {
        $conta = $this->estudio->conta();
        $caso = $this->caso($request, $conta);
        $dados = $request->validate(['q' => 'nullable|string|max:100', 'antes' => 'nullable|integer|min:1', 'sem_dono' => 'nullable|boolean']);

        return $this->json(AlvosSemDocumento::listar($conta, $caso, $dados['q'] ?? '', $dados['antes'] ?? null, (bool) ($dados['sem_dono'] ?? false)));
    }

    /** A ficha só com o nome e a oferta da busca que descobre o CPF. Não cobra nem chama fonte. */
    public function fichaNome(Request $request, AlvosSemDocumento $alvos, DescobrirAlvoRelatorio $descoberta, int $alvo): JsonResponse
    {
        $ficha = $alvos->ficha($this->estudio->conta(), $alvo);
        $busca = ConsultaPorAlvo::liberada()
            ? $descoberta->ofertaNome($request->user()->accountOwner(), (int) $request->user()->id) : ['disponivel' => false];

        return $this->json($ficha + ['busca' => $busca]);
    }

    public function confirmarCpf(Request $request, AlvosSemDocumento $alvos, int $alvo): JsonResponse
    {
        $conta = $this->estudio->conta();
        $dados = $request->validate(['cpf' => 'required|string|max:20', 'nascimento' => 'nullable|string|max:10', 'selecao_token' => 'nullable|string|size:48|alpha_num']);
        $cpf = Cpf::digitos($dados['cpf']);
        if (! Cpf::valido($cpf)) {
            throw ValidationException::withMessages(['cpf' => 'Confira o CPF. Os números não batem.']);
        }
        $identidade = $this->identidade($request, $conta, $cpf, $dados);
        $ficha = $alvos->confirmarCpf($conta, $alvo, $cpf, $identidade['nome'] ?? null);
        if ($identidade) {
            app(PrivCpfDataService::class)->lembrarIdentidade($cpf, $identidade);
            $this->guardarNascimentoDigitado($conta, $cpf, $dados);
        }

        return $this->json($ficha);
    }

    /**
     * O básico que falta numa ficha já criada e a busca que o preenche. Não cobra nem chama fonte.
     * Na empresa falta só a razão social, e a busca é a leitura grátis da Receita.
     * Sem a busca de identidade aberta para a conta, oferece o cadastro do Quod, que também devolve
     * nome e nascimento e roda pela gaveta de Consultas.
     */
    public function identidadeDaFicha(Request $request, DescobrirIdentidadePorCpf $identidade, CatalogoFontesAvulsas $catalogo, FichaCadastralPublica $publica, int $pessoa): JsonResponse
    {
        $ficha = $this->fichaDaConta($this->estudio->conta(), $pessoa);
        if (Cnpj::valido($ficha->documento) && trim((string) $ficha->nome) === '') {
            $liberada = $this->pricing->gratuitaEstudioLiberada($request->user(), $ficha->documento) || $publica->emCache($ficha->documento);

            return $this->json(['falta' => ['nome'], 'busca' => ['disponivel' => $liberada, 'preco' => 0, 'na_cota' => false, 'receita' => true]]);
        }
        if (! Cpf::valido($ficha->documento)) {
            return $this->json(['falta' => []]);
        }
        $nascimento = app(PrivCpfDataService::class)->identidadeConhecida($ficha->documento)['birthdate'] ?? null;
        $falta = array_keys(array_filter([
            'nome' => trim((string) $ficha->nome) === '',
            'nascimento' => ! $nascimento,
        ]));
        if (! $falta) {
            return $this->json(['falta' => []]);
        }

        // Na ficha, contas sem Busca Bens recebem a oferta mais barata do Quod.
        $busca = $this->ofertaIdentidade($request, $identidade, $ficha->documento, BuscaBens::liberada());
        // O nome já é conhecido e o nascimento não: a busca devolveria o mesmo que já se sabe.
        if (($busca['conhecida'] ?? false) && $falta === ['nascimento']) {
            $busca = ['disponivel' => false];
        }
        if (! $busca['disponivel']) {
            $quod = collect($catalogo->gruposPorChave($request->user()->accountOwner()->id, ['cadastro_quod']))
                ->pluck('fontes')->flatten(1)->firstWhere('chave', 'cadastro_quod');
            if (($quod['estado'] ?? null) === 'disponivel' && ($quod['selecionavel'] ?? false)) {
                $preco = round($catalogo->precoDe('cadastro_quod', [], $request->user()->accountOwner()->id), 2);
                $busca = ['disponivel' => true, 'preco' => $preco, 'na_cota' => false, 'fonte' => 'cadastro_quod'];
            }
        }

        return $this->json(['falta' => $falta, 'busca' => $busca]);
    }

    /** Preenche só o que está vazio na ficha: nome já gravado e data que veio de fonte nunca são trocados. */
    public function completarIdentidade(Request $request, AcervoInvestigativo $acervo, int $pessoa): JsonResponse
    {
        $conta = $this->estudio->conta();
        $ficha = $this->fichaDaConta($conta, $pessoa);
        $empresa = Cnpj::valido($ficha->documento);
        abort_unless($empresa || Cpf::valido($ficha->documento), 422, 'Esta ficha não recebe nome por aqui.');
        if ($empresa && $request->boolean('receita')) {
            if (trim((string) $ficha->nome) === '') {
                $lida = $this->empresa->executar($request->user(), $conta, $pessoa, $ficha->documento);
                $ficha = $this->fichaDaConta($conta, $pessoa);
                abort_if(trim((string) $ficha->nome) === '', 422, str_contains($lida['aviso'] ?? '', 'ficha foi criada')
                    ? 'A Receita não respondeu agora. Tente de novo ou digite a razão social.' : ($lida['aviso'] ?? 'Digite a razão social.'));
            }

            return $this->json((array) $ficha);
        }
        $dados = $request->validate([
            'nome' => ['nullable', 'required_without:nascimento', 'string', 'max:120', 'regex:/\pL{2}/u'],
            'nascimento' => 'nullable|string|max:10',
        ], [
            'nome.required_without' => 'Digite o nome ou o nascimento.',
            'nome.regex' => 'Confira o nome. Use letras.',
        ]);

        if ($empresa) {
            unset($dados['nascimento']);
            abort_if(trim((string) ($dados['nome'] ?? '')) === '', 422, 'Digite a razão social.');
        }
        $identidade = $empresa ? [] : $this->identidade($request, $conta, $ficha->documento, $dados);
        $nome = $acervo->nomeInformado($ficha->documento, $dados['nome'] ?? null);
        if ($nome !== null) {
            DB::table('pessoas')->where(['user_id' => $conta, 'id' => $pessoa])
                ->whereRaw("coalesce(trim(nome), '') = ''")->update(['nome' => $nome]);
        }
        if ($identidade) {
            app(PrivCpfDataService::class)->lembrarIdentidade($ficha->documento, $identidade);
        }
        $this->guardarNascimentoDigitado($conta, $ficha->documento, $dados);

        return $this->json((array) $this->fichaDaConta($conta, $pessoa));
    }

    private function fichaDaConta(int $conta, int $pessoa): object
    {
        return DB::table('pessoas')->where(['user_id' => $conta, 'id' => $pessoa])->firstOrFail(['id', 'nome', 'documento']);
    }

    private function ofertaIdentidade(Request $request, DescobrirIdentidadePorCpf $identidade, string $cpf, bool $aberta): array
    {
        return $aberta && DescobrirIdentidadePorCpf::ligada()
            ? $identidade->previa($request->user(), $cpf) + ['disponivel' => true]
            : ['disponivel' => false];
    }

    /** O nascimento digitado aparece na ficha desta conta. O que veio da busca pelo nome não é digitado. */
    private function guardarNascimentoDigitado(int $conta, string $cpf, array $dados): void
    {
        if (empty($dados['selecao_token']) && ! empty($dados['nascimento'])) {
            app(IdentificacaoDaPessoa::class)->lembrar($conta, $cpf, ['nascimento' => $dados['nascimento']]);
        }
    }

    public function ligar(Request $request, AlvosSemDocumento $alvos, int $alvo): JsonResponse
    {
        $conta = $this->estudio->conta();
        $caso = $request->validate(['caso_id' => 'present|nullable|integer|min:1'])['caso_id'];

        return $this->json($alvos->ligar($conta, $alvo, $caso));
    }

    public function desfazerGuardado(Request $request, int $alvo): Response
    {
        $conta = $this->estudio->conta();
        $token = $request->input('desfazer');
        $this->desfazer->semDocumento($conta, $alvo, is_string($token) ? $token : '');

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }

    public function conferir(Request $request): JsonResponse
    {
        return $this->processarLista($request, false);
    }

    public function lote(Request $request): JsonResponse
    {
        return $this->processarLista($request, true);
    }

    private function processarLista(Request $request, bool $gravar): JsonResponse
    {
        $conta = $this->estudio->conta();
        $caso = $this->caso($request, $conta);
        $grupos = ['novos' => [], 'existentes' => [], 'invalidos' => [], 'sem_cadastro' => []];
        $documentos = [];
        foreach ($this->itens($request, lote: true) as $item) {
            if (isset($item['erro'])) {
                $grupos['invalidos'][] = $item + ['motivo' => $item['erro']];
            } elseif (in_array($item['tipo'], ['cpf', 'cnpj'], true)) {
                $documentos[] = $item;
            } else {
                $grupos['sem_cadastro'][] = $item;
            }
        }

        $valores = array_column($documentos, 'valor');
        if ($gravar) {
            $fichas = $this->cadastro->lote($conta, $valores, $caso);
        } else {
            $fichas = array_map(fn ($id) => ['id' => $id, 'criada' => false], $this->cadastro->existentes($conta, $valores));
        }
        foreach ($documentos as $item) {
            $ficha = $fichas[$item['valor']] ?? [];
            $grupo = ! $ficha || $ficha['criada'] ? 'novos' : 'existentes';
            $grupos[$grupo][] = $item + $ficha;
        }

        return $this->json($grupos);
    }

    private function itens(Request $request, bool $lote = false): array
    {
        $texto = $request->validate(['texto' => 'required|string|max:150000'])['texto'];
        // Contar antes de deduplicar, inclusive células na mesma linha de uma planilha.
        $linhas = preg_split('/\r\n?|\n/', $texto, self::LIMITE + 1);
        $itens = preg_split('/[\r\n;,\t]+/', $texto, self::LIMITE + 1, PREG_SPLIT_NO_EMPTY);
        if (count($linhas) > self::LIMITE || count($itens) > self::LIMITE) {
            throw ValidationException::withMessages(['texto' => 'Envie até 500 linhas e 500 alvos por vez. Divida a lista e tente de novo.']);
        }
        $lista = ReconhecerAlvo::reconhecerLista($texto, $lote);
        if (! $lista) {
            throw ValidationException::withMessages(['texto' => 'A lista está vazia. Cole ao menos um alvo.']);
        }

        return $lista;
    }

    /** Se a chamada partir de um caso, verificar a conta mesmo nas prévias sem gravação. */
    private function caso(Request $request, int $conta): ?int
    {
        $id = $request->validate(['caso_id' => 'nullable|integer|min:1'])['caso_id'] ?? null;
        if ($id !== null) {
            Investigacao::where('user_id', $conta)->findOrFail($id, ['id']);
        }

        return $id;
    }

    public function desfazer(Request $request, int $pessoa): Response
    {
        $conta = $this->estudio->conta();
        $token = $request->input('desfazer');
        $this->desfazer->executar($conta, $pessoa, is_string($token) ? $token : '');

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }

    private function json(array $dados, int $status = 200): JsonResponse
    {
        return response()->json($dados, $status)->header('Cache-Control', 'private, no-store');
    }
}
