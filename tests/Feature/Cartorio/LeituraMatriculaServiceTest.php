<?php

use App\Jobs\LerMatriculaJob;
use App\Models\AccountMember;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Cartorio\LeituraMatriculaService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Cobrança e fluxo da leitura da matrícula (docs/produtos/leitura-matricula.md §6 e §9).
 * O leitor é falso: nenhum teste chama Gemini nem cartório.
 */

if (! function_exists('lmsResultado')) {
    /** Resultado de `registradores_matricula` com o PDF arquivado no disco do dono. */
    function lmsResultado(User $dono, string $conteudo = 'PDF-A', string $fonte = 'registradores_matricula'): ConsultaResultado
    {
        $path = "comprovantes/{$dono->id}/2026/10/Registradores Matricula 12345__".md5($conteudo.uniqid()).'.pdf';
        Storage::disk('local')->put($path, $conteudo);
        $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-lms-'.uniqid()]);

        return ConsultaResultado::create([
            'consulta_lote_id' => $lote->id,
            'status' => ConsultaResultado::STATUS_SUCESSO,
            'resultado_dados' => [$fonte => ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path, 'comprovante' => 'https://origem.exemplo/x.pdf']],
            'consultado_em' => now(),
        ]);
    }

    /** Leitor falso: devolve o status pedido, sem rede. */
    function lmsLeitor(string $status = 'concluida'): void
    {
        $leitor = Mockery::mock(LeituraMatricula::class)->makePartial();
        $leitor->shouldReceive('ler')->andReturn([
            'status' => $status,
            'leitura' => $status === 'concluida' ? ['imovel' => ['matricula' => '12.345'], 'proprietarios_atuais' => [], 'cadeia' => [], 'onus_vigentes' => [], 'onus_cancelados' => []] : null,
            'recusados' => 0,
            'motivo' => $status === 'concluida' ? null : 'Documento ilegível.',
            'medicao' => ['modelo' => 'teste', 'tokens_entrada' => 10, 'tokens_saida' => 5, 'custo_reais' => 0.01, 'segundos' => 1.0],
        ]);
        app()->instance(LeituraMatricula::class, $leitor);
    }

    function lmsAdmin(float $saldo = 50): User
    {
        return User::factory()->create(['is_admin' => true, 'credits' => $saldo]);
    }
}

beforeEach(function () {
    Storage::fake('local');
    config()->set('cartorio.leitura_matricula.liberado_para', 'admin');
});

it('cobra R$ 14,90 uma vez e despacha o job', function () {
    Bus::fake([LerMatriculaJob::class]);
    $dono = lmsAdmin();
    $resultado = lmsResultado($dono);

    $leitura = app(LeituraMatriculaService::class)->pedir($dono, $resultado->id);

    expect((float) $leitura->valor_cobrado)->toBe(14.90)
        ->and((float) $dono->fresh()->credits)->toBe(35.10)
        ->and($leitura->status)->toBe('pendente')
        ->and($leitura->saldo_transacao_id)->not->toBeNull();
    Bus::assertDispatched(LerMatriculaJob::class, fn ($job) => $job->leituraId === $leitura->id);
});

it('segundo pedido do mesmo documento na mesma conta devolve a mesma linha a R$ 0', function () {
    Bus::fake([LerMatriculaJob::class]);
    $dono = lmsAdmin();
    $resultado = lmsResultado($dono);
    // Outro resultado com o MESMO arquivo (mesmo sha256): a matrícula comprada de novo.
    $outro = lmsResultado($dono, 'PDF-A');

    $primeira = app(LeituraMatriculaService::class)->pedir($dono, $resultado->id);
    $segunda = app(LeituraMatriculaService::class)->pedir($dono, $outro->id);

    expect($segunda->id)->toBe($primeira->id)
        ->and((float) $dono->fresh()->credits)->toBe(35.10)
        ->and(MatriculaLeitura::count())->toBe(1);
});

