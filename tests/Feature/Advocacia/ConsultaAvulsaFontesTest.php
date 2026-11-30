<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaLote;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // Testa a MECÂNICA (débito, prévia, lote), não a tabela comercial: categorias fixas em R$ 1,00
    // para os números deste arquivo não dependerem do preço do Gratuito (decidido em 2026-10-06,
    // coberto por `EscadaPrecoFontePlanoTest`).
    config()->set('advocacia.preco_gratuito_por_categoria', ['investigacao' => 1.0, 'certidoes' => 1.0, 'processos' => 1.0, 'simples' => 1.0]);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    // As PF nativas ficam atrás do gate de smoke (params ainda não confirmados no painel);
    // os testes as liberam explicitamente para exercitar o pipeline.
    config()->set('advocacia.fontes_publicas_liberadas', ['cadastro_pf', 'quitacao_eleitoral']);
});

function criarUserComParticipante(float $saldo = 10.0): array
{
    $user = User::factory()->create(['credits' => $saldo]);
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'PART',
        'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$user, $pid];
}

function criarParticipanteCpf(User $user, string $cpf = '52998224725', string $nome = 'MARIA DA SILVA'): int
{
    return DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => $cpf,
        'tipo_documento' => 'PF',
        'razao_social' => $nome,
        'uf' => 'MS',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('executa lote avulso por fontes: debita preco por fonte, grava selecao e despacha com precosVenda', function () {
    Bus::fake();
    Http::fake();
    [$user, $pid] = criarUserComParticipante(10.0);

    $resp = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_federal', 'cndt'],
        'tab_id' => 'tab-avulsa',
    ])->assertOk()->assertJson(['success' => true, 'valor_cobrado_reais' => 2.00]);

    $lote = ConsultaLote::find($resp->json('consulta_lote_id'));
    expect($lote->plano_id)->toBeNull()
        ->and($lote->fontes_selecionadas)->toBe(['cnd_federal', 'cndt'])
        ->and($lote->ehAvulsoPorFontes())->toBeTrue()
        ->and((float) $lote->creditos_cobrados)->toBe(2.00)
        ->and((float) $user->fresh()->credits)->toBe(8.00);

    Bus::assertBatched(function ($batch) {
        $job = collect($batch->jobs)->first();

        return $job instanceof ProcessarConsultaJob
            && $job->precosVenda === ['cnd_federal' => 1.00, 'cndt' => 1.00]
            // Atributos derivam de volta cadastro + selecionadas; etapas dinâmicas por grupo.
            && in_array('cnd_federal', $job->consultasIncluidas, true)
            && array_column($job->etapas, 'chave') === ['inicializacao', 'cadastrais', 'certidoes_federais'];
    });
    Http::assertNothingSent();
});

it('rejeita fonte desconhecida ou nao pronta', function () {
    Bus::fake();
    [$user, $pid] = criarUserComParticipante();

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_federal', 'fonte_inexistente'],
        'tab_id' => 't',
    ])->assertStatus(422);

    // Fonte futura aparece na vitrine/admin como "Em manutenção", mas nunca entra no carrinho,
    // não cria lote e não pode ser forçada por POST antes da validação operacional.
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['pgfn_devedores'],
        'tab_id' => 't-futura',
    ])->assertStatus(422)
        ->assertJsonPath('error', 'Fontes indisponíveis para consulta avulsa: pgfn_devedores');

    // Fontes SP não liberadas continuam fora do universo precificável. Forçar todas num POST
    // falha antes de criar lote, debitar saldo ou despachar job.
    $fontesSp = [
        'mte_certidao_debitos', 'sit_trabalho_escravo', 'pref_sp_ccm', 'pref_sp_divida_ativa',
        'pref_sp_cadin', 'mp_sp_inquerito_civil', 'pge_sp_divida_ativa', 'pge_sp_cndt',
        'carf_processo', 'comprot_processo', 'cade_processos', 'cvm_processo_administrativo',
        'cnj_seeu_processos', 'ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks',
    ];
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => $fontesSp,
        'tab_id' => 't-fontes-sp',
    ])->assertStatus(422)
        ->assertJsonPath('error', 'Fontes indisponíveis para consulta avulsa: '.implode(', ', $fontesSp));

    expect((float) $user->fresh()->credits)->toBe(10.0)
        ->and(ConsultaLote::query()->count())->toBe(0);

    // Gate desligado → nenhuma fonte pronta → toda seleção é recusada.
    config()->set('consultas.infosimples_ativo', false);
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_federal'],
        'tab_id' => 't',
    ])->assertStatus(422);

    Bus::assertNothingBatched();
});

it('IBAMA autuacoes exige ano de qualquer alvo antes de cobrar', function () {
    Bus::fake();
    [$user, $pid] = criarUserComParticipante();
    config()->set('advocacia.fontes_publicas_liberadas', ['ibama_autuacoes']);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['ibama_autuacoes'],
        'tab_id' => 'ibama-sem-ano',
    ])->assertStatus(422)
        ->assertJsonPath('error', 'Nenhuma das consultas selecionadas se aplica aos alvos escolhidos. '
            .'IBAMA: Autuações Ambientais precisa de: Ano consultado.');

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['ibama_autuacoes'],
        'dados_pf' => [[
            'tipo' => 'participante',
            'id' => $pid,
            'ano' => 2024,
        ]],
        'tab_id' => 'ibama-com-ano',
    ])->assertOk()->assertJsonPath('valor_cobrado_reais', 1);

    Bus::assertBatched(function ($batch) {
        $job = collect($batch->jobs)->first();

        return $job instanceof ProcessarConsultaJob
            && $job->alvo['ano'] === '2024'
            && in_array('ibama_autuacoes', $job->consultasIncluidas, true);
    });
});

it('BCB valores a receber recebe abertura cadastrada da PJ', function () {
    Bus::fake();
    [$user, $pid] = criarUserComParticipante();
    DB::table('participantes')->where('id', $pid)->update(['data_inicio_atividade' => '2014-09-02']);
    config()->set('advocacia.fontes_publicas_liberadas', ['bcb_valores_receber']);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['bcb_valores_receber'],
        'tab_id' => 'bcb-pj',
    ])->assertOk();

    $jobCapturado = null;
    Bus::assertBatched(function ($batch) use (&$jobCapturado) {
        $jobCapturado = collect($batch->jobs)->first();

        return true;
    });
    expect($jobCapturado)->toBeInstanceOf(ProcessarConsultaJob::class)
        ->and($jobCapturado->alvo['data_inicio_atividade'])->toBe('2014-09-02')
        ->and($jobCapturado->consultasIncluidas)->toContain('bcb_valores_receber')
        ->and($jobCapturado->consultasIncluidas)->toContain('situacao_cadastral');
});

it('recusa com 402 quando o saldo nao cobre a selecao', function () {
    Bus::fake();
    [$user, $pid] = criarUserComParticipante(1.50);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_federal', 'cndt'],
        'tab_id' => 't',
    ])->assertStatus(402);

    expect((float) $user->fresh()->credits)->toBe(1.50);
    Bus::assertNothingBatched();
});

it('calcular-custo-fontes retorna preview com preco por alvo e total', function () {
    [$user] = criarUserComParticipante(5.0);
    // Desde 2026-10-06 o Gratuito paga o MAIOR entre a categoria e o preço próprio da tabela:
    // `sintegra` a R$ 2,00 na tabela vence a categoria fixada em R$ 1,00 neste arquivo.
    config()->set('advocacia.precos.sintegra', 2.00);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['cnd_federal', 'sintegra'],
        'quantidade' => 3,
    ])->assertOk()->assertJson([
        'success' => true,
        'preco_por_alvo_reais' => 3.00,
        'custo_total_reais' => 9.00,
        'saldo_suficiente' => false,
    ]);
});

