<?php

use App\Models\Cliente;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * O painel `/app/processos` depois da reforma de 2026-08-10: abre pelo que EXIGE AÇÃO.
 *
 * A tela anterior tinha 4 tiles e um botão para o acervo — nenhum prazo, nenhuma movimentação e
 * nenhum processo. O que estes testes protegem não é o layout: é a fronteira comercial (o que a
 * trava esconde continua escondido) e a não-duplicação entre painel e acervo.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
});

/** Processo + uma movimentação, no estado que cada teste precisa. */
function painelProcesso(User $user, array $processo = [], array $movimentacao = []): Processo
{
    $p = Processo::create(array_merge([
        'user_id' => $user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'classe' => 'Execução Fiscal',
        'monitorado' => true,
        'primeira_vez_em' => now()->subDays(30),
    ], $processo));

    if ($movimentacao !== []) {
        $texto = $movimentacao['texto'] ?? 'Certidão de Publicação Expedida';

        ProcessoMovimentacao::create(array_merge([
            'processo_id' => $p->id,
            'data' => now()->subDays(2)->toDateString(),
            'texto' => $texto,
            'hash' => ProcessoMovimentacao::hashDe(uniqid(), $texto),
            'tier' => ProcessoMovimentacao::TIER_CRITICO,
            'detectada_em' => now()->subDay(),
        ], $movimentacao));
    }

    return $p;
}

test('o prazo de processo monitorado aparece no painel', function () {
    painelProcesso($this->user, [], [
        'prazo_inicio_em' => now()->subDays(2)->toDateString(),
    ]);

    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('Precisa de você')
        ->assertSee('Prazos em aberto')
        // A DISTÂNCIA, não um selo constante: "PRAZO EM CURSO" era igual em toda linha e ainda
        // sobrevivia no `title=` do badge do acervo logo abaixo — asserção contra ele passava
        // mesmo com o bloco de prazos vazio.
        ->assertSee('há 2 dias')
        ->assertSee('0041913-62.2006.8.26.0224');
});

test('a distancia do prazo e dita em dias, e o vocabulario muda com o lado da data', function () {
    // Um prazo em cada estado que o texto trata. Números diferentes de propósito: é a variação que
    // justifica a coluna existir.
    foreach ([
        ['00419136220068260224', now()->toDateString(), 'começou hoje'],
        ['15058994220208260344', now()->subDay()->toDateString(), 'há 1 dia'],
        ['10446105820258260506', now()->addDay()->toDateString(), 'amanhã'],
        ['10389113020258260506', now()->addDays(6)->toDateString(), 'em 6 dias'],
    ] as [$numero, $prazo, $esperado]) {
        painelProcesso($this->user, [
            'numero_cnj' => $numero,
            'numero_formatado' => Processo::formatarNumero($numero),
        ], ['prazo_inicio_em' => $prazo]);
    }

    $resposta = $this->actingAs($this->user)->get('/app/processos')->assertOk();

    $resposta->assertSee('começou hoje')
        ->assertSee('há 1 dia')
        ->assertSee('amanhã')
        ->assertSee('em 6 dias');
});

test('o prazo de processo SEM assinatura nao vira chamariz do painel — a data e o que a trava vende', function () {
    // Mesmo dado, processo não monitorado. A agenda completa continua mostrando com ressalva de
    // cobertura; o painel só o conta, porque imprimir a data aqui entregaria de graça a informação
    // mais valiosa da oferta.
    painelProcesso($this->user, ['monitorado' => false], [
        'prazo_inicio_em' => now()->subDays(2)->toDateString(),
    ]);

    $resposta = $this->actingAs($this->user)->get('/app/processos')->assertOk();

    // Pelo marcador da linha: o rótulo do bloco não serve como sonda porque a sidebar tem um item
    // com nome parecido apontando para a agenda completa.
    $resposta->assertDontSee('data-prazo-painel=', false);
    $resposta->assertSee('fora do monitoramento');
});

