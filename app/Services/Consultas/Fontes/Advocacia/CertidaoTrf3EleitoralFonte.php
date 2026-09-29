<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão da Justiça Federal da 3ª Região (SP e MS) PARA FINS ELEITORAIS — robô próprio, sem revenda.
 *
 * Não tem gêmea paga. Mesmo robô e mesma leitura da cível ({@see CertidaoTrf3DiretaFonte}); o texto
 * certifica que "NÃO CONSTAM … PROCESSOS com potencial de gerar inelegibilidade". Provada em
 * 2026-09-29 com o CPF autorizado `08403652178` (certidão 2026/000006733379, 15 s), depois do
 * conserto do envio com CPF no robô (o clique de mouse não submetia; ver `trf3/certidao.js`).
 *
 * 🔴 **Só CPF**: o próprio formulário recusa ("Para emissão da certidão eleitoral, o preenchimento
 * do CPF é obrigatório").
 */
class CertidaoTrf3EleitoralFonte extends CertidaoTrf3DiretaFonte
{
    public function chave(): string
    {
        return 'certidao_trf3_eleitoral';
    }

    protected function tipo(): string
    {
        return 'ELEITORAL';
    }

    /** Sem vendida: o preço é o da própria chave. */
    protected function chaveVendida(): string
    {
        return 'certidao_trf3_eleitoral';
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return strlen(preg_replace('/\D/', '', (string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''))) === 11;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A certidão do TRF3 para fins eleitorais só é emitida para pessoa física (CPF). Nada foi cobrado.';
    }
}
