<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\Certidao;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoAssinatura;
use App\Support\FonteSemVeredito;
use App\Support\Monitoramento\RenovacaoCertidao;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Aba Vencimentos (Consultas) e o liga/desliga da renovação automática de certidão.
 * Spec: docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md
 */
class CertidaoVencimentoController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    private const FILTROS = ['todas', '15', 'vencidas', 'renovando'];

    public function __construct(private RenovacaoCertidao $renovacao) {}

    public function index(Request $request)
    {
        $this->exigirHabilitada();

        $userId = (int) Auth::id();
        $filtro = in_array($request->query('filtro'), self::FILTROS, true) ? (string) $request->query('filtro') : 'todas';
        $busca = trim((string) $request->query('q', ''));
        $hoje = CarbonImmutable::now('America/Sao_Paulo')->startOfDay();
        $indice = $this->renovacao->indiceAssinaturas($userId);

        // Sem validade entra só com apontamento (CND Estadual recusada): é a que se acompanha até
        // regularizar. O apontamento é do classificador canônico, que não roda em SQL — os status
        // distintos da conta são poucos, então classifica no PHP e filtra por eles.
        $statusComApontamento = Certidao::where('user_id', $userId)
            ->whereNull('valida_ate')
            ->distinct()
            ->pluck('status')
            ->filter(fn ($s) => RenovacaoCertidao::temApontamento($s))
            ->values()
            ->all();

        $query = Certidao::where('user_id', $userId)
            ->where(fn ($q) => $q->whereNotNull('valida_ate')
                ->orWhere(fn ($q) => $q->whereNotNull('emitida_em')->whereIn('status', $statusComApontamento ?: ['']))
            )
            ->whereNotIn('tipo', FonteSemVeredito::CHAVES)
            ->with(['participante:id,razao_social', 'cliente:id,razao_social,nome'])
            ->orderByRaw('valida_ate ASC NULLS LAST')
            ->orderBy('id');

        // Datas calculadas no PHP (SP), nunca CURRENT_DATE do banco.
        match ($filtro) {
            '15' => $query->whereBetween('valida_ate', [$hoje->toDateString(), $hoje->addDays(15)->toDateString()]),
            'vencidas' => $query->where('valida_ate', '<', $hoje->toDateString()),
            'renovando' => $query->whereIn('id', $this->certidoesRenovando($indice)),
            default => null,
        };

        if ($busca !== '') {
            $digitos = preg_replace('/\D/', '', $busca);
            $query->where(fn ($q) => $q
                ->when($digitos !== '', fn ($q) => $q->orWhere('alvo_documento', 'like', $digitos.'%'))
                ->orWhereHas('participante', fn ($q) => $q->where('razao_social', 'ilike', '%'.$busca.'%'))
                ->orWhereHas('cliente', fn ($q) => $q->where('razao_social', 'ilike', '%'.$busca.'%')->orWhere('nome', 'ilike', '%'.$busca.'%')));
        }

        $certidoes = $query->paginate(50)->withQueryString();
        $linhas = $certidoes->getCollection()->map(function (Certidao $c) use ($indice, $hoje) {
            $ref = ($c->alvo_tipo === 'cliente' ? 'cliente:'.$c->cliente_id : 'participante:'.$c->participante_id);

            return [
                'certidao' => $c,
                'alvo' => $this->renovacao->nomeDoAlvo($c),
                'dias' => $c->valida_ate !== null
                    ? (int) $hoje->diffInDays(CarbonImmutable::parse($c->valida_ate->format('Y-m-d'), 'America/Sao_Paulo'), false)
                    : null,
                'pdf' => $this->renovacao->urlDoPdf($c),
                'estado' => $this->renovacao->estado($c, $indice[$ref][$c->tipo] ?? null),
            ];
        });

        $dados = compact('certidoes', 'linhas', 'filtro', 'busca');
        $view = 'autenticado.consulta.vencimentos';

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $dados)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, ['initialView' => $view] + $dados);
    }

    public function previa(Request $request): JsonResponse
    {
        $this->exigirHabilitada();

        // Sem certidão em mãos (acompanhar até emitir): a prévia sai do resultado da consulta.
        if ($request->filled('resultado_id')) {
            [$r, $chave] = $this->resultadoDaConta($request);

            return response()->json(['success' => true, 'previa' => $this->renovacao->previaEmissao($r, $chave)]);
        }

        $c = $this->certidaoDaConta((int) $request->query('certidao_id'));

        return response()->json(['success' => true, 'previa' => $this->renovacao->previa($c)]);
    }

    public function ligar(Request $request): JsonResponse
    {
        $this->exigirHabilitada();

        if ($request->filled('resultado_id')) {
            [$r, $chave] = $this->resultadoDaConta($request);
            try {
                $a = $this->renovacao->ligarEmissao($r, $chave);
            } catch (\DomainException $e) {
                return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
            }

            return $this->respostaControle($this->renovacao->estadoEmissao($r, $chave, $a));
        }

        $c = $this->certidaoDaConta((int) $request->input('certidao_id'));

        try {
            $a = $this->renovacao->ligar($c);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }

        return $this->respostaControle($this->renovacao->estado($c, $a));
    }

    public function desligar(Request $request, int $assinatura): JsonResponse
    {
        $this->exigirHabilitada();
        $a = MonitoramentoAssinatura::where('id', $assinatura)
            ->where('user_id', Auth::id())
            ->where('modo', MonitoramentoAssinatura::MODO_VENCIMENTO)
            ->firstOrFail();

        $this->renovacao->desligar($a);
        $c = $this->renovacao->certidaoDa($a);

        // Acompanhamento até emitir: o botão volta, relido do resultado.
        if ($c === null && $request->filled('resultado_id')) {
            [$r, $chave] = $this->resultadoDaConta($request);

            return $this->respostaControle($this->renovacao->estadoEmissao($r, $chave, null));
        }

        return $c !== null
            ? $this->respostaControle($this->renovacao->estado($c, null))
            : response()->json(['success' => true, 'estado' => ['ativa' => false], 'html' => '']);
    }

    /** O controle pronto, do mesmo partial da tela: o JS troca o nó e não repete o desenho. */
    private function respostaControle(array $estado): JsonResponse
    {
        return response()->json([
            'success' => true,
            'estado' => $estado,
            'html' => view('autenticado.consulta.partials._renovacao-controle', [
                'estado' => $estado,
                // A aba manda `compacto`: na célula da tabela, a faixa de destaque do card não cabe.
                'compacto' => request()->boolean('compacto'),
            ])->render(),
        ]);
    }

    /** @return array{0: ConsultaResultado, 1: string} resultado da CONTA e a chave da fonte */
    private function resultadoDaConta(Request $request): array
    {
        $chave = (string) $request->input('chave', '');
        abort_unless(preg_match('/^[a-z0-9_]{2,80}$/', $chave) === 1, 422);

        $r = ConsultaResultado::where('id', (int) $request->input('resultado_id'))
            ->whereHas('lote', fn ($q) => $q->where('user_id', Auth::id()))
            ->firstOrFail();

        return [$r, $chave];
    }

    private function certidaoDaConta(int $id): Certidao
    {
        return Certidao::where('id', $id)->where('user_id', Auth::id())->firstOrFail();
    }

    /** @return list<int> */
    private function certidoesRenovando(array $indice): array
    {
        $ids = [];
        foreach ($indice as $porTipo) {
            foreach ($porTipo as $a) {
                if ($a->status === 'ativo' && ($c = $this->renovacao->certidaoDa($a)) !== null) {
                    $ids[] = $c->id;
                }
            }
        }

        return $ids ?: [0];
    }

    private function exigirHabilitada(): void
    {
        abort_unless(RenovacaoCertidao::liberada(), 404);
    }
}
