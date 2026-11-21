<?php

namespace App\Services\Api\BuscaNacional;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Api\EspecificacaoBuscaProcessualNacional;
use App\Services\Consultas\Exceptions\SaldoInsuficiente;
use App\Services\SaldoService;
use App\Support\Api\PrecoBuscaNacional;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mesmo documento, mesma conta, dentro da janela (24 h): devolve a busca guardada por R$ 0,30, sem
 * rodar robô (Felipe, 11/11/2026). `nova_busca: true` no pedido pula isto e paga a busca cheia.
 *
 * Só conta busca DESTA API — a da tela pode ter sido uma seleção parcial de tribunais — e sempre a
 * busca REAL, nunca um reaproveitamento de reaproveitamento (a janela não se estende sozinha).
 *
 * Spec: docs/plataforma/api/busca-processual-nacional.md §4.
 */
class ReaproveitamentoBuscaNacional
{
    public function __construct(private readonly SaldoService $saldo) {}

    /**
     * A busca reaproveitável deste documento, se houver.
     *
     * Só vale busca que ENTREGOU pelo menos um tribunal (uma busca que falhou inteira não é
     * "resultado guardado") e que cobriu os tribunais que rodariam AGORA — um CPF reenviado com
     * `nome` habilita tribunais que a busca anterior não teve (revisão de 11/11/2026).
     *
     * @param  list<string>  $fontesAtuais  o que a matriz rodaria neste alvo agora
     */
    public function recente(User $dono, string $documento, array $fontesAtuais = []): ?ConsultaLote
    {
        $horas = (int) config('api.busca_nacional.janela_reaproveitamento_h', 24);

        $candidatos = ConsultaLote::query()
            ->where('user_id', $dono->id)
            ->where('origem', ConsultaLote::ORIGEM_API)
            ->where('resultado_resumo->api_slug', EspecificacaoBuscaProcessualNacional::SLUG)
            ->where('resultado_resumo->busca_nacional->documento', $documento)
            ->whereNull('resultado_resumo->reaproveitado_de')
            ->whereIn('status', [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO, ConsultaLote::STATUS_CONCLUIDO])
            ->where('created_at', '>=', now()->subHours($horas))
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return $candidatos->first(function (ConsultaLote $lote) use ($fontesAtuais) {
            $plano = (array) ($lote->resultado_resumo['busca_nacional'] ?? []);
            // Complemento conta o que herdou da origem como coberto e entregue (20/11/2026).
            $herdadas = (array) ($plano['herdadas'] ?? []);
            $cobre = array_diff($fontesAtuais, [...(array) ($plano['fontes'] ?? []), ...$herdadas]) === [];
            $entregou = $this->emAndamento($lote) || (int) ($plano['entregues'] ?? 0) > 0 || $herdadas !== [];

            return $cobre && $entregou;
        });
    }

    /**
     * Busca guardada com tribunal que FALHOU e que rodaria agora: em vez de devolver a mesma falha
     * por R$ 0,30, roda de novo só esses tribunais (20/11/2026, Felipe). Preço = a parte deles na
     * origem (que voltou ao saldo), com piso no preço do resultado guardado; o que deu certo é
     * herdado, não repetido. Nulo = nada a complementar (devolve o guardado como antes).
     *
     * @param  list<string>  $fontesAtuais
     * @return array{falhas: list<string>, herdadas: list<string>, preco: float}|null
     */
    public function complemento(ConsultaLote $origem, array $fontesAtuais): ?array
    {
        $dados = [];
        foreach (ConsultaResultado::where('consulta_lote_id', $origem->id)->get(['resultado_dados']) as $linha) {
            $dados += is_array($linha->resultado_dados) ? $linha->resultado_dados : [];
        }
        $linhas = app(ProjecaoBuscaNacional::class)->projetar($origem, $dados, null)['tribunais'] ?? [];

        $falhas = [];
        $herdadas = [];
        foreach ($linhas as $linha) {
            $fonte = (string) $linha['fonte'];
            if ($linha['estado'] === 'falhou' && in_array($fonte, $fontesAtuais, true)) {
                $falhas[] = $fonte;
            } elseif (in_array($linha['estado'], ['positiva', 'negativa', 'indeterminado'], true)) {
                $herdadas[] = $fonte;
            }
        }
        if ($falhas === []) {
            return null;
        }

        $precos = (array) ($origem->resultado_resumo['busca_nacional']['precos'] ?? []);
        $parte = array_sum(array_map(fn (string $f) => (float) ($precos[$f] ?? 0.0), $falhas));

        return [
            'falhas' => array_values(array_unique($falhas)),
            'herdadas' => array_values(array_unique($herdadas)),
            'preco' => round(max(PrecoBuscaNacional::reaproveitado(), $parte), 2),
        ];
    }

    public function emAndamento(ConsultaLote $lote): bool
    {
        return in_array($lote->status, [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO], true);
    }

    /**
     * Lote novo, já concluído, com a cópia do resultado da busca de origem e débito de R$ 0,30.
     *
     * @throws SaldoInsuficiente
     */
    public function entregar(User $dono, ConsultaLote $origem): ConsultaLote
    {
        $preco = PrecoBuscaNacional::reaproveitado();

        if (! $this->saldo->hasEnough($dono, $preco)) {
            throw new SaldoInsuficiente($preco, (float) $this->saldo->getBalance($dono));
        }

        return DB::transaction(function () use ($dono, $origem, $preco) {
            $debito = $this->saldo->debitar($dono, $preco, 'consulta_lote', 'Consulta por API · Busca processual nacional (resultado guardado)');
            if ($debito === false) {
                throw new \RuntimeException('Falha ao debitar o saldo.');
            }

            $plano = (array) ($origem->resultado_resumo['busca_nacional'] ?? []);
            $plano['precos'] = array_fill_keys((array) ($plano['fontes'] ?? []), 0.0);
            $plano['cota_registro_id'] = null;

            $lote = ConsultaLote::create([
                'user_id' => $dono->id,
                'cliente_id' => $origem->cliente_id,
                'status' => ConsultaLote::STATUS_CONCLUIDO,
                'total_participantes' => $origem->total_participantes,
                'creditos_cobrados' => $preco,
                'tab_id' => (string) Str::uuid(),
                'fontes_selecionadas' => $origem->fontes_selecionadas,
                'origem' => ConsultaLote::ORIGEM_API,
                'processado_em' => now(),
                'resultado_resumo' => [
                    'api_slug' => EspecificacaoBuscaProcessualNacional::SLUG,
                    'reaproveitado_de' => $origem->id,
                    'busca_nacional' => $plano,
                ],
            ]);
            $this->saldo->vincularOrigem($debito, $lote);

            foreach (ConsultaResultado::where('consulta_lote_id', $origem->id)->get() as $linha) {
                $copia = $linha->replicate();
                $copia->consulta_lote_id = $lote->id;
                $copia->save();
            }

            return $lote;
        });
    }
}
