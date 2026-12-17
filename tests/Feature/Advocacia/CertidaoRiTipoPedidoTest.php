<?php

use App\Jobs\AndarCertidaoRiTipoJob;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\ProvedorCusto;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido as T;
use App\Services\Consultas\Providers\RpaRiDigitalCertidaoProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config([
        'consultas.registradores.certidoes_tipo.habilitado' => true,
        'consultas.registradores.certidoes_tipo.somente_admin' => false,
        'consultas.registradores.certidoes_tipo.limite_pedidos' => -1,
        // A trava padrão do código. O app-test herda o `.env` de produção, que abriu as três em 05/12/2026.
        'consultas.registradores.certidoes_tipo.fechadas' => ['registradores_certidao_quesitos', 'registradores_certidao_negativa_penhor', 'registradores_certidao_usucapiao'],
    ]);
});

function ctDono(float $saldo = 500.0, bool $admin = false): User
{
    $u = User::factory()->create(['credits' => $saldo, 'cnpj' => '19131243000197', 'cpf' => null, 'is_admin' => $admin]);
    SaldoTransacao::create(['user_id' => $u->id, 'type' => 'purchase', 'amount' => $saldo, 'balance_after' => $saldo]);

    return $u;
}

function ctDados(array $mais = []): array
{
    return $mais + ['produto' => 'registradores_certidao_onus', 'uf' => 'sp', 'municipio' => 'São Paulo', 'cartorio' => 1,
        'pedido_por' => '4', 'campos' => ['matricula' => '019.097']];
}

function ctPreparo(float $emolumento = 57.57, array $mais = []): array
{
    return $mais + ['estado' => 'SUCESSO', 'modo' => 'tabelado', 'emolumento' => $emolumento, 'prazo' => '5 Dia(s) útel(eis)',
        'saldo' => 200.0, 'credito_disponivel' => true, 'cns' => '111450'];
}

function ctCotada(User $u, array $dados = []): CertidaoPedido
{
    $p = app(T::class)->pedirCotacao($u, ctDados($dados));
    app(T::class)->registrarCotacao($p, ctPreparo());

    return $p->fresh();
}

function ctDebitos(User $u): float
{
    return (float) SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_lote')->sum('amount');
}

function ctConfirmado(User $u, array $dados = []): CertidaoPedido
{
    $p = ctCotada($u, $dados);

    return app(T::class)->confirmar($p, $u, $p->correlacao['versao'])->fresh();
}

it('recusa sem criar pedido', function (Closure $ajuste, array $dados) {
    $u = ctDono();
    $ajuste($u);
    expect(fn () => app(T::class)->pedirCotacao($u, ctDados($dados)))->toThrow(ValidationException::class)
        ->and(CertidaoPedido::whereIn('tipo', T::tipos())->count())->toBe(0);
})->with([
    'portão fechado' => [function () {
        config(['consultas.registradores.certidoes_tipo.habilitado' => false]);
    }, []],
    'só admin' => [function () {
        config(['consultas.registradores.certidoes_tipo.somente_admin' => true]);
    }, []],
    'sem depósito' => [function (User $u) {
        config(['advocacia.fontes_exigem_deposito' => ['registradores_certidao_onus']]);
        SaldoTransacao::where('user_id', $u->id)->delete();
    }, []],
    'produto inexistente' => [fn () => null, ['produto' => 'registradores_certidao']],
    'forma de pedir que o produto não tem' => [fn () => null, ['pedido_por' => '6', 'campos' => ['nome' => 'X', 'documento' => '52998224725']]],
    'campo estranho' => [fn () => null, ['campos' => ['matricula' => '19097', 'hdnTags' => '1']]],
    'cidade fora do rol' => [fn () => null, ['municipio' => 'Cidade Que Não Existe']],
    'cartório fora do rol' => [fn () => null, ['cartorio' => 19]],
    'finalidade inválida' => [fn () => null, ['finalidade' => '9']],
]);

