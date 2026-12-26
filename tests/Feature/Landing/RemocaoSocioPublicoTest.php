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
 * Protege (política de 11/12/2026): o pedido esconde NA HORA, da página, do export e das filiais;
 * o pedido só aceita sócio que existe naquele CNPJ; só admin desfaz; pedido por e-mail entra em lote.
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

it('oculta o socio na hora ao enviar o pedido', function () {
    $this->get('/consulta/'.CNPJ_REMOCAO)->assertSee('MARIA DA SILVA SOUZA');

    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido())
        ->assertRedirect()
        ->assertSessionHas('remocao_enviada');

    $pedido = ConsultaPublicaRemocao::sole();
    expect($pedido->status)->toBe('aceita')
        ->and($pedido->decidido_por)->toBeNull()
        ->and($pedido->decidido_em)->not->toBeNull()
        ->and($pedido->cnpj)->toBe(CNPJ_REMOCAO)
        ->and($pedido->nome_socio)->toBe('MARIA DA SILVA SOUZA');

    // A confirmação é a mensagem de sessão do redirect: lida na próxima página.
    $this->get('/consulta/'.CNPJ_REMOCAO.'/remocao')->assertSee('Pronto, o nome saiu da página');
    $this->get('/consulta/'.CNPJ_REMOCAO)->assertDontSee('MARIA DA SILVA SOUZA')->assertSee('JOÃO PEREIRA LIMA');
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

it('esconde o socio da pagina, do export e das filiais da mesma raiz', function () {
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido());

    // Filial (mesma raiz 11222333): o pedido feito na matriz vale para ela.
    $this->get('/consulta/11222333000262')->assertOk()
        ->assertDontSee('MARIA DA SILVA SOUZA')
        ->assertSee('JOÃO PEREIRA LIMA');

    $this->get('/consulta/'.CNPJ_REMOCAO)->assertOk()
        ->assertDontSee('MARIA DA SILVA SOUZA')
        ->assertSee('JOÃO PEREIRA LIMA')
        ->assertSee('oculto a pedido do titular');

    $json = $this->get('/consulta/'.CNPJ_REMOCAO.'/export/json')->assertOk()->getContent();
    expect($json)->not->toContain('MARIA DA SILVA SOUZA')->and($json)->toContain('JOÃO PEREIRA LIMA');
});

it('admin desfaz e o socio volta a aparecer', function () {
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido());
    $this->get('/consulta/'.CNPJ_REMOCAO)->assertDontSee('MARIA DA SILVA SOUZA');
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->post('/app/admin/remocoes-lgpd/'.ConsultaPublicaRemocao::sole()->id.'/recusar', ['resposta' => 'Pedido feito por terceiro, abuso.'])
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
    $this->actingAs($comum)->post('/app/admin/remocoes-lgpd/'.$id.'/recusar')->assertForbidden();
    $this->actingAs($comum)->post('/app/admin/remocoes-lgpd/lote', ['nome_socio' => 'X'])->assertForbidden();

    expect(ConsultaPublicaRemocao::sole()->status)->toBe('aceita');
});

it('lista os pedidos para o admin', function () {
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido());
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->get(route('app.admin.index', ['fila' => 'lgpd', 'detalhes' => 1]))->assertOk()
        ->assertSee('MARIA DA SILVA SOUZA')
        ->assertSee('maria@exemplo.com.br');
});

it('reenvio do mesmo solicitante para o mesmo socio atualiza o pedido pendente em vez de duplicar', function () {
    // Caso real de 15/10/2026: o mesmo e-mail mandou o pedido de um sócio como "titular" e, 30 s
    // depois, de novo como "representante". Viravam dois pendentes para o mesmo nome.
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido(['mensagem' => 'Por favor, removam.']));
    $primeiro = ConsultaPublicaRemocao::sole();
    $this->travel(30)->seconds();

    // O nome já saiu da lista do formulário: o reenvio confirma de novo, sem erro e sem duplicar.
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido([
        'solicitante_email' => ' Maria@Exemplo.com.br ',
        'relacao' => 'representante',
        'mensagem' => null,
    ]))->assertRedirect()->assertSessionHas('remocao_enviada')->assertSessionHasNoErrors();

    $pedido = ConsultaPublicaRemocao::sole();
    expect($pedido->id)->toBe($primeiro->id)
        ->and($pedido->mensagem)->toBe('Por favor, removam.')
        ->and($pedido->created_at->equalTo($primeiro->created_at))->toBeTrue();
});

