<?php

use App\Models\PesquisaPreviaPedido;
use App\Models\User;
use App\Notifications\PesquisaPreviaOrfaAdmin;
use App\Services\Rpa\PesquisaPreviaService;
use App\Services\Rpa\ReconciliacaoPesquisaPrevia;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

// 🔴 A suíte NÃO pode depender da lista de produção. `rpa.onr.orfaos_reconhecidos` ganhou os quatro
// protocolos reais dos smokes em 2026-08-30 — entre eles o `PB260800060888` que estes testes usam
// como fixture —, e na hora o teste "acha o órfão e avisa" virou vermelho: o órfão dele passou a
// estar reconhecido. Zerar aqui deixa cada teste declarar o que precisa; quem testa a supressão
// escreve a própria lista.
beforeEach(function () {
    config(['rpa.onr.orfaos_reconhecidos' => []]);
});

/**
 * F3 da camada RPA — a reconciliação no sentido ORIGEM → nós.
 *
 * O que estes testes protegem é dinheiro, e em três frentes:
 * 1. pedido pago no portal sem linha nossa NÃO passa despercebido (foi o buraco: a primeira
 *    varredura real, em 2026-08-29, achou 4 pedidos e R$ 30,48 que ninguém sabia que existiam);
 * 2. pedido nosso que perdeu o protocolo é RECASADO, e não confundido com órfão;
 * 3. protocolar de novo o que já existe na origem é RECUSADO — o emolumento não estorna.
 */
function listagemFake(array $pedidos): array
{
    return ['estado' => 'SUCESSO', 'total' => count($pedidos), 'pedidos' => $pedidos];
}

function linhaOrigem(array $sobrescreve = []): array
{
    return array_merge([
        'pesquisaId' => 1,
        'slug' => 'a885bf92-0000-0000-0000-000000000001',
        'protocolo' => 'PB260800060888',
        'status' => 'Respondido',
        'documento' => '44227304873',
        'nome' => 'ALVO DE TESTE',
        'ocorrencia' => true,
        'valor' => 7.62,
        'pedidoEm' => '2026-08-19 04:20:31',
        'modificadoEm' => '2026-08-19 04:22:00',
    ], $sobrescreve);
}

/** Cliente do RPA com a listagem fixa — nenhuma chamada real ao portal. */
function rpaComListagem(array $pedidos): void
{
    test()->mock(RpaClient::class, function ($mock) use ($pedidos) {
        $mock->shouldReceive('configurado')->andReturn(true);
        $mock->shouldReceive('listagem')->andReturn(listagemFake($pedidos));
    });
}

it('acha o pedido pago na origem que não tem linha nossa', function () {
    Notification::fake();
    User::factory()->create(['is_admin' => true]);

    rpaComListagem([linhaOrigem()]);

    $resumo = app(ReconciliacaoPesquisaPrevia::class)->varrer(90, aplicar: true);

    expect($resumo['orfaos'])->toHaveCount(1)
        ->and($resumo['orfaos'][0]['protocolo'])->toBe('PB260800060888')
        ->and($resumo['orfaos'][0]['valor'])->toBe(7.62)
        ->and($resumo['casados'])->toBe(0)
        ->and($resumo['adotados'])->toBe([]);

    // 🔴 O aviso é o produto: `user_id` é NOT NULL e adivinhar o dono poria um débito na conta de
    // alguém que não pediu. A máquina escala; quem decide é humano.
    Notification::assertSentTo(User::where('is_admin', true)->get(), PesquisaPreviaOrfaAdmin::class);
});

it('não avisa nada quando toda linha da origem já é conhecida', function () {
    Notification::fake();
    $user = User::factory()->create(['is_admin' => true]);

    PesquisaPreviaPedido::create([
        'user_id' => $user->id, 'documento' => '44227304873', 'uf' => 'SP',
        'finalidade' => 2, 'estado' => PesquisaPreviaPedido::RESPONDIDO,
        'protocolo' => 'PB260800060888', 'tentativas' => 0,
    ]);

    rpaComListagem([linhaOrigem()]);

    $resumo = app(ReconciliacaoPesquisaPrevia::class)->varrer(90, aplicar: true);

    expect($resumo['casados'])->toBe(1)
        ->and($resumo['orfaos'])->toBe([]);

    Notification::assertNothingSent();
});