test('dois prazos do mesmo processo viram UMA linha — a unidade de acao aqui e o processo', function () {
    $p = painelProcesso($this->user, [], [
        'texto' => 'Certidão de Publicação Expedida',
        'prazo_inicio_em' => now()->subDays(5)->toDateString(),
    ]);

    ProcessoMovimentacao::create([
        'processo_id' => $p->id,
        'data' => now()->subDay()->toDateString(),
        'texto' => 'Certidão de Publicação Expedida Relação 2',
        'hash' => ProcessoMovimentacao::hashDe('2', 'Certidão de Publicação Expedida Relação 2'),
        'tier' => ProcessoMovimentacao::TIER_CRITICO,
        'detectada_em' => now(),
        'prazo_inicio_em' => now()->subDays(2)->toDateString(),
    ]);

    $html = $this->actingAs($this->user)->get('/app/processos')->assertOk()->getContent();

    // Conta pelo marcador da linha, não pelo texto do selo: "Prazo em curso" também aparece em
    // `title=` da linha do acervo logo abaixo, e a primeira versão desta asserção media 3 onde
    // havia 1 item.
    expect(substr_count($html, 'data-prazo-painel='))->toBe(1);
});

test('movimentacao nao lida de processo monitorado aparece com o teor', function () {
    painelProcesso($this->user, ['visto_em' => null], [
        'texto' => 'Conclusos para Despacho ao juiz titular',
    ]);

    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('Movimentações que você ainda não viu')
        ->assertSee('Conclusos para Despacho ao juiz titular');
});

test('o teor de processo travado NAO vai para o painel — so a oferta', function () {
    // Movimentação detectada DEPOIS da descoberta, em processo sem assinatura: é o conjunto
    // travado. O painel conta e oferece; nunca imprime o que aconteceu.
    painelProcesso($this->user, [
        'monitorado' => false,
        'primeira_vez_em' => now()->subDays(10),
    ], [
        'texto' => 'Sentença de mérito publicada',
        'detectada_em' => now()->subDay(),
    ]);

    $resposta = $this->actingAs($this->user)->get('/app/processos')->assertOk();

    $resposta->assertDontSee('Sentença de mérito publicada');
    $resposta->assertSee('processo com novidades fora do monitoramento');
});

test('o aviso resume processos fora do monitoramento e leva ao acervo', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        'razao_social' => 'Metalúrgica Andrade S.A.',
        'documento' => '11222333000181',
    ]);

    foreach (['00419136220068260224', '15058994220208260344'] as $i => $numero) {
        painelProcesso($this->user, [
            'numero_cnj' => $numero,
            'numero_formatado' => Processo::formatarNumero($numero),
            'monitorado' => false,
            'cliente_id' => $cliente->id,
            'primeira_vez_em' => now()->subDays(10),
        ], [
            'texto' => 'Movimentação travada '.$i,
            'detectada_em' => now()->subDay(),
        ]);
    }

    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('2 processos com novidades fora do monitoramento')
        ->assertSee(route('app.processos.acervo', ['filtro' => 'travados', 'modo' => 'lista']))
        ->assertDontSee('As partes envolvidas')
        ->assertDontSee('agenda sem atualização')
        ->assertDontSee('Movimentação travada');
});

test('a carteira monitorada aparece na propria tela, com o badge de prazo da listagem', function () {
    painelProcesso($this->user, [], [
        'prazo_inicio_em' => now()->subDays(2)->toDateString(),
    ]);

    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('Em monitoramento')
        ->assertSee('Execução Fiscal')
        // Mesmo partial do acervo E mesmo vocabulário do bloco de prazos acima: se divergirem, o
        // mesmo prazo aparece dito de dois jeitos na MESMA tela — que era o defeito.
        ->assertSee('Prazo há 2 dias')
        ->assertSee(now()->subDays(2)->format('d/m/Y'));
});

test('pausa e denunciada no topo — silencio em produto de prazo e risco juridico', function () {
    painelProcesso($this->user, ['monitoramento_pausado_motivo' => 'saldo']);

    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('PAUSADO');
});

test('sem nada a fazer o bloco diz isso, em vez de moldura de alarme vazia', function () {
    painelProcesso($this->user, ['visto_em' => now()]);

    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('Nada exige sua atenção agora');
});

test('acervo vazio continua com o convite de entrada', function () {
    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('Nenhum processo ainda');
});