it('marca fonte_lenta no progresso ao consultar origem lenta (aviso explícito ao usuário)', function () {
    // Origem lenta (config consultas.fontes_lentas): o progresso emitido DURANTE a consulta traz
    // `fonte_lenta` + motivo — o front avisa que a demora é do órgão. A emissão é intermediária
    // (a final, pós-loop, não a traz), então capturamos via evento KeyWritten do cache.
    config()->set('advocacia.fontes_publicas_liberadas', ['ibama_autuacoes']);
    config()->set('consultas.fontes_lentas', ['ibama_autuacoes' => 'o site do IBAMA é lento']);

    Http::fake([
        'minhareceita.org/*' => Http::response([
            'razao_social' => 'EMPRESA', 'descricao_situacao_cadastral' => 'ATIVA', 'situacao_cadastral' => 2,
            'uf' => 'SP', 'municipio' => 'SAO PAULO', 'qsa' => [], 'cnaes_secundarios' => [],
        ], 200),
        'api.infosimples.com/*' => Http::response([
            'code' => 200, 'code_message' => 'ok', 'data_count' => 0, 'errors' => [], 'site_receipts' => [],
            'data' => [['infracoes' => [], 'total_infracoes' => 0]],
        ], 200),
    ]);

    $avisoLento = null;
    Illuminate\Support\Facades\Event::listen(
        Illuminate\Cache\Events\KeyWritten::class,
        function ($e) use (&$avisoLento) {
            if (is_array($e->value) && ! empty($e->value['fonte_lenta'])) {
                $avisoLento = $e->value['fonte_aviso_lento'] ?? true;
            }
        },
    );

    [$user, $pid] = criarUserComParticipante(10.0);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['ibama_autuacoes'],
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid, 'ano' => 2023]],
        'tab_id' => 't-lenta',
    ])->assertOk();

    expect($avisoLento)->toBe('o site do IBAMA é lento');
});

it('marca fonte_ressalva no progresso quando a fonte tem ressalva de leitura declarada', function () {
    // 2026-09-22: o que a fonte NÃO cobre (RessalvaDeLeitura, hoje só no card antes/depois da
    // compra) passa a viajar TAMBÉM no progresso emitido DURANTE a consulta — mesma técnica do
    // teste de `fonte_lenta` acima (evento KeyWritten, porque a emissão é intermediária).
    config()->set('advocacia.fontes_publicas_liberadas', ['ibama_autuacoes']);
    config()->set('advocacia.catalogo_fontes.ibama_autuacoes.especificidades', [[
        'rotulo' => 'Só ano-base',
        'leitura' => 'Cobre só o ano-base pedido, não o histórico inteiro.',
        'peso' => 3,
        'texto' => 'Cobre só o ano-base pedido, não o histórico inteiro do IBAMA.',
    ]]);

    Http::fake([
        'minhareceita.org/*' => Http::response([
            'razao_social' => 'EMPRESA', 'descricao_situacao_cadastral' => 'ATIVA', 'situacao_cadastral' => 2,
            'uf' => 'SP', 'municipio' => 'SAO PAULO', 'qsa' => [], 'cnaes_secundarios' => [],
        ], 200),
        'api.infosimples.com/*' => Http::response([
            'code' => 200, 'code_message' => 'ok', 'data_count' => 0, 'errors' => [], 'site_receipts' => [],
            'data' => [['infracoes' => [], 'total_infracoes' => 0]],
        ], 200),
    ]);

    $ressalva = null;
    Illuminate\Support\Facades\Event::listen(
        Illuminate\Cache\Events\KeyWritten::class,
        function ($e) use (&$ressalva) {
            if (is_array($e->value) && ! empty($e->value['fonte_ressalva'])) {
                $ressalva = $e->value['fonte_ressalva'];
            }
        },
    );

    [$user, $pid] = criarUserComParticipante(10.0);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['ibama_autuacoes'],
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid, 'ano' => 2023]],
        'tab_id' => 't-ressalva',
    ])->assertOk();

    expect($ressalva)->toBe('Cobre só o ano-base pedido, não o histórico inteiro.');
});

it('cadastro_pf colhe o nome oficial durável e o antecedentes usa ele (evita 608)', function () {
    // Sensível liberada + pipeline sync real. cadastro_pf (etapa cadastrais) roda ANTES do
    // antecedentes (certidoes_judiciais): colhe o nome civil oficial, persiste no perfil e o
    // antecedentes é chamado com ESSE nome, não o que o usuário digitou (que geraria 608).
    config()->set('advocacia.fontes_sensiveis.antecedentes_pf', true);
    config()->set('consultas.infosimples_teste_cpfs', []); // sem allowlist bloqueando

    $capturado = [];
    Http::fake(function ($request) use (&$capturado) {
        $url = $request->url();
        if (str_contains($url, 'receita-federal/cpf')) {
            return Http::response([
                'code' => 200, 'code_message' => 'ok', 'data_count' => 1, 'errors' => [], 'site_receipts' => [],
                'data' => [['situacao_cadastral' => 'REGULAR', 'nome' => 'MARIA', 'nome_civil' => 'MARIA DA SILVA SAURO', 'normalizado_data_nascimento' => '1980-05-10']],
            ], 200);
        }
        if (str_contains($url, 'antecedentes-criminais')) {
            $capturado = $request->data();

            return Http::response([
                'code' => 200, 'code_message' => 'ok', 'data_count' => 1, 'errors' => [], 'site_receipts' => [],
                'data' => [['conseguiu_emitir_certidao_negativa' => true, 'certidao_codigo' => 'AC-1', 'site_receipt' => 'https://x/ac.pdf']],
            ], 200);
        }

        return Http::response(['code' => 200, 'data' => [], 'errors' => [], 'site_receipts' => []], 200);
    });

    $user = User::factory()->create(['credits' => 10.0]);
    $pid = criarParticipanteCpf($user);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cadastro_pf', 'antecedentes_pf'],
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $pid,
            'nome' => 'Maria Silva', 'birthdate' => '1980-05-10',
            'nome_mae' => 'Ana', 'nome_pai' => 'Jose', 'uf_nascimento' => 'MS',
        ]],
        'finalidade_sensivel' => 'Defesa em processo criminal nº 123.',
        'tab_id' => 'tab-pf-608',
    ])->assertOk();

    // Antecedentes recebeu o nome OFICIAL colhido do cadastro_pf, não o digitado.
    expect($capturado['nome'] ?? null)->toBe('MARIA DA SILVA SAURO');
    // E ficou persistido no perfil durável (reuso grátis nas próximas consultas deste CPF).
    expect(app(\App\Services\PrivCpfDataService::class)->nomeOficialConhecido('52998224725'))
        ->toBe('MARIA DA SILVA SAURO');
});

it('executa fonte nativa PF sem injetar o cadastro CNPJ no pipeline', function () {
    Bus::fake();
    Http::fake();
    $user = User::factory()->create(['credits' => 10.0]);
    $pid = criarParticipanteCpf($user);

    $resp = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cadastro_pf'],
        'dados_pf' => [[
            'tipo' => 'participante',
            'id' => $pid,
            'nome' => 'Maria da Silva',
            'birthdate' => '1980-05-10',
        ]],
        'tab_id' => 'tab-pf',
    ])->assertOk()->assertJson([
        'success' => true,
        'valor_cobrado_reais' => 1.00,
    ]);

    $lote = ConsultaLote::findOrFail($resp->json('consulta_lote_id'));
    expect($lote->fontes_selecionadas)->toBe(['cadastro_pf'])
        ->and((float) $user->fresh()->credits)->toBe(9.00);

    Bus::assertBatched(function ($batch) use ($pid) {
        $job = collect($batch->jobs)->first();

        return $job instanceof ProcessarConsultaJob
            && $job->alvoTipo === 'participante'
            && $job->alvoId === $pid
            && $job->alvo['tipo_pessoa'] === 'PF'
            && $job->alvo['documento'] === '52998224725'
            && $job->alvo['cpf'] === '52998224725'
            && $job->alvo['cnpj'] === null
            && $job->alvo['birthdate'] === '1980-05-10'
            && $job->consultasIncluidas === ['cadastro_pf']
            && array_column($job->etapas, 'chave') === ['inicializacao', 'cadastrais'];
    });
    Http::assertNothingSent();
});

