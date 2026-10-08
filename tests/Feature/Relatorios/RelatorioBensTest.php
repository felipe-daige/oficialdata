<?php

use App\Models\BemEncontrado;
use App\Models\User;
use App\Services\Relatorios\BaseProprioBens;
use App\Services\Relatorios\ComposicaoBens;
use App\Services\Relatorios\TermometroBens;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('busca imóveis de outra conta sem transmitir identificadores ou notas privadas', function () {
    $user = User::factory()->create();
    BemEncontrado::create([
        'user_id' => $user->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '00000000000191',
        'tipo' => 'imovel_matriculado', 'identificador' => '123', 'fonte' => 'pesquisa_previa_bens',
        'vinculo' => 'indeterminado', 'confianca' => 'indicio', 'consultado_em' => now(), 'uf' => 'SP',
        'detalhes' => ['matricula' => '123', 'cartorio' => '1º RI', 'nota' => 'SEGREDO'],
    ]);
    $bens = app(BaseProprioBens::class)->buscar('00000000000191');
    expect($bens)->toHaveCount(1)->and($bens[0]['origem'])->toBe('Base própria OficialData');
    foreach (['user_id', 'cliente_id', 'participante_id', 'consulta_lote_id', 'nota'] as $chave) {
        expect(json_encode($bens))->not->toContain($chave);
    }
});

it('base própria acende apenas indícios e falha sem bens é inconclusiva', function () {
    $t = new TermometroBens;
    expect($t->avaliar([], [['tipo' => 'imovel_matriculado']], [], false)['faixa'])->toBe('indicios')
        ->and($t->avaliar([], [], [], false)['faixa'])->toBe('inconclusivo')
        ->and($t->avaliar([], [], [], true)['faixa'])->toBe('nada')
        ->and($t->avaliar([['tipo' => 'imovel_rural']], [], [], true)['faixa'])->toBe('localizados');
});

it('vende 26 UFs e preserva orçamento sem UF', function () {
    $user = User::factory()->create();
    $c = app(ComposicaoBens::class);
    expect($c->precosPorUf($user))->toHaveCount(26)->not->toHaveKey('MA');
    $p = app(\App\Services\Relatorios\PrecoRelatorioBens::class)->precificar($user, 'PJ', [], 2);
    expect($p['bruto'])->toBe(118.8)->and($p['ufs'])->toBe(0)->and($p['imoveis_total'])->toBe(0.0);
});

