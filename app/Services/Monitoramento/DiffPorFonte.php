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
 *
 * CONTAGEM é a exceção que NÃO contradiz isso ({@see contagens()}): `total_registros` é um inteiro
 * estável, que só se mexe quando a origem se mexe — não carrega data, protocolo nem id novo a cada
 * execução. Por isso comparar a contagem não vira o "alerta que sempre dispara", e a regra não foi
 * esquecida: ela vale só onde NÃO existe bucket, para fonte de dado que de outro modo ficaria muda.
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
     * Mudança de CONTAGEM entre dois ciclos, só para fonte de dado que não tem bucket.
     *
     * Fonte sem veredito de regularidade nunca aparece em `entre()`: roda, cobra e não pode
     * alertar. Quatro delas (sociedades, marcas, processos SIAM, áreas contaminadas) trazem um
     * chip de contagem, e "3 → 5 participações" é exatamente o aviso que se contrata.
     *
     * 🔴 Sem `piorou`, de propósito. Contagem não é veredito: achar nem sempre é má notícia e não
     * achar nem sempre é boa (verde sobre "1 óbito registrado" foi o bug do lote 401). Sem a chave,
     * o consumidor não tem como pintar cor a partir disto.
     *
     * Só entra fonte que (a) tem contagem declarada pelo presenter, (b) não produziu bucket em
     * NENHUM dos lados (senão um ciclo geraria dois alertas) e (c) tem inteiro de verdade nos dois
     * ciclos. Ausente ou não numérico NÃO vira 0: fabricaria "3 → 0" a partir de uma falha.
     *
     * @return list<array{chave: string, titulo: string, de: int, para: int}>
     */
    public function contagens(?MonitoramentoConsulta $antes, ?MonitoramentoConsulta $agora): array
    {
        if (! $antes || ! $agora) {
            return [];
        }

        $resAntes = $this->resultadoDe($antes);
        $resAgora = $this->resultadoDe($agora);
        if (! $resAntes || ! $resAgora) {
            return [];
        }

        $comBucket = array_keys($this->bucketsDe($antes) + $this->bucketsDe($agora));
        $titulos = $this->titulosDe($resAgora);

        $mudancas = [];
        foreach (ResultadoDetalhePresenter::chavesComContagem() as $chave) {
            if (in_array($chave, $comBucket, true) || ! isset($titulos[$chave])) {
                continue;
            }

            $campo = ResultadoDetalhePresenter::campoContagem($chave);
            $de = $this->totalDe($resAntes, $chave, $campo);
            $para = $this->totalDe($resAgora, $chave, $campo);
            if ($de === null || $para === null || $de === $para) {
                continue;
            }

            $mudancas[] = ['chave' => $chave, 'titulo' => $titulos[$chave], 'de' => $de, 'para' => $para];
        }

        usort($mudancas, fn (array $a, array $b) => strcmp($a['titulo'], $b['titulo']));

        return $mudancas;
    }

    /** @return array<string, string> título de cada bloco do resultado, por chave */
    private function titulosDe(ConsultaResultado $resultado): array
    {
        $out = [];
        foreach ($this->presenter->blocos($resultado) as $bloco) {
            $chave = $bloco['chave'] ?? null;
            if (is_string($chave) && $chave !== '') {
                $out[$chave] = (string) ($bloco['titulo'] ?? $chave);
            }
        }

        return $out;
    }

    private function totalDe(ConsultaResultado $resultado, string $chave, ?string $campo): ?int
    {
        $dados = $resultado->resultado_dados;
        $valor = is_array($dados) && $campo !== null && is_array($dados[$chave] ?? null)
            ? ($dados[$chave][$campo] ?? null)
            : null;

        if (is_int($valor)) {
            return $valor >= 0 ? $valor : null;
        }

        return is_string($valor) && ctype_digit($valor) ? (int) $valor : null;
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
