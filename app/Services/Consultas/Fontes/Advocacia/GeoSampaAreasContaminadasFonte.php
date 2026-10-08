<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;

/**
 * Passivo ambiental do IMÓVEL, no município de São Paulo — áreas contaminadas e processos SIGAC.
 *
 * Responde a linha **A45** da planilha de due diligence: *"o Imóvel não consta na relação de áreas
 * contaminadas ou sob investigação"*. Contrato medido em 2026-09-08, custo de provedor R$ 0.
 *
 * 🔴 **É a irmã ESPACIAL da {@see CetesbAreasContaminadasFonte}, e responde outra pergunta.**
 * Aquela casa por NOME no DataGEO estadual e devolve indício ("existe área em nome parecido com o
 * do consultado"); esta responde sobre o LOTE ("este imóvel tem passivo"). Numa due diligence de
 * compra e venda é a segunda que decide, porque a responsabilidade por área contaminada acompanha o
 * IMÓVEL, não quem o vendeu. As duas convivem: a estadual cobre São Paulo inteiro e pega passivo do
 * vendedor em qualquer cidade; esta é da capital e é sobre o bem.
 *
 * Duas camadas, com naturezas diferentes — e é por isso que as linhas vão rotuladas:
 *  - **`area_contaminada_reabilitada_svma`** (797) cadastra a ÁREA: classificação, contaminante,
 *    uso anterior, e em quais cadastros ela consta (CETESB, SIGAC, SIPOL);
 *  - **`GEOSAMPA_area_contaminada_sigac`** (18.165) cadastra o PROCESSO administrativo por lote —
 *    inclusive o de "atividade potencial", que é suspeita, não contaminação confirmada.
 *
 * 🔴 **`in_ativo` separa processo VIVO de encerrado, e a diferença é o parecer.** Um imóvel com
 * processo encerrado foi investigado e liberado; somá-lo ao passivo diria que um terreno já
 * reabilitado continua sob investigação. O histórico continua aparecendo — ele importa para a due
 * diligence — mas não conta como passivo de hoje.
 *
 * 🔴 **`"Não"` é STRING nos campos `in_cadastro_*`**, mesma armadilha do `"não consta"` do
 * {@see GeoSampaTombamentoFonte}: tratar campo não-vazio como confirmação diria que a área está
 * cadastrada na CETESB justamente quando a origem afirma que não está.
 *
 * 🔴 **Dado, nunca certidão** e **fonte sem veredito** — as duas regras duras da família, em
 * `docs/provedores/prefeitura-sp/geosampa.md` §5.
 */
class GeoSampaAreasContaminadasFonte implements Fonte, FonteSemComprovanteDaOrigem
{
    /** Rótulos das camadas, como o provider os escreve. */
    private const CAMADA_SVMA = 'Área contaminada (SVMA)';

    private const CAMADA_SIGAC = 'Processo SIGAC';

    /** A grafia com que a origem nega, nos campos `in_*`. */
    private const NEGATIVAS = ['não', 'nao', 'n', 'no', '0'];

