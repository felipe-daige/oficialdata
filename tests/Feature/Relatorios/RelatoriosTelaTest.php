<?php

use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A tela `/app/relatorios`: o gate de produto (admin pede, os outros veem "Em breve"), o orçamento
 * antes de pagar, a retomada com a data de nascimento e o download escopado à conta.
 */
function relTelaUser(bool $admin): User
{
    $user = User::factory()->create(['is_admin' => $admin, 'cnpj' => '11222333000181', 'empresa' => 'Escritório Teste']);
    app(SaldoService::class)->add($user, 100);

    return $user;
}

function relTelaFicha(): void
{
    $ficha = Mockery::mock(FichaCadastralPublica::class);
    $ficha->shouldReceive('consultar')->andReturn([
        'status' => 'sucesso',
        'dados' => ['razao_social' => 'BANCO DO BRASIL SA', 'situacao_cadastral' => 'ATIVA', 'endereco' => ['uf' => 'DF', 'municipio' => 'BRASILIA']],
    ]);
    app()->instance(FichaCadastralPublica::class, $ficha);
}

it('quem não é admin vê os dois cards Em breve e nenhum formulário', function () {
    $resposta = $this->actingAs(relTelaUser(false))->get('/app/relatorios');

    $resposta->assertOk()
        ->assertSee('Essencial')->assertSee('Completo')
        ->assertSee('Em breve')
        ->assertDontSee('id="rel-form"', false);
    expect(substr_count($resposta->getContent(), '>Em breve</span>'))->toBeGreaterThanOrEqual(2);
});

it('quem não é admin recebe 403 ao pedir', function () {
    Queue::fake();
    $this->actingAs(relTelaUser(false))
        ->postJson('/app/relatorios', ['documento' => '00000000000191', 'ufs' => ['SP'], 'finalidade' => 'Análise de risco do fornecedor.'])
        ->assertForbidden();

    expect(RelatorioPedido::count())->toBe(0);
});

it('admin vê o formulário e pode escolher o Completo', function () {
    $this->actingAs(relTelaUser(true))->get('/app/relatorios')
        ->assertOk()
        ->assertSee('id="rel-form"', false)
        ->assertSee('Escolher Completo');
});

it('orçamento identifica o CNPJ, sugere a UF da sede e devolve o preço', function () {
    relTelaFicha();

    $this->actingAs(relTelaUser(true))
        ->postJson('/app/relatorios/orcamento', ['documento' => '00.000.000/0001-91'])
        ->assertOk()
        ->assertJsonPath('identificacao.nome', 'BANCO DO BRASIL SA')
        ->assertJsonPath('identificacao.municipio', 'Brasília')
        ->assertJsonPath('ufs', ['DF'])
        ->assertJsonPath('preco_label', 'R$ 39,00');
});

it('recusa documento com dígito verificador errado antes de cobrar', function () {
    $this->actingAs(relTelaUser(true))
        ->postJson('/app/relatorios', ['documento' => '00000000000192', 'ufs' => ['SP'], 'finalidade' => 'Análise de risco do fornecedor.'])
        ->assertStatus(422)
        ->assertJsonPath('error', 'CNPJ inválido. Confira os dígitos.');
});

it('admin pede, é cobrado uma vez e recebe o pedido', function () {
    Queue::fake();
    relTelaFicha();
    $user = relTelaUser(true);

    $this->actingAs($user)
        ->postJson('/app/relatorios', ['documento' => '00000000000191', 'ufs' => ['SP'], 'finalidade' => 'Análise de risco do fornecedor.'])
        ->assertOk()
        ->assertJsonPath('pedido.status', 'fila');

    $pedido = RelatorioPedido::first();
    expect($pedido->ufs)->toBe(['SP'])
        ->and($pedido->dados_identificacao['uf'])->toBe('DF')
        ->and(round(app(SaldoService::class)->getBalance($user->fresh()), 2))->toBe(61.0);
});

