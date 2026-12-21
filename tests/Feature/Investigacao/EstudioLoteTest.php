<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Api\BuscaNacional\ResultadoBuscaNacional;
use App\Support\Consultas\EscopoUfFonte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const ESTUDIO_LOTE = '/app/investigacao/estudio';

beforeEach(function () {
    Http::preventStrayRequests();
    config(['mapas.ativo' => false, 'rfb.enriquecimento_max' => 0, 'rpa.ativo' => true, 'rpa.token' => 'teste']);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
});

afterEach(fn () => Http::assertNothingSent());

function loteDoEstudio(User $user, array $dados, array $fontes, bool $nacional = false, string $status = 'concluido', string $cpf = '52998224725'): ConsultaLote
{
    $participante = Participante::firstOrCreate(['user_id' => $user->id, 'documento' => $cpf],
        ['cliente_id' => donoTeste($user->id), 'tipo_documento' => 'PF', 'razao_social' => 'Marina Teles Andrade']);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'tab_id' => (string) Str::uuid(), 'status' => $status, 'origem' => 'consulta',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'fontes_selecionadas' => $fontes,
        'resultado_resumo' => $nacional ? ['api_slug' => 'busca-processual-nacional', 'busca_nacional' => [
            'documento' => $cpf, 'fontes' => $fontes, 'precos' => [], 'fatias' => 1,
        ]] : [],
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $participante->id,
        'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now(), 'resultado_dados' => $dados,
    ]);

    return $lote->refresh();
}

it('informa a quantidade da fonte no status mesmo quando o lote tem uma única ficha', function ($chave, $bloco, $esperado, $erro = false) {
    $dados = [$chave => $bloco];
    if ($erro) {
        $dados['_fontes_erro'][$chave] = ['status' => 'fatal'];
    }
    $lote = loteDoEstudio($this->admin, $dados, [$chave]);
    $this->getJson("/app/consulta/lote/{$lote->id}/status")->assertOk()
        ->assertJsonPath('total_resultados', 1)
        ->assertJsonPath('rede.alvos.0.fontes.0.chave', $chave)
        ->assertJsonStructure(['rede' => ['alvos' => [['fontes' => [['quantidade']]]]]])
        ->assertJsonPath('rede.alvos.0.fontes.0.quantidade', $esperado);
})->with([
    'Quod' => ['cadastro_quod', ['status' => 'Positiva', 'registros' => [[], []]], 2],
    'Quod sem cadastro' => ['cadastro_quod', ['status' => 'Negativa', 'nada_consta' => true, 'registros' => []], 0],
    'lista vazia' => ['cadastro_quod', ['registros' => []], 0],
    'base privada' => ['investigativa_cpf', ['enderecos' => ['A'], 'telefones' => ['B', 'C'], 'emails' => ['D'], 'parentes' => [[]]], 5],
    'tribunal paginado' => ['tjsp_esaj_primeiro_grau', ['total_registros' => 80, 'registros' => [[]]], 80],
    'processos' => ['tjsp_esaj_primeiro_grau', ['total_processos' => 9], 9],
    'total encontrado' => ['protestos', ['total_encontrado' => 4], 4],
    'sem total' => ['protestos', ['status' => 'SUCESSO'], null],
    'total textual' => ['protestos', ['total_registros' => '8'], null],
    'veredito' => ['protestos', ['status_consulta' => 'NAO_ENCONTRADO'], 0],
    'falha' => ['cadastro_quod', ['registros' => [[]]], null, true],
    'indeterminado' => ['cadastro_quod', ['status' => 'INDETERMINADO', 'total_registros' => 9], null],
]);

it('oferece a mesma escolha antes do cadastro e com a ficha do titular', function () {
    $semFicha = $this->getJson(ESTUDIO_LOTE.'/consultas?modo=familias&tipo_pessoa=PF')->assertOk()->json();
    $this->assertDatabaseCount('pessoas', 0);
    $id = $this->postJson(ESTUDIO_LOTE.'/pessoas', ['documento' => '52998224725'])->assertCreated()->json('id');
    $ficha = $this->getJson(ESTUDIO_LOTE."/catalogo/$id?familias=1")->assertOk()
        ->assertJsonStructure(['*' => ['descricao', 'valor', 'minimo', 'requisitos', 'pf', 'tipos', 'ufs', 'preco_label', 'cota', 'url']])->json();
    expect(array_column($semFicha, 'chave'))->toBe(array_column($ficha, 'chave'));
    $itens = collect($ficha)->keyBy('chave');
    expect($itens->has('busca_processual_nacional'))->toBeTrue()
        ->and($itens['busca_processual_nacional']['tipos'])->toBe(['PF', 'PJ'])
        ->and($itens['busca_processual_nacional']['ufs'])->toBeNull();
    foreach ($itens as $chave => $item) {
        expect($item['ufs'])->toBe(EscopoUfFonte::ufsDe($chave));
    }
    $this->getJson(ESTUDIO_LOTE.'/consultas?modo=familias')->assertUnprocessable();
    $this->actingAs(User::factory()->create(['is_admin' => true]))->getJson(ESTUDIO_LOTE."/catalogo/$id")->assertNotFound();
});

