<?php

use App\Actions\Monitoramento\ExecutarRenovacao;
use App\Jobs\ProcessarConsultaJob;
use App\Models\Alerta;
use App\Models\Certidao;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\CertidaoRegistro;
use App\Services\Consultas\ComprovanteArquivador;
use App\Support\Monitoramento\RenovacaoCertidao;
use App\Support\TelaOrigemConsulta;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/*
 * Certidão que a origem NÃO EMITIU (INDETERMINADO — a CND Federal do 611, "informações
 * insuficientes para emitir pela internet"). Duas peças, para qualquer fonte:
 *   1. o comprovante é NOSSO, não o arquivo "sintetizado" do provedor;
 *   2. "acompanhar até emitir": tenta de novo a cada 30 dias, pausa depois de 3, e quando a
 *      certidão sai vira a renovação de sempre.
 */

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    config()->set('certidoes.renovacao.habilitada', true);
    $this->travelTo(CarbonImmutable::parse('2026-10-14 13:00:00', 'UTC')); // quarta, 10h SP
});

function rseAlvo(User $user): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '11222333000181', 'uf' => 'SP', 'razao_social' => 'ACME LTDA',
    ]);
}

function rseResultado(User $user, Participante $p, array $dados): ConsultaResultado
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 1, 'origem' => 'consultas',
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id,
        'status' => 'sucesso', 'resultado_dados' => $dados,
    ]);
}

function rseIndeterminado(): array
{
    return ['cnd_federal' => [
        'status' => 'INDETERMINADO',
        'mensagem' => 'As informações disponíveis na Receita Federal e na Procuradoria-Geral da Fazenda Nacional sobre o contribuinte são insuficientes para emitir a certidão pela Internet.',
    ]];
}

function rseEstadoDoCard(User $user, Participante $p, ConsultaResultado $r, string $chave = 'cnd_federal'): ?array
{
    $estados = app(RenovacaoCertidao::class)->estadosDoLote($user->id, [[
        'participante_id' => $p->id, 'colaboracao_resultado_id' => $r->id,
    ]]);

    return $estados['participante:'.$p->id][$chave] ?? null;
}

// ── Comprovante próprio ─────────────────────────────────────────────────────────────────────

it('INDETERMINADO gera o NOSSO comprovante e não baixa o arquivo sintetizado do provedor', function () {
    Storage::fake('local');
    config()->set('consultas.comprovantes.arquivar', true);
    config()->set('consultas.infosimples_teste_cnpjs', []);
    config()->set('consultas.retry.auto.max_tentativas', 0);
    Http::fake([
        'api.infosimples.com/*' => Http::response([
            'code' => 611,
            'code_message' => 'Não foi possível emitir.',
            'errors' => ['As informações disponíveis na Receita Federal e na Procuradoria-Geral da Fazenda Nacional sobre o contribuinte 19.131.243/0001-97 são insuficientes para emitir a certidão pela Internet.'],
            'data' => [],
            'site_receipts' => ['https://storage.provedor.test/recibo.html'],
        ]),
        'storage.provedor.test/*' => Http::response('<html><body>Este é um arquivo de visualização de consulta sintetizado. API: Receita Federal / PGFN</body></html>'),
    ]);
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-sem-emissao',
        consultasIncluidas: ['cnd_federal'],
        alvo: ['cnpj' => '19131243000197', 'documento' => '19131243000197', 'uf' => 'SP'],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->sole()->resultado_dados['cnd_federal'];
    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['comprovante_sintetico'] ?? false)->toBeTrue()
        ->and($bloco['comprovante_arquivo'] ?? null)->not->toBeNull();
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'storage.provedor.test'));

    $texto = (string) shell_exec('pdftotext -layout '.escapeshellarg(Storage::disk('local')->path($bloco['comprovante_arquivo'])).' -');
    expect($texto)->toContain('Sem emissão')
        ->toContain('insuficientes para emitir')
        ->toContain('cav.receita.fazenda.gov.br')
        ->toContain('14/10/2026 10:00')
        ->not->toContain('Não informada no registro')
        ->not->toContain('sintetizado');
});

it('a evidência sem emissão diz o que fazer, e não "nada consta"', function () {
    Storage::fake('local');
    config()->set('consultas.comprovantes.arquivar', true);

    $arquivo = app(ComprovanteArquivador::class)->arquivarEvidenciaNadaConsta(1, 'cnd_estadual', 'CND Estadual', [
        'documento' => '11222333000181',
        'alvo_nome' => 'ACME LTDA',
        'mensagem' => 'Não foi possível emitir sua certidão.',
        'sem_emissao' => true,
        'nota' => 'O que isso significa: a própria SEFAZ recusou a emissão online.',
    ]);

    $texto = (string) shell_exec('pdftotext -layout '.escapeshellarg(Storage::disk('local')->path($arquivo['path'])).' -');
    expect($texto)->toContain('Sem emissão')->toContain('a própria SEFAZ recusou')->not->toContain('Nada consta');
});

