<?php

use App\Jobs\VarrerProcessosJob;
use App\Jobs\VarrerVigilanciasParteJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Support\Monitoramento\NumeroCnj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * Botão "Monitorar" em cada processo listado num card de resultado.
 *
 * Spec: docs/produtos/monitoramento-processos/monitorar-a-partir-do-card.md
 */
beforeEach(function () {
    Bus::fake([VarrerProcessosJob::class, VarrerVigilanciasParteJob::class]);
    Http::preventStrayRequests();
    $this->user = User::factory()->create(['credits' => 0]);
    donoTeste($this->user->id);
    $this->numero = '00419136220068260224';
});

function ligarTjspDoCard(): void
{
    config([
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'token-de-teste',
        'advocacia.fontes_publicas_liberadas' => ['tjsp_primeiro_grau', 'tjsp_segundo_grau'],
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
    ]);
}

function resultadoDoCard(User $user, ?string $documento = '02558157000162'): ConsultaResultado
{
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => $documento,
        'razao_social' => 'Acme Ltda',
    ]);

    $plano = MonitoramentoPlano::first() ?? MonitoramentoPlano::create([
        'codigo' => 'teste_card', 'nome' => 'Teste', 'descricao' => 'Teste',
        'consultas_incluidas' => [], 'custo_creditos' => 0, 'is_active' => true,
    ]);

    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-card-'.uniqid(),
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [],
        'consultado_em' => now(),
    ]);
}

// ── Número CNJ ──────────────────────────────────────────────────────────────────────────────

test('extrai o numero CNJ formatado ou cru e confere o digito verificador', function () {
    expect(NumeroCnj::extrair('Processo: 0041913-62.2006.8.26.0224 · Classe: Execução'))->toBe($this->numero)
        ->and(NumeroCnj::extrair('00419136220068260224'))->toBe($this->numero)
        // DV trocado: 20 dígitos que NÃO são processo não ganham botão.
        ->and(NumeroCnj::extrair('Processo: 0041913-63.2006.8.26.0224'))->toBeNull()
        // Processo do TCU não é CNJ — fica sem botão até existir origem do TCU.
        ->and(NumeroCnj::extrair('Processo: 015.398/2002-5 · Acórdão: 1234/2005'))->toBeNull()
        // Número maior (chave de NF-e, 44 dígitos) não pode ser fatiado em processo.
        ->and(NumeroCnj::extrair('Chave: 35200114200166000187550010000000071000000079'))->toBeNull();

    expect(NumeroCnj::rotulado('Processo: 015.398/2002-5 · Acórdão: 1386/2010-PL · UF: SP'))->toBe('015.398/2002-5')
        ->and(NumeroCnj::rotulado('Processo: sem número · Classe: Outro'))->toBeNull()
        ->and(NumeroCnj::rotulado('Nº do processo administrativo: 123'))->toBeNull();
});

// ── Presenter ───────────────────────────────────────────────────────────────────────────────

test('linha com numero CNJ sai ESTRUTURADA e a do TCU sai marcada como nao CNJ', function () {
    $resultado = new ConsultaResultado(['resultado_dados' => [
        'tjsp_segundo_grau' => [
            'status_consulta' => 'SUCESSO',
            'processos' => [
                ['numero_processo' => '0041913-62.2006.8.26.0224', 'classe' => 'Apelação'],
                ['numero_processo' => 'sem número', 'classe' => 'Outro'],
            ],
        ],
        'tcu_contas_irregulares' => [
            'status_consulta' => 'SUCESSO',
            'registros' => [['processo' => '015.398/2002-5', 'acordao' => '1234/2005']],
        ],
    ]]);
    $resultado->id = 99;

    $blocos = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado))->keyBy('chave');

    $lista = $blocos['tjsp_segundo_grau']['listas'][0];
    expect($lista['processos'][0]['numero'])->toBe($this->numero)
        ->and($lista['processos'][0]['numero_formatado'])->toBe('0041913-62.2006.8.26.0224')
        ->and($lista['processos'][0]['resultado_id'])->toBe(99)
        ->and($lista['processos'][0]['cnj'])->toBeTrue()
        ->and($lista['processos'])->not->toHaveKey(1)
        ->and($lista['vigilancia_resultado_id'])->toBe(99);

    // Os outros campos da linha vão junto para o modal, sem o próprio número.
    expect($lista['processos'][0]['campos'])->toBe([['rotulo' => 'Classe', 'valor' => 'Apelação']]);

    $tcu = $blocos['tcu_contas_irregulares']['listas'][0];
    expect($tcu['processos'][0]['numero'])->toBe('015.398/2002-5')
        ->and($tcu['processos'][0]['cnj'])->toBeFalse()
        ->and($tcu['vigilancia_resultado_id'])->toBe(99);
});

