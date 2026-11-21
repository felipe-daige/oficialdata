<?php

use App\Jobs\LerMatriculaJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Leitura da matrícula por IA vendida na API (docs/plataforma/api/leitura-matricula.md):
 * `POST /v1/consultas/{protocolo}/leitura` cobra R$ 2,90 (R$ 1,90 do assinante Integrador) sobre um
 * documento JÁ entregue; `GET` acompanha e não cobra. O leitor é falso: nenhum teste chama a OpenAI
 * nem cartório.
 */

if (! function_exists('lmApiConta')) {
    /** Dono com API liberada, saldo e token com o escopo da API do cartório pedida. */
    function lmApiConta(?string $plano = null, float $saldo = 50, array $escopos = ['consultas:visualizacao-matricula']): array
    {
        $dono = $plano === null ? User::factory()->create() : usuarioNoPlano($plano);
        $conta = app(AccountService::class)->ensureForOwner($dono)->account;
        liberarApiTeste($dono);
        if ($saldo > 0) {
            app(SaldoService::class)->add($dono, $saldo, type: 'purchase', description: 'Teste leitura API');
        }
        $token = app(TokenApiService::class)->emitir($conta->refresh(), $dono, 'Leitura', $escopos)['texto'];

        return [$dono->refresh(), ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']];
    }

    /** Lote da fonte com o PDF arquivado no disco do dono. */
    function lmApiLote(User $dono, string $fonte = 'registradores_matricula', array $bloco = [], string $conteudo = 'PDF-MATRICULA'): ConsultaLote
    {
        $path = "comprovantes/{$dono->id}/2026/11/Registradores Matricula 28651__".md5($conteudo.uniqid()).'.pdf';
        Storage::disk('local')->put($path, $conteudo);
        $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_CONCLUIDO,
            'total_participantes' => 1, 'creditos_cobrados' => 20, 'tab_id' => 'api-lm-'.uniqid(),
            'fontes_selecionadas' => [$fonte], 'origem' => ConsultaLote::ORIGEM_API]);
        ConsultaResultado::create([
            'consulta_lote_id' => $lote->id,
            'status' => ConsultaResultado::STATUS_SUCESSO,
            'resultado_dados' => [$fonte => $bloco + ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path]],
            'consultado_em' => now(),
        ]);

        return $lote;
    }

    /** Leitor falso: devolve o status pedido, sem rede. */
    function lmApiLeitor(string $status = 'concluida'): void
    {
        $leitor = Mockery::mock(LeituraMatricula::class)->makePartial();
        $leitor->shouldReceive('ler')->andReturn([
            'status' => $status,
            'leitura' => $status === 'concluida' ? ['imovel' => ['matricula' => '28.651'], 'proprietarios_atuais' => [['nome' => 'CAIXA ECONÔMICA FEDERAL']], 'cadeia' => [], 'onus_vigentes' => [], 'onus_cancelados' => []] : null,
            'recusados' => 0,
            'motivo' => $status === 'concluida' ? null : 'Documento ilegível.',
            'medicao' => ['modelo' => 'teste', 'tokens_entrada' => 10, 'tokens_saida' => 5, 'custo_reais' => 0.01, 'segundos' => 1.0],
        ]);
        app()->instance(LeituraMatricula::class, $leitor);
    }
}

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    config()->set('cartorio.leitura_matricula.liberado_para', 'admin');
});

it('cobra R$ 2,90 de quem não assina, responde 202 e despacha a leitura', function () {
    Bus::fake([LerMatriculaJob::class]);
    [$dono, $headers] = lmApiConta();
    $lote = lmApiLote($dono);

    $r = $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers);

    $r->assertStatus(202)
        ->assertJsonPath('code', 202)
        ->assertJsonPath('header.billable', true)
        ->assertJsonPath('header.price', 2.9)
        ->assertJsonPath('data.0.estado', 'pendente')
        ->assertJsonPath('data.0.consultar_em', "/v1/consultas/{$lote->id}/leitura");
    $leitura = MatriculaLeitura::sole();
    expect((float) $leitura->valor_cobrado)->toBe(2.90)
        ->and($leitura->origem)->toBe('api')
        ->and((float) $dono->fresh()->credits)->toBe(47.10);
    Bus::assertDispatched(LerMatriculaJob::class, fn ($job) => $job->leituraId === $leitura->id);
});

it('assinante do plano Integrador paga R$ 1,90', function () {
    Bus::fake([LerMatriculaJob::class]);
    [$dono, $headers] = lmApiConta('integrador');
    $lote = lmApiLote($dono);
    $antes = (float) $dono->credits;

    $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers)
        ->assertStatus(202)
        ->assertJsonPath('header.price', 1.9);

    expect((float) MatriculaLeitura::sole()->valor_cobrado)->toBe(1.90)
        ->and(round($antes - (float) $dono->fresh()->credits, 2))->toBe(1.90);
});

it('vale também para a certidão de inteiro teor', function () {
    Bus::fake([LerMatriculaJob::class]);
    [$dono, $headers] = lmApiConta(escopos: ['consultas:certidao-inteiro-teor']);
    $lote = lmApiLote($dono, 'registradores_certidao');

    $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers)->assertStatus(202);

    expect(MatriculaLeitura::sole()->arquivo_path)->toContain("comprovantes/{$dono->id}/");
});

it('segundo pedido do mesmo protocolo devolve a mesma leitura sem cobrar', function () {
    Bus::fake([LerMatriculaJob::class]);
    [$dono, $headers] = lmApiConta();
    $lote = lmApiLote($dono);

    $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers)->assertStatus(202);
    $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers)
        ->assertStatus(202)
        ->assertJsonPath('header.billable', false)
        ->assertJsonPath('header.price', 0.0);

    expect(MatriculaLeitura::count())->toBe(1)
        ->and((float) $dono->fresh()->credits)->toBe(47.10);
});

