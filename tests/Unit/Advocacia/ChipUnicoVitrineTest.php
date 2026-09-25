<?php

use App\Models\User;

/**
 * UM chip por card no rodapé da vitrine (`/app/consultas`), o resto no "+N".
 *
 * O teto era 2, e os dois dividiam a linha com o preço: saía "Complementa a cív…" + "Sem eproc e
 * 2º g…" + "+1" — três caixas e nenhuma legível (print de 2026-09-17, card de falências do TJAL).
 * Com um slot, quem decide o que aparece é o `peso` declarado no config, e os vencedores abaixo são
 * a auditoria de 2026-09-17: em cada um, o chip que ganhava contrariava a intenção escrita ao lado
 * dele (o `certidao_tjsp` chama "Complementa a do SAJ" de "a especificidade mais importante do
 * card" e mostrava "2 etapas").
 *
 * O teste lê o HTML, não o array: a regra do teto mora no blade, e a ordem por peso também.
 */
function chipsDoRodapePorFonte(string $html): array
{
    $cards = [];

    // Cada card é um `<label data-tip=…>` com o checkbox `fontes[]` dentro; o rodapé vem depois dele.
    foreach (preg_split('/<label data-tip=/', $html) as $trecho) {
        if (! preg_match('/name="fontes\[\]" value="([^"]+)"/', $trecho, $chave)) {
            continue;
        }

        $rodape = substr($trecho, (int) strpos($trecho, 'fonte-opt-rodape'));
        preg_match_all('/data-tip-titulo="([^"]*)"\s+data-tip="[^"]*"\s+class="block min-w-0 cursor-default truncate/', $rodape, $visiveis);
        preg_match('/>\+(\d+)<\/span>/', $rodape, $mais);

        $cards[$chave[1]] = [
            'visiveis' => array_map(fn ($r) => html_entity_decode($r, ENT_QUOTES), $visiveis[1]),
            'mais' => isset($mais[1]) ? (int) $mais[1] : 0,
        ];
    }

    return $cards;
}

it('nenhum card mostra mais de um chip no rodapé', function () {
    $html = $this->actingAs(User::factory()->create())->get('/app/consultas')->assertOk()->getContent();
    $cards = chipsDoRodapePorFonte($html);

    expect($cards)->not->toBeEmpty();

    $excedentes = collect($cards)
        ->filter(fn (array $c) => count($c['visiveis']) > 1)
        ->map(fn (array $c) => implode(' + ', $c['visiveis']))
        ->all();

    expect($excedentes)->toBe([]);
})->group('render');

it('o chip único é o que muda a decisão de compra', function (string $chave, string $rotulo, int $mais) {
    $html = $this->actingAs(User::factory()->create())->get('/app/consultas')->assertOk()->getContent();
    $card = chipsDoRodapePorFonte($html)[$chave] ?? null;

    expect($card)->not->toBeNull("card {$chave} fora da vitrine")
        ->and($card['visiveis'])->toBe([$rotulo])
        // O resto não some: vai para o "+N", cujo tooltip lista rótulo e frase inteira.
        ->and($card['mais'])->toBe($mais);
})->with([
    // O caso do print. O nome "(TJAL)" já diz a UF e a natureza; a lacuna, não.
    'TJAL falências' => ['certidao_tjal_falencia', 'Sem eproc e 2º grau', 2],
    'TJAL cível' => ['certidao_tjal_civel', 'Sem eproc e 2º grau', 2],
    // A criminal do TJAL é mais estreita que a lacuna de sistema: só condenação transitada.
    'TJAL criminal' => ['certidao_tjal_criminal', 'Só condenação final', 2],
    // Empate de peso 4 com "Só condenação final": vence a sobreposição, que é decisão de COMPRA
    // (pagar duas vezes) e está travada no `TjdftDistribuicaoFonteTest`.
    'TJDFT especial' => ['certidao_tjdft_especial', 'Contém a cível', 4],
    'TJSP eproc cível' => ['certidao_tjsp', 'Complementa a do SAJ', 4],
    // Mesma pergunta do "Não é certidão" da pesquisa processual: é isto que você quer comprar?
    'Registro de óbito' => ['obito_registro', 'Não é a certidão', 3],
    // ⚠️ Nas PESQUISAS processuais o chip é sempre "Não é certidão" (PESO_ACAO), e está certo:
    // ele responde "é isto que você quer comprar?", que é a pergunta anterior a todas. O gap de
    // origem do TJDFT (sem valor da causa) vai para o "+N" — e é o teste abaixo que garante que
    // ele está lá, com o texto inteiro no tooltip e no resultado.
    'TJDFT processual 1º' => ['tjdft_pje_primeiro_grau', 'Não é certidão', 4],
    'TJDFT processual 2º' => ['tjdft_pje_segundo_grau', 'Não é certidão', 2],
    // Achado em 2026-09-22: o PDF do TJMS declara, por escrito, que não cobre o sistema EPROC —
    // mesma lacuna do TJAL, mesmo peso. Empata em peso 3 com "CPF indisponível" (PF é planejada
    // no catálogo mas `TjmsPedidoFonte::aceitaPessoa()` só opera PJ) — "Sem eproc" vence por ordem
    // de declaração (sort estável). "Só MS, cível", "2 etapas" e "CPF indisponível" vão pro "+3".
    'TJMS cível' => ['certidao_tjms', 'Sem eproc', 3],
])->group('render');

it('o gap de ORIGEM do TJDFT é declarado antes da compra, com o texto inteiro', function (string $chave) {
    $html = $this->actingAs(User::factory()->create())->get('/app/consultas')->assertOk()->getContent();

    // O card existe e o aviso viaja junto dele, mesmo fora do slot visível: o "+N" é `title`/tooltip
    // com rótulo e frase, e o MESMO texto é reaproveitado no resultado pós-compra.
    expect($html)->toContain('Sem valor da causa')
        ->and($html)->toContain('O TJDFT NÃO publica o valor da causa');

    $card = chipsDoRodapePorFonte($html)[$chave] ?? null;
    expect($card)->not->toBeNull("card {$chave} fora da vitrine")
        // 🔴 Nada de aviso mudo: o que não coube no slot tem de estar contado no "+N".
        ->and($card['mais'])->toBeGreaterThan(0);
})->with(['tjdft_pje_primeiro_grau', 'tjdft_pje_segundo_grau'])->group('render');
