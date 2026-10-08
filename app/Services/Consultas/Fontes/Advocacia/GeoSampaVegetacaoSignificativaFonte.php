<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;

/**
 * O lote está mapeado como de VEGETAÇÃO SIGNIFICATIVA no município de São Paulo?
 *
 * Achada varrendo as 477 camadas do WFS em 2026-09-09. Custo de provedor R$ 0.
 *
 * 🔴 **É restrição de OBRA, e por isso interessa a quem compra para construir.** Lote com vegetação
 * significativa mapeada tem supressão condicionada a autorização da SVMA, com compensação (que
 * vira {@see GeoSampaTcaFonte}) — e projeto que contava com o terreno limpo muda de custo e de
 * prazo. É a irmã natural do TCA: uma diz que HÁ vegetação protegida, a outra o que já foi
 * pactuado sobre ela.
 *
 * 🔴 **Casa por atributo, e a coluna do lote se chama `cd_lote_fiscal`** — não `cd_lote`, como na
 * irmã SIGAC. Reusar o filtro da outra devolve erro do GeoServer, que chega como falha da fonte e
 * é indistinguível de "nada consta" para quem lê o card. Provado com controle positivo em
 * 2026-09-09 (setor 248, quadra 230, lote 0012 → 1 feição).
 *
 * ⚠️ **A camada tem 250 mil feições** e o mapeamento vem de levantamentos de épocas diferentes
 * (`tx_arquivo` diz de qual: "Vegetacao de 1988", "CADPSA", etc.). A data do levantamento entra na
 * linha porque um mapeamento de 1988 sobre um lote hoje edificado é informação de contexto, não
 * atestado do estado atual — e o parecer precisa poder dizer isso.
 *
 * 🔴 **Dado, nunca certidão** e **fonte sem veredito** — regras da família
 * (`docs/provedores/prefeitura-sp/geosampa.md` §5). Vegetação protegida não é irregularidade de ninguém: é
 * atributo do terreno.
 *
 * ⚠️ **Cobertura: município de São Paulo.** Fora dele não há SQL e a fonte fica INDISPONÍVEL.
 */
class GeoSampaVegetacaoSignificativaFonte implements Fonte, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'geosampa_vegetacao_significativa';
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
        return 'geosampa/vegetacao-significativa';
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
     * ⚠️ Coluna nova exige rótulo em `ResultadoDetalhePresenter::blocoConsultaPublica`.
     *
     * @return array<string, string>
     */
    public function colunasComprovante(): array
    {
        return [
            'categoria' => 'Categoria da vegetação',
            'area_m2' => 'Área (m²)',
            'levantamento' => 'Levantamento',
            'atualizado_em' => 'Atualizado em',
        ];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.geosampa_vegetacao_significativa', 1.00);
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
        return 'A consulta de vegetação significativa cobre apenas o município de São Paulo e é '
            .'feita pelo SQL do imóvel (o Código de Contribuinte do IPTU, 11 dígitos). Informe o '
            .'SQL para consultar este imóvel.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $registros = $this->registros($raw);

            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'SUCESSO',
                'incide' => true,
                'total_registros' => (int) ($raw['total_incidencias'] ?? count($registros)),
                'total_incidencias' => (int) ($raw['total_incidencias'] ?? count($registros)),
                'registros' => $registros,
                'precisao' => $raw['precisao'] ?? 'exata',
                'mensagem' => $this->resumo($registros),
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'NAO_ENCONTRADO',
                'incide' => false,
                'total_registros' => 0,
                'total_incidencias' => 0,
                'registros' => [],
                // 🔴 O "não substitui" é invariante da família (as 6 irmãs o carregam, e há teste):
                // sem ele o texto vira atestado, e este é justamente o caso em que o silêncio da
                // base engana mais — ausência no mapa não é ausência de vegetação no terreno.
                'mensagem' => 'O lote não consta no mapeamento municipal de vegetação significativa, '
                    .'segundo a base cartográfica do Município de São Paulo. ⚠️ O mapeamento é por '
                    .'levantamento, não por vistoria: ausência aqui não autoriza supressão nem '
                    .'dispensa a análise da SVMA. A consulta é do dado municipal e não substitui '
                    .'certidão da Prefeitura.',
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
            'area_terreno' => $raw['area_terreno'] ?? null,
            'area_construida' => $raw['area_construida'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Uma linha por mapeamento incidente. Tabela PLANA — ver o aviso do molde da família.
     *
     * @return list<array<string, string>>
     */
    private function registros(array $raw): array
    {
        $linhas = [];

        foreach ((array) ($raw['incidencias'] ?? []) as $v) {
            if (! is_array($v)) {
                continue;
            }

            $linhas[] = array_filter([
                'categoria' => $this->texto($v['nm_categoria_vegetacao'] ?? null),
                'area_m2' => $this->numero($v['qt_area_metro'] ?? null),
                // De QUAL levantamento veio — 1988 e CADPSA descrevem épocas diferentes.
                'levantamento' => $this->texto($v['tx_arquivo'] ?? null),
                'atualizado_em' => $this->data($v['dt_atualizacao'] ?? null),
            ], fn ($v2) => $v2 !== null && $v2 !== '');
        }

        return $linhas;
    }

    /**
     * @param  list<array<string, string>>  $registros
     */
    private function resumo(array $registros): string
    {
        $total = count($registros);
        $plural = $total === 1 ? 'registro de vegetação significativa incide' : 'registros de vegetação significativa incidem';

        return "{$total} {$plural} sobre o lote, segundo a base cartográfica do Município de São "
            .'Paulo. A supressão fica condicionada a autorização da SVMA, em regra com compensação '
            .'formalizada em Termo de Compromisso Ambiental. ⚠️ O dado vem de levantamento (a linha '
            .'diz de qual e de quando), não de vistoria atual. A consulta é do dado municipal e não '
            .'substitui certidão da Prefeitura.';
    }

    private function texto(mixed $valor): ?string
    {
        if ($valor === null || is_array($valor)) {
            return null;
        }

        $limpo = trim((string) $valor);

        return $limpo === '' ? null : $limpo;
    }

    /** Área com 2 casas; zero não vira `null` (é dado, não ausência). */
    private function numero(mixed $valor): ?string
    {
        return is_numeric($valor) ? number_format((float) $valor, 2, ',', '.') : null;
    }

    /** `2025-11-04Z` → `04/11/2025`. */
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

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [
            $this->chave() => array_filter($dados, fn ($v) => $v !== null),
            'consultas_realizadas' => [$this->chave()],
        ];
    }
}
