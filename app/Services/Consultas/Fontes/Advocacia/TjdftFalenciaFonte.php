<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJDFT · "Certidão de Nada Consta" de FALÊNCIAS E RECUPERAÇÕES (`tipo_certidao` `FALENCIA_CONCORDATA`).
 *
 * Título do PDF real de 2026-09-15: *"CERTIDÃO NEGATIVA DE DISTRIBUIÇÃO (AÇÕES DE FALÊNCIAS E
 * RECUPERAÇÕES JUDICIAIS) — 1ª e 2ª Instâncias"* (selo `2026.CTD.3IPA.FR7A.QI39.YAGP.8LQI`).
 *
 * 🔴 **Foi esta fonte que revelou o TERCEIRO veredito.** O pedido do BRB devolveu, em 89 ms,
 * *"CERTIDÃO POSITIVA DE DISTRIBUIÇÃO **COM EFEITOS NEGATIVOS**"* — um único processo, um
 * cumprimento de sentença na Vara de Falências. Se o leitor casasse só `POSITIVA`, o card acusaria
 * de falência um banco que não está em falência nenhuma.
 *
 * Responde pelo acervo da **Vara de Falências, Recuperações Judiciais, Insolvência Civil e Litígios
 * Empresariais do DF**, que a carta de serviço lista item a item: falência de empresários e
 * sociedades, recuperação judicial e extrajudicial, habilitação e impugnação de crédito,
 * restituição de coisa ou dinheiro na falência, extinção das obrigações do falido, dissolução e
 * liquidação de sociedade, embargos, prestação de contas e os incidentes desses feitos.
 *
 * É a certidão que o art. 69, II da Lei 14.133/2021 pede em licitação — o próprio PDF o diz.
 */
class TjdftFalenciaFonte extends TjdftDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjdft_falencia';
    }

    protected function tipoCertidao(): string
    {
        return 'FALENCIA_CONCORDATA';
    }

    /** `FAL?NCIAS` é exclusivo desta natureza — cível, criminal e especial não o contêm. */
    protected function natureza(): string
    {
        return '/FAL.NCIAS/u';
    }

    protected function objeto(): string
    {
        return 'ações de falência, recuperação judicial ou extrajudicial';
    }

    /** Mesma frase da cível na carta de serviço: "pessoa que figure no polo passivo". */
    protected function ressalvasDeLeitura(): array
    {
        return [
            '⚠️ A certidão cobre apenas processos em que o consultado figura no POLO PASSIVO '
                .'(como réu ou requerido) — ela não informa onde a parte é AUTORA.',
        ];
    }
}
