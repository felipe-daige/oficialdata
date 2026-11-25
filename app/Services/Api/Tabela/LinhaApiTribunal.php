<?php

namespace App\Services\Api\Tabela;

use InvalidArgumentException;

/**
 * Uma linha de `config/api_tribunais.php`: um tribunal e um grau que viram UMA API.
 *
 * Existe porque a API por tribunal passou a ser cadastro, não classe (Felipe, 21/11/2026): com ~100
 * acervos, cem classes quase iguais escondiam a cobertura. A linha diz o que é do tribunal; a
 * família ({@see EspecificacaoPorLinha}) diz o contrato.
 *
 * `aberta` é explícito de propósito: só vira `true` depois da prova com processo e sem processo.
 * `sessao` preenchida não abre, porque fonte que depende de login humano vende indisponibilidade. A
 * exceção é `sessao_liberada`, decisão expressa do Felipe por linha: só vale para fonte que recusa na
 * porta, sem cobrar, quando a sessão está caída (`FonteVendaBloqueada`).
 */
final class LinhaApiTribunal
{
    /**
     * @param  list<array{titulo: string, nivel: string, paragrafos: list<string>}>  $notas
     * @param  list<array{caminho: string, tipo: string, descricao: string}>  $campos
     */
    public function __construct(
        public readonly string $familia,
        public readonly string $tribunal,
        public readonly int $grau,
        public readonly string $uf,
        public readonly string $estado,
        public readonly ?string $site = null,
        public readonly ?string $chaveFonte = null,
        public readonly ?string $slug = null,
        public readonly bool $aberta = false,
        public readonly ?string $sessao = null,
        public readonly array $notas = [],
        public readonly array $campos = [],
        // Parâmetros que a origem usa e que nenhum mapa de requisito declara: o município que o
        // TJBA imprime como endereço, a UF que escolhe a comarca do TJRJ. Só a família `certidao` lê.
        public readonly array $parametros = [],
        public readonly bool $sessaoLiberada = false,
    ) {}

    /** @param  array<string, mixed>  $linha */
    public static function deArray(array $linha): self
    {
        foreach (['familia', 'tribunal', 'grau', 'uf', 'estado'] as $campo) {
            if (! isset($linha[$campo]) || $linha[$campo] === '') {
                throw new InvalidArgumentException("Linha de config/api_tribunais.php sem `{$campo}`.");
            }
        }

        $grau = (int) $linha['grau'];
        if (! in_array($grau, [1, 2], true)) {
            throw new InvalidArgumentException("Grau {$linha['grau']} inválido em config/api_tribunais.php (só 1 ou 2).");
        }

        return new self(
            familia: (string) $linha['familia'],
            tribunal: strtolower((string) $linha['tribunal']),
            grau: $grau,
            uf: strtoupper((string) $linha['uf']),
            estado: (string) $linha['estado'],
            site: isset($linha['site']) ? (string) $linha['site'] : null,
            chaveFonte: isset($linha['chave_fonte']) ? (string) $linha['chave_fonte'] : null,
            slug: isset($linha['slug']) ? (string) $linha['slug'] : null,
            aberta: (bool) ($linha['aberta'] ?? false),
            sessao: isset($linha['sessao']) ? (string) $linha['sessao'] : null,
            notas: array_values((array) ($linha['notas'] ?? [])),
            campos: array_values((array) ($linha['campos'] ?? [])),
            parametros: array_values((array) ($linha['parametros'] ?? [])),
            sessaoLiberada: ($linha['sessao_liberada'] ?? false) === true,
        );
    }
}