it('recasa o pedido nosso que perdeu o protocolo, em vez de chamá-lo de órfão', function () {
    Notification::fake();
    $user = User::factory()->create(['is_admin' => true]);

    // O caso real: `criar` saiu no portal e a gravação do protocolo morreu no caminho. A linha
    // existe, o dinheiro é nosso, e só falta o vínculo.
    $pedido = PesquisaPreviaPedido::create([
        'user_id' => $user->id, 'documento' => '44227304873', 'uf' => 'SP',
        'finalidade' => 2, 'estado' => PesquisaPreviaPedido::ENFILEIRADO,
        'protocolo' => null, 'tentativas' => 0,
        'created_at' => '2026-08-19 04:00:00', 'updated_at' => '2026-08-19 04:00:00',
    ]);

    rpaComListagem([linhaOrigem()]);

    $resumo = app(ReconciliacaoPesquisaPrevia::class)->varrer(90, aplicar: true);

    expect($resumo['adotados'])->toHaveCount(1)
        ->and($resumo['orfaos'])->toBe([])
        ->and($pedido->fresh()->protocolo)->toBe('PB260800060888')
        ->and($pedido->fresh()->pesquisa_slug)->toBe('a885bf92-0000-0000-0000-000000000001');

    Notification::assertNothingSent();
});

it('o ensaio não escreve nem avisa', function () {
    Notification::fake();
    $user = User::factory()->create(['is_admin' => true]);

    $pedido = PesquisaPreviaPedido::create([
        'user_id' => $user->id, 'documento' => '44227304873', 'uf' => 'SP',
        'finalidade' => 2, 'estado' => PesquisaPreviaPedido::ENFILEIRADO,
        'protocolo' => null, 'tentativas' => 0,
        'created_at' => '2026-08-19 04:00:00', 'updated_at' => '2026-08-19 04:00:00',
    ]);

    rpaComListagem([linhaOrigem(), linhaOrigem(['protocolo' => 'PB999', 'documento' => '11144477735'])]);

    $resumo = app(ReconciliacaoPesquisaPrevia::class)->varrer(90, aplicar: false);

    expect($resumo['adotados'])->toHaveCount(1)
        ->and($resumo['orfaos'])->toHaveCount(1)
        // Ensaio RELATA e não grava — a passada que mexe em dinheiro se lê antes de rodar.
        ->and($pedido->fresh()->protocolo)->toBeNull();

    Notification::assertNothingSent();
});

it('origem fora do ar não vira "nada encontrado"', function () {
    // 🔴 Falso "nada consta" com o sinal trocado: relatar "0 órfãos" a partir de uma leitura que
    // não aconteceu diria que está tudo certo justamente quando não se sabe.
    test()->mock(RpaClient::class, function ($mock) {
        $mock->shouldReceive('configurado')->andReturn(true);
        $mock->shouldReceive('listagem')->andReturn([
            'estado' => 'FALHA', 'codigo' => 'RPA_INALCANCAVEL', 'mensagem' => 'container fora',
        ]);
    });

    $resumo = app(ReconciliacaoPesquisaPrevia::class)->varrer(90, aplicar: true);

    expect($resumo['erro'])->toBe('container fora')
        ->and($resumo['orfaos'])->toBe([])
        ->and($resumo['lidos'])->toBe(0);
});

/*
|--------------------------------------------------------------------------
| A trava anti-duplicata
|--------------------------------------------------------------------------
*/