it('executa pipeline PF real, persiste contexto e registra certidao TSE para CPF', function () {
    $capturados = [];
    Http::fake(function ($request) use (&$capturados) {
        $capturados[] = ['url' => $request->url(), 'data' => $request->data()];

        if (str_contains($request->url(), 'receita-federal/cpf')) {
            return Http::response([
                'code' => 200,
                'code_message' => 'ok',
                'data' => [[
                    'normalizado_cpf' => '52998224725',
                    'nome' => 'MARIA OFICIAL',
                    'situacao_cadastral' => 'REGULAR',
                    'normalizado_data_nascimento' => '10/05/1980',
                ]],
            ], 200);
        }

        return Http::response([
            'code' => 200,
            'code_message' => 'ok',
            'data' => [[
                'quite' => true,
                'autenticidade' => 'TSE-PF-1',
                'emissao_datahora' => '23/07/2026 10:00:00',
                'nome' => 'MARIA OFICIAL',
            ]],
        ], 200);
    });

    $throttle = Mockery::spy(\App\Services\Consultas\ThrottleProvider::class);
    app()->instance(\App\Services\Consultas\ThrottleProvider::class, $throttle);

    $user = User::factory()->create(['credits' => 10.0]);
    $pid = criarParticipanteCpf($user);

    $resp = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cadastro_pf', 'quitacao_eleitoral'],
        'dados_pf' => [[
            'tipo' => 'participante',
            'id' => $pid,
            'nome' => 'Maria digitada',
            'birthdate' => '1980-05-10',
        ]],
        'tab_id' => 'tab-pf-real',
    ])->assertOk()->assertJson(['valor_cobrado_reais' => 2.00]);

    $loteId = $resp->json('consulta_lote_id');
    $resultado = \App\Models\ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail();

    expect(ConsultaLote::findOrFail($loteId)->status)->toBe('concluido')
        ->and($resultado->resultado_dados['_alvo_contexto']['tipo_pessoa'])->toBe('PF')
        ->and($resultado->resultado_dados['_alvo_contexto']['birthdate'])->toBe('1980-05-10')
        ->and($resultado->resultado_dados['cadastro_pf']['situacao_cadastral'])->toBe('REGULAR')
        ->and($resultado->resultado_dados['quitacao_eleitoral']['status'])->toBe('Negativa')
        ->and($resultado->resultado_dados['consultas_realizadas'])
        ->toBe(['cadastro_pf', 'quitacao_eleitoral']);

    expect(DB::table('certidoes')
        ->where('consulta_lote_id', $loteId)
        ->where('alvo_documento', '52998224725')
        ->where('tipo', 'quitacao_eleitoral')
        ->value('status'))->toBe('Negativa');

    $cpfRequest = collect($capturados)->first(fn ($r) => str_contains($r['url'], 'receita-federal/cpf'));
    $tseRequest = collect($capturados)->first(fn ($r) => str_contains($r['url'], 'tribunal/tse/certidao'));
    expect($cpfRequest['data']['cpf'] ?? null)->toBe('52998224725')
        ->and($cpfRequest['data']['birthdate'] ?? null)->toBe('1980-05-10')
        ->and($tseRequest['data']['cpf'] ?? null)->toBe('52998224725')
        ->and($tseRequest['data']['name'] ?? null)->toBe('MARIA OFICIAL');

    $this->actingAs($user)->get("/app/consulta/lote/{$loteId}")
        ->assertOk()
        ->assertViewHas('etapas', fn (array $etapas) => array_column($etapas, 'chave')
            === ['inicializacao', 'cadastrais', 'certidoes_judiciais'])
        ->assertViewHas('resultados', function ($resultados) {
            $linha = $resultados->getCollection()->first();

            return ($linha['documento_formatado'] ?? null) === '529.982.247-25'
                && ($linha['situacao_cadastral'] ?? null) === 'REGULAR'
                && collect($linha['certidoes'] ?? [])->contains(
                    fn (array $certidao) => ($certidao['chave'] ?? null) === 'quitacao_eleitoral',
                );
        });

    $throttle->shouldHaveReceived('aguardar')->with('infosimples')->twice();
});

it('rejeita CPF invalido campos PF ausentes e fonte PJ antes de debitar', function () {
    Bus::fake();
    $user = User::factory()->create(['credits' => 10.0]);
    $cpfValido = criarParticipanteCpf($user);
    $cpfInvalido = criarParticipanteCpf($user, '11111111111', 'CPF INVÁLIDO');

    // CPF inválido é erro de cadastro, não de aplicabilidade: nenhuma fonte roda com ele, então
    // continua matando o lote inteiro em vez de esvaziar a matriz.
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$cpfInvalido],
        'fontes' => ['cadastro_pf'],
        'dados_pf' => [[
            'tipo' => 'participante',
            'id' => $cpfInvalido,
            'nome' => 'CPF Inválido',
            'birthdate' => '1980-05-10',
        ]],
        'tab_id' => 'pf-invalido',
    ])->assertStatus(422)->assertJsonPath('error', 'CPF inválido no alvo selecionado.');

    // Falta de dado e tipo incompatível são exclusões de CÉLULA. Com um alvo e uma fonte só, a
    // matriz fica vazia — aí sim não há o que vender, e o motivo nomeia fonte e campo.
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$cpfValido],
        'fontes' => ['cadastro_pf'],
        'dados_pf' => [[
            'tipo' => 'participante',
            'id' => $cpfValido,
            'nome' => 'Maria da Silva',
        ]],
        'tab_id' => 'pf-sem-nascimento',
    ])->assertStatus(422)
        ->assertJsonPath('error', 'Nenhuma das consultas selecionadas se aplica aos alvos escolhidos. '
            .'Cadastro e situação do CPF (Receita Federal) precisa de: Nascimento.');

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$cpfValido],
        'fontes' => ['cndt'],
        'tab_id' => 'pf-fonte-pj',
    ])->assertStatus(422)
        ->assertJsonPath('error', 'Nenhuma das consultas selecionadas se aplica aos alvos escolhidos. '
            .'CNDT (débitos trabalhistas) não aceita CPF.');

    expect((float) $user->fresh()->credits)->toBe(10.0)
        ->and(ConsultaLote::where('user_id', $user->id)->count())->toBe(0);
    Bus::assertNothingBatched();
});

it('lote misto PF+PJ roda os dois lados e cobra so as celulas aplicaveis', function () {
    Bus::fake();
    Http::fake();
    [$user, $pj] = criarUserComParticipante(10.0);
    $cpf = criarParticipanteCpf($user);

    // `cndt` só aceita CNPJ, `quitacao_eleitoral` só aceita CPF. Antes da matriz esta chamada
    // devolvia 422 e NENHUM dos dois rodava: bastava um CPF no carrinho para as fontes PJ-only
    // sumirem, e um CNPJ para as PF-only ficarem inalcançáveis.
    $resp = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pj, $cpf],
        'fontes' => ['cndt', 'quitacao_eleitoral'],
        'dados_pf' => [
            ['tipo' => 'participante', 'id' => $cpf, 'nome' => 'Maria da Silva', 'birthdate' => '1980-05-10'],
        ],
        'tab_id' => 'misto',
    ])->assertOk()->assertJson(['success' => true]);

    // Uma célula por alvo (não quatro): cada fonte roda no tipo que aceita.
    expect($resp->json('valor_cobrado_reais'))->toEqual(2.0);

    $resumo = collect($resp->json('fontes_resumo'))->keyBy('chave');
    expect($resumo['cndt']['aplicaveis'])->toBe(1)
        ->and($resumo['cndt']['total'])->toBe(2)
        ->and($resumo['cndt']['motivos'])->toBe(['incompativel_tipo' => 1])
        ->and($resumo['quitacao_eleitoral']['aplicaveis'])->toBe(1);

    Bus::assertBatched(function ($batch) use ($pj, $cpf) {
        $porAlvo = collect($batch->jobs)->keyBy(fn ($job) => $job->alvoId);

        // O alvo PJ leva `cadastro` junto: é o cadastral grátis auto-injetado, que não vem da
        // seleção mas precisa sobreviver ao recorte (traz razão social/UF para as fontes seguintes).
        return $batch->jobs->count() === 2
            && $porAlvo[$pj]->somenteFontes === ['cadastro', 'cndt']
            && $porAlvo[$cpf]->somenteFontes === ['quitacao_eleitoral'];
    });
});

