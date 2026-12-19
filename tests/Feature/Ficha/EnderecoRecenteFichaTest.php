<?php

use App\Models\FichaPedido;
use App\Models\User;
use App\Notifications\Ficha\RelatorioFichaProntoNotification;
use App\Services\Ficha\PedidoFichaService;
use App\Support\Ficha\AreaFicha;
use App\Support\Ficha\DocumentosFicha;
use App\Support\Ficha\PedidoTela;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Endereço mais recente na Ficha (17/12/2026): dado pessoal de bureau. O que não pode acontecer: pedir sem conta confirmada ou
 * sem motivo, abrir pelo link sem ser da conta, dizer "atual", mostrar o nome que a base traz ou virar apontamento da pessoa.
 */

function erfConta(string $email = 'ana@exemplo.com', array $s = []): User
{
    $u = User::factory()->create($s + ['origem_cadastro' => 'ficha', 'email' => $email, 'credits' => 0]);
    app(App\Services\Accounts\AccountService::class)->ensureForOwner($u);

    return $u;
}

function erfEndereco(array $s = []): array
{
    return $s + ['situacao' => 'achou', 'principal' => ['rua' => 'Rua das Flores, 120', 'complemento' => 'Ap 31', 'bairro' => 'Jardim Paulista', 'cidade' => 'Sao Paulo/SP', 'cep' => '01409-000', 'visto_em' => '12/11/2026'],
        'outros' => [['rua' => 'Av Brasil, 900', 'complemento' => null, 'bairro' => 'Centro', 'cidade' => 'Santos/SP', 'cep' => '11010-000', 'visto_em' => '20/10/2026']], 'total' => 5, 'antigo' => false,
        'telefones' => [['numero' => '(11) 98888-7777', 'visto_em' => '01/10/2026']], 'nome_confere' => true, 'falecido' => false];
}

function erfPedido(User $u, array $endereco = [], string $status = FichaPedido::PRONTO): FichaPedido
{
    Storage::disk('local')->put('arquivos/1/er.pdf', '%PDF-1.4 endereco');
    $pronto = $status === FichaPedido::PRONTO;

    return FichaPedido::create(['token' => Str::random(40), 'produto' => 'documento-endereco-recente', 'user_id' => $u->id, 'autor_user_id' => $u->id, 'status' => $status, 'valor' => 9.90, 'emolumento' => 0,
        'pago_em' => now(), 'protocolo_oficialdata' => 900, 'arquivo_path' => $pronto ? 'arquivos/1/er.pdf' : null, 'avisado_pronto_em' => $pronto ? now() : null,
        'dados' => ['tipo' => 'documento', 'documento' => 'endereco-recente', 'uf' => '', 'pessoa' => ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'finalidade' => 'Localizar a dona para uma proposta'],
            'motor' => ['resultado' => $pronto ? ['endereco' => erfEndereco($endereco), 'pessoas' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'tipo_pessoa' => 'PF', 'papel' => 'pessoa',
                'origem' => 'informado', 'vinculo' => null, 'consultada' => false, 'fontes' => [], 'processos' => [], 'protestos' => []]]] : []]]]);
}

function erfCorpo(array $s = []): array
{
    return array_replace_recursive(['pessoa' => ['documento' => '111.444.777-35', 'nome' => 'Maria da Silva', 'finalidade' => 'Localizar a dona para uma proposta'], 'aceite_termos' => '1'], $s);
}

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    config(['app.papel' => 'ficha', 'app.ficha_compra' => true, 'app.ficha_endereco_recente' => 'todos', 'app.ficha_motor.url' => 'https://motor.teste', 'app.ficha_motor.token' => 'tok',
        'services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'x']);
    $this->h = 'https://fichadoimovel.com.br';
    $this->pedir = $this->h.'/app/certidoes/endereco-recente/pedir';
    Http::preventStrayRequests();
    $resposta = fn (array $d, int $code = 200) => Http::response(['code' => $code, 'header' => ['price' => 0, 'billable' => false], 'data' => [$d], 'errors' => []], $code);
    Http::fake([
        'motor.teste/v1/relatorios/opcoes' => $resposta(['cidades_iptu' => [], 'precos_por_uf' => [], 'escritura_ufs' => [], 'vigia_ufs' => [],
            'consultas_pessoa' => ['endereco-recente' => array_fill_keys(['SP', 'MG'], ['PF' => 9.90, 'PJ' => 9.90])]]),
        'motor.teste/v1/orcamento/documento/endereco-recente' => $resposta(['nosso' => 9.90, 'emolumento' => 0.0, 'total' => 9.90, 'desconto_sobre' => 9.90, 'piso' => 1.0, 'liberado' => true, 'motivo' => null]),
        'motor.teste/v1/documentos/endereco-recente' => $resposta(['protocolo' => '900', 'status' => 'processando'], 202),
        '*/v3/customers*' => Http::response(['id' => 'cus_f', 'data' => []]),
        '*/v3/payments/*' => Http::response(['id' => 'pay_f', 'payload' => 'PIX', 'encodedImage' => 'x', 'expirationDate' => '2027-01-01 00:00:00']),
        '*/v3/payments' => Http::response(['id' => 'pay_f', 'status' => 'PENDING', 'value' => 5]),
    ]);
});

