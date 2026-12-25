<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\Admin\AssistenteConversasController;
use App\Http\Controllers\Dashboard\Admin\AssistentePedidosController;
use App\Http\Controllers\Dashboard\AdminArmazenamentoController;
use App\Http\Controllers\Dashboard\AdminBasesLocaisController;
use App\Http\Controllers\Dashboard\AdminCadastroController;
use App\Http\Controllers\Dashboard\AdminIntegracaoController;
use App\Http\Controllers\Dashboard\AdminMapasController;
use App\Http\Controllers\Dashboard\AdminMovimentacaoRotulosController;
use App\Http\Controllers\Dashboard\AdminNovidadesController;
use App\Http\Controllers\Dashboard\AdminUsuarioAcaoController;
use App\Models\AdminActionLog;
use App\Models\CadastroOpcao;
use App\Models\IntegracaoStatus;
use App\Models\MovimentacaoRotulo;
use App\Models\Novidade;
use App\Services\Admin\AdminAcaoService;
use App\Services\Admin\AdminArmazenamentoService;
use App\Services\Mapas\ConsumoMapasService;
use App\Support\Consultas\FontesRetiradas;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Sistema do admin novo: auditoria, bases locais e os recursos de baixo nível em gavetas.
 *
 * Os dados vêm dos controllers das telas antigas (cada um expõe `dados()`), e os formulários postam
 * nas rotas de sempre com `_gaveta`, que devolve para cá. As gavetas pesadas (o armazenamento varre
 * o disco) só são montadas quando pedidas por `?gaveta=`, ou quando o formulário delas voltou com erro.
 */
class SistemaController extends Controller
{
    public function __construct(
        private AdminBasesLocaisController $bases,
        private AdminArmazenamentoService $armazenamento,
        private ConsumoMapasService $mapas,
    ) {}

    public function __invoke(Request $request, AdminAcaoService $acoes)
    {
        if ($request->ajax()) {
            return response()->noContent(409);
        }

        $pedidas = array_filter([(string) $request->old('_gaveta'), (string) $request->query('gaveta')]);
        $pedida = fn (string $gaveta) => in_array($gaveta, $pedidas, true);

        // A conversa só abre por endereço próprio: abrir grava a leitura na trilha, pelo mesmo
        // caminho da tela antiga (AssistenteConversasController::abrir).
        $conversa = null;
        if ($request->filled('conversa')) {
            abort_unless(ctype_digit((string) $request->query('conversa')), 404);
            $conversa = app(AssistenteConversasController::class)->abrir((int) $request->query('conversa'), $acoes);
        }

        $novidade = null;
        if ($request->filled('novidade')) {
            $chave = (string) $request->query('novidade');
            abort_unless($chave === 'nova' || ctype_digit($chave), 404);
            $novidade = ['registro' => $chave === 'nova' ? null : Novidade::findOrFail((int) $chave)];
        }

        $verificarBase = $request->query('verificar-base');
        if ($verificarBase !== null) {
            abort_unless(is_string($verificarBase) && array_key_exists($verificarBase, \App\Services\BasesLocais\PainelBasesLocais::BASES), 404);
            $this->bases->verificarOrigem($verificarBase);
        }

        try {
            // Sem rede: a versão da origem sai do cache, senão a Receita lenta segura a tela inteira.
            $bases = $this->bases->dados(semRede: true);
        } catch (\Throwable $erro) {
            // O painel lê o banco `rfb`; sem ele a tela segue de pé e só o bloco avisa.
            report($erro);
            $bases = null;
        }

        $fontesAMao = $this->fontesAMao();

        return view('admin.sistema', [
            'aba' => 'sistema',
            'gavetaAberta' => $conversa ? 'conversa' : ($novidade ? 'novidade' : ($verificarBase ? 'base-'.$verificarBase : null)),
            'auditoriaRecente' => AdminActionLog::with(['admin', 'alvo'])->latest('created_at')->limit(5)->get(),
            'bases' => $bases,
            'disco' => $this->armazenamento->medirDisco(),
            'custoMapas' => $this->mapas->custoDoMes(),
            'tetoMapas' => $this->mapas->teto(),
            'novidadesPublicadas' => Novidade::whereNotNull('publicado_em')->where('publicado_em', '<=', now())->count(),
            'rotulosPendentes' => MovimentacaoRotulo::where('origem', 'desconhecido')->count(),
            'opcoesCadastro' => CadastroOpcao::where('ativo', true)->count(),
            'fontesAMao' => $fontesAMao,
            'conversa' => $conversa,
            'novidade' => $novidade,
            'auditoria' => $pedida('auditoria') ? app(AdminUsuarioAcaoController::class)->logsAuditoria()->appends(['gaveta' => 'auditoria']) : null,
            'armazenamentoDados' => $pedida('armazenamento') ? app(AdminArmazenamentoController::class)->dados($request) : null,
            'clara' => $pedida('clara') ? app(AssistenteConversasController::class)->dados($request) : null,
            'claraPedidos' => $pedida('clara-pedidos') ? app(AssistentePedidosController::class)->dados($request) : null,
            'novidades' => $pedida('novidades') ? app(AdminNovidadesController::class)->dados() : null,
            'rotulos' => $pedida('rotulos') ? app(AdminMovimentacaoRotulosController::class)->dados() : null,
            'mapasDados' => $pedida('mapas') ? app(AdminMapasController::class)->dados($request) : null,
            'cadastro' => $pedida('cadastro') ? app(AdminCadastroController::class)->dados($request) : null,
            'saude' => $pedida('saude-fontes') ? $this->saude($fontesAMao) : null,
        ]);
    }

    /**
     * Fontes em que a máquina não manda sozinha: status definido à mão ou limiares próprios. As
     * demais seguem o controle automático e se editam pela ficha da fonte, em Fontes.
     *
     * @return Collection<int, IntegracaoStatus>
     */
    private function fontesAMao(): Collection
    {
        return IntegracaoStatus::query()
            ->where(fn ($q) => $q->where('origem', IntegracaoStatus::ORIGEM_MANUAL)->orWhereNotNull('limiares'))
            ->orderBy('nome')
            ->get()
            ->reject(fn (IntegracaoStatus $fonte) => FontesRetiradas::contem($fonte->chave))
            ->values();
    }

    /** @return array<string, mixed> */
    private function saude(Collection $fontes): array
    {
        $globais = [];
        foreach (IntegracaoStatus::LIMIARES_EDITAVEIS as $chave) {
            $globais[$chave] = (int) config("consultas.saude.{$chave}");
        }

        return [
            // Overlay da pausa por env: a gaveta mostra "pausada pelo servidor" e trava o status.
            'fontes' => IntegracaoStatus::aplicarPausaPorEnv($fontes),
            'statusLabels' => IntegracaoStatus::statusLabels(),
            'rotulos' => AdminIntegracaoController::ROTULO_LIMIAR,
            'globais' => $globais,
        ];
    }
}