it('R3 sem data confirmada segue para patrimônio sem aguardar dados', function () {
    Illuminate\Support\Facades\Bus::fake();
    $u = User::factory()->create(['is_admin' => true]);
    $p = App\Models\RelatorioPedido::create(['user_id' => $u->id, 'tipo' => 'bens', 'tipo_pessoa' => 'PF',
        'documento' => '52998224725', 'finalidade' => 'Execução de dívida judicial', 'ufs' => [],
        'etapa' => 'identificacao', 'status' => 'processando', 'dados_identificacao' => ['busca_nome_feita' => true]]);
    $l = App\Models\ConsultaLote::create(['user_id' => $u->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    $p->update(['lotes' => ['identificacao' => [$l->id]]]);
    app()->call([new App\Jobs\Relatorios\GerarRelatorioJob($p->id), 'handle']);
    expect($p->fresh()->etapa)->toBe('principal')->and($p->fresh()->ufs)->toBe([]);
});

it('R3 tem PDF próprio com termômetro e limites registrais', function () {
    config()->set('services.gemini.key', '');
    $u = User::factory()->create(['is_admin' => true]);
    $p = App\Models\RelatorioPedido::create(['user_id' => $u->id, 'tipo' => 'bens', 'tipo_pessoa' => 'PJ',
        'documento' => '00000000000191', 'finalidade' => 'Execução judicial', 'ufs' => [],
        'composicao' => ['base_propria' => [['tipo' => 'imovel_matriculado', 'origem' => 'Base própria OficialData', 'identificador' => '123', 'uf' => 'SP', 'consultado_em' => now()->toIso8601String()]]]]);
    $dados = app(App\Services\Relatorios\MontarRelatorioBens::class)->dados($p);
    $html = view('reports.relatorio.bens', $dados)->render();
    expect($html)->toContain(BaseProprioBens::AVISO)->toContain('Base própria OficialData')->toContain('Cartório');
    $bytes = App\Support\PdfReport::render('reports.relatorio.bens', $dados)->output();
    expect(strlen($bytes))->toBeGreaterThan(1024);
});

it('composição nunca consulta BCB para CNPJ mesmo com catálogo permissivo', function () {
    $cat = Mockery::mock(App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $cat->shouldReceive('chavesDisponiveis')->andReturn(config('relatorios.bens.fontes'));
    $cat->shouldReceive('aceitaTipo')->andReturnTrue();
    $c = new ComposicaoBens($cat, app(App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte::class));
    expect($c->patrimonio('PJ', [])['base'])->not->toContain('bcb_valores_receber');
});

it('seleciona apenas empresas ativas por capital respeitando limite e duplicatas', function () {
    $dados = ['participacao_societaria' => ['participacoes' => [
        ['cnpj' => '00000000000191', 'situacao_cadastral' => 'ATIVA', 'capital_social' => 10],
        ['cnpj' => '11222333000181', 'situacao_cadastral' => 'BAIXADA', 'capital_social' => 999999],
        ['cnpj' => '29316596000204', 'situacao_cadastral' => 'ATIVA', 'capital_social' => 200000],
    ]]];
    $e = app(App\Services\Relatorios\ExecutarRelatorioBens::class)->empresasSelecionadas($dados, 1);
    expect($e)->toHaveCount(1)->and($e[0]['cnpj'])->toBe('29316596000204');
});

it('estorna UF não paga uma vez e estorno total desconta o já devolvido', function () {
    $u = User::factory()->create(['is_admin' => true]);
    $saldo = app(App\Services\SaldoService::class);
    $saldo->add($u, 100);
    $saldo->deduct($u, 50);
    $l = App\Models\ConsultaLote::create(['user_id' => $u->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    $p = App\Models\RelatorioPedido::create(['user_id' => $u->id, 'tipo' => 'bens', 'tipo_pessoa' => 'PJ',
        'documento' => '00000000000191', 'finalidade' => 'Execução judicial', 'ufs' => ['SP'], 'preco_cobrado' => 50,
        'composicao' => ['lotes_ufs' => ['SP' => $l->id], 'preco' => ['imoveis_por_uf' => ['SP' => 10]]]]);
    App\Models\PesquisaPreviaPedido::create(['user_id' => $u->id, 'documento' => $p->documento, 'uf' => 'SP', 'estado' => 'falha',
        'referencia_tipo' => 'consulta_lote', 'referencia_id' => $l->id, 'saldo_antes' => 100, 'saldo_depois' => 100]);
    $s = app(App\Services\Relatorios\RelatorioPedidoService::class);
    $s->estornarUf($p, 'SP');
    $s->estornarUf($p, 'SP');
    expect(round($saldo->getBalance($u->fresh()), 2))->toBe(60.0);
    $s->estornarTotal($p, 'falha interna');
    expect(round($saldo->getBalance($u->fresh()), 2))->toBe(100.0);
});

it('não estorna UF debitada ou ambígua mesmo com falha', function (array $campos) {
    $u = User::factory()->create();
    $l = App\Models\ConsultaLote::create(['user_id' => $u->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    $p = App\Models\RelatorioPedido::create(['user_id' => $u->id, 'tipo' => 'bens', 'tipo_pessoa' => 'PJ',
        'documento' => '00000000000191', 'finalidade' => 'Execução judicial', 'ufs' => ['SP'],
        'composicao' => ['lotes_ufs' => ['SP' => $l->id], 'preco' => ['imoveis_por_uf' => ['SP' => 10]]]]);
    App\Models\PesquisaPreviaPedido::create(array_merge(['user_id' => $u->id, 'documento' => $p->documento, 'uf' => 'SP', 'estado' => 'falha',
        'referencia_tipo' => 'consulta_lote', 'referencia_id' => $l->id], $campos));
    app(App\Services\Relatorios\RelatorioPedidoService::class)->estornarUf($p, 'SP');
    expect(data_get($p->fresh()->composicao, 'estornos_ufs.SP'))->toBeNull();
})->with([
    'debitada' => [['saldo_antes' => 100, 'saldo_depois' => 92.38]],
    'ambigua' => [['protocolo' => '20260001', 'saldo_antes' => 100]],
]);

it('HTTP Bens é exclusivo admin e aceita zero UFs sem débito extra', function () {
    config()->set('relatorios.liberado_para', 'todos');
    $u = User::factory()->create(['is_admin' => false]);
    $this->actingAs($u)->postJson('/app/relatorios/orcamento', ['tipo' => 'bens', 'documento' => '52998224725', 'ufs' => []])->assertForbidden();
    $this->postJson('/app/relatorios', ['tipo' => 'bens', 'documento' => '52998224725', 'ufs' => [], 'finalidade' => 'Execução judicial de dívida'])->assertForbidden();
    $u->update(['is_admin' => true]);
    $this->actingAs($u->fresh())->postJson('/app/relatorios/orcamento', ['tipo' => 'bens', 'documento' => '52998224725', 'ufs' => []])->assertOk()->assertJsonPath('preco.ufs', 0)->assertJsonPath('ufs', []);
});

it('sem depósito com UF recusa antes de abrir pedido ou chamar ONR', function () {
    Illuminate\Support\Facades\Queue::fake();
    config()->set('advocacia.fontes_exigem_deposito', ['pesquisa_previa_bens']);
    $u = User::factory()->create(['is_admin' => true]);
    app(App\Services\SaldoService::class)->add($u, 500);
    $ent = Mockery::mock(App\Services\Entitlements\EntitlementService::class)->makePartial();
    $ent->shouldReceive('planoContratado')->andReturn(new App\Models\SubscriptionPlan(['codigo' => 'free']));
    $ent->shouldReceive('margemAvulsa')->andReturnNull();
    app()->instance(App\Services\Entitlements\EntitlementService::class, $ent);
    $s = app(App\Services\Relatorios\RelatorioPedidoService::class);
    expect(fn () => $s->abrir($u, $u, ['tipo' => 'bens', 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191', 'ufs' => ['SP'], 'finalidade' => 'Execução judicial']))
        ->toThrow(RuntimeException::class, App\Support\Consultas\ExigeDeposito::MOTIVO);
    expect(App\Models\RelatorioPedido::count())->toBe(0)->and(round(app(App\Services\SaldoService::class)->getBalance($u->fresh()), 2))->toBe(500.0);
});

it('desconto na base e extras preserva preço por UF e total nacional', function () {
    $u = User::factory()->create();
    $ent = Mockery::mock(App\Services\Entitlements\EntitlementService::class)->makePartial();
    $ent->shouldReceive('margemAvulsa')->andReturn(['tipo' => 'desconto', 'valor' => 20]);
    $p = (new App\Services\Relatorios\PrecoRelatorioBens(app(ComposicaoBens::class), app(App\Services\Relatorios\ComposicaoEssencial::class), $ent))->precificar($u, 'PJ', ['SP'], 2);
    expect($p['base_total'])->toBe(95.04)->and($p['total'])->toBe(round(95.04 + $p['precos_por_uf']['SP'], 2));
    $n = (new App\Services\Relatorios\PrecoRelatorioBens(app(ComposicaoBens::class), app(App\Services\Relatorios\ComposicaoEssencial::class), $ent))->precificar($u, 'PJ', array_keys($p['precos_por_uf']), 0);
    expect($n['ufs'])->toBe(26)->and($n['imoveis_total'])->toBe(round(array_sum($p['precos_por_uf']), 2));
});

it('estorno tardio de UF continua depois de o PDF ficar pronto', function () {
    Illuminate\Support\Facades\Bus::fake();
    $u = User::factory()->create(['is_admin' => true]);
    $l = App\Models\ConsultaLote::create(['user_id' => $u->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    $p = App\Models\RelatorioPedido::create(['user_id' => $u->id, 'tipo' => 'bens', 'tipo_pessoa' => 'PJ', 'status' => 'pronto', 'arquivo_path' => 'teste.pdf',
        'documento' => '00000000000191', 'finalidade' => 'Execução judicial', 'ufs' => ['SP'], 'preco_cobrado' => 10,
        'composicao' => ['lotes_ufs' => ['SP' => $l->id], 'preco' => ['imoveis_por_uf' => ['SP' => 10]]]]);
    App\Models\PesquisaPreviaPedido::create(['user_id' => $u->id, 'documento' => $p->documento, 'uf' => 'SP', 'estado' => 'falha', 'referencia_tipo' => 'consulta_lote', 'referencia_id' => $l->id, 'saldo_antes' => 100, 'saldo_depois' => 100]);
    app()->call([new App\Jobs\Relatorios\GerarRelatorioJob($p->id), 'handle']);
    expect(data_get($p->fresh()->composicao, 'estornos_ufs.SP'))->toBe(10);
});

it('patrimônio abre um lote por UF sem repetir na retomada e sem BCB não confirmado', function () {
    Illuminate\Support\Facades\Bus::fake();
    $u = User::factory()->create(['is_admin' => true]);
    $p = App\Models\RelatorioPedido::create(['user_id' => $u->id, 'tipo' => 'bens', 'tipo_pessoa' => 'PF', 'documento' => '52998224725',
        'finalidade' => 'Execução judicial', 'ufs' => ['SP', 'RJ'], 'etapa' => 'principal', 'status' => 'processando',
        'dados_identificacao' => ['nome' => 'ALVO', 'nascimento_confirmado' => false]]);
    $c = Mockery::mock(ComposicaoBens::class);
    $c->shouldReceive('patrimonio')->once()->with('PF', ['SP', 'RJ'])->andReturn(['base' => ['bcb_valores_receber'], 'SP' => ['pesquisa_previa_bens'], 'RJ' => ['pesquisa_previa_bens']]);
    $c->shouldReceive('indisponiveis')->andReturn([]);
    app()->instance(ComposicaoBens::class, $c);
    $lotes = Mockery::mock(App\Services\Relatorios\LoteRelatorio::class);
    $lotes->shouldReceive('abrir')->times(3)->andReturnUsing(function ($pedido, $alvo, $fontes, $etapa) {
        expect($fontes)->not->toContain('bcb_valores_receber');
        $l = App\Models\ConsultaLote::create(['user_id' => $pedido->user_id, 'status' => 'processando', 'total_participantes' => 1, 'creditos_cobrados' => 0]);
        $ls = (array) $pedido->lotes;
        $ls[$etapa][] = $l->id;
        $pedido->update(['lotes' => $ls]);

        return $l;
    });
    $lotes->shouldReceive('fechados')->andReturnFalse();
    app()->instance(App\Services\Relatorios\LoteRelatorio::class, $lotes);
    $exec = app(App\Services\Relatorios\ExecutarRelatorioBens::class);
    $exec->executar($p);
    $exec->executar($p->fresh());
    expect($p->fresh()->lotesDa('principal'))->toHaveCount(3)->and(data_get($p->fresh()->composicao, 'lotes_ufs'))->toHaveCount(2);
});

it('sem parcelas nem empresas aprofundamento avança sem abrir lotes', function () {
    Illuminate\Support\Facades\Bus::fake();
    $u = User::factory()->create();
    $p = App\Models\RelatorioPedido::create(['user_id' => $u->id, 'tipo' => 'bens', 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191', 'finalidade' => 'Execução judicial', 'etapa' => 'processos', 'status' => 'processando']);
    $lotes = Mockery::mock(App\Services\Relatorios\LoteRelatorio::class);
    $lotes->shouldReceive('abrir')->never();
    $lotes->shouldReceive('fechados')->andReturnTrue();
    app()->instance(App\Services\Relatorios\LoteRelatorio::class, $lotes);
    app(App\Services\Relatorios\ExecutarRelatorioBens::class)->executar($p);
    expect($p->fresh()->etapa)->toBe('montagem');
});

it('base privada e marca sem registro não acendem bens localizados', function () {
    $t = new TermometroBens;
    expect($t->avaliar([['tipo' => 'imovel_matriculado', 'origem' => 'Base privada']], [], [], true)['faixa'])->toBe('nada')
        ->and($t->avaliar([['tipo' => 'marca', 'detalhes' => ['situacao' => 'Pedido em exame']]], [], [], true)['faixa'])->toBe('nada')
        ->and($t->avaliar([['tipo' => 'marca', 'detalhes' => ['situacao' => 'Registro de marca em vigor']]], [], [], true)['faixa'])->toBe('localizados');
});
