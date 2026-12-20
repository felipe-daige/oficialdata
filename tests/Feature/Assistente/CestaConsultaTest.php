<?php

use App\Models\ConsultaLote;
use App\Models\Participante;
use App\Models\User;
use App\Services\Assistente\CestaConsulta;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\HistoricoConversa;
use App\Services\Assistente\PoliticaUso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

uses(DatabaseTransactions::class);

/** Helpers com prefixo próprio: helper de Pest é global e colide entre arquivos da suíte. */
function cestaDono(float $saldo = 10.0): User
{
    $user = User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
    $user->forceFill(['credits' => $saldo])->save();

    return $user->fresh();
}

function cestaParticipante(User $user, string $documento = '19131243000197', ?string $uf = 'SP'): int
{
    return DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => $documento,
        'razao_social' => 'ALVO DO CHAT', 'uf' => $uf, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function cestaPreparar(User $dono, array $args): array
{
    return app(CestaConsulta::class)->preparar($args, $dono, app(HistoricoConversa::class)->abrir($dono));
}

beforeEach(function () {
    config(['cache.default' => 'array']);
    config()->set('advocacia.preco_gratuito_por_categoria', ['investigacao' => 1.0, 'certidoes' => 1.0, 'processos' => 1.0, 'simples' => 1.0]);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set(['assistente.ativo' => true, 'assistente.faixa3_ativa' => false,
        'assistente.gasto_dia_faixa2' => 20.0, 'assistente.gasto_dia_faixa3' => 100.0]);
    // Nenhuma origem externa pode ser tocada: o lote é aberto com a fila falsa e ninguém o processa.
    Http::preventStrayRequests();
    Bus::fake();
});

it('sem alvo devolve falta_alvo, sem token e sem guardar pedido', function () {
    $r = cestaPreparar(cestaDono(), ['alvo_tipo' => 'documento', 'alvo_id' => 0, 'documento' => '', 'nome' => '',
        'fontes' => ['cndt'], 'dados_json' => '{}']);

    expect($r['estado'])->toBe('falta_alvo')->and($r)->not->toHaveKey('confirmacao');
});

it('recusa documento invalido e fonte que nao existe, antes de qualquer cartao', function () {
    $dono = cestaDono();
    expect(fn () => cestaPreparar($dono, ['alvo_tipo' => 'documento', 'documento' => '11111111111', 'fontes' => ['cndt']]))
        ->toThrow(ValidationException::class)
        ->and(fn () => cestaPreparar($dono, ['alvo_tipo' => 'documento', 'documento' => '19131243000197', 'fontes' => ['fonte_inventada']]))
        ->toThrow(ValidationException::class);
});

it('alvo do acervo com fonte aplicavel fica pronta e o token nunca vai ao modelo', function () {
    $dono = cestaDono();
    $pid = cestaParticipante($dono);
    $r = cestaPreparar($dono, ['alvo_tipo' => 'participante', 'alvo_id' => $pid, 'documento' => '', 'nome' => '',
        'fontes' => ['cndt'], 'dados_json' => '{}']);

    expect($r['estado'])->toBe('pronta')->and($r['faixa'])->toBe(2)
        ->and($r['alvo'])->toMatchArray(['tipo' => 'participante', 'id' => $pid, 'novo' => false, 'tipo_pessoa' => 'PJ'])
        ->and(array_column($r['fontes'], 'chave'))->toBe(['cndt'])
        ->and($r['confirmacao'])->toHaveLength(48);

    // O turno tira `confirmacao` do que devolve ao modelo: prova no código que monta o `function_call_output`.
    $fonte = file_get_contents((new ReflectionClass(ConversaAssistente::class))->getFileName());
    expect($fonte)->toContain("unset(\$paraModelo['confirmacao'], \$paraModelo['para_tela']);");
});

it('documento digitado que ja esta no acervo reaproveita o cadastro; o que nao esta segue como novo', function () {
    $dono = cestaDono();
    $pid = cestaParticipante($dono);
    $existente = cestaPreparar($dono, ['alvo_tipo' => 'documento', 'documento' => '19.131.243/0001-97', 'fontes' => ['cndt']]);
    $novo = cestaPreparar($dono, ['alvo_tipo' => 'documento', 'documento' => '11222333000181', 'nome' => 'Empresa Nova', 'fontes' => ['cndt']]);

    expect($existente['alvo'])->toMatchArray(['tipo' => 'participante', 'id' => $pid, 'novo' => false])
        ->and($novo['alvo'])->toMatchArray(['novo' => true, 'nome' => 'Empresa Nova', 'tipo_pessoa' => 'PJ'])
        ->and($novo['estado'])->toBe('pronta');
});

it('alvo de outra conta nao e aceito', function () {
    $dono = cestaDono();
    $outro = User::factory()->create();
    $alheio = cestaParticipante($outro, '11222333000181');

    expect(fn () => cestaPreparar($dono, ['alvo_tipo' => 'participante', 'alvo_id' => $alheio, 'fontes' => ['cndt']]))
        ->toThrow(ValidationException::class);
});

it('fonte que exige dado do alvo devolve falta_dado com o rotulo, e fica pronta quando o dado chega', function () {
    $dono = cestaDono();
    $pid = cestaParticipante($dono);
    $catalogo = app(App\Services\Advocacia\CatalogoFontesAvulsas::class);
    // A primeira fonte com requisito de alvo de UM campo que esta conta alcança no ambiente de teste.
    $chave = collect((array) config('advocacia.requisitos_alvo'))
        ->filter(fn ($campos) => count((array) $campos) === 1 && ! in_array($campos[0], ['uf'], true))->keys()
        ->first(fn ($c) => in_array($c, $catalogo->chavesDisponiveis(userId: $dono->id), true) && $catalogo->aceitaTipo($c, 'PJ')
            && ! $catalogo->temPrecoDinamico([$c]));
    expect($chave)->not->toBeNull();
    $campo = config("advocacia.requisitos_alvo.{$chave}")[0];

    $falta = cestaPreparar($dono, ['alvo_tipo' => 'participante', 'alvo_id' => $pid, 'fontes' => [$chave], 'dados_json' => '{}']);
    expect($falta['estado'])->toBe('falta_dado')->and($falta)->not->toHaveKey('confirmacao')
        ->and($falta['faltando'][0]['campo'])->toBe($campo)
        ->and($falta['faltando'][0]['rotulo'])->toBe(config("advocacia.rotulos_campos.{$campo}"))
        ->and($falta['para_tela']['reenvio']['fontes'])->toBe([$chave]);

    $valor = ['placa' => 'ABC1D23', 'telefone' => '11999998888', 'email' => 'a@b.com', 'ano' => '2025'][$campo] ?? '12345678901';
    $pronta = cestaPreparar($dono, ['alvo_tipo' => 'participante', 'alvo_id' => $pid, 'fontes' => [$chave],
        'dados_json' => json_encode([$campo => $valor, 'campo_inventado' => 'x'])]);
    expect($pronta['estado'])->toBe('pronta')->and(array_column($pronta['dados'], 'valor'))->toBe([$valor]);
});

it('ato de cartorio nao entra em bloco e, com a faixa 3 desligada, nao ganha botao', function () {
    $dono = cestaDono();
    $pid = cestaParticipante($dono);
    $catalogo = app(App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $cartorio = collect($catalogo->chavesDisponiveis(userId: $dono->id))->first(fn ($c) => $catalogo->temPrecoDinamico([$c]));
    if ($cartorio === null) {
        $this->markTestSkipped('Nenhuma fonte de emolumento disponível neste ambiente.');
    }

    expect(fn () => cestaPreparar($dono, ['alvo_tipo' => 'participante', 'alvo_id' => $pid, 'fontes' => [$cartorio, 'cndt']]))
        ->toThrow(ValidationException::class, 'confirmado sozinho');

    $dados = ['uf' => 'SP', 'imovel_matricula' => '12345', 'imovel_cartorio' => '1', 'imovel_municipio' => 'Campinas', 'imovel_uf' => 'SP'];
    $r = cestaPreparar($dono, ['alvo_tipo' => 'participante', 'alvo_id' => $pid, 'fontes' => [$cartorio], 'dados' => $dados]);
    if ($r['estado'] === 'pronta') {
        expect($r['faixa'])->toBe(3)->and($r)->toHaveKey('bloqueio')->and($r)->not->toHaveKey('confirmacao');
    } else {
        expect($r)->not->toHaveKey('confirmacao');
    }
});

it('preparar, cotar e confirmar: cobra uma vez pela porta da tela, marca a origem e o replay nao debita de novo', function () {
    $dono = cestaDono(10.0);
    $pid = cestaParticipante($dono);
    $http = fn () => $this->actingAs($dono)->withHeader('referer', url('/app/assistente'));

    $cartao = $http()->postJson('/app/assistente/consulta/preparar', ['alvo_tipo' => 'participante', 'alvo_id' => $pid, 'fontes' => ['cndt']])
        ->assertOk()->assertJsonMissingPath('orientacao')->json();
    expect($cartao['estado'])->toBe('pronta');

    $http()->postJson('/app/assistente/consulta/cotar', ['confirmacao' => $cartao['confirmacao']])
        ->assertOk()->assertJson(['custo_total_reais' => 1.0, 'saldo_suficiente' => true]);
    expect(ConsultaLote::where('user_id', $dono->id)->where('tab_id', $cartao['pedido'])->exists())->toBeFalse();

    // A última unidade usada em outra aba não pode virar uma cobrança sem uma nova confirmação.
    $http()->postJson('/app/assistente/consulta/confirmar', [
        'confirmacao' => $cartao['confirmacao'], 'confirmado' => true, 'total_confirmado' => 0,
    ])->assertUnprocessable()->assertJsonPath('message', 'O valor mudou. Confira a nova cotação antes de confirmar.');
    expect((float) $dono->fresh()->credits)->toBe(10.0)
        ->and(ConsultaLote::where('user_id', $dono->id)->where('tab_id', $cartao['pedido'])->exists())->toBeFalse();

    // Sem o aceite explícito não há consulta.
    $http()->postJson('/app/assistente/consulta/confirmar', ['confirmacao' => $cartao['confirmacao']])->assertStatus(422);

    $ok = $http()->postJson('/app/assistente/consulta/confirmar', ['confirmacao' => $cartao['confirmacao'], 'confirmado' => true, 'total_confirmado' => 1])
        ->assertOk()->json();
    $lote = ConsultaLote::findOrFail($ok['lote_id']);
    expect($lote->tab_id)->toBe($cartao['pedido'])->and($lote->origem)->toBe('assistente')
        ->and($lote->fontes_selecionadas)->toBe(['cndt'])
        ->and((float) $dono->fresh()->credits)->toBe(9.0)
        ->and(app(PoliticaUso::class)->gastoDoDia($dono, 2))->toBe(1.0);

    $replay = $http()->postJson('/app/assistente/consulta/confirmar', ['confirmacao' => $cartao['confirmacao'], 'confirmado' => true])
        ->assertOk()->json();
    expect($replay['lote_id'])->toBe($lote->id)
        ->and((float) $dono->fresh()->credits)->toBe(9.0)
        ->and(ConsultaLote::where('user_id', $dono->id)->where('tab_id', $cartao['pedido'])->count())->toBe(1);

    $http()->getJson('/app/assistente/consulta/pedido/'.$cartao['pedido'])->assertOk()
        ->assertJson(['lote_id' => $lote->id, 'url' => '/app/consulta/lote/'.$lote->id]);
});

it('cartao repintado (recarga, gaveta, voltar) retoma o pedido vivo: a situacao devolve o token ate o clique', function () {
    $dono = cestaDono(10.0);
    $pid = cestaParticipante($dono);
    $cartao = cestaPreparar($dono, ['alvo_tipo' => 'participante', 'alvo_id' => $pid, 'fontes' => ['cndt']]);
    $situacao = fn () => $this->actingAs($dono)->getJson('/app/assistente/consulta/pedido/'.$cartao['pedido'])->assertOk()->json();

    // O histórico não guarda o token; sem a retomada, o cartão repintado ficava sem botão (20/11/2026).
    expect($situacao())->toMatchArray(['lote_id' => null, 'confirmacao' => $cartao['confirmacao']]);

    $this->actingAs($dono)->postJson('/app/assistente/consulta/confirmar', ['confirmacao' => $cartao['confirmacao'], 'confirmado' => true])
        ->assertOk();
    expect($situacao())->not->toHaveKey('confirmacao')->and($situacao()['lote_id'])->toBeInt();
});

it('pedido de conversa reiniciada nao e retomado', function () {
    $dono = cestaDono(10.0);
    $pid = cestaParticipante($dono);
    $cartao = cestaPreparar($dono, ['alvo_tipo' => 'participante', 'alvo_id' => $pid, 'fontes' => ['cndt']]);

    $this->actingAs($dono)->postJson('/app/assistente/reiniciar')->assertOk();
    $this->actingAs($dono)->getJson('/app/assistente/consulta/pedido/'.$cartao['pedido'])->assertOk()
        ->assertExactJson(['lote_id' => null]);
});

it('pedido acima do teto diario do assistente e recusado sem abrir lote nem debitar', function () {
    config()->set('assistente.gasto_dia_faixa2', 0.5);
    $dono = cestaDono(10.0);
    $pid = cestaParticipante($dono);
    $cartao = cestaPreparar($dono, ['alvo_tipo' => 'participante', 'alvo_id' => $pid, 'fontes' => ['cndt']]);

    $this->actingAs($dono)->postJson('/app/assistente/consulta/confirmar', ['confirmacao' => $cartao['confirmacao'], 'confirmado' => true])
        ->assertStatus(429);
    expect(ConsultaLote::where('user_id', $dono->id)->where('tab_id', $cartao['pedido'])->exists())->toBeFalse()
        ->and((float) $dono->fresh()->credits)->toBe(10.0);
});

it('alvo novo so e cadastrado no clique de confirmar, com o nome que a pessoa deu', function () {
    $dono = cestaDono(10.0);
    donoTeste($dono->id); // a associação padrão do chat é a empresa própria da conta
    $cartao = cestaPreparar($dono, ['alvo_tipo' => 'documento', 'documento' => '11222333000181', 'nome' => '', 'fontes' => ['cndt']]);
    expect(Participante::where('user_id', $dono->id)->where('documento', '11222333000181')->exists())->toBeFalse();

    // Sem nome o cadastro é recusado pela regra da tela — e nada é cobrado.
    $this->actingAs($dono)->postJson('/app/assistente/consulta/confirmar', ['confirmacao' => $cartao['confirmacao'], 'confirmado' => true])
        ->assertStatus(422);
    expect((float) $dono->fresh()->credits)->toBe(10.0);

    $ok = $this->actingAs($dono)->postJson('/app/assistente/consulta/confirmar', ['confirmacao' => $cartao['confirmacao'],
        'confirmado' => true, 'nome' => 'Empresa Nova Ltda', 'associacao' => 'propria'])->assertOk()->json();
    $p = Participante::where('user_id', $dono->id)->where('documento', '11222333000181')->first();
    expect($p)->not->toBeNull()->and($p->razao_social)->toBe('Empresa Nova Ltda')
        ->and(ConsultaLote::find($ok['lote_id'])->user_id)->toBe($dono->id);
});

it('token de outra conversa ou inexistente nao confirma nada', function () {
    $dono = cestaDono(10.0);
    $this->actingAs($dono)->postJson('/app/assistente/consulta/confirmar', ['confirmacao' => str_repeat('x', 48), 'confirmado' => true])
        ->assertStatus(409);
    expect((float) $dono->fresh()->credits)->toBe(10.0);
});

it('quem nao e o ator do piloto nao prepara nem confirma', function () {
    config(['assistente.aberto_para_todos' => false]); // semântica do piloto (antes da abertura de 21/11/2026)
    cestaDono();
    $outro = User::factory()->create();
    $this->actingAs($outro)->postJson('/app/assistente/consulta/preparar', ['fontes' => ['cndt']])->assertStatus(403);
    $this->actingAs($outro)->postJson('/app/assistente/consulta/confirmar', ['confirmacao' => str_repeat('x', 48), 'confirmado' => true])->assertStatus(403);
});

it('o turno oferece preparar_consulta ao modelo e o prompt proibe dizer que consultou', function () {
    $prompt = (string) (new ReflectionClass(ConversaAssistente::class))->getConstant('INSTRUCOES');
    $ferramentas = (new ReflectionMethod(ConversaAssistente::class, 'ferramentas'))->invoke(new ConversaAssistente);
    $def = collect($ferramentas)->firstWhere('name', 'preparar_consulta');

    expect($prompt)->toContain('chame preparar_consulta')->toContain('Nunca diga que consultou')
        ->and($prompt)->not->toContain('NÃO executa cobranças, consultas externas')
        ->and($def)->not->toBeNull()
        ->and($def['parameters']['required'])->toBe(['alvo_tipo', 'alvo_id', 'documento', 'nome', 'fontes', 'dados_json'])
        ->and($def['strict'])->toBeTrue();
});

it('a ferramenta do turno prepara pela mesma cesta e nao executa nada', function () {
    $dono = cestaDono(10.0);
    $pid = cestaParticipante($dono);
    $request = Illuminate\Http\Request::create('/app/assistente/mensagem', 'POST');
    $session = app('session')->driver();
    $session->setId('cesta-test');
    $session->start();
    $request->setLaravelSession($session);
    $request->setUserResolver(fn () => $dono);

    $r = app(App\Services\Assistente\FerramentasAssistente::class)->executar('preparar_consulta', ['alvo_tipo' => 'participante',
        'alvo_id' => $pid, 'documento' => '', 'nome' => '', 'fontes' => ['cndt'], 'dados_json' => '{}'], $request);

    expect($r['estado'])->toBe('pronta')
        ->and(ConsultaLote::where('user_id', $dono->id)->where('tab_id', $r['pedido'])->exists())->toBeFalse()
        ->and((float) $dono->fresh()->credits)->toBe(10.0);
    Bus::assertNothingBatched();
});

/** Lote do chat no meio do caminho: `cndt` já respondeu (com PDF arquivado), `cnd_federal` está no ar. */
function cestaLoteComLinhaDoTempo(User $dono, string $pedido, array $dados = [], string $status = 'processando'): ConsultaLote
{
    $lote = ConsultaLote::create(['user_id' => $dono->id, 'fontes_selecionadas' => ['cndt', 'cnd_federal'], 'status' => $status,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => $pedido, 'origem' => 'assistente']);
    App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_tipo' => 'participante', 'alvo_documento' => '19131243000197',
        'status' => 'pendente', 'resultado_dados' => array_replace_recursive([
            '_alvo_contexto' => ['nome' => 'Alvo privado', 'documento' => '19131243000197'],
            '_rede_execucao' => ['tab_id' => $pedido, 'iniciado_em' => now()->subSeconds(42)->toIso8601String(), 'ativa' => 'cnd_federal',
                'ativa_em' => now()->subSeconds(20)->toIso8601String(), 'fontes' => [
                    ['chave' => 'cndt', 'executada' => 'cndt', 'nome' => 'CNDT', 'atributos' => ['cndt']],
                    ['chave' => 'cnd_federal', 'executada' => 'cnd_federal', 'nome' => 'CND Federal', 'atributos' => ['cnd_federal']],
                ]],
            '_fontes_meta' => ['cndt' => ['status' => 'sucesso', 'em' => now()->subSeconds(24)->toIso8601String()]],
            'cndt' => ['status' => 'NEGATIVA', 'comprovante_arquivo' => 'comprovantes/1/cndt.pdf'],
        ], $dados)]);

    return $lote;
}

