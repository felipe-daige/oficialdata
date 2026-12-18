<?php

use App\Models\FichaPedido;
use App\Models\MercadoPagoPayment;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Ficha\PedidoFichaService;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function compraPedido(array $s = []): FichaPedido
{
    $u = User::factory()->create(['origem_cadastro' => 'ficha']);
    $pay = MercadoPagoPayment::create(['user_id' => $u->id, 'gateway' => 'asaas', 'tipo' => 'avulso', 'pacote' => 'custom', 'status' => 'pending', 'valor' => 173.10,
        'creditos' => 173.10, 'idempotency_key' => uniqid(), 'payload' => ['pix' => ['encodedImage' => 'QkFT', 'payload' => '00020101PIX']]]);

    return FichaPedido::create($s + ['token' => Illuminate\Support\Str::random(40), 'produto' => 'posso-comprar', 'user_id' => $u->id, 'dados' => ['imovel' => ['matricula' => '555', 'municipio' => 'Campo Grande', 'uf' => 'MS'], 'vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA']]],
        'valor' => 173.10, 'emolumento' => 44.10, 'pagamento_id' => $pay->id]);
}

function compraCorpo(array $s = []): array
{
    return array_replace_recursive(['imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'], 'vendedor' => ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1970-01-01'],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '52998224725'], 'aceite_termos' => '1', 'aceite_interesse' => '1'], $s);
}

beforeEach(function () {
    config(['app.ficha_compra' => true]);
    $this->h = 'https://fichadoimovel.com.br';
});

it('compra desligada não abre formulário, não cota e não vende, e a vitrine segue', function () {
    config(['app.ficha_compra' => false]);
    $this->get($this->h.'/produtos/posso-comprar/pedir')->assertNotFound();
    $this->postJson($this->h.'/produtos/posso-comprar/cotar', compraCorpo())->assertNotFound();
    $this->postJson($this->h.'/produtos/posso-comprar/pagar', compraCorpo())->assertNotFound();
    $this->get($this->h.'/produtos/posso-comprar')->assertOk()->assertDontSee('Pedir esta ficha');
});

it('mostra o botão e o formulário com os aceites, sem travessão', function () {
    $this->get($this->h.'/produtos/posso-comprar')->assertOk()->assertSee('Pedir esta ficha');
    $this->get($this->h.'/produtos/vigia-ate-a-escritura')->assertDontSee('Pedir esta ficha');
    $r = $this->get($this->h.'/produtos/posso-comprar/pedir')->assertOk()->assertSee('name="aceite_interesse"', false)->assertSee('noindex,nofollow', false);
    expect($r->getContent())->not->toContain('—')->not->toContain('oficialdata.com.br/js/')->not->toContain('checked');
});

it('cidade de IPTU fora da lista é recusada e o formulário oferece as abertas', function () {
    $this->mock(PedidoFichaService::class)->shouldNotReceive('cotar');
    $this->postJson($this->h.'/produtos/posso-comprar/cotar', compraCorpo(['iptu_prefeitura' => 'inventada']))->assertStatus(422);
    $this->get($this->h.'/produtos/posso-comprar/pedir')->assertSee('name="iptu_prefeitura"', false)->assertSee('name="iptu_inscricao"', false);
});

it('vendedor pessoa física exige a data de nascimento; empresa não', function () {
    $this->mock(PedidoFichaService::class)->shouldReceive('cotar')->once()->andReturn(['nosso' => 129.0, 'emolumento' => 1.0, 'total' => 130.0]);
    $this->postJson($this->h.'/produtos/posso-comprar/cotar', compraCorpo(['vendedor' => ['nascimento' => '']]))->assertStatus(422)->assertJsonValidationErrors('vendedor.nascimento');
    $this->postJson($this->h.'/produtos/posso-comprar/cotar', compraCorpo(['vendedor' => ['documento' => '11222333000181']]))->assertOk();
});

it('cotação tem teto geral, além do teto por IP', function () {
    config(['app.ficha_teto_cotacoes_minuto' => 1]);
    $this->mock(PedidoFichaService::class)->shouldReceive('cotar')->once()->andReturn(['nosso' => 129.0, 'emolumento' => 1.0, 'total' => 130.0]);
    $this->postJson($this->h.'/produtos/posso-comprar/cotar', compraCorpo(['vendedor' => ['nascimento' => '1970-01-01']]))->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->postJson($this->h.'/produtos/posso-comprar/cotar', compraCorpo(['vendedor' => ['nascimento' => '1970-01-01']]))->assertStatus(429);
});

it('Pronto para anunciar tem botão, formulário com o dono e cotação própria; produto em breve não', function () {
    $this->get($this->h.'/produtos/pronto-para-anunciar')->assertOk()->assertSee('href="'.$this->h.'/produtos/pronto-para-anunciar/pedir"', false);
    $this->get($this->h.'/produtos/pronto-para-anunciar/pedir')->assertOk()->assertSee('Quem é o dono')->assertDontSee('Quem está vendendo')
        ->assertSee('data-cotar="'.$this->h.'/produtos/pronto-para-anunciar/cotar"', false);
    // O mock antes de qualquer chamada ao controller: a rota guarda a instância dele entre as requisições do teste.
    $this->mock(PedidoFichaService::class)->shouldReceive('cotar')->once()->withArgs(fn ($d, $produto) => $produto === 'pronto-para-anunciar')
        ->andReturn(['nosso' => 59.0, 'emolumento' => 44.1, 'total' => 103.1]);
    $this->get($this->h.'/produtos/kit-da-escritura/pedir')->assertNotFound();
    $this->postJson($this->h.'/produtos/vigia-ate-a-escritura/cotar', compraCorpo())->assertNotFound();
    $this->postJson($this->h.'/produtos/pronto-para-anunciar/cotar', compraCorpo())->assertOk()->assertJson(['total' => 'R$ 103,10']);
});

function compraCorpoBens(array $s = []): array
{
    return array_replace_recursive(['pessoa' => ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'finalidade' => 'Inventário do meu pai, para achar os imóveis.'],
        'ufs' => ['SP'], 'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '52998224725'], 'aceite_termos' => '1'], $s);
}

it('Quais imóveis: botão, formulário com estados e finalidade, e cotação própria', function () {
    $this->get($this->h.'/produtos/imoveis-da-pessoa')->assertOk()->assertSee('href="'.$this->h.'/produtos/imoveis-da-pessoa/pedir"', false);
    $r = $this->get($this->h.'/produtos/imoveis-da-pessoa/pedir')->assertOk()->assertSee('name="ufs[]"', false)->assertSee('name="pessoa[finalidade]"', false)
        ->assertDontSee('Número da matrícula');
    expect($r->getContent())->not->toContain('—');
    $this->mock(PedidoFichaService::class)->shouldReceive('cotar')->once()->withArgs(fn ($d, $produto) => $produto === 'imoveis-da-pessoa' && $d['ufs'] === ['SP'])
        ->andReturn(['nosso' => 78.9, 'emolumento' => 7.62, 'total' => 86.52]);
    $this->postJson($this->h.'/produtos/imoveis-da-pessoa/cotar', compraCorpoBens())->assertOk()->assertJson(['total' => 'R$ 86,52']);
});

it('Quais imóveis exige estado, finalidade e documento válido antes de chamar o serviço', function (array $falta) {
    $this->mock(PedidoFichaService::class)->shouldNotReceive('criar');
    $this->postJson($this->h.'/produtos/imoveis-da-pessoa/pagar', array_replace(compraCorpoBens(), $falta))->assertStatus(422);
})->with([[['ufs' => []]], [['ufs' => ['XX']]], [['pessoa' => ['documento' => '11144477735', 'nome' => 'MARIA', 'finalidade' => 'curta']]], [['aceite_termos' => '0']]]);

it('a página do pedido da busca diz os estados, não uma matrícula', function () {
    $p = compraPedido(['produto' => 'imoveis-da-pessoa', 'dados' => ['tipo' => 'bens', 'ufs' => ['SP', 'MG'], 'pessoa' => ['documento' => '11144477735', 'nome' => 'MARIA']]]);
    $this->get($this->h.'/pedidos/'.$p->token)->assertOk()->assertSee('Busca em SP, MG')->assertDontSee('Matrícula')->assertDontSee('111.444.777-35');
});

it('cota e devolve o preço discriminado; recusa vira mensagem', function () {
    $this->mock(PedidoFichaService::class, function ($m) {
        $m->shouldReceive('cotar')->once()->andReturn(['nosso' => 129.0, 'emolumento' => 44.1, 'total' => 173.1]);
        $m->shouldReceive('cotar')->once()->andThrow(new RuntimeException('Informe a UF do imóvel.'));
    });
    $this->postJson($this->h.'/produtos/posso-comprar/cotar', compraCorpo())->assertOk()->assertExactJson(['nosso' => 'R$ 129,00', 'cartorio' => 'R$ 44,10', 'total' => 'R$ 173,10', 'pix' => 'R$ 173,10', 'minimo' => false, 'da_conta' => null]);
    $this->postJson($this->h.'/produtos/posso-comprar/cotar', compraCorpo())->assertStatus(422)->assertJson(['erro' => 'Informe a UF do imóvel.']);
});

it('pagar exige os dois aceites e dados válidos antes de chamar o serviço', function (array $falta) {
    $this->mock(PedidoFichaService::class)->shouldNotReceive('criar');
    $this->postJson($this->h.'/produtos/posso-comprar/pagar', compraCorpo($falta))->assertStatus(422);
})->with([[['aceite_termos' => '0']], [['aceite_interesse' => '0']], [['comprador' => ['email' => 'x']]], [['imovel' => ['uf' => 'M']]], [['vendedor' => ['nome' => '']]]]);

it('quem anuncia declara que é dono ou autorizado; quem compra declara interesse na compra', function () {
    $compra = 'Tenho interesse real na compra deste imóvel';
    $anuncio = 'Sou o dono ou tenho autorização para anunciar este imóvel, e vou usar o relatório só para isso.';
    $this->get($this->h.'/produtos/posso-comprar/pedir')->assertOk()->assertSee($compra)->assertDontSee($anuncio);
    $this->get($this->h.'/produtos/pronto-para-anunciar/pedir')->assertOk()->assertSee($anuncio)->assertDontSee($compra);

    $this->mock(PedidoFichaService::class)->shouldNotReceive('criar');
    $this->postJson($this->h.'/produtos/posso-comprar/pagar', compraCorpo(['aceite_interesse' => '0']))
        ->assertStatus(422)->assertJsonPath('errors.aceite_interesse.0', 'Confirme o interesse na compra deste imóvel.');
    $this->postJson($this->h.'/produtos/pronto-para-anunciar/pagar', compraCorpo(['aceite_interesse' => '0']))
        ->assertStatus(422)->assertJsonPath('errors.aceite_interesse.0', 'Confirme que você é o dono ou tem autorização para anunciar este imóvel.');
});

it('a data de nascimento que falta é a do dono no anúncio e a do vendedor na compra', function () {
    $this->mock(PedidoFichaService::class)->shouldNotReceive('cotar');
    $this->postJson($this->h.'/produtos/pronto-para-anunciar/cotar', compraCorpo(['vendedor' => ['nascimento' => '']]))
        ->assertStatus(422)->assertJsonValidationErrors(['vendedor.nascimento' => 'Informe a data de nascimento do dono.']);
    $this->postJson($this->h.'/produtos/posso-comprar/cotar', compraCorpo(['vendedor' => ['nascimento' => '']]))
        ->assertStatus(422)->assertJsonValidationErrors(['vendedor.nascimento' => 'Informe a data de nascimento do vendedor.']);
});

it('pagar devolve o link do pedido', function () {
    $p = compraPedido();
    $this->mock(PedidoFichaService::class)->shouldReceive('criar')->once()->andReturn($p);
    $this->postJson($this->h.'/produtos/posso-comprar/pagar', compraCorpo())->assertOk()->assertJson(['url' => $this->h.'/pedidos/'.$p->token]);
    expect(auth()->check())->toBeFalse();
});

it('o pedido mostra o Pix, não guarda cache e não vaza o link; token errado é 404', function () {
    $p = compraPedido();
    $this->get($this->h.'/pedidos/'.$p->token)->assertOk()->assertSee('00020101PIX')->assertSee('R$ 173,10')->assertDontSee('111.444.777-35')
        ->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('noindex,nofollow', false);
    expect($this->get($this->h.'/pedidos/'.$p->token)->headers->get('Cache-Control'))->toContain('no-store');
    $this->get($this->h.'/pedidos/'.str_repeat('a', 40))->assertNotFound();
    $this->get('https://oficialdata.com.br/pedidos/'.$p->token)->assertNotFound();
});

it('o acompanhamento diz a situação sem expor motivo interno', function () {
    $p = compraPedido(['status' => FichaPedido::ATENCAO, 'motivo_atencao' => 'Segredo interno']);
    $this->getJson($this->h.'/pedidos/'.$p->token.'/situacao')->assertOk()->assertExactJson(['status' => 'atencao']);
    $this->get($this->h.'/pedidos/'.$p->token)->assertOk()->assertDontSee('Segredo interno')->assertDontSee('00020101PIX');
});

it('o PDF só sai pronto, do pedido certo', function () {
    Storage::fake('local');
    Storage::disk('local')->put('relatorios/a.pdf', '%PDF-1.4 a');
    $p = compraPedido();
    $r = RelatorioPedido::create(['user_id' => $p->user_id, 'tipo' => 'imovel', 'documento' => '11144477735', 'tipo_pessoa' => 'PF', 'finalidade' => 'x', 'status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => 'relatorios/a.pdf']);
    $p->update(['relatorio_pedido_id' => $r->id, 'status' => FichaPedido::EM_PRODUCAO]);
    $this->get($this->h.'/pedidos/'.$p->token.'/documento')->assertNotFound();

    $p->update(['status' => FichaPedido::PRONTO]);
    $this->get($this->h.'/pedidos/'.$p->token.'/documento')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get($this->h.'/pedidos/'.compraPedido(['status' => FichaPedido::PRONTO])->token.'/documento')->assertNotFound();
});

it('o pedido pago continua acessível com a compra desligada', function () {
    $p = compraPedido(['status' => FichaPedido::EM_PRODUCAO]);
    config(['app.ficha_compra' => false]);
    $this->get($this->h.'/pedidos/'.$p->token)->assertOk();
});

it('limita tentativas de pagar por IP', function () {
    $this->mock(PedidoFichaService::class)->shouldReceive('criar')->andThrow(new RuntimeException('x'));
    foreach (range(1, 5) as $i) {
        $this->postJson($this->h.'/produtos/posso-comprar/pagar', compraCorpo())->assertStatus(422);
    }
    $this->postJson($this->h.'/produtos/posso-comprar/pagar', compraCorpo())->assertStatus(429);
});

/* Kit da escritura: mapa de estados, até 4 vendedores e portão próprio (FICHA_KIT_ESCRITURA). */

function kitCorpo(array $s = []): array
{
    return array_replace(['imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Rio de Janeiro', 'uf' => 'RJ'],
        'vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1970-01-01']],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '52998224725'], 'aceite_termos' => '1', 'aceite_interesse' => '1'], $s);
}

