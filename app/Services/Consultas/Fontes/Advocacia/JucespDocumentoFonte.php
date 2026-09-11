<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * JUCESP — INTEIRO TEOR de um ato arquivado (`junta-comercial/sp/download-dc`).
 *
 * Segunda metade do par: a `jucesp_documentos` lista os atos com seus protocolos, e esta baixa UM.
 * É o caminho para o item que a due diligence pede pelo nome — *"última alteração e consolidação do
 * contrato social"* —, porque o contrato consolidado é um dos atos da relação.
 *
 * 🔴 **Uma chamada por documento, e por decisão.** A empresa do smoke tinha 1.826 atos arquivados;
 * baixar automaticamente o que a relação encontrou cobraria mil vezes por um pedido que era de um
 * documento. Mesma regra da paginação sob demanda e do par `sigef_parcelas`/`sigef_detalhes_parcela`:
 * a relação é a busca, o documento é ação explícita e paga.
 *
 * ⚠️ **Entrada é o par `registro` + `protocolo` da relação, nunca digitado de cabeça** — como o
 * UUID da parcela do SIGEF e o `codigo_imovel` do SNCR. Sem eles a fonte fica indisponível e não
 * cobra.
 *
 * 🔴 **O param obrigatório chama-se `registro`, NÃO `protocolo`.** Medido em `606` billable de
 * R$ 0,28 em 2026-09-08: mandando só o protocolo, a origem responde
 * `errors: ["O parâmetro \"registro\" deve ser informado"]`. Os dois vêm no mesmo item da
 * relação e viajam juntos — o protocolo sozinho não endereça nada.
 */
class JucespDocumentoFonte extends JucespFonteBase
{
    public function chave(): string
    {
        return 'jucesp_documento';
    }

    public function slug(): string
    {
        return 'junta-comercial/sp/download-dc';
    }

    /**
     * Exige NIRE **e** protocolo. O NIRE porque a família inteira endereça a empresa por ele (a
     * `jucesp_documentos` provou com um `606` billable de R$ 0,28); o protocolo porque é o que
     * escolhe o ato — e os dois saem da relação, que é a consulta anterior do encadeamento.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return strtoupper(trim((string) ($alvo['uf'] ?? ''))) === 'SP'
            && $this->nireDe($alvo) !== ''
            && $this->registroDe($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        if ($uf !== 'SP') {
            return 'A JUCESP guarda os atos de empresa registrada em São Paulo'
                .($uf === '' ? ', e a UF da sede não veio no cadastro deste CNPJ' : " — esta é de {$uf}")
                .'. Nada foi cobrado.';
        }

        return 'Para baixar um ato arquivado é preciso o NIRE e o registro do documento, e os dois saem '
            .'da consulta "Documentos arquivados (JUCESP)". Faça-a primeiro e escolha o ato. Nada foi cobrado.';
    }

    public function params(array $alvo): array
    {
        return array_filter([
            'nire' => $this->nireDe($alvo),
            'registro' => $this->registroDe($alvo),
            'protocolo' => $this->protocoloDe($alvo),
        ], fn ($v) => $v !== '') + $this->credencialGovBr();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.jucesp_documento', 2.00);
    }

    protected function camposDeFicha(): array
    {
        return ['site_receipt', 'arquivo', 'documento', 'protocolo'];
    }

    protected function mapearSucesso(array $data): array
    {
        return array_filter([
            'dados' => array_filter([
                'registro' => $data['registro'] ?? null,
                'protocolo' => $data['protocolo'] ?? null,
                'descricao' => $data['descricao'] ?? null,
                'sessao' => $data['sessao'] ?? null,
                'paginas' => $data['paginas'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'documentos' => array_filter([
                'arquivo' => $data['arquivo'] ?? ($data['documento'] ?? null),
            ], fn ($v) => $v !== null && $v !== ''),
        ], fn ($v) => $v !== []);
    }

    private function nireDe(array $alvo): string
    {
        return (string) preg_replace('/\D/', '', (string) ($alvo['nire'] ?? ''));
    }

    private function protocoloDe(array $alvo): string
    {
        return trim((string) ($alvo['protocolo'] ?? ''));
    }

    private function registroDe(array $alvo): string
    {
        return trim((string) ($alvo['registro'] ?? ''));
    }
}