it('permite pedidos de alvos diferentes em andamento e acompanha cada um pelo id', function () {
    Queue::fake();
    relTelaFicha();
    $user = relTelaUser(true);
    $ids = [];

    foreach (['00000000000191', '11222333000181'] as $documento) {
        $resposta = $this->actingAs($user)->postJson('/app/relatorios', [
            'documento' => $documento,
            'ufs' => ['SP'],
            'finalidade' => 'Análise de risco do fornecedor.',
        ])->assertOk()->assertJsonPath('pedido.status', 'fila');
        $ids[] = $resposta->json('pedido.id');
    }

    expect($ids[0])->not->toBe($ids[1]);
    expect(RelatorioPedido::whereIn('status', RelatorioPedido::ABERTOS)->count())->toBe(2);
    expect(round(app(SaldoService::class)->getBalance($user->fresh()), 2))->toBe(22.0);

    foreach ($ids as $id) {
        $this->getJson('/app/relatorios/'.$id)
            ->assertOk()->assertJsonPath('pedido.id', $id)->assertJsonPath('pedido.aberto', true);
    }

    Queue::assertPushed(App\Jobs\Relatorios\GerarRelatorioJob::class, 2);
});

it('a data informada retoma o pedido sem nova cobrança', function () {
    Queue::fake();
    $user = relTelaUser(true);
    $pedido = RelatorioPedido::create([
        'user_id' => $user->id, 'documento' => '52998224725', 'tipo_pessoa' => 'PF', 'ufs' => ['SP'],
        'finalidade' => 'Análise de risco do inquilino.', 'status' => RelatorioPedido::STATUS_AGUARDANDO_DADOS,
        'dados_identificacao' => ['confirmacoes' => 1], 'preco_cobrado' => 39,
    ]);

    $this->actingAs($user)->postJson("/app/relatorios/{$pedido->id}/dados", ['nascimento' => '1980-08-07'])
        ->assertOk()->assertJsonPath('pedido.status', 'processando');

    $pedido->refresh();
    expect($pedido->dados_identificacao['nascimento_iso'])->toBe('1980-08-07')
        ->and($pedido->dados_identificacao['confirmacoes_permitidas'])->toBe(2)
        ->and(round(app(SaldoService::class)->getBalance($user->fresh()), 2))->toBe(100.0);
    Queue::assertPushed(\App\Jobs\Relatorios\GerarRelatorioJob::class);
});

it('download é da conta: outra conta recebe 404', function () {
    Storage::fake('local');
    $dono = relTelaUser(true);
    Storage::disk('local')->put("arquivos/{$dono->id}/r.pdf", '%PDF-1.4 teste');
    $pedido = RelatorioPedido::create([
        'user_id' => $dono->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'ufs' => ['SP'],
        'finalidade' => 'Análise de risco.', 'status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => "arquivos/{$dono->id}/r.pdf",
    ]);

    $this->actingAs(relTelaUser(true))->get("/app/relatorios/{$pedido->id}/baixar")->assertNotFound();
    $this->actingAs($dono)->get("/app/relatorios/{$pedido->id}/baixar")->assertOk();
});

it('pré-visualiza o PDF arquivado da conta sem alterar o download ou cobrar novamente', function () {
    Storage::fake('local');
    $user = relTelaUser(true);
    $path = "arquivos/{$user->id}/r.pdf";
    $pdf = '%PDF-1.4 teste';
    Storage::disk('local')->put($path, $pdf);
    $pedido = RelatorioPedido::create([
        'user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'ufs' => ['SP'],
        'finalidade' => 'Análise de risco.', 'status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => $path,
    ]);

    $this->actingAs($user)->getJson("/app/relatorios/{$pedido->id}")
        ->assertOk()->assertJsonPath('pedido.preview_url', route('app.relatorios.visualizar', ['id' => $pedido->id]));
    $preview = $this->get("/app/relatorios/{$pedido->id}/visualizar")
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($preview->headers->get('Content-Disposition'))->toStartWith('inline;');
    expect($preview->streamedContent())->toBe($pdf);
    $download = $this->get("/app/relatorios/{$pedido->id}/baixar")->assertOk();
    expect($download->headers->get('Content-Disposition'))->toStartWith('attachment;');
    expect(round(app(SaldoService::class)->getBalance($user->fresh()), 2))->toBe(100.0);

    $this->actingAs(relTelaUser(true))->get("/app/relatorios/{$pedido->id}/visualizar")->assertNotFound();
});

