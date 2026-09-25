<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte que completa o bloco lendo o COMPROVANTE já arquivado.
 *
 * Existe porque parte das origens entrega o dado só no documento: a CEAT do TRT15 devolve pela
 * InfoSimples o veredito (`conseguiu_emitir_certidao_negativa: false`) e nenhum campo com os
 * processos — eles estão impressos na certidão. Sem ler o arquivo, o cliente via "Irregular" sem
 * saber de quais ações (lote 763, 2026-09-24).
 *
 * O job chama depois de arquivar; a leitura roda nos workers, que NÃO têm `pdftotext` — quem
 * implementa lê o PDF em PHP. Falha de leitura devolve o bloco como veio: nunca inventa dado.
 */
interface FonteLeComprovante
{
    /**
     * @param  array<string, mixed>  $bloco  bloco normalizado da fonte
     * @param  string  $caminhoArquivo  caminho absoluto do comprovante arquivado
     * @return array<string, mixed>
     */
    public function completarComComprovante(array $bloco, string $caminhoArquivo): array;
}
