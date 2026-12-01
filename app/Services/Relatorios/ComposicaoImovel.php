<?php

namespace App\Services\Relatorios;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Cartorio\LeituraMatricula;
use Carbon\CarbonImmutable;

/**
 * Quais fontes o R2 roda (docs/produtos/relatorios/r2-compra-imovel.md §4.4 a §4.6). Nada de fonte
 * nova: vendedores pela composição do R1 Essencial, donos anteriores só processos e protesto,
 * prefeitura só São Paulo capital por SQL. Tudo cortado pelo que o catálogo diz estar no ar.
 */
class ComposicaoImovel
{
    /** @var list<string>|null */
    private ?array $disponiveis = null;

    /**
     * `compra` = R2 "Posso comprar?"; `anunciar` = "Pronto para anunciar", a versão leve: o dono leva
     * só processos e não há donos anteriores (Felipe, 01/12/2026).
     */
    public const MODOS = ['compra', 'anunciar'];

    public function __construct(private ComposicaoEssencial $essencial, private CatalogoFontesAvulsas $catalogo) {}

    /**
     * Fontes de uma pessoa do pedido conforme o modo. Fonte única para execução, orçamento e
     * cobertura prometida: se divergirem, a cobertura cobra bloco que não foi consultado.
     *
     * @return array<string, list<string>> UF => fontes
     */
    public function pessoa(string $modo, string $tipoPessoa, string $ufImovel, ?string $ufDomicilio = null): array
    {
        if ($modo !== 'anunciar') {
            return $this->vendedor($tipoPessoa, $ufImovel, $ufDomicilio);
        }

        return array_filter([strtoupper($ufImovel) => $this->donoAnterior($tipoPessoa, $ufImovel)]);
    }

    /**
     * Vendedor = R1 Essencial com a UF do imóvel como UF judicial, mais a UF do domicílio quando
     * diferente (até 2 UFs, sem custo extra). Processos SEMPRE (como o R4): a pergunta do comprador
     * é "tem ação que alcança o imóvel", e certidão negativa de um tribunal não responde pelo outro.
     *
     * @return array<string, list<string>> UF => fontes
     */
    public function vendedor(string $tipoPessoa, string $ufImovel, ?string $ufDomicilio = null): array
    {
        $ufs = $this->essencial->normalizarUfs(array_filter([$ufImovel, $ufDomicilio]));
        $mapa = $this->essencial->principal($tipoPessoa, $ufImovel, $ufs);
        $ufBase = strtoupper($ufImovel);
        $mapa[$ufBase] = array_values(array_unique(array_merge(
            $mapa[$ufBase] ?? [],
            $this->filtrar((array) config("relatorios.imovel.vendedor_extras.{$tipoPessoa}", []), $tipoPessoa),
        )));
        foreach ($ufs as $uf) {
            $mapa[$uf] = array_values(array_unique(array_merge(
                $mapa[$uf] ?? [],
                $this->essencial->processosDaUf($uf, $tipoPessoa),
                $this->essencial->processosFederais($uf, $tipoPessoa),
            )));
        }

        return array_filter($mapa);
    }

    /**
     * Dono anterior: só processos (TJ da UF do imóvel + TRF) e protesto resumido. O objetivo é
     * achar ação que já existia na data da transmissão.
     *
     * @return list<string>
     */
    public function donoAnterior(string $tipoPessoa, string $ufImovel): array
    {
        return $this->filtrar(array_merge(
            $this->essencial->processosDaUf($ufImovel, $tipoPessoa),
            $this->essencial->processosFederais($ufImovel, $tipoPessoa),
            ['protestos_resumo'],
        ), $tipoPessoa);
    }

    /**
     * Prefeitura: só São Paulo capital com SQL. Fonte fora do ar some sem quebrar.
     *
     * @return list<string>
     */
    public function prefeitura(string $ufImovel, ?string $municipio, ?string $sql): array
    {
        if (strtoupper($ufImovel) !== 'SP' || ! self::ehSaoPauloCapital($municipio) || strlen(preg_replace('/\D/', '', (string) $sql) ?? '') !== 11) {
            return [];
        }

        return $this->filtrar((array) config('relatorios.imovel.prefeitura_sp', []), 'PJ', aceitarQualquerTipo: true);
    }

    /**
     * Certidão de IPTU do imóvel quando o pedido escolheu cidade e inscrição (`opcoes.iptu`). Fonte
     * fora do ar some sem quebrar, como as da prefeitura de SP.
     *
     * @return list<string>
     */
    public function iptu(array $opcoes): array
    {
        if (empty($opcoes['iptu']['prefeitura']) || trim((string) ($opcoes['iptu']['inscricao'] ?? '')) === '') {
            return [];
        }

        return $this->filtrar(['cnd_imovel_municipal'], 'PJ', aceitarQualquerTipo: true);
    }

