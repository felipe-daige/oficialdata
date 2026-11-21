<?php

namespace App\Support\Consultas;

/**
 * Uma pergunta de negócio que agrupa várias fontes do catálogo ("o que há contra este alvo
 * nos tribunais da Bahia?"). Derivada de `config('advocacia.grupos')` e
 * `config('advocacia.perguntas_compostas')`; nunca é fonte de preço ou de cota.
 */
final readonly class Pergunta
{
    /**
     * @param  list<string>  $fontes  conjunto canônico de pertencimento, sem filtro: quais perguntas
     *                                existem para o usuário é de `CatalogoPerguntas::todas()`; quais
     *                                fontes rodam para um alvo é do `ResumoPergunta`
     * @param  list<string>  $padrao  subconjunto de `$fontes` que já vem marcado
     * @param  string  $cobertura  `nacional|por_uf|sem_entrega|fora_do_catalogo`; as duas últimas declaram que não entrega
     * @param  ?string  $resposta  texto devolvido quando a pergunta não entrega
     * @param  ?string  $tipoPessoa  `PF|PJ` quando só serve a um tipo de alvo; null serve aos dois
     */
    public function __construct(
        public string $chave,
        public string $rotulo,
        public string $texto,
        public array $fontes,
        public array $padrao,
        public ?string $uf,
        public string $cobertura = 'nacional',
        public ?string $resposta = null,
        public ?string $tipoPessoa = null,
    ) {}

    /** Pergunta que existe para dizer "isto não entregamos": sobrevive sem fonte visível. */
    public function declaraNaoEntregar(): bool
    {
        return in_array($this->cobertura, ['sem_entrega', 'fora_do_catalogo'], true);
    }
}