    public function chave(): string
    {
        return 'geosampa_areas_contaminadas';
    }

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'geosampa';
    }

    public function slug(): string
    {
        return 'geosampa/areas-contaminadas';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        $sql = preg_replace('/\D/', '', (string) ($alvo['sql'] ?? '')) ?? '';

        return strlen($sql) === 11 ? ['sql' => $sql] : [];
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * ⚠️ Coluna nova aqui exige rótulo em `ResultadoDetalhePresenter::blocoConsultaPublica`:
     * chave sem rótulo é descartada em silêncio.
     *
     * @return array<string, string>
     */
    public function colunasComprovante(): array
    {
        return [
            'tipo' => 'Registro',
            'endereco' => 'Endereço',
            'classificacao' => 'Classificação',
            'contaminante' => 'Contaminante',
            'uso_anterior' => 'Uso anterior',
            'atividade' => 'Atividade',
            'situacao' => 'Situação',
            'processo' => 'Processo',
            'cadastro_cetesb' => 'Consta na CETESB',
            'atualizado_em' => 'Atualizado em',
        ];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.geosampa_areas_contaminadas', 1.00);
    }

    public function pronta(): bool
    {
        return in_array(
            $this->chave(),
            (array) config('advocacia.fontes_publicas_liberadas', []),
            true,
        );
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->params($alvo) !== [];
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A consulta de áreas contaminadas por imóvel cobre apenas o município de São Paulo e é '
            .'feita pelo SQL (o Código de Contribuinte do IPTU, 11 dígitos). Informe o SQL para '
            .'consultar este imóvel.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $registros = $this->registros($raw);
            $ativos = $this->ativos($registros);

            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'SUCESSO',
                'tem_passivo' => $ativos > 0,
                'registros_ativos' => $ativos,
                'cadastrada_na_cetesb' => $this->temCadastroCetesb($registros),
                'total_registros' => count($registros),
                'incidencias_omitidas' => (int) ($raw['incidencias_omitidas'] ?? 0),
                'registros' => $registros,
                'precisao' => $raw['precisao'] ?? 'exata',
                'mensagem' => $this->resumo($registros, $ativos, (string) ($raw['precisao'] ?? 'exata')),
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'NAO_ENCONTRADO',
                'tem_passivo' => false,
                'registros_ativos' => 0,
                'cadastrada_na_cetesb' => false,
                'total_registros' => 0,
                'registros' => [],
                'mensagem' => 'O imóvel não consta no cadastro municipal de áreas contaminadas nem em '
                    .'processo de gerenciamento de área contaminada (SIGAC), segundo a base '
                    .'cartográfica do Município de São Paulo. A consulta é do dado municipal, cobre a '
                    .'capital e não substitui manifestação da CETESB nem laudo de investigação.',
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([]),
            ]);
        }

        return [];
    }

    /** @return array<string, mixed> */
    private function identificacao(array $raw): array
    {
        return array_filter([
            'sql' => $raw['sql'] ?? null,
            'sql_formatado' => $raw['sql_formatado'] ?? null,
            'logradouro' => $raw['logradouro'] ?? null,
            'numero' => $raw['numero'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Uma linha por registro ambiental, com o TIPO na frente — a SVMA descreve a contaminação, o
     * SIGAC descreve o processo. Confundir os dois faria "atividade potencial" (suspeita) parecer
     * contaminação confirmada.
     *
     * @return list<array<string, string>>
     */
    private function registros(array $raw): array
    {
        $linhas = [];

        foreach ((array) ($raw['incidencias'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $linhas[] = array_filter([
                'tipo' => $this->texto($item['_camada'] ?? null),
                'endereco' => $this->texto($item['tx_endereco_area_contaminada'] ?? null),
                'classificacao' => $this->texto($item['dc_classificacao_area_contaminada'] ?? null),
                'contaminante' => $this->texto($item['tx_contaminante'] ?? null),
                'uso_anterior' => $this->texto($item['dc_uso_anterior_geral'] ?? null),
                'atividade' => $this->texto($item['dc_atividade'] ?? null),
                'situacao' => $this->situacao($item),
                'processo' => $this->texto($item['nr_processo'] ?? null),
                'cadastro_cetesb' => $this->afirmativo($item['in_cadastro_cetesb'] ?? null),
                'atualizado_em' => $this->data(
                    $item['dt_modificacao_cadastro'] ?? $item['dt_inclusao_cadastro'] ?? null
                ),
            ], fn ($v) => $v !== null && $v !== '');
        }

        return $linhas;
    }

    /**
     * Situação do registro. Só o SIGAC tem `in_ativo` — a área da SVMA é o cadastro em si, e o que
     * diz o estado dela é a `classificacao`.
     *
     * @param  array<string, mixed>  $item
     */
    private function situacao(array $item): ?string
    {
        if (! array_key_exists('in_ativo', $item)) {
            return null;
        }

        return $this->afirmativo($item['in_ativo'] ?? null, ['s', 'sim', 'y', '1']) !== null
            ? 'Ativo'
            : 'Encerrado';
    }

    /**
     * O valor quando a origem AFIRMA, `null` quando ela nega ou cala.
     *
     * 🔴 A negativa vem como TEXTO (`'Não'`), então campo não-vazio não é confirmação — mesma
     * armadilha do `"não consta"` do tombamento.
     *
     * @param  list<string>|null  $afirmativas
     */
    private function afirmativo(mixed $valor, ?array $afirmativas = null): ?string
    {
        $texto = $this->texto($valor);

        if ($texto === null) {
            return null;
        }

        $minusculo = mb_strtolower($texto);

        if ($afirmativas !== null) {
            return in_array($minusculo, $afirmativas, true) ? $texto : null;
        }

        return in_array($minusculo, self::NEGATIVAS, true) ? null : $texto;
    }

    /**
     * Quantos registros representam passivo VIVO.
     *
     * A área da SVMA conta sempre (ela é o cadastro da contaminação); o processo SIGAC só conta
     * enquanto ativo.
     *
     * @param  list<array<string, string>>  $registros
     */
    private function ativos(array $registros): int
    {
        $total = 0;

        foreach ($registros as $linha) {
            $tipo = $linha['tipo'] ?? '';

            if ($tipo === self::CAMADA_SVMA) {
                $total++;

                continue;
            }

            if ($tipo === self::CAMADA_SIGAC && ($linha['situacao'] ?? null) === 'Ativo') {
                $total++;
            }
        }

        return $total;
    }

    /** @param  list<array<string, string>>  $registros */
    private function temCadastroCetesb(array $registros): bool
    {
        foreach ($registros as $linha) {
            if (isset($linha['cadastro_cetesb'])) {
                return true;
            }
        }

        return false;
    }

    private function texto(mixed $valor): ?string
    {
        if ($valor === null || is_array($valor)) {
            return null;
        }

        $limpo = trim((string) $valor);

        return $limpo === '' ? null : $limpo;
    }

    /** `2026-08-09Z` (a grafia do GeoServer) → `09/08/2026`. */
    private function data(mixed $valor): ?string
    {
        $bruto = $this->texto($valor);

        if ($bruto === null) {
            return null;
        }

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $bruto, $m) === 1
            ? "{$m[3]}/{$m[2]}/{$m[1]}"
            : $bruto;
    }

    /** @param  list<array<string, string>>  $registros */
    private function resumo(array $registros, int $ativos, string $precisao): string
    {
        $encerrados = count($registros) - $ativos;
        $ressalva = ' Consulta ao dado municipal; não substitui manifestação da CETESB nem laudo de '
            .'investigação.';

        if ($precisao === 'aproximada') {
            $ressalva = ' ⚠️ Verificação APROXIMADA: o lote é grande demais para o filtro exato, então '
                .'foi usada a área envoltória do lote.'.$ressalva;
        }

        if ($ativos === 0) {
            $frase = 'O imóvel não consta com passivo ambiental ativo no cadastro municipal.';

            if ($encerrados > 0) {
                $frase .= ' ⚠️ Há '.$encerrados.' registro(s) de processo encerrado — o imóvel JÁ foi '
                    .'objeto de gerenciamento de área contaminada, o que importa ao histórico ainda '
                    .'que não seja passivo de hoje.';
            }

            return $frase.$ressalva;
        }

        $plural = $ativos === 1 ? 'registro ativo' : 'registros ativos';

        return "O imóvel CONSTA com {$ativos} {$plural} de área contaminada ou processo de "
            .'gerenciamento (SIGAC) no cadastro municipal.'.$ressalva;
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [
            $this->chave() => array_filter($dados, fn ($v) => $v !== null),
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
