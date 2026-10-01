<?php

namespace App\Services\Consultas\Saude\Handlers;

use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Services\Consultas\RetryConsultaService;
use App\Services\Consultas\Saude\Contracts\PendenciaHandler;
use App\Services\Consultas\Saude\EntregaPendencia;

/**
 * Reprocessa uma consulta de CNPJ/CPF pendurada, redisparando o MESMO job da consulta original
 * escopado à fonte que falhou.
 *
 * Delega a montagem a `RetryConsultaService::montarJob` — a reconsulta manual já resolve tudo o
 * que o job precisa para rodar de verdade, e reimplementar isso aqui foi o bug pego na revisão:
 *
 *  - `consultasIncluidas`/`etapas` derivados do plano ou do catálogo. Passar `[]` faz
 *    `FonteRegistry::fontesDe([])` devolver vazio, o `somenteFontes` filtrar um array já vazio e
 *    o job **não consultar fonte nenhuma** — a pendência nunca entregaria e viraria estorno 63 h
 *    depois.
 *  - `matriz_filial` do resultado persistido: sem ele `CndFederalFonte::params()` volta à
 *    heurística da ORDEM do CNPJ, que já mandou consulta para o CNPJ errado (lote #220).
 *  - `municipio`/`uf` do cadastro: sem eles CND Municipal e CEAT/TRT cairiam em INDISPONÍVEL só
 *    no reteste.
 */
class ConsultaCnpjPendenciaHandler implements PendenciaHandler
{
    public function __construct(private RetryConsultaService $retry) {}

    public function tipo(): string
    {
        return ConsultaPendencia::TIPO_CONSULTA_CNPJ;
    }

    public function reprocessar(ConsultaPendencia $pendencia, bool $sonda = false): void
    {
        $lote = ConsultaLote::find($pendencia->referencia_id);

        if ($lote === null || $pendencia->alvo_tipo === null || $pendencia->alvo_id === null) {
            return;
        }

        $job = $this->retry->montarJob(
            $lote,
            (string) $pendencia->alvo_tipo,
            (int) $pendencia->alvo_id,
            [$pendencia->fonte],
            // O preço deste reteste é o que a pendência RETÉM, na chave VENDIDA (#2 residual,
            // 2026-09-30). `null` fazia `montarJob` reprecificar o lote avulso pela tabela CHEIA:
            // célula coberta pela cota (retém R$ 0) congelava o preço cheio na certidão de 2
            // etapas e a falha da etapa 2 estornava dinheiro nunca cobrado. Lote de PLANO segue
            // sem mapa — debita por fonte executada e estorna pelo custo interno.
            precosVenda: $lote->ehAvulsoPorFontes()
                ? [EntregaPendencia::chaveDoProduto((string) $pendencia->fonte) => round((float) $pendencia->valor_retido, 2)]
                : null,
            // A sonda é a ÚNICA que atravessa o breaker aberto. Sem isto `fontesDe()` corta a
            // fonte `fora` antes do laço e o job "reprocessa" nada: a pendência só queima um
            // degrau da escada por ciclo até estornar, e o breaker nunca reabre porque reabrir
            // depende de um sucesso que nunca é tentado. Medido na `cnd_federal` em 2026-09-03.
            sondarForaDoAr: $sonda,
            // Esta execução é o reteste da pendência: ela já retém o valor e tem escada própria,
            // então a fonte fora do ar NÃO recebe carimbo aqui. Ver
            // `ProcessarConsultaJob::$retesteDePendencia`.
            retesteDePendencia: true,
        );

        // Síncrono de propósito: o comando do scheduler precisa do desfecho para decidir entre
        // entregar, reagendar ou estornar. Despachar na fila devolveria o controle antes da
        // resposta e a pendência ficaria em loop de reagendamento.
        dispatch_sync($job);
    }

    public function descrever(ConsultaPendencia $pendencia): string
    {
        $nome = \App\Support\NomeFonte::de($pendencia->fonte);
        $doc = (string) $pendencia->alvo_documento;

        return $doc !== '' ? "{$nome} — {$doc}" : $nome;
    }
}
