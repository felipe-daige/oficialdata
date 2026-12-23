<?php

use App\Models\CalculoAtualizacao;
use App\Models\IndiceEconomicoCache;
use App\Models\LancamentoAtualizacao;
use App\Models\Processo;
use App\Models\User;
use App\Services\Correcao\BcbClient;
use App\Services\Correcao\IpeadataClient;
use App\Services\Correcao\SidraClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;

// Sem trait de banco, os processos do paralelo dividem o mesmo banco e um apaga as linhas do outro.
uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->mock(IpeadataClient::class)->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    $this->mock(SidraClient::class)->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    $this->mock(BcbClient::class)->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    Cache::flush();
    IndiceEconomicoCache::truncate();
    $linhas = [];
    foreach (['2023-09-01', '2024-02-01', '2024-07-01', '2024-12-01'] as $mes) {
        $linhas[] = ['indice' => 'ipca', 'mes_referencia' => $mes, 'valor' => 100, 'created_at' => now(), 'updated_at' => now()];
    }
    IndiceEconomicoCache::insert($linhas);
});

afterEach(function () {
    LancamentoAtualizacao::query()->delete();
    CalculoAtualizacao::query()->delete();
    IndiceEconomicoCache::truncate();
});

function processoAssistente(int $userId, array $atributos = []): Processo
{
    return Processo::create(array_merge([
        'user_id' => $userId,
        'numero_cnj' => '00012345620248260100',
        'numero_formatado' => '0001234-56.2024.8.26.0100',
        'tribunal' => '8.26',
        'classe' => 'Procedimento Comum Cível',
        'valor_acao' => 1000.50,
        'distribuicao_em' => '2024-01-10 10:00:00',
        'polos' => ['reqte' => 'Fulana de Tal', 'reqdo' => 'Banco X S/A'],
    ], $atributos));
}

function respostasHttp(array $extra = []): array
{
    return ['versao' => 1, 'fluxo' => 'sentenca', 'etapa' => 'resultado', 'respostas' => array_merge([
        'reu' => 'particular', 'valor_cents' => 100000, 'caso' => 'outro', 'data_base' => '2024-03-01',
        'juros_desde' => 'citacao', 'data_juros' => '2024-03-01',
        'sentenca_fixou' => true, 'indice' => 'ipca', 'juros_taxa_mensal' => 1, 'virada_legal' => false,
        'intimado_523' => true, 'data_intimacao' => '2024-10-01',
        'sucumbencia' => 'percentual', 'sucumbencia_pct' => 10,
        'data_calculo' => '2024-12-31',
    ], $extra)];
}

it('prévia com respostas deriva o cálculo no servidor (multa e 523 aparecem)', function () {
    $m = $this->actingAs(User::factory()->create())
        ->postJson(route('app.atualizacao-judicial.previa'), ['respostas_assistente' => respostasHttp()])
        ->assertOk()->json('memoria');

    // IPCA plano: principal = 100000 + juros 1% a.m. de 01/03 a 31/12 (305 dias) = 10167.
    expect($m['principal_atualizado_cents'])->toBe(110167)
        ->and($m['multa_cents'])->toBe(11017)
        ->and($m['cumprimento_cents'])->toBe(11017)
        ->and($m['sucumbenciais_cents'])->toBe(11017)
        ->and($m['total_devido_cents'])->toBe(110167 + 11017 * 3);
});

it('respostas vencem campos de cálculo enviados junto', function () {
    $m = $this->actingAs(User::factory()->create())
        ->postJson(route('app.atualizacao-judicial.previa'), [
            'respostas_assistente' => respostasHttp(['intimado_523' => false]),
            'multa_pct' => 99, 'pct_cumprimento' => 99,
            'lancamentos' => [['tipo' => 'debito', 'valor_cents' => 999999999, 'data' => '2024-01-01']],
        ])->assertOk()->json('memoria');

    expect($m['multa_cents'])->toBe(0)
        ->and($m['cumprimento_cents'])->toBe(0)
        ->and($m['linhas'])->toHaveCount(1)
        ->and($m['linhas'][0]['valor_original_cents'])->toBe(100000);
});

