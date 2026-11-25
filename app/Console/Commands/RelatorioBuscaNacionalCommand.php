<?php

namespace App\Console\Commands;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\SaldoTransacao;
use App\Services\Api\BuscaNacional\ProjecaoBuscaNacional;
use App\Services\Api\EspecificacaoBuscaProcessualNacional;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Medição de UMA busca processual nacional já feita — só leitura, não chama origem nenhuma.
 *
 * Existe para a medição antes de abrir a API (docs/plataforma/api/busca-processual-nacional.md):
 * duração total e por tribunal, desfecho de cada um, custo real (`provedor_custos` do lote) e o que
 * foi cobrado e estornado. O pico de CPU sai do `docker stats` amostrado no host durante a busca.
 *
 * Tempo de cada etapa (Felipe, 11/11/2026: "mensurar o tempo sempre"): fila (pedido → 1ª chamada),
 * execução (1ª chamada → última gravação), fechamento (última gravação → lote fechado), total, e o
 * tempo ocupado somado dos tribunais. Por sistema (fatia): do 1º início ao último fim dela.
 * Por tribunal: `_fontes_meta.*.duracao_ms` (throttle e retry dentro). Busca anterior a essa marca
 * cai na diferença entre gravações sucessivas (`.em`), que soma a fila e o intervalo entre jobs.
 */
class RelatorioBuscaNacionalCommand extends Command
{
    protected $signature = 'api:busca-nacional-relatorio {protocolo : id do lote} {--json : saída em JSON}';

    protected $description = 'Mede uma busca processual nacional da API: duração, desfecho por tribunal e custo real (só leitura)';

