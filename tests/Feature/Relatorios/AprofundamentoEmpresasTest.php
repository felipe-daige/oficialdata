<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Relatorios\AprofundamentoEmpresas;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\MontarRelatorio;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('services.gemini.key', '');
    config()->set('relatorios.aprofundamento', ['preco_empresa' => 9.90, 'max_empresas' => 5]);
    app()->instance(ComposicaoEssencial::class, app(ComposicaoEssencial::class)->comDisponiveis(['cadastro', 'participacao_societaria', 'ceis']));
});

function aprofundamentoPedido(): RelatorioPedido
{
    Queue::fake();
    $u = User::factory()->create(['is_admin' => true, 'cnpj' => '11222333000181', 'empresa' => 'TESTE']);
    app(SaldoService::class)->add($u, 200);

    return app(RelatorioPedidoService::class)->abrir($u, $u, ['documento' => '52998224725', 'tipo_pessoa' => 'PF',
        'ufs' => ['SP'], 'finalidade' => 'Análise de risco para contrato.', 'aprofundar_empresas' => 2]);
}

it('orça adicional e aplica desconto sem mudar pedido sem aprofundamento', function () {
    $u = User::factory()->create();
    $s = app(RelatorioPedidoService::class);
    expect($s->precificar($u, 'PF', ['SP'])['bruto'])->toBe(39.0)
        ->and($s->precificar($u, 'PF', ['SP'], empresas: 2)['total'])->toBe(58.8);
    $ent = Mockery::mock(EntitlementService::class)->makePartial();
    $ent->shouldReceive('margemRelatorios')->andReturn(['tipo' => 'desconto', 'valor' => 20]);
    app()->instance(EntitlementService::class, $ent);
    $p = app(RelatorioPedidoService::class)->precificar($u, 'PF', ['SP'], empresas: 2);
    expect($p['total'])->toBe(47.04)->and($p['aprofundamento']['unitario'])->toBe(7.92);
});

it('respeita piso de custo e recusa tipo ou quantidade fora do escopo', function () {
    $u = User::factory()->create();
    $ent = Mockery::mock(EntitlementService::class)->makePartial();
    $ent->shouldReceive('margemRelatorios')->andReturn(['tipo' => 'desconto', 'valor' => 100]);
    app()->instance(EntitlementService::class, $ent);
    $c = app(AprofundamentoEmpresas::class)->precificar($u, ['SP'], 2);
    expect($c['total'])->toBeGreaterThanOrEqual($c['custo_estimado']);
    expect(fn () => app(RelatorioPedidoService::class)->precificar($u, 'PF', ['SP'], tipo: 'inquilino', empresas: 1))->toThrow(RuntimeException::class);
    expect(fn () => app(RelatorioPedidoService::class)->precificar($u, 'PF', ['SP'], empresas: 6))->toThrow(RuntimeException::class);
});

it('devolve empresas não encontradas uma vez e não duplica estorno total', function () {
    $p = aprofundamentoPedido();
    $servico = app(AprofundamentoEmpresas::class);
    expect($servico->executar($p))->toBeTrue()->and($servico->executar($p->fresh()))->toBeTrue();
    expect((float) data_get($p->fresh()->composicao, 'estornos_parciais.empresas'))->toBe(19.8);
    app(RelatorioPedidoService::class)->estornarTotal($p, 'falha de montagem');
    expect(round(app(SaldoService::class)->getBalance($p->user->fresh()), 2))->toBe(200.0);
});

it('abre lotes internos sem nova cobrança e retoma sem duplicar empresa', function () {
    Bus::fake();
    $p = aprofundamentoPedido();
    $l = ConsultaLote::create(['user_id' => $p->user_id, 'status' => 'concluido', 'total_participantes' => 1, 'fontes_selecionadas' => ['participacao_societaria']]);
    ConsultaResultado::create(['consulta_lote_id' => $l->id, 'alvo_documento' => $p->documento, 'status' => 'sucesso',
        'resultado_dados' => ['participacao_societaria' => ['participacoes' => [
            ['cnpj' => '00000000000191', 'razao_social' => 'EMPRESA VINCULADA', 'uf' => 'DF', 'situacao_cadastral' => 'ATIVA', 'capital_social' => 100, 'qualificacao_descricao' => 'Diretor'],
        ]]]]);
    $p->update(['lotes' => ['identificacao' => [$l->id]]]);
    $servico = app(AprofundamentoEmpresas::class);
    expect($servico->executar($p))->toBeFalse();
    $qtd = ConsultaLote::count();
    expect($servico->executar($p->fresh()))->toBeFalse()->and(ConsultaLote::count())->toBe($qtd)
        ->and(RelatorioPedido::count())->toBe(1);
    $ids = AprofundamentoEmpresas::ids($p->fresh());
    expect((float) ConsultaLote::whereIn('id', $ids)->sum('creditos_cobrados'))->toBe(0.0);
    ConsultaLote::whereIn('id', $ids)->update(['status' => 'concluido']);
    expect($servico->executar($p->fresh()))->toBeTrue();
});

