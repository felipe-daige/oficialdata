<?php

use App\Models\User;

// Este arquivo grava no banco (usuário, chamada de fonte, custo de provedor) e não tinha
// transação: a linha sobrevivia ao teste e aparecia nos testes seguintes da mesma rodada.
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

/**
 * Observações da vitrine (`/app/consultas`): a que muda a decisão de compra vem PRIMEIRO.
 *
 * Até 12/11/2026 a regra era "UM chip por card no rodapé, o resto no +N" (2026-09-17: com dois,
 * os dois truncavam juntos e nenhum se lia). O card passou ao desenho da vitrine de APIs — marca,
 * estado, categoria, nome, descrição, preço e origem —, e as observações saíram da face para o
 * tooltip do nome. O que este teste guarda continua sendo a ORDEM: quem decide o que abre a lista
 * é o `peso` declarado no config, e os vencedores abaixo são a auditoria de 2026-09-17 (em cada
 * um, a observação que ganhava contrariava a intenção escrita ao lado dela).
 *
 * O teste lê o HTML, não o array: a ordem por peso mora no blade.
 */
function observacoesPorFonte(string $html): array
{
    $cards = [];

    // Cada card é um `<label class="fonte-opt …">` com o checkbox `fontes[]` dentro.
    foreach (preg_split('/<label class="fonte-opt /', $html) as $trecho) {
        if (! preg_match('/name="fontes\[\]" value="([^"]+)"/', $trecho, $chave)) {
            continue;
        }

        preg_match('/class="fonte-opt-nome[^"]*"\s+data-tip-titulo="[^"]*"\s+data-tip="([^"]*)"/', $trecho, $tip);
        $tooltip = html_entity_decode($tip[1] ?? '', ENT_QUOTES);
        $observacoes = [];
        if (($pos = strpos($tooltip, "Observações:\n")) !== false) {
            foreach (explode("\n", substr($tooltip, $pos + strlen("Observações:\n"))) as $linha) {
                if (! str_starts_with($linha, '· ')) {
                    break;
                }
                $observacoes[] = preg_split('/ [—-] /u', substr($linha, strlen('· ')), 2)[0];
            }
        }

        $cards[$chave[1]] = [
            'observacoes' => $observacoes,
            // Resto do desenho antigo na FACE: chip truncado ou "+N".
            'chips_na_face' => preg_match('/class="block min-w-0 cursor-default truncate|>\+\d+<\/span>/', $trecho) === 1,
        ];
    }

    return $cards;
}

it('nenhum card leva chip de observação na face', function () {
    $html = $this->actingAs(User::factory()->create())->get('/app/consultas')->assertOk()->getContent();
    $cards = observacoesPorFonte($html);

    expect($cards)->not->toBeEmpty()
        ->and(collect($cards)->filter(fn (array $c) => $c['chips_na_face'])->keys()->all())->toBe([]);
})->group('render');

it('a observação que muda a decisão de compra abre a lista do tooltip', function (string $chave, string $rotulo, int $mais) {
    $html = $this->actingAs(User::factory()->create())->get('/app/consultas')->assertOk()->getContent();
    $card = observacoesPorFonte($html)[$chave] ?? null;

    expect($card)->not->toBeNull("card {$chave} fora da vitrine")
        ->and($card['observacoes'][0] ?? null)->toBe($rotulo)
        // O resto não some: segue na lista, com a frase inteira.
        ->and(count($card['observacoes']) - 1)->toBe($mais);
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
    // ⚠️ Nas PESQUISAS processuais a primeira é sempre "Não é certidão" (PESO_ACAO), e está certo:
    // ela responde "é isto que você quer comprar?", que é a pergunta anterior a todas.
    'TJDFT processual 1º' => ['tjdft_pje_primeiro_grau', 'Não é certidão', 4],
    'TJDFT processual 2º' => ['tjdft_pje_segundo_grau', 'Não é certidão', 2],
    // Desde 23/11/2026 o TJMS sai do portal eproc e cobre EPROC e SAJ; a ressalva do PDF é que ele não
    // aponta processos em que o consultado é autor. Seguem "2 etapas", "Só MS, cível" e, desde 24/11, o
    // aviso de que o PDF traz "Solicitado por" com o nome do titular da conta gov.br.
    'TJMS cível' => ['certidao_tjms', 'Só como réu', 3],
])->group('render');

it('o gap de ORIGEM do TJDFT é declarado antes da compra, com o texto inteiro', function (string $chave) {
    $html = $this->actingAs(User::factory()->create())->get('/app/consultas')->assertOk()->getContent();

    // O MESMO texto é reaproveitado no resultado pós-compra.
    expect($html)->toContain('Sem valor da causa')
        ->and($html)->toContain('O TJDFT NÃO publica o valor da causa');

    $card = observacoesPorFonte($html)[$chave] ?? null;
    expect($card)->not->toBeNull("card {$chave} fora da vitrine")
        // 🔴 Nada de aviso mudo: o gap está na lista do tooltip do nome.
        ->and($card['observacoes'])->toContain('Sem valor da causa');
})->with(['tjdft_pje_primeiro_grau', 'tjdft_pje_segundo_grau'])->group('render');