it('pedir cotação não cobra, alvo é a empresa própria e despacha a cotação', function () {
    $u = ctDono();
    $p = app(T::class)->pedirCotacao($u, ctDados());

    expect($p->estado)->toBe(T::COTANDO)->and($p->tipo)->toBe('registradores_certidao_onus')->and($p->alvo_tipo)->toBe('cliente')
        ->and($p->cliente_id)->not->toBeNull()->and($p->alvo_documento)->toBe('19131243000197')
        ->and($p->alvo_contexto)->toMatchArray(['uf' => 'SP', 'municipio' => 'SÃO PAULO', 'cartorio' => 1, 'pedido_por' => '4',
            'campos' => ['matricula' => '19097'], 'finalidade' => '2', 'matricula' => '19097'])
        ->and(ConsultaLote::where('user_id', $u->id)->count())->toBe(0)->and(ctDebitos($u))->toBe(0.0);
    Queue::assertPushed(AndarCertidaoRiTipoJob::class, fn ($j) => $j->pedidoId === $p->id && $j->passo === 'cotar');
    expect(app(T::class)->pedirCotacao($u, ctDados(['campos' => ['matricula' => '19097']]))->id)->toBe($p->id);
});

it('certidões por tipo usam a taxa do Gratuito nos planos de investigação', function (string $plano, array $dados) {
    $u = usuarioNoPlano($plano);
    $u->forceFill(['cnpj' => '19131243000197', 'cpf' => null])->save();
    $preco = ctCotada($u, $dados)->alvo_contexto['preco'];

    expect($preco)->toMatchArray(['emolumento' => 57.57, 'taxa_servico' => 39.90, 'total' => 97.47]);
})->with([
    'ônus' => ['investigacao_50', []],
    'condomínio' => ['investigacao_100', ['produto' => 'registradores_certidao_condominio', 'pedido_por' => '12', 'campos' => ['condominio' => 'Condomínio Teste']]],
    'propriedade' => ['investigacao_ilimitado', ['produto' => 'registradores_certidao_propriedade', 'pedido_por' => '6',
        'campos' => ['tipo_pessoa' => 'PF', 'nome' => 'Pessoa Teste', 'documento' => '52998224725']]],
    'Livro 3' => ['investigacao_ilimitado', ['produto' => 'registradores_certidao_livro3_garantias', 'pedido_por' => '11', 'campos' => ['registro' => '12345']]],
]);

it('cotação tabelada fixa o preço com a taxa do inteiro teor e o prazo', function () {
    $p = ctCotada(ctDono());
    expect($p->estado)->toBe(T::COTADA)
        ->and($p->alvo_contexto['preco']['emolumento'])->toBe(57.57)
        ->and($p->alvo_contexto['preco']['taxa_servico'])->toBe(39.9)
        ->and($p->alvo_contexto['preco']['total'])->toBe(97.47)
        ->and($p->alvo_contexto['prazo_minutos'])->toBeGreaterThan(0)
        ->and(T::prazoTexto('4 Hora(s) útel(eis)'))->toBe('em até 4 horas úteis')
        ->and(T::prazoTexto('5 Dia(s) útel(eis)'))->toBe('em até 5 dias úteis');
});

it('cotação fora do modo tabelado não vale', function () {
    $p = app(T::class)->pedirCotacao(ctDono(), ctDados());
    expect(fn () => app(T::class)->registrarCotacao($p, ctPreparo(0, ['modo' => 'orcamento'])))->toThrow(RuntimeException::class)
        ->and($p->fresh()->estado)->toBe(T::COTANDO);
});

it('confirmar debita uma vez, abre lote concluído e despacha o envio', function () {
    $u = ctDono();
    $p = ctCotada($u);
    $a = app(T::class)->confirmar($p, $u, $p->correlacao['versao']);
    $b = app(T::class)->confirmar($p->fresh(), $u, $p->correlacao['versao']);

    $lote = ConsultaLote::find($a->consulta_lote_id);
    expect($a->estado)->toBe(T::ENVIANDO)->and($a->correlacao['ctipo_fase'])->toBe('preparacao')->and($b->id)->toBe($a->id)
        ->and(ctDebitos($u))->toBe(-97.47)
        ->and($lote->status)->toBe(ConsultaLote::STATUS_CONCLUIDO)->and($lote->fontes_selecionadas)->toBe(['registradores_certidao_onus'])
        ->and(ConsultaResultado::where('consulta_lote_id', $lote->id)->first()->resultado_dados['registradores_certidao_onus']['status_consulta'])->toBe('ENVIANDO');
    Queue::assertPushed(AndarCertidaoRiTipoJob::class, fn ($j) => $j->pedidoId === $p->id && $j->passo === 'enviar');
});

