<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão da Justiça Federal PARA FINS ELEITORAIS (CJF, `tipo=ELE`) — robô próprio, sem revenda.
 *
 * Não tem gêmea paga: nasce direto no portal oficial. É a que o candidato junta ao registro de
 * candidatura — o texto certifica que "NÃO CONSTAM … PROCESSOS com potencial de gerar
 * inelegibilidade" nos TRFs 1 a 5.
 *
 * 🔴 **Só CPF.** Medido em 2026-09-28: para CNPJ o CJF responde `400` *"Não é possível emitir uma
 * certidão eleitoral para um CNPJ."* Provada com o CPF autorizado `08403652178` (pedido
 * 4405113/2026): 5/5 regiões, PDF em 8,6 s.
 */
class CertidaoTrfEleitoralFonte extends CertidaoTrfDiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_trf_eleitoral';
    }

    /** Sem vendida: o preço é o da própria chave. */
    protected function chaveVendida(): string
    {
        return 'certidao_trf_eleitoral';
    }

    protected function tipo(): string
    {
        return 'ELE';
    }

    protected function classeNoPdf(): string
    {
        return 'CERTIDÃO JUDICIAL PARA FINS ELEITORAIS';
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    public function aplicavelPara(array $alvo): bool
    {
        $doc = preg_replace('/\D/', '', (string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));

        return strlen($doc) === 11;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'A certidão para fins eleitorais só é emitida para pessoa física (CPF): o CJF recusa CNPJ. Nada foi cobrado.';
    }
}