it('pré-visualização respeita o gate e recusa PDFs pendentes ou excluídos', function () {
    Storage::fake('local');
    $user = relTelaUser(false);
    $path = "arquivos/{$user->id}/r.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 teste');
    $pedido = RelatorioPedido::create([
        'user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'ufs' => ['SP'],
        'finalidade' => 'Análise de risco.', 'status' => RelatorioPedido::STATUS_PRONTO, 'arquivo_path' => $path,
    ]);
    $this->actingAs($user)->get("/app/relatorios/{$pedido->id}/visualizar")->assertForbidden();

    config(['relatorios.liberado_para' => 'todos']);
    $pedido->update(['status' => RelatorioPedido::STATUS_PROCESSANDO]);
    $this->get("/app/relatorios/{$pedido->id}/visualizar")->assertNotFound();
    $this->getJson("/app/relatorios/{$pedido->id}")->assertOk()->assertJsonPath('pedido.preview_url', null);

    $pedido->update(['status' => RelatorioPedido::STATUS_PRONTO]);
    Storage::disk('local')->delete($path);
    $this->get("/app/relatorios/{$pedido->id}/visualizar")->assertNotFound();
    $pedido->update(['arquivo_path' => null]);
    $this->getJson("/app/relatorios/{$pedido->id}")->assertOk()->assertJsonPath('pedido.preview_url', null);
});

it('relatórios encontram nomes sem acento e documentos parciais apenas no acervo da conta', function () {
    $user = relTelaUser(true);
    $outro = relTelaUser(true);
    \App\Models\Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725',
        'nome' => 'João da Silva', 'ativo' => true,
    ]);
    \App\Models\Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'tipo_documento' => 'CNPJ', 'documento' => '00000000000191',
        'razao_social' => 'COMÉRCIO EXEMPLO LTDA', 'origem_tipo' => 'manual',
    ]);
    \App\Models\Cliente::create([
        'user_id' => $outro->id, 'tipo_pessoa' => 'PF', 'documento' => '11144477735',
        'nome' => 'João da Silva', 'ativo' => true,
    ]);

    $this->actingAs($user)->getJson('/app/relatorios/alvos?busca=joao%20silva')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.nome', 'João da Silva')
        ->assertJsonPath('data.0.documento', '52998224725')->assertJsonPath('data.0.origem', 'Cliente');
    $this->getJson('/app/relatorios/alvos?busca=comercio%20exemplo')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.origem', 'Participante')
        ->assertJsonPath('data.0.documento_formatado', '00.000.000/0001-91');
    $this->getJson('/app/relatorios/alvos?busca=2247')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.documento', '52998224725');
    expect(round(app(SaldoService::class)->getBalance($user->fresh()), 2))->toBe(100.0);
});

it('sugestões de relatórios não duplicam o mesmo documento nem incluem clientes inativos', function () {
    $user = relTelaUser(true);
    \App\Models\Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191',
        'razao_social' => 'EXEMPLO LTDA', 'ativo' => true,
    ]);
    \App\Models\Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'tipo_documento' => 'CNPJ', 'documento' => '00000000000191',
        'razao_social' => 'EXEMPLO LTDA', 'origem_tipo' => 'manual',
    ]);
    \App\Models\Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PF', 'documento' => '11144477735',
        'nome' => 'EXEMPLO INATIVO', 'ativo' => false,
    ]);

    $this->actingAs($user)->getJson('/app/relatorios/alvos?busca=exemplo')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.origem', 'Cliente');
});

it('sugestões de relatórios respeitam o gate e recusam busca longa', function () {
    $this->actingAs(relTelaUser(false))->getJson('/app/relatorios/alvos?busca=joao')->assertForbidden();
    $this->actingAs(relTelaUser(true))->getJson('/app/relatorios/alvos?busca=a')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/app/relatorios/alvos?busca='.str_repeat('a', 101))->assertUnprocessable();
});

it('busca de relatórios limita homônimos e indica nomes aproximados sem escolher o alvo', function () {
    $user = relTelaUser(true);
    for ($i = 0; $i < 12; $i++) {
        \App\Models\Cliente::create([
            'user_id' => $user->id, 'tipo_pessoa' => 'PF', 'documento' => str_pad((string) (10000 + $i), 11, '0', STR_PAD_LEFT),
            'nome' => 'João da Silva '.$i, 'ativo' => true,
        ]);
    }
    \App\Models\Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '29316596000204',
        'razao_social' => 'INPASA AGROINDUSTRIAL S A', 'ativo' => true,
    ]);

    $this->actingAs($user)->getJson('/app/relatorios/alvos?busca=joao')
        ->assertOk()->assertJsonCount(8, 'data')->assertJsonPath('aproximada', false);
    $this->getJson('/app/relatorios/alvos?busca=inpaza')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('aproximada', true)
        ->assertJsonPath('data.0.documento', '29316596000204');
    expect(RelatorioPedido::count())->toBe(0);
});