it('confirmar recusa sem debitar', function (Closure $ajuste) {
    $u = ctDono();
    $p = ctCotada($u);
    $versao = $ajuste($this, $u) ?? $p->correlacao['versao'];
    expect(fn () => app(T::class)->confirmar($p->fresh(), $u, $versao))->toThrow(ValidationException::class)
        ->and(ctDebitos($u))->toBe(0.0)->and($p->fresh()->estado)->toBe(T::COTADA);
})->with([
    'versão velha' => [fn () => '00000000-0000-4000-8000-000000000000'],
    'cotação vencida' => [function ($t) {
        $t->travel(61)->minutes();
    }],
    'saldo insuficiente' => [function ($t, User $u) {
        $u->update(['credits' => 10]);
    }],
    'portão fechado depois' => [function () {
        config(['consultas.registradores.certidoes_tipo.habilitado' => false]);
    }],
]);

// Felipe, 03/12/2026: "o sistema não pode travar por 1 pedido". A vaga é do envio ainda sem protocolo,
// que leva minutos; a emissão no cartório, que leva dias, não segura ninguém.
it('o modo vigiado conta só o envio TRAVADO sem protocolo: emissão não trava o próximo cliente', function () {
    config(['consultas.registradores.certidoes_tipo.limite_pedidos' => 1, 'consultas.registradores.certidoes_tipo.travado_minutos' => 30]);
    $u = ctDono();
    $a = ctConfirmado($u);
    // Desde 07/12/2026 só envio parado conta (fila normal do robô não é pane): o de A parou há 31 min.
    $c = (array) $a->fresh()->correlacao;
    $c['confirmado_em'] = now()->subMinutes(31)->toIso8601String();
    $a->fresh()->update(['correlacao' => $c]);
    $a = $a->fresh();
    $b = ctCotada($u, ['cartorio' => 2]);
    expect(fn () => app(T::class)->confirmar($b, $u, $b->correlacao['versao']))->toThrow(ValidationException::class)
        ->and(ctDebitos($u))->toBe(-97.47);

    app(T::class)->registrarProtocolo($a, 'P26120100001D');
    app(T::class)->confirmar($b->fresh(), $u, $b->correlacao['versao']);
    expect($b->fresh()->estado)->toBe(T::ENVIANDO)->and(ctDebitos($u))->toBe(-194.94);
});

it('protocolo entrega o pedido à conferência do inteiro teor, uma vez, com o custo', function () {
    $p = ctConfirmado(ctDono());
    app(T::class)->registrarProtocolo($p, 'P26120100001D', 140.0);
    app(T::class)->registrarProtocolo($p->fresh(), 'P26120100001D');

    $p = $p->fresh();
    expect($p->estado)->toBe(CertidaoPedido::SOLICITADA)->and($p->slug_obter)->toBe(RpaRiDigitalCertidaoProvider::SLUG_CONFERIR)
        ->and($p->correlacao['numero_pedido'])->toBe('P26120100001D')->and($p->proxima_verificacao_em)->not->toBeNull()
        ->and(ProvedorCusto::where('fonte_chave', 'registradores_certidao_onus')->count())->toBe(1)
        ->and(ConsultaResultado::where('consulta_lote_id', $p->consulta_lote_id)->first()->resultado_dados['registradores_certidao_onus']['mensagem'])
        ->toContain('P26120100001D')->toContain('em até 5 dias úteis')
        ->and(fn () => app(T::class)->registrarProtocolo($p, 'P26120100009D'))->toThrow(LogicException::class)
        ->and(fn () => app(T::class)->registrarProtocolo($p, '123456'))->toThrow(LogicException::class)
        ->and(CertidaoPedido::vencidos()->count())->toBe(0); // 30 s depois entra no sweep genérico
});

