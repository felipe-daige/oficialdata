<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\ConsultaPendencia;
use App\Services\Consultas\Saude\PendenciaHandlerRegistry;
use App\Services\Consultas\Saude\PendenciaService;
use Illuminate\Http\Request;

/**
 * Fila viva das consultas penduradas (docs/plataforma/camada-consultas/saude-fontes.md). Gate: EnsureAdmin na rota.
 *
 * Existe porque a retenção é dinheiro de cliente PARADO: sem uma tela que mostre o total em R$ e
 * a idade de cada pendência, o operador só descobriria um acúmulo quando alguém reclamasse.
 */
class AdminPendenciaFonteController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(
        private PendenciaService $servico,
        private PendenciaHandlerRegistry $handlers,
    ) {}

    public function index(Request $request)
    {
        $view = 'autenticado.admin.pendencias-fontes.index';

        $status = (string) $request->input('status', ConsultaPendencia::STATUS_AGUARDANDO);
        $fonte = (string) $request->input('fonte', '');

        $pendencias = ConsultaPendencia::query()
            ->when($status !== 'todas', fn ($q) => $q->where('status', $status))
            ->when($fonte !== '', fn ($q) => $q->where('fonte', $fonte))
            ->with(['user', 'lote'])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [ConsultaPendencia::STATUS_AGUARDANDO])
            ->orderBy('proximo_reteste_em')
            ->limit(300)
            ->get();

        $aguardando = ConsultaPendencia::aguardando();

        $data = [
            'pendencias' => $pendencias,
            'filtroStatus' => $status,
            'filtroFonte' => $fonte,
            // Contagem por status sob o recorte de FONTE: é o número de cada chip do filtro.
            'contagemStatus' => ConsultaPendencia::query()
                ->when($fonte !== '', fn ($q) => $q->where('fonte', $fonte))
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status'),
            'fontesComPendencia' => ConsultaPendencia::query()
                ->select('fonte')->distinct()->orderBy('fonte')->pluck('fonte'),
            'resumo' => [
                // O número que o operador tem de ver primeiro: dinheiro de cliente parado.
                'total_retido' => $this->servico->totalRetido(),
                'aguardando' => (clone $aguardando)->count(),
                'fontes_afetadas' => (clone $aguardando)->distinct('fonte')->count('fonte'),
                // Perto do teto = quem vai virar estorno em breve; é a fila que dói.
                'perto_do_teto' => (clone $aguardando)
                    ->whereNotNull('expira_em')
                    ->where('expira_em', '<=', now()->addHours(6))
                    ->count(),
            ],
            'statusLabels' => [
                ConsultaPendencia::STATUS_AGUARDANDO => 'Aguardando',
                ConsultaPendencia::STATUS_ENTREGUE => 'Entregue',
                ConsultaPendencia::STATUS_ESTORNADA => 'Estornada',
                ConsultaPendencia::STATUS_CANCELADA => 'Cancelada',
            ],
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /** Força o reteste AGORA (adianta o relógio; o ciclo do scheduler pega no minuto seguinte). */
    public function retestar(ConsultaPendencia $pendencia)
    {
        abort_if($pendencia->encerrada(), 422, 'Pendência já encerrada.');

        $pendencia->update(['proximo_reteste_em' => now()->subSecond()]);

        return back()->with('ok', "Reteste de {$pendencia->fonte} agendado para o próximo ciclo.");
    }

    /**
     * Encerra sem estornar: usar quando o resultado chegou por outro caminho e a cobrança é devida.
     * Separado do estorno de propósito — são decisões de dinheiro opostas e não podem compartilhar
     * um botão só.
     */
    public function liberar(ConsultaPendencia $pendencia)
    {
        abort_if($pendencia->encerrada(), 422, 'Pendência já encerrada.');

        $pendencia->forceFill([
            'status' => ConsultaPendencia::STATUS_CANCELADA,
            'encerrada_em' => now(),
            'motivo_encerramento' => 'Encerrada pelo admin sem estorno (cobrança mantida).',
        ])->save();

        return back()->with('ok', 'Pendência encerrada; a cobrança foi mantida.');
    }

    /** Desiste e devolve o valor retido. */
    public function estornar(ConsultaPendencia $pendencia)
    {
        abort_if($pendencia->encerrada(), 422, 'Pendência já encerrada.');

        $this->servico->estornar($pendencia, 'Estorno determinado pelo admin.');

        return back()->with('ok', 'Valor retido devolvido ao saldo do cliente.');
    }

    /**
     * Ação em massa por FONTE — quando uma origem morre de vez, tratar 200 pendências uma a uma
     * não é opção.
     */
    public function emMassa(Request $request)
    {
        $dados = $request->validate([
            'fonte' => 'required|string|max:40',
            'acao' => 'required|in:retestar,estornar',
        ]);

        $alvos = ConsultaPendencia::aguardando()->where('fonte', $dados['fonte'])->get();

        foreach ($alvos as $pendencia) {
            if ($dados['acao'] === 'estornar') {
                $this->servico->estornar($pendencia, 'Estorno em massa determinado pelo admin.');
            } else {
                $pendencia->update(['proximo_reteste_em' => now()->subSecond()]);
            }
        }

        $verbo = $dados['acao'] === 'estornar' ? 'estornada(s)' : 'reagendada(s)';

        return back()->with('ok', "{$alvos->count()} pendência(s) de {$dados['fonte']} {$verbo}.");
    }
}