it('alvo sem dado obrigatorio nao derruba os outros alvos do lote', function () {
    Bus::fake();
    Http::fake();
    $user = User::factory()->create(['credits' => 10.0]);
    $completo = criarParticipanteCpf($user, '52998224725', 'MARIA DA SILVA');
    $incompleto = criarParticipanteCpf($user, '11144477735', 'JOAO SEM NASCIMENTO');

    // `cadastro_pf` exige nascimento. O alvo que informou roda; o que não informou fica de fora
    // — antes, o `foreach ($alvos)` devolvia 422 e os dois ficavam sem consulta.
    $resp = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$completo, $incompleto],
        'fontes' => ['cadastro_pf'],
        'dados_pf' => [
            ['tipo' => 'participante', 'id' => $completo, 'nome' => 'Maria da Silva', 'birthdate' => '1980-05-10'],
            ['tipo' => 'participante', 'id' => $incompleto, 'nome' => 'Joao Sem Nascimento'],
        ],
        'tab_id' => 'parcial-dado',
    ])->assertOk();

    expect($resp->json('alvos_ignorados'))->toHaveCount(1)
        ->and($resp->json('alvos_ignorados.0.id'))->toBe($incompleto);

    $lote = ConsultaLote::where('user_id', $user->id)->latest('id')->first();
    // Só o alvo que executa entra na contagem e na cobrança do lote.
    expect($lote->total_participantes)->toBe(1);

    Bus::assertBatched(fn ($batch) => $batch->jobs->count() === 1
        && $batch->jobs->first()->alvoId === $completo);
});

it('perfil PF durável responde pelo nascimento que a tela não perguntou', function () {
    Bus::fake();
    Http::fake();
    $user = User::factory()->create(['credits' => 10.0]);
    $pid = criarParticipanteCpf($user, '52998224725', 'LUCIA DEVECCHI');

    // O canvas de investigação NÃO abre formulário quando o perfil já sabe o requisito
    // (`InvestigacaoController::requisitosFaltantes`), então o POST chega sem `dados_pf`.
    app(\App\Services\PrivCpfDataService::class)
        ->lembrarIdentidade('52998224725', ['birthdate' => '1980-05-10']);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cadastro_pf'],
        'tab_id' => 'perfil-nascimento',
    ])->assertOk()->assertJson(['success' => true]);

    Bus::assertBatched(fn ($batch) => $batch->jobs->count() === 1
        && $batch->jobs->first()->alvo['birthdate'] === '1980-05-10');
});

it('preview de custo conta as mesmas celulas que o executar debita', function () {
    [$user] = criarUserComParticipante();

    // Carrinho misto: `cadastro` (PJ-only) roda no CNPJ e sai do CPF; `quitacao_eleitoral` o
    // contrário. Preço = soma das células, não fontes × alvos.
    $resp = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['cadastro', 'quitacao_eleitoral'],
        'quantidade' => 2,
        'tipos_pessoa' => ['PJ', 'PF'],
        'dados_pf' => [
            ['tipo_pessoa' => 'PJ'],
            ['tipo_pessoa' => 'PF'],
        ],
    ])->assertOk();

    $resumo = collect($resp->json('fontes_resumo'))->keyBy('chave');
    expect($resumo['cadastro']['aplicaveis'])->toBe(1)
        ->and($resumo['quitacao_eleitoral']['aplicaveis'])->toBe(1)
        ->and($resp->json('custo_total_reais'))->toEqual(1.0);
});

it('fontes PF sensiveis nao podem ser vendidas com as flags desligadas', function () {
    Bus::fake();
    $user = User::factory()->create(['credits' => 10.0]);
    $pid = criarParticipanteCpf($user);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['antecedentes_pf', 'mandado_prisao'],
        'tab_id' => 'pf-sensivel',
    ])->assertStatus(422)
        ->assertJsonPath('error', 'Fontes indisponíveis para consulta avulsa: antecedentes_pf, mandado_prisao');

    expect((float) $user->fresh()->credits)->toBe(10.0);
    Bus::assertNothingBatched();
});

it('preview nao anuncia R$ 0,00 por alvo quando o primeiro alvo nao roda nada', function () {
    [$user] = criarUserComParticipante();

    // `cndt` é PJ-only e o PRIMEIRO alvo é um CPF. O preço por alvo saía da primeira linha da
    // lista — que não tem célula nenhuma — e a tela anunciava "R$ 0,00/alvo" com total R$ 1,00.
    $resp = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['cndt'],
        'quantidade' => 2,
        'tipos_pessoa' => ['PF', 'PJ'],
        'dados_pf' => [
            ['tipo_pessoa' => 'PF'],
            ['tipo_pessoa' => 'PJ'],
        ],
    ])->assertOk();

    expect($resp->json('preco_por_alvo_reais'))->toEqual(1.0)
        ->and($resp->json('custo_total_reais'))->toEqual(1.0)
        ->and($resp->json('preco_uniforme'))->toBeTrue();
});

it('preview de custo rejeita quando NENHUMA fonte se aplica ao tipo do alvo', function () {
    [$user] = criarUserComParticipante();

    // Seleção inteira incompatível: a matriz fica vazia e não há preço a mostrar. Com pelo menos
    // uma célula viva o preview responde 200 e conta o recorte (ver o teste do preview acima).
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['cadastro'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PF'],
    ])->assertStatus(422)
        ->assertJsonPath('error', 'Nenhuma das consultas selecionadas se aplica aos alvos escolhidos. '
            .'Situação Cadastral e Análise Fiscal (grátis) não aceita CPF.');
});

it('showLote de lote avulso NAO redireciona pro clearance e deriva etapas da selecao', function () {
    [$user, $pid] = criarUserComParticipante();

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['cnd_federal'],
        'status' => ConsultaLote::STATUS_PROCESSANDO,
        'total_participantes' => 1, 'creditos_cobrados' => 1.00, 'tab_id' => 't',
    ]);
    $lote->participantes()->attach($pid);

    $this->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertViewHas('etapas', fn ($etapas) => array_column($etapas, 'chave') === ['inicializacao', 'cadastrais', 'certidoes_federais']);
});

it('showLote PF sem cadastro nao inventa etapa cadastral de CNPJ', function () {
    $user = User::factory()->create();
    $pid = criarParticipanteCpf($user);
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => null,
        'fontes_selecionadas' => ['quitacao_eleitoral'],
        'status' => ConsultaLote::STATUS_PROCESSANDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 1.00,
        'tab_id' => 't-pf-etapas',
    ]);
    $lote->participantes()->attach($pid);

    $this->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertViewHas('etapas', fn (array $etapas) => array_column($etapas, 'chave')
            === ['inicializacao', 'certidoes_judiciais']);
});

