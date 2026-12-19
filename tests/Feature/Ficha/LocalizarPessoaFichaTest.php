<?php

use App\Models\AdminActionLog;
use App\Models\FichaPedido;
use App\Models\FichaPessoa;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Ficha\PessoasFicha;
use App\Support\Ficha\AreaFicha;
use App\Support\Ficha\DocumentosFicha;
use App\Support\Ficha\PedidoTela;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Localizar pessoa na Ficha (18/12/2026): contatos e endereços, localização completa e CPF pelo nome. O que não pode
 * acontecer: cliente não liberado ver ou comprar, parente aparecer, ou o CPF pelo nome dizer qual pessoa é.
 */

const LOCALIZAR_FICHA = ['contatos-enderecos', 'endereco-completo', 'cpf-pelo-nome'];

function lpfConta(string $email = 'ana@exemplo.com', array $s = []): User
{
    $u = User::factory()->create($s + ['origem_cadastro' => 'ficha', 'email' => $email, 'credits' => 0]);
    app(AccountService::class)->ensureForOwner($u);

    return $u;
}

function lpfLiberar(User $u): User
{
    $u->ownedAccount()->first()->forceFill(['fontes_sensiveis_liberadas' => array_fill_keys(['investigativa_cpf', 'busca_cpf_por_nome'], ['em' => now()->toIso8601String(), 'por' => 1])])->save();

    return $u;
}

function lpfCorpo(string $doc, array $pessoa = []): array
{
    return ['pessoa' => $pessoa + ($doc === 'cpf-pelo-nome' ? [] : ['documento' => '111.444.777-35']) + ['nome' => 'Maria da Silva', 'finalidade' => 'Localizar a dona para uma proposta'], 'aceite_termos' => '1'];
}

function lpfPedido(User $u, string $doc, array $resultado, string $status = FichaPedido::PRONTO): FichaPedido
{
    $nome = $doc === 'cpf-pelo-nome';

    return FichaPedido::create(['token' => Str::random(40), 'produto' => 'documento-'.$doc, 'user_id' => $u->id, 'autor_user_id' => $u->id, 'status' => $status, 'valor' => 19.90, 'emolumento' => 0,
        'pago_em' => now(), 'protocolo_oficialdata' => 901, 'arquivo_path' => 'arquivos/1/lp.pdf', 'avisado_pronto_em' => now(),
        'dados' => ['tipo' => 'documento', 'documento' => $doc, 'uf' => '', 'pessoa' => ($nome ? [] : ['documento' => '11144477735']) + ['nome' => 'MARIA DA SILVA', 'finalidade' => 'Localizar a dona para uma proposta'],
            'motor' => ['resultado' => $resultado + ['pessoas' => []]]]]);
}

function lpfTela(string $html): array
{
    preg_match('#<script type="application/json" id="ficha-dados">(.*?)</script>#s', $html, $m);

    return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
}

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    config(['app.papel' => 'ficha', 'app.ficha_compra' => true, 'app.ficha_endereco_recente' => 'todos', 'app.ficha_motor.url' => 'https://motor.teste', 'app.ficha_motor.token' => 'tok',
        'services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'x']);
    $this->h = 'https://fichadoimovel.com.br';
    Http::preventStrayRequests();
    $resposta = fn (array $d, int $code = 200) => Http::response(['code' => $code, 'header' => ['price' => 0, 'billable' => false], 'data' => [$d], 'errors' => []], $code);
    $preco = ['contatos-enderecos' => 19.9, 'endereco-completo' => 24.9, 'cpf-pelo-nome' => 9.9];
    $orcamentos = [];
    foreach ($preco as $doc => $v) {
        $orcamentos['motor.teste/v1/orcamento/documento/'.$doc] = $resposta(['nosso' => $v, 'emolumento' => 0.0, 'total' => $v, 'desconto_sobre' => $v, 'piso' => 1.0, 'liberado' => true, 'motivo' => null]);
        $orcamentos['motor.teste/v1/documentos/'.$doc] = $resposta(['protocolo' => '901', 'status' => 'processando'], 202);
    }
    Http::fake($orcamentos + [
        'motor.teste/v1/relatorios/opcoes' => $resposta(['cidades_iptu' => [], 'precos_por_uf' => [], 'escritura_ufs' => [], 'vigia_ufs' => [],
            'consultas_pessoa' => array_map(fn ($v) => array_fill_keys(['SP', 'MG'], ['PF' => $v, 'PJ' => null]), $preco) + ['endereco-recente' => ['SP' => ['PF' => 9.9, 'PJ' => 9.9]]]]),
        '*/v3/customers*' => Http::response(['id' => 'cus_f', 'data' => []]),
        '*/v3/payments/*' => Http::response(['id' => 'pay_f', 'payload' => 'PIX', 'encodedImage' => 'x', 'expirationDate' => '2027-01-01 00:00:00']),
        '*/v3/payments' => Http::response(['id' => 'pay_f', 'status' => 'PENDING', 'value' => 5]),
    ]);
});

