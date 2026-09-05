<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte que entrega DOCUMENTO COM PRAZO — certidão, licença, comprovante que vence.
 *
 * É o que faz a consulta virar linha em `certidoes`: o registro canônico do documento vigente, que
 * aponta o PDF arquivado e alimenta os alertas de vencimento.
 *
 * 🔴 **Existe porque o gate era `instanceof FonteInfoSimplesBase`.** Enquanto toda certidão vinha do
 * provedor, herança e capacidade coincidiam; quando a primeira certidão de origem PRÓPRIA entrou
 * (`cnd_municipal_direta`, WebCidadão, 2026-08-27), ela emitiu PDF com número, chave e validade de
 * 60 dias — e não registrou nada, porque não descendia daquela classe. O documento existia, o
 * alerta de vencimento não.
 *
 * O que decide é a CAPACIDADE (emite documento com prazo?), nunca de quem a classe herda.
 */
interface FonteDocumentoVigente
{
    /** O que esta fonte entrega tem prazo de validade? */
    public function documentoComVigencia(): bool;

    /**
     * Traduz o bloco normalizado para o vocabulário que o `CertidaoRegistro` lê: `status`,
     * `emissao_data`, `data_validade`, `certidao_codigo`, `comprovante_arquivo`.
     *
     * Quem já normaliza nessas chaves devolve o próprio bloco. Quem guarda a vigência em outro
     * lugar (licença sanitária põe a data em `dados.vencimento`) traduz aqui — em vez de emitir um
     * `status` de fachada no topo do bloco, que faria o presenter pintar badge de veredito numa
     * fonte de dado.
     *
     * @param  array<string, mixed>  $bloco
     * @return array<string, mixed>
     */
    public function blocoCertidao(array $bloco): array;
}
