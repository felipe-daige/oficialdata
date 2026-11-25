<?php

use App\Models\CertidaoPedido;
use App\Models\User;
use App\Services\Consultas\Cartorio\CertidaoOnrPedidoService;
use App\Services\Consultas\Cartorio\MatriculaOnrPedidoService;
use App\Services\Provedores\RegistroCustoProvedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/*
 * A tela de confirmação do ONR mostrou OUTRO imóvel (município, cartório ou matrícula) e o robô
 * recusou antes do ato. Caso real: lote #1151, 20/11/2026 — o cliente recebeu "A preparação ou a
 * cotação do ONR não foi confirmada", que não diz o que conferir. Nenhum teste aqui chama o robô
 * de verdade: o nó é sempre um Http::fake, e o preparo é a parte gratuita.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Notification::fake();
    config(['rpa.token' => 'test', 'rpa.onr.base_url' => 'http://rpa-onr:3000',
        'consultas.registradores.direta.protocolo.matricula' => true,
        'consultas.registradores.direta.protocolo.certidao' => true,
        'consultas.registradores.direta.certidao.somente_admin' => true,
        'consultas.registradores.direta.certidao.limite_pedidos' => 1]);
    [$this->lote, $this->participante, $this->user] = montarLoteParticipante();
    User::whereKey($this->user)->update(['is_admin' => true]);
    app(RegistroCustoProvedor::class)->contexto('consulta', $this->lote);
    $this->base = ['uf' => 'SC', 'municipio' => 'Palhoça', 'cartorio' => '1', 'matricula' => '8991',
        'finalidade' => '2', 'user_id' => $this->user, 'referencia_tipo' => 'participante',
        'referencia_id' => $this->participante, 'documento' => '19131243000197'];
});

afterEach(fn () => app(RegistroCustoProvedor::class)->esquecerContexto());

/** O preparo responde como o nó responde a uma `FalhaRpa`: HTTP 500 com o JSON de `paraJson()`. */
function fakePreparoImovelDivergente(string $mensagem, array $contexto = []): void
{
    Http::fake(fn () => Http::response(['estado' => 'FALHA', 'codigo' => 'FORMA_INESPERADA',
        'mensagem' => 'LAYOUT_DESCONHECIDO: '.$mensagem, 'recuperavel' => false, 'contexto' => $contexto], 500));
}

it('visualização: o robô nomeia o campo e a mensagem cita só ele', function () {
    fakePreparoImovelDivergente('imóvel divergente (matrícula)', ['divergentes' => ['matrícula'],
        'tela' => ['cidade' => 'PALHOÇA', 'cartorio' => '01º', 'matricula' => '2733891']]);

    $r = app(MatriculaOnrPedidoService::class)->pedir($this->base + ['preco' => ['emolumento' => 23.08, 'total' => 44.00]]);

    expect($r->status)->toBe('fatal')
        ->and(CertidaoPedido::sole()->erro)->toBe('Na confirmação, o cartório mostrou uma matrícula diferente do pedido. '
            .'Confira a matrícula informada e peça de novo. Nenhum pedido foi enviado e nada foi cobrado.');
    Http::assertSentCount(1);
});

// Medido em produção em 21/11/2026, reproduzindo o preparo gratuito do lote #1151 (CPF como
// matrícula em Palhoça): os três rótulos da confirmação voltam VAZIOS — o ONR devolveu o formulário
// e não chegou a mostrar imóvel nenhum. Dizer "mostrou um imóvel diferente" seria falso.
it('visualização: confirmação vazia diz que o cartório não aceitou o imóvel', function () {
    fakePreparoImovelDivergente('imóvel divergente (município, cartório, matrícula)', [
        'divergentes' => ['município', 'cartório', 'matrícula'],
        'tela' => ['cidade' => '', 'cartorio' => '', 'matricula' => '']]);

    app(MatriculaOnrPedidoService::class)->pedir($this->base + ['preco' => ['emolumento' => 23.08, 'total' => 44.00]]);

    expect(CertidaoPedido::sole()->erro)->toBe('O cartório não aceitou os dados do imóvel e não chegou a mostrar a '
        .'confirmação. Confira a matrícula, o cartório e o município informados e peça de novo. Nenhum pedido foi '
        .'enviado e nada foi cobrado.');
});

