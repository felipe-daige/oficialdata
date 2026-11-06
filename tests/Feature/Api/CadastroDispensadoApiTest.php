<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;

/**
 * Lote 976 (2026-10-16): a visualização de matrícula pela API rodava também a "Situação Cadastral"
 * (`cadastro`, ~0,9 s) — fonte que ninguém pediu e que não alimenta nada quando a consulta é
 * endereçada pelo IMÓVEL. Na tela e nas APIs que dependem da UF/município da sede ela continua.
 */
it('API endereçada pelo imóvel não roda o cadastro', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect($catalogo->fontesExecutaveisPara(['registradores_matricula'], 'PJ', modoApi: true))
        ->toBe(['registradores_matricula'])
        ->and($catalogo->fontesExecutaveisPara(['registradores_certidao'], 'PJ', modoApi: true))
        ->toBe(['registradores_certidao']);
});

it('o cadastro segue na tela, e na API só para quem depende dele', function () {
    // 🔴 ATUALIZADO EM 2026-11-06, e o que mudou foi a REGRA, não o teste. Até aqui a API
    // dispensava apenas o que `api.dispensa_cadastro` declarava — por isso a `cndt` aparecia com
    // `cadastro` ao lado. A medição das 306 fontes PJ mostrou que 130 não leem NADA do cadastro, e
    // que em 90 dias 185 dos 266 lotes que o rodaram não usavam campo nenhum dele. A pergunta de
    // `dispensaCadastral()` passou a ser "alguém nesta seleção lê o cadastro?", e na API — onde não
    // existe card de situação para justificar a chamada — ninguém ler significa não rodar.
    // Ver `DispensaCadastralTest` e `docs/plataforma/camada-consultas/aplicabilidade-por-alvo.md`.
    $catalogo = app(CatalogoFontesAvulsas::class);

    // TELA: o cadastral continua, porque ali ele é o card de situação cadastral — produto, não
    // insumo.
    expect($catalogo->fontesExecutaveisPara(['registradores_matricula'], 'PJ'))
        ->toBe(['cadastro', 'registradores_matricula'])
        ->and($catalogo->fontesExecutaveisPara(['cndt'], 'PJ'))
        ->toBe(['cadastro', 'cndt']);

    // API: a CNDT não lê nada do cadastro, então ele sai — com ou sem a matrícula ao lado.
    expect($catalogo->fontesExecutaveisPara(['cndt'], 'PJ', modoApi: true))
        ->toBe(['cndt'])
        ->and($catalogo->fontesExecutaveisPara(['registradores_matricula', 'cndt'], 'PJ', modoApi: true))
        ->toBe(['registradores_matricula', 'cndt']);

    // API de quem DEPENDE: a certidão do TJMG lê o município da sede (`dados_receita.fontes`), e a
    // de SP a razão social (`dados_receita.tambem_leem`). Nas duas o cadastral entra.
    expect($catalogo->fontesExecutaveisPara(['certidao_tjmg_civel'], 'PJ', modoApi: true))
        ->toBe(['cadastro', 'certidao_tjmg_civel'])
        ->and($catalogo->fontesExecutaveisPara(['certidao_tjsp_civel'], 'PJ', modoApi: true))
        ->toBe(['cadastro', 'certidao_tjsp_civel']);
});