/** Mapa do kit vindo do motor: só o RJ aceso. */
function kitMapa(): void
{
    $mapa = array_fill_keys(App\Services\Relatorios\ComposicaoEssencial::UFS, ['acesa' => false, 'vem' => [], 'nao_vem_agora' => []]);
    $mapa['RJ']['acesa'] = true;
    $motor = Mockery::mock(App\Services\Ficha\Motor\MotorRelatorios::class);
    $motor->shouldReceive('opcoes')->andReturn(['cidades_iptu' => [], 'precos_por_uf' => [], 'escritura_ufs' => $mapa]);
    app()->instance(App\Services\Ficha\Motor\MotorRelatorios::class, $motor);
}

it('estado apagado é recusado no formulário do kit', function () {
    config(['app.ficha_kit_escritura' => 'todos']);
    kitMapa();
    $this->mock(PedidoFichaService::class)->shouldReceive('cotar')->once()->andReturn(['nosso' => 99.0, 'emolumento' => 76.98, 'total' => 175.98]);

    $this->postJson($this->h.'/produtos/kit-da-escritura/cotar', kitCorpo(['imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS']]))
        ->assertStatus(422)->assertJsonValidationErrors(['imovel.uf' => 'Escolha um estado aceso no mapa.']);
    $cinco = array_fill(0, 5, ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'nascimento' => '1970-01-01']);
    $this->postJson($this->h.'/produtos/kit-da-escritura/cotar', kitCorpo(['vendedores' => $cinco]))->assertStatus(422)->assertJsonValidationErrors('vendedores');
    $this->postJson($this->h.'/produtos/kit-da-escritura/cotar', kitCorpo(['vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA', 'nascimento' => '']]]))
        ->assertStatus(422)->assertJsonValidationErrors(['vendedores.0.nascimento' => 'Informe a data de nascimento de cada vendedor.']);
    $this->postJson($this->h.'/produtos/kit-da-escritura/cotar', kitCorpo())->assertOk()->assertJsonPath('total', 'R$ 175,98');
});

