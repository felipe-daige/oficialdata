<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;

/**
 * Termo de Compromisso Ambiental (TCA) que incide sobre o imóvel, no município de São Paulo.
 *
 * Achada varrendo as 477 camadas do WFS em 2026-09-09 — a planilha do cliente **não pede**, e
 * deveria. Custo de provedor R$ 0.
 *
 * 🔴 **O TCA é obrigação que ACOMPANHA o imóvel.** Para suprimir vegetação, a SVMA exige um termo
 * em que o interessado se compromete a plantar, transplantar, preservar ou entregar mudas ao
 * viveiro — em contrapartida ao corte autorizado. Enquanto o compromisso não é cumprido e recebido
 * em definitivo, ele pesa sobre o bem: quem compra herda o que falta plantar.
 *
 * 🔴 **A etapa é o que decide se ainda há passivo**, e é por isso que as datas de recebimento
 * entram no resumo: publicado o **certificado de recebimento DEFINITIVO**, o compromisso está
 * cumprido; só o provisório (ou nenhum) significa obrigação viva. Tratar os dois como iguais
 * transformaria um TCA quitado em pendência inventada — e o contrário, pior, esconderia plantio
 * devido.
 *
 * 🔴 **A verificação é por ENVOLTÓRIA, e isso não é preguiça — é a única coisa que funciona.**
 * O índice espacial desta camada não responde a POLÍGONO contra polígono. Medido em 2026-09-09, no
 * mesmo lote (186.006.3274, que fica sob o centroide de uma TCA):
 *
 *   | consulta | resultado |
 *   |---|---|
 *   | `INTERSECTS` com ponto da própria feição | 0 |
 *   | `DWITHIN` com o POLÍGONO do lote, 0,5 m e 50 m | 0 |
 *   | `DWITHIN` com o CENTROIDE do lote, 0,5 m | **2** |
 *   | `BBOX` da envoltória do lote | **5** |
 *
 * Com `dwithin` a fonte dizia "não incide" sobre lote coberto por TCA — o falso negativo que esta
 * família existe para não cometer, e o motivo de ela ter ficado gateada até isto ser explicado.
 *
 * ⚠️ **A envoltória SOBRE-seleciona** (traz TCA que encosta na caixa sem tocar o lote) e nunca
 * perde. É o lado seguro num passivo que acompanha o imóvel — e por isso todo texto diz "pode
 * incidir" e manda confirmar na SVMA, nunca "incide".
 *
 * 🔴 **Dado, nunca certidão** e **fonte sem veredito** — regras da família
 * (`docs/provedores/prefeitura-sp/geosampa.md` §5). Ter TCA não é irregularidade de ninguém: é atributo do
 * imóvel, e frequentemente prova de que a supressão foi feita COM autorização.
 *
 * ⚠️ **Cobertura: município de São Paulo.** Fora dele não há SQL e a fonte fica INDISPONÍVEL —
 * nunca devolve zero.
 */