it('data do cálculo antes da data-base → 422 com a mensagem da etapa', function () {
    $erros = $this->actingAs(User::factory()->create())
        ->postJson(route('app.atualizacao-judicial.previa'), ['respostas_assistente' => respostasHttp(['data_calculo' => '2024-01-01'])])
        ->assertStatus(422)
        ->json('errors');

    // A chave tem pontos — data_get (assertJsonPath) não a alcança.
    expect($erros['respostas_assistente.respostas.data_calculo'][0])->toBe('A data do cálculo precisa ser depois da data do valor.');
});

it('salvar pelo assistente guarda as respostas e reabre no assistente', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson(route('app.atualizacao-judicial.store'), [
        'titulo' => 'Cumprimento de sentença — teste', 'respostas_assistente' => respostasHttp(),
    ])->assertOk();

    $calc = CalculoAtualizacao::where('user_id', $user->id)->firstOrFail();
    expect($calc->respostas_assistente['fluxo'])->toBe('sentenca')
        ->and((float) $calc->pct_cumprimento)->toBe(10.0)
        ->and($calc->lancamentos()->count())->toBe(1);

    $this->actingAs($user)->get(route('app.atualizacao-judicial.show', $calc->id))
        ->assertOk()->assertSee('id="calc-assistente"', false);
    $this->actingAs($user)->get(route('app.atualizacao-judicial.show', $calc->id).'?avancado=1')
        ->assertOk()->assertSee('id="calc-assistente"', false);
});

it('salvar pelo avançado zera as respostas: passa a abrir no editor', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson(route('app.atualizacao-judicial.store'), [
        'titulo' => 'X', 'respostas_assistente' => respostasHttp(),
    ])->assertOk();
    $calc = CalculoAtualizacao::where('user_id', $user->id)->firstOrFail();

    $this->actingAs($user)->putJson(route('app.atualizacao-judicial.update', $calc->id), [
        'titulo' => 'X', 'regime' => 'selic_pura', 'data_correcao' => '2024-12-01',
        'lancamentos' => [['tipo' => 'debito', 'valor_cents' => 100000, 'data' => '2024-01-01']],
    ])->assertOk();

    expect($calc->fresh()->respostas_assistente)->toBeNull();
    $this->actingAs($user)->get(route('app.atualizacao-judicial.show', $calc->id))
        ->assertOk()->assertSee('Memória preservada com os parâmetros originais', false);
});

it('show sem respostas (cálculo antigo) e com versão desconhecida abre o editor, sem 500', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson(route('app.atualizacao-judicial.store'), [
        'titulo' => 'Antigo', 'regime' => 'selic_pura', 'data_correcao' => '2024-12-01',
        'lancamentos' => [['tipo' => 'debito', 'valor_cents' => 100000, 'data' => '2024-01-01']],
    ])->assertOk();
    $calc = CalculoAtualizacao::where('user_id', $user->id)->firstOrFail();

    $this->actingAs($user)->get(route('app.atualizacao-judicial.show', $calc->id))
        ->assertOk()->assertSee('Memória preservada com os parâmetros originais', false);

    $calc->forceFill(['respostas_assistente' => ['versao' => 99, 'fluxo' => 'sentenca', 'respostas' => []]])->save();
    $this->actingAs($user)->get(route('app.atualizacao-judicial.show', $calc->id))
        ->assertOk()->assertSee('Memória preservada com os parâmetros originais', false);
});

it('novo abre o assistente com e sem fluxo', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/app/atualizacao-judicial/novo?fluxo=sentenca')
        ->assertOk()->assertSee('id="calc-assistente"', false)->assertSee('data-fluxo="sentenca"', false);
    $this->actingAs($user)->get('/app/atualizacao-judicial/novo')
        ->assertOk()->assertSee('id="calc-assistente"', false);
});

