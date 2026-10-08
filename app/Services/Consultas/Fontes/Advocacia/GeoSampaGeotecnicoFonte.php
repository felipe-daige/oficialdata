<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;

/**
 * Restrições geotécnicas e de risco do TERRENO, no município de São Paulo.
 *
 * Responde a linha **A44** da planilha de due diligence: *"não foram identificadas restrições
 * ambientais relevantes / o Imóvel se situa em área de [unidade geotécnica, várzea, APP, etc.]"*.
 * Contrato medido em 2026-09-08, custo de provedor R$ 0.
 *
 * Três camadas, e a primeira delas NÃO é do mesmo tipo que as outras duas:
 *  - **`carta_geotecnica`** (61) — a unidade geotécnica do terreno, com litologia, relevo e o texto
 *    de aptidão à urbanização. É **CARACTERIZAÇÃO**;
 *  - **`solo_mole`** (75) — feição de solo mole, que é problema de fundação. É **RESTRIÇÃO**;
 *  - **`area_risco_geologico`** (1.402) — área de risco mapeada pela Defesa Civil, com grau e
 *    processo (escorregamento, solapamento). É **RESTRIÇÃO**.
 *
 * 🔴 **A unidade geotécnica sozinha NÃO é restrição.** Todo lote coberto pela carta tem uma; contá-la
 * como restrição faria a fonte dizer que todo imóvel de São Paulo tem problema geotécnico, e o chip
 * de contagem viraria ruído. O que a unidade entrega é o CONTEXTO — "colinas, alta aptidão" contra
 * "planície aluvionar, baixa aptidão" — e é isso que o parecer cita.
 *
 * 🔴 **A ausência da carta também não é "sem restrição".** Medido em 2026-09-08: a carta não cobre
 * o município inteiro (2 de 3 pontos distantes sem cobertura). Quando ela não responde, o texto diz
 * que ela não cobre tudo — silêncio de origem parcial não pode virar atestado.
 *
 * 🔴 **`AREA ENCERRADA` e `AREA EM MONITORAMENTO` não são risco ativo.** A escala viva é R1..R4
 * (baixo, médio, alto, muito alto); as outras duas grafias são estados administrativos do
 * mapeamento. Mesma armadilha do `in_ativo` do SIGAC — a área encerrada continua aparecendo, porque
 * importa ao histórico, mas não conta como restrição de hoje.
 *
 * 🔴 **Dado, nunca certidão** e **fonte sem veredito** — as regras da família, em
 * `docs/provedores/prefeitura-sp/geosampa.md` §5. Risco geotécnico não é irregularidade de ninguém: é
 * atributo do terreno.
 */
class GeoSampaGeotecnicoFonte implements Fonte, FonteSemComprovanteDaOrigem
{
    private const CAMADA_CARTA = 'Unidade geotécnica';

    private const CAMADA_SOLO_MOLE = 'Solo mole';

    private const CAMADA_RISCO = 'Área de risco geológico';

    /**
     * A escala de risco geológico, traduzida.
     *
     * `r3` sozinho não diz nada a quem lê o parecer — e a escala R1..R4 (PMSP/IPT) é justamente o
     * que decide se o terreno exige contenção antes de qualquer obra.
     */
    private const GRAUS = [
        'r1' => 'R1 — baixo',
        'r2' => 'R2 — médio',
        'r3' => 'R3 — alto',
        'r4' => 'R4 — muito alto',
    ];

    /** Estados administrativos do mapeamento — não são grau de risco vivo. */
    private const GRAUS_INATIVOS = [
        'area encerrada' => 'Área encerrada',
        'área encerrada' => 'Área encerrada',
        'area em monitoramento' => 'Área em monitoramento',
        'área em monitoramento' => 'Área em monitoramento',
    ];

    public function chave(): string
    {
        return 'geosampa_geotecnico';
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
        return 'geosampa/geotecnico';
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
            'tipo' => 'Condição',
            'unidade' => 'Unidade geotécnica',
            'rocha' => 'Litologia',
            'relevo' => 'Relevo',
            'aptidao' => 'Aptidão à urbanização',
            'area' => 'Área mapeada',
            'grau' => 'Grau de risco',
            'processo' => 'Processo geológico',
            'vistoria_em' => 'Vistoria',
            'atualizado_em' => 'Atualizado em',
        ];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.geosampa_geotecnico', 1.00);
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
        return 'A consulta de restrições geotécnicas cobre apenas o município de São Paulo e é feita '
            .'pelo SQL do imóvel (o Código de Contribuinte do IPTU, 11 dígitos). Informe o SQL para '
            .'consultar este imóvel.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $registros = $this->registros($raw);
            $ativas = $this->restricoesAtivas($registros);

            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'SUCESSO',
                'tem_restricao' => $ativas > 0,
                'restricoes_ativas' => $ativas,
                'unidades_geotecnicas' => $this->unidades($registros) ?: null,
                'total_registros' => count($registros),
                'incidencias_omitidas' => (int) ($raw['incidencias_omitidas'] ?? 0),
                'registros' => $registros,
                'precisao' => $raw['precisao'] ?? 'exata',
                'mensagem' => $this->resumo($registros, $ativas, (string) ($raw['precisao'] ?? 'exata')),
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'NAO_ENCONTRADO',
                'tem_restricao' => false,
                'restricoes_ativas' => 0,
                'total_registros' => 0,
                'registros' => [],
                // 🔴 Diz explicitamente que a carta não cobre tudo. Sem isso, o silêncio de uma
                // origem de cobertura PARCIAL viraria atestado de terreno sem restrição.
                'mensagem' => 'Não foram identificadas restrições geotécnicas sobre o lote (solo mole '
                    .'ou área de risco geológico), e a carta geotécnica não retornou unidade para ele. '
                    .'⚠️ A carta geotécnica não cobre todo o município de São Paulo, então a ausência '
                    .'de unidade não atesta ausência de restrição — para terreno sem cobertura, a '
                    .'avaliação geotécnica é da área técnica.',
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

