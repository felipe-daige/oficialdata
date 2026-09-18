<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJBA · Certidão Criminal de 2º grau (`modeloCertidao` `2` em `api/pessoaJuridica/`).
 *
 * É a ÚNICA do 2º grau que a origem entrega para pessoa jurídica hoje.
 *
 * 🔴 **A cível de 2º grau NÃO existe como produto, e a falta é da origem.** `modeloCertidao=1`
 * nesse mesmo endpoint devolve `400` em ~45 s para qualquer alvo — medido em 2026-09-17 no alvo de
 * 15.423 processos e no de zero, com e sem os campos de DAJE, com stack do próprio tribunal
 * (`PessoaJuridicaSegundoGrauService` falhando no `onPreInsert` do Hibernate). É a prioridade #2 do
 * Brasil Salomão e está registrada como pendência de admin. Quando a origem consertar, a fonte
 * nova é uma subclasse de três linhas — o provider já trata o desfecho.
 *
 * ⚠️ **Sem escolha de polo.** O formulário de 2º grau não tem `tipoParticipacao`, e a resposta
 * volta com `tipoParticipacao` `0`. O que o documento cobre não foi medido em separado; o card não
 * promete recorte de polo aqui.
 */
class TjbaCriminalSegundoGrauFonte extends TjbaDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjba_criminal_2g';
    }

    protected function modelo(): string
    {
        return '2';
    }

    protected function instancia(): string
    {
        return 'segundo_grau';
    }

    protected function objeto(): string
    {
        return 'ações criminais em 2º grau';
    }

    /** Título do PDF oficial, lido no documento real em 2026-09-18. */
    protected function naturezaDocumento(bool $pf): string
    {
        return '/2. GRAU\s+A..ES CRIMINAIS/u';
    }
}