it('omite a busca nacional quando o ator não pode solicitá-la', function () {
    // No piloto todo admin tem permissão. Simule a negativa da política sem alterar a regra real.
    $ator = new class extends User
    {
        protected $table = 'users';

        public function podeBuscaNacional(): bool
        {
            return false;
        }
    };
    $ator->setRawAttributes($this->admin->getAttributes(), true);
    $ator->exists = true;
    $id = $this->actingAs($ator)->postJson(ESTUDIO_LOTE.'/pessoas', ['documento' => '52998224725'])->assertCreated()->json('id');
    $this->getJson(ESTUDIO_LOTE."/catalogo/$id")->assertOk()->assertJsonMissing(['chave' => 'busca_processual_nacional']);
});

it('restringe os contatos a um lote da conta, sem enviar o bloco bruto', function () {
    loteDoEstudio($this->admin, ['investigativa_cpf' => ['emails' => ['antigo@example.org']]], ['investigativa_cpf']);
    $lote = loteDoEstudio($this->admin, [
        'cadastro_quod' => ['status' => 'Positiva', 'registros' => [
            ['tipo' => 'Endereço', 'contato' => 'Rua dos Jacarandás, 51 - Centro - Campinas/SP - 13000-000', 'visto_em' => '03/12/2026'],
            ['tipo' => 'Telefone', 'contato' => '(11) 91234-5678', 'visto_em' => '05/10/2025'],
        ]],
        'investigativa_cpf' => ['nome' => 'Nome reservado', 'enderecos' => ['Estrada do Lago'], 'emails' => ['teste@example.org']],
    ], ['cadastro_quod', 'investigativa_cpf']);
    $url = route('app.investigacao.estudio.consultas.lote', $lote->id);
    $r = $this->getJson($url)->assertOk()->assertJsonCount(4, 'contatos')
        ->assertJsonPath('contatos.0.cidade', 'CAMPINAS')->assertJsonPath('contatos.0.uf', 'SP')
        ->assertJsonPath('contatos.0.visto_em', '2026-12-03')->assertJsonPath('contatos.1.tipo', 'telefone')
        ->assertJsonPath('contatos.2.valor', 'Estrada do Lago')->assertJsonPath('contatos.2.visto_em', null)
        ->assertJsonPath('contatos.3.valor', 'teste@example.org')->assertJsonPath('resumo.enderecos', 2);
    expect($r->headers->get('Cache-Control'))->toContain('private', 'no-store')
        ->and($r->getContent())->not->toContain('antigo@example.org', 'Nome reservado');
    $this->actingAs(User::factory()->create(['is_admin' => true]))->getJson($url)->assertNotFound();
    $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
});

it('consolida dois graus pelo CNJ, separa falhas e respeita o total da página', function (bool $nacional) {
    $fontes = ['tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau', 'tjsp_esaj_primeiro_grau'];
    $processo = ['processo' => '8000001-00.2024.8.05.0001', 'classe' => 'Procedimento Comum', 'vara' => '1ª Vara'];
    $lote = loteDoEstudio($this->admin, [
        $fontes[0] => ['status' => 'Positiva', 'total_registros' => 12, 'registros' => [$processo]],
        $fontes[1] => ['status' => 'Positiva', 'total_registros' => 1, 'registros' => [$processo]],
        '_fontes_erro' => [$fontes[2] => ['status' => 'retry']],
    ], $fontes, $nacional);
    $resposta = $this->getJson(ESTUDIO_LOTE."/consultas/lote/{$lote->id}")->assertOk()
        ->assertJsonPath('resumo.processos', 12)->assertJsonPath('resumo.tribunais_com_processo', 1)
        ->assertJsonPath('resumo.feitas', 3)->assertJsonPath('resumo.previstas', 3)
        ->assertJsonPath('resumo.falhas.0.sigla', 'TJSP')->assertJsonCount(1, 'processos')
        ->assertJsonPath('processos.0.grau', null)->assertJsonPath('processos.0.tribunal', 'TJBA')
        ->assertJsonPath('processos.0.ano', 2024)->assertJsonPath('processos.0.orgao', '1ª Vara');
    if ($nacional) {
        expect($resposta->json('resumo.processos'))->toBe(app(ResultadoBuscaNacional::class)->montar($lote)['total']);
    }
})->with(['Busca Nacional' => true, 'avulsos' => false]);