it('portão admin esconde o kit de quem não é admin', function () {
    config(['app.papel' => 'ficha', 'app.ficha_kit_escritura' => 'admin']);
    $this->get($this->h.'/produtos/kit-da-escritura')->assertOk()->assertSee('Esta ficha ainda não pode ser pedida');
    $this->get($this->h.'/produtos/kit-da-escritura/pedir')->assertNotFound();
    $this->postJson($this->h.'/produtos/kit-da-escritura/cotar', kitCorpo())->assertNotFound();
    expect(App\Support\Ficha\PrecosVitrine::todos())->not->toHaveKey('kit-da-escritura');

    $admin = User::factory()->create(['is_admin' => true, 'origem_cadastro' => 'ficha']);
    // Logado, nem o admin vê o site (13/12/2026): confere o kit pelo pedido na área.
    $this->actingAs($admin)->get($this->h.'/produtos/kit-da-escritura')->assertRedirect($this->h.App\Support\Ficha\MarcaFicha::RELATORIOS);
    $this->get($this->h.'/app/relatorios/kit-da-escritura/pedir')->assertOk()
        ->assertSee('name="vendedores[0][nome]"', false);
    expect(App\Support\Ficha\PrecosVitrine::todos()['kit-da-escritura'])->toMatchArray(['base' => 99.0, 'extra' => 29.0]);
});

