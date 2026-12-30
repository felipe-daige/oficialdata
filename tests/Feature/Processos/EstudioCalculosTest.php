<?php

use App\Models\CalculoAtualizacao;
use App\Models\IndiceEconomicoCache;
use App\Models\LancamentoAtualizacao;
use App\Models\Processo;
use App\Models\User;
use App\Services\Correcao\AssistenteSentenca;
use App\Services\Correcao\BcbClient;
use App\Services\Correcao\IpeadataClient;
use App\Services\Correcao\SidraClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const CALCULOS_ESTUDIO = '/app/processos/studio/calculos';

beforeEach(function () {
    Http::preventStrayRequests();
    foreach ([IpeadataClient::class, SidraClient::class, BcbClient::class] as $cliente) {
        $this->mock($cliente)->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    }

    Cache::flush();
    IndiceEconomicoCache::insert([
        ['indice' => 'ipca', 'mes_referencia' => '2019-12-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-12-01', 'valor' => 150, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
    $this->processo = Processo::create([
        'user_id' => $this->admin->id,
        'numero_cnj' => '10018942920198260357',
        'numero_formatado' => '1001894-29.2019.8.26.0357',
        'tribunal' => '8.26',
        'classe' => 'Execução',
        'valor_acao' => 10000,
        'distribuicao_em' => '2020-01-15 10:00:00',
        'polos' => ['autor' => 'Ana Costa', 'reu' => 'Carlos Silva'],
    ]);
});

function registrarCalculoNoEstudio(User $usuario, array $dados = []): CalculoAtualizacao
{
    $modelo = new CalculoAtualizacao($dados + [
        'titulo' => 'Atualização de Débito',
        'regime' => 'ipca_puro',
        'valor_causa_base_cents' => 10000,
        'data_base' => '2020-01-15',
        'data_correcao' => '2024-12-01',
    ]);
    $modelo->user_id = $usuario->id;
    $modelo->save();

    return $modelo;
}

it('lista totais finais e contagens e inclui o total vinculado nos detalhes', function () {
    $calculo = registrarCalculoNoEstudio($this->admin, [
        'numero_processo' => $this->processo->numero_formatado,
        'valor_causa_base_cents' => 0,
        'pct_sucumbenciais' => 10,
    ]);
    $lancamento = new LancamentoAtualizacao([
        'tipo' => 'debito', 'valor_cents' => 10000, 'data' => '2020-01-15',
    ]);
    $lancamento->user_id = $this->admin->id;
    $calculo->lancamentos()->save($lancamento);

    $lista = $this->getJson(CALCULOS_ESTUDIO)->assertOk();
    expect($lista->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    $lista
        ->assertJsonPath('total', 1)->assertJsonPath('page', 1)->assertJsonPath('pages', 1)
        ->assertJsonPath('contagens', ['todos' => 1, 'processo' => 1, 'rascunho' => 0])
        ->assertJsonPath('rows.0.id', $calculo->id)
        ->assertJsonPath('rows.0.processo.id', $this->processo->id)
        ->assertJsonPath('rows.0.total_cents', 16500)
        ->assertJsonPath('rows.0.data_calculo', '2024-12-01')
        ->assertJsonPath('rows.0.valores', 1);

    $this->getJson('/app/processos/studio/'.$this->processo->id.'/detalhes')
        ->assertOk()->assertJsonPath('calculoTotal', 1)->assertJsonPath('acompanhamento.periodo', '');
});

it('filtra o vínculo antes de paginar e busca pelo título literal ou pelo CNJ sem pontuação', function () {
    $primeiro = registrarCalculoNoEstudio($this->admin, [
        'titulo' => 'Juros de 10%',
        'numero_processo' => $this->processo->numero_formatado,
        'data_correcao' => null,
    ]);
    foreach (range(1, 20) as $i) {
        registrarCalculoNoEstudio($this->admin, [
            'titulo' => "Juros de 10 reais ($i)",
            'numero_processo' => $this->processo->numero_cnj,
            'data_correcao' => null,
        ]);
    }
    registrarCalculoNoEstudio($this->admin, ['numero_processo' => '1001894']);

    foreach (['situacao=processo', 'processo='.$this->processo->id] as $filtro) {
        $this->getJson(CALCULOS_ESTUDIO.'?'.$filtro)
            ->assertOk()->assertJsonPath('total', 21)->assertJsonPath('pages', 2)->assertJsonCount(20, 'rows');
        $this->getJson(CALCULOS_ESTUDIO.'?'.$filtro.'&pagina=2')
            ->assertOk()->assertJsonPath('page', 2)->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.id', $primeiro->id);
    }

    $this->getJson(CALCULOS_ESTUDIO.'?q='.$this->processo->numero_cnj)->assertOk()->assertJsonPath('total', 21);
    $this->getJson(CALCULOS_ESTUDIO.'?q='.urlencode('juros de 10%'))->assertOk()
        ->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $primeiro->id);
});

it('reabre um rascunho e devolve total nulo para rascunhos e índices indisponíveis', function () {
    $rascunho = [
        'editor' => 'sentenca', 'etapa' => 'verbas',
        'dados' => ['numero_processo' => $this->processo->numero_formatado, 'parte_re' => 'Marcos Rascunho'],
    ];
    $id = $this->postJson('/app/calculos/rascunho', [
        'tipo' => 'atualizacao', 'chave' => (string) Str::uuid(), 'revisao' => 0, 'rascunho' => $rascunho,
    ])->assertOk()->json('id');
    $indisponivel = registrarCalculoNoEstudio($this->admin, [
        'regime' => 'personalizado', 'indice_correcao' => 'inpc',
    ]);

    $this->getJson(CALCULOS_ESTUDIO.'?situacao=rascunho')->assertOk()
        ->assertJsonPath('contagens', ['todos' => 2, 'processo' => 1, 'rascunho' => 1])
        ->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.id', $id)
        ->assertJsonPath('rows.0.rascunho', true)->assertJsonPath('rows.0.total_cents', null);
    $this->getJson(CALCULOS_ESTUDIO.'?q=marcos')->assertOk()
        ->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $id);
    $this->getJson(CALCULOS_ESTUDIO.'/'.$id)->assertOk()
        ->assertJsonPath('fluxo', 'sentenca')->assertJsonPath('salvo.rascunho.etapa', $rascunho['etapa'])
        ->assertJsonPath('salvo.revisao', 1)->assertJsonPath('processo.id', $this->processo->id);
    $this->getJson(CALCULOS_ESTUDIO.'?q='.urlencode($indisponivel->titulo))->assertOk()
        ->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.id', $indisponivel->id)
        ->assertJsonPath('rows.0.total_cents', null);
});

it('abre um assistente novo com as sugestões do processo', function (string $fluxo) {
    $this->getJson(CALCULOS_ESTUDIO.'/novo?fluxo='.$fluxo.'&processo='.$this->processo->id)->assertOk()
        ->assertJsonPath('fluxo', $fluxo)->assertJsonPath('salvo', null)
        ->assertJsonPath('processo.numero', $this->processo->numero_formatado)
        ->assertJsonPath('sugestoes.classe', 'Execução')
        ->assertJsonPath('sugestoes.autora', 'Ana Costa')->assertJsonPath('sugestoes.re', 'Carlos Silva')
        ->assertJsonPath('sugestoes.valor_cents', 1000000)->assertJsonPath('sugestoes.distribuicao', '2020-01-15')
        ->assertJsonFragment(['slug' => 'ipca', 'rotulo' => 'IPCA (IBGE)', 'comum' => true])
        ->assertJsonPath('hoje', now('America/Sao_Paulo')->toDateString())
        ->assertJsonPath('bens_penhora', false)
        ->assertJsonPath('entrada', null)->assertJsonPath('memoria', null);
})->with(['sentenca', 'atualizacao']);

it('reabre respostas salvas e oferece a entrada exportável da memória antiga', function () {
    $salvo = registrarCalculoNoEstudio($this->admin, ['numero_processo' => $this->processo->numero_cnj]);
    $respostas = [
        'versao' => AssistenteSentenca::VERSAO, 'fluxo' => 'atualizacao', 'etapa' => 'resultado',
        'respostas' => ['valor_cents' => 10000, 'data_base' => '2020-01-15', 'data_calculo' => '2024-12-01'],
    ];
    $salvo->respostas_assistente = $respostas;
    $salvo->save();
    $antigo = registrarCalculoNoEstudio($this->admin);

    $this->getJson(CALCULOS_ESTUDIO.'/'.$salvo->id)->assertOk()
        ->assertJsonPath('fluxo', 'atualizacao')->assertJsonPath('salvo.id', $salvo->id)
        ->assertJsonPath('salvo.respostas_assistente.respostas.valor_cents', 10000)
        ->assertJsonPath('processo.id', $this->processo->id)->assertJsonPath('entrada', null);
    $this->getJson(CALCULOS_ESTUDIO.'/'.$antigo->id)->assertOk()
        ->assertJsonPath('fluxo', 'memoria')->assertJsonPath('salvo.id', $antigo->id)
        ->assertJsonPath('entrada.calculo_id', $antigo->id)->assertJsonPath('entrada.regime', 'ipca_puro')
        ->assertJsonPath('memoria.total_devido_cents', 15000);
});

it('isola processos e cálculos de outras contas', function () {
    $outro = User::factory()->create();
    $alheio = Processo::create(['user_id' => $outro->id, 'numero_cnj' => '10018942920198260358']);
    $calculoAlheio = registrarCalculoNoEstudio($outro, ['numero_processo' => $this->processo->numero_cnj]);
    $calculo = registrarCalculoNoEstudio($this->admin, ['numero_processo' => $alheio->numero_cnj]);

    $this->getJson(CALCULOS_ESTUDIO)->assertOk()->assertJsonCount(1, 'rows')
        ->assertJsonPath('rows.0.id', $calculo->id)->assertJsonPath('rows.0.processo', null)
        ->assertJsonPath('contagens.processo', 0);
    $this->getJson(CALCULOS_ESTUDIO.'?processo='.$alheio->id)->assertNotFound();
    $this->getJson(CALCULOS_ESTUDIO.'/novo?fluxo=atualizacao&processo='.$alheio->id)->assertNotFound();
    $this->getJson(CALCULOS_ESTUDIO.'/'.$calculoAlheio->id)->assertNotFound();
    $this->deleteJson('/app/atualizacao-judicial/'.$calculoAlheio->id)->assertNotFound();
});

it('barra quem não é administrador', function () {
    $calculo = registrarCalculoNoEstudio($this->admin);
    $this->actingAs(User::factory()->create(['is_admin' => false]));

    foreach (['', '/novo?fluxo=atualizacao', '/'.$calculo->id] as $caminho) {
        $this->getJson(CALCULOS_ESTUDIO.$caminho)->assertForbidden();
    }
});

it('responde à exclusão em JSON e preserva o redirecionamento da tela antiga', function () {
    $calculo = registrarCalculoNoEstudio($this->admin);
    $this->deleteJson('/app/atualizacao-judicial/'.$calculo->id)->assertOk()->assertExactJson(['ok' => true]);
    $this->getJson(CALCULOS_ESTUDIO.'/'.$calculo->id)->assertNotFound();

    $outro = registrarCalculoNoEstudio($this->admin);
    $this->delete('/app/atualizacao-judicial/'.$outro->id)->assertRedirect(route('app.calculos.index'));
});
