<?php

namespace App\Support;

/**
 * Unidades federativas — fonte única para validação e normalização.
 *
 * Existe porque `size:2` não valida UF: aceita "XX", "ZZ" e qualquer par de letras. Numa fonte que
 * cobra por chamada, um estado inexistente vira `606`/`607` **faturado**, e o cliente pagou por um
 * erro de digitação que a validação deixou passar.
 */
final class Uf
{
    /** @var list<string> */
    public const TODAS = [
        'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG',
        'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO',
    ];

    /**
     * Nome por extenso, para quando a UF vira TEXTO — dropdown de origem, painel de cobertura,
     * busca por "São Paulo" em vez de "SP".
     *
     * @var array<string, string>
     */
    public const NOMES = [
        'AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas',
        'BA' => 'Bahia', 'CE' => 'Ceará', 'DF' => 'Distrito Federal', 'ES' => 'Espírito Santo',
        'GO' => 'Goiás', 'MA' => 'Maranhão', 'MT' => 'Mato Grosso', 'MS' => 'Mato Grosso do Sul',
        'MG' => 'Minas Gerais', 'PA' => 'Pará', 'PB' => 'Paraíba', 'PR' => 'Paraná',
        'PE' => 'Pernambuco', 'PI' => 'Piauí', 'RJ' => 'Rio de Janeiro',
        'RN' => 'Rio Grande do Norte', 'RS' => 'Rio Grande do Sul', 'RO' => 'Rondônia',
        'RR' => 'Roraima', 'SC' => 'Santa Catarina', 'SP' => 'São Paulo',
        'SE' => 'Sergipe', 'TO' => 'Tocantins',
    ];

    public static function valida(?string $uf): bool
    {
        return in_array(self::normalizar($uf), self::TODAS, true);
    }

    /** UF desconhecida devolve a própria sigla: nome faltando não pode virar rótulo vazio na tela. */
    public static function nome(?string $uf): string
    {
        $sigla = self::normalizar($uf);

        return self::NOMES[$sigla] ?? $sigla;
    }

    /** Sempre em caixa alta e sem espaço — a origem distingue "sp" de "SP" em parte das fontes. */
    public static function normalizar(?string $uf): string
    {
        return strtoupper(trim((string) $uf));
    }

    /**
     * Regra de validação pronta. Use com `nullable` quando o campo for opcional.
     *
     * 🔴 **Case-insensitive de propósito.** O `in:` do Laravel compara byte a byte, e a caixa da UF
     * nunca foi contrato desta aplicação: o perfil PF durável guardou `"sp"` enquanto a regra era
     * `size:2`, a tela devolve o que guardou, e o código logo após a validação chama
     * `normalizar()` — prova de que minúscula sempre foi aceita fim a fim. Com `in:` cru, a
     * validação mais rigorosa passaria a 422 o lote inteiro por um valor que o próprio fluxo sabe
     * arrumar. Quem valida aqui recusa UF **inexistente**, não UF em caixa baixa.
     */
    public static function regra(?string $rotulo = null): \Closure
    {
        // Mensagem por rótulo em vez de `messages()['campo.in']`: com regra de closure não há chave
        // `.in` para o array de mensagens do controller sobrescrever.
        $mensagem = $rotulo !== null
            ? $rotulo.' inexistente.'
            : 'O campo :attribute não é uma UF válida.';

        return static function (string $atributo, mixed $valor, \Closure $falhar) use ($mensagem): void {
            if ($valor !== null && $valor !== '' && ! self::valida(is_string($valor) ? $valor : null)) {
                $falhar($mensagem);
            }
        };
    }
}