it('pedidos de solicitantes diferentes ou para socios diferentes continuam separados', function () {
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido());
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido(['solicitante_email' => 'outra@exemplo.com.br']));
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido(['socio' => 'JOÃO PEREIRA LIMA']));

    // O segundo pedido para a MARIA chega depois de ela já ter saído: não cria outro registro.
    expect(ConsultaPublicaRemocao::count())->toBe(2);
});

it('reenvio depois de recusado abre pedido novo e nao reabre o decidido', function () {
    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido());
    $admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($admin)->post('/app/admin/remocoes-lgpd/'.ConsultaPublicaRemocao::sole()->id.'/recusar');
    auth()->logout();

    $this->post('/consulta/'.CNPJ_REMOCAO.'/remocao', pedidoValido());

    expect(ConsultaPublicaRemocao::where('status', 'recusada')->count())->toBe(1)
        ->and(ConsultaPublicaRemocao::where('status', 'aceita')->count())->toBe(1);
    $this->get('/consulta/'.CNPJ_REMOCAO)->assertDontSee('MARIA DA SILVA SOUZA');
});

it('admin oculta em lote o pedido que chega por e-mail para varias empresas', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $lista = "Empresas:\n11.222.333/0001-81 Empresa Exemplo Ltda\n99888777000100 Outra Ltda\n11.222.333/0001-81 repetida";

    $this->actingAs($admin)->post('/app/admin/remocoes-lgpd/lote', [
        'nome_socio' => 'Maria da Silva Souza',
        'cnpjs' => $lista,
        'solicitante_nome' => 'Maria da Silva Souza',
        'solicitante_email' => 'maria@exemplo.com.br',
        'relacao' => 'titular',
    ])->assertRedirect()->assertSessionHas('sucesso');

    expect(ConsultaPublicaRemocao::where('status', 'aceita')->pluck('cnpj')->sort()->values()->all())
        ->toBe(['11222333000181', '99888777000100']);

    // Repetir o lote não duplica.
    $this->actingAs($admin)->post('/app/admin/remocoes-lgpd/lote', [
        'nome_socio' => 'MARIA DA SILVA SOUZA', 'cnpjs' => '11222333000181',
        'solicitante_nome' => 'Maria', 'solicitante_email' => 'maria@exemplo.com.br', 'relacao' => 'titular',
    ]);
    expect(ConsultaPublicaRemocao::count())->toBe(2);
    auth()->logout();

    $this->get('/consulta/11222333000262')->assertDontSee('MARIA DA SILVA SOUZA');
});

it('firma individual: a razao social com o nome do titular tambem sai', function () {
    ConsultaPublicaRemocao::create([
        'cnpj' => '99888777000100', 'nome_socio' => 'MARIA DA SILVA SOUZA', 'nome_canonico' => 'MARIA DA SILVA SOUZA',
        'solicitante_nome' => 'Maria', 'solicitante_email' => 'maria@exemplo.com.br', 'relacao' => 'titular',
        'status' => 'aceita', 'decidido_em' => now(),
    ]);
    $remocoes = app(\App\Services\Publico\RemocaoSocioPublico::class);

    $mei = $remocoes->aplicar(['cnpj' => '99888777000100', 'razao_social' => 'MARIA DA SILVA SOUZA 12345678900', 'nome_fantasia' => 'Maria da Silva Souza - ME', 'qsa' => []]);
    expect($mei['razao_social'])->toBe(\App\Services\Publico\RemocaoSocioPublico::NOME_OCULTO)
        ->and($mei['nome_fantasia'])->toBe(\App\Services\Publico\RemocaoSocioPublico::NOME_OCULTO);

    // Só casa o nome inteiro, palavra por palavra.
    $outra = $remocoes->aplicar(['cnpj' => '99888777000100', 'razao_social' => 'MARIA DA SILVA SOUZACAR LTDA', 'qsa' => []]);
    expect($outra['razao_social'])->toBe('MARIA DA SILVA SOUZACAR LTDA');
});
