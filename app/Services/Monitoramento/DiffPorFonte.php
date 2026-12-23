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
 * CONTAGEM é diferente ({@see contagens()}): o total (`total_registros`, `total_processos`,
 * `total_areas`... conforme a fonte) é um inteiro sem data, protocolo nem id novo a cada execução,
 * então não vira o "alerta que sempre dispara". Isso NÃO garante que só mude quando o alvo muda:
 * resposta parcial ou paginada da origem também move o número. A regra vale só onde NÃO existe
 * bucket, para fonte de dado que de outro modo ficaria muda.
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

        return $this->comparar($this->bucketsDe($antes), $this->bucketsDe($agora));
    }

    /**
     * Pares recentes do painel, em blocos para limitar o pico de JSON. Um lote de grupo
     * pode ter vários resultados, por isso o alvo segue o mesmo critério de resultadoDe().
     */
    public function entrePares(\Illuminate\Support\Collection $pares): array
    {
        $mudancas = [];
        foreach ($pares->chunk(50) as $bloco) {
            $ids = $bloco->flatten(1)->pluck('id')->all();
            $resultados = ConsultaResultado::query()->from('consulta_resultados as r')
                ->join('monitoramento_consultas as m', 'm.consulta_lote_id', 'r.consulta_lote_id')
                ->join('consulta_lotes as l', 'l.id', 'r.consulta_lote_id')
                ->whereColumn('l.user_id', 'm.user_id')
                ->whereIntegerInRaw('m.id', $ids)
                ->whereRaw('case when m.cliente_id is not null then r.cliente_id = m.cliente_id
                    when m.participante_id is not null then r.participante_id = m.participante_id else true end')
                ->distinct('m.id')->orderBy('m.id')->orderBy('r.id')
                ->with(['lote:id,user_id,fontes_selecionadas', 'cliente:id,documento', 'participante:id,documento'])
                ->get(['m.id as ciclo_id', 'r.id', 'r.consulta_lote_id', 'r.alvo_documento', 'r.participante_id', 'r.cliente_id', 'r.resultado_dados'])
                ->keyBy('ciclo_id');
            foreach ($bloco as $assinatura => $par) {
                $antes = $resultados->get($par->last()->id);
                $agora = $resultados->get($par->first()->id);
                if ($antes && $agora) {
                    $mudancas[$assinatura] = $this->comparar(
                        $this->bucketsDosBlocos($this->blocosDe($antes)),
                        $this->bucketsDosBlocos($this->blocosDe($agora)),
                    );
                }
            }
        }

        return $mudancas;
    }

    private function comparar(array $bucketsAntes, array $bucketsAgora): array
    {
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

        // Blocos calculados UMA vez por ciclo e reusados para bucket e título.
        $blocosAntes = $this->blocosDe($resAntes);
        $blocosAgora = $this->blocosDe($resAgora);
        $comBucket = array_keys($this->bucketsDosBlocos($blocosAntes) + $this->bucketsDosBlocos($blocosAgora));
        $titulos = $this->titulosDe($blocosAgora);

        $mudancas = [];
        foreach (ResultadoDetalhePresenter::chavesComContagem() as $chave) {
            // Defensivo: INALCANÇÁVEL hoje, porque o presenter entrega bloco de fonte de contagem com
            // badge null por construção — logo ela nunca produz bucket. Protege o dia em que alguém
            // der badge a uma fonte de contagem: sem isto o mesmo ciclo geraria dois alertas. Não há
            // teste cobrindo este ramo (forçá-lo exigiria um estado que o presenter não produz).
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

    /**
     * @param  list<array<string, mixed>>  $blocos
     * @return array<string, string> título de cada bloco, por chave
     */
    private function titulosDe(array $blocos): array
    {
        $out = [];
        foreach ($blocos as $bloco) {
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
        // Mesma regra da fita do presenter: falha da origem não é fato sobre o alvo.
        $situacao = is_array($dados[$chave] ?? null) ? ($dados[$chave]['status_consulta'] ?? null) : null;
        if ($situacao !== null && ! in_array($situacao, ['SUCESSO', 'NAO_ENCONTRADO'], true)) {
            return null;
        }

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

        return $resultado ? $this->bucketsDosBlocos($this->blocosDe($resultado)) : [];
    }

    /**
     * Só a classificação: o diff lê chave, título e badge, e o modo completo carrega o cruzamento
     * (consulta ao banco) que aqui não serve para nada.
     *
     * @return list<array<string, mixed>>
     */
    private function blocosDe(ConsultaResultado $resultado): array
    {
        return $this->presenter->blocos($resultado, [], true);
    }

    /**
     * @param  list<array<string, mixed>>  $blocos
     * @return array<string, array{bucket: string, titulo: string}>
     */
    private function bucketsDosBlocos(array $blocos): array
    {
        $out = [];
        foreach ($blocos as $bloco) {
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
