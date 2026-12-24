<?php

use App\Http\Controllers\Dashboard\ConsultaController;
use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\MatriculasDaConta;
use App\Support\Bem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['consulta_alvo.publico' => true]);
    Http::preventStrayRequests();
});

function especificaResultado(User $owner, string $numero, string $cartorio = '1', array $extra = []): ConsultaResultado
{
    $lote = ConsultaLote::forceCreate(['user_id' => $owner->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'fontes_selecionadas' => ['registradores_matricula']]);

    return ConsultaResultado::forceCreate(['consulta_lote_id' => $lote->id, 'status' => 'concluido',
        'resultado_dados' => ['_alvo_contexto' => array_merge(['imovel_matricula' => $numero, 'imovel_cartorio' => $cartorio,
            'imovel_municipio' => 'CAMPINAS', 'imovel_uf' => 'SP'], $extra), 'registradores_matricula' => ['status' => 'Em emissão']]]);
}

function especificaMotor(): \Mockery\MockInterface
{
    $mock = Mockery::mock(ConsultaController::class)->makePartial();
    app()->instance(ConsultaController::class, $mock);

    return $mock;
}

function especificaPedido(User $owner): array
{
    $cliente = Cliente::forceCreate(['user_id' => $owner->id, 'nome' => 'Associação', 'documento' => '11222333000181', 'is_empresa_propria' => true]);

    return ['fonte' => 'titular_telefone', 'alvo_ref' => 'cliente:'.$cliente->id,
        'dados' => ['telefone' => '11987654321'], 'finalidade_sensivel' => 'Análise contratual solicitada'];
}

function especificaCotacao(): array
{
    return ['success' => true, 'custo_total_reais' => 1, 'saldo_suficiente' => true, 'saldo_disponivel_reais' => 100, 'preco_estimado' => false];
}

it('lista matriculas sem termo, separa cartorios e conserva registros incompletos', function () {
    $user = User::factory()->create();
    especificaResultado($user, '8990');
    especificaResultado($user, '8990');
    especificaResultado($user, '8990', '2');
    especificaResultado($user, '8990', '');
    especificaResultado($user, '8990', '');
    especificaResultado(User::factory()->create(), 'SEGREDO');
    $dados = app(MatriculasDaConta::class)->listar($user);
    expect($dados['consultadas'])->toHaveCount(4)
        ->and(array_column($dados['consultadas'], 'ver_url'))->each->toContain('/app/consulta/lote/');
});

it('busca por prefixo e CNM, prioriza numero exato e pagina sem despejar o acervo', function () {
    $user = User::factory()->create();
    especificaResultado($user, '8990');
    foreach (range(1, 13) as $i) {
        especificaResultado($user, '8990'.$i);
    }
    especificaResultado($user, '123456.2.0001234-56');
    $servico = app(MatriculasDaConta::class);
    $pagina = $servico->listar($user, '8990');
    expect($pagina['consultadas'])->toHaveCount(10)->and($pagina['mais_consultadas'])->toBeTrue()
        ->and($pagina['consultadas'][0]['dados']['imovel_matricula'])->toBe('8990')
        ->and($servico->listar($user, '8990', 2)['consultadas'])->toHaveCount(4)
        ->and($servico->listar($user, '1234562000123456')['consultadas'])->toHaveCount(1);
});

it('exclui retencao expirada e nao entrega dados pessoais do contexto', function () {
    $user = User::factory()->create();
    $velho = especificaResultado($user, '100');
    $velho->lote->forceFill(['created_at' => now()->subYears(10)])->save();
    especificaResultado($user, '101', '1', ['birthdate' => '1980-01-01', 'nome_mae' => 'Privado']);
    $entitlements = Mockery::mock(\App\Services\Entitlements\EntitlementService::class);
    $entitlements->shouldReceive('retencaoMeses')->andReturn(3);
    app()->instance(\App\Services\Entitlements\EntitlementService::class, $entitlements);
    $dados = app(MatriculasDaConta::class)->listar($user)['consultadas'];
    expect($dados)->toHaveCount(1)->and($dados[0]['dados'])->not->toHaveKeys(['birthdate', 'nome_mae']);
});