it('assistente de sentença renderiza as 4 etapas e a frase do padrão legal vinda do preset', function () {
    $html = $this->actingAs(User::factory()->create())
        ->get('/app/atualizacao-judicial/novo?fluxo=sentenca')->assertOk()->getContent();

    foreach (['partes', 'condenacao', 'correcao', 'honorarios', 'resultado'] as $etapa) {
        expect($html)->toContain('data-etapa="'.$etapa.'"');
    }
    expect($html)->toContain(e(\App\Services\Correcao\PresetSentenca::descricao('particular')))
        ->and($html)->not->toContain('Ajuda com valores e datas')
        ->and($html)->toContain('art. 523')
        ->and($html)->toContain('data-m="parte_autora"')
        ->and($html)->not->toContain('data-etapa="processo"');
});

it('assistente de atualização renderiza as 2 etapas', function () {
    $html = $this->actingAs(User::factory()->create())
        ->get('/app/atualizacao-judicial/novo?fluxo=atualizacao')->assertOk()->getContent();

    foreach (['valor', 'indices', 'resultado'] as $etapa) {
        expect($html)->toContain('data-etapa="'.$etapa.'"');
    }
    expect($html)->not->toContain('data-etapa="honorarios"')
        ->and($html)->toContain('Identificação no PDF (opcional)');
});

it('com ?processo= o assistente traz as sugestões do processo do usuário, nunca de outro', function () {
    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $alheio = processoAssistente($outro->id, ['valor_acao' => 777.77]);
    $meu = processoAssistente($dono->id, ['numero_cnj' => '00099995520248260100', 'numero_formatado' => '0009999-55.2024.8.26.0100']);

    $this->actingAs($dono)->get('/app/atualizacao-judicial/novo?fluxo=sentenca&processo='.$alheio->id)
        ->assertOk()->assertDontSee('77777');
    $this->actingAs($dono)->get('/app/atualizacao-judicial/novo?fluxo=sentenca&processo='.$meu->id)
        ->assertOk()->assertSee('0009999-55.2024.8.26.0100');

    $alheio->delete();
    $meu->delete();
});

it('PDF e Excel exportam direto das respostas, sem salvar', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('app.atualizacao-judicial.exportar.pdf'), ['respostas_assistente' => respostasHttp()])
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($user)->post(route('app.atualizacao-judicial.exportar.excel'), ['respostas_assistente' => respostasHttp()])
        ->assertOk();

    expect(CalculoAtualizacao::where('user_id', $user->id)->count())->toBe(0);
});

it('a tela de resultado tem o total sem caminho para o editor antigo', function () {
    $html = $this->actingAs(User::factory()->create())
        ->get('/app/atualizacao-judicial/novo?fluxo=sentenca')->assertOk()->getContent();

    expect($html)->toContain('data-el="total"')
        ->and($html)->not->toContain('data-acao="avancado"')
        ->and($html)->toContain('Memória de cálculo');
});

it('resultado mostra composição e premissas; o botão diz se cria ou altera', function () {
    $user = User::factory()->create();
    $novo = $this->actingAs($user)->get('/app/atualizacao-judicial/novo?fluxo=sentenca')->assertOk()->getContent();

    expect($novo)->toContain('data-el="barra"')
        ->and($novo)->toContain('data-el="premissas"')
        ->and($novo)->toContain('Parâmetros do cálculo')
        ->and($novo)->toContain('Voltar para as respostas')
        ->and($novo)->toContain('Salvar agora')
        ->and($novo)->not->toContain('Salvar alterações');

    $this->actingAs($user)->postJson(route('app.atualizacao-judicial.store'), [
        'titulo' => 'Cumprimento de sentença — teste', 'respostas_assistente' => respostasHttp(),
    ])->assertOk();
    $calc = CalculoAtualizacao::where('user_id', $user->id)->firstOrFail();
    $this->actingAs($user)->get(route('app.atualizacao-judicial.show', $calc->id))
        ->assertOk()->assertSee('Salvar agora')->assertSee('Nome do cálculo (opcional)');
});