it('cliente não liberado não vê, não abre, não cota e não paga', function (string $doc) {
    $u = lpfConta();
    $this->get($this->h.'/documentos/'.$doc)->assertNotFound();
    $this->actingAs($u)->get($this->h.'/app/certidoes/'.$doc.'/pedir')->assertNotFound();
    $this->get($this->h.'/app/consultas')->assertOk()->assertDontSee('/app/certidoes/'.$doc.'/pedir', false);
    $this->postJson($this->h.'/documentos/'.$doc.'/cotar', lpfCorpo($doc))->assertNotFound();
    $this->postJson($this->h.'/documentos/'.$doc.'/pagar', lpfCorpo($doc))->assertNotFound();
    expect(FichaPedido::count())->toBe(0)->and(DocumentosFicha::vende(DocumentosFicha::buscar($doc)))->toBeFalse();
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/v1/documentos/') || str_contains($r->url(), '/v1/orcamento/'));
})->with(LOCALIZAR_FICHA);

it('cliente liberado pede, e a OficialData recebe o motivo e só o que a consulta usa', function (string $doc, string $total) {
    $u = lpfLiberar(lpfConta());
    $html = $this->actingAs($u)->get($this->h.'/app/certidoes/'.$doc.'/pedir')->assertOk()->assertSee('name="pessoa[finalidade]"', false)->assertSee('é cobrada mesmo assim')->getContent();
    expect(str_contains($html, 'name="pessoa[documento]"'))->toBe($doc !== 'cpf-pelo-nome')->and($html)->not->toContain('CPF ou CNPJ');
    $this->get($this->h.'/app/consultas')->assertOk()->assertSee('/app/certidoes/'.$doc.'/pedir', false)->assertSee($total)->assertDontSee('a partir de '.$total);
    $this->postJson($this->h.'/documentos/'.$doc.'/cotar', lpfCorpo($doc, ['finalidade' => '']))->assertStatus(422)->assertJsonPath('errors', ['pessoa.finalidade' => ['Escreva o motivo da consulta.']]);
    $this->postJson($this->h.'/documentos/'.$doc.'/cotar', lpfCorpo($doc))->assertOk()->assertJsonPath('total', $total);

    app(App\Services\SaldoService::class)->add($u, 30, 'manual_add', 'teste');
    $this->postJson($this->h.'/documentos/'.$doc.'/pagar', lpfCorpo($doc))->assertOk();
    expect(data_get(FichaPedido::sole()->dados, 'pessoa.finalidade'))->toBe('Localizar a dona para uma proposta');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v1/documentos/'.$doc) && $r['finalidade'] === 'Localizar a dona para uma proposta' && $r['marca'] === 'ficha'
        && ($doc === 'cpf-pelo-nome' ? ! isset($r['documento']) : $r['documento'] === '11144477735') && ! isset($r['uf'], $r['nascimento']));
})->with([['contatos-enderecos', 'R$ 19,90'], ['endereco-completo', 'R$ 24,90'], ['cpf-pelo-nome', 'R$ 9,90']]);

it('só CPF nas de localização, e o CPF pelo nome pede sobrenome e nenhum documento', function () {
    $this->actingAs(lpfLiberar(lpfConta()));
    foreach (['contatos-enderecos', 'endereco-completo'] as $doc) {
        $this->postJson($this->h.'/documentos/'.$doc.'/cotar', lpfCorpo($doc, ['documento' => '11.222.333/0001-81']))->assertStatus(422)->assertJsonPath('errors', ['pessoa.documento' => ['Esta consulta é só para CPF.']]);
    }
    $this->postJson($this->h.'/documentos/cpf-pelo-nome/cotar', lpfCorpo('cpf-pelo-nome', ['nome' => 'Maria']))->assertStatus(422)
        ->assertJsonPath('errors', ['pessoa.nome' => ['Escreva o nome completo, com sobrenome e só letras.']]);
    $this->postJson($this->h.'/documentos/cpf-pelo-nome/cotar', lpfCorpo('cpf-pelo-nome', ['documento' => '111.444.777-35']))->assertStatus(422)->assertJsonValidationErrors('pessoa.documento');
});