    /** @return list<array<string, string>> */
    private function registros(array $raw): array
    {
        $linhas = [];

        foreach ((array) ($raw['incidencias'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $linhas[] = array_filter([
                'tipo' => $this->texto($item['_camada'] ?? null),
                'unidade' => $this->texto($item['tx_unidade_geotecnica'] ?? null),
                'rocha' => $this->texto($item['tx_tipo_rocha'] ?? null),
                'relevo' => $this->texto($item['tx_tipo_relevo'] ?? null),
                'aptidao' => $this->texto($item['tx_aptidao_geotecnica_urbanizacao'] ?? null),
                'area' => $this->texto($item['nm_area_risco'] ?? $item['nm_tipo_feicao'] ?? null),
                'grau' => $this->grau($item['tx_grau_de_risco_geologico'] ?? null),
                'processo' => $this->texto($item['tx_tipo_processo_geologico'] ?? null),
                'vistoria_em' => $this->data($item['dt_vistoria'] ?? null),
                'atualizado_em' => $this->data($item['dt_atualizacao'] ?? null),
            ], fn ($v) => $v !== null && $v !== '');
        }

        return $linhas;
    }

    /** `r3` → `R3 — alto`; `AREA ENCERRADA` → `Área encerrada`. */
    private function grau(mixed $valor): ?string
    {
        $texto = $this->texto($valor);

        if ($texto === null) {
            return null;
        }

        $chave = mb_strtolower($texto);

        return self::GRAUS[$chave] ?? self::GRAUS_INATIVOS[$chave] ?? $texto;
    }

    /**
     * Quantas linhas são RESTRIÇÃO viva.
     *
     * A unidade geotécnica não entra (é caracterização); a área de risco só entra com grau da
     * escala R1..R4.
     *
     * @param  list<array<string, string>>  $registros
     */
    private function restricoesAtivas(array $registros): int
    {
        $total = 0;

        foreach ($registros as $linha) {
            $tipo = $linha['tipo'] ?? '';

            if ($tipo === self::CAMADA_SOLO_MOLE) {
                $total++;

                continue;
            }

            if ($tipo === self::CAMADA_RISCO && in_array($linha['grau'] ?? null, self::GRAUS, true)) {
                $total++;
            }
        }

        return $total;
    }

    /**
     * TODAS as unidades geotécnicas que o lote atravessa.
     *
     * 🔴 Lista, e não a primeira: medido em 2026-09-08, o lote 001.001.0002 cruza as unidades
     * **I e IV** — e a I é sedimento aluvial de planície, justamente a que pesa numa fundação.
     * Reportar só a primeira que aparecesse esconderia metade do terreno, e qual metade seria
     * escondida dependeria da ordem em que a origem devolveu as feições.
     *
     * @param  list<array<string, string>>  $registros
     * @return list<string>
     */
    private function unidades(array $registros): array
    {
        $unidades = [];

        foreach ($registros as $linha) {
            if (($linha['tipo'] ?? null) === self::CAMADA_CARTA && isset($linha['unidade'])) {
                $unidades[$linha['unidade']] = true;
            }
        }

        return array_keys($unidades);
    }

    private function texto(mixed $valor): ?string
    {
        if ($valor === null || is_array($valor)) {
            return null;
        }

        $limpo = trim((string) $valor);

        return $limpo === '' ? null : $limpo;
    }

    /** `2024-05-27Z` (a grafia do GeoServer) → `27/05/2024`. */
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
    private function resumo(array $registros, int $ativas, string $precisao): string
    {
        $unidades = $this->unidades($registros);
        $contexto = match (count($unidades)) {
            0 => '',
            1 => ' O lote está na unidade geotécnica '.$unidades[0].'.',
            // Lote que cruza mais de uma unidade: dizer as duas é o ponto, porque a pior delas é
            // que decide a fundação.
            default => ' O lote atravessa as unidades geotécnicas '.implode(' e ', $unidades).'.',
        };
        $ressalva = ' Consulta ao dado municipal; não substitui laudo nem parecer da área técnica.';

        if ($precisao === 'aproximada') {
            $ressalva = ' ⚠️ Verificação APROXIMADA: o lote é grande demais para o filtro exato, então '
                .'foi usada a área envoltória do lote.'.$ressalva;
        }

        if ($ativas === 0) {
            $inativas = count(array_filter(
                $registros,
                fn (array $l) => ($l['tipo'] ?? null) === self::CAMADA_RISCO,
            ));

            $frase = 'Não foram identificadas restrições geotécnicas ativas sobre o lote (solo mole '
                .'ou área de risco geológico).'.$contexto;

            if ($inativas > 0) {
                $frase .= ' ⚠️ Há '.$inativas.' área de risco mapeada com situação encerrada ou em '
                    .'monitoramento — importa ao histórico, mas não é risco ativo.';
            }

            return $frase.$ressalva;
        }

        $plural = $ativas === 1 ? 'restrição geotécnica ativa' : 'restrições geotécnicas ativas';

        return "O lote CONSTA com {$ativas} {$plural} (solo mole ou área de risco geológico)."
            .$contexto.$ressalva;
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
