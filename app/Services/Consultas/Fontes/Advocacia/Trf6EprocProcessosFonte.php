<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRF6 — 1º grau lido direto do **eproc** público (`eproc1g.trf6.jus.br/eproc`).
 *
 * ## Por que existe, sendo que já temos `trf6_pje_processos`
 *
 * Porque a fonte que está no ar **lê o acervo errado**, e isso foi medido, não deduzido.
 *
 * O censo de 2026-09-02, com números reais tirados do DJEN, separou perfeitamente pelo segmento
 * do número CNJ:
 *
 * | número | fonte PJe no ar |
 * |---|---|
 * | 3 processos **nativos do TRF6** (`4.06`) | `nao_encontrado` nos 3 |
 * | 2 processos **herdados do TRF1** (`4.01`) | achou os 2 |
 *
 * Zero exceção nas duas direções. E o DJEN mostra **232 de 250** publicações do TRF6 saindo por
 * `eproc1g.trf6.jus.br`. Ou seja: a fonte no ar responde "não consta" para a maioria do acervo
 * ativo do tribunal — falso negativo em produção, que num produto de prazo é o pior desfecho
 * possível. (O censo também mediu **38% de `retry`** na fonte PJe, o que ninguém sabia.)
 *
 * ## O que o eproc entrega a mais, medido no `6024237-62.2025.4.06.3800`
 *
 * | | PJe (no ar) | eproc (esta fonte) |
 * |---|---|---|
 * | movimentações | 15 (janela declarada) | **79 — a trilha inteira, do evento 1 ao 79** |
 * | ficha | sem juiz, sem valor | classe, assuntos com código CNJ, juiz, órgão julgador |
 * | teor | ❌ | `acessar_documento_publico`, `200` **sem login**, em 10 dos 79 |
 * | prazo | ❌ | **escrito no evento**: `Prazo de citação/intimação: 18/09/2026` |
 * | busca | CPF/CNPJ | CPF/CNPJ (61 processos num CNPJ medido) |
 *
 * 🔴 A linha do PRAZO é a que mais importa: `lacunas-cobertura.md` §1 registra que a detecção de
 * prazo só funciona no e-SAJ. Aqui a data vem no texto do próprio evento.
 *
 * ## O custo, e por que ele não é R$ 0,00 como as e-SAJ
 *
 * Um token de **2Captcha por consulta, ~R$ 0,015** (`EPROC_CUSTO_CAPTCHA`). O CapSolver NÃO serve
 * nesta família: medido no mesmo insumo, devolveu `naa` para `Tnaa` e `4akj` para `4aKJ`.
 * Detalhe do fluxo e das armadilhas em {@see \App\Services\Consultas\Providers\EprocProvider}.
 *
 * ## ⚠️ Só 1º grau, e é medição
 *
 * O `eproc2g.trf6.jus.br` responde com o formulário completo e está declarado na config, mas
 * **nenhum processo foi consultado nele**. Portal que responde não é acervo medido — foi
 * exatamente essa confusão que manteve cinco acervos de 2º grau do e-SAJ fora por meses, e
 * declarar `grausAtendidos() === [1, 2]` aqui faria o `TribunalRouter` prometer o que ninguém viu.
 */
class Trf6EprocProcessosFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'trf6_eproc_processos';
    }

    protected function tribunal(): string
    {
        return 'trf6';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Minas Gerais';
    }

    /** Segmento `J.TR` do CNJ: `4` = Justiça Federal, `06` = 6ª Região. */
    public function tribunaisAtendidos(): array
    {
        return ['4.06'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }

    public function provider(): string
    {
        return 'eproc';
    }

    public function slug(): string
    {
        return sprintf('eproc/%s/%s', $this->tribunal(), $this->caderno());
    }

    /** Não é Tribunal de JUSTIÇA — a base presume estadual porque nasceu para os e-SAJ. */
    public function origemPorExtenso(): string
    {
        return 'O Tribunal Regional Federal da 6ª Região (TRF6)';
    }

    /**
     * Esta fonte custa do nosso caixa, ao contrário das e-SAJ.
     *
     * Um token de 2Captcha por consulta. Declarar zero aqui faria a vigilância de parte precificar
     * como se fosse grátis — e `VigilanciaPartes::fonteComEscadaPropria()` já trata robô próprio
     * como custo zero por padrão.
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.providers.eproc.custo_captcha', 0.015);
    }

    /**
     * Pronta quando o portal DESTE grau está configurado e a chave foi liberada.
     *
     * Sobrescreve a base porque lá a config é `providers.esaj.portais.{tribunal}` (uma URL por
     * tribunal) e aqui é `providers.eproc.portais.{tribunal}.{caderno}` — o eproc separa os graus
     * em hosts distintos (`eproc1g`/`eproc2g`), não em caminhos do mesmo host.
     */
    public function pronta(): bool
    {
        $portal = config('consultas.providers.eproc.portais.'.$this->tribunal().'.'.$this->caderno());

        return is_array($portal)
            && (string) ($portal['url'] ?? '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }
}