    public function handle(ProjecaoBuscaNacional $projecao): int
    {
        $lote = ConsultaLote::find((int) $this->argument('protocolo'));
        if ($lote === null || ($lote->resultado_resumo['api_slug'] ?? null) !== EspecificacaoBuscaProcessualNacional::SLUG) {
            $this->error('Protocolo não é uma busca processual nacional.');

            return self::FAILURE;
        }

        $linhas = ConsultaResultado::where('consulta_lote_id', $lote->id)->get(['resultado_dados', 'consultado_em']);
        $dados = [];
        foreach ($linhas as $linha) {
            $dados += is_array($linha->resultado_dados) ? $linha->resultado_dados : [];
        }
        $meta = (array) ($dados['_fontes_meta'] ?? []);
        $inicio = $lote->created_at;
        $fim = $lote->processado_em ?? now();

        $momentos = [];
        foreach ($meta as $fonte => $m) {
            if (isset($m['fim']) || isset($m['em'])) {
                $momentos[$fonte] = Carbon::parse((string) ($m['fim'] ?? $m['em']));
            }
        }
        asort($momentos);
        $duracoes = [];
        $anterior = $inicio;
        foreach ($momentos as $fonte => $em) {
            $duracoes[$fonte] = (int) round($anterior->diffInSeconds($em, false));
            $anterior = $em;
        }

        $inicios = [];
        foreach ($meta as $fonte => $m) {
            if (isset($m['inicio'])) {
                $inicios[$fonte] = Carbon::parse((string) $m['inicio']);
            }
        }
        $offset = fn (?Carbon $em) => $em === null ? null : round($inicio->diffInMilliseconds($em, false) / 1000, 1);
        $plano = (array) ($lote->resultado_resumo['busca_nacional'] ?? []);

        $fatias = [];
        foreach ((array) ($plano['composicao_fatias'] ?? []) as $fontesDaFatia) {
            $comeco = collect((array) $fontesDaFatia)->map(fn ($f) => $inicios[$f] ?? null)->filter()->min();
            $termino = collect((array) $fontesDaFatia)->map(fn ($f) => $momentos[$f] ?? null)->filter()->max();
            $fatias[] = [
                'fontes' => array_values((array) $fontesDaFatia),
                'inicio_s' => $offset($comeco),
                'fim_s' => $offset($termino),
                'duracao_s' => $comeco && $termino ? round($comeco->diffInMilliseconds($termino, false) / 1000, 1) : null,
            ];
        }

        $primeiro = $inicios === [] ? null : min($inicios);
        $ultimo = $momentos === [] ? null : max($momentos);
        $etapas = [
            'fila_s' => $offset($primeiro),
            'execucao_s' => $primeiro && $ultimo ? round($primeiro->diffInMilliseconds($ultimo, false) / 1000, 1) : null,
            // `processado_em` é gravado em segundos e o último `fim` em ms: a diferença pode sair −0,x.
            'fechamento_s' => $ultimo && $lote->processado_em ? max(0.0, round($ultimo->diffInMilliseconds($lote->processado_em, false) / 1000, 1)) : null,
            'total_s' => round($inicio->diffInMilliseconds($fim, false) / 1000, 1),
            'ocupado_s' => round(array_sum(array_map(fn ($m) => (int) ($m['duracao_ms'] ?? 0), $meta)) / 1000, 1),
        ];

        $tribunais = array_map(fn (array $t) => [
            'fonte' => $t['fonte'],
            'tribunal' => $t['tribunal'],
            'estado' => $t['estado'],
            'inicio_s' => $offset($inicios[$t['fonte']] ?? null),
            'duracao_s' => isset($meta[$t['fonte']]['duracao_ms'])
                ? round(((int) $meta[$t['fonte']]['duracao_ms']) / 1000, 1)
                : ($duracoes[$t['fonte']] ?? null),
            'custo_real' => round((float) DB::table('provedor_custos')->where('consulta_lote_id', $lote->id)
                ->where('fonte_chave', $t['fonte'])->sum('custo_reais'), 4),
        ], $projecao->projetar($lote, $dados, $linhas->first()?->consultado_em)['tribunais']);

        $estornado = round((float) SaldoTransacao::where('type', 'consulta_refund')
            ->where('source_type', ConsultaLote::class)->where('source_id', $lote->id)->sum('amount'), 2);
        $custo = round((float) DB::table('provedor_custos')->where('consulta_lote_id', $lote->id)->sum('custo_reais'), 4);
        $cobrado = round((float) $lote->creditos_cobrados, 2);

        $relatorio = [
            'protocolo' => $lote->id,
            'status' => $lote->status,
            'duracao_total_s' => (int) round($inicio->diffInSeconds($fim, false)),
            'tribunais_previstos' => count((array) ($lote->resultado_resumo['busca_nacional']['fontes'] ?? [])),
            'cobrado' => $cobrado,
            'estornado' => $estornado,
            'custo_real' => $custo,
            'margem_bruta' => round($cobrado - $estornado - $custo, 2),
            'etapas' => $etapas,
            'fatias' => $fatias,
            'tribunais' => $tribunais,
        ];

        if ($this->option('json')) {
            $this->line(json_encode($relatorio, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));

            return self::SUCCESS;
        }

        $this->info("Busca nacional #{$lote->id} · {$lote->status} · {$relatorio['duracao_total_s']} s · {$relatorio['tribunais_previstos']} tribunais");
        $this->line(sprintf('Cobrado R$ %.2f · estornado R$ %.2f · custo real R$ %.4f · margem bruta R$ %.2f',
            $cobrado, $estornado, $custo, $relatorio['margem_bruta']));
        $this->line(sprintf('Fila %s s · execução %s s · fechamento %s s · total %s s · robôs ocupados %s s',
            ...array_map(fn ($v) => $v ?? '-', array_values($etapas))));
        $this->table(['sistema (fontes)', 'início (s)', 'fim (s)', 'duração (s)'], array_map(fn (array $f) => [
            implode(', ', $f['fontes']), $f['inicio_s'] ?? '-', $f['fim_s'] ?? '-', $f['duracao_s'] ?? '-',
        ], $fatias));
        $this->table(['fonte', 'tribunal', 'estado', 'início (s)', 'duração (s)', 'custo real'], array_map('array_values', $tribunais));

        return self::SUCCESS;
    }
}