it('recusa protocolar quando o portal já tem pedido vivo para o mesmo documento', function () {
    config(['rpa.onr.permitir_protocolo' => true]);
    $user = User::factory()->create();

    rpaComListagem([linhaOrigem(['status' => 'Aguardando pagamento'])]);

    $pedido = PesquisaPreviaPedido::create([
        'user_id' => $user->id, 'documento' => '44227304873', 'uf' => 'SP',
        'finalidade' => 2, 'estado' => PesquisaPreviaPedido::ENFILEIRADO,
        'valor_orcado' => 7.62, 'conta' => 'principal', 'tentativas' => 0,
    ]);

    // Saldo e disjuntor liberados: o que tem de barrar aqui é a duplicata, e só ela.
    $this->mock(\App\Services\Rpa\RpaDisponibilidade::class, fn ($m) => $m->shouldReceive('disponivel')->andReturn(true));
    $this->mock(\App\Services\Rpa\SaldoOnr::class, fn ($m) => $m->shouldReceive('disponivel')->andReturn(500.0));

    $veredito = app(PesquisaPreviaService::class)->podeProtocolar($pedido);

    expect($veredito['pode'])->toBeFalse()
        ->and($veredito['codigo'])->toBe('DUPLICATA_NA_ORIGEM')
        ->and($veredito['motivo'])->toContain('PB260800060888');
});

it('o próprio pedido em curso não conta como duplicata de si mesmo', function () {
    config(['rpa.onr.permitir_protocolo' => true]);
    $user = User::factory()->create();

    rpaComListagem([linhaOrigem(['status' => 'Aguardando pagamento'])]);

    // Fluxo normal: `criar` já pôs o pedido na origem, e `pagar` vem depois. Sem esta guarda o
    // próprio protocolo recém-criado bloquearia o pagamento dele.
    $pedido = PesquisaPreviaPedido::create([
        'user_id' => $user->id, 'documento' => '44227304873', 'uf' => 'SP',
        'finalidade' => 2, 'estado' => PesquisaPreviaPedido::CRIADO,
        'protocolo' => 'PB260800060888',
        'valor_orcado' => 7.62, 'conta' => 'principal', 'tentativas' => 0,
    ]);

    $this->mock(\App\Services\Rpa\RpaDisponibilidade::class, fn ($m) => $m->shouldReceive('disponivel')->andReturn(true));
    $this->mock(\App\Services\Rpa\SaldoOnr::class, fn ($m) => $m->shouldReceive('disponivel')->andReturn(500.0));

    expect(app(PesquisaPreviaService::class)->podeProtocolar($pedido)['pode'])->toBeTrue();
});

it('pedido nosso de OUTRA UF não bloqueia o mesmo documento', function () {
    // 🔴 Caio (lotes 1262-1264, 04/12/2026) e Marvin (pedidos 44-50, 07/12/2026): BA passou e SE,
    // SP e RJ do mesmo CNPJ foram recusados pelo protocolo da BA. A listagem não traz a UF, mas o
    // protocolo é nosso: a UF dele está na nossa linha.
    $user = User::factory()->create();
    PesquisaPreviaPedido::create([
        'user_id' => $user->id, 'documento' => '44227304873', 'uf' => 'BA',
        'finalidade' => 2, 'estado' => PesquisaPreviaPedido::RESPONDIDO,
        'protocolo' => 'PB260800060888', 'valor_orcado' => 39.58, 'conta' => 'principal', 'tentativas' => 1,
    ]);

    rpaComListagem([linhaOrigem(['status' => 'Respondido'])]);

    expect(app(ReconciliacaoPesquisaPrevia::class)->duplicataNaOrigem('44227304873', 'SE'))->toBeNull();
});

it('pedido nosso da MESMA UF continua bloqueando', function () {
    $user = User::factory()->create();
    PesquisaPreviaPedido::create([
        'user_id' => $user->id, 'documento' => '44227304873', 'uf' => 'SP',
        'finalidade' => 2, 'estado' => PesquisaPreviaPedido::PAGO,
        'protocolo' => 'PB260800060888', 'valor_orcado' => 7.62, 'conta' => 'principal', 'tentativas' => 1,
    ]);

    rpaComListagem([linhaOrigem(['status' => 'Processando'])]);

    $bloqueio = app(ReconciliacaoPesquisaPrevia::class)->duplicataNaOrigem('44227304873', 'SP');

    expect($bloqueio)->not->toBeNull()
        ->and($bloqueio['protocolo'])->toBe('PB260800060888');
});

