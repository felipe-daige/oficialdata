<?php

namespace App\Jobs;

use App\Models\ConsultaLote;
use App\Services\Api\DocumentosPessoaApi;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Somente a montagem local já feita pelo GET, sob a mesma trava por PDF. */
class PrepararPdfPessoaParceiroJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $loteId) {}

    public function handle(DocumentosPessoaApi $pessoas): void
    {
        $lote = ConsultaLote::where('origem', ConsultaLote::ORIGEM_PARCEIRO)->find($this->loteId);
        if ($lote && data_get($lote->resultado_resumo, 'documento_parceiro.pessoa') === true) {
            $pessoas->situacao($lote);
        }
    }
}
