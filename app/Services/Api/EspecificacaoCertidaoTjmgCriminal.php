<?php

namespace App\Services\Api;

/**
 * Certidão CRIMINAL do TJMG, 1ª instância, por comarca.
 *
 * 🔴 **Fonte sensível.** Certidão criminal sobre terceiro é dado pessoal sensível pela leitura
 * corrente da LGPD, e a decisão de produto de 2026-08-27 (§7.3 do SDD) fixou isso junto com a
 * escolha de a OficialData assinar o pedido perante o tribunal. A cível **não** é sensível.
 *
 * ⚠️ **A natureza criminal não foi medida em produção.** O pedido real de 2026-08-27 foi cível. O
 * formulário aceita `CRIMINAL` no mesmo `tipoNaturezaCertidao` (medido), e o resto do fluxo é
 * idêntico, mas o TÍTULO do PDF criminal — de onde sai o veredito — ainda não foi visto. É o
 * motivo de o card nascer em construção mesmo com o RPA pronto.
 */
class EspecificacaoCertidaoTjmgCriminal extends EspecificacaoCertidaoTjmg
{
    public function slug(): string
    {
        return 'certidao-tjmg-criminal';
    }

    public function chaveFonte(): ?string
    {
        return 'certidao_tjmg_criminal';
    }

    public function nome(): string
    {
        return 'Certidão Criminal — TJMG';
    }

    public function resumo(): string
    {
        return 'Certidão de feitos criminais em andamento na 1ª instância do TJMG, por comarca, com PDF oficial.';
    }

    protected function natureza(): string
    {
        return 'criminal';
    }

    /**
     * Os parâmetros da base MAIS `finalidade`.
     *
     * 🔴 A cível não tem este campo e a criminal tem: é a única diferença de ENTRADA entre as duas,
     * e ela vem de `advocacia.fontes_sensiveis`. Certidão criminal sobre terceiro é dado sensível
     * (LGPD art. 11), e o `ExecutarConsultaController` recusa a chamada sem finalidade — a doc tem
     * de dizer isso antes, ou o cliente descobre a regra no 422.
     */
    public function parametros(): array
    {
        return array_merge(parent::parametros(), [[
            'nome' => 'finalidade',
            'tipo' => 'string',
            'obrigatorio' => true,
            'descricao' => '🔴 Fonte sensível: mínimo 10 caracteres, exigida em TODA chamada, gravada na '
                .'trilha junto com o token que pediu. A certidão CÍVEL não pede este campo.',
            'exemplo' => 'Due diligence de contratação para cargo de confiança, com ciência do candidato',
        ]]);
    }

    public function notas(): array
    {
        return array_merge([$this->notaSensivel(), [
            'titulo' => 'Veredito criminal ainda não medido',
            'nivel' => 'critico',
            'paragrafos' => [
                'O fluxo é o mesmo da cível e a origem aceita a natureza criminal — isso foi medido. O que '
                    .'não foi visto é o título do PDF criminal, que é de onde `status` e `nada_consta` são '
                    .'lidos.',
                'Até o primeiro pedido criminal real, trate `status` como não verificado e leia o PDF. É '
                    .'exatamente por isso que esta API está publicada como "em construção".',
            ],
        ]], parent::notas());
    }

    public function exemploResposta(): array
    {
        return [
            'status' => 'Negativa',
            'nada_consta' => true,
            'numero_solicitacao' => '202608270035507110',
            'certidao_codigo' => 'A1B2-C3D4-E5F6',
            'comarca' => 'Belo Horizonte',
            'emissao_data' => '2026-08-27',
            'data_validade' => '2026-11-25',
            'mensagem' => 'Certidão criminal negativa emitida pela comarca de Belo Horizonte.',
        ];
    }
}
