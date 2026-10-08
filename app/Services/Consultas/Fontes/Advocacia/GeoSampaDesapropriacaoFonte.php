<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;

/**
 * Desapropriação sobre um imóvel do município de São Paulo — DUP/DIS e plantas expropriatórias.
 *
 * Responde a linha **A37** da planilha de due diligence: *"não consta a existência de decreto
 * declarando o Imóvel de utilidade pública ou de interesse social, tampouco registro de ação
 * ajuizada visando à sua desapropriação"*. Contrato medido em 2026-09-08, custo de provedor R$ 0.
 *
 * Três camadas, todas do acervo de plantas de desapropriação (PIDE):
 *  - **`planta_dup_dis_pd`** (8.739) — Declaração de Utilidade Pública / de Interesse Social. É o
 *    decreto que a planilha nomeia;
 *  - **`planta_expropriatoria_pd`** (24.485) — a planta expropriatória do terreno;
 *  - **`planta_expropriatoria_indireta_pd`** (1.471) — expropriatória indireta (apossamento sem
 *    decreto prévio, o caso em que a Prefeitura já ocupou e a discussão vira indenizatória).
 *
 * 🔴 **`dt_vigencia_dispositivo_legal` é a ENTRADA EM VIGOR, não a caducidade.** Medido em
 * 2026-09-08, e é a armadilha que fez a primeira versão desta fonte acusar todo lote de São Paulo:
 * em **3.605 de 3.786** registros a vigência cai no MESMO ANO do decreto, e em 116 de 144 ela é
 * idêntica à `dt_publicacao_decreto` (Decreto 1294/1951 → pub. 10/03/1951, vig. 10/03/1951). A
 * origem **não publica quando o decreto caduca**.
 *
 * 🔴 **A caducidade é INFERÊNCIA LEGAL nossa, a partir do ANO do decreto** — art. 10 do DL
 * 3.365/41: a declaração de utilidade pública caduca em **5 anos** se a desapropriação não for
 * efetivada. Um Decreto de 1917 sobre o lote não ameaça ninguém, e sem esta regra o acervo (que
 * guarda plantas desde 1917) acusaria de desapropriação praticamente todo imóvel da capital — foi
 * o que o smoke devolveu antes da correção: 3 de 3 lotes "com desapropriação ativa".
 *
 * O texto diz de onde vem a conclusão: a origem informa o decreto, a caducidade é lida da lei. Onde
 * a origem não traz ano utilizável, a linha fica **indefinida** e conta como potencial — em
 * desapropriação errar para menos tira do comprador a única pista que ele tinha.
 *
 * ⚠️ **`an_dispositivo_legal` é SUJO**: o campo traz `2` e `5705` entre os 8.065 preenchidos. Ano
 * fora de 1900..hoje+1 é descartado, e a linha cai em indefinida.
 *
 * ⚠️ `dc_status_planta_terreno` é `Interno` em 2.564 dos 3.000 — é o status do DESENHO no acervo,
 * não do decreto. Não usar como sinal de validade; a linha o carrega apenas como procedência.
 *
 * 🔴 **Dado, nunca certidão** e **fonte sem veredito** — as regras da família, em
 * `docs/provedores/prefeitura-sp/geosampa.md` §5. Aqui elas pesam mais que nas irmãs: a Certidão de
 * Desapropriação da Prefeitura é o documento que o cartório aceita, e esta consulta não a substitui.
 */
class GeoSampaDesapropriacaoFonte implements Fonte, FonteSemComprovanteDaOrigem
{
    private const SITUACAO_CADUCADO = 'Prazo de caducidade vencido';

    private const SITUACAO_VIGENTE = 'Dentro do prazo legal';

    private const SITUACAO_INDEFINIDA = 'Ano do decreto não informado';

    /**
     * Anos de validade da declaração de utilidade pública — art. 10 do DL 3.365/41.
     *
     * Conservador de propósito: a declaração de INTERESSE SOCIAL caduca em 2 anos (art. 3º da Lei
     * 4.132/62), e usar o prazo maior para as duas erra para MAIS, que é o lado seguro aqui.
     */
    private const ANOS_CADUCIDADE = 5;

