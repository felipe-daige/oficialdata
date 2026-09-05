<?php

namespace App\Services\Monitoramento;

use App\Models\ConsultaResultado;
use App\Models\MonitoramentoConsulta;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Support\CertidaoBadge;

/**
 * Compara dois ciclos de monitoramento FONTE A FONTE.
 *
 * Por que existe: `situacaoGeral()` resume o ciclo inteiro em três níveis
 * (regular/atenção/irregular), e faz isso olhando SÓ as cinco certidões de regularidade
 * (`CERTIDOES_BADGE`) mais a situação cadastral da Receita. Enquanto o monitoramento vendia
 * kit fiscal isso bastava. Com o catálogo à la carte aberto, protesto, CADIN, sanção, dívida
 * ativa e processo passaram a ser monitoráveis — e nenhum deles move aquele escalar. O cliente
 * pagava o ciclo, o protesto aparecia, e o alerta não saía.
 *
 * O que compara: o BUCKET de cada fonte (`regular`/`indeterminado`/`atencao`), derivado do
 * mesmo badge que a tela de detalhe já mostra. Reusar o badge é deliberado — assim o alerta
 * nunca discorda do que o usuário vê ao abrir o resultado.
 *
 * O que NÃO compara: o payload cru. Quase toda fonte devolve data de consulta, protocolo e
 * identificadores novos a cada execução; um hash do payload acusaria mudança em todo ciclo, e
 * um alerta que sempre dispara é igual a um alerta que nunca dispara.
 */
class DiffPorFonte
{
    /**
     * Só o que é FATO sobre o alvo entra no ranking. `falha` e `neutro` ficam de fora de
     * propósito: dizem que a consulta não rodou (ou não tem veredito), não que algo mudou na
     * empresa. Tratá-los como estado faria a origem instável virar "situação piorou".
     */
    private const ORDEM = ['regular' => 0, 'indeterminado' => 1, 'atencao' => 2];

    public function __construct(private ResultadoDetalhePresenter $presenter) {}

    /**
     * Mudanças por fonte entre o ciclo anterior e o atual.
     *
     * Fonte que só aparece em um dos lados é ignorada: ou o usuário mudou a seleção, ou a
     * origem não respondeu. Nos dois casos não houve mudança MEDIDA no alvo, e anunciar uma
     * seria inventar fato.
     *
     * @return list<array{chave: string, titulo: string, de: string, para: string, piorou: bool}>
     */
    public function entre(?MonitoramentoConsulta $antes, ?MonitoramentoConsulta $agora): array
    {
        if (! $antes || ! $agora) {
            return [];
        }

        $bucketsAntes = $this->bucketsDe($antes);
        $bucketsAgora = $this->bucketsDe($agora);

        $mudancas = [];
        foreach ($bucketsAgora as $chave => $atual) {
            if (! isset($bucketsAntes[$chave])) {
                continue;
            }
            $anterior = $bucketsAntes[$chave];
            if ($anterior['bucket'] === $atual['bucket']) {
                continue;
            }

            $mudancas[] = [
                'chave' => $chave,
                'titulo' => $atual['titulo'],
                'de' => $anterior['bucket'],
                'para' => $atual['bucket'],
                'piorou' => self::ORDEM[$atual['bucket']] > self::ORDEM[$anterior['bucket']],
            ];
        }

        // Piora primeiro: numa lista de 8 mudanças, a que custa dinheiro tem que ser a primeira
        // linha do e-mail, não a sexta.
        usort($mudancas, fn (array $a, array $b) => ($b['piorou'] <=> $a['piorou']) ?: strcmp($a['titulo'], $b['titulo']));

        return $mudancas;
    }

    /**
     * Bucket por fonte de um ciclo, indexado pela chave da fonte.
     *
     * @return array<string, array{bucket: string, titulo: string}>
     */
    private function bucketsDe(MonitoramentoConsulta $consulta): array
    {
        $resultado = $this->resultadoDe($consulta);
        if (! $resultado) {
            return [];
        }

        $out = [];
        foreach ($this->presenter->blocos($resultado) as $bloco) {
            $chave = $bloco['chave'] ?? null;
            // `cadastro` não tem veredito de regularidade — é a ficha da Receita, e a mudança
            // dela já é coberta por `situacao_cadastral` no resumo do ciclo.
            if (! is_string($chave) || $chave === '' || $chave === 'cadastro') {
                continue;
            }

            $bucket = $this->bucket($bloco['badge']['hex'] ?? null);
            if ($bucket === null) {
                continue;
            }

            $out[$chave] = [
                'bucket' => $bucket,
                'titulo' => (string) ($bloco['titulo'] ?? $chave),
            ];
        }

        return $out;
    }

    /**
     * ConsultaResultado do ciclo — o monitoramento não tem motor próprio, cada ciclo é um lote
     * da pipeline de consulta. Null quando o lote não existe mais (ciclo antigo): sem os dois
     * lados não há diff, e é melhor não alertar do que alertar errado.
     */
    private function resultadoDe(MonitoramentoConsulta $consulta): ?ConsultaResultado
    {
        if (! $consulta->consulta_lote_id) {
            return null;
        }

        $query = ConsultaResultado::where('consulta_lote_id', $consulta->consulta_lote_id);
        if ($consulta->cliente_id) {
            $query->where('cliente_id', $consulta->cliente_id);
        } elseif ($consulta->participante_id) {
            $query->where('participante_id', $consulta->participante_id);
        }

        return $query->first();
    }

    /**
     * Badge da fonte → bucket comparável. Espelha `ResultadoDetalhePresenter::bucketHex()`, que
     * é privado; `falha`/`erro interno`/neutro voltam null porque não são estado do alvo.
     *
     * 🔴 Se o mapa de cores do badge mudar, este método muda junto — as duas leituras têm que
     * concordar, senão o alerta contradiz a tela.
     */
    private function bucket(?string $hex): ?string
    {
        return match ($hex) {
            CertidaoBadge::HEX_REGULAR => 'regular',
            CertidaoBadge::HEX_IRREGULAR => 'atencao',
            CertidaoBadge::HEX_INDETERMINADO => 'indeterminado',
            default => null,
        };
    }
}
