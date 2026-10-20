<?php

use App\Models\ConsultaPublicaRemocao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * Canal LGPD (art. 18) de quem aparece como sócio na página pública de um CNPJ. A página é
 * indexável e o sitemap de empresas a oferece ao buscador — o nome de um sócio pessoa física passa
 * a aparecer no Google, e o titular precisa de uma porta para pedir que saia.
 *
 * Protege: pedido pendente não esconde nada (só a decisão humana esconde); pedido aceito some da
 * página E do export; o pedido só aceita sócio que existe naquele CNPJ; e só admin decide.
 */
const CNPJ_REMOCAO = '11222333000181';

function payloadComSocios(): array
{
    return [
        'cnpj' => CNPJ_REMOCAO,
        'razao_social' => 'EMPRESA EXEMPLO LTDA',
        'situacao_cadastral' => 2,
        'descricao_situacao_cadastral' => 'ATIVA',
        'identificador_matriz_filial' => 1,
        'uf' => 'SP',
        'municipio' => 'SAO PAULO',
        'qsa' => [
            ['nome_socio' => 'MARIA DA SILVA SOUZA', 'cnpj_cpf_do_socio' => '***123456**', 'qualificacao_socio' => 'Sócio-Administrador', 'identificador_de_socio' => 2],
            ['nome_socio' => 'JOÃO PEREIRA LIMA', 'cnpj_cpf_do_socio' => '***654321**', 'qualificacao_socio' => 'Sócio', 'identificador_de_socio' => 2],
            ['nome_socio' => 'HOLDING EXEMPLO S A', 'cnpj_cpf_do_socio' => '12345678000195', 'qualificacao_socio' => 'Sócio', 'identificador_de_socio' => 1],
        ],
    ];
}

beforeEach(function () {
    Cache::flush();
    Http::fake(['minhareceita.org/*' => Http::response(payloadComSocios())]);
});

function pedidoValido(array $extra = []): array
{
    return array_merge([
        'socio' => 'MARIA DA SILVA SOUZA',
        'solicitante_nome' => 'Maria da Silva Souza',
        'solicitante_email' => 'maria@exemplo.com.br',
        'relacao' => 'titular',
        'declaracao' => '1',
    ], $extra);
}

it('oferece o pedido a partir da pagina publica do cnpj', function () {
    $this->get('/consulta/'.CNPJ_REMOCAO)->assertOk()
        ->assertSee('/consulta/'.CNPJ_REMOCAO.'/remocao', false);
});

it('mostra so os socios pessoa fisica daquele cnpj no formulario, sem indexar', function () {
    $this->get('/consulta/'.CNPJ_REMOCAO.'/remocao')->assertOk()
        ->assertSee('MARIA DA SILVA SOUZA')
        ->assertSee('JOÃO PEREIRA LIMA')
        ->assertDontSee('HOLDING EXEMPLO S A')
        ->assertSee('noindex', false);
});

it('registra o pedido como pendente e nao esconde nada ainda', function () {
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido())
        ->assertRedirect()
        ->assertSessionHas('remocao_enviada');

    $pedido = ConsultaPublicaRemocao::sole();
    expect($pedido->status)->toBe('pendente')
        ->and($pedido->cnpj)->toBe(CNPJ_REMOCAO)
        ->and($pedido->nome_socio)->toBe('MARIA DA SILVA SOUZA');

    $this->get('/consulta/'.CNPJ_REMOCAO)->assertSee('MARIA DA SILVA SOUZA');
});

it('recusa pedido para quem nao e socio pessoa fisica daquele cnpj', function (array $campos) {
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido($campos))
        ->assertSessionHasErrors();

    expect(ConsultaPublicaRemocao::count())->toBe(0);
})->with([
    'nome inventado' => [['socio' => 'FULANO QUE NAO E SOCIO']],
    'socio pessoa juridica' => [['socio' => 'HOLDING EXEMPLO S A']],
    'sem declaracao' => [['declaracao' => null]],
    'email invalido' => [['solicitante_email' => 'nao-e-email']],
]);