it('portão fechado só o admin vê; aberto, aparece para todos', function () {
    config(['app.ficha_endereco_recente' => 'admin']);
    $doc = DocumentosFicha::buscar('endereco-recente');

    $this->get($this->h.'/documentos/endereco-recente')->assertNotFound();
    $this->actingAs(erfConta());
    $this->get($this->pedir)->assertNotFound();
    $this->postJson($this->h.'/documentos/endereco-recente/cotar', erfCorpo())->assertNotFound();
    expect(DocumentosFicha::vende($doc))->toBeFalse();

    $this->actingAs(erfConta('admin@exemplo.com', ['is_admin' => true]));
    $this->get($this->pedir)->assertOk();
    $this->get($this->h.'/app/consultas')->assertOk()->assertSee('/app/certidoes/endereco-recente/pedir', false)->assertSee('Fonte: Quod, bureau de crédito');
});

it('na tela Consultas da conta aparece em Da pessoa, com um preço só, e some com o portão fechado', function () {
    $u = erfConta();
    $card = collect(App\Support\Ficha\VitrineConsultas::grupos(array_filter(DocumentosFicha::todos(), fn ($d) => DocumentosFicha::vende($d)))['pessoa']['cards'])->firstWhere('slug', 'endereco-recente');
    expect($card)->toMatchArray(['nome' => 'Endereço mais recente', 'antes' => null, 'valor' => 'R$ 9,90', 'depois' => null, 'logo' => null, 'fe' => false]);
    $html = $this->actingAs($u)->get($this->h.'/app/consultas')->assertOk()->assertSee('/app/certidoes/endereco-recente/pedir', false)
        ->assertSee('Fonte: Quod, bureau de crédito')->assertDontSee('Emitido por: Quod')->getContent();
    expect(substr($html, (int) strpos($html, 'id="resumo-endereco-recente"'), 6000))->toContain('Pedir consulta')->toContain('Consulta nacional.');

    config(['app.ficha_endereco_recente' => 'admin']);
    $this->get($this->h.'/app/consultas')->assertOk()->assertDontSee('/app/certidoes/endereco-recente/pedir', false);
});

it('a página diz de onde vem, que precisa de conta e que sem cadastro também cobra', function () {
    $html = $this->get($this->h.'/documentos/endereco-recente')->assertOk()->assertSee('Endereço mais recente')->assertSee('É preciso entrar na sua conta.')
        ->assertDontSee('Sem criar conta.')->assertSee('é cobrada mesmo assim')->assertSee('não é certidão')->getContent();

    expect($html)->not->toContain('—')->not->toContain('endereço atual');
});

it('sem conta vai entrar e volta ao pedido; a senha certa leva direto', function () {
    $u = erfConta('ana@exemplo.com', ['password' => bcrypt('segredo-123')]);
    $this->get($this->h.'/documentos/endereco-recente/pedir')->assertRedirect($this->h.'/entrar');
    $this->get($this->h.'/entrar')->assertOk()->assertSee('Entre na sua conta para continuar.');
    $this->post($this->h.'/entrar', ['email' => $u->email, 'password' => 'segredo-123'])->assertRedirect($this->pedir);
    // O destino vale uma vez.
    auth()->logout();
    $this->post($this->h.'/entrar', ['email' => $u->email, 'password' => 'segredo-123'])->assertRedirect($this->h.'/app');
});