it('o mesmo protocolo não serve a dois pedidos', function () {
    $u = ctDono();
    $a = ctConfirmado($u);
    $b = ctConfirmado($u, ['cartorio' => 2]);
    app(T::class)->registrarProtocolo($a, 'P26120100001D');
    expect(fn () => app(T::class)->registrarProtocolo($b->fresh(), 'P26120100001D'))->toThrow(LogicException::class);
});

it('estorno: uma vez, nunca com protocolo, e em envio só com prova', function () {
    $u = ctDono();
    $p = ctConfirmado($u);
    expect(app(T::class)->estornarSemAto($p, 'x'))->toBeTrue()->and(app(T::class)->estornarSemAto($p->fresh(), 'x'))->toBeFalse()
        ->and($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)
        ->and(SaldoTransacao::where('user_id', $u->id)->where('type', 'consulta_refund')->sum('amount'))->toEqual(97.47);

    $q = ctConfirmado($u, ['cartorio' => 2]);
    $q->update(['correlacao' => array_replace($q->correlacao, ['ctipo_fase' => 'envio'])]);
    expect(app(T::class)->estornarSemAto($q->fresh(), 'captcha'))->toBeFalse()
        ->and(app(T::class)->estornarSemAto($q->fresh(), 'NAO_ENVIADO', comProva: true))->toBeTrue();

    $r = ctConfirmado($u, ['cartorio' => 3]);
    app(T::class)->registrarProtocolo($r, 'P26120100002D');
    expect(app(T::class)->estornarSemAto($r->fresh(), 'tarde', comProva: true))->toBeFalse();
});

it('a mesma certidão com protocolo há menos de 10 dias não é pedida de novo', function () {
    $u = ctDono();
    $p = ctConfirmado($u);
    app(T::class)->registrarProtocolo($p, 'P26120100001D');
    $this->travel(3)->days();
    expect(fn () => app(T::class)->pedirCotacao($u, ctDados()))->toThrow(ValidationException::class, 'já pediu esta certidão');
    // Entregue: depois de 10 dias pode pedir de novo (ainda em emissão, nunca; ver CertidaoRiTipoRevisaoTest).
    $p->fresh()->update(['estado' => CertidaoPedido::BAIXADA]);
    $this->travel(8)->days();
    expect(app(T::class)->pedirCotacao($u, ctDados())->estado)->toBe(T::COTANDO);
});

it('cancelar só antes do débito; conferência humana trava o estorno e tem saída', function () {
    $u = ctDono();
    $p = ctCotada($u);
    app(T::class)->cancelar($p);
    expect($p->fresh()->estado)->toBe(T::CANCELADA);

    $q = ctConfirmado($u, ['cartorio' => 2]);
    expect(fn () => app(T::class)->cancelar($q))->toThrow(ValidationException::class);
    expect(app(T::class)->marcarConferenciaHumana($q, 'AMBIGUO'))->toBeTrue()
        ->and(app(T::class)->estornarSemAto($q->fresh(), 'x', comProva: true))->toBeFalse()
        ->and(app(T::class)->resolverConferencia($q->fresh(), 'P26120100003D'))->toBeTrue()
        ->and($q->fresh()->estado)->toBe(CertidaoPedido::SOLICITADA);
});

it('quesitos e negativa de penhor nascem fechados: card em breve, fora da tela e sem cotação', function () {
    $u = ctDono();
    foreach (['registradores_certidao_quesitos', 'registradores_certidao_negativa_penhor'] as $chave) {
        expect(\App\Support\Onr\CertidoesRiTipo::aberta($chave))->toBeFalse()
            ->and(app(\App\Services\Consultas\FonteRegistry::class)->get($chave)?->pronta())->toBeFalse();
    }
    expect(\App\Support\Onr\CertidoesRiTipo::aberta('registradores_certidao_onus'))->toBeTrue();
    expect(fn () => app(T::class)->pedirCotacao($u, ctDados(['produto' => 'registradores_certidao_negativa_penhor', 'pedido_por' => '11', 'campos' => ['registro' => '77']])))
        ->toThrow(ValidationException::class);
    expect(CertidaoPedido::count())->toBe(0);
    $this->actingAs($u)->get('/app/consultas/certidoes-imovel')->assertOk()
        ->assertDontSee('Certidão por quesitos')->assertDontSee('Certidão negativa de penhor');
});