it('outra conta com o mesmo arquivo paga a própria leitura', function () {
    Bus::fake([LerMatriculaJob::class]);
    $a = lmsAdmin();
    $b = lmsAdmin();

    app(LeituraMatriculaService::class)->pedir($a, lmsResultado($a, 'MESMO')->id);
    app(LeituraMatriculaService::class)->pedir($b, lmsResultado($b, 'MESMO')->id);

    expect(MatriculaLeitura::count())->toBe(2)
        ->and((float) $a->fresh()->credits)->toBe(35.10)
        ->and((float) $b->fresh()->credits)->toBe(35.10);
});

it('leitura ilegível estorna integralmente, uma vez só', function () {
    lmsLeitor('ilegivel');
    $dono = lmsAdmin();

    $leitura = app(LeituraMatriculaService::class)->pedir($dono, lmsResultado($dono)->id);
    // Job síncrono no teste: o débito e o estorno já aconteceram.
    $leitura->refresh();
    app(LeituraMatriculaService::class)->estornar($leitura);

    expect($leitura->status)->toBe('ilegivel')
        ->and($leitura->estornado_em)->not->toBeNull()
        ->and((float) $dono->fresh()->credits)->toBe(50.0);
});

it('leitura concluída grava medição e alertas e não estorna', function () {
    lmsLeitor('concluida');
    $dono = lmsAdmin();

    $leitura = app(LeituraMatriculaService::class)->pedir($dono, lmsResultado($dono)->id)->refresh();

    expect($leitura->status)->toBe('concluida')
        ->and((float) $leitura->custo_reais)->toBe(0.01)
        ->and($leitura->alertas)->toBe([])
        ->and($leitura->estornado_em)->toBeNull()
        ->and((float) $dono->fresh()->credits)->toBe(35.10);
});

it('sem saldo → 402, sem linha e sem débito', function () {
    $dono = lmsAdmin(5);

    expect(fn () => app(LeituraMatriculaService::class)->pedir($dono, lmsResultado($dono)->id))
        ->toThrow(fn (HttpException $e) => expect($e->getStatusCode())->toBe(402));
    expect(MatriculaLeitura::count())->toBe(0)->and((float) $dono->fresh()->credits)->toBe(5.0);
});

it('resultado de outra conta → 403', function () {
    $dono = lmsAdmin();
    $alheio = lmsResultado(lmsAdmin());

    expect(fn () => app(LeituraMatriculaService::class)->pedir($dono, $alheio->id))
        ->toThrow(fn (HttpException $e) => expect($e->getStatusCode())->toBe(403));
});

it('membro da conta usa a leitura do dono sem nova cobrança', function () {
    Bus::fake([LerMatriculaJob::class]);
    $dono = lmsAdmin();
    $conta = app(AccountService::class)->ensureForOwner($dono)->account;
    $membro = User::factory()->create(['is_admin' => true]);
    AccountMember::create(['account_id' => $conta->id, 'user_id' => $membro->id, 'papel' => AccountMember::PAPEL_OPERADOR,
        'permissoes' => array_fill_keys(AccountMember::MODULOS, true), 'entrou_em' => now()]);
    $resultado = lmsResultado($dono);

    $doDono = app(LeituraMatriculaService::class)->pedir($dono, $resultado->id);
    $doMembro = app(LeituraMatriculaService::class)->pedir($membro->fresh(), $resultado->id);

    expect($doMembro->id)->toBe($doDono->id)->and((float) $dono->fresh()->credits)->toBe(35.10);
});

it('origem=relatorio não debita e lê na hora', function () {
    lmsLeitor('concluida');
    $dono = User::factory()->create(['is_admin' => false, 'credits' => 0]);

    $leitura = app(LeituraMatriculaService::class)->pedir($dono, lmsResultado($dono)->id, 'relatorio');

    expect((float) $leitura->valor_cobrado)->toBe(0.0)
        ->and($leitura->status)->toBe('concluida')
        ->and($leitura->saldo_transacao_id)->toBeNull();
});