it('acompanhamento devolve a leitura concluída sem cobrar', function () {
    lmApiLeitor('concluida');
    [$dono, $headers] = lmApiConta();
    $lote = lmApiLote($dono);

    // Fila síncrona no teste: o pedido já sai lido.
    $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers)->assertSuccessful();
    $r = $this->getJson("/v1/consultas/{$lote->id}/leitura", $headers);

    $r->assertOk()
        ->assertJsonPath('code', 200)
        ->assertJsonPath('header.billable', false)
        ->assertJsonPath('header.price', 0.0)
        ->assertJsonPath('data.0.estado', 'concluida')
        ->assertJsonPath('data.0.leitura.imovel.matricula', '28.651')
        ->assertJsonPath('data.0.leitura.proprietarios_atuais.0.nome', 'CAIXA ECONÔMICA FEDERAL');
    expect($r->json('data.0'))->toHaveKey('alertas')
        ->and((float) $dono->fresh()->credits)->toBe(47.10);
});

it('acompanhamento de leitura em andamento responde 202', function () {
    Bus::fake([LerMatriculaJob::class]);
    [$dono, $headers] = lmApiConta();
    $lote = lmApiLote($dono);
    $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers);

    $this->getJson("/v1/consultas/{$lote->id}/leitura", $headers)
        ->assertStatus(202)
        ->assertJsonPath('data.0.estado', 'pendente');
});

it('leitura ilegível devolve o valor e responde 611 sem cobrança', function () {
    lmApiLeitor('ilegivel');
    [$dono, $headers] = lmApiConta();
    $lote = lmApiLote($dono);

    $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers);

    $this->getJson("/v1/consultas/{$lote->id}/leitura", $headers)
        ->assertOk()
        ->assertJsonPath('code', 611)
        ->assertJsonPath('header.billable', false);
    expect((float) $dono->fresh()->credits)->toBe(50.0);
});

it('falha do nosso lado devolve o valor e responde 615', function () {
    lmApiLeitor('falhou');
    [$dono, $headers] = lmApiConta();
    $lote = lmApiLote($dono);

    $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers);

    $this->getJson("/v1/consultas/{$lote->id}/leitura", $headers)
        ->assertOk()
        ->assertJsonPath('code', 615)
        ->assertJsonPath('header.billable', false);
    expect((float) $dono->fresh()->credits)->toBe(50.0);
});

it('acompanhamento sem pedido de leitura responde 404', function () {
    [$dono, $headers] = lmApiConta();
    $lote = lmApiLote($dono);

    $this->getJson("/v1/consultas/{$lote->id}/leitura", $headers)->assertNotFound();
});

it('certidão ainda em emissão não é lida nem cobrada', function () {
    Bus::fake([LerMatriculaJob::class]);
    [$dono, $headers] = lmApiConta(escopos: ['consultas:certidao-inteiro-teor']);
    // Arquivo provisório no bloco (recibo do cartório): não é o documento vendido.
    $lote = lmApiLote($dono, 'registradores_certidao', ['status_consulta' => 'EM_EMISSAO']);

    $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers)
        ->assertStatus(409)
        ->assertJsonPath('header.billable', false);

    expect(MatriculaLeitura::count())->toBe(0)
        ->and((float) $dono->fresh()->credits)->toBe(50.0);
});

it('protocolo de outra fonte não aceita leitura', function () {
    [$dono, $headers] = lmApiConta(escopos: ['consultas:todas']);
    $lote = lmApiLote($dono, 'cndt');

    $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers)->assertStatus(422);

    expect(MatriculaLeitura::count())->toBe(0);
});

it('protocolo de outra conta responde como inexistente', function () {
    [$outro] = lmApiConta();
    [, $headers] = lmApiConta();
    $lote = lmApiLote($outro);

    $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers)->assertNotFound();
    $this->getJson("/v1/consultas/{$lote->id}/leitura", $headers)->assertNotFound();
});

it('token sem o escopo da consulta do protocolo recebe 403', function () {
    [$dono] = lmApiConta();
    // Token ANTIGO, de escopo por fonte (antes de `consultas:todas`, 16/10/2026): só inteiro teor.
    $conta = app(AccountService::class)->ensureForOwner($dono)->account;
    $headers = ['Authorization' => 'Bearer '.$conta->createToken('antigo', ['consultas:certidao-inteiro-teor'])->plainTextToken, 'Accept' => 'application/json'];
    $lote = lmApiLote($dono, 'registradores_matricula');

    // A frase nomeia o escopo da FONTE do protocolo: prova que o 403 é a conferência do lote, não a porta.
    $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers)->assertForbidden()
        ->assertJsonPath('errors.0', fn ($e) => str_contains($e, 'consultas:visualizacao-matricula'));

    expect(MatriculaLeitura::count())->toBe(0);
});

it('sem saldo responde 402 e não cria leitura', function () {
    [$dono, $headers] = lmApiConta(saldo: 0);
    $lote = lmApiLote($dono);

    $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers)
        ->assertStatus(402)
        ->assertJsonPath('header.billable', false);

    expect(MatriculaLeitura::count())->toBe(0);
});

it('chave de desligar fecha a venda sem cobrar', function () {
    config()->set('api.leitura_matricula.ativa', false);
    [$dono, $headers] = lmApiConta();
    $lote = lmApiLote($dono);

    $this->postJson("/v1/consultas/{$lote->id}/leitura", [], $headers)->assertStatus(503);

    expect(MatriculaLeitura::count())->toBe(0)
        ->and((float) $dono->fresh()->credits)->toBe(50.0);
});