it('modal "Novo cálculo" oferece Cumprimento de sentença e Atualizar um valor', function () {
    $html = $this->actingAs(User::factory()->create())->get('/app/calculos')->assertOk()->getContent();

    expect($html)->toContain('/app/atualizacao-judicial/novo?fluxo=sentenca')
        ->and($html)->toContain('Cumprimento de sentença')
        ->and($html)->toContain('/app/atualizacao-judicial/novo?fluxo=atualizacao')
        ->and($html)->toContain('Atualizar um valor');
});

it('memória importada é apresentada sem reabrir formulário de edição', function () {
    $user = User::factory()->create();
    $calculo = new CalculoAtualizacao(['titulo' => 'Memória anterior', 'pct_cumprimento' => 10]);
    $calculo->user_id = $user->id;
    $calculo->save();
    $this->actingAs($user)->get('/app/atualizacao-judicial/'.$calculo->id)
        ->assertOk()->assertSee('Memória preservada com os parâmetros originais')
        ->assertDontSee('data-campo=', false);
    expect((float) $calculo->fresh()->pct_cumprimento)->toBe(10.0);
});

it('palette tem os atalhos do assistente', function () {
    $hrefs = collect(\App\Support\PaletteRegistry::catalogo())->pluck('href')->all();

    expect($hrefs)->toContain('/app/atualizacao-judicial/novo?fluxo=sentenca')
        ->and($hrefs)->toContain('/app/atualizacao-judicial/novo?fluxo=atualizacao');
});

it('"hoje" do assistente é o dia em São Paulo, não em UTC (depois das 21h)', function () {
    // 01:30 UTC do dia 25 = 22:30 do dia 24 em São Paulo.
    \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-09-25 01:30:00', 'UTC'));

    $html = $this->actingAs(User::factory()->create())
        ->get('/app/atualizacao-judicial/novo?fluxo=sentenca')->assertOk()->getContent();

    \Illuminate\Support\Carbon::setTestNow();
    expect($html)->toContain('"hoje":"2026-09-24"');
});

it('cálculo salvo expõe atualizado_em para o rascunho local não vencer o registro', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson(route('app.atualizacao-judicial.store'), [
        'titulo' => 'X', 'respostas_assistente' => respostasHttp(),
    ])->assertOk();
    $calc = CalculoAtualizacao::where('user_id', $user->id)->firstOrFail();

    $html = $this->actingAs($user)->get(route('app.atualizacao-judicial.show', $calc->id))->getContent();

    expect($html)->toContain('"atualizado_em":'.$calc->updated_at->getTimestampMs());
});

it('salva os detalhes de outro e os inclui na memória e no Excel', function () {
    $user = User::factory()->create();
    $respostas = respostasHttp(['caso_outro' => 'Aluguéis em atraso', 'juros_desde' => 'outra', 'juros_outra' => 'Vencimento']);
    $payload = ['titulo' => 'Descrição personalizada', 'respostas_assistente' => $respostas];
    $descricao = 'Condenação: Aluguéis em atraso · Juros desde: Vencimento';
    $this->actingAs($user)->postJson(route('app.atualizacao-judicial.store'), $payload)->assertOk();
    $calc = CalculoAtualizacao::where('user_id', $user->id)->firstOrFail();
    expect($calc->respostas_assistente['respostas']['caso_outro'])->toBe('Aluguéis em atraso')
        ->and($calc->lancamentos()->first()->descricao)->toBe($descricao);
    $memoria = $this->postJson(route('app.atualizacao-judicial.previa'), $payload)->assertOk()->json('memoria');
    expect($memoria['linhas'][0]['descricao'])->toBe($descricao);
    $pdf = $this->post(route('app.atualizacao-judicial.exportar.pdf'), $payload + ['modelo_pdf' => 'simples'])->assertOk()->getContent();
    $texto = (new Symfony\Component\Process\Process(['pdftotext', '-raw', '-', '-']))->setInput($pdf)->mustRun()->getOutput();
    expect(preg_replace('/\s+/u', ' ', $texto))->toContain('Aluguéis em Atraso', 'Vencimento');
    $response = $this->post(route('app.atualizacao-judicial.exportar.excel'), $payload)->assertOk();
    $zip = new ZipArchive;
    $path = $response->baseResponse->getFile()->getPathname();
    $zip->open($path);
    $xml = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $xml .= $zip->getFromIndex($i);
    }
    $zip->close();
    unlink($path);
    expect($xml)->toContain($descricao);
});

