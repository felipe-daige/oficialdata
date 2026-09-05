<?php

namespace App\Console\Commands;

use App\Jobs\CapturarTelaOrigemJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Console\Command;

/**
 * Reemite o comprovante COM a imagem da tela, para consultas em que a captura não aconteceu.
 *
 * A captura roda fora do caminho crítico e falha em silêncio de propósito — chromium ocupado ou
 * container fora do ar não podem derrubar uma consulta já entregue. O preço é que o comprovante
 * fica sem a imagem **para sempre**, e ninguém percebe: o cliente recebe uma peça mais fraca do
 * que a que a gente sabe produzir.
 *
 * 🔴 **Não custa nada e não toca na origem.** O HTML arquivado continua no disco; a imagem sai
 * dele, não de uma segunda visita ao portal. É o mesmo caminho do job — e a mesma trava: só
 * substitui comprovante SINTÉTICO nosso.
 *
 *   php artisan consulta:recapturar-tela --pendentes           # o que ficou sem imagem
 *   php artisan consulta:recapturar-tela --pendentes --executar
 *   php artisan consulta:recapturar-tela 12345 --executar      # um resultado
 */
class ConsultaRecapturarTelaCommand extends Command
{
    protected $signature = 'consulta:recapturar-tela'
        .' {resultado? : id do consulta_resultados}'
        .' {--pendentes : varre os resultados com página arquivada e comprovante sem imagem}'
        .' {--limite=50 : teto da varredura}'
        .' {--executar : sem esta flag o comando só LISTA}';

    protected $description = 'Reemite o comprovante com a imagem da tela da origem quando a captura não aconteceu';

    public function handle(FonteRegistry $registry): int
    {
        $id = $this->argument('resultado');

        if ($id === null && ! $this->option('pendentes')) {
            $this->error('Informe um id de resultado ou use --pendentes.');

            return self::FAILURE;
        }

        $alvos = $id !== null
            ? ConsultaResultado::where('id', (int) $id)->get()
            : $this->pendentes();

        if ($alvos->isEmpty()) {
            $this->info('Nada a recapturar.');

            return self::SUCCESS;
        }

        $executar = (bool) $this->option('executar');
        $despachados = 0;

        foreach ($alvos as $resultado) {
            foreach ($this->fontesSemImagem($resultado, $registry) as $chave) {
                $this->line(sprintf(
                    '%s resultado %d · %s',
                    $executar ? 'recapturando' : 'pendente',
                    $resultado->id,
                    $chave,
                ));

                if (! $executar) {
                    continue;
                }

                $alvo = $resultado->participante ?? $resultado->cliente;
                $documento = (string) ($alvo->documento ?? '');

                CapturarTelaOrigemJob::dispatch(
                    $resultado->consulta_lote_id,
                    $resultado->participante_id !== null ? 'participante' : 'cliente',
                    (int) ($resultado->participante_id ?? $resultado->cliente_id),
                    $chave,
                    (int) $resultado->lote?->user_id,
                    // O MESMO rótulo do job original: é ele que nomeia o arquivo na central do
                    // cliente, e um nome diferente faria a reemissão parecer outro documento.
                    ComprovanteArquivador::rotuloFonte($chave, $documento),
                    $documento,
                    (string) ($alvo->razao_social ?? $alvo->nome ?? ''),
                )->onQueue('rpa');

                $despachados++;
            }
        }

        $this->newLine();
        $this->info($executar
            ? $despachados.' captura(s) na fila `rpa`.'
            : 'Ensaio — nada foi despachado. Repita com --executar.');

        return self::SUCCESS;
    }

    /**
     * Quem tem página arquivada e comprovante ainda sem imagem. O filtro grosso vai no SQL (o
     * `resultado_dados` é jsonb e a varredura completa é cara); a decisão por fonte fica no PHP,
     * onde o contrato da fonte é legível.
     *
     * @return \Illuminate\Support\Collection<int, ConsultaResultado>
     */
    private function pendentes(): \Illuminate\Support\Collection
    {
        return ConsultaResultado::whereRaw("resultado_dados::text LIKE '%origem_paginas%'")
            ->whereRaw("resultado_dados::text NOT LIKE '%comprovante_com_tela%'")
            ->orderByDesc('id')
            ->limit(max(1, (int) $this->option('limite')))
            ->get();
    }

    /** @return list<string> */
    private function fontesSemImagem(ConsultaResultado $resultado, FonteRegistry $registry): array
    {
        $chaves = [];

        foreach ((array) $resultado->resultado_dados as $chave => $bloco) {
            if (! is_array($bloco) || ($bloco['comprovante_sintetico'] ?? false) !== true) {
                continue;
            }

            if (($bloco['comprovante_com_tela'] ?? false) === true) {
                continue;
            }

            $temArquivo = false;
            foreach ((array) ($bloco['origem_paginas'] ?? []) as $pagina) {
                $temArquivo = $temArquivo || ! empty($pagina['arquivo']);
            }

            if ($temArquivo && $registry->get($chave) instanceof FonteSemComprovanteDaOrigem) {
                $chaves[] = $chave;
            }
        }

        return $chaves;
    }
}