it('não-admin → 403 enquanto o gate existir (serviço e rota)', function () {
    $user = User::factory()->create(['is_admin' => false, 'credits' => 50]);
    $resultado = lmsResultado($user);

    expect(fn () => app(LeituraMatriculaService::class)->pedir($user, $resultado->id))
        ->toThrow(fn (HttpException $e) => expect($e->getStatusCode())->toBe(403));

    $this->actingAs($user)->postJson('/app/matricula/leituras', ['consulta_resultado_id' => $resultado->id])->assertForbidden();
    expect((float) $user->fresh()->credits)->toBe(50.0);
});

it('rota: admin pede, recebe o card e baixa o PDF da leitura concluída', function () {
    lmsLeitor('concluida');
    $dono = lmsAdmin();
    $resultado = lmsResultado($dono);
    $resultado->update(['alvo_documento' => '529.982.247-25']);

    $this->actingAs($dono);
    $caso = $this->postJson('/app/investigacao/estudio/novo', ['documento' => '52998224725', 'finalidade' => 'Avaliação patrimonial'])->assertOk()->json('id');
    $resp = $this->postJson('/app/matricula/leituras', ['consulta_resultado_id' => $resultado->id, 'caso_id' => $caso])
        ->assertOk()->assertJsonPath('success', true);
    $id = $resp->json('leitura.id');
    $this->assertDatabaseHas('pessoa_origens', ['investigacao_id' => $caso, 'tipo' => 'resultado', 'referencia' => (string) $resultado->id]);

    // Matrícula de quem não está no caso não vira origem de ninguém (nem da raiz).
    $alheio = lmsResultado($dono, 'PDF-B');
    $alheio->update(['alvo_documento' => '11144477735']);
    $this->postJson('/app/matricula/leituras', ['consulta_resultado_id' => $alheio->id, 'caso_id' => $caso])->assertOk();
    $this->assertDatabaseMissing('pessoa_origens', ['investigacao_id' => $caso, 'referencia' => (string) $alheio->id]);
    expect(MatriculaLeitura::findOrFail($id)->leitura['lida_em'])->toMatch('/^\d{4}-\d\d-\d\dT/u');

    $this->actingAs($dono)->getJson("/app/matricula/leituras/{$id}")
        ->assertOk()->assertJsonPath('leitura.status', 'concluida');
    $pdf = $this->actingAs($dono)->get("/app/matricula/leituras/{$id}/pdf")->assertOk();
    expect(strlen($pdf->getContent()))->toBeGreaterThan(1000);

    // Leitura de outra conta não abre.
    $this->actingAs(lmsAdmin())->getJson("/app/matricula/leituras/{$id}")->assertNotFound();
});

it('rota: sem saldo devolve 402 com o link de recarga', function () {
    $dono = lmsAdmin(1);

    $this->actingAs($dono)->postJson('/app/matricula/leituras', ['consulta_resultado_id' => lmsResultado($dono)->id])
        ->assertStatus(402)->assertJsonPath('recarga_url', route('app.saldo'));
});

it('card aparece no bloco da matrícula só quando há comprovante_arquivo', function () {
    $dono = lmsAdmin();
    $com = lmsResultado($dono);
    $this->actingAs($dono);

    $presenter = app(App\Services\Consultas\ResultadoDetalhePresenter::class);
    $bloco = collect($presenter->blocos($com))->firstWhere('chave', 'registradores_matricula');
    expect($bloco['leitura_matricula']['resultado_id'] ?? null)->toBe($com->id);

    $sem = lmsResultado($dono);
    $dados = $sem->resultado_dados;
    unset($dados['registradores_matricula']['comprovante_arquivo']);
    $sem->update(['resultado_dados' => $dados]);
    $bloco = collect($presenter->blocos($sem->fresh()))->firstWhere('chave', 'registradores_matricula');
    expect($bloco['leitura_matricula'] ?? null)->toBeNull();

    $html = view('autenticado.consulta.partials._leitura-matricula', ['leitura' => null, 'resultadoId' => $com->id])->render();
    expect($html)->toContain('Ler a matrícula com IA')->toContain('14,90');
});