it('renderiza o assistente atualizado sem depender do layout global', function () {
    $html = $this->actingAs(User::factory()->create())->withHeader('X-Requested-With', 'XMLHttpRequest')
        ->get('/app/atualizacao-judicial/novo?fluxo=sentenca')->assertOk()->getContent();
    expect($html)->toContain('data-el="lista-verbas"', 'id="sugestoes-verbas"', 'Não, manter os da sentença', 'class="ca-salvar"');
});

it('custas reembolsáveis: prévia corrige sem juros e põe na base do 523, não na sucumbência', function () {
    $sem = $this->actingAs(User::factory()->create())
        ->postJson(route('app.atualizacao-judicial.previa'), ['respostas_assistente' => respostasHttp()])
        ->assertOk()->json('memoria');
    $com = $this->postJson(route('app.atualizacao-judicial.previa'), ['respostas_assistente' => respostasHttp([
        'tem_custas' => true,
        'custas' => [['tipo' => 'iniciais', 'valor_cents' => 50000, 'data' => '2024-03-01']],
    ])])->assertOk()->json('memoria');

    // IPCA plano: custas não corrigem nem rendem juros → 50000.
    expect($com['total_custas_cents'])->toBe(50000)
        ->and($com['linhas'][1]['juros_cents'])->toBe(0)
        ->and($com['multa_cents'])->toBe($sem['multa_cents'] + 5000)
        ->and($com['cumprimento_cents'])->toBe($sem['cumprimento_cents'] + 5000)
        ->and($com['sucumbenciais_cents'])->toBe($sem['sucumbenciais_cents'])
        ->and($com['total_devido_cents'])->toBe($sem['total_devido_cents'] + 50000 + 5000 + 5000);
});

it('custas com tem_custas falso: itens incompletos não bloqueiam e não entram', function () {
    $m = $this->actingAs(User::factory()->create())
        ->postJson(route('app.atualizacao-judicial.previa'), ['respostas_assistente' => respostasHttp([
            'tem_custas' => false, 'custas' => [['tipo' => 'iniciais', 'valor_cents' => null, 'data' => null]],
        ])])->assertOk()->json('memoria');

    expect($m['total_custas_cents'])->toBe(0);
});

it('cálculo salvo com custas reabre com o mesmo total (custas na base do 523 vêm das respostas)', function () {
    $user = User::factory()->create();
    $respostas = respostasHttp(['tem_custas' => true, 'custas' => [['tipo' => 'pericia', 'valor_cents' => 50000, 'data' => '2024-03-01']]]);
    $previa = $this->actingAs($user)->postJson(route('app.atualizacao-judicial.previa'), ['respostas_assistente' => $respostas])->json('memoria');
    $this->postJson(route('app.atualizacao-judicial.store'), ['titulo' => 'C', 'respostas_assistente' => $respostas])->assertOk();

    $calc = CalculoAtualizacao::where('user_id', $user->id)->firstOrFail();
    $salvo = app(\App\Services\Correcao\MemoriaAtualizacao::class)->deEntrada(
        app(\App\Services\Correcao\MemoriaAtualizacao::class)->entradaDoModelo($calc)
    );

    expect($calc->lancamentos()->where('tipo', 'custas')->count())->toBe(1)
        ->and($salvo['total_devido_cents'])->toBe($previa['total_devido_cents']);
});