it('distingue a fila dos tribunais que falharam enquanto a busca ainda está em andamento', function () {
    $lote = loteDoEstudio($this->admin, ['tjsp_esaj_primeiro_grau' => ['status' => 'Negativa']],
        ['tjsp_esaj_primeiro_grau', 'tjba_pje_primeiro_grau'], true, 'processando');
    $this->getJson(ESTUDIO_LOTE."/consultas/lote/{$lote->id}")->assertOk()
        ->assertJsonPath('resumo.feitas', 1)->assertJsonPath('resumo.previstas', 2)->assertJsonCount(0, 'resumo.falhas');
});

it('lê os locais da ficha sem cadastrar parentes nem transportar o vínculo pessoal', function () {
    $id = $this->postJson(ESTUDIO_LOTE.'/pessoas', ['documento' => '52998224725'])->assertCreated()->json('id');
    loteDoEstudio($this->admin, ['investigativa_cpf' => [
        'status' => 'Positiva', 'parentes' => [['nome' => 'Parente Exemplo', 'cpf' => '11144477735', 'parentesco' => 'IRMAO']],
    ]], ['investigativa_cpf']);
    $this->postJson(ESTUDIO_LOTE."/perfil/$id", ['somente_locais' => true])->assertOk()
        ->assertJsonCount(0, 'rede.nos')->assertJsonMissingPath('pessoas')->assertDontSee('11144477735');
    $this->assertDatabaseCount('pessoas', 1);
});