it('protocolo que não é nosso bloqueia qualquer UF, porque a UF dele é desconhecida', function () {
    // O caso caro que a trava protege: linha nossa sumida ou pedido feito por outro caminho.
    rpaComListagem([linhaOrigem(['status' => 'Respondido'])]);

    expect(app(ReconciliacaoPesquisaPrevia::class)->duplicataNaOrigem('44227304873', 'SE'))->not->toBeNull();
});

it('pedido cancelado na origem não bloqueia um pedido novo', function () {
    // Bloquear por pedido morto seria recusar venda legítima — o outro jeito de errar.
    rpaComListagem([linhaOrigem(['status' => 'Cancelado'])]);

    expect(app(ReconciliacaoPesquisaPrevia::class)->duplicataNaOrigem('44227304873', 'SP'))->toBeNull();
});

it('não bloqueia venda quando a listagem falha', function () {
    // A trava existe para impedir o SEGUNDO pagamento. Transformar "o portal não respondeu" em
    // "não vendemos" derrubaria a fonte toda vez que a origem espirrasse — quem cuida disso é o
    // disjuntor de `RpaDisponibilidade`, com o critério dele.
    test()->mock(RpaClient::class, function ($mock) {
        $mock->shouldReceive('configurado')->andReturn(true);
        $mock->shouldReceive('listagem')->andReturn(['estado' => 'FALHA', 'mensagem' => 'timeout']);
    });

    expect(app(ReconciliacaoPesquisaPrevia::class)->duplicataNaOrigem('44227304873', 'SP'))->toBeNull();
});

it('órfão já reconhecido não avisa de novo, mas continua no relatório', function () {
    // 🔴 O sweep roda todo dia às 06:40. Sem este corte, os quatro pedidos baixados como custo de
    // desenvolvimento em 2026-08-30 disparariam e-mail e Telegram para sempre — e o órfão de
    // verdade chegaria no meio de um ruído que ninguém abre mais.
    Notification::fake();
    User::factory()->create(['is_admin' => true]);

    config(['rpa.onr.orfaos_reconhecidos' => [
        'PB260800060888' => 'Smoke de 19/08: custo de desenvolvimento',
    ]]);

    rpaComListagem([linhaOrigem()]);

    $resumo = app(ReconciliacaoPesquisaPrevia::class)->varrer(90, aplicar: true);

    // ⚠️ Continua NO RELATÓRIO, com o motivo ao lado: silenciar o aviso não pode apagar o dinheiro.
    expect($resumo['orfaos'])->toHaveCount(1)
        ->and($resumo['orfaos'][0]['reconhecido'])->toBe('Smoke de 19/08: custo de desenvolvimento')
        ->and($resumo['orfaos_novos'])->toBe([]);

    Notification::assertNothingSent();
});

it('órfão NOVO ao lado de um reconhecido ainda avisa', function () {
    // O risco do silenciamento é justamente este: uma lista de exceções que engole o caso novo.
    Notification::fake();
    User::factory()->create(['is_admin' => true]);

    config(['rpa.onr.orfaos_reconhecidos' => [
        'PB260800060888' => 'Smoke de 19/08: custo de desenvolvimento',
    ]]);

    rpaComListagem([
        linhaOrigem(),
        linhaOrigem(['protocolo' => 'PB999NOVO', 'documento' => '11144477735', 'valor' => 122.39]),
    ]);

    $resumo = app(ReconciliacaoPesquisaPrevia::class)->varrer(90, aplicar: true);

    expect($resumo['orfaos'])->toHaveCount(2)
        ->and($resumo['orfaos_novos'])->toHaveCount(1)
        ->and($resumo['orfaos_novos'][0]['protocolo'])->toBe('PB999NOVO');

    Notification::assertSentTo(User::where('is_admin', true)->get(), PesquisaPreviaOrfaAdmin::class);
});
