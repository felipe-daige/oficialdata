<?php

namespace App\Services\Api;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\ComposicaoImovel;

/**
 * Consultas avulsas de pessoa para parceiro isento (Ficha do Imóvel, 11/12/2026): certidão trabalhista, cível do
 * TJ, Justiça Federal, protestos, débitos federais e processos, pela mesma rota dos documentos do ONR
 * (`/v1/documentos/{doc}`). Contrato em docs/plataforma/api/relatorios.md ("Consultas avulsas de pessoa").
 *
 * As chaves de cada consulta saem da composição do R1 (`ComposicaoEssencial`) para o tipo de pessoa e o estado,
 * só as que estão no ar e aceitam o tipo; no CPF, só a fonte que emite com nome e nascimento, que é o que a Ficha
 * pergunta. Preço = o do Gratuito de cada chave, somado (Felipe, 11/12/2026), sem cartório.
 */
class DocumentosPessoaApi
{
    /** Os slugs da rota, na ordem do catálogo da Ficha. */
    public const DOCS = ['certidao-trabalhista', 'certidao-civel-tj', 'certidao-justica-federal', 'protestos', 'debitos-federais', 'processos'];

    public function __construct(private ComposicaoEssencial $essencial, private CatalogoFontesAvulsas $catalogo) {}

    public static function ehPessoa(string $doc): bool
    {
        return in_array($doc, self::DOCS, true);
    }

    /**
     * O que o lote roda para esta pessoa neste estado. Vazio = não vende.
     *
     * @return list<string>
     */
    public function chaves(string $doc, string $tipoPessoa, string $uf): array
    {
        $uf = strtoupper($uf);
        $candidatas = match ($doc) {
            'certidao-trabalhista' => ['cndt'],
            'certidao-civel-tj' => (array) ($this->essencial->certidoesTj($uf, $tipoPessoa)['civel'] ?? []),
            'certidao-justica-federal' => ['certidao_trf'],
            // Cadeia de reserva do R1: a primeira no ar entra.
            'protestos' => array_slice($this->filtrar((array) config('relatorios.composicao.protestos', []), $tipoPessoa), 0, 1),
            'debitos-federais' => ['cnd_federal'],
            'processos' => [...$this->essencial->processosDaUf($uf, $tipoPessoa), ...$this->essencial->processosFederais($uf, $tipoPessoa)],
            default => [],
        };

        return $this->filtrar($candidatas, $tipoPessoa);
    }

    /**
     * Preço do Gratuito somado. O desconto do plano do parceiro (`desconto_sobre`) nunca desce do custo (`piso`).
     *
     * @param  list<string>  $chaves
     * @return array{taxa: float, execucao: float, nosso: float, emolumento: float, total: float, desconto_sobre: float, piso: float, por_chave: array<string, float>}
     */
    public function preco(array $chaves): array
    {
        $porChave = [];
        foreach ($chaves as $c) {
            $porChave[$c] = round($this->catalogo->precoGratuitoDe($c), 2);
        }
        $total = round(array_sum($porChave), 2);
        $piso = round(array_sum(array_map(fn (string $c) => $this->catalogo->custoDe($c), $chaves)), 2);

        return ['taxa' => $total, 'execucao' => 0.0, 'nosso' => $total, 'emolumento' => 0.0, 'total' => $total,
            'desconto_sobre' => $total, 'piso' => min($piso, $total), 'por_chave' => $porChave];
    }

    /**
     * Para `GET /v1/relatorios/opcoes`: o preço de cada consulta por estado e tipo; `null` onde não vende.
     *
     * @return array<string, array<string, array{PF: ?float, PJ: ?float}>>
     */
    public function mapa(): array
    {
        $saida = [];
        foreach (self::DOCS as $doc) {
            foreach (ComposicaoEssencial::UFS as $uf) {
                foreach (['PF', 'PJ'] as $tipo) {
                    $chaves = $this->chaves($doc, $tipo, $uf);
                    $saida[$doc][$uf][$tipo] = $chaves === [] ? null : $this->preco($chaves)['total'];
                }
            }
        }

        return $saida;
    }

    /**
     * No ar, aceita o tipo e, no CPF, emite com nome e nascimento.
     *
     * @param  list<string>  $chaves
     * @return list<string>
     */
    private function filtrar(array $chaves, string $tipoPessoa): array
    {
        $noAr = $this->catalogo->chavesDisponiveis();

        return array_values(array_filter(array_unique($chaves), fn (string $c) => in_array($c, $noAr, true)
            && $this->catalogo->aceitaTipo($c, $tipoPessoa)
            && ($tipoPessoa !== 'PF' || ComposicaoImovel::saiComNomeENascimento($c))));
    }
}
