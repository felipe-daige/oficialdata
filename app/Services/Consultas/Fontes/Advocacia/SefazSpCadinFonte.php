<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/**
 * CADIN ESTADUAL de São Paulo — o Cadastro Informativo dos Créditos não Quitados da Fazenda
 * paulista (Lei estadual 12.799/2008).
 *
 * Fecha o degrau que faltava entre as duas irmãs que já vendiam: `pref_sp_cadin` é o CADIN do
 * MUNICÍPIO de São Paulo e `sefaz_mg_cadin` é o de Minas. Constar no CADIN estadual barra o alvo
 * de contratar com a administração paulista e de receber incentivo fiscal do estado — é apontamento
 * de verdade, então o vocabulário Negativa/Positiva vale (ao contrário do licenciamento da CETESB,
 * onde constar é o estado normal).
 *
 * ⚠️ **Não é certidão.** Não há código de autenticidade nem validade; `FonteListaInfoSimples` já
 * devolve `documentoComVigencia() = false`. A certidão oponível de débito estadual paulista
 * continua sendo a e-CRDA da PGE (`pge_sp_cndt`), e a de não inscritos é a `cnd_estadual`.
 *
 * 🔴 **Nasce GATEADA e o shape abaixo é HIPÓTESE.** O slug está no catálogo do provedor, mas
 * `docs/provedores/infosimples/README.md` não tem contrato colado dele — e catálogo serve para
 * localizar slug, nunca para inferir params. As chaves declaradas aqui espelham a irmã de Minas,
 * que é o palpite mais barato; o smoke (`consulta:smoke-fonte sefaz_sp_cadin`) manda, e a fonte só
 * sai do gate depois que a resposta real confirmar.
 */
class SefazSpCadinFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'sefaz_sp_cadin';
    }

    public function slug(): string
    {
        return 'sefaz/sp/cadin';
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
        return (float) config('consultas.fontes.sefaz_sp_cadin', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['pendencias', 'registros', 'pta_relacionado'];
    }

    protected function chavesSinalRelacao(): array
    {
        return ['consta_pendencia', 'situacao', 'nome', 'nome_empresarial', 'data_emissao'];
    }
}
