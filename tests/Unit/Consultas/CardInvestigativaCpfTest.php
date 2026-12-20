<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\ResultadoDetalhePresenter;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Card da Fonte Investigativa, conferido contra o resultado REAL da investigação 4 em 2026-08-26.
 *
 * Três defeitos vistos no card renderizado, todos com a mesma raiz — o card imprimia o que a
 * origem manda sem perguntar se aquilo se sustenta na tela de quem lê meses depois.
 *
 * @param  array<string,mixed>  $payload
 */
function cardInvestigativaCpf(array $payload, ?string $documento = null): array
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => ['investigativa_cpf'],
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => null, 'cliente_id' => null, 'status' => 'sucesso',
        'resultado_dados' => ['investigativa_cpf' => $payload],
        'alvo_documento' => $documento,
    ]);

    $blocos = app(ResultadoDetalhePresenter::class)->blocos($resultado, ['investigativa_cpf']);

    return collect($blocos)->firstWhere('chave', 'investigativa_cpf') ?? [];
}

/** @return list<string> */
function linhasDoCardInvestigativo(array $card, string $tituloParcial): array
{
    return collect($card['listas'] ?? [])
        ->first(fn (array $lista) => str_contains($lista['titulo'], $tituloParcial))['linhas'] ?? [];
}

it('oferece titularidade para cada telefone único, inclusive depois da quinta linha', function () {
    $telefones = array_map(fn ($i) => ['numero' => '673253141'.$i], range(1, 6));
    array_splice($telefones, 1, 0, [['numero' => 'inválido'], ['numero' => '6732531411']]);
    $card = cardInvestigativaCpf(['status' => 'Positiva', 'telefones' => $telefones], '52998224725');
    $lista = collect($card['listas'])->firstWhere('titulo', 'Telefones associados');

    expect($lista['linhas'])->toHaveCount(6)
        ->and($lista['acoes'])->toHaveCount(6);
    foreach ($lista['acoes'] as $indice => $acoes) {
        expect($acoes[0]['url'])->toContain('documento=52998224725', 'telefone=673253141'.($indice + 1));
    }
});

// 🔴 O mesmo aparelho vinha em DUAS formas — antes e depois do nono dígito — e o card listava as
// duas, com operadoras conflitantes. Quem lê ligaria duas vezes para a mesma pessoa.
it('não repete o celular que a origem manda nas duas formas', function () {
    $card = cardInvestigativaCpf(['status' => 'Positiva', 'telefones' => [
        ['numero' => '67981625058', 'tipo' => 'proprietario', 'operadora' => 'CLARO'],
        ['numero' => '6781625058', 'tipo' => 'proprietario', 'operadora' => 'VIVO'],
        ['numero' => '6732531418', 'tipo' => 'proprietario', 'operadora' => null],
    ]]);

    expect(linhasDoCardInvestigativo($card, 'Telefones'))->toBe([
        'Telefone: (67) 98162-5058 · Operadora: CLARO',
        // Fixo não ganha nono dígito: seria um número que não existe.
        'Telefone: (67) 3253-1418',
    ]);
});

// `proprietario` é o tipo PADRÃO: repetido em toda linha vira ruído e empurra a operadora para
// fora do olho. Comercial e referencial ficam, porque aí o tipo diz de quem é o telefone.
it('só escreve o tipo do telefone quando ele informa algo', function () {
    $card = cardInvestigativaCpf(['status' => 'Positiva', 'telefones' => [
        ['numero' => '67999710175', 'tipo' => 'proprietario', 'operadora' => null],
        ['numero' => '6733334444', 'tipo' => 'comercial', 'operadora' => 'VIVO'],
    ]]);

    expect(linhasDoCardInvestigativo($card, 'Telefones'))->toBe([
        'Telefone: (67) 99971-0175',
        'Telefone: (67) 3333-4444 · Vínculo: Comercial · Operadora: VIVO',
    ]);
});

// 🔴 Número derivado que APODRECE: o resultado é lido meses depois e, no aniversário seguinte, o
// card afirmaria uma idade errada ao lado da data de nascimento que a desmente.
it('não imprime a idade, mesmo recebendo-a da origem', function () {
    $card = cardInvestigativaCpf(['status' => 'Positiva', 'nascimento' => '10/04/1959', 'idade' => 67]);
    $labels = collect($card['itens'])->pluck('label');

    expect($labels)->toContain('Nascimento')
        ->and($labels)->not->toContain('Idade');
});

it('mostra o título eleitoral sem apresentar situação privada como oficial', function () {
    $card = cardInvestigativaCpf([
        'status' => 'Positiva', 'status_receita' => 'REGULAR', 'titulo_eleitoral' => '001898611929',
    ]);

    expect(collect($card['itens'])->firstWhere('label', 'Situação na Receita'))->toBeNull()
        ->and(collect($card['itens'])->firstWhere('label', 'Título eleitoral')['valor'])->toBe('001898611929');
});

it('escreve o parentesco em português, e deixa passar o que não conhece', function () {
    $card = cardInvestigativaCpf(['status' => 'Positiva', 'parentes' => [
        ['nome' => 'LENITA ATANAZIO DE CAMPOS', 'cpf' => null, 'parentesco' => 'MAE'],
        ['nome' => 'ANDRE DEVECCHI', 'cpf' => '00485656108', 'parentesco' => 'FILHA(O)'],
        ['nome' => 'FULANO', 'cpf' => null, 'parentesco' => 'GRAU QUE NAO CONHECEMOS'],
    ]]);

    expect(linhasDoCardInvestigativo($card, 'parentes'))->toBe([
        'Nome: LENITA ATANAZIO DE CAMPOS · Parentesco: Mãe',
        'Nome: ANDRE DEVECCHI · Parentesco: Filha(o) · CPF: 004.856.561-08',
        // Inventar acento em palavra desconhecida erra mais do que não mexer.
        'Nome: FULANO · Parentesco: GRAU QUE NAO CONHECEMOS',
    ]);
});

// A fonte não tem fé pública: o card precisa dizer isso sozinho, porque o resultado circula.
it('declara que é descoberta, não prova', function () {
    expect(cardInvestigativaCpf(['status' => 'Positiva'])['nota'])
        ->toContain('não têm fé pública');
});

it('omite situação do bureau para CPF e preserva o cadastro empresarial', function (string $doc, string $status, bool $visivel) {
    $resultado = new ConsultaResultado([
        'alvo_documento' => $doc, 'status' => 'sucesso',
        'resultado_dados' => ['cadastro_quod' => ['status' => 'Positiva', 'situacao_origem' => $status, 'nome' => 'Teste']],
    ]);
    $blocos = app(ResultadoDetalhePresenter::class)->blocos($resultado, ['cadastro_quod']);
    $card = collect($blocos)->firstWhere('chave', 'cadastro_quod');
    expect(collect($card['itens'])->contains('label', 'Situação na origem'))->toBe($visivel);
})->with([['52998224725', 'Regular', false], ['04252011000110', 'Ativo', true]]);