it('modo avançado não aceita custas_na_base_523 vindo da tela', function () {
    $m = $this->actingAs(User::factory()->create())->postJson(route('app.atualizacao-judicial.previa'), [
        'regime' => 'selic_pura', 'data_correcao' => '2024-12-01', 'multa_pct' => 10, 'custas_na_base_523' => true,
        'lancamentos' => [
            ['tipo' => 'debito', 'valor_cents' => 100000, 'data' => null],
            ['tipo' => 'custas', 'valor_cents' => 50000, 'data' => null],
        ],
    ])->assertOk()->json('memoria');

    expect($m['multa_cents'])->toBe(10000);
});

it('verbas do título: lista livre com sugestões; sem cartões fixos de caso, juros ou custas', function () {
    $html = $this->actingAs(User::factory()->create())
        ->get('/app/atualizacao-judicial/novo?fluxo=sentenca')->assertOk()->getContent();
    $honorarios = substr($html, strpos($html, 'data-etapa="honorarios"'));
    $honorarios = substr($honorarios, 0, strpos($honorarios, '</section>'));

    expect($html)->toContain('Quais valores você quer cobrar?')
        ->and($html)->toContain('<datalist id="sugestoes-verbas">')
        ->and($html)->toContain('Indenização por danos morais')
        ->and($html)->not->toContain('name="caso"')
        ->and($html)->not->toContain('name="juros_desde"')
        ->and($html)->not->toContain('data-r="tem_custas"')
        ->and($honorarios)->toContain('data-r="custas_base_523"');
});

it('cálculo salvo do assistente recalcula das respostas: juros das custas sobrevivem à reabertura', function () {
    $user = User::factory()->create();
    $respostas = respostasHttp(['tem_custas' => true, 'custas_juros' => 'pagamento',
        'custas' => [['tipo' => 'iniciais', 'valor_cents' => 50000, 'data' => '2024-03-01']]]);
    $previa = $this->actingAs($user)->postJson(route('app.atualizacao-judicial.previa'), ['respostas_assistente' => $respostas])->json('memoria');
    $this->postJson(route('app.atualizacao-judicial.store'), ['titulo' => 'C', 'respostas_assistente' => $respostas])->assertOk();

    $memoria = app(\App\Services\Correcao\MemoriaAtualizacao::class);
    $salvo = $memoria->deEntrada($memoria->entradaDoModelo(CalculoAtualizacao::where('user_id', $user->id)->firstOrFail()));

    expect($previa['juros_custas_cents'])->toBeGreaterThan(0)
        ->and($salvo['juros_custas_cents'])->toBe($previa['juros_custas_cents'])
        ->and($salvo['total_devido_cents'])->toBe($previa['total_devido_cents']);
});

it('formato antigo (caso/valor) e verbas livres equivalentes dão o mesmo total', function () {
    $antigo = respostasHttp();
    $novo = respostasHttp();
    foreach (['valor_cents', 'caso', 'data_base', 'juros_desde', 'data_juros'] as $k) {
        unset($novo['respostas'][$k]);
    }
    $novo['respostas']['verbas'] = [['descricao' => 'Condenação', 'natureza' => 'principal', 'situacao' => 'devido',
        'valor_cents' => 100000, 'data_correcao' => '2024-03-01', 'data_juros' => '2024-03-01']];

    $user = User::factory()->create();
    $a = $this->actingAs($user)->postJson(route('app.atualizacao-judicial.previa'), ['respostas_assistente' => $antigo])->assertOk()->json('memoria');
    $b = $this->postJson(route('app.atualizacao-judicial.previa'), ['respostas_assistente' => $novo])->assertOk()->json('memoria');

    expect($b['total_devido_cents'])->toBe($a['total_devido_cents']);
});

