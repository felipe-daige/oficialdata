<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * CADIN de Minas Gerais — Cadastro Informativo de Inadimplência estadual.
 *
 * Irmã da `pref_sp_cadin` (CADIN municipal paulistano): constar é apontamento, então o vocabulário
 * Negativa/Positiva vale de verdade aqui — ao contrário do licenciamento da CETESB, onde constar é
 * o estado normal. Não é certidão: não há código de autenticidade nem validade, e por isso
 * `FonteListaInfoSimples` já devolve `documentoComVigencia() = false`.
 *
 * Contrato colado do painel em 2026-08-23 (`docs/provedores/infosimples/README.md` §4.11): sem
 * credencial e sem captcha, `cpf` **ou** `cnpj`. `data[0]`: `consta_pendencia` (bool),
 * `nome_empresarial`, `data_emissao`, `mensagem`, `pta_relacionado[]` e `site_receipt`.
 *
 * 🔴 **`pta_relacionado` é lista de ESCALARES** (`"00.000000000.00"`), não de objetos — a base
 * converte cada item em `['descricao' => …]`. E `consta_pendencia` é o sinal que prova que a
 * origem respondeu o bloco: sem declará-lo em `chavesSinalRelacao()`, um alvo LIMPO (que vem sem
 * `pta_relacionado`) cairia em `relacaoAusente()` e viraria INDETERMINADO em vez de "nada consta".
 */
class SefazMgCadinFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'sefaz_mg_cadin';
    }

    public function slug(): string
    {
        return 'sefaz/mg/cadin';
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.sefaz_mg_cadin', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['pta_relacionado'];
    }

    /**
     * `consta_pendencia: false` é a RESPOSTA de quem está limpo — presença, não valor (a mesma
     * regra de `possui_inqueritos` no MP-SP). Sem isto o alvo regular viraria INDETERMINADO.
     */
    protected function chavesSinalRelacao(): array
    {
        return ['consta_pendencia', 'nome_empresarial', 'data_emissao'];
    }
}
