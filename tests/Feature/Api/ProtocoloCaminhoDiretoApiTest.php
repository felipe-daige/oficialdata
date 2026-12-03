<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * 🔴 Lotes 944/945 (2026-10-14, primeira matrícula pela API): quando a fonte roda pelo CAMINHO
 * PRÓPRIO (`CaminhoDiretoResolver`), o motor grava o bloco e o erro sob a chave da DIRETA
 * (`registradores_matricula_direta`), e o acompanhamento procurava só a VENDIDA. Pedido protocolado
 * no cartório saía `612` "nada consta" faturado; erro interno nosso também saía `612` faturado.
 *
 * A entrega final (etapa 2, `CertidaoPedidoService::concluir`) grava sob a chave VENDIDA — por isso a
 * vendida tem precedência e a direta é o recurso enquanto ela não existe.
 */
function loteDiretoApi(array $dados): array
{
    $owner = User::factory()->create(['empresa' => 'Integrador RI']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $texto = app(TokenApiService::class)->emitir($conta->refresh(), $owner, 'ERP', ['consultas:visualizacao-matricula'])['texto'];

    $clienteId = DB::table('clientes')->insertGetId([
        'user_id' => $owner->id, 'razao_social' => 'EMP', 'documento' => '11222333000181',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $lote = ConsultaLote::forceCreate([
        'user_id' => $owner->id, 'cliente_id' => $clienteId, 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 20.29, 'tab_id' => (string) Str::uuid(),
        'origem' => ConsultaLote::ORIGEM_API, 'fontes_selecionadas' => ['registradores_matricula'],
    ]);
    ConsultaResultado::forceCreate([
        'consulta_lote_id' => $lote->id, 'cliente_id' => $clienteId, 'status' => 'sucesso',
        'resultado_dados' => $dados,
    ]);

    return [$lote, $texto, $owner];
}

it('pedido protocolado pelo caminho próprio responde 202 em emissão, não 612', function () {
    [$lote, $texto] = loteDiretoApi([
        'registradores_matricula_direta' => [
            'status_consulta' => 'EM_EMISSAO',
            'mensagem' => 'Pedido protocolado no cartório sob o número VM031313300.',
            'identificadores' => ['numero_pedido' => 'VM031313300'],
        ],
    ]);

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->getJson("/v1/consultas/{$lote->id}")
        ->assertStatus(202)
        ->assertJsonPath('data.0.estado', 'em_emissao')
        ->assertJsonPath('data.0.intervalo_consulta_segundos', 10)
        ->assertJsonPath('data.0.numero_pedido', 'VM031313300');
});

it('erro interno do caminho próprio responde 601 sem faturar, não 612', function () {
    [$lote, $texto] = loteDiretoApi([
        '_fontes_erro' => ['registradores_matricula_direta' => ['codigo' => null, 'origem' => 'interno', 'status' => null]],
    ]);

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->getJson("/v1/consultas/{$lote->id}")
        ->assertJsonPath('code', 601)
        ->assertJsonPath('header.billable', false);
});

/**
 * 🔴 Lote 974 (2026-10-16): o robô próprio grava `codigo: 0` (não há código de origem) e o
 * acompanhamento repassava o `0` — fora da faixa 6xx que o contrato publica. O integrador ainda leu
 * "cobrado" porque nada dizia que o estorno já tinha rodado.
 */
it('código fora da faixa 6xx vira o da classe, e o estorno feito é dito', function (string $status, int $esperado) {
    [$lote, $texto, $owner] = loteDiretoApi([
        '_fontes_erro' => ['registradores_matricula_direta' => [
            'codigo' => 0, 'origem' => 'integracao', 'status' => $status,
            'mensagem' => 'O desafio do ONR não foi resolvido. Nenhum pedido foi enviado.',
        ]],
    ]);
    DB::table('credit_transactions')->insert([
        'user_id' => $owner->id, 'amount' => 20.29, 'balance_after' => 20.29, 'type' => 'consulta_refund',
        'description' => "Estorno — lote #{$lote->id}", 'source_type' => ConsultaLote::class,
        'source_id' => $lote->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->getJson("/v1/consultas/{$lote->id}")
        ->assertJsonPath('code', $esperado)
        ->assertJsonPath('header.billable', false)
        ->assertJsonPath('header.price', 0.0)
        ->assertJsonPath('errors.2', 'O valor debitado na aceitação já foi devolvido ao seu saldo.');
})->with([['fatal', 601], ['retry', 615]]);

it('sem estorno registrado não anuncia devolução', function () {
    [$lote, $texto] = loteDiretoApi([
        '_fontes_erro' => ['registradores_matricula_direta' => ['codigo' => 0, 'origem' => 'integracao', 'status' => 'fatal', 'mensagem' => 'Falhou.']],
    ]);

    $erros = $this->withHeader('Authorization', "Bearer {$texto}")
        ->getJson("/v1/consultas/{$lote->id}")
        ->assertJsonPath('code', 601)
        ->json('errors');

    expect(implode(' ', $erros))->not->toContain('devolvido');
});

/**
 * Lote 975 (2026-10-16): estornado no fechamento e entregue minutos depois pela reconciliação. O `200`
 * anunciava `price: 9.45` faturado sobre um saldo que já tinha voltado — o preço é o LÍQUIDO do ledger.
 */
it('entrega depois do estorno não anuncia cobrança que voltou ao saldo', function () {
    [$lote, $texto, $owner] = loteDiretoApi([
        'registradores_matricula' => ['status_consulta' => 'SUCESSO', 'mensagem' => 'Matrícula entregue.'],
    ]);
    DB::table('credit_transactions')->insert([
        'user_id' => $owner->id, 'amount' => 20.29, 'balance_after' => 20.29, 'type' => 'consulta_refund',
        'description' => "Estorno — lote #{$lote->id}", 'source_type' => ConsultaLote::class,
        'source_id' => $lote->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->getJson("/v1/consultas/{$lote->id}")
        ->assertStatus(200)
        ->assertJsonPath('code', 200)
        ->assertJsonPath('header.billable', false)
        ->assertJsonPath('header.price', 0.0);
});

it('a entrega final sob a chave vendida vence o aviso de emissão da direta', function () {
    [$lote, $texto] = loteDiretoApi([
        'registradores_matricula_direta' => ['status_consulta' => 'EM_EMISSAO', 'identificadores' => ['numero_pedido' => 'VM1']],
        'registradores_matricula' => ['status_consulta' => 'SUCESSO', 'mensagem' => 'Matrícula entregue.'],
    ]);

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->getJson("/v1/consultas/{$lote->id}")
        ->assertStatus(200)
        ->assertJsonPath('data.0.status_consulta', 'SUCESSO');
});

it('o documento do caminho próprio em emissão responde 202 no download, não 602', function () {
    [$lote, $texto] = loteDiretoApi([
        'registradores_matricula_direta' => ['status_consulta' => 'EM_EMISSAO', 'identificadores' => ['numero_pedido' => 'VM1']],
    ]);

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->getJson("/v1/consultas/{$lote->id}/documento")
        ->assertStatus(202)
        ->assertJsonPath('data.0.estado', 'em_emissao')
        ->assertJsonPath('data.0.intervalo_consulta_segundos', 10);
});

it('o documento entregue sob a chave vendida é servido', function () {
    Storage::fake('local');
    [$lote, $texto, $owner] = loteDiretoApi([]);
    $path = "comprovantes/{$owner->id}/2026/10/matricula.pdf";
    Storage::disk('local')->put($path, pdfComTexto('matricula'));
    ConsultaResultado::where('consulta_lote_id', $lote->id)->update(['resultado_dados' => json_encode([
        'registradores_matricula_direta' => ['status_consulta' => 'EM_EMISSAO'],
        'registradores_matricula' => ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path],
    ])]);

    // Sem PyMuPDF no runner a cópia sem requerente falha fechada (422) — ver `runnerTemPyMuPdf()`
    // em `tests/Pest.php`. A imagem de produção tem a biblioteca.
    $this->withHeader('Authorization', "Bearer {$texto}")
        ->get("/v1/consultas/{$lote->id}/documento")
        ->assertStatus(runnerTemPyMuPdf() ? 200 : 422);
});

/**
 * Código 611 (21/11/2026): a origem respondeu e não emitiu. A classe `indeterminado` não estorna
 * (`consultas.codigos`), então o acompanhamento tem de declarar a cobrança nos dois caminhos: o
 * normal (bloco INDETERMINADO, que conta como resposta entregue) e o de exceção, em que o 611 cai em
 * `_fontes_erro`. Neste último o GET dizia `billable: false, price: 0` sem ter devolvido nada.
 */
it('611 com bloco indeterminado responde 200 faturado', function () {
    [$lote, $texto] = loteDiretoApi([
        'registradores_matricula_direta' => ['status_consulta' => 'INDETERMINADO', 'mensagem' => 'Os dados estão incompletos na origem.'],
    ]);

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->getJson("/v1/consultas/{$lote->id}")
        ->assertStatus(200)
        ->assertJsonPath('header.billable', true)
        ->assertJsonPath('header.price', 20.29);
});

it('611 registrado como falha da fonte continua faturado e não anuncia devolução', function () {
    [$lote, $texto] = loteDiretoApi([
        '_fontes_erro' => ['registradores_matricula_direta' => [
            'codigo' => 611, 'origem' => 'integracao', 'status' => 'indeterminado',
            'mensagem' => 'Os dados estão incompletos na origem e não puderam ser retornados.',
        ]],
    ]);

    $corpo = $this->withHeader('Authorization', "Bearer {$texto}")
        ->getJson("/v1/consultas/{$lote->id}")
        ->assertJsonPath('code', 611)
        ->assertJsonPath('header.billable', true)
        ->assertJsonPath('header.price', 20.29)
        ->json();

    expect($corpo['errors'])->not->toContain('O valor debitado na aceitação já foi devolvido ao seu saldo.');
});

it('611 não é falha estornável no fechamento do lote', function () {
    $resultado = new \App\Services\Consultas\Dto\ResultadoFonte('cnd_federal', ['cnd_federal' => ['status' => 'INDETERMINADO']], 'indeterminado', codigo: 611);

    expect($resultado->ehFalhaEstornavel())->toBeFalse()
        ->and($resultado->entregouResposta())->toBeTrue();
});