it('não mistura sanções da empresa no semáforo do alvo e renderiza vínculo no PDF', function () {
    $p = aprofundamentoPedido();
    \Illuminate\Support\Facades\Storage::fake('local');
    $original = Barryvdh\DomPDF\Facade\Pdf::loadHTML('<p>CERTIDAO DA EMPRESA VINCULADA</p>')->output();
    $path = 'comprovantes/'.$p->user_id.'/empresa-oficial.pdf';
    \Illuminate\Support\Facades\Storage::disk('local')->put($path, $original);
    $l = ConsultaLote::create(['user_id' => $p->user_id, 'status' => 'concluido', 'total_participantes' => 1, 'fontes_selecionadas' => ['ceis']]);
    ConsultaResultado::create(['consulta_lote_id' => $l->id, 'alvo_documento' => '00000000000191', 'status' => 'sucesso',
        'resultado_dados' => ['cnd_federal' => ['status' => 'Negativa', 'comprovante_arquivo' => $path], 'razao_social' => 'EMPRESA TESTE', 'situacao_cadastral' => 'ATIVA', 'ceis' => ['status' => 'Positiva', 'nada_consta' => false, 'registros' => [['nome' => 'EMPRESA TESTE']]]]]);
    $comp = (array) $p->composicao;
    $comp['aprofundamento']['empresas'] = [['cnpj' => '00000000000191', 'razao_social' => 'EMPRESA TESTE', 'qualificacao_descricao' => 'Diretor',
        'indisponiveis' => ['cndt'], 'principal' => ['SP' => ['ceis', 'cnd_federal']], 'processos' => [], 'lotes' => ['principal' => [$l->id], 'processos' => [], 'expansao' => []]]];
    $p->update(['composicao' => $comp, 'lotes' => ['empresa-0' => [$l->id]]]);
    $dados = app(MontarRelatorio::class)->dados($p);
    expect($dados['semaforo']['cor'])->toBe('verde')->and($dados['empresasAprofundadas'][0]['semaforo']['cor'])->toBe('vermelho');
    expect(array_column($dados['empresasAprofundadas'][0]['nao_consultadas'], 'chave'))->toContain('cndt');
    $html = view('reports.relatorio.essencial', $dados)->render();
    expect($html)->toContain('EMPRESA TESTE', 'Diretor', 'não alteram sua classificação');
    $bytes = \App\Support\Reports\ParecerPdf::render('reports.relatorio.essencial', $dados);
    expect($bytes)->toStartWith('%PDF');
    expect($dados['anexos'][0]['rotulo'])->toContain('EMPRESA TESTE', '00.000.000/0001-91');
    app(MontarRelatorio::class)->gerar($p);
    $arquivo = tempnam(sys_get_temp_dir(), 'empresa-pdf');
    file_put_contents($arquivo, \Illuminate\Support\Facades\Storage::disk('local')->get($p->fresh()->arquivo_path));
    $texto = shell_exec('pdftotext '.escapeshellarg($arquivo).' -');
    unlink($arquivo);
    expect($texto)->toContain('CERTIDAO DA EMPRESA VINCULADA');
});

it('HTTP preserva opção no orçamento e cobra o mesmo total na confirmação', function () {
    Queue::fake();
    $u = User::factory()->create(['is_admin' => true, 'cnpj' => '11222333000181', 'empresa' => 'TESTE']);
    app(SaldoService::class)->add($u, 200);
    $corpo = ['documento' => '52998224725', 'tipo' => 'essencial', 'ufs' => ['SP'], 'aprofundar_empresas' => 2];
    $this->actingAs($u)->postJson('/app/relatorios/orcamento', $corpo)->assertOk()->assertJsonPath('preco.total', 58.8);
    $this->postJson('/app/relatorios', $corpo + ['finalidade' => 'Análise de risco para contrato.'])->assertOk();
    $p = RelatorioPedido::firstOrFail();
    expect((float) $p->preco_cobrado)->toBe(58.8)->and(data_get($p->composicao, 'opcoes.aprofundar_empresas'))->toBe(2);
    $this->postJson('/app/relatorios/orcamento', array_replace($corpo, ['aprofundar_empresas' => 6]))->assertUnprocessable();
});

it('reserva de um PDF não é multiplicada pelas empresas aprofundadas', function () {
    $u = User::factory()->create();
    $ent = Mockery::mock(EntitlementService::class)->makePartial();
    $ent->shouldReceive('planoContratado')->andReturn(new App\Models\SubscriptionPlan([
        'codigo' => 'corporativo', 'capabilities' => ['escada_ordinarias' => true, 'desconto_relatorios_pct' => 80],
    ]));
    $ent->shouldReceive('margemRelatorios')->andReturnNull();
    app()->instance(EntitlementService::class, $ent);
    $antes = app(RelatorioPedidoService::class)->precificar($u, 'PF', ['SP'], empresas: 2);
    config(['relatorios.reserva_operacional.essencial' => ['ia_texto' => 1, 'processamento' => 2, 'armazenamento' => 3]]);
    $depois = app(RelatorioPedidoService::class)->precificar($u, 'PF', ['SP'], empresas: 2);
    expect($depois['aprofundamento']['custo_estimado'])->toBe($antes['aprofundamento']['custo_estimado'])
        ->and(round($depois['custo_estimado'] - $antes['custo_estimado'], 2))->toBe(6.0);
});