it('espera mostra a etapa real e a estimativa medida por página', function () {
    Bus::fake([LerMatriculaJob::class]);
    $dono = lmsAdmin();
    $leitura = app(LeituraMatriculaService::class)->pedir($dono, lmsResultado($dono)->id);

    $fila = App\Http\Controllers\Dashboard\MatriculaLeituraController::espera($leitura);
    $leitura->update(['status' => 'processando']);
    $lendo = App\Http\Controllers\Dashboard\MatriculaLeituraController::espera($leitura->fresh());

    expect($fila['etapa'])->toBe(1)->and($fila['frase'])->toContain('fila')
        ->and($lendo['etapa'])->toBe(2)->and($lendo['frase'])->toContain('com IA')
        ->and($lendo['estimado_s'])->toBe(App\Services\Cartorio\LeituraMatricula::segundosEstimados(null))
        ->and(App\Http\Controllers\Dashboard\MatriculaLeituraController::espera($leitura->fresh()->forceFill(['status' => 'concluida'])))->toBe([]);

    $html = view('autenticado.consulta.partials._leitura-matricula', ['leitura' => $leitura->fresh()])->render();
    expect($html)->toContain('data-progresso-card')->toContain('com IA');
});

it('falha de integração mostra frase de gente, tentar de novo e WhatsApp, sem o motivo técnico', function () {
    Bus::fake([LerMatriculaJob::class]);
    $dono = lmsAdmin();
    $leitura = app(LeituraMatriculaService::class)->pedir($dono, lmsResultado($dono)->id);
    $leitura->update(['status' => MatriculaLeitura::STATUS_FALHOU, 'motivo' => 'OpenAI: insufficient_quota']);

    $html = view('autenticado.consulta.partials._leitura-matricula', ['leitura' => $leitura->fresh()])->render();

    expect($html)->toContain('instabilidade na integração')
        ->toContain('Tentar de novo')
        ->toContain('Falar com o suporte no WhatsApp')
        ->toContain(rawurlencode('leitura #'.$leitura->id))
        ->not->toContain('insufficient_quota')
        ->not->toContain('OpenAI')
        ->not->toContain('Motivo:');
});

it('documento ilegível mantém o motivo e não oferece tentar de novo', function () {
    Bus::fake([LerMatriculaJob::class]);
    $dono = lmsAdmin();
    $leitura = app(LeituraMatriculaService::class)->pedir($dono, lmsResultado($dono)->id);
    $leitura->update(['status' => MatriculaLeitura::STATUS_ILEGIVEL, 'motivo' => 'Matrícula longa demais para uma leitura confiável.']);

    $html = view('autenticado.consulta.partials._leitura-matricula', ['leitura' => $leitura->fresh()])->render();

    expect($html)->toContain(LeituraMatriculaService::MENSAGEM_ESTORNO)
        ->toContain('Motivo: Matrícula longa demais')
        ->toContain('Falar com o suporte no WhatsApp')
        ->not->toContain('Tentar de novo')
        ->not->toContain('instabilidade na integração');
});

it('leitura concluída atualiza o Score de Risco do alvo no eixo Imóvel', function () {
    lmsLeitor('concluida');
    $dono = lmsAdmin();
    $resultado = lmsResultado($dono);
    $resultado->update(['cliente_id' => donoTeste($dono->id)]);

    app(LeituraMatriculaService::class)->pedir($dono, $resultado->id);

    $score = \App\Models\ParticipanteScore::where('cliente_id', $resultado->cliente_id)->first();
    expect($score)->not->toBeNull()
        ->and($score->eixos['imovel']['classificacao'])->toBe('baixo')
        ->and($score->eixos['imovel']['motivos'])->toBe([]);
});

it('preserva a leitura de versão 2 sem emissão e sem chamar a IA', function () {
    Illuminate\Support\Facades\Http::fake();
    $anterior = new MatriculaLeitura(['status' => 'concluida', 'leitura' => ['versao_esquema' => 2]]);
    expect($anterior->concluida())->toBeTrue()
        ->and(LeituraMatricula::VERSAO_ESQUEMA)->toBe(2)
        ->and(app(LeituraMatriculaService::class)->atualizarEsquema($anterior))->toBe($anterior);
    Illuminate\Support\Facades\Http::assertNothingSent();
});
