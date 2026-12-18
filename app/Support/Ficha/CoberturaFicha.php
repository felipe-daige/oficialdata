<?php

namespace App\Support\Ficha;

use App\Services\Consultas\Cartorio\EProtocolo;
use App\Services\Consultas\Cartorio\MonitorRegistral;
use App\Services\Ficha\Motor\MotorRelatorios;
use App\Support\Onr\TabelaPublicaOnr;

/**
 * Onde cada consulta avulsa da Ficha atende, para o mapa da página dela. Nada escrito à mão: cada
 * linha sai da mesma fonte que o pedido usa (preço por UF, cobertura da prévia, tabela pública do RI
 * Digital, lista de cidades de IPTU do motor e as listas de UF que o pedido usa).
 *
 * 🔴 `TabelaPublicaOnr` é AMOSTRA (um cartório por estado): ônus, propriedade e qualificada dizem
 * isso na nota. Monitor e e-Protocolo usam `MonitorRegistral::UFS` e `EProtocolo::UFS`, as mesmas do
 * formulário de pedido; `CoberturaFichaTest` compara essas listas com as do robô.
 */
final class CoberturaFicha
{
    /** UF => [coluna, linha] da grade 6x9 do mapa, 1 a 1. */
    public const GRADE = [
        'RR' => [2, 1], 'AP' => [4, 1],
        'AM' => [2, 2], 'PA' => [3, 2], 'MA' => [4, 2], 'CE' => [5, 2], 'RN' => [6, 2],
        'AC' => [1, 3], 'RO' => [2, 3], 'TO' => [3, 3], 'PI' => [4, 3], 'PE' => [5, 3], 'PB' => [6, 3],
        'MT' => [2, 4], 'GO' => [3, 4], 'BA' => [4, 4], 'SE' => [5, 4], 'AL' => [6, 4],
        'MS' => [2, 5], 'DF' => [3, 5], 'MG' => [4, 5], 'ES' => [5, 5],
        'SP' => [3, 6], 'RJ' => [4, 6],
        'PR' => [3, 7],
        'SC' => [3, 8],
        'RS' => [3, 9],
    ];

    private const AMOSTRA = 'Levantamento com um cartório por estado. A cotação confirma o cartório do seu imóvel.';

    /**
     * @return array{modo: 'mapa'|'cotacao', atende: list<string>, orcamento: list<string>, cidades: array<string, int>, resumo: string, nota: string}
     */
    public static function de(string $slug): array
    {
        return match ($slug) {
            'matricula' => self::mapa(self::precoPorUf($slug), [], 'Em todos os cartórios de registro de imóveis ligados ao sistema oficial.'),
            'inteiro-teor' => self::mapa(self::precoPorUf($slug), [], 'Nos outros estados, peça a matrícula para ler.'),
            'pesquisa-previa' => self::mapa(self::previa(), [], 'Um estado por pedido. Para vários, use a pesquisa no Brasil inteiro.'),
            'pesquisa-nacional' => self::mapa(self::previa(), [], 'Escolha os estados ou peça todos de uma vez.', ' num pedido'),
            'pesquisa-qualificada' => self::mapa(array_keys(TabelaPublicaOnr::valores('pesquisa_qualificada')), [],
                'Levantamento com um cartório por estado. Você escolhe os cartórios de cada estado.'),
            'certidao-onus' => self::mapa(array_keys(TabelaPublicaOnr::valores('certidao_onus')), TabelaPublicaOnr::orcadosDepois('certidao_onus'), self::AMOSTRA),
            'certidao-propriedade' => self::mapa(array_keys(TabelaPublicaOnr::valores('certidao_propriedade')),
                TabelaPublicaOnr::orcadosDepois('certidao_propriedade'), self::AMOSTRA),
            'protocolo-eletronico' => self::mapa(EProtocolo::UFS, [], self::lista(array_diff(array_keys(self::GRADE), EProtocolo::UFS)).' ainda não recebem por aqui.'),
            'monitor-registral' => self::mapa(MonitorRegistral::UFS, [], 'Em alguns estados, só em parte das cidades.'),
            'certidao-iptu' => self::iptu(),
            // "Já tenho a matrícula": o PDF que o cliente envia, de qualquer cartório.
            'leitura-matricula' => self::mapa(array_keys(self::GRADE), [], 'Lemos a matrícula de qualquer estado: o PDF vem de você, não do cartório.'),
            'outras-certidoes' => self::cotacao('Cada tipo depende do cartório. A cotação mostra se ele emite e o valor antes de você pagar.'),
            'quem-foi-dono' => self::cotacao('O cartório informa se atende e o valor antes de você aprovar.'),
            // Processos é a busca nacional: o mapa acende onde há tribunal na lista, e a lista vem logo abaixo.
            \App\Services\Api\DocumentosPessoaApi::NACIONAL => self::mapa(array_values(array_unique(array_column((array) (DocumentosFicha::tribunaisNacional()['linhas'] ?? []), 'uf'))) ?: DocumentosFicha::ufsPessoa($slug), [],
                'Busca em todo o Brasil, nos tribunais da lista abaixo.'),
            default => (DocumentosFicha::buscar($slug)['campos'] ?? null) === 'consulta-pessoa'
                ? self::mapa(DocumentosFicha::ufsPessoa($slug), [], \App\Services\Api\DocumentosPessoaApi::semEstado($slug) ? 'Consulta nacional.' : 'Você escolhe o estado no pedido. O preço aparece antes do Pix.')
                : throw new \InvalidArgumentException("Consulta sem cobertura: {$slug}"),
        };
    }