it('visualização: com o motivo da origem, o cliente lê o motivo do cartório', function () {
    fakePreparoImovelDivergente('imóvel divergente (município, cartório, matrícula)', [
        'divergentes' => ['município', 'cartório', 'matrícula'],
        'tela' => ['cidade' => '', 'cartorio' => '', 'matricula' => ''],
        'motivo_origem' => 'Matrícula não encontrada para o cartório selecionado.',
        'arquivo' => 'recusa-2026-11-21T21-00-00-000Z.html']);

    app(MatriculaOnrPedidoService::class)->pedir($this->base + ['preco' => ['emolumento' => 23.08, 'total' => 44.00]]);

    expect(CertidaoPedido::sole()->erro)->toBe('O cartório recusou os dados do imóvel: Matrícula não encontrada para '
        .'o cartório selecionado. Confira a matrícula, o cartório e o município informados e peça de novo. Nenhum '
        .'pedido foi enviado e nada foi cobrado.');
});

// O motivo REAL do lote #1151 (medido em 21/11/2026): o formulário do ONR lê número com mais de 7
// caracteres como CNM e confere o módulo 97 — o CPF não passa. "CNM inválido!" cru não diz nada a
// quem mandou uma matrícula, então a frase explica.
it('visualização: CNM inválido explica que número longo é lido como CNM', function () {
    fakePreparoImovelDivergente('imóvel divergente (município, cartório, matrícula)', [
        'divergentes' => ['município', 'cartório', 'matrícula'],
        'tela' => ['cidade' => '', 'cartorio' => '', 'matricula' => ''],
        'motivo_origem' => 'CNM inválido!']);

    app(MatriculaOnrPedidoService::class)->pedir($this->base + ['preco' => ['emolumento' => 23.08, 'total' => 44.00]]);

    expect(CertidaoPedido::sole()->erro)->toBe('O cartório recusou o número da matrícula: número longo é lido pelo ONR '
        .'como CNM (Código Nacional de Matrícula), e este não é um CNM válido. Informe o número da matrícula do '
        .'imóvel, como aparece na certidão ou no registro, e peça de novo. Nenhum pedido foi enviado e nada foi cobrado.');
});

it('visualização: dois campos divergentes aparecem juntos', function () {
    fakePreparoImovelDivergente('imóvel divergente (município, cartório)');

    app(MatriculaOnrPedidoService::class)->pedir($this->base + ['preco' => ['emolumento' => 23.08, 'total' => 44.00]]);

    expect(CertidaoPedido::sole()->erro)->toContain('um imóvel diferente do pedido (município e cartório)')
        ->toContain('Confira o município e o cartório informados');
});

it('visualização: robô antigo, sem o campo, recebe a mensagem dos três campos', function () {
    fakePreparoImovelDivergente('imóvel divergente');

    $r = app(MatriculaOnrPedidoService::class)->pedir($this->base + ['preco' => ['emolumento' => 23.08, 'total' => 44.00]]);

    expect($r->status)->toBe('fatal')
        ->and($r->billable)->toBeFalse()
        ->and(CertidaoPedido::sole()->erro)->toContain('matrícula, o cartório e o município')
        ->and(CertidaoPedido::sole()->erro)->toContain('Nenhum pedido foi enviado');
    // Só o preparo saiu: nem pedido, nem nova tentativa.
    Http::assertSentCount(1);
});

it('inteiro teor: matrícula ou cartório divergente diz o que conferir, sem ato', function (string $mensagem, string $esperado) {
    fakePreparoImovelDivergente($mensagem);

    $r = app(CertidaoOnrPedidoService::class)->pedir($this->base + [
        'tipo_certidao' => 'Matricula - Inteiro Teor', 'prazo_minutos' => 240,
        'preco' => ['emolumento' => 57.57, 'total' => 72.56]]);

    expect($r->status)->toBe('fatal')
        ->and($r->billable)->toBeFalse()
        ->and(CertidaoPedido::sole()->erro)->toContain($esperado);
    Http::assertSentCount(1);
})->with([
    ['matrícula divergente', 'Confira a matrícula informada'],
    ['cartório divergente na confirmação', 'Confira o cartório informado'],
]);

it('falha de preparo sem divergência de imóvel mantém a mensagem genérica', function () {
    Http::fake(fn () => Http::response(['estado' => 'FALHA', 'codigo' => 'TIMEOUT', 'mensagem' => 'sem resposta'], 500));

    app(MatriculaOnrPedidoService::class)->pedir($this->base + ['preco' => ['emolumento' => 23.08, 'total' => 44.00]]);

    expect(CertidaoPedido::sole()->erro)->toBe('A preparação ou a cotação do ONR não foi confirmada. Nenhum pedido foi enviado.');
});