/* Vigia até a escritura: estado aceso pelo mapa do motor (`vigia_ufs`), data da escritura e celular opcional. */

function vigiaCorpoFicha(array $s = []): array
{
    return array_replace(['imovel' => ['matricula' => '48213', 'cartorio' => '4', 'municipio' => 'Belo Horizonte', 'uf' => 'MG'],
        'vendedores' => [['documento' => '11144477735', 'nome' => 'MARIA DA SILVA']], 'escritura_em' => now()->addDays(20)->format('Y-m-d'),
        'aviso' => ['telefone' => '(67) 99984-4366'],
        'comprador' => ['nome' => 'Ana Souza', 'email' => 'ana@exemplo.com', 'documento' => '52998224725'], 'aceite_termos' => '1', 'aceite_interesse' => '1'], $s);
}

function vigiaMapaFicha(): void
{
    $vigia = array_fill_keys(App\Services\Relatorios\ComposicaoEssencial::UFS, ['acesa' => false]);
    $vigia['MG']['acesa'] = true;
    $motor = Mockery::mock(App\Services\Ficha\Motor\MotorRelatorios::class);
    $motor->shouldReceive('opcoes')->andReturn(['cidades_iptu' => [], 'precos_por_uf' => [], 'escritura_ufs' => [], 'vigia_ufs' => $vigia]);
    app()->instance(App\Services\Ficha\Motor\MotorRelatorios::class, $motor);
}