    /** @return list<string> */
    private static function precoPorUf(string $slug): array
    {
        return array_keys(PrecosVitrine::documento(DocumentosFicha::buscar($slug))['ufs']);
    }

    /** @return list<string> */
    private static function previa(): array
    {
        return array_keys(array_filter((array) config('rpa.onr.cobertura_por_uf', []), fn ($d) => (float) ($d['valor'] ?? 0) > 0));
    }

    /**
     * @param  list<string>  $atende
     * @param  list<string>  $orcamento
     */
    private static function mapa(array $atende, array $orcamento, string $nota, string $sufixo = ''): array
    {
        $atende = self::validas($atende);
        $orcamento = array_values(array_diff(self::validas($orcamento), $atende));
        $total = count($atende) + count($orcamento);

        return ['modo' => 'mapa', 'atende' => $atende, 'orcamento' => $orcamento, 'cidades' => [],
            'resumo' => (count($atende) === 27 ? 'Os 27 estados' : $total.' estados').$sufixo, 'nota' => $nota];
    }

    private static function iptu(): array
    {
        $cidades = [];
        foreach ((array) app(MotorRelatorios::class)->opcoes()['cidades_iptu'] as $c) {
            $uf = strtoupper(strtok((string) ($c['valor'] ?? ''), ':'));
            if (isset(self::GRADE[$uf])) {
                $cidades[$uf] = ($cidades[$uf] ?? 0) + 1;
            }
        }
        arsort($cidades);
        $lista = self::lista(array_keys($cidades));

        return ['modo' => 'mapa', 'atende' => [], 'orcamento' => [], 'cidades' => $cidades,
            'resumo' => array_sum($cidades).' cidades', 'nota' => 'Cidades de '.$lista.'. A lista aparece no pedido.'];
    }

    /** @param  list<string>  $ufs  "SP, MG, RJ e ES" */
    private static function lista(array $ufs): string
    {
        $ufs = array_values($ufs);

        return count($ufs) > 1 ? implode(', ', array_slice($ufs, 0, -1)).' e '.end($ufs) : implode('', $ufs);
    }

    private static function cotacao(string $nota): array
    {
        return ['modo' => 'cotacao', 'atende' => [], 'orcamento' => [], 'cidades' => [], 'resumo' => 'Conforme o cartório', 'nota' => $nota];
    }

    /**
     * @param  list<string>  $ufs
     * @return list<string>
     */
    private static function validas(array $ufs): array
    {
        $ufs = array_values(array_unique(array_filter(array_map('strtoupper', $ufs), fn ($u) => isset(self::GRADE[$u]))));
        sort($ufs);

        return $ufs;
    }
}