it('executa avulsa REAL (batch sync): persiste certidao judicial e passa pelo throttle', function () {
    // Sem Bus::fake — batch roda inline no driver sync, exercitando o pipeline inteiro
    // (ProcessarConsultaJob → ThrottleProvider → InfoSimplesProvider → normalizer → persistência).
    Http::fake([
        'minhareceita.org/*' => Http::response([
            'razao_social' => 'EMPRESA REAL', 'descricao_situacao_cadastral' => 'ATIVA', 'situacao_cadastral' => 2,
            'uf' => 'SP', 'municipio' => 'SAO PAULO', 'qsa' => [], 'cnaes_secundarios' => [],
        ], 200),
        'api.infosimples.com/*' => Http::response([
            'code' => 200, 'code_message' => 'ok',
            'data' => [['tipo' => 'Negativa', 'numero_certidao' => 'STJ-999', 'site_receipt' => null]],
            'data_count' => 1, 'errors' => [], 'site_receipts' => [],
        ], 200),
    ]);

    // Spy no throttle: fonte judicial nova TEM que aguardar o rate-limit do InfoSimples
    // (1 req/s), igual às fontes da Consulta CNPJ.
    $throttle = Mockery::spy(\App\Services\Consultas\ThrottleProvider::class);
    app()->instance(\App\Services\Consultas\ThrottleProvider::class, $throttle);

    [$user, $pid] = criarUserComParticipante(10.0);

    $resp = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['certidao_stj'],
        'tab_id' => 't-real',
    ])->assertOk()->assertJson(['success' => true]);

    $loteId = $resp->json('consulta_lote_id');
    expect(ConsultaLote::find($loteId)->status)->toBe('concluido');

    $r = \App\Models\ConsultaResultado::where('consulta_lote_id', $loteId)->first();
    expect($r->resultado_dados['certidao_stj']['status'])->toBe('Negativa')
        ->and($r->resultado_dados['certidao_stj']['certidao_codigo'])->toBe('STJ-999')
        ->and($r->resultado_dados['razao_social'])->toBe('EMPRESA REAL');

    $throttle->shouldHaveReceived('aguardar')->with('infosimples')->atLeast()->once();
});

it('612 nada consta sem site_receipt arquiva evidência sintética (fonte foi paga)', function () {
    // CEIS/CNEP/PGFN/INPI devolvem 612 sem comprovante — a chamada é billable, então o usuário
    // não pode ficar sem documento de arquivo. O motor gera o PDF de "nada consta" (lote 263).
    Illuminate\Support\Facades\Storage::fake('local');
    Http::fake([
        'minhareceita.org/*' => Http::response([
            'razao_social' => 'EMPRESA REAL', 'descricao_situacao_cadastral' => 'ATIVA', 'situacao_cadastral' => 2,
            'uf' => 'SP', 'municipio' => 'SAO PAULO', 'qsa' => [], 'cnaes_secundarios' => [],
        ], 200),
        'api.infosimples.com/*' => Http::response([
            'code' => 612, 'code_message' => 'Sem dados na origem.',
            'data' => [], 'data_count' => 0, 'errors' => [], 'site_receipts' => [],
        ], 200),
    ]);

    [$user, $pid] = criarUserComParticipante(10.0);

    $resp = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['ceis'],
        'tab_id' => 't-612',
    ])->assertOk();

    $r = \App\Models\ConsultaResultado::where('consulta_lote_id', $resp->json('consulta_lote_id'))->first();
    expect($r->resultado_dados['ceis']['status'])->toBe('Negativa')
        ->and($r->resultado_dados['ceis']['comprovante_sintetico'])->toBeTrue()
        ->and($r->resultado_dados['ceis']['comprovante_arquivo'])->toEndWith('.pdf');
    Illuminate\Support\Facades\Storage::disk('local')->assertExists($r->resultado_dados['ceis']['comprovante_arquivo']);
});

it('CEAT recebe nome (razao social), cnpj e cpf_solicitante do dono da conta nos params', function () {
    // Regressao do smoke 606: CEAT exige `nome` (lote 260) + `cpf_solicitante` (lote 261, TRT24).
    // O cadastro (minhareceita) injeta a razao oficial da RFB; o job injeta o CPF do DONO DA CONTA
    // (users.cpf) como cpf_solicitante. Params tem que sair com nome + cnpj + cpf_solicitante do user.
    $capturado = [];
    Http::fake(function ($request) use (&$capturado) {
        $url = $request->url();
        if (str_contains($url, 'minhareceita.org')) {
            return Http::response([
                'razao_social' => 'RAZAO OFICIAL RFB', 'descricao_situacao_cadastral' => 'ATIVA',
                'situacao_cadastral' => 2, 'uf' => 'SP', 'municipio' => 'SAO PAULO', 'qsa' => [], 'cnaes_secundarios' => [],
            ], 200);
        }
        if (str_contains($url, '/tribunal/trt2/ceat')) {
            $capturado = $request->data();
        }

        return Http::response([
            'code' => 200, 'code_message' => 'ok',
            'data' => [['nada_consta' => true, 'conseguiu_emitir_certidao_negativa' => true, 'numero_certidao' => 'CEAT-1']],
            'data_count' => 1, 'errors' => [], 'site_receipts' => [],
        ], 200);
    });

    $user = User::factory()->create(['credits' => 10.0, 'cpf' => '39053344705']);
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'RAZAO DO BANCO',
        'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['ceat_trt'],
        'tab_id' => 't-ceat',
    ])->assertOk();

    expect($capturado['nome'] ?? null)->toBe('RAZAO OFICIAL RFB')
        ->and($capturado['cnpj'] ?? null)->toBe('19131243000197')
        ->and($capturado['cpf_solicitante'] ?? null)->toBe('39053344705');
});

it('tela /app/consultas mostra tudo que tem integracao, vendavel ou em manutencao', function () {
    [$user] = criarUserComParticipante(7.50);
    $registry = app(\App\Services\Consultas\FonteRegistry::class);

    // O corte da vitrine é "existe integração escrita", não "está vendável hoje": fonte pausada na
    // origem (protestos/falências) já foi vendida e é anunciada pelos kits — sumir com ela faria
    // parecer que saiu do produto.
    $this->actingAs($user)->get('/app/consultas')
        ->assertOk()
        ->assertSee('Nova Consulta')
        ->assertSee('CND Federal (Receita/PGFN)')
        ->assertSee('SINTEGRA')
        ->assertSee('Situação Cadastral e Análise Fiscal (grátis)')
        ->assertSee('Dívida Ativa: Lista de Devedores PGFN')
        ->assertSee('Em manutenção')
        ->assertSee('data-documentos-label="CPF"', false)
        ->assertSee('data-documentos-label="CNPJ"', false)
        // Gancho da cobertura por alvo ("Roda em 8 de 11 alvos"). Sem ele o card volta ao
        // comportamento antigo — desmarcar em silêncio e não dizer nada.
        ->assertSee('fonte-opt-cobertura', false)
        ->assertSee('id="consulta-filtro-busca"', false)
        ->assertDontSee('id="consulta-filtro-pessoa"', false)
        ->assertSee('id="consulta-filtro-grupo"', false)
        ->assertDontSee('id="consulta-filtro-estado"', false)
        ->assertSee('data-estado="disponivel"', false)
        ->assertSee('data-orgao-logo="institucional"', false)
        // A camada de monograma fica ATRÁS da marca e vale para todo card — é ela que segura a
        // identificação quando um asset 404. Já a asserção antiga (`data-orgao-logo="monograma"`)
        // exigia que ALGUMA fonte da vitrine estivesse sem marca institucional; desde 2026-08-25
        // as 18 que faltavam foram mapeadas em `config/orgaos.php` e nenhuma cai mais no
        // fallback, então o teste passaria a cobrar de volta o buraco que a tarefa fechou.
        ->assertSee('data-orgao-sigla', false)
        ->assertSee('/'.\App\Support\LogoMiniatura::caminho('images/orgaos/receita-federal.svg'), false)
        ->assertSee('title="Receita Federal do Brasil"', false)
        // O catálogo é a ETAPA 1 da trilha, não mais um modal: o painel `.modal-panel` morreu e o
        // que prova que a vitrine está na página é o painel da etapa com os cards dentro.
        ->assertSee('data-etapa-painel="1"', false)
        ->assertSee('id="etapa-catalogo"', false)
        ->assertDontSee('id="modal-consultas"', false)
        ->assertSee("R\$\u{A0}1,00")
        ->assertViewHas('gruposFontes', function ($g) use ($registry) {
            $fontes = collect($g)->flatMap(fn (array $grupo) => $grupo['fontes']);

            return $fontes->every(fn (array $f) => $registry->get($f['chave']) !== null)
                && $fontes->contains(fn (array $f) => $f['em_manutencao'] === true)
                && $fontes->contains(fn (array $f) => $f['selecionavel'] === true)
                && $fontes->firstWhere('chave', 'cadastro')['orgao_logo'] === 'images/orgaos/receita-federal.svg'
                && $fontes->firstWhere('chave', 'sintegra')['orgao_logo'] === 'images/orgaos/sintegra.svg'
                // A SPU não tem marca própria em fundo claro: o asset anterior era a assinatura
                // BRANCA sobre `logo_fundo` navy, e saía invisível onde o fundo não chegava.
                // Caiu na assinatura `gov.br`, que dispensa fundo — daí o `logo_fundo` nulo.
                && $fontes->firstWhere('chave', 'spu_dados_imoveis')['orgao_logo'] === 'images/orgaos/govbr.png'
                && $fontes->firstWhere('chave', 'spu_dados_imoveis')['orgao_logo_fundo'] === null
                // Fonte multi-origem (27 SEFAZ) não tem brasão possível — e também não leva a marca
                // da casa: com ela, CND Estadual, CND Municipal e Análise Fiscal chegavam ao
                // usuário com a MESMA arte. Sem logo, o card cai na placa de sigla.
                && $fontes->firstWhere('chave', 'cnd_estadual')['orgao_logo'] === null;
        });
});

