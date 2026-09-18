<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJBA · Certidão Cível dos JUIZADOS ESPECIAIS (`modeloCertidao` `1` em `api/pessoaJuridicaJuizado/`).
 *
 * 🟢 **É acervo PRÓPRIO, não recorte do 1º grau.** Medido em 2026-09-17 na COELBA, no mesmo polo
 * passivo: 15.423 processos na cível de 1º grau contra 5.310 aqui, e as unidades são outras
 * ("10ª VSJE DO CONSUMIDOR"). Para empresa que atende consumidor em massa — concessionária, banco,
 * telecom, varejo — este é o acervo onde o volume realmente está, e a cível comum não o mostra.
 *
 * 🔴 **A criminal do juizado NÃO existe como produto, e o motivo é grave.** O portal oferece
 * `modeloCertidao=2` neste mesmo endpoint, mas a origem **IGNORA o modelo**: medido no mesmo alvo e
 * no mesmo polo, cível e criminal devolveram os MESMOS 5.310 processos, todos cíveis
 * ("Cumprimento de sentença / Indenização por Dano Moral"), sempre em `viewCertidaoCivelList`, com
 * `viewCertidaoCriminalDTOList` nulo. Uma "certidão criminal" assim listaria ações de consumo como
 * se fossem criminais — o pior falso positivo que esta plataforma pode emitir. O controle prova que
 * não é limitação do portal inteiro: no 1º grau, `modeloCertidao=2` devolve corretamente a relação
 * criminal. **Não construir sem que a origem passe a honrar o modelo aqui.**
 *
 * ⚠️ Sem `tipoParticipacao` este endpoint devolve `400 NullPointerException` — a base sempre o
 * manda, e o provider lista o juizado em `COM_PARTICIPACAO`.
 */
class TjbaJuizadoCivelFonte extends TjbaDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjba_juizado_civel';
    }

    protected function modelo(): string
    {
        return '1';
    }

    protected function instancia(): string
    {
        return 'juizado';
    }

    protected function objeto(): string
    {
        return 'ações nos Juizados Especiais Cíveis';
    }

    /** Título do PDF oficial, lido no documento real em 2026-09-18. */
    protected function naturezaDocumento(bool $pf): string
    {
        return '/A..ES C.VEIS\s*.\s*JUIZADOS ESPECIAIS/u';
    }
}
