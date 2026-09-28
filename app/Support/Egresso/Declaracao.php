<?php

namespace App\Support\Egresso;

/**
 * O que a MEDIÇÃO diz sobre um ponto de egresso, lido das flags que já existem.
 */
final class Declaracao
{
    /**
     * @param  list<string>  $cadeia  saídas em ordem; a primeira disponível vence; vazia = direto
     * @param  'direto'|'recusa'  $semSaida  o que o provider faz quando nenhuma da cadeia está disponível
     * @param  ?string  $prontaExige  saída cuja flag `ativo` a FONTE exige para nascer (`pronta()`)
     * @param  bool  $exigeAtivo  false = usa a saída olhando só host/porta (esquisitice congelada do WAF)
     * @param  'laravel'|'compose'  $onde  compose = decidido pelo nó Node; sobreposição não alcança
     */
    public function __construct(
        public readonly string $grupo,
        public readonly array $cadeia = [],
        public readonly string $semSaida = 'direto',
        public readonly ?string $prontaExige = null,
        public readonly bool $exigeAtivo = true,
        public readonly string $onde = 'laravel',
    ) {}
}