test('linha posicional da certidao do TRF3 sai com rotulos, e a fora do formato passa intacta', function () {
    $resultado = new ConsultaResultado(['resultado_dados' => [
        'certidao_trf3_direta' => [
            'status' => 'Positiva',
            'processos' => [
                '5001870-66.2025.4.03.6121 · 7 - PROCEDIMENTO COMUM CÍVEL · ANDAMENTO · 2ª Vara Federal de Taubaté · REU',
                '0028128-35.2013.4.03.6182 · 1116 - EXECUÇÃO FISCAL · SOBRESTADO · 4ª Vara de Execuções Fiscais Federal de São Paulo · EXECUTADO',
                'linha · fora do formato',
            ],
        ],
    ]]);
    $resultado->id = 98;

    $lista = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado))->keyBy('chave')['certidao_trf3_direta']['listas'][0];

    expect($lista['linhas'][0])->toBe('Processo: 5001870-66.2025.4.03.6121 · Classe: Procedimento comum cível · Situação: Em andamento · Juízo: 2ª Vara Federal de Taubaté · Posição da parte: Réu')
        ->and($lista['linhas'][1])->toContain('Classe: Execução fiscal · Situação: Sobrestado')
        ->and($lista['linhas'][1])->toEndWith('Posição da parte: Executado')
        ->and($lista['linhas'][2])->toBe('linha · fora do formato')
        ->and($lista['processos'][0]['numero_formatado'])->toBe('5001870-66.2025.4.03.6121')
        ->and($lista['processos'][0]['campos'][0])->toBe(['rotulo' => 'Classe', 'valor' => 'Procedimento comum cível']);
});

// ── Prévia ──────────────────────────────────────────────────────────────────────────────────

test('previa devolve as DUAS opcoes quando o tribunal cobre e nada cobra', function () {
    ligarTjspDoCard();
    $resultado = resultadoDoCard($this->user);

    $r = $this->actingAs($this->user)->postJson('/app/processos/opcoes-do-card', [
        'numero' => '0041913-62.2006.8.26.0224',
        'resultado_id' => $resultado->id,
    ])->assertOk();

    $r->assertJsonPath('tribunal', '8.26')
        ->assertJsonPath('tribunal_sigla', 'TJSP')
        ->assertJsonPath('processo.coberto', true)
        ->assertJsonPath('processo.ja_monitorado', false)
        ->assertJsonPath('vigilancia.disponivel', true)
        ->assertJsonPath('vigilancia.sugerido', '8.26|1')
        ->assertJsonPath('vigilancia.alvo', 'participante:'.$resultado->participante_id)
        ->assertJsonPath('vigilancia.parte', 'Acme Ltda');

    $tjsp = collect($r->json('vigilancia.destinos'))->first(fn ($d) => $d['tribunal'] === '8.26' && $d['grau'] === 1);
    expect($tjsp['preco_mensal'])->toBeNumeric()
        ->and($tjsp['ja_ativa'])->toBeFalse()
        ->and($r->json('vigilancia.frequencia_dias'))->toBeInt()
        ->and($r->json('processo.preco_verificacao'))->toBeNumeric();

    expect(Processo::count())->toBe(0)
        ->and(VigilanciaParte::count())->toBe(0);
    Bus::assertNothingDispatched();
    Http::assertNothingSent();
});

test('tribunal nao coberto devolve o motivo e o portal oficial, e a vigilancia oferece os outros', function () {
    ligarTjspDoCard();
    $resultado = resultadoDoCard($this->user);

    // TJBA (8.05): nenhuma fonte liberada atende.
    $this->actingAs($this->user)->postJson('/app/processos/opcoes-do-card', [
        'numero' => '8000001-88.2024.8.05.0001',
        'resultado_id' => $resultado->id,
    ])->assertOk()
        ->assertJsonPath('processo.coberto', false)
        ->assertJsonPath('vigilancia.sugerido', null)
        ->assertJsonPath('vigilancia.tribunal_do_processo_coberto', false)
        // Tribunal fora da cobertura continua identificado: justiça, sigla, estado, ano.
        ->assertJsonPath('identificacao.0.valor', 'Justiça Estadual')
        ->assertJsonPath('identificacao.1.valor', 'TJBA')
        ->assertJsonPath('identificacao.3.valor', '2024')
        ->assertJsonStructure(['processo' => ['motivo', 'portal_oficial_url'], 'vigilancia' => ['destinos']]);
});