it('a localização completa também espera o portão da Quod', function () {
    config(['app.ficha_endereco_recente' => 'admin']);
    $this->actingAs(lpfLiberar(lpfConta()));
    expect(DocumentosFicha::vende(DocumentosFicha::buscar('endereco-completo')))->toBeFalse()
        ->and(DocumentosFicha::vende(DocumentosFicha::buscar('contatos-enderecos')))->toBeTrue();
});

it('o admin libera e retira por conta, com motivo, e fica no registro', function () {
    $u = lpfConta();
    $u->ownedAccount()->first()->forceFill(['fontes_sensiveis_liberadas' => ['titular_telefone' => ['em' => '2026-12-01T00:00:00-03:00', 'por' => 9]]])->save();
    $admin = lpfConta('admin@exemplo.com', ['is_admin' => true]);
    $ficha = $this->h.'/app/admin/clientes/'.$u->id;
    $mapa = fn () => array_keys((array) $u->ownedAccount()->first()->fontes_sensiveis_liberadas);

    $this->actingAs($u)->post($ficha.'/liberar-localizacao', ['motivo' => 'Corretor conhecido'])->assertStatus(404);
    $this->actingAs($admin)->get($ficha)->assertOk()->assertSee('Liberar localizar pessoas')->assertDontSee('Retirar localizar pessoas');
    $this->post($ficha.'/liberar-localizacao', ['motivo' => ''])->assertSessionHasErrors('motivo');
    $this->post($ficha.'/liberar-localizacao', ['motivo' => 'Corretor conhecido, declarou o uso'])->assertRedirect($ficha);
    expect($mapa())->toEqualCanonicalizing(['titular_telefone', 'investigativa_cpf', 'busca_cpf_por_nome']);
    $this->get($ficha)->assertOk()->assertSee('Retirar localizar pessoas')->assertSee('Localizar pessoas liberado')->assertSee('Corretor conhecido, declarou o uso');

    $this->actingAs($u->fresh())->get($this->h.'/app/certidoes/contatos-enderecos/pedir')->assertOk();

    $this->actingAs($admin)->post($ficha.'/retirar-localizacao', ['motivo' => 'Pedido do cliente'])->assertRedirect($ficha);
    $this->get($ficha)->assertOk()->assertSee('Localizar pessoas retirado')->assertSee('Liberar localizar pessoas');
    expect($mapa())->toBe(['titular_telefone'])->and(AdminActionLog::where('acao', 'fontes_sensiveis_definir')->count())->toBe(2);
    $this->actingAs($u->fresh())->get($this->h.'/app/certidoes/contatos-enderecos/pedir')->assertNotFound();
});

it('a tela dos contatos traz endereços, telefones e e-mails, sem dizer qual é o mais recente', function () {
    $u = lpfConta();
    $p = lpfPedido($u, 'contatos-enderecos', ['endereco' => ['situacao' => 'sem_data', 'principal' => null, 'total' => 1, 'antigo' => false, 'nome_confere' => true, 'falecido' => false, 'bases' => ['localizacao'], 'faltou' => [],
        'outros' => [['rua' => 'Av Brasil, 900', 'complemento' => null, 'bairro' => 'Centro', 'cidade' => 'Santos/SP', 'cep' => '11010-000', 'visto_em' => null, 'bases' => 1]],
        'telefones' => [['numero' => '(11) 98888-7777', 'visto_em' => null]], 'emails' => ['maria@exemplo.com']]]);
    $html = $this->actingAs($u)->get($p->naArea())->assertOk()->assertSee('data-nome="resultado-endereco"', false)->getContent();
    $d = lpfTela($html);

    expect($d['sinal']['titulo'])->toBe('Encontramos 1 endereço')->and($d['outros'][0])->toBe(['valor' => 'Av Brasil, 900, Centro, Santos/SP, CEP 11010-000', 'visto' => null])
        ->and($d['telefones'][0]['valor'])->toBe('(11) 98888-7777')->and($d['emails'][0]['valor'])->toBe('maria@exemplo.com')->and($d['copiar'])->toBeNull()->and($d['campos'])->toBe([])
        ->and(json_encode($d, JSON_UNESCAPED_UNICODE))->not->toContain('atual')->not->toContain('Quod')->not->toContain('kynet')->not->toContain('arente')
        ->and($html)->not->toContain('—');
});

