<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\EfdImportacao;
use App\Models\MonitoramentoConsulta;
use App\Models\NfeConsulta;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Models\XmlImportacao;
use App\Models\XmlNota;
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

it('filtra importações por nome sem acento, arquivo, tipo e competência', function () {
    $efd = EfdImportacao::create(['user_id' => $this->user->id, 'cliente_id' => $this->cliente->id, 'filename' => 'lucia-sped.txt', 'tipo_efd' => 'EFD ICMS/IPI', 'periodo_inicio' => '2026-09-01', 'periodo_fim' => '2026-09-30', 'status' => 'concluido']);
    EfdImportacao::create(['user_id' => User::factory()->create()->id, 'filename' => 'lucia-sped.txt', 'tipo_efd' => 'EFD ICMS/IPI', 'status' => 'concluido']);
    $xml = XmlImportacao::create(['user_id' => $this->user->id, 'filename' => 'notas.zip', 'tipo_documento' => 'nfe', 'status' => 'concluido']);
    XmlNota::create(['user_id' => $this->user->id, 'cliente_id' => $this->cliente->id, 'importacao_xml_id' => $xml->id, 'chave_acesso' => str_repeat('9', 44), 'tipo_documento' => 'nfe', 'numero_documento' => '1', 'modelo' => '55', 'serie' => '1', 'data_emissao' => '2026-09-15', 'valor_total' => 1, 'tipo_nota' => 0, 'emit_documento' => '13305697000150', 'dest_documento' => $this->cliente->documento]);
    $this->get('/app/importacao/historico?busca=lucia&tipo=efd&competencia=2026-09')->assertOk()
        ->assertViewHas('importacoes', fn ($p) => $p->count() === 1 && $p->first()['id'] === $efd->id && $p->first()['_tipo'] === 'efd');
    $this->get('/app/importacao/historico?busca=helena&tipo=xml&competencia=2026-09')->assertOk()
        ->assertViewHas('importacoes', fn ($p) => $p->count() === 1 && $p->first()['id'] === $xml->id);
    $this->get('/app/importacao/historico?busca=notas.zip&competencia=2026-10')->assertOk()->assertSee('Nenhuma importação encontrada para estes filtros');
});

it('encontra cliente PF e partes no clearance em lote e avulso', function () {
    foreach (['lote', 'avulsa'] as $origem) {
        $lote = ConsultaLote::create(['user_id' => $this->user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 2, 'resultado_resumo' => ['fluxo_origem' => $origem]]);
        NfeConsulta::create(['user_id' => $this->user->id, 'cliente_id' => $this->cliente->id, 'consulta_lote_id' => $lote->id, 'chave_acesso' => str_repeat($origem === 'lote' ? '1' : '2', 44), 'numero' => '123', 'status' => 'AUTORIZADA', 'emit_nome' => 'Comércio São João', 'emit_cnpj' => '13305697000150']);
        $rota = $origem === 'lote' ? '/app/clearance/notas/historico' : '/app/clearance/buscar/historico';
        $chave = $origem === 'lote' ? 'lotes' : 'consultas';
        foreach (['lucia', 'sao joao', '13.305.697/0001-50'] as $busca) {
            $this->get($rota.'?'.http_build_query(['busca' => $busca]))->assertOk()->assertViewHas($chave, fn ($p) => $p->total() === 1);
        }
        $this->get($rota.'?busca=inexistente')->assertOk()->assertViewHas($chave, fn ($p) => $p->total() === 0);
    }
});

it('ignora acentos no histórico de relatórios e nos arquivos', function () {
    (new RelatorioPedido)->forceFill(['user_id' => $this->user->id, 'documento' => $this->cliente->documento, 'tipo_pessoa' => 'PF', 'tipo' => 'essencial', 'ufs' => ['SP'], 'finalidade' => 'Análise de teste', 'status' => 'fila', 'preco_cobrado' => 39, 'nome_informado' => 'Lúcia Helena'])->save();
    $this->get('/app/relatorios/historico?busca=lucia')->assertOk()->assertViewHas('paginacao', fn ($p) => $p->total() === 1);
    Storage::disk('local')->put('arquivos/'.$this->user->id.'/Lúcia.txt', 'Fixture');
    $this->get('/app/arquivos?q=lucia')->assertOk()->assertViewHas('arquivos', fn ($p) => $p->total() === 1);
});

it('entrega formulários automáticos nas oito listagens e exporta fixtures quando solicitado', function () {
    $rotas = ['/app/monitoramento/historico', '/app/importacao/historico', '/app/clearance/notas/historico', '/app/clearance/buscar/historico', '/app/relatorios/historico', '/app/arquivos', '/app/clientes', '/app/participantes'];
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