it('mapa de marcas institucionais aponta somente para assets locais existentes', function () {
    $marcas = (array) config('orgaos.marcas', []);
    $mapa = (array) config('orgaos.por_fonte', []);

    $marcasAusentes = array_values(array_diff(array_unique(array_values($mapa)), array_keys($marcas)));
    $arquivosAusentes = collect($marcas)
        ->filter(fn (array $marca) => ! is_file(public_path($marca['logo'] ?? '')))
        ->keys()
        ->values()
        ->all();

    expect($marcas)->not->toBeEmpty()
        ->and($marcasAusentes)->toBe([])
        ->and($arquivosAusentes)->toBe([]);
});

it('vitrine renderiza os ganchos do catalogo responsivo e da trilha', function () {
    [$user] = criarUserComParticipante(7.50);

    // Asserção no DOM SERVIDO, não no texto-fonte do JS. A versão anterior deste teste procurava
    // substrings como `var PAGINA_TAMANHO_MOBILE = 6;` e `topbarAltura` dentro do arquivo: ficava
    // vermelha ao renomear uma variável local (sem mudar comportamento) e continuava VERDE se o
    // listener de media query fosse apagado (mudando o comportamento). O que a view precisa
    // garantir são os ganchos que o JS opera; o resto é comportamento, e comportamento se prova
    // no navegador, não com `file_get_contents`.
    $this->actingAs($user)->get('/app/consultas')
        ->assertOk()
        // Trilha de 3 etapas + painel de cada uma. O id perdeu o "s" em 2026-08-17: a trilha
        // virou o partial `_trilha-etapas`, compartilhado com `/app/monitoramento`, e todos os
        // ids dela derivam do `prefixo` (`etapa` aqui, `mon` lá) — `etapas-trilha` era o único
        // que não seguia o padrão. Nada mais no código referenciava o id antigo.
        ->assertSee('id="etapa-trilha"', false)
        ->assertSee('data-etapa-painel="1"', false)
        ->assertSee('data-etapa-painel="2"', false)
        ->assertSee('data-etapa-painel="3"', false)
        // Contador de progresso (UI distinta da trilha).
        ->assertSee('id="etapa-progresso-barra"', false)
        // Faixa compacta: o progresso não volta a ocupar um cartão alto acima do catálogo.
        ->assertSee('id="etapa-progresso" class="rounded border border-gray-300 bg-white px-3 py-2', false)
        ->assertSee('lg:py-1.5', false)
        // Catálogo: chips de categoria, grade paginada e o hidden que guarda o filtro.
        ->assertSee('id="catalogo-categorias"', false)
        ->assertSee('id="catalogo-paginacao"', false)
        ->assertSee('id="fontes-grid"', false)
        ->assertSee('id="consulta-filtro-grupo"', false);
});

it('a unica promessa do catalogo sao os dezoito do RI Digital, escondidos atras do link', function () {
    [$user] = criarUserComParticipante(7.50);

    // As 36 entradas sem integração foram removidas em 2026-07-28. Em 30/11/2026 o Felipe pediu dezoito
    // produtos do RI Digital "Em breve": ficam fora da grade e aparecem só com `?roadmap=1`.
    $this->actingAs($user)->get('/app/consultas')
        ->assertOk()
        ->assertViewHas('totalRoadmap', 18)
        ->assertSee('Ver o que vem por aí')
        ->assertDontSee('Monitor registral da matrícula');

    $this->actingAs($user)->get('/app/consultas?roadmap=1')
        ->assertOk()
        ->assertSee('Monitor registral da matrícula')
        ->assertSee('Em breve');
});

it('prefill de re-emissao: ?fonte=&documento= pre-marca fonte e alvo do usuario', function () {
    [$user, $pid] = criarUserComParticipante();

    $this->actingAs($user)
        ->get('/app/consultas?fonte=certidao_stj&documento=19131243000197')
        ->assertOk()
        ->assertViewHas('prefill', fn ($p) => $p['fontes'] === ['certidao_stj']
            && $p['alvo']['tipo'] === 'participante'
            && $p['alvo']['id'] === $pid);

    // Documento de OUTRO usuário nunca resolve alvo.
    $outro = User::factory()->create();
    $this->actingAs($outro)
        ->get('/app/consultas?fonte=certidao_stj&documento=19131243000197')
        ->assertOk()
        ->assertViewHas('prefill', fn ($p) => $p['alvo'] === null);
});

it('prefill e listagem de alvos aceitam CPF somente na tela avulsa', function () {
    $user = User::factory()->create();
    $pid = criarParticipanteCpf($user);

    $this->actingAs($user)
        ->get('/app/consultas?fonte=cadastro_pf&documento=52998224725')
        ->assertOk()
        ->assertViewHas('prefill', fn ($p) => $p['fontes'] === ['cadastro_pf']
            && $p['alvo']['tipo'] === 'participante'
            && $p['alvo']['id'] === $pid
            && $p['alvo']['tipoPessoa'] === 'PF');

    $this->actingAs($user)
        ->getJson('/app/consulta/nova/participantes?tipo_documento=PF&permitir_cpf=1&per_page=10')
        ->assertOk()
        ->assertJsonPath('data.0.id', $pid)
        ->assertJsonPath('data.0.pode_consultar', true);

    $this->actingAs($user)
        ->getJson('/app/consulta/nova/participantes?tipo_documento=PF&per_page=10')
        ->assertOk()
        ->assertJsonPath('data.0.pode_consultar', false);
});

/**
 * A seção CONTENCIOSO morreu em 2026-07-28 (docs/plataforma/sidebar.md): o item "Consulta" dela
 * apontava pro MESMO /app/consultas da seção CONSULTAS — duplicação de rótulo, não de
 * destino. A visão advogado passou a ser SUBTRATIVA (recebe a seção FISCAL colapsada), e o
 * painel de consulta continua acessível às duas personas, como sempre foi.
 */
it('painel de consulta é o mesmo destino nas duas personas, sem seção CONTENCIOSO', function () {
    foreach (['advogado', 'contador'] as $persona) {
        $user = User::factory()->create(['persona' => $persona]);

        $this->actingAs($user)->get('/app/consultas')
            ->assertOk()
            ->assertDontSee('CONTENCIOSO')
            ->assertSee('href="/app/consultas"', false)
            // A listagem única de Cálculos vive em CONSULTAS nas duas visões
            ->assertSee('href="/app/calculos"', false);
    }
});

