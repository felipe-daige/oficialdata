<?php

use App\Services\Consultas\Fontes\Advocacia\ProtestosFonte;
use App\Services\Consultas\Fontes\Advocacia\ProtestosResumoFonte;
use App\Services\Consultas\Providers\SollosProvider;
use Illuminate\Support\Facades\Http;

/**
 * Protestos nacionais pela Sollos (2026-10-07): `protestos` = #217, COM a data de cada protesto;
 * `protestos_resumo` = #39/#40, SEM datas. Fixtures = respostas REAIS do smoke pago de 2026-10-07
 * (docs/provedores/sollos/smokes.md): o mesmo CNPJ, 7 títulos, R$ 72.273,71 nas duas.
 */
function protestosSollosFixture(string $nome): array
{
    return json_decode((string) file_get_contents(base_path("tests/Fixtures/Sollos/{$nome}.json")), true);
}

beforeEach(function () {
    config()->set('consultas.sollos_ativo', true);
    config()->set('consultas.providers.sollos.token', 'sk_teste');
    config()->set('consultas.providers.sollos.base_url', 'https://sollos.test');
    config()->set('consultas.providers.sollos.polling_segundos', 1);
    config()->set('advocacia.fontes_publicas_liberadas', ['protestos', 'protestos_resumo']);
});

test('com datas: um id só (#217) para CPF e CNPJ, no parâmetro cpfCnpj', function () {
    $fonte = new ProtestosFonte;

    expect($fonte->provider())->toBe('sollos')
        ->and($fonte->pronta())->toBeTrue()
        ->and($fonte->slugPara(['tipo_pessoa' => 'PJ', 'documento' => '06.007.841/0001-07']))->toBe('217')
        ->and($fonte->slugPara(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))->toBe('217')
        ->and($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '06.007.841/0001-07']))->toBe(['cpfCnpj' => '06007841000107']);
});

test('resumo: #39 para CPF e #40 para CNPJ, com o parâmetro de cada um', function () {
    $fonte = new ProtestosResumoFonte;

    expect($fonte->slugPara(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))->toBe('39')
        ->and($fonte->slugPara(['tipo_pessoa' => 'PJ', 'documento' => '06007841000107']))->toBe('40')
        ->and($fonte->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))->toBe(['cpf' => '52998224725'])
        ->and($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '06007841000107']))->toBe(['cnpj' => '06007841000107']);
});

test('com datas: uma linha por título, com data e cartório, mais recente primeiro', function () {
    $bloco = (new ProtestosFonte)->normalizar(protestosSollosFixture('protestos_217_positivo'))['protestos'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['com_datas'])->toBeTrue()
        ->and($bloco['total_titulos'])->toBe(7)
        ->and($bloco['valor_total'])->toBe('R$ 72.273,71')
        ->and($bloco['registros'])->toHaveCount(7)
        ->and($bloco['registros'][0]['data_protesto'])->toBe('25/09/2026')
        ->and($bloco['registros'][6]['data_protesto'])->toBe('02/10/2025')
        ->and($bloco['registros'][0]['cartorio'])->toContain('TABELIONATO')
        ->and($bloco['cartorios'])->toHaveCount(2)
        ->and($bloco['status_consulta'])->toBe('SUCESSO');
});

// 🔴 A diferença vendida entre as duas consultas é a data. O resumo não pode exibir "NAO DIVULGADO"
// como se fosse data, nem inventar uma.
test('resumo: mesmo conjunto de títulos, e nenhuma data', function () {
    $bloco = (new ProtestosResumoFonte)->normalizar(protestosSollosFixture('protestos_40_positivo'))['protestos_resumo'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['com_datas'])->toBeFalse()
        ->and($bloco['total_titulos'])->toBe(7)
        ->and($bloco['valor_total'])->toBe('R$ 72.273,71')
        ->and($bloco['registros'])->toHaveCount(7)
        ->and(array_filter(array_column($bloco['registros'], 'data_protesto')))->toBe([])
        ->and(json_encode($bloco))->not->toContain('NAO DIVULGADO')
        ->and($bloco['mensagem'])->toContain('não traz a data');
});

test('resumo: nada consta é Negativa com status de não encontrado', function () {
    $bloco = (new ProtestosResumoFonte)->normalizar(protestosSollosFixture('protestos_39_nada_consta'))['protestos_resumo'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['total_titulos'])->toBe(0)
        ->and($bloco['status_consulta'])->toBe('NAO_ENCONTRADO');
});

