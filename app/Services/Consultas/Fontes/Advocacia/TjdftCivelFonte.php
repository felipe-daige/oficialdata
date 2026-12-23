<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJDFT · "Certidão de Nada Consta" CÍVEL (`tipo_certidao` `CIVEL` na API do NUCER).
 *
 * O PDF real emitido em 2026-09-15 (selo `2026.CTD.DUAZ.BVT5.KGZW.NEZX.QQVJ`) traz o título
 * *"CERTIDÃO NEGATIVA DE DISTRIBUIÇÃO (AÇÕES CÍVEIS) — 1ª e 2ª Instâncias"*, e a positiva do mesmo
 * tipo (BRB, 313 páginas) traz *"CERTIDÃO POSITIVA DE DISTRIBUIÇÃO (AÇÕES CÍVEIS)"*.
 *
 * 🟢 **Resolve as DUAS primeiras prioridades do cliente num pedido só** — cível de 1º grau e cível
 * de 2º grau —, porque o documento do DF não separa instância. É o que a §3.1 da spec chama de
 * origem que emite COMBINADO: a unidade é o documento que a origem emite, não a taxonomia do
 * comprador.
 *
 * O que a carta de serviço do tribunal declara que esta certidão abrange: ações cíveis, execuções
 * fiscais, execuções e insolvências civis, falências, recuperações judiciais e extrajudiciais,
 * inventários, interdições, tutelas e curatelas.
 *
 * ⚠️ **Ela não dispensa a de falências.** A cível varre os órgãos julgadores em geral; a
 * `certidao_tjdft_falencia` responde pelo acervo PRÓPRIO da Vara de Falências, Recuperações
 * Judiciais, Insolvência Civil e Litígios Empresariais do DF, que inclui habilitação de crédito,
 * impugnação, restituição e embargos. São documentos diferentes, e o tribunal os emite separados.
 */
class TjdftCivelFonte extends TjdftDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjdft_civel';
    }

    protected function tipoCertidao(): string
    {
        return 'CIVEL';
    }

    /**
     * A cível é a única com ramo PF: a carta de serviço exige filiação só na criminal e na especial.
     * O nome vai à origem, que confere o primeiro nome na Receita. Venda pela lista de provadas
     * (`advocacia.fontes_pf_liberadas`, prova de 22/12/2026); é a cível do Kit da escritura no DF.
     */
    protected function atendePf(): bool
    {
        return true;
    }

    /**
     * `AÇÕES CÍVEIS` como o extrator o entrega (acento vira `?`), ancorado nas pontas para NÃO
     * casar com `ESPECIAL - AÇÕES CÍVEIS E CRIMINAIS`, que é outro documento da mesma origem.
     */
    protected function natureza(): string
    {
        return '/^A..ES\s+C.VEIS$/u';
    }

    protected function objeto(): string
    {
        return 'ações cíveis';
    }
}
