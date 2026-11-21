<?php

namespace App\Services\Api;

/**
 * TRF6 — processos do 1º grau pelo **eproc** público (`eproc1g.trf6.jus.br`).
 *
 * 🔴 **A leitura anterior deste tribunal lia o acervo ERRADO, e isso foi medido.** O censo de
 * 2026-09-02, com números reais tirados do DJEN, separou sem exceção pelo segmento do número CNJ:
 * dos 3 processos NATIVOS do TRF6 (`4.06`) a fonte PJe então no ar devolvia `nao_encontrado` nos 3;
 * dos 2 HERDADOS do TRF1 (`4.01`) achava os 2. E o DJEN mostra 232 de 250 publicações do TRF6
 * saindo por `eproc1g.trf6.jus.br`. A fonte antiga respondia "não consta" para a maior parte do
 * acervo ativo — falso negativo, que num produto de prazo é o pior desfecho possível. Esta é a
 * única cobertura do TRF6 desde então.
 *
 * ⚠️ **Teto não medido.** O TRF6 roda o mesmo software do TJMG, mas teto não se herda por
 * parentesco: `tetoDaRelacao()` devolve `null` aqui, e a nota do teto não é publicada em vez de
 * anunciar um 1.000 que ninguém conferiu nesta origem.
 *
 * Contrato da fonte: {@see \App\Services\Consultas\Fontes\Advocacia\Trf6EprocProcessosFonte}.
 */
class EspecificacaoProcessosTrf6PrimeiroGrau extends EspecificacaoEprocProcessos
{
    /**
     * 🔴 `trf6_eproc_processos`, NÃO `trf6_eproc_primeiro_grau`. O nome é anterior à fonte de 2º
     * grau (2026-10-05) e ficou: renomear chave de fonte mexe em histórico de consulta, de custo e
     * de preço. É a exceção que fez `chaveFonte()` ser declarada e não derivada na base.
     */
    public function chaveFonte(): ?string
    {
        return 'trf6_eproc_processos';
    }

    /**
     * ✅ **ABERTA a cliente em 2026-11-09**, depois de a porta ser consertada e provada no mesmo dia.
     *
     * 🔴 **O smoke achou um bug nosso, não da origem.** A fonte respondia `retry` ("o eproc não
     * respondeu ao formulário") em 100% das corridas, e o histórico de `provedor_custos` não tinha
     * UMA linha dela — parecia borda do tribunal. Era a allowlist da ponte do Chrome honesto
     * (`docker/rpa/ferramentas/eproc-transporte-atendente.mjs`), que não listava
     * `eproc1g.trf6.jus.br`: o `config/consultas.php` já declarava `navegador_honesto` por causa do
     * F5/Shape, o transporte recusava o host e devolvia `null`, e `EprocProvider::formulario()`
     * virava `null`. Declarar o transporte num lado e esquecer o outro era o modo de falha.
     *
     * Provas de 2026-11-09, com smoke autorizado no alvo próprio (CNPJ 63112970000107):
     * relação por documento completou em `nao_encontrado`/`Negativa` (desfecho, não falha), e a
     * leitura foi provada por número no `6024237-62.2025.4.06.3800` — `sucesso`, 1 registro,
     * `Positiva`, 96 movimentações, com classe, vara, juiz, valor da ação e última movimentação do
     * próprio dia. Cru em `assets-privados/conferencias/trf6_eproc_processos/`.
     */
    public function integravel(): bool
    {
        return true;
    }

    protected function tribunal(): string
    {
        return 'trf6';
    }

    /** Jurisdição do TRF6 é Minas Gerais inteira — Justiça FEDERAL, não estadual. */
    protected function uf(): string
    {
        return 'MG';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Minas Gerais';
    }

    protected function grau(): int
    {
        return 1;
    }

    /**
     * A base monta "Tribunal de Justiça …", que é Justiça Estadual. O TRF6 é Tribunal Regional
     * Federal: deixar o padrão publicaria o nome errado do órgão no card e na doc.
     */
    protected function nomeOrgao(): string
    {
        return 'Tribunal Regional Federal da 6ª Região (TRF6)';
    }

    protected function siteOrgao(): ?string
    {
        return 'https://www.trf6.jus.br/';
    }

    protected function notasDoTribunal(): array
    {
        return array_merge($this->notasDoEproc(), [
            [
                'titulo' => 'Justiça Federal de Minas, primeiro grau',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O TRF6 é a Justiça Federal com jurisdição em Minas Gerais, criada em 2022. Processo '
                        .'estadual mineiro não tramita aqui: é o TJMG, que tem consulta própria.',
                    'Parte do acervo foi HERDADA do TRF1 e conserva o número `4.01`. Esta consulta lê o '
                        .'portal do TRF6, que é onde o feito tramita hoje, qualquer que seja o número.',
                ],
            ],
            [
                'titulo' => 'Primeiro grau apenas',
                'nivel' => 'info',
                'paragrafos' => [
                    'Recurso no 2º grau do TRF6 é acervo separado, com portal próprio, e não entra nesta '
                        .'relação.',
                ],
            ],
        ]);
    }
}