function relDescobertaMock(string $status = 'sucesso', float $preco = 1): Mockery\MockInterface
{
    $catalogo = Mockery::mock(App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('precoDe')->with('busca_cpf_por_nome', [], Mockery::any())->andReturn($preco);
    app()->instance(App\Services\Advocacia\CatalogoFontesAvulsas::class, $catalogo);
    $fonte = Mockery::mock(App\Services\Consultas\Fontes\Investigacao\BuscaCpfPorNomeFonte::class)->makePartial();
    $fonte->shouldReceive('pronta')->andReturn(true);
    $registry = Mockery::mock(App\Services\Consultas\FonteRegistry::class);
    $registry->shouldReceive('get')->with('busca_cpf_por_nome')->andReturn($fonte);
    $registry->shouldReceive('indisponivel')->with('busca_cpf_por_nome')->andReturn(false);
    app()->instance(App\Services\Consultas\FonteRegistry::class, $registry);
    $mensalidade = Mockery::mock(App\Services\Provedores\MensalidadeProvedorService::class);
    $mensalidade->shouldReceive('bloqueado')->with('skynet')->andReturn(false);
    app()->instance(App\Services\Provedores\MensalidadeProvedorService::class, $mensalidade);
    $rfb = Mockery::mock(App\Services\Rfb\ParticipacaoSocietaria::class);
    $rfb->shouldReceive('disponivel')->andReturn(true);
    $rfb->shouldReceive('buscarEmpresasPorRazaoSocial')->with('EMPRESA EXEMPLO LTDA')->andReturn([
        'status' => 'encontrado', 'empresas' => [['cnpj' => '00000000000191', 'razao_social' => 'EMPRESA EXEMPLO LTDA']],
    ]);
    app()->instance(App\Services\Rfb\ParticipacaoSocietaria::class, $rfb);
    $provider = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $resolver = Mockery::mock(App\Services\Consultas\ProviderResolver::class);
    $resolver->shouldReceive('resolver')->with('skynet')->andReturn($provider);
    app()->instance(App\Services\Consultas\ProviderResolver::class, $resolver);
    if ($status !== 'nao_chamar') {
        $provider->shouldReceive('consultar')->once()->with('/nome', ['argumento' => 'JOAO DA SILVA'])->andReturn(
            new App\Services\Consultas\Dto\RespostaProvider($status, 200, ['estruturado' => ['total' => 20, 'candidatos' => [
                ['cpf' => '52998224725', 'nome' => 'JOÃO DA SILVA', 'nascimento' => '10/05/1980', 'sexo' => 'M'],
                ['cpf' => '11144477735', 'nome' => 'JOAO DA SILVA', 'nascimento' => '12/08/1990', 'sexo' => 'M'],
                ['cpf' => '12345678901', 'nome' => 'JOAO DA SILVA'],
            ]]]),
        );
    } else {
        $provider->shouldNotReceive('consultar');
    }

    return $provider;
}

function relDescobertaPayload(array $alteracoes = []): array
{
    return array_replace([
        'nome' => 'João da Silva', 'tipo_pessoa' => 'PF', 'preco_confirmado' => 1,
        'finalidade' => 'Análise cadastral para contratação de serviços.',
        'idempotencia' => (string) Illuminate\Support\Str::uuid(),
    ], $alteracoes);
}

it('busca externa exige o gate e finalidade antes de qualquer chamada', function () {
    relDescobertaMock('nao_chamar');
    $this->actingAs(relTelaUser(false))->postJson('/app/relatorios/descobrir-alvo', relDescobertaPayload())->assertForbidden();
    $user = relTelaUser(true);
    $this->actingAs($user)->postJson('/app/relatorios/descobrir-alvo', relDescobertaPayload(['finalidade' => '']))->assertUnprocessable();
    $this->postJson('/app/relatorios/descobrir-alvo', relDescobertaPayload(['finalidade' => str_repeat(' ', 20)]))->assertUnprocessable();
    $this->postJson('/app/relatorios/descobrir-alvo', relDescobertaPayload(['nome' => 'João']))->assertUnprocessable();
    $this->postJson('/app/relatorios/descobrir-alvo', relDescobertaPayload(['preco_confirmado' => 0]))->assertUnprocessable();
    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe(100.0);
});

it('busca CPF retorna homônimos sem criar alvo e reenvio não cobra nem consulta de novo', function () {
    relDescobertaMock();
    $user = relTelaUser(true);
    $dados = relDescobertaPayload();
    $this->actingAs($user)->postJson('/app/relatorios/descobrir-alvo', $dados)
        ->assertOk()->assertJsonCount(2, 'candidatos')->assertJsonPath('total_origem', 20)
        ->assertJsonPath('candidatos.0.documento', '52998224725')->assertJsonPath('candidatos.0.nascimento', '10/05/1980');
    $this->postJson('/app/relatorios/descobrir-alvo', $dados)->assertOk()->assertJsonCount(2, 'candidatos');
    $this->postJson('/app/relatorios/descobrir-alvo', array_replace($dados, ['nome' => 'Maria da Silva']))->assertUnprocessable();
    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe(99.0)
        ->and(RelatorioPedido::count())->toBe(0)
        ->and(App\Models\Participante::where('user_id', $user->id)->count())->toBe(0);
});

it('falha da origem estorna exatamente uma vez inclusive no reenvio', function () {
    relDescobertaMock('fatal');
    $user = relTelaUser(true);
    $dados = relDescobertaPayload();
    $this->actingAs($user)->postJson('/app/relatorios/descobrir-alvo', $dados)->assertUnprocessable();
    $this->postJson('/app/relatorios/descobrir-alvo', $dados)->assertUnprocessable();
    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe(100.0)
        ->and(App\Models\SaldoTransacao::where('user_id', $user->id)->where('type', 'consulta_refund')->count())->toBe(1);
});

it('negativa válida da origem é uma busca concluída cobrada uma única vez', function () {
    relDescobertaMock('nao_encontrado');
    $user = relTelaUser(true);
    $dados = relDescobertaPayload();
    $this->actingAs($user)->postJson('/app/relatorios/descobrir-alvo', $dados)->assertOk()->assertJsonCount(0, 'candidatos');
    $this->postJson('/app/relatorios/descobrir-alvo', $dados)->assertOk();
    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe(99.0);
});

it('empresa por razão social usa a RFB gratuitamente sem consultar fonte privada', function () {
    relDescobertaMock('nao_chamar');
    $user = relTelaUser(true);
    $this->actingAs($user)->postJson('/app/relatorios/descobrir-alvo', relDescobertaPayload([
        'tipo_pessoa' => 'PJ', 'nome' => 'Empresa Exemplo Ltda', 'preco_confirmado' => 0, 'finalidade' => null,
    ]))->assertOk()->assertJsonPath('preco', 0)->assertJsonPath('candidatos.0.documento', '00000000000191');
    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe(100.0);
});

it('preço inclusivo do corporativo permite busca de CPF a zero', function () {
    relDescobertaMock('sucesso', 0);
    $user = relTelaUser(true);
    $this->actingAs($user)->postJson('/app/relatorios/descobrir-alvo', relDescobertaPayload(['preco_confirmado' => 0]))
        ->assertOk()->assertJsonPath('preco', 0);
    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe(100.0);
});

it('valida TJMS antes de cobrar e preserva dados declarados até os parâmetros SAJ', function () {
    Queue::fake();
    $svc = Mockery::mock(\App\Services\Relatorios\DadosCertidoesTjms::class)->makePartial();
    $svc->shouldReceive('campos')->andReturn(['nome', 'rg', 'rg_digito', 'cin_expedicao', 'genero', 'nome_mae', 'nome_pai', 'nascimento_iso']);
    app()->instance(\App\Services\Relatorios\DadosCertidoesTjms::class, $svc);
    $user = relTelaUser(true);
    $payload = ['documento' => '11144477735', 'ufs' => ['MS'], 'finalidade' => 'Análise autorizada para contratação.'];
    $this->actingAs($user)->postJson('/app/relatorios', $payload)->assertUnprocessable()->assertJsonValidationErrors(['rg', 'genero', 'nome_pai']);
    expect(RelatorioPedido::count())->toBe(0);
    $dados = ['nome' => 'Pessoa de Teste', 'rg' => '1234567', 'rg_digito' => '8', 'genero' => 'F', 'nome_mae' => 'Mãe de Teste', 'nome_pai' => 'Pai de Teste', 'nascimento_iso' => '1990-01-10'];
    $this->postJson('/app/relatorios', $payload + ['dados_tjms' => $dados])->assertOk();
    $pedido = RelatorioPedido::firstOrFail();
    expect($pedido->dados_identificacao)->toMatchArray($dados);
    $alvo = app(\App\Services\Relatorios\AlvoRelatorio::class)->montar($pedido, 'MS');
    $params = (new \App\Services\Consultas\Fontes\Advocacia\TjmsCriminalFonte)->params($alvo);
    expect($params)->toMatchArray(['modelo' => '92', 'rg' => '1234567-8', 'genero' => 'F', 'nome_mae' => 'Mãe de Teste', 'nome_pai' => 'Pai de Teste', 'birthdate' => '1990-01-10']);
    $civel = (new \App\Services\Consultas\Fontes\Advocacia\TjmsCivelDiretaFonte)->params($alvo);
    expect($civel)->not->toHaveKeys(['nome_mae', 'nome_pai', 'birthdate']);
    $transacoes = \App\Models\SaldoTransacao::count();
    $this->postJson('/app/relatorios', $payload + ['dados_tjms' => $dados])->assertOk()->assertJsonPath('pedido.id', $pedido->id);
    expect(RelatorioPedido::count())->toBe(1)->and(\App\Models\SaldoTransacao::count())->toBe($transacoes);
});

it('expõe certidão posterior no mesmo relatório sem criar pedido nem débito', function () {
    Queue::fake();
    $user = relTelaUser(true);
    $pedido = app(\App\Services\Relatorios\RelatorioPedidoService::class)->abrir($user, $user, [
        'documento' => '11144477735', 'tipo_pessoa' => 'PF', 'ufs' => [], 'finalidade' => 'Consulta autorizada para contratação.',
    ]);
    $lote = \App\Models\ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'origem' => 'relatorio']);
    $pedido->update(['lotes' => ['principal' => [$lote->id]], 'status' => 'pronto', 'arquivo_path' => 'arquivos/teste.pdf']);
    $certidao = \App\Models\CertidaoPedido::create([
        'user_id' => $user->id, 'consulta_lote_id' => $lote->id, 'tipo' => 'certidao_tjms_criminal',
        'alvo_tipo' => $pedido->alvo_tipo, 'alvo_documento' => $pedido->documento,
        'estado' => \App\Models\CertidaoPedido::SOLICITADA,
    ]);
    $transacoes = \App\Models\SaldoTransacao::count();
    $this->actingAs($user)->getJson('/app/relatorios/'.$pedido->id)->assertOk()
        ->assertJsonPath('pedido.certidoes_posteriores.0.estado', \App\Models\CertidaoPedido::SOLICITADA);
    $certidao->update(['estado' => \App\Models\CertidaoPedido::BAIXADA, 'arquivo_path' => 'comprovantes/teste.pdf']);
    $this->getJson('/app/relatorios/'.$pedido->id)->assertOk()
        ->assertJsonPath('pedido.certidoes_posteriores.0.estado', \App\Models\CertidaoPedido::BAIXADA)
        ->assertJsonPath('pedido.certidoes_posteriores.0.url', '/app/consulta/lote/'.$lote->id);
    expect(RelatorioPedido::count())->toBe(1)->and(\App\Models\SaldoTransacao::count())->toBe($transacoes);
    $this->actingAs(relTelaUser(true))->getJson('/app/relatorios/'.$pedido->id)->assertNotFound();
});