it('separa bens encontrados, sem presumir cartorio ou documento, e prefere consulta de identidade completa', function () {
    $user = User::factory()->create();
    especificaResultado($user, '8990');
    foreach (['8990', '8991'] as $numero) {
        BemEncontrado::forceCreate(['user_id' => $user->id, 'tipo' => Bem::TIPO_IMOVEL_MATRICULADO,
            'identificador' => $numero, 'alvo_tipo' => 'cliente', 'alvo_documento' => '11222333000181',
            'vinculo' => Bem::VINCULO_PROPRIETARIO, 'confianca' => Bem::CONFIANCA_REGISTRO_OFICIAL,
            'fonte' => 'pesquisa_previa_bens', 'municipio' => 'CAMPINAS', 'uf' => 'SP', 'consultado_em' => now(),
            'detalhes' => ['matricula' => $numero, 'cartorio' => $numero === '8990' ? '1º RI' : 'Registro de imóveis']]);
    }
    $dados = app(MatriculasDaConta::class)->listar($user);
    expect($dados['consultadas'])->toHaveCount(1)->and($dados['encontradas'])->toHaveCount(1)
        ->and($dados['encontradas'][0]['dados'])->not->toHaveKey('imovel_cartorio')
        ->and($dados['encontradas'][0]['ver_url'])->toBeNull();
});

it('cota telefone sem alvo escolhido e exige alvo autorizado para placa', function () {
    $user = User::factory()->create();
    $pedido = especificaPedido($user);
    unset($pedido['alvo_ref']);
    especificaMotor()->shouldReceive('calcularCustoFontes')->once()->withArgs(function ($request) use ($pedido) {
        return $request->input('quantidade') === 1 && $request->input('fontes') === ['titular_telefone']
            && $request->input('dados_pf.0.telefone') === $pedido['dados']['telefone'];
    })->andReturn(response()->json(especificaCotacao()));
    $this->actingAs($user)->postJson('/app/consultas/alvos/cotar', $pedido)->assertOk()->assertJsonStructure(['cotacao_token']);
    $this->postJson('/app/consultas/alvos/cotar', array_replace($pedido, ['alvo_ref' => 'cliente:9999999', 'fonte' => 'confirmacao_veicular', 'dados' => ['placa' => 'ABC1D23']]))->assertNotFound();
    $this->postJson('/app/consultas/alvos/cotar', array_replace($pedido, ['fonte' => 'cadastro']))->assertUnprocessable();
});

it('cota o titular do e-mail sem alvo escolhido, com o endereço validado como o motor', function () {
    $user = User::factory()->create();
    $pedido = array_replace(especificaPedido($user), ['fonte' => 'titular_email', 'dados' => ['email' => 'ana@exemplo.com.br']]);
    unset($pedido['alvo_ref']);
    especificaMotor()->shouldReceive('calcularCustoFontes')->once()->withArgs(function ($request) {
        return $request->input('fontes') === ['titular_email'] && $request->input('dados_pf.0.email') === 'ana@exemplo.com.br'
            && ! $request->has('dados_pf.0.telefone');
    })->andReturn(response()->json(especificaCotacao()));
    $this->actingAs($user)->postJson('/app/consultas/alvos/cotar', $pedido)->assertOk()->assertJsonStructure(['cotacao_token']);
    $this->postJson('/app/consultas/alvos/cotar', array_replace($pedido, ['dados' => ['email' => 'ana@']]))
        ->assertUnprocessable()->assertJsonValidationErrors('dados.email');
    $this->postJson('/app/consultas/alvos/cotar', array_replace($pedido, ['dados' => ['telefone' => '11987654321']]))
        ->assertUnprocessable()->assertJsonValidationErrors('dados.email');
    $this->postJson('/app/consultas/alvos/cotar', array_replace($pedido, ['finalidade_sensivel' => '']))->assertUnprocessable();
    expect(ConsultaLote::count())->toBe(0);
});

it('nao emite token para saldo insuficiente ou preco estimado', function () {
    $user = User::factory()->create();
    $pedido = especificaPedido($user);
    especificaMotor()->shouldReceive('calcularCustoFontes')->twice()->andReturn(
        response()->json(array_replace(especificaCotacao(), ['saldo_suficiente' => false])),
        response()->json(array_replace(especificaCotacao(), ['preco_estimado' => true])),
    );
    $this->actingAs($user)->postJson('/app/consultas/alvos/cotar', $pedido)->assertJsonMissingPath('cotacao_token');
    $this->postJson('/app/consultas/alvos/cotar', $pedido)->assertJsonMissingPath('cotacao_token');
});