it('pagamento parcial do executado abate o débito; verba futura em relação ao cálculo é recusada', function () {
    $r = respostasHttp(['intimado_523' => false, 'sucumbencia' => 'nao']);
    foreach (['valor_cents', 'caso', 'data_base', 'juros_desde', 'data_juros'] as $k) {
        unset($r['respostas'][$k]);
    }
    $r['respostas']['verbas'] = [
        ['descricao' => 'Condenação', 'natureza' => 'principal', 'situacao' => 'devido', 'valor_cents' => 100000, 'data_correcao' => '2024-03-01'],
        ['descricao' => 'Pagamento parcial', 'natureza' => 'principal', 'situacao' => 'pago', 'valor_cents' => 40000, 'data_correcao' => '2024-03-01'],
    ];
    $m = $this->actingAs(User::factory()->create())->postJson(route('app.atualizacao-judicial.previa'), ['respostas_assistente' => $r])->assertOk()->json('memoria');
    expect($m['principal_atualizado_cents'])->toBe(60000);

    $r['respostas']['verbas'][0]['data_correcao'] = '2025-06-01';
    $this->postJson(route('app.atualizacao-judicial.previa'), ['respostas_assistente' => $r])->assertStatus(422);
});

function respostasParcelamento(array $extra = []): array
{
    return ['versao' => 1, 'fluxo' => 'atualizacao', 'etapa' => 'resultado', 'respostas' => array_merge([
        'valor_cents' => 100000, 'data_base' => '2026-10-15', 'data_calculo' => '2026-10-08',
        'pagamento' => 'parcelado', 'quantidade_parcelas' => 5, 'primeiro_vencimento' => '2026-10-15',
        'indice' => 'nenhum', 'juros' => 'mensal', 'juros_taxa_mensal' => 1, 'data_juros' => '2026-10-15',
    ], $extra)];
}

it('divide em cinco parcelas no dia 15 e calcula 1% simples até cada vencimento', function () {
    $this->actingAs(User::factory()->create());
    $payload = ['respostas_assistente' => respostasParcelamento(), 'titulo' => 'Parcelas do escritório'];
    $m = $this->postJson(route('app.atualizacao-judicial.previa'), $payload)->assertOk()->json('memoria');
    expect(array_column($m['linhas'], 'vencimento'))->toBe(['2026-10-15', '2026-11-15', '2026-12-15', '2027-01-15', '2027-02-15'])
        ->and(array_column($m['linhas'], 'valor_original_cents'))->toBe([20000, 20000, 20000, 20000, 20000])
        ->and(array_column($m['linhas'], 'juros_cents'))->toBe([0, 207, 407, 613, 820])
        ->and($m['total_devido_cents'])->toBe(102047);
    $this->post(route('app.atualizacao-judicial.store'), $payload)->assertRedirect();
    $calculo = CalculoAtualizacao::where('titulo', 'Parcelas do escritório')->firstOrFail();
    expect(app(\App\Services\Correcao\MemoriaAtualizacao::class)->deModelo($calculo)['total_devido_cents'])->toBe(102047);
    $this->get(route('app.atualizacao-judicial.show', $calculo->id).'?avancado=1')->assertSee('calc-assistente');
    $this->post(route('app.atualizacao-judicial.exportar.pdf'), $payload + ['modelo_pdf' => 'simples'])->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->post(route('app.atualizacao-judicial.exportar.excel'), $payload)->assertOk();
});

it('mantém dia 31 quando possível e distribui centavos sem perder o valor original', function () {
    $p = \App\Services\Correcao\AssistenteSentenca::payload(respostasParcelamento([
        'valor_cents' => 10001, 'quantidade_parcelas' => 3, 'data_base' => '2027-01-01', 'primeiro_vencimento' => '2027-01-31',
    ]));
    expect(array_column($p['lancamentos'], 'data_fim'))->toBe(['2027-01-31', '2027-02-28', '2027-03-31'])
        ->and(array_column($p['lancamentos'], 'valor_cents'))->toBe([3334, 3334, 3333]);
});

it('recusa quantidade inválida e vencimento anterior à data do valor', function () {
    $this->actingAs(User::factory()->create());
    foreach ([['quantidade_parcelas' => 0], ['quantidade_parcelas' => 101], ['quantidade_parcelas' => 2.5], ['primeiro_vencimento' => '2026-09-15'], ['valor_cents' => 4]] as $extra) {
        $this->postJson(route('app.atualizacao-judicial.previa'), ['respostas_assistente' => respostasParcelamento($extra)])->assertUnprocessable();
    }
});

