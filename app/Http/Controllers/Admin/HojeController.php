<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\AdminAtendimentoAssistidoController;
use App\Http\Controllers\Dashboard\AdminBloqueiosCartorioController;
use App\Http\Controllers\Dashboard\AdminCertidaoQuarentenaController;
use App\Http\Controllers\Dashboard\AdminFilaCreditoController;
use App\Http\Controllers\Dashboard\AdminPendenciaController;
use App\Http\Controllers\Dashboard\AdminPendenciaFonteController;
use App\Http\Controllers\Dashboard\AdminQualificacoesController;
use App\Http\Controllers\Dashboard\AdminRemocoesLgpdController;
use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\TrialQualificacao;
use App\Services\Admin\AuditoriaReceitaService;
use App\Services\Admin\ConsoleOperacao;
use App\Services\Admin\FilaHoje;
use App\Services\Admin\FilasConsultasAdmin;
use App\Services\Admin\MargemDiariaService;
use App\Services\Comercial\BonusQualificacaoService;
use App\Services\Entitlements\EntitlementService;
use App\Support\HoraBr;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Hoje, a tela inicial do admin novo (docs/produtos/admin/README.md): o que pede ação agora, os
 * números do dia, os clientes novos e a saúde das fontes. Cada fila abre numa gaveta; as ações
 * postam nas rotas que já existem e voltam para cá.
 *
 * "Hoje" e "7 dias" são do dia de São Paulo: a janela sai do PHP no fuso de São Paulo e vai em UTC
 * para o banco, que guarda as colunas em UTC sem fuso.
 */
class HojeController extends Controller
{
    /** Itens que cada gaveta mostra antes de mandar para a tela da fila. */
    private const ITENS_POR_GAVETA = 20;

    public function __invoke(
        Request $request,
        FilaHoje $fila,
        ConsoleOperacao $console,
        MargemDiariaService $margem,
        EntitlementService $entitlements,
        AuditoriaReceitaService $auditoria,
        BonusQualificacaoService $bonus,
        FilasConsultasAdmin $filasConsultas,
    ) {
        // Hoje é página inteira, fora do SPA. O SPA do console antigo pede por XHR e enfiaria a
        // página inteira no #app; resposta não OK faz o spa.js recarregar a URL do jeito normal.
        if ($request->ajax()) {
            return response()->noContent(409);
        }

        $linhas = $fila->linhas();
        $porChave = array_column($linhas, null, 'chave');

        $agora = CarbonImmutable::now(HoraBr::FUSO);
        $inicioDoDia = $agora->startOfDay();
        $apurado = $margem->apurar($agora);

        // Conta de admin ou do domínio da casa não é cliente: fica fora, como no Entrou e no Gasto.
        $contasDeClientes = fn () => Account::whereNotIn('owner_user_id', $auditoria->usuariosInternos());
        $numeros = [
            'consultas' => ConsultaLote::where('created_at', '>=', $inicioDoDia->utc())
                ->where('created_at', '<', $inicioDoDia->addDay()->utc())->count(),
            'contas' => $contasDeClientes()->where('created_at', '>=', $inicioDoDia->subDays(6)->utc())->count(),
            'entrou' => $apurado['planos'] + $apurado['depositos'],
            'gasto' => $apurado['total']['custo'],
        ];

        $hojeBr = $agora->format('d/m/Y');
        $clientes = $contasDeClientes()->with('owner')->whereHas('owner')
            ->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get()
            ->map(fn (Account $conta) => [
                'nome' => $conta->nome,
                'plano' => $entitlements->planFor($conta->owner)->nome,
                'criada' => (HoraBr::de($conta->created_at, 'd/m/Y') === $hojeBr
                    ? 'criada hoje'
                    : 'criada em '.HoraBr::de($conta->created_at, 'd/m')).' às '.HoraBr::de($conta->created_at, 'H:i'),
                // Ficha do cliente, sempre pelo id do usuário dono.
                'ficha' => route('app.admin.cliente', $conta->owner_user_id),
            ]);

        $trials = isset($porChave['qualificacoes'])
            ? TrialQualificacao::aguardando()->with(['user', 'account'])
                ->orderBy('created_at')->orderBy('id')->limit(self::ITENS_POR_GAVETA)->get()
            : collect();
        // Outros cadastros com o mesmo telefone, CPF ou documento, só dos pedidos que a gaveta mostra.
        $duplicados = $trials->mapWithKeys(fn (TrialQualificacao $q) => [$q->id => $bonus->duplicados($q->user)]);

        $itens = [];
        foreach ($linhas as $linha) {
            if ($linha['tipo'] !== null && ! in_array($linha['chave'], [FilasConsultasAdmin::PENDURADAS, FilasConsultasAdmin::CERTIDOES], true)) {
                $pagina = $console->painel(['fila' => $linha['tipo']])['itens'];
                $itens[$linha['chave']] = ['lista' => $pagina->items(), 'total' => $pagina->total()];
            }
        }

        // Mesmo recorte da contagem da linha: a pausa deliberada do env não entra.
        $integracoes = isset($porChave['fontes']) ? $fila->integracoesComProblema() : collect();

        $pedida = $request->query('fila');

        $detalhes = ! $request->boolean('detalhes') ? null : match ($pedida) {
            'pendencias' => ['Tarefas da Equipe', app(AdminPendenciaController::class)->dados($request)],
            'assistido' => ['Atendimento Assistido', app(AdminAtendimentoAssistidoController::class)->dados($request)],
            'credito' => ['Fila de Crédito', app(AdminFilaCreditoController::class)->dados()],
            'lgpd' => ['Remoções LGPD', app(AdminRemocoesLgpdController::class)->dados()],
            'cartorio' => ['Bloqueios de Cartório', app(AdminBloqueiosCartorioController::class)->dados()],
            'pendencias-fontes' => ['Consultas Penduradas', app(AdminPendenciaFonteController::class)->dados($request)],
            'certidoes-quarentena' => ['Certidões por E-mail', app(AdminCertidaoQuarentenaController::class)->dados($request, $filasConsultas)],
            'qualificacoes' => ['Pedidos de Trial', app(AdminQualificacoesController::class)->dados($request)],
            default => null,
        };

        return view('admin.hoje', [
            'detalhesFila' => $detalhes,
            'chaveDetalhesFila' => $detalhes ? $pedida : null,
            'aba' => 'hoje',
            'data' => $this->dataPorExtenso($agora),
            'linhas' => $linhas,
            'fontes' => $porChave['fontes'] ?? null,
            'numeros' => $numeros,
            'clientes' => $clientes,
            'penduradas' => isset($porChave[FilasConsultasAdmin::PENDURADAS]) ? $filasConsultas->penduradas() : collect(),
            'quarentena' => isset($porChave[FilasConsultasAdmin::CERTIDOES]) ? $filasConsultas->certidoes(limite: self::ITENS_POR_GAVETA, historico: false) : [],
            'trials' => $trials,
            'duplicados' => $duplicados,
            'itens' => $itens,
            'integracoes' => $integracoes,
            'temAtendimentos' => \App\Models\SuporteAtendimento::exists(),
            'gavetaAberta' => $detalhes ? 'detalhes-fila' : (is_string($pedida) && ($pedida === 'atendimentos' || isset($porChave[$pedida])) ? 'fila-'.$pedida : null),
        ]);
    }

    /** "Quinta, 24 de dezembro". */
    private function dataPorExtenso(CarbonImmutable $dia): string
    {
        $semana = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'][$dia->dayOfWeek];

        return $semana.', '.$dia->locale('pt_BR')->isoFormat('D [de] MMMM');
    }
}
