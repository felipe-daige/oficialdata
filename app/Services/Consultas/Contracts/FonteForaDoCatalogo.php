<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte que existe só DENTRO de um produto composto e nunca se vende sozinha (13/11/2026: a CEAT
 * Digital por TRT da busca processual nacional).
 *
 * Não tem linha no catálogo avulso, então a `AplicabilidadeMatriz` não pergunta ao catálogo se ela
 * está "disponível" (a resposta seria sempre não) — pergunta à própria fonte: `pronta()`,
 * `aceitaPessoa()` e `aplicavelPara()`. Quem decide se ela entra é o produto que a compõe.
 */
interface FonteForaDoCatalogo extends Fonte {}
