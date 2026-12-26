<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\AdminComercialController;
use App\Http\Controllers\Dashboard\AdminComparativoPlanosController;
use App\Http\Controllers\Dashboard\AdminKitsController;
use App\Http\Controllers\Dashboard\AdminPerguntasController;
use App\Http\Controllers\Dashboard\AdminPlanosController;
use App\Models\ConsultaKit;
use App\Models\ConsultaPauta;
use App\Models\ConsultaPergunta;
use App\Models\SubscriptionPlan;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Marketing\MateriaisComerciais;
use App\Support\Dinheiro;
use App\Support\TrialOferta;
use Illuminate\Http\Request;

/**
 * Ofertas do admin novo: planos, comparativo, kits, perguntas e pautas, parâmetros comerciais e
 * materiais. Os editores abrem em gaveta larga (`?plano=`, `?kit=`, `?pergunta=`, `?pauta=`) com
 * os dados que os controllers antigos já montam, e postam nas rotas de sempre; cada controller
 * antigo volta para cá quando o formulário traz `_gaveta`.
 *
 * O comparativo e a lista de perguntas (com as derivadas do catálogo) só se montam quando a gaveta
 * deles é pedida em `?gaveta=`: são as duas leituras caras da tela.
 */
class OfertasController extends Controller
{
    public function __construct(
        private AdminPlanosController $planos,
        private AdminKitsController $kits,
        private AdminPerguntasController $perguntas,
        private AdminComercialController $comercial,
        private AdminComparativoPlanosController $comparativo,
        private CatalogoFontesAvulsas $catalogo,
        private MateriaisComerciais $materiais,
    ) {}

    public function __invoke(Request $request)
    {
        if ($request->ajax()) {
            return response()->noContent(409);
        }

        $request->validate([
            'plano' => 'nullable|integer|min:1',
            'kit' => ['nullable', 'regex:/^(novo|\d{1,9})$/'],
            'pergunta' => ['nullable', 'regex:/^(novo|\d{1,9})$/'],
            'pauta' => ['nullable', 'regex:/^(nova|\d{1,9})$/'],
            'corrigir' => 'nullable|string|max:80',
            'gaveta' => 'nullable|string|max:60',
            'dias' => 'nullable|integer',
            'user' => 'nullable|integer',
        ]);
        $gaveta = $request->query('gaveta');

        $plano = $request->filled('plano') ? $this->planos->editavel($request->integer('plano')) : null;
        $kit = match ($request->query('kit')) {
            null, '' => null,
            'novo' => $this->kits->dadosEditor(null),
            default => $this->kits->dadosEditor(ConsultaKit::globais()->findOrFail((int) $request->query('kit'))),
        };
        $pergunta = match ($request->query('pergunta')) {
            null, '' => null,
            'novo' => $this->perguntas->dadosEditor($request),
            default => $this->perguntas->dadosEditor($request, (int) $request->query('pergunta')),
        };
        $pauta = match ($request->query('pauta')) {
            null, '' => null,
            'nova' => $this->perguntas->dadosEditorPauta(),
            default => $this->perguntas->dadosEditorPauta((int) $request->query('pauta')),
        };

        $kits = ConsultaKit::globais()->withCount('usuarios')->orderBy('ordem')->get()
            ->map(fn (ConsultaKit $k) => ['kit' => $k, 'resumo' => $this->catalogo->resumoKit($k)]);

        return view('admin.ofertas', [
            'aba' => 'ofertas',
            'planos' => SubscriptionPlan::whereIn('codigo', SubscriptionPlan::CODIGOS_VITRINE)->orderBy('ordem')->get()
                ->map(fn (SubscriptionPlan $p) => ['plano' => $p] + self::resumoPlano($p)),
            'planosInternos' => SubscriptionPlan::whereNotIn('codigo', SubscriptionPlan::CODIGOS_VITRINE)->orderBy('ordem')->get(),
            'kits' => $kits,
            'totalPerguntas' => ConsultaPergunta::count(),
            'totalPautas' => ConsultaPauta::count(),
            'listaPerguntas' => $gaveta === 'perguntas' ? $this->perguntas->dadosLista() : null,
            'comercial' => $this->comercial->dados(),
            'comparativo' => $gaveta === 'comparativo' ? $this->comparativo->dados($request) : null,
            'materiais' => $this->materiais->atuais(),
            'trial' => ['dias' => (int) config('trial.validade_dias'), 'plano' => TrialOferta::plano()],
            'editorPlano' => $plano,
            'editorKit' => $kit,
            'editorPergunta' => $pergunta,
            'editorPauta' => $pauta,
            'gavetaAberta' => match (true) {
                $plano !== null => 'editar-plano',
                $kit !== null => 'editar-kit',
                $pergunta !== null => 'editar-pergunta',
                $pauta !== null => 'editar-pauta',
                default => null,
            },
        ]);
    }

    /**
     * Preço e o que o plano dá, numa linha: cota do dia (consulta ou localização), desconto e atos de
     * cartório por dia, como o cliente lê na vitrine.
     *
     * @return array{preco: string, detalhe: string}
     */
    private static function resumoPlano(SubscriptionPlan $plano): array
    {
        $caps = $plano->capabilities ?? [];
        $partes = [];
        foreach (['consultas_inclusas_dia' => 'consultas por dia', 'localizacao_inclusas_dia' => 'localizações por dia', 'consultas_inclusas_mes' => 'consultas por mês'] as $chave => $rotulo) {
            if ((int) ($caps[$chave] ?? 0) > 0) {
                $partes[] = (int) $caps[$chave].' '.$rotulo;
                break;
            }
        }
        $desconto = ($caps['margem_avulsa']['tipo'] ?? null) === 'desconto'
            ? (float) ($caps['margem_avulsa']['valor'] ?? 0)
            : (float) ($caps['desconto_pct'] ?? 0);
        if ($desconto > 0) {
            $partes[] = rtrim(rtrim(number_format($desconto, 1, ',', ''), '0'), ',').'% de desconto';
        }
        if ((int) ($caps['cartorio_inclusos_dia'] ?? 0) > 0) {
            $partes[] = (int) $caps['cartorio_inclusos_dia'].' atos de cartório por dia';
        }

        return [
            'preco' => match (true) {
                $plano->codigo === SubscriptionPlan::CODIGO_PERSONALIZADO => 'Por acordo',
                $plano->preco_mensal_centavos > 0 => Dinheiro::brl($plano->preco_mensal_centavos / 100).' por mês',
                default => 'Sem mensalidade',
            },
            'detalhe' => $partes === [] ? 'Sem cota diária' : implode(', ', $partes),
        ];
    }
}