it('aquece cotacao cartorial pelo endpoint atual e preserva prazo e servico', function () {
    $user = User::factory()->create();
    $pedido = especificaPedido($user);
    $pedido['fonte'] = 'registradores_certidao';
    $pedido['dados'] = ['imovel_matricula' => '1234', 'imovel_cartorio' => '1', 'imovel_municipio' => 'CAMPINAS', 'imovel_uf' => 'SP'];
    $catalogo = Mockery::mock(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('chavesDisponiveis')->andReturn(['registradores_certidao']);
    app()->instance(\App\Services\Advocacia\CatalogoFontesAvulsas::class, $catalogo);
    $motor = especificaMotor();
    $motor->shouldReceive('precoCartorio')->once()->withArgs(fn ($r) => $r->input('fonte') === 'registradores_certidao' && $r->user()->id === $user->id)
        ->andReturn(response()->json(['success' => true, 'prazo' => '5 dias úteis']));
    $motor->shouldReceive('calcularCustoFontes')->once()->andReturn(response()->json(especificaCotacao()));
    $this->actingAs($user)->postJson('/app/consultas/alvos/cotar', $pedido)->assertOk()->assertJsonPath('prazo', '5 dias úteis')->assertJsonStructure(['cotacao_token']);
});

it('diferencia documento ausente, excluido, em emissao e local acessivel sem executar', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $path = 'comprovantes/'.$user->id.'/matricula.pdf';
    // PDF de verdade: a entrega de cartório sai sem o requerente (30/11/2026) e precisa abrir o arquivo.
    Storage::disk('local')->put($path, \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>Matrícula de teste</p>')->output());
    foreach (['ausente' => [], 'excluido' => ['comprovante_excluido_em' => now()->toIso8601String(), 'comprovante_arquivo' => $path],
        'emissao' => ['status_consulta' => 'EM_EMISSAO'], 'disponivel' => ['comprovante_arquivo' => $path]] as $numero => $bloco) {
        $r = especificaResultado($user, $numero);
        $r->forceFill(['resultado_dados' => array_replace($r->resultado_dados, ['registradores_matricula' => $bloco])])->save();
    }
    $lista = app(MatriculasDaConta::class)->listar($user)['consultadas'];
    $porNumero = collect($lista)->keyBy('dados.imovel_matricula');
    expect($porNumero['ausente']['estado'])->toContain('ausente')
        ->and($porNumero['excluido']['estado'])->toContain('excluído')
        ->and($porNumero['emissao']['estado'])->toContain('emissão')
        ->and($porNumero['disponivel']['documento_url'])->toContain('/comprovante/registradores_matricula')
        ->and($porNumero['excluido']['documento_url'])->toBeNull();
    $entrega = $this->actingAs($user)->get($porNumero['disponivel']['documento_url'])->assertOk()
        ->assertHeader('X-Documento-Versao', 'copia-sem-requerente');
    @unlink($entrega->baseResponse->getFile()->getPathname());
    expect(ConsultaLote::count())->toBe(4);
});

it('recusa preco confirmado divergente antes de debitar, reservar cota ou criar lote', function () {
    \Illuminate\Support\Facades\Bus::fake();
    $user = User::factory()->create();
    $cliente = Cliente::forceCreate(['user_id' => $user->id, 'nome' => 'Teste', 'documento' => '11222333000181']);
    $alvo = ['tipo' => 'cliente', 'id' => $cliente->id, 'documento' => $cliente->documento, 'tipo_pessoa' => 'PJ'];
    $matriz = new \App\Services\Consultas\Aplicabilidade\Matriz(['cadastro'], [
        'cliente:'.$cliente->id => ['alvo' => $alvo, 'aplicaveis' => ['cadastro'], 'exclusoes' => []],
    ], ['cliente:'.$cliente->id]);
    $saldo = app(\App\Services\SaldoService::class);
    $antes = $saldo->getBalance($user);
    expect(fn () => app(\App\Services\Consultas\ExecutarLoteAvulsoService::class)->executar($user, $matriz, ['tab_id' => 'preco-diferente', 'total_confirmado' => 999]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    expect($saldo->getBalance($user))->toEqual($antes)->and(ConsultaLote::count())->toBe(0)
        ->and(\App\Models\FranquiaConsumoRegistro::count())->toBe(0);
    \Illuminate\Support\Facades\Bus::assertNothingBatched();
});

it('confirma uma vez, reenvia o mesmo resultado e vincula preco ao motor', function () {
    $user = User::factory()->create();
    $motor = especificaMotor();
    $motor->shouldReceive('calcularCustoFontes')->once()->andReturn(response()->json(especificaCotacao()));
    $motor->shouldReceive('executarFontes')->once()->withArgs(fn ($r) => $r->attributes->get('consulta_total_confirmado') === 1.0)
        ->andReturn(response()->json(['success' => true, 'redirect_url' => '/app/consulta/lote/123']));
    $token = $this->actingAs($user)->postJson('/app/consultas/alvos/cotar', especificaPedido($user))->json('cotacao_token');
    $this->postJson('/app/consultas/alvos/executar', ['cotacao_token' => $token])->assertJsonPath('redirect_url', '/app/consulta/lote/123');
    $this->postJson('/app/consultas/alvos/executar', ['cotacao_token' => $token])->assertJsonPath('redirect_url', '/app/consulta/lote/123');
});

it('nao repete executor com resposta incerta e recupera lote criado antes da queda', function () {
    $user = User::factory()->create();
    $tabId = null;
    $motor = especificaMotor();
    $motor->shouldReceive('calcularCustoFontes')->once()->andReturn(response()->json(especificaCotacao()));
    $motor->shouldReceive('executarFontes')->once()->andReturnUsing(function ($r) use (&$tabId) {
        $tabId = $r->input('tab_id');

        return response()->json(['success' => false], 503);
    });
    $token = $this->actingAs($user)->postJson('/app/consultas/alvos/cotar', especificaPedido($user))->json('cotacao_token');
    $this->postJson('/app/consultas/alvos/executar', ['cotacao_token' => $token])->assertStatus(503);
    $this->postJson('/app/consultas/alvos/executar', ['cotacao_token' => $token])->assertConflict();
    $lote = ConsultaLote::forceCreate(['user_id' => $user->id, 'tab_id' => $tabId, 'status' => 'processando', 'total_participantes' => 1, 'creditos_cobrados' => 1]);
    $this->postJson('/app/consultas/alvos/executar', ['cotacao_token' => $token])->assertOk()->assertJsonPath('redirect_url', route('app.consulta.lote.show', ['id' => $lote->id]));
});

it('token de cotacao nao serve em outra conta', function () {
    $user = User::factory()->create();
    especificaMotor()->shouldReceive('calcularCustoFontes')->once()->andReturn(response()->json(especificaCotacao()));
    $token = $this->actingAs($user)->postJson('/app/consultas/alvos/cotar', especificaPedido($user))->json('cotacao_token');
    app()->forgetInstance(\App\Support\AccountContext::class);
    $this->actingAs(User::factory()->create())->postJson('/app/consultas/alvos/executar', ['cotacao_token' => $token])->assertUnprocessable();
});

it('nao aceita cotacao expirada nem dados sem finalidade e respeita gate sensivel no calculo real', function () {
    $user = User::factory()->create();
    $pedido = especificaPedido($user);
    $this->actingAs($user)->postJson('/app/consultas/alvos/cotar', array_replace($pedido, ['finalidade_sensivel' => '']))->assertUnprocessable();
    config(['advocacia.fontes_liberacao_por_conta' => ['titular_telefone']]);
    $this->postJson('/app/consultas/alvos/cotar', $pedido)->assertUnprocessable()->assertJsonMissingPath('cotacao_token');
    especificaMotor()->shouldReceive('calcularCustoFontes')->once()->andReturn(response()->json(especificaCotacao()));
    $token = $this->postJson('/app/consultas/alvos/cotar', $pedido)->json('cotacao_token');
    $this->travel(11)->minutes();
    $this->postJson('/app/consultas/alvos/executar', ['cotacao_token' => $token])->assertUnprocessable();
});

it('token do dono nao pode ser confirmado por outro ator da mesma conta', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    [$owner, $membro] = contaComColaborador(['consultas' => true]);
    especificaMotor()->shouldReceive('calcularCustoFontes')->once()->andReturn(response()->json(especificaCotacao()));
    $token = $this->actingAs($owner)->postJson('/app/consultas/alvos/cotar', especificaPedido($owner))->json('cotacao_token');
    $this->actingAs($membro)->postJson('/app/consultas/alvos/executar', ['cotacao_token' => $token])->assertUnprocessable();
});

it('membro le o acervo do dono, nao de outra conta, e somente leitura nao pode executar', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    [$owner, $membro] = contaComColaborador(['consultas' => true]);
    especificaResultado($owner, '4567');
    especificaResultado(User::factory()->create(), '9999');
    $this->actingAs($membro)->getJson('/app/consultas/alvos/matriculas')->assertOk()->assertJsonCount(1, 'consultadas');
    \App\Models\AccountMember::where('user_id', $membro->id)->update(['papel' => \App\Models\AccountMember::PAPEL_LEITURA]);
    $this->actingAs($membro)->postJson('/app/consultas/alvos/executar', ['cotacao_token' => str_repeat('a', 48)])->assertForbidden();
});
