<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJDFT · "Certidão ESPECIAL" — cível + criminal num documento só (`tipo_certidao` `ESPECIAL`).
 *
 * Título do PDF real emitido em 2026-09-15 (selo `2026.CTD.AWQD.W378.JQHD.PNUJ.21V1`):
 * *"CERTIDÃO NEGATIVA DE DISTRIBUIÇÃO (ESPECIAL - AÇÕES CÍVEIS E CRIMINAIS) — 1ª e 2ª Instâncias"*.
 *
 * É o caso que a §3.1 da spec chama de origem que emite COMBINADO: **uma** chamada, **um** PDF e
 * **uma** cobrança resolvem dois dos quatro documentos que o cliente pede. A unidade é o documento
 * que a ORIGEM emite, nunca a nossa taxonomia.
 *
 * ⚠️ **Ela CONTÉM a cível — comprar as duas é pagar duas vezes pelo mesmo acervo.** Está escrito no
 * card, com peso 4, porque é decisão de compra e não de resultado: quem quer o veredito separado
 * (saber se o que consta é cível ou criminal) compra `certidao_tjdft_civel` + `certidao_tjdft_criminal`;
 * quem quer um documento só, mais barato, compra esta. O que o produto NÃO faz é escolher pelo
 * cliente — as três continuam selecionáveis, e a nota explica a sobreposição.
 *
 * 🔴 **A metade criminal traz a regra da criminal inteira:** o tribunal só acusa **sentença
 * condenatória transitada em julgado**. Alvo com inquérito ou ação penal em curso sai NEGATIVO
 * nesta certidão também — ver `TjdftCriminalFonte`, e o chip de peso 4 no card.
 *
 * 🔴 **O veredito é COMBINADO e a origem não diz de que lado veio.** Uma `POSITIVA` aqui significa
 * "consta algo, cível ou criminal": quem precisa separar lê o documento anexo, onde cada processo
 * vem com classe, número CNJ e vara — ou compra as duas fontes específicas.
 */
class TjdftEspecialFonte extends TjdftDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjdft_especial';
    }

    protected function tipoCertidao(): string
    {
        return 'ESPECIAL';
    }

    /** `ESPECIAL - A??ES C?VEIS E CRIMINAIS`. A palavra não aparece nas outras três naturezas. */
    protected function natureza(): string
    {
        return '/^ESPECIAL\b/u';
    }

    protected function objeto(): string
    {
        return 'ações cíveis e criminais';
    }

    /**
     * Duas, porque o documento tem duas metades e cada uma tem o seu recorte: a cível restringe-se
     * ao polo passivo (a criminal não), e a criminal só acusa condenação transitada em julgado.
     */
    protected function ressalvasDeLeitura(): array
    {
        return [
            '⚠️ Na parte CÍVEL, a certidão cobre apenas processos em que o consultado figura no '
                .'POLO PASSIVO (como réu ou requerido) — ela não informa onde a parte é AUTORA. A '
                .'parte criminal não tem esse recorte.',
            '🔴 "Negativa" aqui NÃO quer dizer "não tem processo criminal": o TJDFT só acusa '
                .'quando há SENTENÇA CONDENATÓRIA TRANSITADA EM JULGADO. Inquérito, termo '
                .'circunstanciado ou ação penal EM CURSO não aparecem nesta certidão — para '
                .'processo em andamento, o instrumento é a pesquisa processual.',
        ];
    }
}