it('sem conta ou com e-mail sem confirmar não cota nem paga', function () {
    $this->postJson($this->h.'/documentos/endereco-recente/cotar', erfCorpo())->assertForbidden()->assertJsonPath('erro', 'Entre na sua conta para continuar.');
    $comprador = ['comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '529.982.247-25']];
    $this->postJson($this->h.'/documentos/endereco-recente/pagar', erfCorpo($comprador))->assertForbidden();

    $this->actingAs(erfConta('nova@exemplo.com', ['email_verified_at' => null]));
    $this->get($this->pedir)->assertRedirect($this->h.'/app/senha');
    $this->postJson($this->h.'/documentos/endereco-recente/pagar', erfCorpo())->assertForbidden();
    expect(FichaPedido::count())->toBe(0);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/v1/documentos/') || str_contains($r->url(), '/v1/orcamento/'));
});

it('o motivo é obrigatório e segue para a OficialData, sem pedir nascimento', function () {
    $u = erfConta();
    $this->actingAs($u)->get($this->pedir)->assertOk()->assertSee('name="pessoa[finalidade]"', false)->assertDontSee('name="pessoa[nascimento]"', false)->assertSee('é cobrada mesmo assim');
    $this->postJson($this->h.'/documentos/endereco-recente/cotar', erfCorpo(['pessoa' => ['finalidade' => '']]))->assertStatus(422)->assertJsonPath('errors', ['pessoa.finalidade' => ['Escreva o motivo da consulta.']]);
    $this->postJson($this->h.'/documentos/endereco-recente/cotar', erfCorpo(['pessoa' => ['finalidade' => 'curto']]))->assertStatus(422);
    $this->postJson($this->h.'/documentos/endereco-recente/cotar', erfCorpo())->assertOk()->assertJsonPath('total', 'R$ 9,90');

    app(App\Services\SaldoService::class)->add($u, 10, 'manual_add', 'teste');
    $this->postJson($this->h.'/documentos/endereco-recente/pagar', erfCorpo())->assertOk();
    $p = FichaPedido::sole();
    expect(data_get($p->dados, 'pessoa.finalidade'))->toBe('Localizar a dona para uma proposta')->and($p->dados['pessoa'])->not->toHaveKey('nascimento');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/endereco-recente') && $r['finalidade'] === 'Localizar a dona para uma proposta' && $r['documento'] === '11144477735' && ! isset($r['uf'], $r['nascimento']));
});

it('o link do pedido, sozinho, não abre nada; só a conta dele', function () {
    $u = erfConta();
    $p = erfPedido($u);
    $base = $this->h.'/pedidos/'.$p->token;

    $this->get($base)->assertRedirect($this->h.'/entrar');
    expect(session('ficha.destino'))->toBe('/app/pedido/'.$p->codigo());
    foreach (['/documento', '/andamento', '/situacao', '/pagina/1'] as $rota) {
        $this->get($base.$rota)->assertNotFound();
    }
    $this->postJson($base.'/feito', ['item' => 0, 'feito' => true])->assertNotFound();

    $this->actingAs(erfConta('outra@exemplo.com'));
    $this->get($base.'/documento')->assertNotFound();
    $this->get($p->naArea())->assertNotFound();

    $this->actingAs($u);
    $this->get($base.'/documento')->assertOk();
    $this->get($p->naArea())->assertOk();
});

it('os outros pedidos seguem abrindo pelo link, sem conta', function () {
    $p = erfPedido(erfConta());
    $p->update(['produto' => 'documento-protestos', 'dados' => ['documento' => 'protestos'] + $p->dados]);

    $this->get($this->h.'/pedidos/'.$p->token.'/documento')->assertOk();
    $this->get($this->h.'/pedidos/'.$p->token)->assertOk();
});

it('a tela mostra o endereço em ficha, com a data, sem CPF e sem dizer que é o atual', function () {
    $u = erfConta();
    $p = erfPedido($u, ['nome_confere' => false]);
    $html = $this->actingAs($u)->get($p->naArea())->assertOk()->assertSee('data-nome="resultado-endereco"', false)->assertSee('js/ficha-telas/resultado-endereco.js', false)->getContent();
    preg_match('#<script type="application/json" id="ficha-dados">(.*?)</script>#s', $html, $m);
    $d = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);

    expect($html)->not->toContain('11144477735')->not->toContain('—')->not->toContain('do cartório está pronto')
        ->and(collect($d['campos'])->pluck('valor', 'rotulo')->all())->toBe(['Rua e número' => 'Rua das Flores, 120', 'Complemento' => 'Ap 31', 'Bairro' => 'Jardim Paulista', 'Cidade' => 'Sao Paulo/SP',
            'CEP' => '01409-000', 'Visto na base em' => '12/11/2026'])
        ->and($d['copiar'])->toBe('Rua das Flores, 120, Ap 31, Jardim Paulista, Sao Paulo/SP, CEP 01409-000')
        ->and($d['outros'][0])->toBe(['valor' => 'Av Brasil, 900, Centro, Santos/SP, CEP 11010-000', 'visto' => '20/10/2026'])
        ->and($d['telefones'][0])->toBe(['valor' => '(11) 98888-7777', 'visto' => '01/10/2026'])
        ->and($d['avisos'][0]['titulo'])->toBe('O nome na base é outro')->and($d['sinal']['cor'])->toBe('info')
        ->and(json_encode($d, JSON_UNESCAPED_UNICODE))->not->toContain('atual');
});