test('processo do TCU explica que o orgao nao e acompanhado e ainda oferece vigiar a parte', function () {
    ligarTjspDoCard();
    $resultado = resultadoDoCard($this->user);

    $r = $this->actingAs($this->user)->postJson('/app/processos/opcoes-do-card', [
        'numero' => '015.398/2002-5', 'resultado_id' => $resultado->id,
    ])->assertOk()
        ->assertJsonPath('numero_formatado', '015.398/2002-5')
        ->assertJsonPath('processo.coberto', false)
        ->assertJsonPath('vigilancia.disponivel', true)
        ->assertJsonPath('vigilancia.sugerido', null);

    // O que não cobrimos pode virar cobertura: o pedido vai pelo WhatsApp COMERCIAL, já escrito.
    // Os dois números têm o MESMO default no config; em produção o .env os separa. O teste os
    // separa também, senão a última asserção comparava o número com ele mesmo.
    config(['support.comercial_whatsapp_url' => 'https://wa.me/551151042175',
        'support.whatsapp_url' => 'https://wa.me/550000000001']);
    $url = $this->actingAs($this->user)->postJson('/app/processos/opcoes-do-card', [
        'numero' => '015.398/2002-5', 'resultado_id' => $resultado->id,
    ])->json('suporte_url');
    expect($url)->toStartWith('https://wa.me/551151042175?text=')
        ->and(rawurldecode($url))->toContain('015.398/2002-5')
        ->and(rawurldecode($url))->toContain('Acme Ltda')
        ->and($url)->not->toContain(config('support.whatsapp_url'));

    // Mesmo sem cobertura, o modal diz o que o número revela.
    expect(collect($r->json('identificacao'))->pluck('valor', 'rotulo')->all())
        ->toMatchArray(['Órgão' => 'TCU: Tribunal de Contas da União', 'Ano de autuação' => '2002']);

    expect($r->json('processo.motivo'))->toContain('TCU')
        ->and(collect($r->json('vigilancia.destinos'))->pluck('tribunal'))->toContain('8.26');
});

test('atalho da lista sem numero devolve so a vigilancia', function () {
    ligarTjspDoCard();
    $resultado = resultadoDoCard($this->user);

    $this->actingAs($this->user)->postJson('/app/processos/opcoes-do-card', ['resultado_id' => $resultado->id])
        ->assertOk()
        ->assertJsonPath('processo', null)
        ->assertJsonPath('vigilancia.disponivel', true);
});

test('processo ja monitorado aparece com o id para abrir', function () {
    ligarTjspDoCard();
    $resultado = resultadoDoCard($this->user);
    $processo = Processo::create([
        'user_id' => $this->user->id, 'numero_cnj' => $this->numero,
        'numero_formatado' => Processo::formatarNumero($this->numero), 'tribunal' => '8.26',
        'monitorado' => true, 'participante_id' => $resultado->participante_id,
    ]);

    $this->actingAs($this->user)->postJson('/app/processos/opcoes-do-card', [
        'numero' => $this->numero, 'resultado_id' => $resultado->id,
    ])->assertOk()
        ->assertJsonPath('processo.ja_monitorado', true)
        ->assertJsonPath('processo.processo_id', $processo->id);
});

test('vigilancia ativa daquele alvo naquele tribunal aparece como ja ativa', function () {
    ligarTjspDoCard();
    $resultado = resultadoDoCard($this->user);
    VigilanciaParte::create([
        'user_id' => $this->user->id, 'participante_id' => $resultado->participante_id,
        'tribunal' => '8.26', 'grau' => 1, 'status' => VigilanciaParte::STATUS_ATIVA,
        'frequencia_dias' => 1, 'preco_mensal' => 7, 'proxima_varredura_em' => now(),
    ]);

    $this->actingAs($this->user)->postJson('/app/processos/opcoes-do-card', [
        'numero' => $this->numero, 'resultado_id' => $resultado->id,
    ])->assertOk();

    $r = $this->actingAs($this->user)->postJson('/app/processos/opcoes-do-card', [
        'numero' => $this->numero, 'resultado_id' => $resultado->id,
    ]);
    $tjsp = collect($r->json('vigilancia.destinos'))->first(fn ($d) => $d['tribunal'] === '8.26' && $d['grau'] === 1);
    expect($tjsp['ja_ativa'])->toBeTrue();
});