it('calcula parcelas com datas livres, preserva ao salvar e atualiza a mesma conta', function () {
    $this->actingAs(User::factory()->create());
    $respostas = respostasParcelamento([
        'quantidade_parcelas' => 3, 'valor_cents' => 90000,
        'personalizar_vencimentos' => true,
        'vencimentos' => ['2026-10-15', '2026-11-22', '2027-01-05'],
        'primeiro_vencimento' => null,
    ]);
    $payload = ['titulo' => 'Vencimentos livres', 'respostas_assistente' => $respostas];
    $m = $this->postJson(route('app.atualizacao-judicial.previa'), $payload)->assertOk()->json('memoria');
    // 0, 38 e 82 dias sobre R$ 300: juros simples 1% / 30 por dia.
    expect(array_column($m['linhas'], 'vencimento'))->toBe($respostas['respostas']['vencimentos'])
        ->and(array_column($m['linhas'], 'juros_cents'))->toBe([0, 380, 820])
        ->and($m['total_devido_cents'])->toBe(91200);
    $this->post(route('app.atualizacao-judicial.store'), $payload)->assertRedirect();
    $calculo = CalculoAtualizacao::where('titulo', 'Vencimentos livres')->firstOrFail();
    $servico = app(\App\Services\Correcao\MemoriaAtualizacao::class);
    expect($servico->deModelo($calculo)['linhas'])->toBe($m['linhas']);
    $this->get(route('app.atualizacao-judicial.show', $calculo->id))->assertOk()->assertSee('2026-11-22');
    $payload['respostas_assistente']['respostas']['vencimentos'][1] = '2026-11-25';
    $this->put(route('app.atualizacao-judicial.update', $calculo->id), $payload)->assertRedirect();
    expect($servico->deModelo($calculo->fresh())['linhas'][1]['juros_cents'])->toBe(410);
    foreach (['simples', 'completo'] as $modelo) {
        $this->post(route('app.atualizacao-judicial.exportar.pdf'), $payload + ['modelo_pdf' => $modelo])->assertOk()->assertHeader('content-type', 'application/pdf');
    }
    $this->post(route('app.atualizacao-judicial.exportar.excel'), $payload)->assertOk();
});

it('recusa datas livres incompletas, inválidas, anteriores à base, repetidas e fora de ordem', function () {
    $this->actingAs(User::factory()->create());
    foreach ([
        [], ['2026-10-15', '2026-11-22'],
        ['2026-10-15', '', '2027-01-05'],
        ['2026-10-15', '2026-02-30', '2027-01-05'],
        ['2026-09-15', '2026-11-22', '2027-01-05'],
        ['2026-10-15', '2026-10-15', '2027-01-05'],
        ['2026-10-15', '2027-01-05', '2026-11-22'],
        ['2026-10-15', ['data' => '2026-11-22'], '2027-01-05'],
    ] as $vencimentos) {
        $this->postJson(route('app.atualizacao-judicial.previa'), ['respostas_assistente' => respostasParcelamento([
            'quantidade_parcelas' => 3, 'personalizar_vencimentos' => true, 'vencimentos' => $vencimentos,
        ])])->assertUnprocessable();
    }
});

it('ignora datas livres guardadas quando o usuário retorna ao calendário mensal', function () {
    $this->actingAs(User::factory()->create());
    $m = $this->postJson(route('app.atualizacao-judicial.previa'), ['respostas_assistente' => respostasParcelamento([
        'personalizar_vencimentos' => false, 'vencimentos' => ['inválida'],
    ])])->assertOk()->json('memoria');
    expect(array_column($m['linhas'], 'vencimento'))->toBe(['2026-10-15', '2026-11-15', '2026-12-15', '2027-01-15', '2027-02-15'])
        ->and($m['total_devido_cents'])->toBe(102047);
});