it('visão advogado recebe a seção FISCAL colapsada e contador expandida', function () {
    // A asserção antiga era `sidebar__section--collapsible` presente/ausente na página. Ficou
    // falsa duas vezes: DIREITO passou a ser sempre <details> (2026-07-28) e FISCAL também
    // (2026-08-08, para a faixa de visão do topo alternar só o `open`). O que a visão decide é
    // qual seção NASCE ABERTA — é isso que se testa aqui.
    $tagFiscal = function (string $html): string {
        $pos = strpos($html, 'data-visao-secao="fiscal"');
        expect($pos)->not->toBeFalse();
        $ini = strrpos(substr($html, 0, $pos), '<details');

        return substr($html, $ini, $pos - $ini);
    };

    $advogado = User::factory()->create(['persona' => 'advogado']);
    $html = $this->actingAs($advogado)->get('/app/consultas')->assertOk()->getContent();
    expect($tagFiscal($html))->not->toMatch('/\sopen[\s>]/');

    $contador = User::factory()->create(['persona' => 'contador']);
    $html = $this->actingAs($contador)->get('/app/consultas')->assertOk()->getContent();
    expect($tagFiscal($html))->toMatch('/\sopen[\s>]/');
});

it('showLote de avulso CONCLUIDO com fontes falhas nao estoura 500 (regressao lote 260)', function () {
    // Bug real de prod: modal de retry renderizava server-side com $lote->plano->nome (null em
    // lote avulso) quando havia fontes elegíveis a retry → 500 na página inteira.
    [$user, $pid] = criarUserComParticipante();

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['certidao_stj', 'falencias'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 2.00, 'tab_id' => 't',
    ]);
    $lote->participantes()->attach($pid);

    \App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $pid,
        'user_id' => $user->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => [
            'razao_social' => 'PART',
            'certidao_stj' => ['status' => 'Negativa'],
            'consultas_realizadas' => ['certidao_stj'],
            '_fontes_erro' => ['falencias' => ['codigo' => 615, 'origem' => 'integracao', 'status' => 'retry', 'tentativas' => 1]],
        ],
    ]);

    // A página abre E oferece a reconsulta da fonte que falhou, precificada POR FONTE (2026-08-11).
    // Antes o lote avulso era excluído do retry justamente porque a precificação era por plano.
    $this->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertViewHas('retryPendentes', fn ($r) => ($r['por_fonte'] ?? false) === true
            && collect($r['elegiveis'] ?? [])->pluck('fonte')->all() === ['falencias']);
});

/**
 * F5 — "Monitorar esta seleção" no resultado do lote. É o par do "Consultar novamente" ao lado:
 * um refaz UMA vez, o outro passa a mesma seleção ao monitoramento, que a repete sozinho. Está
 * aqui, e não só na vitrine, porque é aqui que o usuário decide que quer acompanhar aquele alvo.
 */
it('lote à la carte oferece levar a seleção para o monitoramento, com fontes e alvos na URL', function () {
    [$user, $pid] = criarUserComParticipante();

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['certidao_stj', 'cnd_federal'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 2.00, 'tab_id' => 't',
    ]);
    $lote->participantes()->attach($pid);

    \App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $pid, 'user_id' => $user->id,
        'status' => 'sucesso', 'consultado_em' => now(),
        'resultado_dados' => [
            'razao_social' => 'PART',
            'certidao_stj' => ['status' => 'Negativa'],
            'consultas_realizadas' => ['certidao_stj', 'cnd_federal'],
        ],
    ]);

    $html = $this->actingAs($user)->get("/app/consulta/lote/{$lote->id}")->assertOk()->getContent();

    expect($html)->toContain('Monitorar esta seleção')
        // As quatro decisões pós-resultado vivem na mesma barra responsiva: uma coluna no
        // celular, duas no tablet e fila compacta só quando há largura de desktop.
        ->toContain('data-consulta-acoes')
        ->toContain('data-proximos-passos-acoes')
        ->toContain('Nova consulta')
        ->toContain('Consultar novamente')
        ->toContain('Gerar relatório')
        ->toContain('alvo=participante%3A'.$pid)
        // Contratação separada desde 2026-09-27, preservando seleção e frequência.
        ->toContain('/app/monitoramento/contratar?')
        ->toContain('frequencia=mensal');
    // As duas fontes viajam; o corte do que pode virar assinatura é do controller de destino.
    // `fonte` (singular) é o nome do param no prefill de `/app/consultas`.
    expect($html)->toMatch('/fonte=[^"&]*certidao_stj/');
});

it('lote com carteira grande leva só as consultas, e diz isso no rótulo', function () {
    // `alvo=` com centenas de ids estoura o buffer de cabeçalho do nginx (8k) e a página volta 400.
    // O rótulo muda junto — prometer os alvos e entregar a tela vazia seria pior que não os levar.
    $user = User::factory()->create(['credits' => 10.0]);
    $cliente = donoTeste($user->id);

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['certidao_stj'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 51, 'creditos_cobrados' => 51.00, 'tab_id' => 't',
    ]);

    for ($i = 0; $i < 51; $i++) {
        $pid = DB::table('participantes')->insertGetId([
            'cliente_id' => $cliente, 'user_id' => $user->id,
            'documento' => str_pad((string) (10000000000000 + $i), 14, '0', STR_PAD_LEFT),
            'razao_social' => 'PART '.$i, 'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
        ]);
        \App\Models\ConsultaResultado::create([
            'consulta_lote_id' => $lote->id, 'participante_id' => $pid, 'user_id' => $user->id,
            'status' => 'sucesso', 'consultado_em' => now(),
            'resultado_dados' => ['razao_social' => 'PART '.$i, 'certidao_stj' => ['status' => 'Negativa'], 'consultas_realizadas' => ['certidao_stj']],
        ]);
    }

    $html = $this->actingAs($user)->get("/app/consulta/lote/{$lote->id}")->assertOk()->getContent();

    expect($html)->toContain('Monitorar estas consultas')
        ->not->toContain('alvo=participante');
});

it('retry em lote avulso SEM falha não tem o que reconsultar (422, sem cobrar)', function () {
    [$user] = criarUserComParticipante();

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['cnd_federal'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 1.00, 'tab_id' => 't',
    ]);

    // Sem `_fontes_erro`, não há fonte elegível — o 422 vem da ausência de falha, não mais de um
    // bloqueio do formato do lote (que caiu junto com a precificação por plano).
    $this->actingAs($user)->getJson("/app/consulta/lote/{$lote->id}/retry/pendentes")
        ->assertOk()->assertJson(['elegiveis' => [], 'total_preco_creditos' => 0]);

    $this->actingAs($user)->postJson("/app/consulta/lote/{$lote->id}/retry")
        ->assertStatus(422);
});

it('seleção só de fontes gratuitas respeita o cap de consultas grátis (sem 1ª compra)', function () {
    Bus::fake();
    Http::fake();
    config()->set('trial.limite_consultas_gratuito', 3);

    [$user, $pid] = criarUserComParticipante(0.0);
    $outros = collect(range(1, 3))->map(fn ($i) => DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '1913124300019'.$i, 'razao_social' => "P{$i}",
        'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
    ]))->all();

    // `cadastro` custa R$ 0,00, então `hasEnough($user, 0)` é sempre true: sem o cap, a consulta
    // cadastral seria ILIMITADA e grátis pra quem nunca comprou — e esta é a tela principal.
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => array_merge([$pid], $outros), // 4 alvos > limite 3
        'fontes' => ['cadastro'],
        'tab_id' => 'tab-gratis',
    ])->assertStatus(402)->assertJsonPath('cap_gratuito.limite', 3);

    expect(ConsultaLote::where('user_id', $user->id)->count())->toBe(0);

    // Dentro do limite passa, e o lote grátis PASSA A CONTAR no cap (creditos_cobrados = 0).
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cadastro'],
        'tab_id' => 'tab-gratis-2',
    ])->assertOk();

    $cap = app(\App\Services\PricingCatalogService::class)->gratuitoCapStatus($user->fresh());
    expect($cap['usados'])->toBe(1)->and($cap['restantes'])->toBe(2);
});

