<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Novidade;
use App\Models\User;
use App\Support\AccountContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Painel de novidades do foguete da topbar (leitura) — a escrita mora no
 * AdminNovidadesController.
 *
 * Responde JSON, não HTML: a topbar sobrevive à navegação SPA (o swap troca só o `#app`), então
 * o painel busca o conteúdo na hora de abrir. Servir o markup no full load deixaria a lista
 * congelada na primeira tela do dia.
 *
 * Leitura é do ATOR, nunca do dono: dentro de /app o ResolveAccountContext apresenta o owner aos
 * fluxos legados, e marcar lido pelo owner faria a novidade sumir do colaborador que nunca a viu.
 */
class NovidadeController extends Controller
{
    /** Quanto o painel mostra. Além disso vira arqueologia — ninguém rola changelog. */
    private const LIMITE_PAINEL = 15;

    public function index(Request $request): JsonResponse
    {
        $ator = $this->ator($request);

        $lidas = $ator
            ? DB::table('novidade_leituras')->where('user_id', $ator->id)->pluck('novidade_id')->all()
            : [];

        $itens = Novidade::query()->publicadas()
            ->orderByDesc('publicado_em')
            ->limit(self::LIMITE_PAINEL)
            ->get()
            ->map(fn (Novidade $n) => [
                'id' => $n->id,
                'titulo' => $n->titulo,
                'resumo' => $n->resumo,
                'conteudo' => $n->conteudo,
                'tipo' => $n->tipo,
                'tipo_rotulo' => $n->tipo_rotulo,
                'cor' => $n->tipo_cor,
                'url' => $n->url,
                'data' => $n->publicado_em?->format('d/m/Y'),
                'nao_lida' => ! in_array($n->id, $lidas, true),
            ])->values();

        return response()->json([
            'itens' => $itens,
            'nao_lidas' => Novidade::badgePara($ator),
        ]);
    }

    /**
     * Marca como lido tudo o que está publicado. O painel mostra os itens na mesma abertura em
     * que zera o badge — de propósito: o "não lida" já foi renderizado no payload do index.
     */
    public function marcarLidas(Request $request): JsonResponse
    {
        $ator = $this->ator($request);

        if (! $ator) {
            return response()->json(['nao_lidas' => 0]);
        }

        $pendentes = Novidade::query()->naoLidasPor($ator->id)->pluck('id');
        $agora = now();

        $pendentes->chunk(200)->each(function ($chunk) use ($ator, $agora) {
            DB::table('novidade_leituras')->insertOrIgnore(
                $chunk->map(fn ($id) => [
                    'user_id' => $ator->id,
                    'novidade_id' => $id,
                    'lido_em' => $agora,
                ])->all()
            );
        });

        return response()->json(['nao_lidas' => 0, 'marcadas' => $pendentes->count()]);
    }

    private function ator(Request $request): ?User
    {
        if (app()->bound(AccountContext::class)) {
            return app(AccountContext::class)->actor();
        }

        return $request->user();
    }
}