it('aberta pela trava, a certidão por quesitos exige as perguntas e as leva ao robô', function () {
    config(['consultas.registradores.certidoes_tipo.fechadas' => []]);
    $u = ctDono();
    $q = 'Constam ônus reais sobre o imóvel?';
    expect(\App\Support\Onr\CertidoesRiTipo::validar('registradores_certidao_quesitos', '4', ['matricula' => '19097']))->toBeNull()
        ->and(\App\Support\Onr\CertidoesRiTipo::validar('registradores_certidao_quesitos', '4', ['matricula' => '19097', 'quesitos' => 'ônus?']))->toBeNull()
        ->and(\App\Support\Onr\CertidoesRiTipo::validar('registradores_certidao_quesitos', '4', ['matricula' => '19097', 'quesitos' => 'Há <b>ônus</b> aqui?']))->toBeNull()
        ->and(\App\Support\Onr\CertidoesRiTipo::validar('registradores_certidao_quesitos', '4', ['matricula' => '19097', 'quesitos' => str_repeat('a', 1501)]))->toBeNull()
        ->and(\App\Support\Onr\CertidoesRiTipo::validar('registradores_certidao_quesitos', '4', ['matricula' => '19.097', 'quesitos' => "  Há ônus?\r\nE ações reais?  "]))
        ->toBe(['matricula' => '19097', 'quesitos' => "Há ônus?\nE ações reais?"])
        ->and(\App\Support\Onr\CertidoesRiTipo::pedidosDe('registradores_certidao_quesitos'))->toHaveKeys(['4', '5', '11'])
        ->and(\App\Support\Onr\CertidoesRiTipo::validar('registradores_certidao_negativa_penhor', '6', ['nome' => 'Fulano', 'documento' => '63112970000107']))->toBeNull()
        ->and(\App\Support\Onr\CertidoesRiTipo::validar('registradores_certidao_negativa_penhor', '6', ['nome' => 'Fulano', 'documento' => '529.982.247-25']))
        ->toBe(['nome' => 'FULANO', 'documento' => '52998224725']);
    $p = app(T::class)->pedirCotacao($u, ctDados(['produto' => 'registradores_certidao_quesitos', 'campos' => ['matricula' => '19097', 'quesitos' => $q]]));
    expect($p->tipo)->toBe('registradores_certidao_quesitos')
        ->and(app(\App\Services\Consultas\FonteRegistry::class)->get('registradores_certidao_quesitos')->pronta())->toBeTrue();
    $this->actingAs($u)->get('/app/consultas/certidoes-imovel')->assertOk()->assertSee('Certidão por quesitos');
});

// Desconto por volume no mês (07/12/2026): a certidão por tipo cobra a taxa do inteiro teor na faixa da
// conta, ocupa uma posição no contador do cartório ao confirmar e a libera no estorno.
it('volume: cota na faixa da conta, registra ao confirmar e libera no estorno', function () {
    $u = ctDono();
    $volume = app(\App\Services\Consultas\VolumeMensal::class);
    foreach (range(1, 60) as $i) {
        $volume->registrar($u, \App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO, 'registradores_matricula', "antes:{$i}", null);
    }

    $p = ctConfirmado($u);
    $linha = \App\Models\FranquiaConsumoRegistro::find($p->correlacao['volume_registro_id'] ?? 0);

    // Na tela a faixa de volume não vale desde 08/12/2026 (só na API): taxa Padrão do inteiro teor.
    expect($p->alvo_contexto['preco']['taxa_servico'])->toBe(39.9)
        ->and($linha?->eixo)->toBe(\App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO)
        ->and($linha?->fonte_chave)->toBe('registradores_certidao_onus')
        ->and($linha?->consulta_lote_id)->toBe($p->consulta_lote_id);

    app(T::class)->estornarSemAto($p, 'x');
    expect($linha->fresh()->estornado_em)->not->toBeNull();
});