    public function chave(): string
    {
        return 'geosampa_desapropriacao';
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
        return 'geosampa/desapropriacao';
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
            'tipo' => 'Instrumento',
            'planta' => 'Planta',
            'decreto' => 'Dispositivo legal',
            'publicado_em' => 'Publicação',
            'em_vigor_desde' => 'Em vigor desde',
            'situacao' => 'Situação',
            'acervo' => 'Acervo',
        ];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.geosampa_desapropriacao', 1.00);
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
        return 'A consulta de desapropriação cobre apenas o município de São Paulo e é feita pelo SQL '
            .'do imóvel (o Código de Contribuinte do IPTU, 11 dígitos). Informe o SQL para consultar '
            .'este imóvel.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'sucesso') {
            $registros = $this->registros($raw);
            $ativos = $this->ativos($registros);

            return $this->bloco($this->identificacao($raw) + [
                'status_consulta' => 'SUCESSO',
                'tem_desapropriacao' => $ativos > 0,
                'registros_ativos' => $ativos,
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
                'tem_desapropriacao' => false,
                'registros_ativos' => 0,
                'total_registros' => 0,
                'registros' => [],
                'mensagem' => 'Não consta decreto de utilidade pública ou interesse social, nem planta '
                    .'expropriatória, sobre o lote — segundo o acervo de plantas de desapropriação do '
                    .'Município de São Paulo. A consulta é do dado municipal e não substitui a Certidão '
                    .'de Desapropriação emitida pela Prefeitura.',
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
                'planta' => $this->planta($item),
                'decreto' => $this->decreto($item),
                'publicado_em' => $this->data($item['dt_publicacao_decreto'] ?? null),
                'em_vigor_desde' => $this->data($item['dt_vigencia_dispositivo_legal'] ?? null),
                'situacao' => $this->situacao($item['an_dispositivo_legal'] ?? null),
                'acervo' => $this->texto($item['dc_status_planta_terreno'] ?? null),
            ], fn ($v) => $v !== null && $v !== '');
        }

        return $linhas;
    }

    /**
     * `PD 33212`. `sg_tipo_planta` vem com espaços à direita na origem (`'PD        '`) — sem o
     * `trim` do {@see self::texto()} o rótulo sairia com o rastro no meio da frase.
     *
     * @param  array<string, mixed>  $item
     */
    private function planta(array $item): ?string
    {
        $tipo = $this->texto($item['sg_tipo_planta'] ?? null);
        $numero = $this->texto($item['nm_planta_desap'] ?? $item['nm_planta_terreno'] ?? null);

        if ($numero === null) {
            return $tipo;
        }

        return $tipo === null ? $numero : $tipo.' '.$numero;
    }

    /**
     * `Decreto 59598/2020`. Número e ano vêm em colunas separadas, e nenhum sozinho identifica —
     * o número se repete entre anos.
     *
     * @param  array<string, mixed>  $item
     */
    private function decreto(array $item): ?string
    {
        $numero = $this->texto($item['nr_dispositivo_legal'] ?? null);

        if ($numero === null) {
            return null;
        }

        $ano = $this->texto($item['an_dispositivo_legal'] ?? null);

        return 'Decreto '.$numero.($ano !== null ? '/'.$ano : '');
    }

    /**
     * Situação do dispositivo, pelo ANO dele contra o prazo legal de caducidade.
     *
     * 🔴 Não lê `dt_vigencia_dispositivo_legal`: aquele campo é a entrada em vigor, não a
     * caducidade (ver docblock da classe). Ano ausente ou implausível ⇒ indefinida, que conta como
     * potencial.
     */
    private function situacao(mixed $ano): string
    {
        $limpo = $this->ano($ano);

        if ($limpo === null) {
            return self::SITUACAO_INDEFINIDA;
        }

        return $limpo <= ((int) now()->format('Y')) - self::ANOS_CADUCIDADE
            ? self::SITUACAO_CADUCADO
            : self::SITUACAO_VIGENTE;
    }

    /** Ano plausível de dispositivo legal, ou `null` — o campo da origem traz `2` e `5705`. */
    private function ano(mixed $valor): ?int
    {
        $bruto = $this->texto($valor);

        if ($bruto === null || preg_match('/^\d{4}$/', $bruto) !== 1) {
            return null;
        }

        $ano = (int) $bruto;

        return $ano >= 1900 && $ano <= ((int) now()->format('Y')) + 1 ? $ano : null;
    }

    /**
     * Quantas linhas ainda ameaçam o imóvel: as vigentes e as de vigência não informada.
     *
     * @param  list<array<string, string>>  $registros
     */
    private function ativos(array $registros): int
    {
        return count(array_filter(
            $registros,
            fn (array $l) => ($l['situacao'] ?? null) !== self::SITUACAO_CADUCADO,
        ));
    }

    private function texto(mixed $valor): ?string
    {
        if ($valor === null || is_array($valor)) {
            return null;
        }

        $limpo = trim((string) $valor);

        return $limpo === '' ? null : $limpo;
    }

    /** `2020-05-08Z` (a grafia do GeoServer) → `08/05/2020`. */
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
        $caducados = count($registros) - $ativos;
        $ressalva = ' Consulta ao acervo municipal de plantas de desapropriação; não substitui a '
            .'Certidão de Desapropriação emitida pela Prefeitura.';

        if ($precisao === 'aproximada') {
            $ressalva = ' ⚠️ Verificação APROXIMADA: o lote é grande demais para o filtro exato, então '
                .'foi usada a área envoltória do lote.'.$ressalva;
        }

        if ($ativos === 0) {
            $frase = 'Não consta decreto de desapropriação dentro do prazo legal sobre o lote.';

            if ($caducados > 0) {
                // 🔴 O histórico É o produto neste ramo: o acervo guarda plantas desde 1917, e a
                // maioria esmagadora dos lotes da capital tem alguma. Dizer o número e o ano deixa
                // o comprador conferir se algum foi renovado — decreto caduco pode voltar.
                $frase .= ' ⚠️ Há '.$caducados.' registro(s) cujo decreto já passou dos '
                    .self::ANOS_CADUCIDADE.' anos de caducidade (art. 10 do DL 3.365/41): fica no '
                    .'histórico e não ameaça o imóvel hoje, salvo se renovado.';
            }

            return $frase.$ressalva;
        }

        $indefinidos = count(array_filter(
            $registros,
            fn (array $l) => ($l['situacao'] ?? null) === self::SITUACAO_INDEFINIDA,
        ));
        $noPrazo = $ativos - $indefinidos;

        // 🔴 As duas contagens são coisas diferentes e o texto tem de separá-las: "dentro do prazo"
        // é conclusão; "sem ano utilizável" é a admissão de que a regra não pôde ser aplicada.
        // Somá-las numa frase só chamaria de vigente um decreto cuja idade ninguém sabe.
        $partes = [];

        if ($noPrazo > 0) {
            $partes[] = $noPrazo.' '.($noPrazo === 1 ? 'registro' : 'registros')
                .' dentro do prazo legal de '.self::ANOS_CADUCIDADE.' anos (art. 10 do DL 3.365/41)';
        }

        if ($indefinidos > 0) {
            $partes[] = $indefinidos.' '.($indefinidos === 1 ? 'registro' : 'registros')
                .' sem ano de decreto utilizável na origem, em que não foi possível aplicar a regra '
                .'de caducidade — confira o dispositivo citado';
        }

        $caducadosNota = $caducados > 0
            ? ' Outros '.$caducados.' já passaram do prazo de caducidade.'
            : '';

        return 'O lote CONSTA no acervo de desapropriação do Município: '.implode(', e ', $partes)
            .'.'.$caducadosNota.$ressalva;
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
