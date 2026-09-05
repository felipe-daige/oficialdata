<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteGovBrInfoSimples;

/** Certidão de Débitos Trabalhistas do MTE, autenticada pelo GOV.BR do solicitante. */
class MteCertidaoDebitosFonte extends FonteGovBrInfoSimples
{
    public function chave(): string
    {
        return 'mte_certidao_debitos';
    }

    public function slug(): string
    {
        return 'mte/certidao-debitos';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.mte_certidao_debitos', 1.00);
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-26 (sem chamada externa):
     * - alvo: `cnpj` ou `cpf`;
     * - autenticação: `login_cpf`+`login_senha` ou A1 (`pkcs12_cert`+`pkcs12_pass`);
     * - 200: identificação, emissão, autenticidade e veredito em data[0];
     * - 611: origem incompleta; 612: nenhum registro; ambos billable no exemplo;
     * - comprovante: data[0].site_receipt e/ou site_receipts[].
     *
     * A base atual implementa apenas login/senha. Certificado A1 por usuário fica pendente e a
     * fonte permanece gated até validação autorizada. O preço "0.2" é exemplo histórico do painel,
     * não custo vigente confirmado; a cobrança interna continua no stub configurável de R$ 1,00.
     */
    /**
     * Veredito do MTE: vem em `mensagem`, NÃO na flag `conseguiu_emitir_certidao_negativa`.
     *
     * Provado no smoke de 2026-07-28 (CNPJ 02558157000162): a resposta trouxe
     * `conseguiu_emitir_certidao_negativa: true` E `mensagem: "POSITIVA"` ao mesmo tempo. A flag
     * significa "a emissão do documento deu certo", não "o documento é negativo" — e o
     * `statusCertidao()` da base, que só conhece a flag, classificava a certidão POSITIVA como
     * "Negativa". Isto é, atestava regularidade de quem tem débito trabalhista.
     *
     * Regra ao resolver: sinais em conflito NUNCA caem para o lado favorável. `mensagem` explícita
     * vence a flag; sem mensagem reconhecível, cai na base; se a base disser "Negativa" mas a
     * mensagem existir e não for reconhecida, fica INDETERMINADO em vez de afirmar regularidade.
     */
    private function vereditoDe(array $data): ?string
    {
        $mensagem = mb_strtoupper(trim((string) ($data['mensagem'] ?? '')));
        $base = $this->statusCertidao($data);

        if ($mensagem === '') {
            return $base;
        }

        // "POSITIVA COM EFEITOS DE NEGATIVA" contém as duas palavras — testar primeiro.
        if (str_contains($mensagem, 'EFEITO') && str_contains($mensagem, 'NEGATIVA')) {
            return 'Positiva com efeitos de negativa';
        }

        if (str_contains($mensagem, 'POSITIVA')) {
            return 'Positiva';
        }

        if (str_contains($mensagem, 'NEGATIVA')) {
            return 'Negativa';
        }

        // Mensagem presente mas ilegível: só é seguro repetir a base quando ela NÃO afirma
        // regularidade. Afirmar "Negativa" sem corroboração é o erro que este método existe para
        // impedir.
        return $base === 'Negativa' ? 'INDETERMINADO' : $base;
    }

    protected function mapearSucesso(array $data): array
    {
        return [
            'status' => $this->vereditoDe($data),
            'certidao_codigo' => $data['codigo_autenticidade'] ?? null,
            'emissao_data' => $data['normalizado_emissao_datahora'] ?? ($data['emissao_datahora'] ?? null),
            'conseguiu_emitir' => (bool) ($data['conseguiu_emitir_certidao_negativa'] ?? false),
            'empregador' => $data['empregador'] ?? null,
            'documento' => ($data['normalizado_cnpj'] ?? '')
                ?: (($data['normalizado_cpf'] ?? '') ?: (($data['cnpj'] ?? '') ?: ($data['cpf'] ?? null))),
            'mensagem' => $data['mensagem'] ?? null,
        ];
    }
}
