<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\IntegracaoStatus;
use App\Services\Consultas\StatusIntegracoesService;
use Illuminate\Http\Request;

/**
 * Status público (para o usuário autenticado) das integrações. Read-only — quem gere é o
 * /app/admin/fontes e o breaker automático (docs/plataforma/camada-consultas/saude-fontes.md).
 *
 * O agrupamento é por FAMÍLIA e não pelo split grosso consultas/plataforma: com ~85 fontes, um
 * bloco único vira parede e o usuário não acha o que veio buscar. Todas as famílias nascem
 * recolhidas; os problemas ficam visíveis sem interação no bloco de atenção acima da tabela.
 */
class StatusController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(private StatusIntegracoesService $statusIntegracoes) {}

    public function index(Request $request)
    {
        $view = 'autenticado.status.index';

        $integracoes = $this->statusIntegracoes->listar();
        $emDesenvolvimento = $integracoes
            ->filter(fn (IntegracaoStatus $linha) => (bool) $linha->catalogo_em_desenvolvimento)
            ->values();
        $publicadas = $integracoes
            ->reject(fn (IntegracaoStatus $linha) => (bool) $linha->catalogo_em_desenvolvimento)
            ->values();

        $agruparFamilias = fn ($linhas) => $linhas
            ->groupBy('familia')
            ->map(fn ($itens, $chave) => [
                'chave' => (string) $chave,
                'titulo' => $itens->first()->familia_label,
                'itens' => $itens->values(),
                'operacionais' => $itens->where('status', IntegracaoStatus::STATUS_OPERACIONAL)->count(),
                'total' => $itens->count(),
            ])
            // Família com problema primeiro: o usuário que entra com pressa não deve rolar a tela.
            ->sortBy(fn ($f) => [$f['operacionais'] === $f['total'] ? 1 : 0, $f['titulo']])
            ->values();

        // Roadmap e operação são abas distintas. A fonte futura continua nominal, pesquisável e
        // com previsão opcional, mas não reduz disponibilidade nem vira incidente antes de existir.
        $familias = $agruparFamilias(
            $publicadas->where('grupo', IntegracaoStatus::GRUPO_CONSULTAS)
        );
        $familiasDesenvolvimento = $agruparFamilias($emDesenvolvimento);

        $plataforma = $publicadas->where('grupo', IntegracaoStatus::GRUPO_PLATAFORMA)->values();

        $problemas = $publicadas->where('status', '!=', IntegracaoStatus::STATUS_OPERACIONAL)->values();

        $data = [
            'familias' => $familias,
            'familiasDesenvolvimento' => $familiasDesenvolvimento,
            'plataforma' => [
                'chave' => 'plataforma',
                'titulo' => 'Plataforma',
                'itens' => $plataforma,
                'operacionais' => $plataforma->where('status', IntegracaoStatus::STATUS_OPERACIONAL)->count(),
                'total' => $plataforma->count(),
            ],
            'problemas' => $problemas,
            'totalIntegracoes' => $publicadas->count(),
            'totalEmDesenvolvimento' => $emDesenvolvimento->count(),
            'totalCatalogo' => $integracoes->count(),
            'operacionais' => $publicadas->where('status', IntegracaoStatus::STATUS_OPERACIONAL)->count(),
            'ultimaAtualizacao' => $integracoes->max('updated_at'),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }
}