class GeoSampaTcaFonte implements Fonte, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'geosampa_tca';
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
        return 'geosampa/termo-compromisso-ambiental';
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
     * ⚠️ Coluna nova exige rótulo em `ResultadoDetalhePresenter::blocoConsultaPublica` — sem ele a
     * chave é descartada em silêncio.
     *
     * @return array<string, string>
     */
    public function colunasComprovante(): array
    {
        return [
            'tca' => 'TCA nº',
            'processo' => 'Processo',
            'interessado' => 'Interessado',
            'finalidade' => 'Finalidade',
            'local' => 'Local',
            'etapa' => 'Etapa',
            'total_corte' => 'Árvores cortadas',
            'plantio_interno' => 'Plantio interno',
            'plantio_externo' => 'Plantio externo',
            'recebimento_definitivo' => 'Recebimento definitivo',
        ];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.geosampa_tca', 1.00);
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
        return 'A consulta de Termo de Compromisso Ambiental cobre apenas o município de São Paulo '
            .'e é feita pelo SQL do imóvel (o Código de Contribuinte do IPTU, 11 dígitos). Informe '
            .'o SQL para consultar este imóvel.';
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
                'mensagem' => 'Não incide Termo de Compromisso Ambiental sobre o lote, segundo a '
                    .'base cartográfica do Município de São Paulo. A consulta é do dado municipal e '
                    .'não substitui certidão da Secretaria Municipal do Verde e do Meio Ambiente.',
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
     * Uma linha por TCA incidente. Tabela PLANA — ver o aviso do molde da família.
     *
     * @return list<array<string, string>>
     */
    private function registros(array $raw): array
    {
        $linhas = [];

        foreach ((array) ($raw['incidencias'] ?? []) as $t) {
            if (! is_array($t)) {
                continue;
            }

            $linhas[] = array_filter([
                'tca' => $this->texto($t['cd_tca'] ?? null),
                'processo' => $this->texto($t['cd_processo'] ?? null),
                'interessado' => $this->texto($t['nm_interessado'] ?? null),
                'finalidade' => $this->texto($t['tx_finalidade'] ?? null),
                'local' => $this->texto($t['tx_local'] ?? null),
                'etapa' => $this->texto($t['st_etapa_tca'] ?? null),
                'total_corte' => $this->numero($t['qt_total_corte'] ?? null),
                'plantio_interno' => $this->numero($t['qt_plantio_interno'] ?? null),
                'plantio_externo' => $this->numero($t['qt_plantio_externo'] ?? null),
                'recebimento_definitivo' => $this->data($t['dt_publicacao_certificado_recebimento_definitivo'] ?? null),
            ], fn ($v) => $v !== null && $v !== '');
        }

        return $linhas;
    }

    /**
     * 🔴 O resumo separa o TCA QUITADO do que ainda tem obrigação viva — é a única distinção que
     * muda a decisão de compra. Quem tem recebimento definitivo publicado cumpriu; o resto não.
     *
     * @param  list<array<string, string>>  $registros
     */
    private function resumo(array $registros): string
    {
        $total = count($registros);
        $quitados = 0;

        foreach ($registros as $r) {
            if (($r['recebimento_definitivo'] ?? '') !== '') {
                $quitados++;
            }
        }

        $abertos = $total - $quitados;
        // 🔴 "PODE incidir", sempre — e não é hedge: a verificação desta camada é SEMPRE por
        // envoltória, porque o índice espacial da origem não responde a polígono contra polígono
        // (medido; ver `GeoSampaProvider::CAMADAS`). A envoltória contém o lote, então erra só para
        // MAIS, e o texto tem de errar para o mesmo lado.
        $plural = $total === 1 ? 'Termo de Compromisso Ambiental pode incidir' : 'Termos de Compromisso Ambiental podem incidir';

        $texto = "{$total} {$plural} sobre o lote, segundo a base cartográfica do Município de São Paulo.";

        $texto .= ' ⚠️ Verificação por ÁREA ENVOLTÓRIA do lote: pode trazer TCA de terreno vizinho, '
            .'e a incidência sobre este imóvel precisa ser confirmada na SVMA.';

        if ($abertos > 0) {
            $texto .= " ⚠️ {$abertos} sem certificado de recebimento definitivo publicado: a "
                .'obrigação de plantio/preservação pode estar em aberto e acompanha o imóvel.';
        } else {
            $texto .= ' Todos com certificado de recebimento definitivo publicado — compromisso '
                .'cumprido perante a SVMA.';
        }

        return $texto.' A consulta é do dado municipal e não substitui certidão da Secretaria '
            .'Municipal do Verde e do Meio Ambiente.';
    }

    private function texto(mixed $valor): ?string
    {
        if ($valor === null || is_array($valor)) {
            return null;
        }

        $limpo = trim((string) $valor);

        return $limpo === '' ? null : $limpo;
    }

    /** Zero é dado legítimo aqui ("não cortou nenhuma"), então não vira `null`. */
    private function numero(mixed $valor): ?string
    {
        return is_numeric($valor) ? (string) (int) $valor : null;
    }

    /** `2024-08-13Z` (grafia do GeoServer) → `13/08/2024`. */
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