// As suítes de navegador reaproveitam as respostas HTTP daqui. Só o envio ao executor é simulado.
// Para exportar, use scripts/agente/container env ESTUDIO_EXEMPLOS=1 ./vendor/bin/pest ... --filter=exemplos
it('gera exemplos para o navegador a partir dos controllers, sem executar consultas', function () {
    config([
        'consultas.sollos_ativo' => true, 'consultas.providers.sollos.token' => 'teste',
        'consultas.infosimples_ativo' => true, 'consultas.providers.infosimples.token' => 'teste',
        'telegram.ponte.ativa' => true, 'telegram.skynet.comandos.cpf' => true,
        'advocacia.fontes_exigem_deposito' => [],
        'advocacia.fontes_publicas_liberadas' => [...config('advocacia.fontes_publicas_liberadas'),
            'protestos', 'pgfn_devedores', 'pge_sp_divida_ativa', 'cnd_federal', 'cndt'],
        'advocacia.fontes_pf_liberadas' => [...config('advocacia.fontes_pf_liberadas'),
            'cnd_federal', 'cndt', 'pgfn_devedores', 'pge_sp_divida_ativa'],
        'consultas.cndt_provider' => 'infosimples', 'consultas.pgfn_devedores_provider' => 'infosimples',
    ]);
    // A base local de sócios não está instalada no banco efêmero.
    \Illuminate\Support\Facades\Cache::put('rfb:socios:disponivel', true, 300);
    $this->admin->forceFill(['credits' => 150])->save();
    donoTeste($this->admin->id);
    $this->travelTo(now()->setDate(2026, 12, 21)->setTime(14, 30));
    $cpf = '52998224725';
    $novo = '11144477735';
    $base = ESTUDIO_LOTE;
    $amostras = [];
    $get = fn ($url) => $this->getJson($url)->assertOk()->json();
    $post = function ($url, $dados = []) {
        $resposta = $this->postJson($url, $dados);
        expect($resposta->isSuccessful())->toBeTrue($url.' '.($resposta->json('error') ?? $resposta->json('message')));

        return $resposta->json();
    };
    foreach (['PF', 'PJ'] as $tipo) {
        $amostras['catalogo'][$tipo] = $get("$base/consultas?modo=familias&tipo_pessoa=$tipo");
    }
    $amostras['vazia'] = $get("$base/lista?modo=seletor&q=$novo");
    foreach (['19131243000197' => 'Horizonte Serviços Ltda.', '12345678909' => 'Pedro Lima', $cpf => 'Marina Teles Andrade'] as $doc => $nome) {
        $id = $post("$base/pessoas", ['nome' => $nome, 'documento' => (string) $doc])['id'];
        $amostras['ficha'][$id] = $get("$base/ficha/$id");
        $amostras['perfil'][$id] = $post("$base/perfil/$id", ['somente_locais' => true]);
    }
    $amostras['lista'] = $get("$base/lista?modo=seletor");
    $amostras['recentes'] = $get("$base/lista?modo=recentes");
    $amostras['busca'] = $get("$base/lista?modo=seletor&q=Marina");
    $amostras['novo'] = $post("$base/pessoas", ['documento' => $novo, 'nome' => 'Ana Lima']);
    $amostras['semNome'] = $this->postJson('/app/consulta/nova/alvo/resolver', [
        'documento' => $novo, 'associacao' => 'propria', 'finalidade' => 'Cobrança de Dívida',
    ])->assertUnprocessable()->assertJsonPath('campo', 'nome')->json();
    $amostras['resolver'] = $post('/app/consulta/nova/alvo/resolver', [
        'documento' => $novo, 'nome' => 'Ana Lima', 'associacao' => 'propria', 'finalidade' => 'Cobrança de Dívida',
    ]);
    $quod = 'cadastro_quod';
    $registros = [
        ['tipo' => 'Endereço', 'contato' => 'Rua das Acácias, 174 - Cambuí - Campinas/SP - 13025-040', 'visto_em' => '18/12/2026'],
        ['tipo' => 'Endereço', 'contato' => 'Rua das Flores, 20 - Centro - Curitiba/PR - 80010-000', 'visto_em' => '14/09/2018'],
        ['tipo' => 'Endereço', 'contato' => 'Avenida das Palmeiras, 816 - Centro - Santos/SP - 11010-020', 'visto_em' => '22/03/2022'],
        ['tipo' => 'Endereço', 'contato' => 'Rua do Lago, 120 - Cambuí - Campinas/SP - 13025-060', 'visto_em' => '10/04/2025'],
        ['tipo' => 'Telefone', 'contato' => '(19) 98888-0123', 'visto_em' => '16/12/2026'],
        ['tipo' => 'Telefone', 'contato' => '(19) 3222-0147', 'visto_em' => '15/10/2025'],
        ['tipo' => 'Telefone', 'contato' => '(41) 97777-1234', 'visto_em' => '03/07/2018'],
        ['tipo' => 'Telefone', 'contato' => '(13) 3222-0112', 'visto_em' => '21/06/2021'],
    ];
    $positiva = fn ($lista) => ['status' => 'Positiva', 'total_registros' => count($lista), 'registros' => $lista];
    $negativa = ['status' => 'Negativa', 'nada_consta' => true, 'registros' => []];
    $cenario = function ($chave, $fontes, $dados, $parcial = [], $nacional = false, $status = 'concluido', $doc = '52998224725') use (&$amostras, $get, $base) {
        $lote = loteDoEstudio($this->admin, $parcial, $fontes, $nacional, 'processando', $doc);
        $url = "/app/consulta/lote/{$lote->id}/status";
        $detalhe = "$base/consultas/lote/{$lote->id}";
        $emCurso = $get($url);
        $andamento = $get($detalhe);
        $lote->resultados()->first()->update(['resultado_dados' => $dados]);
        $lote->update(['status' => $status]);
        $final = $get($url);
        $resultado = $get($detalhe);
        $pagina = route('app.consulta.lote.show', $lote->id, false);
        $amostras['lotes'][$chave] = compact('emCurso', 'andamento', 'final', 'resultado', 'pagina');
    };
    $cenario('localizar', [$quod], [$quod => $positiva($registros)]);
    $post("$base/sincronizar", ['apos' => 0]);
    $amostras['jaTem'] = $get("$base/ficha/$id");
    $amostras['comEndereco'] = $post("$base/perfil/$id", ['somente_locais' => true]);
    $amostras['catalogoFicha'] = $get("$base/catalogo/$id?familias=1");
    $amostras['alvos'] = $post('/app/consulta/nova/alvo/resolver-lote', ['documentos' => $cpf]);
    $amostras['semAlvos'] = $post('/app/consulta/nova/alvo/resolver-lote', ['documentos' => '12345678909']);
    $cenario('zero', [$quod], [$quod => $negativa]);
    $cenario('novo', [$quod], [$quod => $negativa], doc: $novo);
    $cenario('falha', [$quod], ['_fontes_erro' => [$quod => ['status' => 'fatal']]], status: 'erro');
    $cenario('semTotal', ['protestos'], ['protestos' => ['status' => 'SUCESSO']]);
    $cenario('semProtestos', ['protestos'], ['protestos' => ['status' => 'NAO_ENCONTRADO']]);
    $cenario('muitos', [$quod, 'investigativa_cpf'], [
        $quod => $positiva($registros), 'investigativa_cpf' => ['status' => 'Positiva',
            'enderecos' => array_map(fn ($i) => "Rua do Sol, $i - Centro - Santos/SP", range(1, 36)),
            'emails' => ['marina@example.org']],
    ]);
    $tribunais = ['tjsp_esaj_primeiro_grau', 'tjba_pje_segundo_grau', 'tjsc_eproc_primeiro_grau',
        'trf4_processos_primeiro_grau', 'tjba_pje_primeiro_grau', 'tjsp_esaj_segundo_grau'];
    $processos = array_map(fn ($n) => [
        'processo' => sprintf('8%06d-00.%d.8.26.0001', $n, 2026 - $n % 6),
        'classe' => $n % 2 ? 'Procedimento Comum Cível' : 'Execução de Título Extrajudicial',
        'assunto' => $n % 2 ? 'Contratos Bancários' : 'Compra e Venda',
        'vara' => '2ª Vara Cível', 'distribuicao' => '18/05/'.(2026 - $n % 6),
    ], range(1, 59));
    $parcial = [
        $tribunais[0] => $positiva(array_slice($processos, 0, 5)),
        $tribunais[1] => $positiva([['processo' => '8000001-00.2024.8.05.0001', 'classe' => 'Apelação Cível']]),
        $tribunais[2] => $negativa,
    ];
    $completo = [
        $tribunais[0] => $positiva($processos), $tribunais[3] => $negativa, $tribunais[4] => $negativa,
        '_fontes_erro' => [$tribunais[5] => ['status' => 'retry']],
    ] + $parcial;
    $cenario('processos', $tribunais, $completo, $parcial, true);
    $cenario('avulsos', [$tribunais[0]], [$tribunais[0] => $parcial[$tribunais[0]]]);
    $cenario('inconclusivo', [$tribunais[1]], [$tribunais[1] => ['status' => 'INDETERMINADO']]);
    $cenario('soFalhas', [$tribunais[5]], ['_fontes_erro' => $completo['_fontes_erro']], [], true);
    $cenario('zeroProcessos', $tribunais, array_fill_keys($tribunais, $negativa), [], true);
    $disponiveis = array_column($amostras['catalogo']['PF'], 'chave');
    foreach (array_intersect([$quod, 'busca_processual_nacional', 'protestos', $tribunais[0], 'participacao_societaria'], $disponiveis) as $chave) {
        $amostras['precos'][$chave] = $post('/app/consulta/nova/fontes/calcular-custo', [
            'fontes' => [$chave], 'quantidade' => 1, 'tipos_pessoa' => ['PF'],
            'dados_pf' => [['documento' => $novo, 'tipo_pessoa' => 'PF']],
            'finalidade_sensivel' => 'Cobrança de Dívida',
        ]);
    }
    expect($disponiveis)->toContain('protestos', 'cadastro_quod', 'cnd_federal', 'cndt', 'participacao_societaria', 'busca_processual_nacional')
        ->and($amostras['comEndereco']['rede']['nos'][0]['uf'])->toBe('SP')
        ->and($amostras['comEndereco']['rede']['arestas'][0]['visto_em'])->toBe('18/12/2026')
        ->and($amostras['lotes']['muitos']['resultado']['resumo']['enderecos'])->toBe(40)
        ->and($amostras['lotes']['processos']['resultado']['resumo']['processos'])->toBe(60);
    if (getenv('ESTUDIO_EXEMPLOS')) {
        fwrite(STDOUT, "\nESTUDIO_JSON ".json_encode($amostras, JSON_THROW_ON_ERROR)."\n");
    }
});
