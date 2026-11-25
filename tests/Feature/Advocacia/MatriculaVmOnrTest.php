<?php

use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\MatriculaOnrPedidoService;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Provedores\RegistroCustoProvedor;
use App\Support\Consultas\MatriculaVm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * Regra do formulário da VISUALIZAÇÃO do ONR, medida em 21/11/2026 com o preparo gratuito (R$ 0) no
 * 1º RI de Palhoça/SC: o servidor conta CARACTERES — com mais de 7, lê o número como CNM e confere o
 * módulo 97. `123456`, `1234567` e `123.456` chegaram à confirmação; `12345678` e `1.234.567` deram
 * "CNM inválido!"; `10000022` (módulo 97 = 1, mas não é CNM) deu "mais de 1 cartório encontrado".
 * O inteiro teor aceitou `1234567`, `12345678` e `1.234.567`: a regra é SÓ da visualização.
 */
uses(RefreshDatabase::class);

const CNM_VALIDO_PALHOCA = '1055362002191648';   // CNS 105536, livro 2, matrícula 21916, DV ok
const CNM_DV_ERRADO = '1055362002191649';

it('envia como está até 7 caracteres e só os dígitos quando a pontuação ou os zeros passam de 7', function (string $entrada, string $esperado) {
    expect(MatriculaVm::paraOnr($entrada))->toBe($esperado);
})->with([
    'curta' => ['21916', '21916'],
    'sete dígitos' => ['1234567', '1234567'],
    'curta com ponto' => ['123.456', '123.456'],
    'sete dígitos com pontos' => ['1.234.567', '1234567'],
    'zeros até 16 casas' => ['0000000000021916', '21916'],
    'zeros até 8 casas' => ['00021916', '21916'],
    'CNM válido' => [CNM_VALIDO_PALHOCA, CNM_VALIDO_PALHOCA],
    'com letra não mexe' => ['12.345-AB', '12.345-AB'],
    'espaços' => ['  70.459 ', '70.459'],
]);

it('recusa o que a visualização do ONR nunca aceita', function (string $entrada, string $trecho) {
    expect(MatriculaVm::recusa($entrada))->toContain($trecho)->toContain('nada foi cobrado');
})->with([
    'oito dígitos' => ['12345678', 'mais de 7 dígitos'],
    'oito dígitos com pontos' => ['12.345.678', 'mais de 7 dígitos'],
    'CNM com DV errado' => [CNM_DV_ERRADO, 'dígitos verificadores'],
]);

it('não recusa o que a visualização aceita', function (string $entrada) {
    expect(MatriculaVm::recusa($entrada))->toBeNull();
})->with(['21916', '1234567', '123.456', '1.234.567', '0000000000021916', CNM_VALIDO_PALHOCA, '12.345-AB', '']);

it('só a visualização recusa: o inteiro teor aceita 8 dígitos', function () {
    $alvo = ['documento' => '19131243000197', 'imovel_matricula' => '12345678', 'imovel_cartorio' => '1',
        'imovel_municipio' => 'Palhoça', 'imovel_uf' => 'SC'];

    expect(app(RegistradoresMatriculaFonte::class)->recusaDefinitiva($alvo))->toContain('mais de 7 dígitos')
        ->and(app(RegistradoresCertidaoFonte::class)->recusaDefinitiva($alvo))->toBeNull();
});

it('o robô recebe a matrícula normalizada, e a intenção guarda o que o cliente mandou', function () {
    Http::preventStrayRequests();
    Queue::fake();
    config(['rpa.token' => 'test', 'rpa.onr.base_url' => 'http://rpa-onr:3000',
        'consultas.registradores.direta.protocolo.matricula' => true]);
    [$lote, $participante, $user] = montarLoteParticipante();
    app(RegistroCustoProvedor::class)->contexto('consulta', $lote);
    $enviadas = [];
    // Preparo recusado de propósito: o teste para antes de qualquer ato.
    Http::fake(function ($r) use (&$enviadas) {
        $enviadas[] = $r['matricula'];

        return Http::response(['estado' => 'FALHA', 'codigo' => 'TIMEOUT', 'mensagem' => 'parado aqui'], 500);
    });

    app(MatriculaOnrPedidoService::class)->pedir(['uf' => 'SP', 'municipio' => 'Piraju', 'cartorio' => '1',
        'matricula' => '1.234.567', 'finalidade' => '2', 'user_id' => $user, 'referencia_tipo' => 'participante',
        'referencia_id' => $participante, 'documento' => '19131243000197',
        'preco' => ['emolumento' => 23.08, 'total' => 44.00]]);
    app(RegistroCustoProvedor::class)->esquecerContexto();

    expect($enviadas)->toBe(['1234567'])
        ->and(CertidaoPedido::sole()->alvo_contexto['matricula'])->toBe('1.234.567');
});