it('cap grátis não se aplica a seleção paga nem a quem já comprou', function () {
    Bus::fake();
    Http::fake();
    config()->set('trial.limite_consultas_gratuito', 1);

    [$user, $pid] = criarUserComParticipante(10.0);

    // Seleção PAGA passa pelo saldo, não pelo cap — o cap é só do caminho sem custo.
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_federal'],
        'tab_id' => 'tab-paga',
    ])->assertOk();

    // Lote pago (creditos_cobrados > 0) não entra na conta das gratuitas.
    expect(app(\App\Services\PricingCatalogService::class)->gratuitoCapStatus($user->fresh())['usados'])->toBe(0);
});

it('persiste data_inicio_atividade vinda do cadastro no contexto do alvo para o retry manual', function () {
    // Regressão: o contexto do alvo é gravado ANTES do loop de fontes, quando o alvo ainda não
    // tem a data de abertura. Sem a re-gravação ao final, a reconsulta manual do BCB Valores a
    // Receber ficava INDISPONÍVEL num alvo cuja data só existiu no cadastro daquele lote.
    config()->set('advocacia.fontes_publicas_liberadas', ['bcb_valores_receber']);

    Http::fake([
        'minhareceita.org/*' => Http::response([
            'cnpj' => '19131243000197',
            'razao_social' => 'PART OFICIAL',
            'data_inicio_atividade' => '2010-03-15',
            'uf' => 'SP',
            'municipio' => 'SAO PAULO',
        ], 200),
        '*bcb/valores-receber*' => Http::response([
            'code' => 200,
            'code_message' => 'ok',
            'data' => [['possui_valores_receber' => true]],
        ], 200),
    ]);

    app()->instance(
        \App\Services\Consultas\ThrottleProvider::class,
        Mockery::spy(\App\Services\Consultas\ThrottleProvider::class),
    );

    [$user, $pid] = criarUserComParticipante(10.0);
    // O participante NÃO tem a data no cadastro local: ela só existe na resposta da minhareceita.
    expect(DB::table('participantes')->where('id', $pid)->value('data_inicio_atividade'))->toBeNull();

    $resp = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['bcb_valores_receber'],
        'tab_id' => 'tab-bcb-pj',
    ])->assertOk();

    $resultado = \App\Models\ConsultaResultado::where('consulta_lote_id', $resp->json('consulta_lote_id'))
        ->firstOrFail();

    expect($resultado->resultado_dados['_alvo_contexto']['data_inicio_atividade'])->toBe('2010-03-15')
        ->and($resultado->resultado_dados['bcb_valores_receber']['status'])->toBe('Positiva');

    // O retry manual reconstrói o alvo a partir do contexto — a fonte volta a ser aplicável.
    $alvo = (new ReflectionMethod(\App\Services\Consultas\RetryConsultaService::class, 'resolverAlvo'))
        ->invoke(
            app(\App\Services\Consultas\RetryConsultaService::class),
            $resp->json('consulta_lote_id'),
            'participante',
            $pid,
        );

    expect((new \App\Services\Consultas\Fontes\Advocacia\BcbValoresReceberFonte)->aplicavelPara($alvo))
        ->toBeTrue();
});

it('o lote conta o que NAO se aplicou, para o parcial nao parecer cheio', function () {
    Bus::fake();
    Http::fake();
    [$user, $pj] = criarUserComParticipante(10.0);
    $cpf = criarParticipanteCpf($user);

    $resp = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pj, $cpf],
        'fontes' => ['cndt', 'quitacao_eleitoral'],
        'dados_pf' => [
            ['tipo' => 'participante', 'id' => $cpf, 'nome' => 'Maria da Silva', 'birthdate' => '1980-05-10'],
        ],
        'tab_id' => 'lote-parcial',
    ])->assertOk();

    // O POST devolve o resumo, mas o front redireciona na hora: quem tem de contar a verdade é a
    // página do lote, que o usuário revisita.
    $this->actingAs($user)->get('/app/consulta/lote/'.$resp->json('consulta_lote_id'))
        ->assertOk()
        ->assertSee('Não se aplicaram a todos os alvos')
        ->assertSee('CNDT (débitos trabalhistas)')
        ->assertSee('não aceita CPF');
});

it('parcela_codigo chega ao alvo — sem isso a fonte SIGEF cobra e nunca roda', function () {
    Bus::fake();
    Http::fake();
    [$user, $pid] = criarUserComParticipante(10.0);

    // `ref:<16 hex>` é o que o `PatrimonioService` gera quando a origem não devolve código, e é o
    // que o deep-link de `/app/bens` carrega. A regex antiga (36 hex exatos) derrubava o POST
    // INTEIRO num 422 — sobre um campo que o usuário não digita e não sabe corrigir.
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['cnd_federal'],
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid, 'parcela_codigo' => 'ref:0123456789abcdef']],
        'tab_id' => 'sigef',
    ])->assertOk();

    // E o campo tem de CHEGAR ao alvo: é dali que `SigefDetalhesParcelaFonte::aplicavelPara()` lê.
    Bus::assertBatched(fn ($batch) => $batch->jobs->first()->alvo['parcela_codigo'] === 'ref:0123456789abcdef');
});

it('participação societária gratuita compartilha a cota cadastral e libera após depósito', function () {
    Bus::fake();
    Http::preventStrayRequests();
    config()->set('rfb.disponivel_forcado', true);
    config()->set('trial.limite_consultas_gratuito', 3);
    [$user, $pid] = criarUserComParticipante(0.0);

    ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['cadastro'], 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 2, 'creditos_cobrados' => 0, 'tab_id' => 'cota-anterior',
    ]);
    $pedido = ['participante_ids' => [$pid], 'fontes' => ['participacao_societaria'], 'tab_id' => 'societaria-gratis'];
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', $pedido)->assertOk();
    $lote = ConsultaLote::where('tab_id', 'societaria-gratis')->firstOrFail();
    expect((float) $lote->creditos_cobrados)->toBe(0.0)
        ->and($user->fresh()->credits)->toBe(0.0);

    foreach (['trial_bonus', 'manual_add'] as $tipo) {
        \App\Models\SaldoTransacao::create(['user_id' => $user->id, 'type' => $tipo, 'amount' => 100, 'balance_after' => 100]);
    }
    $pedido['tab_id'] = 'societaria-bloqueada';
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido)
        ->assertStatus(402)->assertJsonPath('cap_gratuito.limite', 3);
    expect(ConsultaLote::where('tab_id', 'societaria-bloqueada')->exists())->toBeFalse();

    \App\Models\SaldoTransacao::create(['user_id' => $user->id, 'type' => 'purchase', 'amount' => 100, 'balance_after' => 100]);
    $pedido['tab_id'] = 'societaria-apos-deposito';
    $this->postJson('/app/consulta/nova/fontes/executar', $pedido)->assertOk();
    expect((float) ConsultaLote::where('tab_id', 'societaria-apos-deposito')->firstOrFail()->creditos_cobrados)->toBe(0.0);
    Http::assertNothingSent();
});

it('participação societária conserva gratuidade na margem dos planos pagos', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    foreach (['free', 'essencial', 'profissional', 'escritorio', 'corporativo'] as $codigo) {
        $user = User::factory()->create();
        if ($codigo !== 'free') {
            \App\Models\AccountSubscription::create([
                'user_id' => $user->id,
                'subscription_plan_id' => \App\Models\SubscriptionPlan::where('codigo', $codigo)->value('id'),
                'status' => 'ativa', 'iniciada_em' => now(),
            ]);
        }
        expect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe('participacao_societaria', [], $user->id))->toBe(0.0);
    }
});