it('processando e chegada falam de consulta, não de certidão', function () {
    $p = erfPedido(erfConta(), [], FichaPedido::EM_PRODUCAO);
    $tela = app(PedidoTela::class)->de($p, app(AreaFicha::class)->cartao($p));
    expect($tela['nome'])->toBe('processando-endereco')->and($tela['dados']['consulta']['procurando'])->toBe('Procurando o endereço mais recente');

    $chegada = function (array $e) {
        $p = erfPedido(erfConta(Str::random(6).'@exemplo.com'), $e);

        return app(PedidoTela::class)->chegada($p, app(AreaFicha::class)->cartao($p));
    };
    expect($chegada([])['veredito'])->toBe('achou')->and($chegada([])['final']['frase'])->toBe('Resposta recebida')
        // A placa do mapa: só existe depois que a resposta chega.
        ->and($tela['dados'])->not->toHaveKey('placa')->and(json_encode($tela['dados'], JSON_UNESCAPED_UNICODE))->not->toContain('Rua das Flores')
        ->and($chegada([])['placa'])->toBe(['titulo' => 'Rua das Flores, 120', 'apoio' => 'Jardim Paulista, Sao Paulo/SP', 'visto' => '12/11/2026'])
        ->and($chegada(['situacao' => 'sem_cadastro', 'principal' => null, 'outros' => [], 'telefones' => []])['veredito'])->toBe('vazio');
});

it('sem cadastro a tela explica, sem campo vazio', function () {
    $u = erfConta();
    $p = erfPedido($u, ['situacao' => 'sem_cadastro', 'principal' => null, 'outros' => [], 'telefones' => [], 'nome_confere' => null]);
    $d = app(PedidoTela::class)->de($p, app(AreaFicha::class)->cartao($p))['dados'];

    expect($d['campos'])->toBe([])->and($d['copiar'])->toBeNull()->and($d['sinal']['titulo'])->toBe('A base não tem cadastro deste documento');
});

it('o aviso por e-mail manda entrar na conta, sem prometer que o link abre sozinho', function () {
    $p = erfPedido($u = erfConta());
    $mail = (new RelatorioFichaProntoNotification($p))->toMail($u);
    $texto = json_encode($mail->toArray() + ['v' => $mail->viewData, 's' => $mail->subject], JSON_UNESCAPED_UNICODE);

    expect($texto)->toContain('A sua consulta ficou pronta')->toContain('só para a sua conta')->not->toContain('quem tiver acesso a ele')->not->toContain('—');
});

it('a retenção apaga o endereço junto com a pessoa, e a página segue abrindo', function () {
    $u = erfConta();
    $p = erfPedido($u);
    $p->forceFill(['created_at' => now()->subMonths(7)])->save();

    expect(app(PedidoFichaService::class)->apagarDadosVencidos())->toBe(1);
    $dados = $p->refresh()->dados;
    expect(data_get($dados, 'motor.resultado.endereco'))->toBeNull()->and($dados)->not->toHaveKey('pessoa');
    $this->actingAs($u)->get($p->naArea())->assertOk()->assertDontSee('data-nome="resultado-endereco"', false);
});

it('quem confirma o e-mail em outro aparelho continua de onde parou', function () {
    $this->get($this->h.'/documentos/endereco-recente/pedir')->assertRedirect($this->h.'/entrar');
    $this->post($this->h.'/criar-conta', ['nome' => 'Nova Pessoa', 'email' => 'nova@exemplo.com', 'password' => 'segredo-123'])->assertRedirect($this->h.'/entrar');
    $u = User::where('email', 'nova@exemplo.com')->sole();
    $link = null;
    Notification::assertSentTo($u, App\Notifications\Ficha\LinkEntrarFichaNotification::class, function ($n) use (&$link) {
        $link = $n->url;

        return true;
    });

    // Outro aparelho: sessão vazia, só o link do e-mail.
    $this->flushSession();
    auth()->logout();
    $this->post($link)->assertRedirect($this->pedir);
    expect($u->refresh()->email_verified_at)->not->toBeNull();
});

it('trocar a senha pelo e-mail também volta ao pedido, e destino de fora da área não vale', function () {
    $u = erfConta();
    $login = app(App\Services\Ficha\LoginFicha::class);
    $abrir = function (?string $destino) use ($u, $login) {
        Notification::fake();
        Illuminate\Support\Facades\RateLimiter::clear('ficha-entrar:'.sha1($u->email));
        $login->pedirSenha($u->email, $destino);
        $link = Notification::sent($u, App\Notifications\Ficha\LinkEntrarFichaNotification::class)->first()->url;
        auth()->logout();

        return $this->post($link, ['password' => 'segredo-456', 'password_confirmation' => 'segredo-456']);
    };

    $abrir('/app/certidoes/endereco-recente/pedir')->assertRedirect($this->pedir);
    $abrir('https://outro.exemplo/app/')->assertRedirect($this->h.'/app');
    $abrir(null)->assertRedirect($this->h.'/app');
});