test('resposta sem relação nenhuma não vira nada consta', function () {
    $bloco = (new ProtestosResumoFonte)->normalizar(['success' => true, 'resultados' => []])['protestos_resumo'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['status_consulta'])->toBe('INDETERMINADO');
});

test('provider: sucesso é cobrado e manda o token no header', function () {
    Http::fake(['sollos.test/*' => Http::response(protestosSollosFixture('protestos_40_positivo'), 200)]);

    $r = (new SollosProvider)->consultar('40', ['cnpj' => '06007841000107']);

    expect($r->status)->toBe('sucesso')->and($r->billable)->toBeTrue()->and($r->price)->toBe(0.28);
    Http::assertSent(fn ($req) => $req->hasHeader('x-access-token', 'sk_teste')
        && str_ends_with($req->url(), '/consultas/executar/40')
        && $req['cnpj'] === '06007841000107');
});

// 🔴 Erro volta com `status: completed` — decidir pelo `success`.
test('provider: HTTP 500 com success false é retry e não é cobrado', function () {
    Http::fake(['sollos.test/*' => Http::response(protestosSollosFixture('erro_500'), 500)]);

    $r = (new SollosProvider)->consultar('186', ['cnpj' => '06007841000107']);

    expect($r->status)->toBe('retry')->and($r->billable)->toBeFalse()
        ->and($r->mensagem)->toContain('Não foi possível concluir');
});

test('provider: 400 é erro do alvo e 401 é fatal', function () {
    Http::fake(['sollos.test/consultas/executar/1' => Http::response(['message' => 'cpf obrigatório'], 400),
        'sollos.test/consultas/executar/2' => Http::response(['message' => 'token'], 401)]);

    expect((new SollosProvider)->consultar('1', [])->status)->toBe('erro_participante')
        ->and((new SollosProvider)->consultar('2', [])->status)->toBe('fatal');
});

/*
 * 🔴 Lote #1110 (2026-11-11, API da LM Corretora): a Sollos devolveu `400` com "Esta consulta está
 * desativada." na #39 (protestos resumo, PF) — a CONSULTA está desligada na nossa conta, o alvo não
 * tem defeito nenhum. Classificado como `erro_participante` ("alguém respondeu recusando os dados
 * do alvo"), o valor NÃO estornava: o cliente pagou R$ 1,49 por uma consulta que nunca saiu da
 * nossa porta. `fatal` devolve o dinheiro no fechamento do lote e abre o breaker, que é o que tira
 * a fonte da venda enquanto o id seguir desligado.
 *
 * ⚠️ Allowlist de assinatura, nunca "todo 400 estorna": o `400` normal É do alvo (CPF malformado,
 * parâmetro faltando) e aí cobrar é justo. A direção do erro importa — ver `falha_tecnica_612`.
 */
test('provider: 400 de consulta desativada é falha NOSSA, estornável', function () {
    Http::fake(['sollos.test/consultas/executar/39' => Http::response(
        ['status' => 'completed', 'success' => false, 'resultados' => ['error' => 'Esta consulta está desativada.']], 400,
    )]);

    $r = (new SollosProvider)->consultar('39', ['cpf' => '01185774688']);

    expect($r->status)->toBe('fatal')
        ->and($r->billable)->toBeFalse()
        ->and($r->mensagem)->toContain('desativada');
});

test('provider: 400 de saldo da nossa conta também estorna', function () {
    Http::fake(['sollos.test/consultas/executar/39' => Http::response(
        ['success' => false, 'message' => 'Saldo insuficiente para executar a consulta.'], 400,
    )]);

    expect((new SollosProvider)->consultar('39', ['cpf' => '01185774688'])->status)->toBe('fatal');
});

test('provider: assíncrona busca o resultado pelo consultaId', function () {
    Http::fake([
        'sollos.test/consultas/executar/*' => Http::response(['consultaId' => 'abc', 'message' => 'Consulta enfileirada com sucesso.'], 202),
        'sollos.test/consultas/resultado/abc' => Http::sequence()
            ->push(['status' => 'pending'], 202)
            ->push(protestosSollosFixture('protestos_217_positivo'), 200),
    ]);

    $r = (new SollosProvider)->consultar('217', ['cpfCnpj' => '06007841000107']);

    expect($r->status)->toBe('sucesso')->and($r->raw['resultados']['num_protestos'])->toBe(7);
});

test('provider: sem token é fatal e não chama a origem', function () {
    config()->set('consultas.providers.sollos.token', '');
    Http::fake();

    expect((new SollosProvider)->consultar('40', ['cnpj' => '1'])->status)->toBe('fatal');
    Http::assertNothingSent();
});