// ── Botão no card ───────────────────────────────────────────────────────────────────────────

it('card INDETERMINADO sem certidão anterior oferece acompanhar até emitir', function () {
    $user = User::factory()->create();
    $p = rseAlvo($user);
    $r = rseResultado($user, $p, rseIndeterminado());

    $estado = rseEstadoDoCard($user, $p, $r);

    expect($estado)->not->toBeNull()
        ->and($estado['elegivel'])->toBeTrue()
        ->and($estado['emissao'])->toBeTrue()
        ->and($estado['certidao_id'])->toBeNull()
        ->and($estado['ref'])->toBe($r->id.':cnd_federal')
        // 14/10 + 30 = sexta 13/11.
        ->and($estado['prevista'])->toBe('13/11/2026');
});

it('o destaque é um botão sólido com a frase do que acontece', function () {
    $user = User::factory()->create();
    $p = rseAlvo($user);
    $html = view('autenticado.consulta.partials._renovacao-controle', ['estado' => rseEstadoDoCard($user, $p, rseResultado($user, $p, rseIndeterminado()))])->render();

    expect($html)->toContain('Acompanhar até emitir')
        ->toContain('data-renovacao-destaque')
        ->toContain('Primeira tentativa em 13/11/2026')
        ->toContain('var(--ui-action-solido');
});

it('com certidão em mãos o card segue a certidão, não o INDETERMINADO', function () {
    $user = User::factory()->create();
    $p = rseAlvo($user);
    $c = Certidao::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => 'cnd_federal', 'status' => 'Negativa',
        'emitida_em' => '2026-09-01', 'valida_ate' => '2027-02-28',
    ]);

    $estado = rseEstadoDoCard($user, $p, rseResultado($user, $p, rseIndeterminado()));

    expect($estado['certidao_id'])->toBe($c->id)
        ->and($estado['emissao'] ?? false)->toBeFalse();
});

it('resultado que não é INDETERMINADO não ganha o botão', function () {
    $user = User::factory()->create();
    $p = rseAlvo($user);

    $estado = rseEstadoDoCard($user, $p, rseResultado($user, $p, ['cnd_federal' => ['status' => 'INDISPONIVEL']]));

    expect($estado)->toBeNull();
});

it('certidão judicial de duas etapas fica de fora: o INDETERMINADO lá é pedido estornado', function () {
    $user = User::factory()->create();
    $p = rseAlvo($user);

    $estado = rseEstadoDoCard($user, $p, rseResultado($user, $p, ['certidao_tjsp' => ['status' => 'INDETERMINADO']]), 'certidao_tjsp');

    expect($estado === null || $estado['elegivel'] === false)->toBeTrue();
});

// ── Ligar ───────────────────────────────────────────────────────────────────────────────────

it('ligar pelo resultado cria a assinatura em 30 dias, e o servidor confere o status', function () {
    $user = User::factory()->create();
    $p = rseAlvo($user);
    $r = rseResultado($user, $p, rseIndeterminado());

    actingAs($user)->getJson('/app/consultas/renovacao/previa?resultado_id='.$r->id.'&chave=cnd_federal')
        ->assertOk()->assertJsonPath('previa.emissao', true)->assertJsonPath('previa.data_prevista', '13/11/2026');
    $resp = actingAs($user)->postJson('/app/consultas/renovacao', ['resultado_id' => $r->id, 'chave' => 'cnd_federal'])->assertOk();

    $a = MonitoramentoAssinatura::where('user_id', $user->id)->sole();
    expect($a->modo)->toBe(MonitoramentoAssinatura::MODO_VENCIMENTO)
        ->and($a->fontesSelecionadas())->toBe(['cnd_federal'])
        ->and($a->participante_id)->toBe($p->id)
        ->and($a->proxima_execucao_em->toIso8601String())->toBe('2026-11-13T13:00:00+00:00')
        ->and($resp->json('html'))->toContain('Acompanhamento ligado');

    // Resultado regular: nada a acompanhar — 422, não confia no botão.
    $regular = rseResultado($user, $p, ['crf_fgts' => ['status' => 'Regular']]);
    actingAs($user)->postJson('/app/consultas/renovacao', ['resultado_id' => $regular->id, 'chave' => 'crf_fgts'])->assertStatus(422);
});

