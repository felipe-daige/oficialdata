<?php

use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

const INICIO_ESTUDIO = '/app/investigacao/estudio/inicio';

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake();
    config(['mapas.ativo' => false, 'rfb.enriquecimento_max' => 0]);
    $this->travelTo('2026-12-22 11:00:00');
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
});

afterEach(fn () => Http::assertNothingSent());

function casoNoInicio(int $u, string $nome, int $dias, ?string $situacao = null): int
{
    $id = DB::table('investigacoes')->insertGetId([
        'user_id' => $u, 'alvo_tipo' => 'nome', 'alvo_nome' => $nome, 'nome' => 'Caso '.$nome,
        'created_at' => now()->subDays($dias), 'updated_at' => now()->subDays($dias),
    ]);
    if ($situacao) {
        DB::table('investigacao_painel')->insert(['user_id' => $u, 'investigacao_id' => $id, 'layout' => json_encode(['situacao' => $situacao])]);
    }

    return $id;
}

/** Uma assinatura com um protesto novo e a certidão trabalhista perto de vencer. */
function mudancaNoInicio(int $u, string $documento, string $razao): MonitoramentoAssinatura
{
    $alvo = Participante::create(['cliente_id' => donoTeste($u), 'user_id' => $u, 'documento' => $documento, 'razao_social' => $razao]);
    $assinatura = MonitoramentoAssinatura::create([
        'user_id' => $u, 'participante_id' => $alvo->id, 'fontes' => ['protestos', 'cndt'],
        'frequencia_dias' => 7, 'status' => 'ativo', 'proxima_execucao_em' => now()->addWeek(),
    ]);
    foreach ([[], [['data_protesto' => '2026-12-18', 'valor_protestado' => 4380]]] as $i => $registros) {
        MonitoramentoConsulta::create([
            'user_id' => $u, 'participante_id' => $alvo->id, 'assinatura_id' => $assinatura->id, 'tipo' => 'assinatura',
            'status' => 'sucesso', 'executado_em' => now()->subDays(1 - $i)->setTime(10, 12),
            'resultado' => ['protestos' => ['status' => $registros ? 'Positiva' : 'Negativa', 'registros' => $registros],
                'cndt' => ['status' => 'Negativa', 'data_validade' => '27/12/2026']],
        ]);
    }

    return $assinatura;
}

it('monta o Início com os casos e as mudanças da própria conta e nada de outra', function () {
    $u = $this->admin->id;
    $novo = casoNoInicio($u, 'Marina Teles', 0);
    $ontem = casoNoInicio($u, 'Ricardo Alves', 1);
    $concluido = casoNoInicio($u, 'Paulo Nunes', 2, 'concluido');
    $parado = casoNoInicio($u, 'Beatriz Costa', 10);
    mudancaNoInicio($u, '11222333000181', 'Estrela Comércio LTDA');

    $outro = User::factory()->create(['is_admin' => true]);
    $alheio = casoNoInicio($outro->id, 'Conta Vizinha', 0);
    mudancaNoInicio($outro->id, '04252011000110', 'Empresa Vizinha LTDA');

    $res = $this->getJson(INICIO_ESTUDIO)->assertOk()->assertDontSee('Vizinha');
    expect($res->headers->get('Cache-Control'))->toContain('no-store', 'private')
        ->and($res->json('casos.*.id'))->toBe([$novo, $ontem, $concluido])
        ->and($res->json('casos.*.estado'))->toBe(['Em Andamento', 'Em Andamento', 'Concluído'])
        // Voltar a só retoma os casos abertos.
        ->and($res->json('voltar.*.id'))->toBe([$novo, $ontem, $parado])
        ->and($res->json('voltar.2.estado'))->toBe('Parado Há 10 Dias')
        ->and($res->json('mudancas.*.titulo'))->toEqualCanonicalizing(['Protesto Novo', 'Certidão Trabalhista Vencendo'])
        ->and(collect($res->json('mudancas'))->pluck('nome')->unique()->all())->toBe(['Estrela Comércio LTDA'])
        ->and(array_keys($res->json('atalhos')))->toEqualCanonicalizing([
            'localizar', 'bens', 'dividas', 'vinculos', 'certidoes', 'rural', 'previa', 'matricula', 'processos', 'checagem',
        ]);
    foreach (array_filter($res->json('atalhos')) as $chave => $consumo) {
        // A fonte parada vem só com o estado: é dela o selo Pausada.
        expect(array_keys($consumo))->toBeIn([['valor', 'minimo', 'cota'], ['estado']], $chave);
    }

    // A outra conta também só vê o que é dela.
    $this->actingAs($outro);
    $vizinha = $this->getJson(INICIO_ESTUDIO)->assertOk()->assertDontSee('Estrela')->assertDontSee('Marina');
    expect($vizinha->json('casos.*.id'))->toBe([$alheio])
        ->and(collect($vizinha->json('mudancas'))->pluck('nome')->unique()->all())->toBe(['Empresa Vizinha LTDA']);
});

