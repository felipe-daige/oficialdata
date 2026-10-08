<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\ParticipanteGrupo;
use App\Support\ConsultaPorAlvo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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
            // Vindos da tradução da tela antiga (ConsultaController::destinoNoFluxoPorAlvo):
            // documento fora da carteira abre no campo de busca, e o resto da query (fonte, kit,
            // campos do imóvel) segue no "Escolher fontes" para a etapa 2 pré-marcar.
            'documentoInicial' => \App\Support\Documento::normalizar(is_string($request->query('documento')) ? $request->query('documento') : ''),
            'repasse' => http_build_query(collect($request->query())
                ->except(['documento', 'alvo', 'fluxo', 'clientes', 'participantes'])
                ->filter(fn ($v) => is_string($v) && $v !== '')
                ->all()),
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
        $termo = is_string($request->query('termo')) ? mb_substr($request->query('termo'), 0, 80) : '';

        return response()->json([
            'grupos' => $historico->buscar(Auth::user(), $termo),
            'encontrados' => $historico->encontrados(Auth::user(), $termo),
        ]);
    }
}
