<?php

namespace App\Services\Rpa;

use App\Jobs\ImprimirComprovantePesquisaPreviaJob;
use App\Services\Consultas\ComprovanteArquivador;
use Illuminate\Support\Facades\Log;

/**
 * Documento da Pesquisa Prévia entregue FORA da espera de tela.
 *
 * 🔴 O caminho síncrono (`ProcessarConsultaJob`) monta o comprovante inline; a entrega tardia
 * (`rpa:pesquisa-previa-entregar`) não montava nada. Quem esperou além da tela recebia o resultado
 * no card e ficava **sem peça nenhuma** — tendo pago o emolumento do ONR. É o desfecho de quem
 * mais esperou saindo pior que o de quem foi atendido na hora.
 *
 * O que sai daqui é a mesma coisa dos dois lados:
 *  - números OFICIAIS do ONR (best-effort, ~1 s de leitura) gravados no bloco, para o documento ser
 *    reconciliável contra a origem;
 *  - comprovante SINTÉTICO nosso — na busca negativa é o único documento possível, porque o ONR só
 *    emite relatório quando algum cartório aponta ocorrência;
 *  - impressão do relatório oficial por fora (fila `rpa`), que substitui o sintético no mesmo card,
 *    e só quando houve ocorrência.
 *
 * Tudo best-effort: o pedido já foi pago e respondido, e ficar sem documento não pode desfazer uma
 * entrega que deu certo.
 */
class ComprovantePesquisaPreviaService
{
    public function __construct(private ComprovanteArquivador $arquivador) {}

    /**
     * Campos a mesclar no bloco `pesquisa_previa_bens`. Array vazio = nada a fazer (já tem
     * documento, ou o bloco não é um desfecho de busca).
     *
     * @param  array<string,mixed>  $bloco  bloco já normalizado pela fonte
     * @return array<string,mixed>
     */
    public function garantir(array $bloco, int $userId, int $loteId, string $alvoTipo, int $alvoId): array
    {
        if (! empty($bloco['comprovante_arquivo']) || ! empty($bloco['comprovante'])) {
            return [];
        }

        // `ocorrencia` só existe no bloco de desfecho: acompanhamento (EM_EMISSAO) e não-entrega
        // não têm o que documentar.
        if (! array_key_exists('ocorrencia', $bloco)) {
            return [];
        }

        $rotulo = ComprovanteArquivador::rotuloFonte(
            'pesquisa_previa_bens',
            (string) ($bloco['pesquisado_documento'] ?? ''),
        );
        $slug = trim((string) ($bloco['pesquisa_slug'] ?? ''));
        $origem = $this->leiturasOficiais($slug);

        $extras = [];
        if (($origem['estatisticas'] ?? null) !== null) {
            $extras['origem_estatisticas'] = $origem['estatisticas'];
        }
        if (($origem['recibo'] ?? null) !== null) {
            $extras['origem_recibo'] = $origem['recibo'];
        }

        $arquivo = $this->arquivador->arquivarPesquisaPrevia($userId, $rotulo, $bloco + ['origem' => $origem]);
        if ($arquivo !== null) {
            $extras['comprovante_arquivo'] = $arquivo['path'];
            $extras['comprovante_arquivado_em'] = $arquivo['arquivado_em'];
            $extras['comprovante_sintetico'] = true;
        }

        // Sem achado o ONR não emite relatório: despachar o browser só confirmaria isso gastando
        // uma corrida.
        if ($slug !== '' && ($bloco['ocorrencia'] ?? false) === true) {
            ImprimirComprovantePesquisaPreviaJob::dispatch(
                $loteId, $alvoTipo, $alvoId, $slug, $userId, $rotulo,
            )->onQueue('rpa');
        }

        return $extras;
    }

    /** Números que a ORIGEM afirma. Falha aqui degrada o documento, não o cancela. */
    private function leiturasOficiais(string $slug): array
    {
        if ($slug === '') {
            return [];
        }

        try {
            return (array) (app(RpaClient::class)->leiturasOficiais($slug)['oficiais'] ?? []);
        } catch (\Throwable $e) {
            Log::warning('leituras oficiais da Pesquisa Prévia falharam na entrega tardia', [
                'slug' => $slug, 'erro' => $e->getMessage(),
            ]);

            return [];
        }
    }
}
