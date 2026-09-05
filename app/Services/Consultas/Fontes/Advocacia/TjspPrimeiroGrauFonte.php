<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJSP 1º grau — processos por parte (`tribunal/tjsp/primeiro-grau`), e-SAJ/cpopg. Lista os
 * processos de primeira instância do maior tribunal do país em que o CPF/CNPJ figura como parte.
 *
 * Contrato CONFIRMADO em smoke pago (2026-07-28, `200` com 25 processos reais, `header.billable`
 * true, `header.price` R$ 0,20, comprovante `.html`): a busca do e-SAJ por "Documento da Parte" é
 * nativa e indexa CNPJ — `cpf` e `cnpj` estão entre os params publicados, ao lado de `parte`,
 * `processo`, `oab`, `advogado`, `rg`, `cda`, `carta_precatoria` e `documento_delegacia`.
 * Enviamos só o documento (a chave natural) + `pagina=1`; nenhum 606/607 apareceu.
 *
 * Resposta (`data[0]`): `processos[]` + `pagina_atual` + `paginas` — **25 por página**. Cada item
 * traz `processo`, `classe`, `assunto`, `area`, `foro`, `vara`, `juiz`, `distribuicao`,
 * `valor_acao` (+ `normalizado_valor_acao`), `advogado`, `controle`, `outros_numeros`, os polos
 * conforme a classe processual (`autor`/`reqte`/`reqdo`/`exectdo`/`indiciado`/`fiadterc`, com os
 * não aplicáveis em `null`), além de `ultimas_movimentacoes`, `audiencias`, `peticoes_diversas`,
 * `incidentes`, `apensos`, `historico_classes` e `dados_da_delegacia`.
 *
 * O resumo persistido fica no núcleo identificador do processo. As coleções aninhadas
 * (movimentações, audiências, petições) ficam de fora do MVP: são 25 × N objetos por consulta e
 * ninguém pediu andamento ainda.
 *
 * Gated: `pronta()` só libera com a chave em `advocacia.fontes_publicas_liberadas`. A lição do
 * `trf2_processos` vale aqui — smoke que só produz "nada consta" NÃO valida a fonte: é preciso um
 * `200` com relação preenchida para uma parte sabidamente litigante, senão o produto vende falso
 * negativo por R$ 1,00. Esta fonte tem esse `200`.
 */
class TjspPrimeiroGrauFonte extends TjspProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjsp_primeiro_grau';
    }

    public function slug(): string
    {
        return 'tribunal/tjsp/primeiro-grau';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.tjsp_primeiro_grau', 1.00);
    }

    public function grausAtendidos(): array
    {
        return [1];
    }

    protected function chavesLista(): array
    {
        return ['processos'];
    }

    protected function chaveTotalPaginas(): string
    {
        return 'paginas';
    }

    protected function camposResumo(): array
    {
        return [
            'processo', 'classe', 'assunto', 'area', 'foro', 'vara', 'juiz',
            'distribuicao', 'valor_acao', 'advogado',
            // Polos: o e-SAJ nomeia o campo conforme a classe processual, então o resumo carrega
            // todos os rótulos possíveis e persiste os que a origem preencher.
            'autor', 'reqte', 'reqdo', 'exectdo', 'indiciado', 'fiadterc',
            // Últimas 5 movimentações (teto fixo do endpoint). Entram no resumo porque são o que
            // o usuário quer ver no card do resultado — 5 objetos por processo é barato. As
            // coleções GRANDES (peticoes_diversas, ~53 itens cada) seguem fora daqui: vão para
            // `processos.extras` via PersistenciaProcessos, sem inchar o jsonb da consulta.
            'ultimas_movimentacoes',
        ];
    }
}