    public static function ehSaoPauloCapital(?string $municipio): bool
    {
        return \Illuminate\Support\Str::slug((string) $municipio) === 'sao-paulo';
    }

    /**
     * §4.5: transmissões dos últimos N anos, mais recentes primeiro, no máximo M pessoas com CPF/CNPJ
     * de DV válido. Quem saiu sem documento legível volta em `sem_documento` para o PDF listar como
     * "não verificado" — nunca se consulta por nome.
     *
     * @param  array<string,mixed>  $leitura
     * @param  list<string>  $excluir  documentos que já são vendedores do pedido
     * @return array{consultar: list<array{documento: string, nome: string, tipo_pessoa: string, data: string, ato: string}>, sem_documento: list<array{nome: string, data: ?string, ato: string}>}
     */
    public function donosAnteriores(array $leitura, array $excluir = [], ?CarbonImmutable $hoje = null): array
    {
        $hoje ??= CarbonImmutable::now();
        $limite = $hoje->subYears(max(1, (int) config('relatorios.imovel.donos_anteriores_anos', 5)));
        $max = max(0, (int) config('relatorios.imovel.donos_anteriores_max', 2));

        $cadeia = array_values(array_filter((array) ($leitura['cadeia'] ?? []), function ($t) use ($limite) {
            $data = LeituraMatricula::data($t['data'] ?? null);

            return $data !== null && $data->greaterThanOrEqualTo($limite);
        }));
        usort($cadeia, fn ($a, $b) => LeituraMatricula::data($b['data'])?->timestamp <=> LeituraMatricula::data($a['data'])?->timestamp);

        $consultar = [];
        $semDocumento = [];
        $vistos = array_fill_keys($excluir, true);

        foreach ($cadeia as $t) {
            foreach ((array) ($t['transmitentes'] ?? []) as $p) {
                $doc = preg_replace('/\D/', '', (string) ($p['documento'] ?? '')) ?? '';
                if ($doc !== '' && LeituraMatricula::documentoValido($doc)) {
                    if (isset($vistos[$doc]) || count($consultar) >= $max) {
                        continue;
                    }
                    $vistos[$doc] = true;
                    $consultar[] = ['documento' => $doc, 'nome' => (string) ($p['nome'] ?? ''), 'tipo_pessoa' => strlen($doc) === 11 ? 'PF' : 'PJ',
                        'data' => (string) $t['data'], 'ato' => (string) $t['ato']];
                } elseif (trim((string) ($p['nome'] ?? '')) !== '') {
                    $semDocumento[] = ['nome' => (string) $p['nome'], 'data' => $t['data'] ?? null, 'ato' => (string) $t['ato']];
                }
            }
        }

        return ['consultar' => $consultar, 'sem_documento' => $semDocumento];
    }

    /**
     * Pior caso, para o custo estimado do orçamento.
     *
     * @param  list<array{tipo_pessoa: string}>  $vendedores
     * @return list<string> uma entrada por fonte executada (repetida por pessoa)
     */
    public function todasDoPedido(array $vendedores, string $ufImovel, bool $comPrefeitura, string $modo = 'compra'): array
    {
        $todas = [];
        foreach ($vendedores as $v) {
            $todas = array_merge($todas, ...array_values($this->pessoa($modo, $v['tipo_pessoa'], $ufImovel, $v['uf'] ?? null) ?: [[]]));
        }
        $max = $modo === 'anunciar' ? 0 : (int) config('relatorios.imovel.donos_anteriores_max', 2);
        for ($i = 0; $i < $max; $i++) {
            $todas = array_merge($todas, $this->donoAnterior('PF', $ufImovel));
        }
        if ($comPrefeitura) {
            $todas = array_merge($todas, $this->filtrar((array) config('relatorios.imovel.prefeitura_sp', []), 'PJ', true));
        }

        return $todas;
    }

    /**
     * @param  list<string>  $chaves
     * @return list<string>
     */
    private function filtrar(array $chaves, string $tipoPessoa, bool $aceitarQualquerTipo = false): array
    {
        $this->disponiveis ??= $this->catalogo->chavesDisponiveis();

        return array_values(array_filter(array_unique($chaves), fn (string $c) => in_array($c, $this->disponiveis, true)
            && ($aceitarQualquerTipo || $this->catalogo->aceitaTipo($c, $tipoPessoa))));
    }
}
