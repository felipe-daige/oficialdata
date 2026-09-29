<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Certidão da Justiça Federal de Minas Gerais (TRF6) PARA FINS ELEITORAIS — robô próprio, sem revenda.
 *
 * Não tem gêmea paga. Mesmos dois portais e mesma regra de veredito das cível e criminal
 * ({@see CertidaoTrf6DiretaFonteBase}); o texto certifica que "NÃO CONSTAM … PROCESSOS com
 * potencial de gerar inelegibilidade". Provada em 2026-09-29 com o CPF autorizado `08403652178`:
 * PJe 17576103/2026 + eproc, negativa, 16 s.
 *
 * 🔴 **Só CPF, por decisão de produto.** Os backends dos dois portais emitiram também para CNPJ
 * (medido), mas a tela do PJe recusa CNPJ nesse tipo: é a certidão do candidato, e vender a PJ
 * seria entregar um documento que o próprio tribunal não oferece a ela.
 */
class CertidaoTrf6EleitoralFonte extends CertidaoTrf6DiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_trf6_eleitoral';
    }

    protected function tipo(): string
    {
        return 'eleitoral';
    }

    /** Sem vendida: o preço é o da própria chave. */
    protected function chaveVendida(): string
    {
        return 'certidao_trf6_eleitoral';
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
        return 'A certidão do TRF6 para fins eleitorais só é emitida para pessoa física (CPF). Nada foi cobrado.';
    }
}