it('portão admin esconde o vigia de quem não é admin', function () {
    config(['app.papel' => 'ficha', 'app.ficha_vigia' => 'admin']);
    vigiaMapaFicha();
    $this->get($this->h.'/produtos/vigia-ate-a-escritura/pedir')->assertNotFound();
    $this->postJson($this->h.'/produtos/vigia-ate-a-escritura/cotar', vigiaCorpoFicha())->assertNotFound();
    expect(App\Support\Ficha\PrecosVitrine::todos())->not->toHaveKey('vigia-ate-a-escritura');

    $admin = User::factory()->create(['is_admin' => true, 'origem_cadastro' => 'ficha']);
    $html = $this->actingAs($admin)->get($this->h.'/app/relatorios/vigia-ate-a-escritura/pedir')->assertOk()
        ->assertSee('name="escritura_em"', false)->assertSee('name="aviso[telefone]"', false)->assertSee('data-kit-mais', false)
        ->assertSee('WhatsApp da OficialData')->assertSee('data-mapa-uf="MG"', false)->getContent();
    expect($html)->not->toContain('—')->and($html)->toMatch('/data-mapa-uf="MG"[^>]*data-acesa="1"/');
    expect(App\Support\Ficha\PrecosVitrine::todos()['vigia-ate-a-escritura'])->toMatchArray(['base' => 49.0, 'extra' => 19.0]);
});