it('situacao do pedido traz a linha do tempo por fonte com veredito e pdf', function () {
    // 20/11/2026: o cartão do chat vira linha do tempo. Estado por CHAVE gravada (presenter), nunca pela
    // posição do job; PDF só do comprovante arquivado; leitura R$ 0.
    $dono = cestaDono();
    $pedido = (string) Str::uuid();
    $lote = cestaLoteComLinhaDoTempo($dono, $pedido);

    $s = $this->actingAs($dono)->getJson('/app/assistente/consulta/pedido/'.$pedido)->assertOk()->json();

    expect($s)->toMatchArray(['lote_id' => $lote->id, 'em_andamento' => true, 'url' => '/app/consulta/lote/'.$lote->id])
        ->and($s['alvo']['nome'])->toBe('Alvo privado')
        ->and($s['iniciado_em'])->not->toBeNull()->and($s['agora'])->not->toBeNull()->and($s['encerrado_em'])->toBeNull()
        ->and(array_column($s['fontes'], 'chave'))->toBe(['cndt', 'cnd_federal'])
        ->and($s['fontes'][0])->toMatchArray(['estado' => 'recebida', 'leitura' => 'NEGATIVA'])
        ->and($s['fontes'][0]['selo']['hex'])->toBe(App\Support\CertidaoBadge::HEX_REGULAR)
        ->and($s['fontes'][0]['pdf_url'])->toEndWith('/comprovante/cndt')
        ->and($s['fontes'][1])->toMatchArray(['estado' => 'processando', 'selo' => null, 'pdf_url' => null, 'leitura' => null]);
});

