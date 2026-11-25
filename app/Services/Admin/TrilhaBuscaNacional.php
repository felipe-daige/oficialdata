<?php

namespace App\Services\Admin;

use App\Services\Api\EspecificacaoBuscaProcessualNacional;
use App\Support\Api\ChavesDaFonte;
use App\Support\NomeFonte;
use Illuminate\Support\Facades\DB;

/**
 * O que a trilha admin precisa saber da busca processual nacional além das linhas de fonte: quantas
 * fontes foram PEDIDAS e quais nunca rodaram.
 *
 * 🔴 A linha da trilha nasce do resultado gravado, então tribunal que não rodou não existe nela. No
 * lote 1170 (23/11/2026) o bloco do TJBA esgotou as tentativas na fila, o batch foi cancelado e 33
 * das 103 fontes (TJBA Projudi, TRF4 e todas as CEATs) nunca foram consultadas: a tela dizia
 * "concluido · 70 fontes" e nada acusava o buraco.
 */
class TrilhaBuscaNacional
{
    public const PRODUTO = 'Busca processual nacional';

    public static function ehNacional(?string $apiSlug, bool $temPlano): bool
    {
        return $temPlano || $apiSlug === EspecificacaoBuscaProcessualNacional::SLUG;
    }

    /**
     * @param  array<int, list<string>>  $pedidas  lote → fontes vendidas (`busca_nacional.fontes`)
     * @param  array<int, bool>  $abertos  lote → ainda em andamento
     * @return array<int, object{total: int, faltando: list<string>, aberto: bool, interrompida: bool}>
     */
    public function dosLotes(array $pedidas, array $abertos): array
    {
        if ($pedidas === []) {
            return [];
        }

        $ids = array_keys($pedidas);
        $gravadas = [];
        foreach (DB::select('
            SELECT r.consulta_lote_id AS lote, k.chave
            FROM consulta_resultados r
            CROSS JOIN LATERAL (
                SELECT jsonb_array_elements_text(
                    CASE WHEN jsonb_typeof(r.resultado_dados->\'consultas_realizadas\') = \'array\'
                         THEN r.resultado_dados->\'consultas_realizadas\' ELSE \'[]\'::jsonb END)
                UNION SELECT jsonb_object_keys(
                    CASE WHEN jsonb_typeof(r.resultado_dados->\'_fontes_erro\') = \'object\'
                         THEN r.resultado_dados->\'_fontes_erro\' ELSE \'{}\'::jsonb END)
                UNION SELECT jsonb_object_keys(
                    CASE WHEN jsonb_typeof(r.resultado_dados->\'_fontes_meta\') = \'object\'
                         THEN r.resultado_dados->\'_fontes_meta\' ELSE \'{}\'::jsonb END)
            ) k(chave)
            WHERE r.consulta_lote_id IN ('.implode(',', array_map('intval', $ids)).')') as $r) {
            $gravadas[(int) $r->lote][(string) $r->chave] = true;
        }

        $interrompidos = DB::table('job_batches')
            ->whereIn('name', array_map(fn ($id) => 'consulta-avulsa-'.$id, $ids))
            ->whereNotNull('cancelled_at')->pluck('name')->flip();

        $saida = [];
        foreach ($pedidas as $id => $fontes) {
            $faltando = array_values(array_filter($fontes, fn (string $fonte) => ! array_filter(
                ChavesDaFonte::de($fonte),
                fn (string $chave) => isset($gravadas[$id][$chave]),
            )));

            $saida[$id] = (object) [
                'total' => count($fontes),
                'faltando' => collect($faltando)->map(fn (string $f) => NomeFonte::de($f))->sort(SORT_NATURAL)->values()->all(),
                'aberto' => (bool) ($abertos[$id] ?? false),
                'interrompida' => isset($interrompidos['consulta-avulsa-'.$id]),
            ];
        }

        return $saida;
    }
}