it('o acompanhamento traz a trilha só quando a tela pede', function () {
    $user = relTelaUser(true);
    $pedido = RelatorioPedido::create([
        'user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'ufs' => ['SP'],
        'finalidade' => 'Análise de risco.', 'status' => RelatorioPedido::STATUS_PROCESSANDO,
        'etapa' => RelatorioPedido::ETAPA_PRINCIPAL, 'preco_cobrado' => 39,
    ]);

    $this->actingAs($user)->getJson("/app/relatorios/{$pedido->id}?trilha=1")
        ->assertOk()
        ->assertJsonPath('pedido.trilha.etapas.1.estado', 'atual')
        ->assertJsonPath('pedido.trilha.ufs.SP.estado', 'aguardando');
    $this->getJson("/app/relatorios/{$pedido->id}")
        ->assertOk()
        ->assertJsonMissingPath('pedido.trilha');
});

it('a tela monta a trilha só do pedido selecionado, nunca do histórico', function () {
    $user = relTelaUser(true);
    $pedido = RelatorioPedido::create([
        'user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'ufs' => ['SP'],
        'finalidade' => 'Análise de risco.', 'status' => RelatorioPedido::STATUS_PROCESSANDO,
        'etapa' => RelatorioPedido::ETAPA_PRINCIPAL, 'preco_cobrado' => 39,
    ]);
    $trilha = Mockery::mock(App\Services\Relatorios\TrilhaRelatorio::class);
    $trilha->shouldReceive('montar')->once()->andReturn(['etapas' => []]);
    app()->instance(App\Services\Relatorios\TrilhaRelatorio::class, $trilha);

    $this->actingAs($user)->get("/app/relatorios?pedido={$pedido->id}")->assertOk();
});