it('fonte sem veredito não ganha selo, só a leitura', function () {
    // `FonteSemVeredito`: "Positiva" ali é "encontrei", não dívida — selo de irregular seria mentira.
    $dono = cestaDono();
    $pedido = (string) Str::uuid();
    cestaLoteComLinhaDoTempo($dono, $pedido, [
        '_rede_execucao' => ['ativa' => '', 'fontes' => [['chave' => 'obito', 'executada' => 'obito', 'nome' => 'Óbito', 'atributos' => ['obito']]]],
        '_fontes_meta' => ['obito' => ['status' => 'sucesso', 'em' => now()->toIso8601String()]],
        'obito' => ['status' => 'Positiva'],
    ], 'finalizado');

    $fontes = collect($this->actingAs($dono)->getJson('/app/assistente/consulta/pedido/'.$pedido)->assertOk()->json('fontes'));
    $obito = $fontes->firstWhere('chave', 'obito');

    expect($obito['estado'])->toBe('recebida')->and($obito['selo'])->toBeNull()->and($obito['leitura'])->not->toBe('');
});

it('situacao traz a prévia do resultado de quem respondeu e nada de quem ainda roda', function () {
    // 20/11/2026: "não só o PDF, uma prévia do resultado". Vem do MESMO presenter da tela do lote
    // (`ResultadoDetalhePresenter::blocos`), recortado: mensagem, até 6 campos e o tamanho das listas.
    $dono = cestaDono();
    $pedido = (string) Str::uuid();
    cestaLoteComLinhaDoTempo($dono, $pedido, ['cndt' => ['status' => 'Negativa', 'mensagem' => 'Certidão Negativa de Débitos Trabalhistas emitida.',
        'certidao_codigo' => '12345678/2026', 'emissao_data' => '20/11/2026', 'data_validade' => '19/05/2027', 'conseguiu_emitir' => true,
        'validador_url' => 'https://cndt-certidao.tst.jus.br/consultarCertidao']]);

    $fontes = $this->actingAs($dono)->getJson('/app/assistente/consulta/pedido/'.$pedido)->assertOk()->json('fontes');
    $previa = $fontes[0]['previa'];
    $rotulos = array_column($previa['itens'], 'valor', 'label');

    expect($previa['mensagem'])->toBe('Certidão Negativa de Débitos Trabalhistas emitida.')
        ->and($rotulos['Certidão nº'] ?? null)->toBe('12345678/2026')
        ->and($rotulos['Validade'] ?? null)->toBe('19/05/2027')
        ->and(count($previa['itens']))->toBeLessThanOrEqual(6)
        ->and($previa['listas'])->toBe([])
        ->and($fontes[1]['previa'])->toBeNull();
});