it('a localização completa diz quando uma base faltou', function () {
    $u = lpfConta();
    $p = lpfPedido($u, 'endereco-completo', ['endereco' => ['situacao' => 'achou', 'principal' => ['rua' => 'Rua das Flores, 120', 'complemento' => null, 'bairro' => null, 'cidade' => 'Sao Paulo/SP', 'cep' => null, 'visto_em' => '12/11/2026', 'bases' => 1],
        'outros' => [], 'total' => 1, 'antigo' => false, 'nome_confere' => true, 'falecido' => false, 'bases' => ['quod'], 'faltou' => ['localizacao'], 'telefones' => [], 'emails' => []]]);
    $d = lpfTela($this->actingAs($u)->get($p->naArea())->assertOk()->getContent());

    expect($d['avisos'][0]['titulo'])->toBe('Uma das bases não respondeu')->and($d['avisos'][0]['texto'])->toContain('só com a Quod')->toContain('foi devolvido');
});

it('o CPF pelo nome mostra um cartão por pessoa, não cria ficha de ninguém e só abre para a conta', function () {
    $u = lpfConta();
    $p = lpfPedido($u, 'cpf-pelo-nome', ['candidatos' => ['situacao' => 'achou', 'total_base' => 2, 'lista' => [
        ['nome' => 'Maria da Silva', 'cpf' => '529.982.247-25', 'nascimento' => '01/01/1990', 'sexo' => 'Feminino'], ['nome' => 'Maria da Silva', 'cpf' => '111.444.777-35', 'nascimento' => null, 'sexo' => null]]]]);
    $this->get($this->h.'/pedidos/'.$p->token)->assertRedirect($this->h.'/entrar');
    $d = lpfTela($this->actingAs($u)->get($p->naArea())->assertOk()->getContent());

    expect($d['sinal']['titulo'])->toBe('2 pessoas com este nome')->and($d['sinal']['frase'])->toContain('Nome igual não é a mesma pessoa')
        ->and($d['candidatos'])->toHaveCount(2)->and(collect($d['candidatos'][0]['campos'])->pluck('valor', 'rotulo')->all())->toBe(['CPF' => '529.982.247-25', 'Nascimento' => '01/01/1990', 'Sexo' => 'Feminino'])
        ->and($d['candidatos'][1]['campos'][1]['valor'])->toBe('A base não informa');
    app(PessoasFicha::class)->recolher($p);
    expect(FichaPessoa::count())->toBe(0);
});

it('processando e chegada dizem o que a base respondeu', function () {
    $u = lpfConta();
    $tela = function (string $doc, array $r) use ($u) {
        $p = lpfPedido($u, $doc, $r);

        return app(PedidoTela::class)->chegada($p, app(AreaFicha::class)->cartao($p, $u));
    };
    expect($tela('cpf-pelo-nome', ['candidatos' => ['situacao' => 'nada', 'total_base' => 0, 'lista' => []]]))->toMatchArray(['veredito' => 'vazio'])
        ->and($tela('cpf-pelo-nome', ['candidatos' => ['situacao' => 'achou', 'total_base' => 1, 'lista' => []]])['veredito'])->toBe('achou')
        ->and($tela('contatos-enderecos', ['endereco' => ['situacao' => 'sem_endereco', 'telefones' => [['numero' => '1', 'visto_em' => null]]]])['veredito'])->toBe('achou')
        ->and($tela('contatos-enderecos', ['endereco' => ['situacao' => 'sem_cadastro', 'telefones' => []]])['consulta']['vazio'])->toBe('A base respondeu: sem cadastro');
});

it('a retenção apaga também os candidatos', function () {
    $p = lpfPedido(lpfConta(), 'cpf-pelo-nome', ['candidatos' => ['situacao' => 'achou', 'total_base' => 1, 'lista' => [['nome' => 'X', 'cpf' => '529.982.247-25', 'nascimento' => null, 'sexo' => null]]]]);
    $p->forceFill(['created_at' => now()->subYears(6)])->save();
    app(App\Services\Ficha\PedidoFichaService::class)->apagarDadosVencidos();
    expect(json_encode($p->refresh()->dados))->not->toContain('529.982')->not->toContain('MARIA');
});

