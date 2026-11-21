<?php

namespace App\Services\Api;

/**
 * TJMG — processos do 1º grau pelo **eproc** público.
 *
 * Pedida pelo integrador da LM Corretora em 09/11/2026, que escreveu "TJMG" sem qualificar o
 * sistema. Minas roda TRÊS portas e só esta entrega busca por documento:
 *
 * | porta | busca por CPF/CNPJ | situação |
 * |---|---|---|
 * | **eproc** (esta) | **sim, e por OAB** | 1.000 por documento, majoritariamente recente |
 * | PJe 1.x (`tjmg_pje_processos`) | **NÃO** — `aceitaBuscaPorDocumento()` é `false` | só por NÚMERO, acervo `5…` que não migrou |
 * | `www4` clássico | não — só comarca + número | fora do projeto |
 *
 * 🔴 **Por isso a escolha não era aberta.** O PJe 1.x do TJMG não pode virar API de documento: a
 * relação por CPF/CNPJ dele para em 30 processos, os mais ANTIGOS e sem aviso, e foi retirada do
 * projeto em 2026-09-14 por isso. Ele segue no produto para a busca por NÚMERO, que é a do
 * monitoramento, e não tem contrato de entrada compatível com `/v1/consultas/{slug}`.
 *
 * ⚠️ **O que esta API não alcança, e a doc pública diz:** processo que nasceu no PJe (`5…`) e ainda
 * não migrou para o eproc não aparece na busca por documento. Nenhuma porta de Minas entrega aquele
 * acervo por CPF/CNPJ — a limitação é da origem, não da nossa leitura.
 *
 * Contrato da fonte: {@see \App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte}.
 */
class EspecificacaoProcessosTjmgPrimeiroGrau extends EspecificacaoEprocProcessos
{
    public function chaveFonte(): ?string
    {
        return 'tjmg_eproc_primeiro_grau';
    }

    /**
     * ✅ **ABERTA a cliente em 2026-11-09**, com smoke pago autorizado no alvo próprio
     * (CNPJ 63112970000107): protocolo 1092, `202` no aceite e `200` no acompanhamento, veredito
     * `Negativa` — nenhum processo para o documento, que é resposta e não falha.
     *
     * A porta foi provada ponta a ponta: aceite, fila `api`, parser, bloco v1 e acompanhamento.
     */
    public function integravel(): bool
    {
        return true;
    }

    protected function tribunal(): string
    {
        return 'tjmg';
    }

    protected function uf(): string
    {
        return 'MG';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Minas Gerais';
    }

    protected function grau(): int
    {
        return 1;
    }

    protected function siteOrgao(): ?string
    {
        return 'https://www.tjmg.jus.br/';
    }

    protected function notasDoTribunal(): array
    {
        return array_merge($this->notasDoEproc(), [
            [
                'titulo' => 'Minas tem dois acervos, e este é o do eproc',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O TJMG migrou o 1º grau para o eproc, mas o acervo antigo do PJe — os processos cujo '
                        .'número começa por `5` — só aparece aqui depois de migrado, com o MESMO número. '
                        .'Enquanto não migra, ele não entra na relação por CPF/CNPJ.',
                    'Isso é limite da origem: nenhuma porta pública de Minas lista o acervo do PJe por '
                        .'documento. Se o seu caso é um processo específico daquele acervo, ele se endereça '
                        .'por NÚMERO, não por documento.',
                ],
            ],
            [
                'titulo' => 'Primeiro grau apenas',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Recurso em tramitação no 2º grau não entra nesta relação: é acervo separado, com portal '
                        .'próprio. Uma consulta só não responde "tudo o que existe no TJMG".',
                ],
            ],
        ]);
    }
}
