<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;

/**
 * Metrô e CPTM sobre um imóvel do município de São Paulo — área de influência e linhas projetadas.
 *
 * Responde as linhas **A39** (Metrô) e **A40** (CPTM) da planilha de due diligence: *"o Imóvel está
 * localizado fora da área de influência das obras de implantação da Linha [-] do Metrô, não havendo
 * previsão de desapropriação"*. Contrato medido em 2026-09-08, custo de provedor R$ 0.
 *
 * 🔴 **A planilha pede um PROTOCOLO, e esta consulta não o entrega.** O texto do anexo é *"conforme
 * consulta feita no portal do GOV.BR, protocolo nº [-]"*: quem responde A39 e A40 com fé é o
 * **Metrô** e a **CPTM**, por requerimento formal, com dias de espera. O que existe aqui é a
 * camada que a PREFEITURA publica — triagem instantânea e gratuita que diz se vale a pena abrir o
 * requerimento, e que **não substitui** a resposta das companhias. É a ressalva mais forte da
 * família, porque aqui nem certidão municipal existe para comparar.
 *
 * Quatro camadas, duas perguntas diferentes:
 *  - **`area_influencia_metro`** (4) e **`area_influencia_trem`** (12) — a faixa de influência /
 *    domínio das instalações. É o que o anexo nomeia;
 *  - **`linha_metro_projetada`** (20) e **`linha_trem_projetada`** (5) — o traçado FUTURO, que é
 *    onde a desapropriação ainda vai acontecer. Traz o nome da linha (`LINHA 6 - LARANJA`), que é
 *    exatamente o campo que a planilha manda preencher.
 *
 * 🔴 **Nenhuma delas por `bbox`.** A `area_influencia_metro` tem uma feição de **34 km × 21 km** e
 * as linhas são `ge_linha` — a caixa de qualquer uma cobre meia cidade, e o `bbox` acusaria todo
 * imóvel de São Paulo. Todas vão por `dwithin`, que é preciso. Ver
 * `docs/provedores/prefeitura-sp/geosampa.md` §4f.
 *
 * 🔴 **Dado, nunca certidão** e **fonte sem veredito** — as regras da família.
 */
class GeoSampaMetroCptmFonte implements Fonte, FonteSemComprovanteDaOrigem
{
    /** Rótulos das camadas de TRAÇADO — o que ainda vai ser construído. */
    private const CAMADAS_PROJETADAS = [
        'Linha de Metrô projetada',
        'Linha de trem projetada (CPTM)',
    ];