it('formulário do vigia recusa estado apagado, data ausente e mais de 4 vendedores', function () {
    config(['app.ficha_vigia' => 'todos']);
    vigiaMapaFicha();
    $this->mock(PedidoFichaService::class)->shouldReceive('cotar')->once()->andReturn(['nosso' => 49.0, 'emolumento' => 60.0, 'total' => 109.0]);

    $this->postJson($this->h.'/produtos/vigia-ate-a-escritura/cotar', vigiaCorpoFicha(['imovel' => ['matricula' => '1', 'cartorio' => '1', 'municipio' => 'São Paulo', 'uf' => 'SP']]))
        ->assertStatus(422)->assertJsonValidationErrors(['imovel.uf' => 'Escolha um estado aceso no mapa.']);
    $this->postJson($this->h.'/produtos/vigia-ate-a-escritura/cotar', vigiaCorpoFicha(['escritura_em' => '']))
        ->assertStatus(422)->assertJsonValidationErrors('escritura_em');
    $cinco = array_fill(0, 5, ['documento' => '11144477735', 'nome' => 'MARIA DA SILVA']);
    $this->postJson($this->h.'/produtos/vigia-ate-a-escritura/cotar', vigiaCorpoFicha(['vendedores' => $cinco]))->assertStatus(422)->assertJsonValidationErrors('vendedores');
    $this->postJson($this->h.'/produtos/vigia-ate-a-escritura/cotar', vigiaCorpoFicha())->assertOk()->assertJsonPath('total', 'R$ 109,00');
});

it('recusa o que a máscara recusa, antes de chamar o serviço', function (string $acao, string $campo, string $valor) {
    $this->mock(PedidoFichaService::class, function ($mock) {
        $mock->shouldNotReceive('cotar');
        $mock->shouldNotReceive('criar');
    });

    $corpo = compraCorpo();
    data_set($corpo, $campo, $valor);
    $this->postJson($this->h.'/produtos/posso-comprar/'.$acao, $corpo)
        ->assertUnprocessable()->assertJsonValidationErrors($campo);
})->with([
    ['cotar', 'vendedor.documento', '11144477736'],
    ['pagar', 'comprador.documento', '52998224726'],
    ['cotar', 'vendedor.nome', '111.444.777-35'],
    ['cotar', 'imovel.cartorio', '2º'],
    ['cotar', 'imovel.cartorio', '0'],
    ['cotar', 'imovel.matricula', 'não sei'],
    ['cotar', 'imovel.matricula', '000'],
    ['cotar', 'vendedor.nascimento', '0197-05-01'],
]);

it('kit recusa vendedor com CPF errado', function () {
    config(['app.ficha_kit_escritura' => 'todos']);
    kitMapa();
    $this->mock(PedidoFichaService::class)->shouldNotReceive('cotar');

    $corpo = kitCorpo();
    data_set($corpo, 'vendedores.0.documento', '11144477736');
    $this->postJson($this->h.'/produtos/kit-da-escritura/cotar', $corpo)
        ->assertUnprocessable()->assertJsonValidationErrors('vendedores.0.documento');
});

it('kit indica em português que o nome do vendedor precisa de letras', function () {
    config(['app.ficha_kit_escritura' => 'todos']);
    kitMapa();
    $this->mock(PedidoFichaService::class)->shouldNotReceive('cotar');

    $corpo = kitCorpo();
    data_set($corpo, 'vendedores.0.nome', '111.444.777-35');
    $this->postJson($this->h.'/produtos/kit-da-escritura/cotar', $corpo)
        ->assertUnprocessable()
        ->assertJson(['errors' => ['vendedores.0.nome' => ['Escreva o nome com letras, não o número do documento.']]]);
});

it('vigia recusa telefone sem DDD válido', function () {
    config(['app.ficha_vigia' => 'todos']);
    vigiaMapaFicha();
    $this->mock(PedidoFichaService::class)->shouldNotReceive('cotar');

    $this->postJson($this->h.'/produtos/vigia-ate-a-escritura/cotar', vigiaCorpoFicha(['aviso' => ['telefone' => '(20) 91234-5678']]))
        ->assertUnprocessable()->assertJsonValidationErrors('aviso.telefone');
});

