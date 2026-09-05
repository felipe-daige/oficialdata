<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteGovBrInfoSimples;

/** Certidão Negativa de Débitos Tributários da PGE-SP, autenticada pelo GOV.BR. */
class PgeSpCndtFonte extends FonteGovBrInfoSimples
{
    public function chave(): string
    {
        return 'pge_sp_cndt';
    }

    public function slug(): string
    {
        return 'pge/sp/cndt';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.pge_sp_cndt', 1.00);
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-26 (sem chamada externa):
     * - alvo: `cnpj` ou `cpf`;
     * - autenticação: login_cpf+login_senha ou A1 (pkcs12_cert+pkcs12_pass);
     * - 200: código, veredito, emissão, validade, mensagem e comprovante em data[0];
     * - 611: origem incompleta; 612: certidão não localizada; ambos billable no exemplo.
     *
     * A base atual implementa apenas login/senha. Certificado A1 por usuário fica pendente e a
     * fonte permanece gated. O preço "0.24" é exemplo histórico do painel, não custo vigente;
     * a cobrança interna continua no stub configurável de R$ 1,00 até smoke autorizado.
     */
    /**
     * Falha de EMISSÃO ≠ certidão positiva.
     *
     * Provado no smoke de 2026-07-28 (CNPJ 02558157000162): `200` com
     * `conseguiu_emitir_certidao_negativa: false` e mensagem "As informações do contribuinte que
     * constam da base de dados não permitem a emissão da certidão de regularidade fiscal na Dívida
     * Ativa (Portaria SubG/CTF n. 20/2021)". A origem NÃO afirmou que existe débito — afirmou que
     * não conseguiu concluir a emissão. O `statusCertidao()` da base lia a flag `false` como
     * "Positiva", ou seja, acusava irregularidade sem que a fonte tivesse dito isso.
     *
     * Mesma regra do `cnd_federal` code 611: quando a origem não consegue emitir, o resultado é
     * INDETERMINADO. "Positiva" exige afirmação explícita de débito.
     */
    private const MENSAGENS_NAO_EMITIDA = [
        'não permitem a emissão',
        'nao permitem a emissao',
        'não foi possível emitir',
        'nao foi possivel emitir',
    ];

    private function vereditoDe(array $data): ?string
    {
        $mensagem = mb_strtolower(trim((string) ($data['mensagem'] ?? '')));
        $emitiu = (bool) ($data['conseguiu_emitir_certidao_negativa'] ?? false);

        if (! $emitiu && $mensagem !== '') {
            foreach (self::MENSAGENS_NAO_EMITIDA as $marca) {
                if (str_contains($mensagem, $marca)) {
                    return 'INDETERMINADO';
                }
            }
        }

        return $this->statusCertidao($data);
    }

    protected function mapearSucesso(array $data): array
    {
        return [
            'status' => $this->vereditoDe($data),
            'certidao_codigo' => $data['certidao_codigo'] ?? null,
            'emissao_data' => $data['emissao_data'] ?? null,
            'data_validade' => $data['validade_data'] ?? null,
            'conseguiu_emitir' => (bool) ($data['conseguiu_emitir_certidao_negativa'] ?? false),
            'mensagem' => $data['mensagem'] ?? null,
        ];
    }
}