    public function chave(): string
    {
        return 'geosampa_metro_cptm';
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
        return 'geosampa/metro-cptm';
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
            'tipo' => 'Incidência',
            'linha' => 'Linha',
            'operadora' => 'Operadora',
            'observacao' => 'Observação da origem',
        ];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.geosampa_metro_cptm', 1.00);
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
        return 'A triagem de Metrô e CPTM cobre apenas o município de São Paulo e é feita pelo SQL do '
            .'imóvel (o Código de Contribuinte do IPTU, 11 dígitos). Informe o SQL para consultar '
            .'este imóvel.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $registros = $this->registros($raw);

            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'SUCESSO',
                'em_area_de_influencia' => $this->temInfluencia($registros),
                'sobre_linha_projetada' => $this->temProjetada($registros),
                'linhas' => $this->linhas($registros),
                'total_registros' => count($registros),
                'incidencias_omitidas' => (int) ($raw['incidencias_omitidas'] ?? 0),
                'registros' => $registros,
                'precisao' => $raw['precisao'] ?? 'exata',
                'mensagem' => $this->resumo($registros, (string) ($raw['precisao'] ?? 'exata')),
                'consultado_em' => now()->toIso8601String(),
            ]);
        }

        if ($status === 'nao_encontrado') {
            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'NAO_ENCONTRADO',
                'em_area_de_influencia' => false,
                'sobre_linha_projetada' => false,
                'linhas' => [],
                'total_registros' => 0,
                'registros' => [],
                // 🔴 A ressalva é obrigatória aqui: a planilha pede protocolo do Metrô e da CPTM, e
                // esta consulta é triagem municipal. Um "nada consta" sem ela viraria dispensa de
                // um requerimento que o parecer exige.
                'mensagem' => 'O lote não está em área de influência do Metrô ou da CPTM, nem sobre '
                    .'traçado de linha projetada, segundo a base cartográfica do Município de São '
                    .'Paulo. ⚠️ Esta é uma TRIAGEM: a consulta oficial de desapropriação é feita ao '
                    .'Metrô (portal GOV.BR) e à CPTM, por requerimento com protocolo — esta resposta '
                    .'não a substitui.',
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
                'linha' => $this->texto($item['nr_nome_linha'] ?? $item['nm_linha_metro_trem'] ?? null),
                'operadora' => $this->texto($item['nm_empresa_metro_trem'] ?? null),
                'observacao' => $this->texto(
                    $item['tx_aviso'] ?? $item['nm_estacao_linha'] ?? $item['tx_mensagem'] ?? null
                ),
            ], fn ($v) => $v !== null && $v !== '');
        }

        return $linhas;
    }

    /** @param  list<array<string, string>>  $registros */
    private function temInfluencia(array $registros): bool
    {
        foreach ($registros as $linha) {
            if (str_starts_with((string) ($linha['tipo'] ?? ''), 'Área de influência')) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<array<string, string>>  $registros */
    private function temProjetada(array $registros): bool
    {
        foreach ($registros as $linha) {
            if (in_array($linha['tipo'] ?? '', self::CAMADAS_PROJETADAS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Os nomes de linha envolvidos — é o campo que a planilha manda preencher ("Linha [-]").
     *
     * @param  list<array<string, string>>  $registros
     * @return list<string>
     */
    private function linhas(array $registros): array
    {
        $linhas = [];

        foreach ($registros as $registro) {
            if (isset($registro['linha'])) {
                $linhas[$registro['linha']] = true;
            }
        }

        return array_keys($linhas);
    }

    private function texto(mixed $valor): ?string
    {
        if ($valor === null || is_array($valor)) {
            return null;
        }

        $limpo = trim((string) $valor);

        return $limpo === '' ? null : $limpo;
    }

    /** @param  list<array<string, string>>  $registros */
    private function resumo(array $registros, string $precisao): string
    {
        $ressalva = ' ⚠️ Esta é uma TRIAGEM pela base cartográfica do Município: a consulta oficial de '
            .'desapropriação é feita ao Metrô (portal GOV.BR) e à CPTM, por requerimento com '
            .'protocolo — esta resposta não a substitui.';

        if ($precisao === 'aproximada') {
            $ressalva = ' ⚠️ Verificação APROXIMADA: o lote é grande demais para o filtro exato, então '
                .'foi usada a área envoltória do lote.'.$ressalva;
        }

        $partes = [];

        if ($this->temProjetada($registros)) {
            // 🔴 O traçado projetado vem primeiro por ser a notícia grave: é onde a desapropriação
            // ainda vai acontecer, ao contrário da faixa de influência, que já existe.
            $partes[] = 'é atravessado por TRAÇADO DE LINHA PROJETADA';
        }

        if ($this->temInfluencia($registros)) {
            $partes[] = 'está em área de influência / faixa de domínio';
        }

        $nomes = $this->linhas($registros);
        $comLinha = $nomes !== [] ? ' ('.implode(', ', $nomes).')' : '';

        // 🔴 O `tx_aviso` da origem É o produto quando existe: para a Linha 6 ele nomeia a
        // concessionária e dá telefone e e-mail — ou seja, a origem diz A QUEM recorrer, que é
        // justamente o que a planilha manda registrar. Descartá-lo deixaria o comprador com o
        // problema e sem a porta.
        $avisos = [];

        foreach ($registros as $registro) {
            $aviso = $registro['observacao'] ?? null;

            // Os rótulos genéricos da própria camada não são orientação — só o texto longo é.
            if ($aviso !== null && mb_strlen($aviso) > 60) {
                $avisos[$aviso] = true;
            }
        }

        $orientacao = $avisos !== [] ? ' Orientação da origem: '.implode(' ', array_keys($avisos)) : '';

        return 'O lote '.implode(' e ', $partes).$comLinha.'.'.$orientacao.$ressalva;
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