it('trilha que quebra não derruba o acompanhamento: o pedido volta sem ela', function () {
    $user = relTelaUser(true);
    $pedido = RelatorioPedido::create([
        'user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'ufs' => ['SP'],
        'finalidade' => 'Análise de risco.', 'status' => RelatorioPedido::STATUS_PROCESSANDO,
        'etapa' => RelatorioPedido::ETAPA_PRINCIPAL, 'preco_cobrado' => 39,
    ]);
    $trilha = Mockery::mock(App\Services\Relatorios\TrilhaRelatorio::class);
    $trilha->shouldReceive('montar')->andThrow(new RuntimeException('cache fora do ar'));
    app()->instance(App\Services\Relatorios\TrilhaRelatorio::class, $trilha);

    $this->actingAs($user)->getJson("/app/relatorios/{$pedido->id}?trilha=1")
        ->assertOk()
        ->assertJsonPath('pedido.id', $pedido->id)
        ->assertJsonMissingPath('pedido.trilha');
    $this->get("/app/relatorios?pedido={$pedido->id}")->assertOk();
});

it('cliente vê os cinco produtos selecionáveis quando os gates comerciais estão abertos', function () {
    foreach (['liberado_para', 'completo.liberado_para', 'bens.liberado_para', 'inquilino.liberado_para', 'imovel.liberado_para'] as $chave) {
        config()->set('relatorios.'.$chave, 'todos');
    }
    $this->actingAs(relTelaUser(false))->get('/app/relatorios')->assertOk()
        ->assertSee('id="rel-form"', false)
        ->assertSee('Escolher Essencial')->assertSee('Escolher Completo')
        ->assertSee('Escolher Busca de bens')->assertSee('Escolher Inquilino')
        // O Dossiê Judicial saiu da tela com o redesenho dos PDFs (0e955d2db).
        ->assertDontSee('id="rel-judicial-titulo"', false)
        ->assertDontSee('Escolher Judicial');
    expect(App\Services\Relatorios\PedidoRelatorioImovel::liberadoPara(auth()->user()))->toBeTrue();
    expect(App\Services\Relatorios\RelatorioPedidoService::bensLiberado(null))->toBeFalse();
});

