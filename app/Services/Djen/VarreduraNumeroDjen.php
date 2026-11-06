<?php

namespace App\Services\Djen;

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use Illuminate\Support\Carbon;

/**
 * Monitoramento de processo pelo **número**, direto no DJEN — sem OAB, sem login, sem custo.
 *
 * 🔴 **Por que existe.** Até 2026-11-05 só havia varredura por OAB (`VarreduraOab`), então processo
 * de tribunal sem fonte própria ficava sem acompanhamento nenhum: o cliente via a ficha parada.
 * O ES é o caso que escancarou isso — o TJES desligou a Consulta Pública (manda para o PDPJ, com
 * login gov.br) e não há fonte de acervo, mas a **publicação que move prazo é pública** e o DJEN
 * aceita `numeroProcesso` (medido: 4 intimações de um processo do TJES, com datas).
 *
 * ⚠️ **Não grava `djen_comunicacoes`**, e é de propósito: a tabela tem `oab_monitorada_id` NOT NULL
 * e chave única `(oab, djen_id)` — ela é o ledger da varredura POR OAB. Aqui o produto é a
 * movimentação do processo, e a identidade do ato é a mesma (`hashDe(data, 'djen #id')`), então uma
 * publicação vista pelos dois caminhos NÃO duplica a linha do tempo.
 *
 * ⚠️ `notificada_em` fica NULO ao contrário do caminho da OAB: lá quem avisa é o
 * `NotificadorIntimacoesOab`; aqui o processo é monitorado e quem avisa é o
 * `NotificadorMovimentacoes` de sempre.
 */
class VarreduraNumeroDjen
{
    public function __construct(private DjenClient $djen) {}

    /** Teto de páginas por processo. 50 itens por página já cobre histórico de processo antigo. */
    public const MAX_PAGINAS = 10;

    /**
     * Varre um processo e devolve o que aconteceu.
     *
     * @param  int|null  $dias  janela em dias; `null` usa a última verificação (com 2 dias de folga)
     *                          ou 30 dias quando o processo nunca foi verificado.
     * @return array{itens:int, novas:int, paginas:int, indisponivel:bool}
     */
    public function varrer(Processo $processo, ?int $dias = null): array
    {
        $numero = preg_replace('/\D/', '', (string) $processo->numero_cnj);

        if (strlen($numero) !== 20) {
            return ['itens' => 0, 'novas' => 0, 'paginas' => 0, 'indisponivel' => true];
        }

        [$inicio, $fim] = $this->janela($processo, $dias);

        $itens = 0;
        $novas = 0;
        $paginas = 0;

        for ($pagina = 1; $pagina <= self::MAX_PAGINAS; $pagina++) {
            $r = $this->djen->porNumero($numero, $pagina, $inicio, $fim);

            // `null` = DJEN não respondeu. Interrompe sem marcar verificação: senão a janela
            // avançaria sobre dias que ninguém leu, e a publicação perdida não volta.
            if ($r === null) {
                return ['itens' => $itens, 'novas' => $novas, 'paginas' => $paginas, 'indisponivel' => true];
            }

            $paginas++;
            $lote = (array) $r['items'];
            $itens += count($lote);

            foreach ($lote as $it) {
                $novas += $this->gravar($processo, $it) ? 1 : 0;
            }

            if (count($lote) < DjenClient::POR_PAGINA) {
                break;
            }
        }

        $processo->forceFill([
            'ultima_verificacao_em' => now(),
            'ultima_vez_visto_em' => now(),
        ])->save();

        return ['itens' => $itens, 'novas' => $novas, 'paginas' => $paginas, 'indisponivel' => false];
    }

    /**
     * Grava a publicação como movimentação. `true` quando é nova.
     *
     * Publicação CANCELADA (`status = C`) não entra: ela não aconteceu. Se já estiver na linha do
     * tempo por outro caminho, vira ruído — mesma regra do `RegistrarComunicacoesDjen`.
     */
    private function gravar(Processo $processo, array $it): bool
    {
        $data = (string) ($it['data_disponibilizacao'] ?? '');
        $djenId = $it['id'] ?? null;

        if ($data === '' || $djenId === null) {
            return false;
        }

        $hash = ProcessoMovimentacao::hashDe($data, 'djen #'.$djenId);

        if (($it['status'] ?? 'P') === 'C') {
            ProcessoMovimentacao::where('processo_id', $processo->id)->where('data', $data)->where('hash', $hash)
                ->update(['tier' => ProcessoMovimentacao::TIER_RUIDO]);

            return false;
        }

        $tipo = (string) ($it['tipoComunicacao'] ?? 'Comunicação');
        $rotulo = trim($tipo.' publicada no DJEN — '.(string) ($it['nomeOrgao'] ?? ''), ' —');

        $mov = ProcessoMovimentacao::firstOrCreate(
            ['processo_id' => $processo->id, 'data' => $data, 'hash' => $hash],
            [
                'texto' => $rotulo,
                'teor' => DjenTexto::limpar($it['texto'] ?? ''),
                'rotulo' => 'djen',
                'historica' => false,
                'detectada_em' => now(),
                'tier' => $tipo === 'Intimação' ? ProcessoMovimentacao::TIER_CRITICO : ProcessoMovimentacao::TIER_RELEVANTE,
            ],
        );

        return $mov->wasRecentlyCreated;
    }

    /** @return array{0: string, 1: string} início e fim no formato que o DJEN espera */
    private function janela(Processo $processo, ?int $dias): array
    {
        $fim = now();

        if ($dias !== null) {
            return [$fim->copy()->subDays(max(1, $dias))->toDateString(), $fim->toDateString()];
        }

        $desde = $processo->ultima_verificacao_em
            ? Carbon::parse($processo->ultima_verificacao_em)->subDays(2)
            : $fim->copy()->subDays(30);

        return [$desde->toDateString(), $fim->toDateString()];
    }
}
