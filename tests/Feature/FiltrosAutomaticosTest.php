<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\MonitoramentoConsulta;
use App\Models\RelatorioPedido;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    $this->user = User::factory()->create(['is_admin' => true]);
    $this->cliente = Cliente::create(['user_id' => $this->user->id, 'tipo_pessoa' => 'PF', 'nome' => 'Lúcia Helena', 'documento' => '00801432294']);
    $this->actingAs($this->user);
});

it('busca monitoramento além da página atual, combina filtros e isola contas', function () {
    $alvo = MonitoramentoConsulta::create(['user_id' => $this->user->id, 'cliente_id' => $this->cliente->id, 'tipo' => 'assinatura', 'status' => 'sucesso', 'creditos_cobrados' => 2]);
    foreach (range(1, 22) as $i) {
        MonitoramentoConsulta::create(['user_id' => $this->user->id, 'tipo' => 'avulso', 'status' => 'erro', 'creditos_cobrados' => 1]);
    }
    MonitoramentoConsulta::create(['user_id' => User::factory()->create()->id, 'cliente_id' => $this->cliente->id, 'tipo' => 'assinatura', 'status' => 'sucesso', 'creditos_cobrados' => 2]);
    $this->get('/app/monitoramento/historico')->assertOk()->assertViewHas('consultas', fn ($p) => ! $p->pluck('id')->contains($alvo->id));
    foreach (['lucia', '008.014.322-94'] as $busca) {
        $this->get('/app/monitoramento/historico?'.http_build_query(['busca' => $busca, 'tipo' => 'assinatura', 'status' => 'sucesso']))
            ->assertOk()->assertViewHas('consultas', fn ($p) => $p->total() === 1 && $p->first()->id === $alvo->id)
            ->assertViewHas('totalCreditos', fn ($v) => (float) $v === 2.0)->assertSee('Lúcia Helena')->assertDontSee('Cadastral+');
    }
    $this->get('/app/monitoramento/historico?busca=lucia&status=erro')->assertOk()->assertViewHas('consultas', fn ($p) => $p->total() === 0);
});

it('ignora acentos no histórico de relatórios e nos arquivos', function () {
    (new RelatorioPedido)->forceFill(['user_id' => $this->user->id, 'documento' => $this->cliente->documento, 'tipo_pessoa' => 'PF', 'tipo' => 'essencial', 'ufs' => ['SP'], 'finalidade' => 'Análise de teste', 'status' => 'fila', 'preco_cobrado' => 39, 'nome_informado' => 'Lúcia Helena'])->save();
    $this->get('/app/relatorios/historico?busca=lucia')->assertOk()->assertViewHas('paginacao', fn ($p) => $p->total() === 1);
    Storage::disk('local')->put('arquivos/'.$this->user->id.'/Lúcia.txt', 'Fixture');
    $this->get('/app/arquivos?q=lucia')->assertOk()->assertViewHas('arquivos', fn ($p) => $p->total() === 1);
});

it('entrega formulários automáticos nas cinco listagens e exporta fixtures quando solicitado', function () {
    $rotas = ['/app/monitoramento/historico', '/app/relatorios/historico', '/app/arquivos', '/app/clientes', '/app/participantes'];
    $fixtures = [];
    foreach ($rotas as $rota) {
        $full = $this->get($rota)->assertOk()->assertSee('data-filtros-auto', false);
        $partial = $this->get($rota, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('data-filtros-auto', false);
        $fixtures[$rota] = ['layout' => $full->getContent(), 'partial' => $partial->getContent()];
        $this->flushHeaders();
    }
    if ($path = getenv('FILTROS_FIXTURE')) {
        file_put_contents($path, json_encode($fixtures));
    }
});
