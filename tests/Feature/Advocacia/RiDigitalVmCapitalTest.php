<?php

use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\MatriculaOnrPedidoService;
use App\Services\Provedores\RegistroCustoProvedor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * O formulário da visualização do RI Digital escreve as CAPITAIS com sufixo: "SÃO PAULO - CAPITAL".
 * O catálogo de municípios (`CotacaoRiDigital`) tira o sufixo para o cliente, e o robô casa a cidade
 * por igualdade — então "SÃO PAULO" chegava ao nó e voltava `matches=0`. Caso real: lote #1176
 * (25/11/2026, matrícula 100040 do 18º RI de São Paulo), medido em produção no preparo gratuito:
 * "SÃO PAULO" falha, "SÃO PAULO - CAPITAL" chega à confirmação com o mesmo emolumento.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config(['rpa.token' => 'test', 'rpa.onr.base_url' => 'http://rpa-onr:3000',
        'consultas.registradores.direta.protocolo.matricula' => true]);
    [$this->lote, $this->participante, $this->user] = montarLoteParticipante();
    app(RegistroCustoProvedor::class)->contexto('consulta', $this->lote);
    $this->alvo = ['uf' => 'SP', 'municipio' => 'SÃO PAULO', 'cartorio' => '18', 'matricula' => '100040',
        'finalidade' => '2', 'user_id' => $this->user, 'referencia_tipo' => 'participante',
        'referencia_id' => $this->participante, 'documento' => '43776517000180',
        'preco' => ['emolumento' => 22.95, 'total' => 53.43]];
});

afterEach(fn () => app(RegistroCustoProvedor::class)->esquecerContexto());

/** O nó só conhece a cidade pelo nome do formulário; qualquer outro nome volta `matches=0`. */
function fakeVmFormularioComCapital(string $nomeNoFormulario): void
{
    Http::fake(function ($r) use ($nomeNoFormulario) {
        if (str_ends_with($r->url(), '/preparar')) {
            return $r['municipio'] === $nomeNoFormulario
                ? Http::response(['estado' => 'SUCESSO', 'pedido_permitido' => true, 'emolumento' => 22.95, 'saldo' => 500.0, 'captcha' => null])
                : Http::response(['estado' => 'FALHA', 'codigo' => 'DESCONHECIDO', 'mensagem' => 'LAYOUT_DESCONHECIDO: cidade/formulário '
                    .'(matches=0, btnGerar=true, url=https://ridigital.org.br/VisualizarMatricula/frmSolicitacaoMatricula.aspx?UF=26)',
                    'recuperavel' => false, 'contexto' => []], 500);
        }

        return Http::response(['estado' => 'PROTOCOLADO', 'protocolo' => 'VM031239929', 'emolumento_debitado' => 22.95]);
    });
}

it('capital sem sufixo: repete o preparo com " - CAPITAL" e pede com o nome do formulário', function () {
    fakeVmFormularioComCapital('SÃO PAULO - CAPITAL');

    expect(app(MatriculaOnrPedidoService::class)->pedir($this->alvo)->status)->toBe('sucesso');

    $enviados = Http::recorded()->map(fn ($par) => [basename($par[0]->url()), $par[0]['municipio']])->all();
    expect($enviados)->toBe([
        ['preparar', 'SÃO PAULO'],
        ['preparar', 'SÃO PAULO - CAPITAL'],
        ['pedido', 'SÃO PAULO - CAPITAL'],
    ]);
});

it('cidade que não existe nem com sufixo: recusa com uma única repetição, sem pedido', function () {
    fakeVmFormularioComCapital('OUTRA CIDADE');

    $r = app(MatriculaOnrPedidoService::class)->pedir($this->alvo);

    expect($r->status)->toBe('fatal')->and($r->billable)->toBeFalse()
        ->and(CertidaoPedido::sole()->erro)->toBe('A preparação ou a cotação do ONR não foi confirmada. Nenhum pedido foi enviado.');
    Http::assertSentCount(2);
});

it('nome que já veio com o sufixo não ganha outro', function () {
    fakeVmFormularioComCapital('OUTRA CIDADE');

    app(MatriculaOnrPedidoService::class)->pedir(['municipio' => 'São Paulo - Capital'] + $this->alvo);

    Http::assertSentCount(1);
});

it('outra falha do preparo não dispara a repetição', function () {
    Http::fake(fn () => Http::response(['estado' => 'FALHA', 'codigo' => 'DESCONHECIDO',
        'mensagem' => 'TIMEOUT no preparo gratuito GET /VisualizarMatricula/frmSolicitacaoMatricula.aspx', 'recuperavel' => false], 500));

    app(MatriculaOnrPedidoService::class)->pedir($this->alvo);

    Http::assertSentCount(1);
});
