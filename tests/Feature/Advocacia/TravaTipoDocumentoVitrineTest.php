<?php

/**
 * Seleção que só alcança UM documento trava os cards do outro — com escape.
 *
 * 🔴 **A regra tem duas direções, e só uma existia.** Marcar uma consulta só-CPF já filtrava a
 * lista de alvos da etapa 2 (`sincronizarFiltroTipoPorFontes`), mas nada impedia de montar na
 * etapa 1 uma seleção com metade das consultas sem alvo possível: o usuário só descobria depois,
 * com o card dizendo "Falta um alvo CNPJ". Esta é a segunda direção — o card do outro documento
 * apaga e perde o clique no instante em que a seleção fica de um tipo só.
 *
 * 🔴 **O escape não é acabamento.** O lote misto (CPF do sócio + CNPJ da empresa, cada consulta
 * rodando no seu alvo) é caso real do vertical advocacia, e foi para ele que a matriz por par
 * (fonte, alvo) nasceu em 2026-08-17. Travar sem saída devolveria o `every` que ela veio matar.
 * Por isso a faixa oferece "também vou consultar CNPJ", e por isso este arquivo testa a saída com
 * o mesmo cuidado que testa a trava.
 *
 * ⚠️ **A trava é UX, nunca a defesa.** Quem impede a cobrança de um par impossível é a matriz no
 * servidor (`Matriz::INCOMPATIVEL_TIPO`, célula que não roda e não cobra) — os dois testes finais
 * existem para que ninguém troque uma coisa pela outra ao mexer aqui.
 */
function jsVitrineFontes(): string
{
    return (string) file_get_contents(public_path('js/consulta-fontes.js'));
}

function bladeCatalogoFontes(): string
{
    return (string) file_get_contents(resource_path('views/autenticado/consulta/partials/_catalogo-fontes.blade.php'));
}

it('deriva o tipo único da seleção numa conta só, usada pelas duas direções', function () {
    $js = jsVitrineFontes();

    // Uma função só: o filtro da lista de alvos e a trava dos cards leem o MESMO valor. Duas
    // contas separadas foi exatamente como a tela chegou a discordar de si mesma antes.
    expect($js)->toContain('function tipoUnicoBrutoDaSelecao()')
        ->toContain('function tipoUnicoDaSelecao()')
        ->toContain('return travaTipoLiberada ? null : tipoUnicoBrutoDaSelecao();')
        // O filtro da etapa 2 passou a consumir a mesma peça, em vez de recalcular pf/pj.
        ->toContain('var tipoUnico = tipoUnicoDaSelecao();');
});

it('trava o card cuja consulta não aceita o documento que a seleção alcança', function () {
    $js = jsVitrineFontes();

    expect($js)->toContain('var travadaPorTipo = tipoUnico !== null')
        ->toContain('operacionais.indexOf(tipoUnico) === -1')
        ->toContain("label.classList.toggle('catalogo-travada-tipo', travadaPorTipo);")
        // Sem clique de verdade: `disabled` no input, não só cor no card.
        ->toContain('cb.disabled = !selecionavelBase || travadaPorTipo;')
        // O leitor de tela precisa do estado no card inteiro, não só no input escondido.
        ->toContain("label.setAttribute('aria-disabled', 'true')");
});

it('nunca trava um card JÁ marcado, para não criar beco sem saída', function () {
    // Mesma lição que fez `semTrabalho` parar de desabilitar: card desabilitado não pode ser
    // desmarcado, e o usuário fica preso com uma consulta que ele não consegue tirar.
    expect(jsVitrineFontes())->toContain('&& !cb.checked');
});

it('nunca trava um card que não declara tipo de documento', function () {
    // O default de `jsonData` é `[]`, e `[].indexOf(x) === -1` é sempre verdadeiro: sem esta
    // guarda, um card que (por bug de render) chegasse sem `data-tipos-pessoa` apagaria e perderia
    // o clique sem nenhum motivo verdadeiro — o pior estado possível, porque a faixa acima diria
    // que ele é "de CNPJ" quando ninguém afirmou isso.
    expect(jsVitrineFontes())->toContain('&& operacionais.length > 0');
});

it('trava o kit inteiro do outro documento, mas nunca um kit misto', function () {
    $js = jsVitrineFontes();

    // `!chaves.some(...)` = trava só quando NENHUMA consulta do kit alcança o tipo. Um `every`
    // aqui mataria o kit misto, que é justamente o que a matriz por par existe para permitir.
    expect($js)->toContain('var kitTravado = tipoUnico !== null && chaves.length > 0 && !chaves.some(')
        ->toContain("card.classList.toggle('catalogo-travada-tipo', kitTravado);")
        // O plano salvo tem um segundo botão (excluir) que continua vivo — só o aplicar trava.
        ->toContain("card.matches('button') ? card : card.querySelector('.preset-aplicar')");
});

it('oferece o escape e o desfaz do escape na mesma faixa', function () {
    $js = jsVitrineFontes();
    $blade = bladeCatalogoFontes();

    expect($blade)->toContain('id="catalogo-trava-tipo"')
        ->toContain('id="catalogo-trava-tipo-liberar"');

    expect($js)
        ->toContain("'também vou consultar ' + doOutro")
        // Sem o estado 3 o escape seria irreversível dentro da mesma seleção: quem clicasse por
        // engano só destravaria esvaziando o carrinho.
        ->toContain("'voltar a travar em ' + docDe(bruto)")
        ->toContain('travaTipoLiberada = !travaTipoLiberada;');
});

it('esquece o escape quando a seleção esvazia', function () {
    // Declaração de UM lote. Persistir faria a próxima seleção nascer destravada por causa de um
    // clique que o usuário já esqueceu.
    expect(jsVitrineFontes())->toContain('if (fontesMarcadas().length === 0) travaTipoLiberada = false;');
});

it('diz no próprio card por que ele apagou', function () {
    // Card apagado sem motivo é o pior dos estados. A trava vem antes de `zerada`/`parcial` no
    // rótulo porque é a única das três que impede o clique.
    expect(jsVitrineFontes())->toContain('cobertura.textContent = travadaPorTipo')
        ->toContain("'Só ' + docDe(outroTipo(tipoUnico))");
});

it('a trava é da TELA — quem não cobra o par impossível continua sendo a matriz', function () {
    $matriz = (string) file_get_contents(app_path('Services/Consultas/Aplicabilidade/Matriz.php'));
    $avaliador = (string) file_get_contents(app_path('Services/Consultas/Aplicabilidade/AplicabilidadeMatriz.php'));

    expect($matriz)->toContain("const INCOMPATIVEL_TIPO = 'incompativel_tipo';");
    // A célula continua sendo decidida no servidor, por par (fonte, alvo) — nunca pelo lote.
    expect($avaliador)->toContain('Matriz::INCOMPATIVEL_TIPO')
        ->toContain('$this->catalogo->aceitaTipo($chave, $tipoPessoa)');
});