/** A página do Estúdio com todos os produtos abertos e o portão do Conhecer escolhido. */
function relTelaEstudio(string $portao): User
{
    foreach (['completo.liberado_para', 'bens.liberado_para', 'inquilino.liberado_para', 'imovel.liberado_para'] as $chave) {
        config()->set('relatorios.'.$chave, 'todos');
    }
    config()->set('relatorios.conhecer.liberado_para', $portao);
    $user = relTelaUser(true);
    app(App\Services\Accounts\AccountService::class)->ensureForOwner($user);

    return $user;
}

it('portão admin: Relatórios mostra os quatro produtos na ordem, com o preço da config, e as situações', function () {
    $pagina = $this->actingAs(relTelaEstudio('admin'))->get('/app/relatorios/historico?estudio=1')->assertOk()
        ->assertSeeInOrder(['data-conhecer="PJ"', 'Conhecer Empresa', 'data-conhecer="PF"', 'Conhecer Pessoa', 'Encontrar Bens', 'Conhecer Imóvel',
            'Para Cada Situação', 'Contratar Fornecedor', 'Aprovar Inquilino', 'Cobrar Devedor', 'Em Breve', 'O Que Você Recebe', 'id="pedidos"'], false)
        ->assertSee('data-checagem', false)
        ->assertSee('data-relacao="fornecedor"', false)
        ->assertSee('data-relacao="devedor"', false)
        ->assertSee('estudio-conhecer.js', false)->assertSee('data-conhecer-folha', false)
        ->assertSee('id="conFichas"', false)->assertSee('estudio-fichas.js', false)->assertDontSee('conFiltro', false)
        ->assertDontSee('Essencial')->assertDontSee('Completo')
        ->assertDontSee('R$ 9,90</b>', false)->assertDontSee('axa de');
    foreach (['bens' => 'relatorios.bens.precos.base', 'imovel' => 'relatorios.imovel.precos.base'] as $tipo => $preco) {
        expect($pagina->viewData('conhecer')['cartoes'][$tipo]['preco'])->toBe((float) config($preco));
        $pagina->assertSee(e(route('app.relatorios.index', ['tipo' => $tipo, 'estudio' => 1])), false);
    }
    expect($pagina->viewData('conhecer')['cartoes']['PJ']['preco'])->toBe(39.0)
        ->and(array_keys($pagina->viewData('conhecer')['cartoes']))->toBe(['PJ', 'PF', 'bens', 'imovel']);
});

