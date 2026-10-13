<?php

namespace App\Console\Commands;

use App\Models\ProvedorCusto;
use App\Models\RelatorioPedido;
use App\Services\Relatorios\MontarRelatorio;
use App\Services\Relatorios\MontarRelatorioBens;
use App\Services\Relatorios\MontarRelatorioImovel;
use App\Services\Relatorios\MontarRelatorioInquilino;
use App\Services\Relatorios\ReservaOperacionalRelatorio;
use App\Support\Reports\AnexosPdf;
use App\Support\Reports\ParecerPdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class AuditarCustosRelatoriosCommand extends Command
{
    protected $signature = 'relatorios:auditar-custos
        {--medir-renderizacao : Mede montagem local por tipo, incluindo anexos, sem IA ou gravação do PDF}
        {--todas-amostras : Mede todos os pedidos prontos, incluindo anexos, sem IA ou gravação do PDF}';

    protected $description = 'Resume medições e PDFs por tipo, somente leitura e sem chamadas externas';

    public function handle(): int
    {
        $resumo = [];
        $arquivosGlobais = [];
        if ($this->option('medir-renderizacao') || $this->option('todas-amostras')) {
            config(['services.gemini.key' => '']);
            Http::preventStrayRequests();
        }
        foreach (array_keys(RelatorioPedido::TIPOS) as $tipo) {
            $resumo[$tipo] = ['pedidos' => 0, 'pdfs' => 0, 'pdf_bytes' => 0,
                'medicoes' => 0, 'cpu_segundos' => 0, 'ia_texto_reais' => 0,
                'ia_sem_custo' => 0, 'sem_medicao' => 0,
                'arquivos_vinculados' => [],
                'amostras' => [],
                'reserva' => ReservaOperacionalRelatorio::estimar($tipo)];
        }
        RelatorioPedido::where('status', RelatorioPedido::STATUS_PRONTO)->eachById(function ($pedido) use (&$resumo, &$arquivosGlobais) {
            if (! isset($resumo[$pedido->tipo])) {
                return;
            }
            $r = &$resumo[$pedido->tipo];
            $r['pedidos']++;
            $arquivosPedido = [];
            $registrar = function (mixed $valor) use (&$registrar, &$r, &$arquivosGlobais, &$arquivosPedido, $pedido): void {
                if (is_array($valor)) {
                    foreach ($valor as $item) {
                        $registrar($item);
                    }
                } elseif (is_string($valor) && ! str_contains($valor, '..')
                    && (str_starts_with($valor, 'comprovantes/'.$pedido->user_id.'/')
                        || str_starts_with($valor, 'arquivos/'.$pedido->user_id.'/'))
                    && Storage::disk('local')->exists($valor)) {
                    $r['arquivos_vinculados'][$valor] = Storage::disk('local')->size($valor);
                    $arquivosPedido[$valor] = $r['arquivos_vinculados'][$valor];
                    $arquivosGlobais[$valor] = $r['arquivos_vinculados'][$valor];
                }
            };
            $registrar($pedido->arquivo_path);
            $registrar((array) $pedido->composicao);
            \App\Models\ConsultaResultado::whereIn('consulta_lote_id', $pedido->todosLotes())
                ->eachById(fn ($resultado) => $registrar((array) $resultado->resultado_dados));
            if ($id = data_get($pedido->composicao, 'leitura_id')) {
                $registrar(\App\Models\MatriculaLeitura::find($id)?->arquivo_path);
            }
            $amostra = ['pdf_armazenado_bytes' => $arquivosPedido[$pedido->arquivo_path] ?? null,
                'arquivos_vinculados_bytes' => array_sum($arquivosPedido),
                'arquivos_vinculados_quantidade' => count($arquivosPedido)];
            if ($this->option('todas-amostras') || ($this->option('medir-renderizacao') && ! isset($r['renderizacao_local']))) {
                $amostra['montagem_local'] = $this->medirRenderizacao($pedido);
                $r['renderizacao_local'] ??= $amostra['montagem_local'];
            }
            $r['amostras'][] = $amostra;
            $prefixo = 'arquivos/'.$pedido->user_id.'/';
            if ($pedido->arquivo_path && str_starts_with($pedido->arquivo_path, $prefixo)
                && ! str_contains($pedido->arquivo_path, '..') && Storage::disk('local')->exists($pedido->arquivo_path)) {
                $r['pdfs']++;
                $r['pdf_bytes'] += Storage::disk('local')->size($pedido->arquivo_path);
            }
            $medicoes = (array) data_get($pedido->composicao, 'medicoes_operacionais', []);
            if ($medicoes === []) {
                $r['sem_medicao']++;
            }
            foreach ($medicoes as $m) {
                $r['medicoes']++;
                $r['cpu_segundos'] += (float) ($m['cpu_segundos'] ?? 0);
                if (data_get($m, 'ia_texto.custo_reais') !== null) {
                    $r['ia_texto_reais'] += (float) data_get($m, 'ia_texto.custo_reais');
                } elseif (data_get($m, 'ia_texto.solicitada', true)) {
                    $r['ia_sem_custo']++;
                }
            }
        });
        foreach ($resumo as &$tipo) {
            $tipo['arquivos_vinculados_quantidade'] = count($tipo['arquivos_vinculados']);
            $tipo['arquivos_vinculados_bytes'] = array_sum($tipo['arquivos_vinculados']);
            unset($tipo['arquivos_vinculados']);
        }
        unset($tipo);
        $modeloMatricula = (string) config('cartorio.leitura_matricula.modelo');
        $custosMatricula = ProvedorCusto::where('provedor', 'openai')
            ->where('slug', 'responses/'.$modeloMatricula)
            ->where('fonte_chave', 'leitura_matricula')
            ->where('billable', true)
            ->get(['origem', 'custo_reais', 'created_at'])
            ->groupBy('origem')->map(fn ($linhas) => [
                'registros' => $linhas->count(),
                'total_reais' => round((float) $linhas->sum('custo_reais'), 4),
                'minimo_reais' => (float) $linhas->min('custo_reais'),
                'maximo_reais' => (float) $linhas->max('custo_reais'),
                'media_reais' => round((float) $linhas->avg('custo_reais'), 6),
                'primeiro_registro' => $linhas->min('created_at')?->toIso8601String(),
                'ultimo_registro' => $linhas->max('created_at')?->toIso8601String(),
            ])->all();
        $this->line(json_encode(['tipos' => $resumo,
            'ia_matricula_ledger' => ['modelo' => $modeloMatricula, 'por_origem' => $custosMatricula,
                'escopo' => 'Custos históricos registrados, não fatura. Smoke não é relatório entregue. Ledger não preserva tokens, quantidade de leituras ou snapshot da configuração; não prova custo integral do relatório nem teto futuro.'],
            'armazenamento_global' => ['arquivos_unicos' => count($arquivosGlobais), 'bytes' => array_sum($arquivosGlobais),
                'escopo' => 'PDFs e caminhos locais existentes referenciados na composição, leituras e resultados dos lotes dos pedidos prontos. Deduplicação por caminho entre tipos; não somar totais por tipo. Não inclui banco/logs nem originais sem referência.'],
            'limites' => 'Consumo de IA calculado por tokens/tarifa; não é fatura. CPU soma somente medições existentes. Sem medição não significa custo zero. Armazenamento é tamanho atual, sem custo monetário apurado.'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }

    private function medirRenderizacao(RelatorioPedido $pedido): array
    {
        $cpu = static function (): float {
            $total = 0.0;
            foreach ([0, 1] as $quem) {
                $u = getrusage($quem);
                $total += $u['ru_utime.tv_sec'] + $u['ru_stime.tv_sec']
                    + ($u['ru_utime.tv_usec'] + $u['ru_stime.tv_usec']) / 1000000;
            }

            return $total;
        };
        $inicio = hrtime(true);
        $cpuInicio = $cpu();
        [$classe, $view] = match ($pedido->tipo) {
            'bens' => [MontarRelatorioBens::class, 'bens'],
            'inquilino' => [MontarRelatorioInquilino::class, 'inquilino'],
            'imovel' => [MontarRelatorioImovel::class, 'imovel'],
            default => [MontarRelatorio::class, 'essencial'],
        };
        $montador = app($classe);
        $dados = $montador->dados($pedido);
        $dados['coberturaEntrega'] = app(\App\Services\Relatorios\CoberturaRelatorio::class)->avaliar($pedido);
        if (in_array($pedido->tipo, ['essencial', 'completo', 'bens'], true)) {
            $pdf = $montador->renderComAnexos($dados);
        } elseif ($pedido->tipo === 'imovel') {
            $caminho = AnexosPdf::caminho($dados['documento']['path'] ?? null, (int) $pedido->user_id);
            $anexos = $caminho === null ? [] : [$caminho];
            $paginas = $caminho === null ? 0 : (int) AnexosPdf::paginas($caminho);
            $pdf = AnexosPdf::juntar(ParecerPdf::render('reports.relatorio.imovel', $dados, $paginas), $anexos);
        } else {
            $pdf = ParecerPdf::render('reports.relatorio.'.$view, $dados);
        }

        return ['cpu_segundos' => round($cpu() - $cpuInicio, 6),
            'segundos' => round((hrtime(true) - $inicio) / 1000000000, 3), 'pdf_bytes' => strlen($pdf),
            'escopo' => 'Montagem local atual com anexos disponíveis, CPU PHP e filhos terminados (Poppler), sem IA ou persistência; não reconstrói consumo histórico nem inclui espera de fila/origem.',
            'anexacao_disponivel' => AnexosPdf::disponivel(),
            'custo_processamento_reais' => null];
    }
}
