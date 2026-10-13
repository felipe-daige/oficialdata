<?php

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Relatorios\AprofundamentoSocios;
use App\Services\Relatorios\DescobrirAlvoRelatorio;
use App\Services\Relatorios\MontarRelatorioBens;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config()->set('services.gemini.key', '');
    $this->owner = User::factory()->create(['is_admin' => true, 'cnpj' => '11222333000181', 'empresa' => 'TESTE']);
    app(SaldoService::class)->add($this->owner, 500);
    $lote = ConsultaLote::create(['user_id' => $this->owner->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    $this->resultado = ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_documento' => '00000000000191', 'status' => 'sucesso',
        'resultado_dados' => ['qsa' => [
            ['nome' => 'MARIA TESTE SILVA', 'cpf_cnpj' => '***.982.247-**', 'tipo' => 'PF'],
            ['nome' => 'EMPRESA SÓCIA', 'cpf_cnpj' => '11222333000181', 'tipo' => 'PJ'],
        ]]]);
    $this->origem = RelatorioPedido::create(['user_id' => $this->owner->id, 'tipo' => 'bens', 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191',
        'nome_informado' => 'EMPRESA ALVO', 'status' => 'pronto', 'arquivo_path' => 'original.pdf', 'ufs' => ['SP'],
        'finalidade' => 'Execução judicial da empresa', 'lotes' => ['identificacao' => [$lote->id]]]);
    $this->descoberta = Mockery::mock(DescobrirAlvoRelatorio::class);
    $this->descoberta->shouldReceive('opcoes')->andReturn(['PF' => ['disponivel' => true, 'preco' => 1]]);
    app()->instance(DescobrirAlvoRelatorio::class, $this->descoberta);
});

function socioBuscar($teste, array $candidatos = []): array
{
    $teste->descoberta->shouldReceive('executar')->once()->andReturn(['success' => true, 'preco' => 1, 'candidatos' => $candidatos ?: [
        ['nome' => 'Maria Teste Silva', 'documento' => '52998224725', 'documento_formatado' => '529.982.247-25', 'nascimento' => '1980-01-02'],
    ]]);
    $servico = app(AprofundamentoSocios::class);
    $dados = ['socio' => $servico->socios($teste->origem)[0]['chave'], 'idempotencia' => (string) Str::uuid(),
        'finalidade' => 'Apuração patrimonial para execução judicial', 'preco_confirmado' => 1];
    $r = $servico->buscar($teste->origem, $teste->owner, $teste->owner, $dados);

    return [$r, $dados];
}

function socioSelecao(array $r): array
{
    return ['token_selecao' => $r['token_selecao'], 'documento' => '52998224725', 'identidade_confirmada' => true];
}

it('lista somente PF do QSA sem executar descoberta ou cobrar', function () {
    $this->actingAs($this->owner)->getJson('/app/relatorios/'.$this->origem->id.'/socios')
        ->assertOk()->assertJsonCount(1, 'socios')->assertJsonPath('socios.0.mascara', '***982247**')->assertJsonCount(0, 'anexos');
    expect(app(SaldoService::class)->getBalance($this->owner->fresh()))->toBe(500.0);
    Queue::assertNothingPushed();
});

it('protege conta, gate admin e relatório pronto de empresa', function () {
    $outra = User::factory()->create(['is_admin' => true, 'cnpj' => '11222333000181', 'empresa' => 'TESTE']);
    $this->actingAs($outra)->getJson('/app/relatorios/'.$this->origem->id.'/socios')->assertNotFound();
    $this->owner->update(['is_admin' => false]);
    $this->actingAs($this->owner->fresh())->getJson('/app/relatorios/'.$this->origem->id.'/socios')->assertForbidden();
    $this->owner->update(['is_admin' => true]);
    foreach ([['tipo_pessoa' => 'PF'], ['status' => 'processando']] as $atributos) {
        $p = $this->origem->replicate()->fill($atributos);
        $p->save();
        expect(fn () => app(AprofundamentoSocios::class)->listar($p, $this->owner))->toThrow(ValidationException::class);
    }
});

it('filtra nome e máscara e reaproveita a descoberta sem repetir cobrança', function () {
    [$r, $dados] = socioBuscar($this, [
        ['nome' => 'Maria Teste Silva', 'documento' => '52998224725'],
        ['nome' => 'Maria Teste Silva', 'documento' => '11144477735'],
        ['nome' => 'Outra Pessoa', 'documento' => '52998224725'],
    ]);
    $s = app(AprofundamentoSocios::class);
    expect($r['candidatos'])->toHaveCount(1)->and($r['confirmacao_obrigatoria'])->toBeTrue()
        ->and($s->buscar($this->origem, $this->owner, $this->owner, $dados))->toBe($r);
    expect(fn () => $s->buscar($this->origem, $this->owner, $this->owner, array_replace($dados, ['preco_confirmado' => 2])))
        ->toThrow(ValidationException::class);
});