it('posso-alugar recusa aluguel abaixo de 100', function () {
    config(['app.ficha_posso_alugar' => 'todos']);
    $this->mock(PedidoFichaService::class)->shouldNotReceive('cotar');

    $this->postJson($this->h.'/produtos/posso-alugar/cotar', [
        'pessoa' => ['documento' => '52998224725', 'nome' => 'PEDRO INQUILINO'],
        'uf' => 'MS',
        'aluguel' => '50',
    ])->assertUnprocessable()->assertJsonValidationErrors(['aluguel' => 'Informe o aluguel mensal em reais, por exemplo 2.500.']);
});

it('aceita documento com pontuação e CNPJ com letra', function (string $cnpj) {
    $this->mock(PedidoFichaService::class, function ($mock) {
        $mock->shouldReceive('cotar')->once()->andReturn(['nosso' => 129.0, 'emolumento' => 1.0, 'total' => 130.0]);
        $mock->shouldReceive('criar')->once()->andReturn(compraPedido());
    });
    $corpo = compraCorpo([
        'vendedor' => ['documento' => $cnpj, 'nascimento' => ''],
        'comprador' => ['documento' => '529.982.247-25'],
    ]);

    $this->postJson($this->h.'/produtos/posso-comprar/cotar', $corpo)
        ->assertOk()->assertJsonMissingValidationErrors(['vendedor.documento', 'comprador.documento']);
    $this->postJson($this->h.'/produtos/posso-comprar/pagar', $corpo)
        ->assertOk()->assertJsonMissingValidationErrors(['vendedor.documento', 'comprador.documento']);
})->with(['00.000.000/E08G-12', '00.000.000/ABC1-47']);

function mascaraFichaCampo(string $html, string $name): ?string
{
    $campo = preg_quote($name, '~');
    if (preg_match('~<(?:input|textarea)\b[^>]*\sname="'.$campo.'"[^>]*>~i', $html, $tag)
        && preg_match('~\sdata-mascara="([^"]+)"~', $tag[0], $atributo)) {
        return $atributo[1];
    }

    return null;
}

it('o layout carrega as duas máscaras do host da Ficha', function () {
    $this->get($this->h.'/')->assertOk()
        ->assertSee('src="'.$this->h.'/js/mascaras-formulario.js?v=', false)
        ->assertSee('src="'.$this->h.'/js/ficha-mascaras.js?v=', false)
        ->assertDontSee('oficialdata.com.br/js/ficha-mascaras', false);
});

it('cada campo digitável tem a sua máscara', function (string $pagina, array $campos) {
    if (str_contains($pagina, 'posso-alugar')) {
        config(['app.ficha_posso_alugar' => 'todos']);
    }
    if (str_contains($pagina, 'vigia-ate-a-escritura')) {
        config(['app.ficha_vigia' => 'todos']);
        vigiaMapaFicha();
    }

    $html = $this->get($this->h.$pagina)->assertOk()->getContent();
    foreach ($campos as $nome => $mascara) {
        expect(mascaraFichaCampo($html, $nome))->toBe($mascara, $nome);
    }
})->with([
    'Posso comprar' => ['/produtos/posso-comprar/pedir', [
        'vendedor[documento]' => 'documento', 'vendedor[nome]' => 'nome', 'imovel[matricula]' => 'matricula',
        'imovel[cartorio]' => 'cartorio', 'comprador[documento]' => 'documento', 'comprador[email]' => 'email',
    ]],
    'Posso alugar' => ['/produtos/posso-alugar/pedir', [
        'aluguel' => 'moeda', 'fiador[documento]' => 'documento', 'fiador[imovel][cartorio]' => 'cartorio',
    ]],
    'Vigia' => ['/produtos/vigia-ate-a-escritura/pedir', [
        'aviso[telefone]' => 'telefone', 'vendedores[0][documento]' => 'documento',
    ]],
    'IPTU' => ['/documentos/certidao-iptu/pedir', ['proprietario[documento]' => 'documento']],
    'Planos' => ['/planos?plano=ficha_entrada', ['comprador[telefone]' => 'telefone', 'comprador[documento]' => 'documento']],
    'Criar conta' => ['/criar-conta', ['nome' => 'nome', 'email' => 'email']],
]);
