<?php

namespace App\Services\Investigacao\Cruzamento;

/**
 * Um dado atômico extraído do resultado de UMA fonte, para o cruzamento.
 *
 * `tipo` ∈ endereco|telefone|nome|nascimento|situacao.
 * `valor` é o texto de exibição. `dados` guarda partes estruturadas (cep, numero,
 * cidade) quando a fonte as tem — ajuda o Normalizador a casar sem reparsing.
 * `fonte` é a chave da fonte de origem (auditoria: nunca se perde de quem veio).
 */
final class AtomoFonte
{
    public function __construct(
        public readonly string $tipo,
        public readonly string $valor,
        public readonly string $fonte,
        public readonly array $dados = [],
    ) {}
}