it('mantém homônimos para escolha e não permite identidade automática, CPF forjado ou token de outro ator', function () {
    $this->resultado->update(['resultado_dados' => ['qsa' => [['nome' => 'MARIA TESTE SILVA', 'tipo' => 'PF']]]]);
    [$r] = socioBuscar($this, [['nome' => 'Maria Teste Silva', 'documento' => '52998224725'], ['nome' => 'Maria Teste Silva', 'documento' => '11144477735']]);
    expect($r['candidatos'])->toHaveCount(2);
    $s = app(AprofundamentoSocios::class);
    $selecao = socioSelecao($r);
    foreach ([['identidade_confirmada' => false], ['documento' => '12345678909'], ['token_selecao' => str_repeat('a', 64)]] as $mudanca) {
        expect(fn () => $s->orcar($this->origem, $this->owner, $this->owner, array_replace($selecao, $mudanca)))->toThrow(ValidationException::class);
    }
    $ator = User::factory()->create();
    expect(fn () => $s->orcar($this->origem, $this->owner, $ator, $selecao))->toThrow(ValidationException::class);
    Cache::forget('relatorio:socio:'.$r['token_selecao']);
    expect(fn () => $s->orcar($this->origem, $this->owner, $this->owner, $selecao))->toThrow(ValidationException::class);
});

it('CPF publicado não chama busca nominal mas continua exigindo confirmação', function () {
    $this->resultado->update(['resultado_dados' => ['qsa' => [['nome' => 'MARIA TESTE SILVA', 'tipo' => 'PF', 'cpf_cnpj' => '52998224725']]]]);
    $s = app(AprofundamentoSocios::class);
    $r = $s->buscar($this->origem, $this->owner, $this->owner, ['socio' => $s->socios($this->origem)[0]['chave'],
        'idempotencia' => (string) Str::uuid(), 'finalidade' => 'Execução judicial', 'preco_confirmado' => 0]);
    expect($r['preco'])->toBe(0)->and($r['confirmacao_obrigatoria'])->toBeTrue()->and($r['candidatos'])->toHaveCount(1);
    $this->actingAs($this->owner)->postJson('/app/relatorios/'.$this->origem->id.'/socios/orcamento', array_replace(socioSelecao($r), ['identidade_confirmada' => false]))->assertUnprocessable();
});

it('contrata uma vez com orçamento atual, sem cartórios e preserva o PDF da empresa', function () {
    [$r] = socioBuscar($this);
    $s = app(AprofundamentoSocios::class);
    $dados = socioSelecao($r);
    $preco = $s->orcar($this->origem, $this->owner, $this->owner, $dados)['preco']['total'];
    expect(fn () => $s->contratar($this->origem, $this->owner, $this->owner, $dados + ['preco_confirmado' => $preco + 1]))->toThrow(ValidationException::class);
    expect(RelatorioPedido::count())->toBe(1);
    $p = $s->contratar($this->origem, $this->owner, $this->owner, $dados + ['preco_confirmado' => $preco]);
    $repetido = $s->contratar($this->origem, $this->owner, $this->owner, $dados + ['preco_confirmado' => $preco]);
    expect($p->id)->toBe($repetido->id)->and(RelatorioPedido::count())->toBe(2)->and($p->ufs)->toBe([])
        ->and(data_get($p->composicao, 'opcoes.ufs_imoveis'))->toBe([])
        ->and(data_get($p->composicao, 'socio_anexo.pedido_origem_id'))->toBe($this->origem->id)
        ->and($p->rotuloTipo())->toContain('Anexo de sócio')
        ->and(app(SaldoService::class)->getBalance($this->owner->fresh()))->toBe(round(500 - $preco, 2))
        ->and($this->origem->fresh()->arquivo_path)->toBe('original.pdf');
    $list = $s->listar($this->origem, $this->owner);
    expect($list['anexos'])->toHaveCount(1)->and($list['anexos'][0]['socio_anexo_origem_id'])->toBe($this->origem->id);
});

it('bloqueia outra busca já aberta deste CPF sem vincular pedido alheio', function () {
    [$r] = socioBuscar($this);
    $s = app(AprofundamentoSocios::class);
    $dados = socioSelecao($r);
    $preco = $s->orcar($this->origem, $this->owner, $this->owner, $dados)['preco']['total'];
    app(RelatorioPedidoService::class)->abrir($this->owner, $this->owner, ['tipo' => 'bens', 'tipo_pessoa' => 'PF', 'documento' => $dados['documento'], 'ufs' => [], 'finalidade' => 'Pesquisa patrimonial independente']);
    expect(fn () => $s->contratar($this->origem, $this->owner, $this->owner, $dados + ['preco_confirmado' => $preco]))->toThrow(ValidationException::class);
    expect($s->listar($this->origem, $this->owner)['anexos'])->toBe([]);
});

