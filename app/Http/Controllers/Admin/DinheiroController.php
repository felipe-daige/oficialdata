<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\AdminNotasFiscaisController;
use App\Http\Controllers\Dashboard\AdminProvedoresController;
use App\Services\Admin\AdminAnalyticsService;
use App\Services\Admin\AuditoriaReceitaService;
use App\Services\Admin\MargemDiariaService;
use App\Support\HoraBr;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class DinheiroController extends Controller
{
    public function __invoke(
        Request $request,
        AdminAnalyticsService $analytics,
        AuditoriaReceitaService $auditoria,
        MargemDiariaService $margem,
        AdminProvedoresController $provedores,
        AdminNotasFiscaisController $notas,
    ) {
        if ($request->ajax()) {
            return response()->noContent(409);
        }

        $request->validate([
            'q' => 'nullable|string|max:150',
            'nota' => 'nullable|integer|min:1',
            'gaveta' => 'nullable|string',
        ]);

        $inicio = CarbonImmutable::now(HoraBr::FUSO)->startOfMonth();
        $fim = $inicio->addMonth();
        $entradas = $margem->entradas($inicio, $fim);
        $gaveta = $request->query('gaveta');
        $pagamento = $request->integer('nota');
        $dias = $request->integer('periodo', 30);
        if (! in_array($dias, [7, 30, 90], true)) {
            $dias = 30;
        }
        $agrupar = $request->query('agrupar');

        // A lista dos pagamentos fica no banco. O Asaas só é lido ao abrir a conferência ou a emissão.
        $custos = $gaveta === 'custos' && ! $pagamento;
        $detalhesNotas = $gaveta === 'notas-fiscais' && ! $pagamento ? $notas->dados($request) : null;

        return view('admin.dinheiro', [
            'aba' => 'dinheiro',
            'mes' => ucfirst($inicio->locale('pt_BR')->isoFormat('MMMM [de] YYYY')),
            'entradas' => $entradas,
            'mrr' => $auditoria->mrr(),
            'gasto' => $provedores->totalDespesas($inicio->utc(), $fim->utc()),
            'saldo' => (float) $auditoria->titularesClientes()
                ->whereNotIn('titular.id', $auditoria->usuariosInternos())->sum('titular.credits'),
            'receita' => $gaveta === 'receita' ? $auditoria->receitaAprovada(CarbonImmutable::now(HoraBr::FUSO)->subDays($dias)->utc()->toDateTimeString()) : null,
            'periodoReceita' => $dias,
            'analytics' => $gaveta === 'analytics' && ! $pagamento
                ? $analytics->executivo($dias, is_string($agrupar) ? $agrupar : null) : null,
            // Como a tela antiga: sem ler a IPRoyal, o pagamento registrado vencido marcava a
            // mensalidade "vencida" com os proxies no ar. A leitura tem cache curto e falha calada.
            'caixa' => $custos ? $provedores->dados($request, lerOrigem: true) : $provedores->caixa(lerOrigem: true),
            'pagamentos' => $detalhesNotas ? $detalhesNotas['pagamentos']->take(5) : $notas->pagamentos(limite: 5),
            'notas' => $detalhesNotas,
            'emissao' => $pagamento ? $notas->dadosEmissao($pagamento) : null,
            'gavetaAberta' => $pagamento ? 'emitir-nota' : $gaveta,
        ]);
    }
}