it('esconde o socio da pagina e do export depois de aceito', function () {
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido());
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->post('/app/admin/remocoes-lgpd/'.ConsultaPublicaRemocao::sole()->id.'/aceitar')
        ->assertRedirect();
    auth()->logout();

    $this->get('/consulta/'.CNPJ_REMOCAO)->assertOk()
        ->assertDontSee('MARIA DA SILVA SOUZA')
        ->assertSee('JOÃO PEREIRA LIMA')
        ->assertSee('oculto a pedido do titular');

    $json = $this->get('/consulta/'.CNPJ_REMOCAO.'/export/json')->assertOk()->getContent();
    expect($json)->not->toContain('MARIA DA SILVA SOUZA')->and($json)->toContain('JOÃO PEREIRA LIMA');
});

it('mantem o socio visivel quando o pedido e recusado', function () {
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido());
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->post('/app/admin/remocoes-lgpd/'.ConsultaPublicaRemocao::sole()->id.'/recusar', ['resposta' => 'Titular não confirmou a identidade.'])
        ->assertRedirect();

    expect(ConsultaPublicaRemocao::sole()->status)->toBe('recusada');
    auth()->logout();
    $this->get('/consulta/'.CNPJ_REMOCAO)->assertSee('MARIA DA SILVA SOUZA');
});

it('so admin ve e decide os pedidos', function () {
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido());
    $comum = User::factory()->create(['is_admin' => false]);
    $id = ConsultaPublicaRemocao::sole()->id;

    $this->actingAs($comum)->get('/app/admin/remocoes-lgpd')->assertForbidden();
    $this->actingAs($comum)->post('/app/admin/remocoes-lgpd/'.$id.'/aceitar')->assertForbidden();

    expect(ConsultaPublicaRemocao::sole()->status)->toBe('pendente');
});

it('lista os pedidos pendentes para o admin', function () {
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido());
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->get('/app/admin/remocoes-lgpd')->assertOk()
        ->assertSee('MARIA DA SILVA SOUZA')
        ->assertSee('maria@exemplo.com.br');
});

it('reenvio do mesmo solicitante para o mesmo socio atualiza o pedido pendente em vez de duplicar', function () {
    // Caso real de 15/10/2026: o mesmo e-mail mandou o pedido de um sócio como "titular" e, 30 s
    // depois, de novo como "representante". Viravam dois pendentes para o mesmo nome.
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido(['mensagem' => 'Por favor, removam.']));
    $primeiro = ConsultaPublicaRemocao::sole();
    $this->travel(30)->seconds();

    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido([
        'solicitante_email' => ' Maria@Exemplo.com.br ',
        'relacao' => 'representante',
        'mensagem' => null,
    ]))->assertRedirect()->assertSessionHas('remocao_enviada');

    $pedido = ConsultaPublicaRemocao::sole();
    expect($pedido->id)->toBe($primeiro->id)
        ->and($pedido->relacao)->toBe('representante')
        ->and($pedido->mensagem)->toBe('Por favor, removam.')
        ->and($pedido->created_at->equalTo($primeiro->created_at))->toBeTrue();
});

it('pedidos de solicitantes diferentes ou para socios diferentes continuam separados', function () {
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido());
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido(['solicitante_email' => 'outra@exemplo.com.br']));
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido(['socio' => 'JOÃO PEREIRA LIMA']));

    expect(ConsultaPublicaRemocao::count())->toBe(3);
});

it('reenvio depois de recusado abre pedido novo e nao reabre o decidido', function () {
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido());
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->post('/app/admin/remocoes-lgpd/'.ConsultaPublicaRemocao::sole()->id.'/recusar');
    auth()->logout();

    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido());

    expect(ConsultaPublicaRemocao::where('status', 'recusada')->count())->toBe(1)
        ->and(ConsultaPublicaRemocao::where('status', 'pendente')->count())->toBe(1);
});