it('PDF do anexo identifica a origem e omite contatos e familiares', function () {
    [$r] = socioBuscar($this);
    $s = app(AprofundamentoSocios::class);
    $dados = socioSelecao($r);
    $preco = $s->orcar($this->origem, $this->owner, $this->owner, $dados)['preco']['total'];
    $p = $s->contratar($this->origem, $this->owner, $this->owner, $dados + ['preco_confirmado' => $preco]);
    $p->update(['dados_identificacao' => ['nome' => 'Maria Teste Silva', 'telefone' => 'CONTATO SECRETO', 'familiares' => ['FAMILIAR SECRETO']]]);
    $l = ConsultaLote::create(['user_id' => $this->owner->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    ConsultaResultado::create(['consulta_lote_id' => $l->id, 'status' => 'sucesso', 'alvo_documento' => $p->documento,
        'resultado_dados' => ['investigativa_cpf' => ['comprovante_arquivo' => "comprovantes/{$this->owner->id}/cadastro-privado.pdf"]]]);
    $p->update(['lotes' => ['identificacao' => [$l->id]]]);
    $pdfDados = app(MontarRelatorioBens::class)->dados($p);
    expect($pdfDados['anexos'])->toBe([]);
    $html = view('reports.relatorio.bens', $pdfDados)->render();
    expect($html)->toContain('ANEXO DO SÓCIO')->toContain('EMPRESA ALVO')->toContain('pedido #'.$this->origem->id)
        ->toContain('Bens do sócio não são bens da empresa de origem')->not->toContain('CONTATO SECRETO')->not->toContain('FAMILIAR SECRETO');
    expect(strlen(App\Support\Reports\ParecerPdf::render('reports.relatorio.bens', app(MontarRelatorioBens::class)->dados($p))))->toBeGreaterThan(1024);
});

it('HTTP confirma preço e cria um pedido de anexo com identidade declarada', function () {
    [$r] = socioBuscar($this);
    $url = '/app/relatorios/'.$this->origem->id.'/socios';
    $this->actingAs($this->owner);
    $this->postJson($url.'/orcamento', socioSelecao($r))->assertOk();
    $preco = app(AprofundamentoSocios::class)->orcar($this->origem, $this->owner, $this->owner, socioSelecao($r))['preco']['total'];
    $dados = socioSelecao($r) + ['preco_confirmado' => $preco];
    $resposta = $this->postJson($url, $dados)->assertOk()->assertJsonPath('pedido.socio_anexo_origem_id', $this->origem->id)->assertJsonPath('pedido.ufs', []);
    $this->postJson($url, $dados)->assertOk()->assertJsonPath('pedido.id', $resposta->json('pedido.id'));
    expect(RelatorioPedido::count())->toBe(2);
});

it('reaproveita nascimento sugerido sem confirmar identidade ou repetir busca nominal', function () {
    [$r] = socioBuscar($this);
    $s = app(AprofundamentoSocios::class);
    $dados = socioSelecao($r);
    $preco = $s->orcar($this->origem, $this->owner, $this->owner, $dados)['preco']['total'];
    $p = $s->contratar($this->origem, $this->owner, $this->owner, $dados + ['preco_confirmado' => $preco]);
    $l = ConsultaLote::create(['user_id' => $this->owner->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    $p->update(['status' => 'processando', 'lotes' => ['identificacao' => [$l->id]]]);
    $comp = Mockery::mock(App\Services\Relatorios\ComposicaoEssencial::class)->makePartial();
    $comp->shouldReceive('buscaPorNome')->andReturn('busca_cpf_por_nome');
    $comp->shouldReceive('confirmacaoPf')->andReturn([]);
    app()->instance(App\Services\Relatorios\ComposicaoEssencial::class, $comp);
    Bus::fake();
    app()->call([new GerarRelatorioJob($p->id), 'handle']);
    expect($p->fresh()->etapa)->toBe('principal')->and($p->fresh()->ufs)->toBe([])
        ->and(data_get($p->fresh()->dados_identificacao, 'nascimento_iso'))->toBe('1980-01-02')
        ->and(data_get($p->fresh()->dados_identificacao, 'nascimento_confirmado'))->toBeFalse()
        ->and(ConsultaLote::where('user_id', $this->owner->id)->count())->toBe(2);
});

it('divergência de nome interrompe antes da pesquisa patrimonial e devolve o preço', function () {
    [$r] = socioBuscar($this);
    $s = app(AprofundamentoSocios::class);
    $dados = socioSelecao($r);
    $preco = $s->orcar($this->origem, $this->owner, $this->owner, $dados)['preco']['total'];
    $p = $s->contratar($this->origem, $this->owner, $this->owner, $dados + ['preco_confirmado' => $preco]);
    $l = ConsultaLote::create(['user_id' => $this->owner->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    ConsultaResultado::create(['consulta_lote_id' => $l->id, 'status' => 'sucesso', 'alvo_documento' => $p->documento,
        'resultado_dados' => ['investigativa_cpf' => ['nome' => 'OUTRA PESSOA', 'nascimento' => '1980-01-02']]]);
    $p->update(['status' => 'processando', 'lotes' => ['identificacao' => [$l->id]]]);
    Bus::fake();
    app()->call([new GerarRelatorioJob($p->id), 'handle']);
    expect($p->fresh()->status)->toBe('falhou')->and($p->fresh()->estornado_em)->not->toBeNull()
        ->and($p->fresh()->lotesDa('principal'))->toBe([])
        ->and(app(SaldoService::class)->getBalance($this->owner->fresh()))->toBe(500.0);
});
