<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\ParticipanteGrupo;
use App\Support\ConsultaPorAlvo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Etapa 1 da consulta pelo alvo (piloto). Só lê: quem cria alvo, casa lista e cobra é o
 * ConsultaController de sempre. docs/produtos/consulta-cnpj/fluxo-por-alvo.md
 */
class ConsultaAlvosController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function index(Request $request)
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }
        if (! ConsultaPorAlvo::liberada()) {
            return redirect('/app/consultas');
        }

        $dados = [
            'limiteRelacao' => ConsultaPorAlvo::LIMITE_RELACAO,
            'buscaNome' => $this->ofertaBuscaNome(),
            // Vindos da tradução da tela antiga (ConsultaController::destinoNoFluxoPorAlvo):
            // documento fora da carteira abre no campo de busca, e o resto da query (fonte, kit,
            // campos do imóvel) segue no "Escolher fontes" para a etapa 2 pré-marcar.
            'documentoInicial' => \App\Support\Documento::normalizar(is_string($request->query('documento')) ? $request->query('documento') : ''),
            // Matrícula digitada na porta pública (ConsultaPretendida): abre o modal "Consultar
            // matrícula" com o número; UF, município e cartório continuam sendo escolhidos nele.
            'matriculaInicial' => \App\Support\Publico\ConsultaPretendida::normalizarMatricula(
                is_string($request->query('matricula')) ? $request->query('matricula') : ''
            ) ?? '',
            // Busca da tela inicial (App\Support\BuscaInicio): placa abre a entrada "Veículo · placa"
            // com o valor (o chip trancado continua explicando a trava para quem não tem a fonte);
            // texto não reconhecido vai para o campo de busca, onde a própria tela valida.
            'entradaInicial' => $request->query('entrada') === 'placa' ? 'placa' : '',
            'placaInicial' => is_string($request->query('placa')) ? mb_substr(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $request->query('placa')) ?? ''), 0, 8) : '',
            'buscaInicial' => is_string($request->query('busca')) ? mb_substr(trim($request->query('busca')), 0, 120) : '',
            // `?filiais=CNPJ`: abre a lista de matriz e filiais (ficha do cliente, resultado da consulta).
            'filiaisInicial' => \App\Support\Documento::normalizar(is_string($request->query('filiais')) ? mb_substr($request->query('filiais'), 0, 20) : ''),
            'repasse' => http_build_query(collect($request->query())
                ->except(['documento', 'matricula', 'alvo', 'fluxo', 'clientes', 'participantes', 'filiais', 'entrada', 'placa', 'busca'])
                ->filter(fn ($v) => is_string($v) && $v !== '')
                ->all()),
            // Chips de entrada que a conta ainda não pode usar. O chip continua VISÍVEL para todos
            // (mostra que dá para começar por telefone ou placa), mas trancado: a fonte de cada um
            // só roda na conta habilitada (FonteSensivel). É UX — a trava de verdade segue no
            // catálogo e no /executar.
            'entradasBloqueadas' => array_keys(array_filter([
                'nome' => ! \App\Support\FonteSensivel::liberada('busca_cpf_por_nome'),
                'telefone' => ! \App\Support\FonteSensivel::liberada('titular_telefone'),
                'placa' => ! \App\Support\FonteSensivel::liberada('confirmacao_veicular'),
            ])),
            // Matrícula, telefone ou placa sem ninguém selecionado vão direto, associados à empresa
            // própria da conta (EnsureEmpresaPropriaExists garante que ela existe). A associação só
            // organiza o lote: não afirma quem é o titular do bem ou da linha.
            'empresaPropriaRef' => ($propria = Auth::user()->empresaPropria()) ? 'cliente:'.$propria->id : '',
            'grupos' => ParticipanteGrupo::where('user_id', Auth::id())
                // Mesma contagem que a expansão do grupo devolve (getParticipantesGrupo só leva CNPJ).
                // Alias próprio: o model tem accessor `participantes_count`, que sobrescreveria o
                // withCount com uma contagem sem filtro (e uma query por grupo).
                ->withCount(['participantes as empresas_count' => fn ($q) => $q->somenteCnpj()])
                ->orderBy('nome')
                ->get(['id', 'nome'])
                ->map(fn ($g) => ['id' => $g->id, 'nome' => $g->nome, 'total' => (int) $g->empresas_count]),
        ];

        $view = 'autenticado.consulta.alvos';
        if ($this->isAjaxRequest($request)) {
            return response(view($view, $dados)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, ['initialView' => $view] + $dados);
    }

    private function ofertaBuscaNome(): array
    {
        $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
        $oferta = app(\App\Services\Relatorios\DescobrirAlvoRelatorio::class)->opcoes(Auth::user()->accountOwner())['PF'];
        $oferta['disponivel'] = $oferta['disponivel']
            && in_array('busca_cpf_por_nome', $catalogo->chavesDisponiveis(userId: Auth::id()), true);

        return $oferta;
    }

    /** Descoberta paga no modal da etapa 1; não cria cliente nem lote de fontes. */
    public function descobrirNome(Request $request, \App\Services\Relatorios\DescobrirAlvoRelatorio $descoberta)
    {
        abort_unless(ConsultaPorAlvo::liberada(), 403);
        $min = (int) config('advocacia.sensivel.finalidade_min', 10);
        $dados = $request->validate([
            'nome' => 'required|string|max:120|regex:/^[\\p{L}\\s\\\'\\-\\.]+$/u',
            'finalidade' => "required|string|min:{$min}|max:2000",
            'preco_confirmado' => 'required|numeric|min:0',
            'idempotencia' => 'required|string|min:16|max:80|regex:/^[a-zA-Z0-9-]+$/',
        ]);
        abort_unless($this->ofertaBuscaNome()['disponivel'], 403, 'A busca por nome está indisponível para esta conta.');
        $owner = Auth::user()->accountOwner();
        $ator = app()->bound(\App\Support\AccountContext::class)
            ? app(\App\Support\AccountContext::class)->actor() : Auth::user();
        $resultado = $descoberta->executar($owner, $ator, $dados + ['tipo_pessoa' => 'PF'], 'consultas');
        if ($resultado['success']) {
            // O cadastro usa SOMENTE os candidatos e a finalidade guardados no servidor.
            $token = Str::random(48);
            Cache::put('consultas:descoberta:selecao:'.$token, [
                'owner_id' => $owner->id, 'ator_id' => $ator->id,
                'finalidade' => trim($dados['finalidade']), 'candidatos' => $resultado['candidatos'],
            ], now()->addDay());
            $resultado['selecao_token'] = $token;
        }

        return response()->json($resultado, $resultado['success'] ? 200 : 422);
    }

    /** Confirma um homônimo e guarda como cliente sem consultar/cobrar novamente. */
    public function guardarCpfDescoberto(Request $request)
    {
        abort_unless(ConsultaPorAlvo::liberada(), 403);
        $dados = $request->validate([
            'selecao_token' => 'required|string|size:48|alpha_num',
            'documento' => 'required|string|size:11',
        ]);
        $selecao = Cache::get('consultas:descoberta:selecao:'.$dados['selecao_token']);
        $ator = app()->bound(\App\Support\AccountContext::class)
            ? app(\App\Support\AccountContext::class)->actor() : Auth::user();
        abort_unless($selecao && (int) $selecao['owner_id'] === (int) Auth::id()
            && (int) $selecao['ator_id'] === (int) $ator->id, 422, 'A busca expirou ou não pertence a esta conta.');
        $candidato = collect($selecao['candidatos'])->firstWhere('documento', $dados['documento']);
        abort_unless($candidato, 422, 'Escolha uma pessoa devolvida por esta busca.');
        $lock = Cache::lock('consultas:descoberta:guardar:'.Auth::id().':'.$dados['documento'], 30);
        abort_unless($lock->get(), 409, 'Este cliente está sendo salvo. Aguarde.');
        try {
            $cadastro = Request::create($request->path(), 'POST', [
                'documento' => $candidato['documento'], 'nome' => $candidato['nome'],
                'associacao' => \App\Support\VinculoParticipante::NOVO_CLIENTE,
                'finalidade' => $selecao['finalidade'],
            ]);
            $resposta = app(ConsultaController::class)->resolverAlvo($cadastro);
            $resultado = $resposta->getData(true);
            if ($resultado['success'] ?? false) {
                $data = \App\Support\DataInformada::normalizar($candidato['nascimento'] ?? null);
                $identidade = array_filter([
                    'nome' => $candidato['nome'], 'birthdate' => $data,
                    'sexo' => $candidato['sexo'] ?? null,
                ]);
                app(\App\Services\PrivCpfDataService::class)->lembrarIdentidade($candidato['documento'], $identidade);
                $resultado['dados_pf'] = $identidade;
                $resultado['nascimento'] = $candidato['nascimento'] ?? null;
                $resultado['sexo'] = $candidato['sexo'] ?? null;
                $resposta->setData($resultado);
            }

            return $resposta;
        } finally {
            $lock->release();
        }
    }

    public function atalhos(Request $request)
    {
        if (! ConsultaPorAlvo::liberada()) {
            return response()->json(['success' => false, 'error' => 'Recurso indisponível.'], 403);
        }

        $hojeSp = \Carbon\CarbonImmutable::now('America/Sao_Paulo')->startOfDay();

        return response()->json([
            'success' => true,
            'atalhos' => app(\App\Services\Consultas\AtalhosCarteira::class)->montar((int) Auth::id(), $hojeSp),
        ]);
    }

    public function previa(Request $request)
    {
        if (! ConsultaPorAlvo::liberada()) {
            return response()->json(['success' => false, 'error' => 'Recurso indisponível.'], 403);
        }

        $cnpj = \App\Support\Documento::normalizar((string) $request->input('documento', ''));
        if (strlen($cnpj) !== 14 || ! \App\Support\Cnpj::valido($cnpj)) {
            return response()->json(['success' => false, 'error' => 'Informe um CNPJ válido.'], 422);
        }

        $ficha = app(\App\Services\Investigacao\FichaCadastralPublica::class);
        $resposta = $ficha->consultar($cnpj);
        $status = (string) ($resposta['status'] ?? 'indisponivel');
        $dados = $status === 'sucesso' && is_array($resposta['dados'] ?? null) ? $ficha->paraGrafo($resposta['dados']) : null;

        $userId = (int) Auth::id();
        $naCarteira = null;
        if ($c = \App\Models\Cliente::where('user_id', $userId)->whereRaw(\App\Support\Documento::sqlChave('documento').' = ?', [$cnpj])->first(['id'])) {
            $naCarteira = "cliente:{$c->id}";
        } elseif ($p = \App\Models\Participante::where('user_id', $userId)->where('documento', $cnpj)->first(['id'])) {
            $naCarteira = "participante:{$p->id}";
        }

        return response()->json([
            'success' => true,
            'status' => $status,
            'ficha' => $dados ? array_intersect_key($dados, array_flip([
                'razao_social', 'situacao_cadastral', 'uf', 'municipio', 'data_inicio_atividade', 'porte', 'cnae_principal',
            ])) : null,
            'na_carteira' => $naCarteira,
        ]);
    }

    /**
     * Guarda na carteira, como cliente, os CNPJs que ainda não estão nela (lista colada ou busca).
     * Lote pequeno por chamada: a tela manda os documentos em série, de
     * `GuardarCnpjsNaCarteira::MAX_POR_CHAMADA` em `MAX_POR_CHAMADA`. CPF fica de fora (LGPD).
     */
    public function guardarNaCarteira(Request $request, \App\Actions\Consultas\GuardarCnpjsNaCarteira $guardar)
    {
        if (! ConsultaPorAlvo::liberada()) {
            return response()->json(['success' => false, 'error' => 'Recurso indisponível.'], 403);
        }

        $max = \App\Actions\Consultas\GuardarCnpjsNaCarteira::MAX_POR_CHAMADA;
        $validated = $request->validate([
            'documentos' => 'required|array|min:1|max:'.$max,
            'documentos.*' => 'required|string|max:20',
        ]);

        return response()->json([
            'success' => true,
            'resultados' => $guardar->execute(Auth::user(), $validated['documentos']),
        ]);
    }

    /** "Você já consultou" — docs/produtos/consulta-cnpj/historico-por-identificador.md */
    public function jaConsultados(Request $request, \App\Services\Consultas\HistoricoPorIdentificador $historico)
    {
        abort_unless(Auth::check() && ConsultaPorAlvo::liberada(), 403);
        $termo = $request->query('termo');
        $termo = is_string($termo) ? trim($termo) : '';
        // A gaveta aceita e-mails de até 254 caracteres. Cortar um endereço pode buscar outro.
        if (str_contains($termo, '@')) {
            $termo = strlen($termo) <= 254 ? $termo : '';
        } else {
            $termo = mb_substr($termo, 0, 80);
        }

        return response()->json([
            'grupos' => $historico->buscar(Auth::user(), $termo),
            'encontrados' => $historico->encontrados(Auth::user(), $termo),
        ]);
    }
}