test('cobertura vem do registry: liberar a fonte abre a oferta sem mudar o botao', function () {
    ligarTjspDoCard();
    config(['advocacia.fontes_publicas_liberadas' => []]);
    $resultado = resultadoDoCard($this->user);
    $payload = ['numero' => $this->numero, 'resultado_id' => $resultado->id];

    $antes = $this->actingAs($this->user)->postJson('/app/processos/opcoes-do-card', $payload)->assertOk()
        ->assertJsonPath('processo.coberto', false);
    expect($antes->json('vigilancia.sugerido'))->toBeNull();

    config(['advocacia.fontes_publicas_liberadas' => ['tjsp_primeiro_grau', 'tjsp_segundo_grau']]);

    $this->actingAs($this->user)->postJson('/app/processos/opcoes-do-card', $payload)->assertOk()
        ->assertJsonPath('processo.coberto', true)
        ->assertJsonPath('vigilancia.sugerido', '8.26|1');
});

test('alvo sem documento nao oferece vigilancia', function () {
    ligarTjspDoCard();
    $resultado = resultadoDoCard($this->user, '');

    $this->actingAs($this->user)->postJson('/app/processos/opcoes-do-card', [
        'numero' => $this->numero, 'resultado_id' => $resultado->id,
    ])->assertOk()
        ->assertJsonPath('processo.coberto', true)
        ->assertJsonPath('vigilancia.disponivel', false);
});

test('resultado de OUTRA conta nao revela nada', function () {
    ligarTjspDoCard();
    $alheio = resultadoDoCard(User::factory()->create());

    $this->actingAs($this->user)->postJson('/app/processos/opcoes-do-card', [
        'numero' => $this->numero, 'resultado_id' => $alheio->id,
    ])->assertNotFound();
});

// ── Confirmação pelas rotas existentes ──────────────────────────────────────────────────────

test('vigilancia recusa quando o preco confirmado diverge do vigente', function () {
    ligarTjspDoCard();
    $resultado = resultadoDoCard($this->user);
    $alvo = 'participante:'.$resultado->participante_id;

    $previa = $this->actingAs($this->user)->postJson('/app/processos/opcoes-do-card', [
        'numero' => $this->numero, 'resultado_id' => $resultado->id,
    ])->json('vigilancia');
    $previa['preco_mensal'] = collect($previa['destinos'])->first(fn ($d) => $d['tribunal'] === '8.26' && $d['grau'] === 1)['preco_mensal'];

    $this->actingAs($this->user)->postJson('/app/vigilancia', [
        'alvo' => $alvo, 'tribunal' => '8.26', 'grau' => 1,
        'frequencia_dias' => $previa['frequencia_dias'],
        'preco_confirmado' => $previa['preco_mensal'] + 1,
    ])->assertStatus(409);
    expect(VigilanciaParte::count())->toBe(0);

    $this->actingAs($this->user)->postJson('/app/vigilancia', [
        'alvo' => $alvo, 'tribunal' => '8.26', 'grau' => 1,
        'frequencia_dias' => $previa['frequencia_dias'],
        'preco_confirmado' => $previa['preco_mensal'],
    ])->assertOk();
    expect(VigilanciaParte::count())->toBe(1);
});

// ── View ────────────────────────────────────────────────────────────────────────────────────

test('o card desenha o processual por linha e o de partes uma vez por lista', function () {
    $html = view('autenticado.consulta.partials.detalhe-blocos', [
        'blocos' => [[
            'chave' => 'tjsp_segundo_grau', 'titulo' => 'TJSP', 'badge' => null, 'itens' => [],
            'listas' => [[
                'titulo' => 'Processos',
                'linhas' => ['Processo: 0041913-62.2006.8.26.0224 · Classe: Apelação', 'Processo: sem número · Classe: Outro'],
                'processos' => [0 => ['numero' => $this->numero, 'numero_formatado' => '0041913-62.2006.8.26.0224', 'cnj' => true, 'resultado_id' => 7]],
                'vigilancia_resultado_id' => 7,
            ]],
            'mensagem' => null, 'comprovante_url' => null, 'nota' => null,
        ]],
        'resumo' => null,
    ])->render();

    // Um "processual" por linha com processo + um "de partes" por lista.
    expect(substr_count($html, 'data-foco="processo"'))->toBe(1)
        ->and(substr_count($html, 'data-foco="vigilancia"'))->toBe(1)
        ->and($html)->toContain('Cotar monitoramento processual')
        ->and($html)->toContain('Cotar monitoramento de partes')
        ->and($html)->toContain('data-numero="'.$this->numero.'"')
        ->and($html)->toContain('data-resultado-id="7"');
});
