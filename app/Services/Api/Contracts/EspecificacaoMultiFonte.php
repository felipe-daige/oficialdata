<?php

namespace App\Services\Api\Contracts;

/**
 * API que executa VÁRIAS fontes numa chamada só — hoje, a busca processual nacional.
 *
 * 🔴 Fora de {@see EspecificacaoApi} de propósito (playbook §5.5): método novo na interface obriga
 * todas as specs e derruba o `/openapi.json` se alguma esquecer. Quem é multi-fonte declara isto,
 * devolve `chaveFonte() = null`, e as rotas genéricas de uma fonte a pulam — ela tem controllers
 * próprios. Spec: docs/plataforma/api/busca-processual-nacional.md.
 */
interface EspecificacaoMultiFonte
{
    /**
     * As fontes que esta API roda para o tipo de pessoa, na conta de quem chama.
     *
     * @return list<string>
     */
    public function fontesPara(string $tipoPessoa, int $userId): array;
}