it('cria só a pessoa escolhida pelo índice do pedido da conta e ignora dados do navegador', function () {
    $u = lpfConta();
    $p = lpfPedido($u, 'cpf-pelo-nome', ['candidatos' => ['lista' => [
        ['nome' => 'Ana Lima', 'cpf' => '529.982.247-25', 'nascimento' => '02/03/1990'],
        ['nome' => null, 'cpf' => '111.444.777-35'],
    ]]]);
    $url = $this->h.'/app/pessoas/pedido/'.$p->token.'/0';
    $this->post($url)->assertNotFound();
    $this->actingAs(lpfConta('outra@example.org'))->post($url)->assertNotFound();
    $d = lpfTela($this->actingAs($u)->get($p->naArea())->assertOk()->getContent());
    expect($d['candidatos'][0]['criar'])->toBe($url)->and($d['candidatos'][1]['criar'])->toBeNull();
    $this->post(substr($url, 0, -1).'1')->assertNotFound();
    $this->post(substr($url, 0, -1).'8')->assertNotFound();
    expect(FichaPessoa::count())->toBe(0);
    $this->post($url, ['cpf' => '11144477735', 'nome' => 'Outro nome'])->assertRedirect();
    $pessoa = FichaPessoa::sole();
    expect($pessoa->documento)->toBe('52998224725')->and($pessoa->nome)->toBe('Ana Lima')->and($pessoa->nascimento->toDateString())->toBe('1990-03-02');
    $this->post($url)->assertRedirect($this->h.'/app/pessoas/'.$pessoa->id);
    expect(FichaPessoa::count())->toBe(1)->and(FichaPedido::count())->toBe(1);
    $p->forceFill(['created_at' => now()->subYear()])->save();
    app(App\Services\Ficha\PedidoFichaService::class)->apagarDadosVencidos();
    $this->post($url)->assertNotFound();
});

it('mostra contatos só da própria conta até a retenção e preserva o selo', function () {
    config(['app.ficha_endereco_recente' => 'admin']);
    $u = lpfConta();
    $pessoa = app(PessoasFicha::class)->cadastrar($u, '11144477735', 'Maria da Silva', null);
    $url = $this->h.'/app/pessoas/'.$pessoa->id;
    $this->actingAs($u)->get($url)->assertDontSee('Contatos e endereços')->assertSee('Não consultada');
    $this->get($this->h.'/app/pessoas/nova')->assertDontSee('Só tenho o nome');
    $this->actingAs(lpfLiberar($u)->fresh())->get($this->h.'/app/pessoas/nova')->assertSee('Só tenho o nome');
    $this->get($url)->assertSee('19,90')->assertSee('contatos-enderecos/pedir?pessoa='.$pessoa->id);
    foreach ([$u, lpfConta('outra@example.org')] as $conta) {
        $pedido = lpfPedido($conta, 'contatos-enderecos', ['endereco' => ['situacao' => 'sem_data', 'bases' => ['localizacao'], 'emails' => [$conta->email]]]);
        app(PessoasFicha::class)->recolher($pedido);
        $pedido->forceFill(['created_at' => now()->subYear()])->save();
    }
    $this->get($url)->assertOk()->assertSee('Não consultada')->assertSee('Base privada de localização')->assertSee('ana@exemplo.com')->assertDontSee('outra@example.org');
    app(App\Services\Ficha\PedidoFichaService::class)->apagarDadosVencidos();
    $this->get($url)->assertDontSee('ana@exemplo.com');
});

it('acompanha localização em produção sem trocar o selo nem criar um tema', function () {
    $u = lpfConta();
    $p = lpfPedido($u, 'contatos-enderecos', [], FichaPedido::EM_PRODUCAO);
    app(PessoasFicha::class)->recolher($p);
    $this->actingAs($u)->get($this->h.'/app/pessoas/'.FichaPessoa::sole()->id)->assertOk()->assertSee('Consultando')
        ->assertSee('Acompanhar')->assertSee($p->naArea(), false)->assertSee('Não consultada');
    $this->get($this->h.'/app/pessoas')->assertSee('Não consultada');
});
