<?php

namespace App\Services\Consultas\Cartorio;

use App\Models\CartorioServentia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Lado de leitura da tabela `cartorio_serventias`: de quem é o pedido registral que vai ser PAGO.
 *
 * Quem consulta aqui decide a serventia de um ato cujo emolumento é de terceiro e não volta, então
 * o serviço só responde com o que foi medido: UF sem linhas devolve coleção vazia e `medidoEm()`
 * nulo — "não medimos" nunca se confunde com "não existe serventia".
 *
 * `$servico` é o vocabulário fechado de `CoberturaOnr::SERVICOS` (`matricula` | `certidao`); nulo
 * traz os dois. As coberturas divergem (a da certidão contém a da matrícula), então o filtro por
 * serviço não é enfeite.
 */
class CatalogoServentias
{
    /**
     * Normalizador ÚNICO de município: a carga grava com ele e a consulta digitada à mão procura com
     * ele. É o mesmo `Str::slug` que `RegistroPedidosCartorio` usa em `municipio_slug` dos pedidos,
     * para as duas colunas não divergirem.
     */
    public static function slug(string $texto): string
    {
        return Str::slug($texto);
    }

    /**
     * Casa `municipio_slug` OU `cidade_base_slug`, e por isso "Niterói" traz as oito opções: as
     * duas colunas guardam o slug do MUNICÍPIO (o texto antes do primeiro ` - ` da `opcao_cidade`),
     * não o da opção composta.
     *
     * ⚠️ O docblock antigo dizia que `municipio_slug` carregava o sufixo da circunscrição e que o OU
     * servia para alcançar as duas formas. Nunca foi verdade: `MedirCartoriosOnrCommand` grava as
     * duas colunas com `slug($municipio)`, sempre idênticas, então hoje o OU é redundante — e é a
     * COLUNA, não a consulta, que faz Niterói funcionar. O OU fica de propósito: é a única junta
     * por onde as duas podem passar a divergir (uma carga que resolva a cidade-base de uma opção
     * composta não precisaria tocar aqui), e custa um `OR` num índice que já existe para as duas.
     *
     * @return Collection<int, CartorioServentia>
     */
    public function porCidade(string $uf, string $cidade, ?string $servico = null): Collection
    {
        $slug = static::slug($cidade);

        return $this->ordenado(
            $this->base($uf, $servico)->where(function (Builder $q) use ($slug) {
                $q->where('municipio_slug', $slug)->orWhere('cidade_base_slug', $slug);
            })
        )->get();
    }

    /** @return Collection<int, CartorioServentia> */
    public function porCns(string $cns, ?string $servico = null): Collection
    {
        $query = CartorioServentia::query()->where('cns', trim($cns));

        if ($servico !== null) {
            $query->where('servico', $servico);
        }

        return $this->ordenado($query)->get();
    }

    /**
     * Busca no `nome` pela forma normalizada (slug) dos dois lados, em PHP sobre as linhas da UF: o
     * conjunto é pequeno e assim não depende da extensão `unaccent` do PostgreSQL, que `ILIKE` sozinho
     * não substitui (ILIKE ignora caixa, não acento).
     *
     * @return Collection<int, CartorioServentia>
     */
    public function porTermo(string $uf, string $termo, ?string $servico = null): Collection
    {
        $procurado = static::slug($termo);

        if ($procurado === '') {
            return collect();
        }

        return $this->ordenado($this->base($uf, $servico))->get()
            ->filter(fn (CartorioServentia $s) => str_contains(static::slug($s->nome), $procurado))
            ->values();
    }

    /**
     * Data mais ANTIGA entre as linhas da UF (e do serviço): o conjunto é tão fresco quanto sua parte
     * mais velha — mesma regra de `CoberturaOnr::resumoCartorios()`. Nulo = UF não medida.
     */
    public function medidoEm(string $uf, ?string $servico = null): ?string
    {
        return $this->medidoEmDe($this->base($uf, $servico)->get());
    }

    /**
     * A regra de frescor num lugar só: o conjunto vale a data da sua linha mais ANTIGA. Nulo quando
     * não há linha (ou nenhuma datada).
     *
     * @param  iterable<CartorioServentia>  $linhas
     */
    public function medidoEmDe(iterable $linhas): ?string
    {
        $datas = collect($linhas)->map(fn (CartorioServentia $s) => $s->medido_em?->toDateString())->filter();

        return $datas->isEmpty() ? null : $datas->min();
    }

    /** @return Builder<CartorioServentia> */
    private function base(string $uf, ?string $servico): Builder
    {
        $query = CartorioServentia::query()->where('uf', strtoupper(trim($uf)));

        if ($servico !== null) {
            $query->where('servico', $servico);
        }

        return $query;
    }

    /**
     * @param  Builder<CartorioServentia>  $query
     * @return Builder<CartorioServentia>
     */
    private function ordenado(Builder $query): Builder
    {
        return $query->orderByRaw('ordinal ASC NULLS LAST')->orderBy('nome');
    }
}