it('portão ninguem: Relatórios continua a página de antes', function () {
    $this->actingAs(relTelaEstudio('ninguem'))->get('/app/relatorios/historico?estudio=1')->assertOk()
        ->assertSeeInOrder(['Checagem de Empresa', 'data-checagem', 'Essencial', 'Completo', 'Busca de Bens', 'Compra de Imóvel', 'Inquilino', 'id="pedidos"'], false)
        ->assertDontSee('data-conhecer', false)->assertDontSee('/css/estudio-conhecer.css', false)->assertDontSee('Para Cada Situação');
});

it('Meus Pedidos lista o Conhecer com a resposta dele e o endereço do resultado', function (string $codigo, string $rotulo, string $tom) {
    $user = relTelaEstudio('admin');
    $pedido = (new RelatorioPedido)->forceFill([
        'user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'tipo' => 'essencial', 'ufs' => ['SP'],
        'finalidade' => 'Cadastro Novo', 'status' => 'pronto', 'semaforo' => ['parar' => 'vermelho', 'nada' => 'verde'][$codigo] ?? 'amarelo',
        'preco_cobrado' => 39, 'nome_informado' => 'Horizonte Alimentos',
        'achados' => ['resposta' => $codigo, 'rotulo' => $rotulo, 'motivos' => [['texto' => 'Motivo guardado']]],
        'composicao' => ['opcoes' => ['modelo' => 'conhecer', 'relacao' => 'cliente', 'credito' => false]],
    ]);
    $pedido->save();
    $url = '/app/relatorios/historico?estudio=1';

    $linha = $this->actingAs($user)->get($url)->assertOk()->assertDontSee('Motivo guardado')->viewData('pedidos')[0];
    expect($linha)->toMatchArray(['tipo' => 'Conhecer Empresa', 'selo' => $rotulo, 'tom' => $tom, 'href' => "/app/relatorios/{$pedido->id}/resultado?estudio=1"]);

    config()->set('relatorios.conhecer.liberado_para', 'ninguem');
    // Quem pagou continua abrindo o resultado com o portão fechado.
    expect($this->get($url)->viewData('pedidos')[0]['href'])->toBe("/app/relatorios/{$pedido->id}/resultado?estudio=1");
})->with([
    ['parar', 'Restrição Encontrada', 'rs'], ['conferir', 'Pontos de Atenção', 'at'],
    ['falta', 'Falta Resposta', 'nao'], ['nada', 'Nada Contra', 'ok'],
]);

it('o filtro Essencial do histórico não traz o Conhecer', function () {
    $user = relTelaEstudio('admin');
    foreach ([null, ['opcoes' => ['modelo' => 'conhecer', 'relacao' => 'cliente', 'credito' => false]]] as $composicao) {
        $pedidos[] = RelatorioPedido::create(['user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'tipo' => 'essencial',
            'ufs' => ['SP'], 'finalidade' => 'Análise de risco.', 'status' => 'pronto', 'preco_cobrado' => 39, 'composicao' => $composicao]);
    }

    $this->actingAs($user)->get('/app/relatorios/historico?tipo=essencial')->assertOk()
        ->assertViewHas('historico', fn ($h) => array_column($h, 'id') === [$pedidos[0]->id]);
    $this->get('/app/relatorios/historico')->assertViewHas('historico', fn ($h) => count($h) === 2);
});