it('resultado de outra conta não liga', function () {
    $dono = User::factory()->create();
    $r = rseResultado($dono, rseAlvo($dono), rseIndeterminado());

    actingAs(User::factory()->create())->postJson('/app/consultas/renovacao', ['resultado_id' => $r->id, 'chave' => 'cnd_federal'])
        ->assertNotFound();
});

it('desligar devolve o botão de novo', function () {
    $user = User::factory()->create();
    $p = rseAlvo($user);
    $r = rseResultado($user, $p, rseIndeterminado());
    actingAs($user)->postJson('/app/consultas/renovacao', ['resultado_id' => $r->id, 'chave' => 'cnd_federal'])->assertOk();
    $a = MonitoramentoAssinatura::sole();

    $resp = actingAs($user)->deleteJson('/app/consultas/renovacao/'.$a->id.'?resultado_id='.$r->id.'&chave=cnd_federal')->assertOk();

    expect($a->fresh()->status)->toBe('cancelado')
        ->and($resp->json('html'))->toContain('Acompanhar até emitir');
});

// ── Executar ────────────────────────────────────────────────────────────────────────────────

it('executor tenta emitir e agenda a próxima tentativa em 30 dias, não amanhã', function () {
    Bus::fake();
    Notification::fake();
    $user = User::factory()->create(['credits' => 100]);
    $p = rseAlvo($user);
    $a = app(RenovacaoCertidao::class)->ligarEmissao(rseResultado($user, $p, rseIndeterminado()), 'cnd_federal');
    $this->travelTo(CarbonImmutable::parse('2026-11-13 13:05:00', 'UTC')); // sexta 10:05 SP

    expect(app(ExecutarRenovacao::class)->execute($a->fresh()))->toBe(ExecutarRenovacao::DISPARADA)
        ->and(MonitoramentoConsulta::where('assinatura_id', $a->id)->count())->toBe(1)
        // 13/11 + 30 = domingo 13/12 → segunda 14/12.
        ->and($a->fresh()->proxima_execucao_em->toIso8601String())->toBe('2026-12-14T13:00:00+00:00');
});

it('três tentativas sem emitir: pausa e avisa no resumo', function () {
    Bus::fake();
    Notification::fake();
    $user = User::factory()->create(['credits' => 100]);
    $p = rseAlvo($user);
    $a = app(RenovacaoCertidao::class)->ligarEmissao(rseResultado($user, $p, rseIndeterminado()), 'cnd_federal');
    foreach (range(1, 3) as $i) {
        MonitoramentoConsulta::create([
            'assinatura_id' => $a->id, 'user_id' => $user->id, 'participante_id' => $p->id,
            'tipo' => 'assinatura', 'status' => 'erro', 'creditos_cobrados' => 0, 'executado_em' => now(),
        ]);
    }
    $this->travelTo(CarbonImmutable::parse('2027-02-15 13:05:00', 'UTC'));

    expect(app(ExecutarRenovacao::class)->execute($a->fresh()))->toBe(ExecutarRenovacao::PAUSADA_FALHAS)
        ->and($a->fresh()->status)->toBe('pausado')
        ->and(Alerta::where('tipo', 'certidao_renovacao_pausada')->sole()->descricao)->toContain('não emitiu');
});

it('quando a certidão sai, vira a renovação pelo vencimento e o resumo diz "emitida"', function () {
    Notification::fake();
    $user = User::factory()->create();
    $p = rseAlvo($user);
    $a = app(RenovacaoCertidao::class)->ligarEmissao(rseResultado($user, $p, rseIndeterminado()), 'cnd_federal');
    $this->travelTo(CarbonImmutable::parse('2026-11-13 13:05:00', 'UTC'));
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1,
        'creditos_cobrados' => 1, 'origem' => TelaOrigemConsulta::RENOVACAO_CERTIDAO,
    ]);

    app(CertidaoRegistro::class)->registrar(
        'cnd_federal', ['status' => 'Negativa', 'emissao_data' => '13/11/2026', 'data_validade' => '12/05/2027'],
        $user->id, 'participante', $p->id, $p->documento, $lote->id,
    );

    // 12/05/2027 é quarta: 11/05, 10/05, 07/05.
    expect($a->fresh()->proxima_execucao_em->toIso8601String())->toBe('2027-05-07T13:00:00+00:00')
        ->and(Alerta::where('tipo', 'certidao_renovada')->sole()->titulo)->toContain('emitida');
});
