<?php

namespace App\Support;

use App\Services\Consultas\Fontes\FonteInfoSimplesBase;

/**
 * Comarca do TJMG — fonte única do rol e da resolução município → comarca.
 *
 * Existe porque a certidão judicial de Minas é emitida POR COMARCA, e não pelo estado. Toda
 * consulta ao RUPE precisa dizer QUAL das 298, então a comarca é parâmetro da fonte — como a UF na
 * CND Estadual e o TRT na CEAT. Desenho: `docs/verticais/advocacia/certidao-tjmg-rupe.md`.
 *
 * ⚠️ **`resolver()` acerta só o município SEDE.** Uma comarca cobre vários municípios e o rol
 * oficial município → comarca do TJMG ainda não está na mão; o que existe é o nome das comarcas.
 * Município que não é sede devolve `null`, que significa **"não sei qual"** e não "não tem".
 * Quem chama trata isso pedindo a comarca ao usuário — nunca chutando a mais próxima, porque
 * certidão da comarca errada é documento inútil que o cliente pagou.
 */
class ComarcaTjmg
{
    /** Rol inteiro, slug => ['id' => int, 'nome' => string]. */
    public static function todas(): array
    {
        return (array) config('comarcas_tjmg.comarcas', []);
    }

    /** Uma comarca pelo slug canônico, ou `null`. */
    public static function porSlug(?string $slug): ?array
    {
        $slug = FonteInfoSimplesBase::normalizarCidade((string) $slug);

        if ($slug === '') {
            return null;
        }

        $comarca = static::todas()[$slug] ?? null;

        return $comarca ? $comarca + ['slug' => $slug] : null;
    }

    /** Uma comarca pelo `id` interno do TJMG (o `value` da option), ou `null`. */
    public static function porId(int|string|null $id): ?array
    {
        $id = (int) $id;

        if ($id <= 0) {
            return null;
        }

        foreach (static::todas() as $slug => $comarca) {
            if ((int) $comarca['id'] === $id) {
                return $comarca + ['slug' => $slug];
            }
        }

        return null;
    }

    /**
     * A comarca que julga um município.
     *
     * 🔴 **Deixou de ser chute em 2026-08-28.** Antes isto era `porSlug($municipio)`: casava o nome
     * do município contra o rol de COMARCAS, o que acerta as 298 sedes e devolve `null` nos outros
     * 556 municípios — e `null` tirava a fonte do ar justamente para quem não mora numa sede.
     * Agora consulta o mapa oficial `comarcas_tjmg.municipios`, colhido do Guia Judiciário do
     * próprio TJMG: 853 municípios, o total exato de Minas, sem colisão.
     *
     * O fallback pelo rol de comarcas fica por baixo de propósito — se um município novo aparecer
     * no cadastro antes de o mapa ser reconferido, uma SEDE continua resolvendo sozinha.
     *
     * Continua devolvendo `null` para o que não conhece, e `null` segue significando **"não sei
     * qual"**, nunca "não tem": quem chama pergunta ao usuário. Chutar a comarca vizinha entrega
     * documento inútil que o cliente pagou.
     */
    public static function resolver(?string $municipio): ?array
    {
        $slug = FonteInfoSimplesBase::normalizarCidade((string) $municipio);

        if ($slug === '') {
            return null;
        }

        $comarca = (string) (config("comarcas_tjmg.municipios.{$slug}", '') ?: '');

        return $comarca !== '' ? static::porSlug($comarca) : static::porSlug($slug);
    }

    /**
     * Regra de validação do campo `comarca` do formulário — mesma forma de `Uf::regra`.
     *
     * 🔴 Recusar na porta em vez de deixar passar: comarca desconhecida chegaria ao alvo, o
     * `comarcaId()` devolveria `null` e a fonte sairia como "indisponível" — o usuário veria a
     * consulta que ele acabou de configurar sumir sem motivo, no lugar de um erro no campo que ele
     * pode corrigir. O `<select>` da tela é populado com ESTA lista, então só um payload forjado
     * (ou o drawer do canvas digitando à mão) cai aqui.
     */
    public static function regra(): \Closure
    {
        return static function (string $atributo, mixed $valor, \Closure $falhar): void {
            if ($valor !== null && $valor !== '' && static::porSlug(is_string($valor) ? $valor : null) === null) {
                $falhar('Comarca do TJMG inexistente — escolha uma da lista.');
            }
        };
    }

    /** Opções para `<select>`, já ordenadas pelo nome como a origem escreve. */
    public static function opcoes(): array
    {
        $opcoes = [];

        foreach (static::todas() as $slug => $comarca) {
            $opcoes[] = ['slug' => $slug, 'id' => (int) $comarca['id'], 'nome' => (string) $comarca['nome']];
        }

        usort($opcoes, fn (array $a, array $b) => strcmp($a['slug'], $b['slug']));

        return $opcoes;
    }
}