it('fonte de duas etapas em emissão traz o aviso de espera do catálogo', function () {
    // A espera assíncrona fala o MESMO texto da vitrine (`especificidades`, peso de entrega): o chat não
    // inventa prazo. Só em quem ainda espera; quem respondeu não carrega aviso.
    $dono = cestaDono();
    $pedido = (string) Str::uuid();
    cestaLoteComLinhaDoTempo($dono, $pedido, [
        '_rede_execucao' => ['ativa' => '', 'fontes' => [
            ['chave' => 'cndt', 'executada' => 'cndt', 'nome' => 'CNDT', 'atributos' => ['cndt']],
            ['chave' => 'certidao_tjsp', 'executada' => 'certidao_tjsp', 'nome' => 'Certidão TJSP', 'atributos' => ['certidao_tjsp']]]],
        'certidao_tjsp' => ['status_consulta' => 'EM_EMISSAO', 'status' => 'Em emissão'],
    ], 'finalizado');

    $fontes = collect($this->actingAs($dono)->getJson('/app/assistente/consulta/pedido/'.$pedido)->assertOk()->json('fontes'));
    $tjsp = $fontes->firstWhere('chave', 'certidao_tjsp');

    expect($tjsp['estado'])->toBe('em_emissao')
        ->and($tjsp['espera']['rotulo'])->toBe('2 etapas')
        ->and($tjsp['espera']['texto'])->toContain('avisamos quando ficar pronto')
        ->and($fontes->firstWhere('chave', 'cndt')['espera'])->toBeNull();
});