it('mostra no O Que Mudou os mesmos avisos não vistos do painel do Monitoramento', function () {
    $assinatura = mudancaNoInicio($this->admin->id, '11222333000181', 'Estrela Comércio LTDA');
    $avisos = $this->get('/app/monitoramento?estudio=1')->assertOk()->viewData('avisos');
    $mudancas = $this->getJson(INICIO_ESTUDIO)->assertOk()->json('mudancas');
    expect(array_column($mudancas, 'id'))->toBe($avisos->pluck('id')->take(3)->all())
        ->and(array_column($mudancas, 'quando'))->each->toBeIn(['Hoje', 'Ontem']);

    // Marcado como visto no painel, o aviso sai do Início.
    $visto = $mudancas[0]['id'];
    $this->postJson(URL::signedRoute('app.monitoramento.assinatura.visto', [$assinatura->id, $visto], absolute: false))->assertOk();
    expect($this->getJson(INICIO_ESTUDIO)->json('mudancas.*.id'))->not->toContain($visto)->toHaveCount(count($mudancas) - 1);
});

it('manda os logos dos órgãos de cada atalho, até três, e nunca marca de fornecedor', function () {
    $logos = $this->getJson(INICIO_ESTUDIO)->assertOk()->json('logos');
    $nomes = fn (string $atalho) => array_column($logos[$atalho], 'nome');

    expect(array_keys($logos))->toEqualCanonicalizing([
        'localizar', 'bens', 'dividas', 'vinculos', 'processos', 'certidoes', 'rural', 'previa', 'matricula', 'checagem',
    ])
        // Localizar só consulta bureau: fica sem logo, com o ícone.
        ->and($logos['localizar'])->toBe([])
        ->and($nomes('processos'))->toBe(['Conselho Nacional de Justiça (CNJ)', 'Tribunal de Justiça do Estado de São Paulo (TJSP)', 'Justiça do Trabalho'])
        ->and($nomes('certidoes'))->toBe(['Receita Federal do Brasil', 'Tribunal Superior do Trabalho (TST)', 'Conselho da Justiça Federal (CJF)'])
        ->and($nomes('dividas'))->toBe(['Central Nacional de Protesto (CENPROT)', 'Procuradoria-Geral da Fazenda Nacional (PGFN)'])
        ->and($nomes('checagem'))->toBe(['Receita Federal do Brasil', 'Procuradoria-Geral da Fazenda Nacional (PGFN)', 'Tribunal Superior do Trabalho (TST)'])
        ->and($logos['matricula'])->toBe([['nome' => 'Registro de Imóveis', 'logo' => '/images/orgaos/onr.svg', 'fundo' => null]]);

    foreach ($logos as $atalho => $marcas) {
        expect(count($marcas))->toBeLessThanOrEqual(3, $atalho)
            ->and(array_unique(array_column($marcas, 'logo')))->toHaveCount(count($marcas), $atalho);
        foreach ($marcas as $marca) {
            expect(array_keys($marca))->toBe(['nome', 'logo', 'fundo'])
                ->and($marca['nome'].' '.$marca['logo'])->not->toMatch('/quod|sollos|serasa|boa ?vista|infosimples|bigdata|assertiva|directdata/i')
                ->and(public_path(ltrim($marca['logo'], '/')))->toBeFile();
        }
    }
    // Com miniatura gerada, vai a miniatura.
    expect($logos['vinculos'][0]['logo'])->toBe('/images/orgaos/mini/receita-federal.webp');
});

it('responde vazio para uma conta sem casos nem acompanhamentos', function () {
    $this->getJson(INICIO_ESTUDIO)->assertOk()
        ->assertJsonPath('casos', [])->assertJsonPath('voltar', [])->assertJsonPath('mudancas', []);
});

it('fecha o Início para quem não é o titular admin', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]));
    $this->getJson(INICIO_ESTUDIO)->assertForbidden();
});
