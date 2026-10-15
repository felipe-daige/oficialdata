<?php

namespace App\Console\Commands;

use App\Models\ConsultaResultado;
use App\Services\Consultas\ComprovanteArquivador;
use App\Support\Documento;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Backfill do comprovante NOSSO para o "sem emissão" (INDETERMINADO) já consultado — o motor faz
 * o mesmo nas consultas novas desde 2026-10-15 (`ProcessarConsultaJob`).
 *
 * Mesma regra do motor, qualquer fonte menos duas etapas, e só quando a ORIGEM respondeu
 * (`_fontes_meta`; falha nossa também sai INDETERMINADO) —
 * {@see ComprovanteArquivador::pedeComprovanteSemEmissao()}:
 *   - arquivo é o "sintetizado" do provedor → troca pelo nosso;
 *   - não há arquivo → gera o nosso;
 *   - arquivo é documento da origem (tela do órgão, certidão do robô) → FICA, não se toca.
 *
 * O sintetizado antigo não é apagado: vai para `comprovantes-substituidos/` (fora de Meus
 * Arquivos e da cota) e o caminho fica em `comprovante_provedor_arquivo`. Idempotente: bloco já
 * com `comprovante_sintetico` é pulado. Dry-run por padrão; --force aplica.
 */
class ComprovantesSemEmissaoCommand extends Command
{
    protected $signature = 'comprovantes:sem-emissao
        {--force : Aplica (sem isto, só simula)}
        {--resultado=* : Limita a estes ids de consulta_resultados}';

    protected $description = 'Gera o comprovante próprio do INDETERMINADO já consultado, no lugar do arquivo sintetizado do provedor';

    public function handle(ComprovanteArquivador $arquivador): int
    {
        $aplicar = (bool) $this->option('force');
        $ids = array_values(array_filter(array_map('intval', (array) $this->option('resultado'))));
        $gerados = 0;
        $mantidos = 0;
        $falhas = 0;

        ConsultaResultado::query()
            ->whereRaw('resultado_dados::text like ?', ['%INDETERMINADO%'])
            ->when($ids !== [], fn ($q) => $q->whereIn('id', $ids))
            ->with(['lote:id,user_id', 'participante:id,razao_social,documento,uf', 'cliente:id,razao_social,nome,documento,uf'])
            ->orderBy('id')
            ->chunkById(100, function ($resultados) use ($arquivador, $aplicar, &$gerados, &$mantidos, &$falhas) {
                foreach ($resultados as $r) {
                    $dados = (array) $r->resultado_dados;
                    $mudou = false;

                    foreach ($dados as $chave => $bloco) {
                        if (! is_array($bloco)
                            || ! empty($bloco['comprovante_sintetico'])
                            || ! ComprovanteArquivador::pedeComprovanteSemEmissao(
                                (string) $chave,
                                $bloco,
                                $dados['_fontes_meta'][$chave]['status'] ?? null,
                            )) {
                            continue;
                        }

                        $antigo = trim((string) ($bloco['comprovante_arquivo'] ?? ''));
                        $existe = $antigo !== '' && Storage::disk('local')->exists($antigo);
                        if ($existe && ! ComprovanteArquivador::arquivoEhSintetizado($antigo)) {
                            $mantidos++;

                            continue;
                        }

                        $this->line(sprintf('  #%d %s: %s', $r->id, $chave, $existe ? 'troca o sintetizado' : 'gera (sem arquivo)'));
                        if (! $aplicar) {
                            $gerados++;

                            continue;
                        }

                        $documento = (string) (Documento::normalizar((string) ($r->participante?->documento ?? $r->cliente?->documento ?? '')) ?? '');
                        $novo = $arquivador->arquivarSemEmissao(
                            (int) $r->lote?->user_id,
                            (string) $chave,
                            $documento,
                            (string) ($r->participante?->razao_social ?? $r->cliente?->razao_social ?? $r->cliente?->nome ?? ''),
                            (string) ($bloco['mensagem'] ?? ''),
                            $r->participante?->uf ?? $r->cliente?->uf,
                            $r->consultado_em ?? $r->created_at,
                        );
                        if ($novo === null) {
                            $falhas++;
                            $this->warn("  #{$r->id} {$chave}: falhou ao gerar");

                            continue;
                        }

                        if ($existe) {
                            // Fora de `comprovantes/`: some de Meus Arquivos e da cota, sem apagar.
                            $destino = 'comprovantes-substituidos/'.ltrim(substr($antigo, strlen('comprovantes/')), '/');
                            Storage::disk('local')->move($antigo, $destino);
                            $bloco['comprovante_provedor_arquivo'] = $destino;
                        }

                        unset($bloco['comprovante']);
                        $bloco['comprovante_arquivo'] = $novo['path'];
                        $bloco['comprovante_arquivado_em'] = $novo['arquivado_em'];
                        $bloco['comprovante_sintetico'] = true;
                        $dados[$chave] = $bloco;
                        $mudou = true;
                        $gerados++;
                    }

                    // Direto na tabela: o resultado não "mudou" para o cliente, só o papel.
                    if ($mudou) {
                        DB::table('consulta_resultados')->where('id', $r->id)->update(['resultado_dados' => json_encode($dados)]);
                    }
                }
            });

        $this->info(sprintf(
            '%s: %d comprovante(s), %d documento(s) da origem mantido(s), %d falha(s).',
            $aplicar ? 'Aplicado' : 'DRY-RUN (rode com --force)',
            $gerados,
            $mantidos,
            $falhas,
        ));

        return $falhas > 0 ? self::FAILURE : self::SUCCESS;
    }
}
