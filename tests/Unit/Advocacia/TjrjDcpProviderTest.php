<?php

use App\Services\Consultas\Providers\TjrjDcpProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * Sistema antigo do TJRJ (DCP), 1º grau, pela API pública da Consulta Processual — só por número.
 * Fixtures: respostas reais de 2026-10-23 (`0041110-05.2022.8.19.0001`), nomes de partes,
 * advogados e juíza trocados por fictícios. Contrato: docs/provedores/tjrj/dcp.md.
 */

const TJRJ_DCP_API = 'https://www3.tjrj.jus.br/consultaprocessual/api/';

if (! function_exists('tjrjDcpFixture')) {
    function tjrjDcpFixture(string $nome): string
    {
        return file_get_contents(base_path('tests/Fixtures/TjrjDcp/'.$nome));
    }
}

if (! function_exists('tjrjDcpPortal')) {
    /** Responde por caminho, como a API: a numeração única e depois os movimentos pelo número interno. */
    function tjrjDcpPortal(array $porCaminho): void
    {
        Http::fake(function (Request $request) use ($porCaminho) {
            foreach ($porCaminho as $caminho => $resposta) {
                if ($request->url() === TJRJ_DCP_API.$caminho) {
                    return is_callable($resposta) ? $resposta($request) : $resposta;
                }
            }

            return Http::response('rota inesperada', 599);
        });
    }
}

beforeEach(function () {
    config(['consultas.providers.tjrj_dcp.habilitado' => true, 'consultas.providers.tjrj_dcp.pausa_retentativa_ms' => 0]);
    Http::preventStrayRequests();
});

it('acha o CNJ no sistema antigo e lê a trilha inteira, com polos e a ordem de cada ato', function () {
    tjrjDcpPortal([
        'processos/por-numeracao-unica' => Http::response(tjrjDcpFixture('unica-legado.json')),
        'processos/por-numero/movimentos' => Http::response(tjrjDcpFixture('movimentos-legado.json')),
    ]);

    $r = app(TjrjDcpProvider::class)->consultar('tjrj-dcp/primeiro-grau', ['processo' => '00411100520228190001']);
    $p = $r->raw['data'][0]['processos'][0] ?? [];
    $movs = $p['ultimas_movimentacoes'] ?? [];
    $remessa = collect($movs)->firstWhere('evento', 59);

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.0)
        ->and($r->billable)->toBeFalse()
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($p['processo'])->toBe('0041110-05.2022.8.19.0001')
        ->and($p['grau'])->toBe(1)
        ->and($p['sistema_origem'])->toBe('DCP')
        ->and($p['outros_numeros'])->toBe(['2022.001.034880-2'])
        ->and($p['classe'])->toBe('Mandado de Segurança - CPC')
        ->and($p['foro'])->toBe('Comarca da Capital')
        ->and($p['vara'])->toBe('11ª Vara de Fazenda Pública')
        ->and($p['distribuicao'])->toBe('22/02/2022')
        ->and($p['situacao'])->toBe('ARQUIVADO EM DEFINITIVO, em 09/08/2026')
        ->and($movs)->toHaveCount(64)
        // Sem datas (já estão no ato) e sem "Situação", que muda com o tempo e trocaria o hash do ato.
        ->and($movs[0])->toBe(['data' => '09/08/2026', 'movimento' => 'Arquivamento - Tipo de arquivamento: definitivo', 'evento' => 63])
        ->and($remessa['movimento'])->toBe('Recebidos os autos | Remessa - Destinatário: Tribunal de Justiça; Prazo: 15 dia(s)')
        ->and($remessa['data'])->toBe('14/07/2026')
        // A distribuição não tem ordem nem `dtMovimento`: data do `dt`, sem evento.
        ->and(end($movs))->toBe(['data' => '22/02/2022', 'movimento' => 'Distribuição Sorteio - Serventia: Cartório da 11ª Vara da Fazenda Pública - 11ª Vara de Fazenda Pública'])
        ->and($p['movimentacoes_nao_servidas'])->toBeFalse()
        ->and($p)->not->toHaveKey('janela_movimentacoes')
        ->and($p['partes_rotulos'])->toBe(['autor', 'impetrado', 'advogado'])
        ->and($p['autor'])->toBe('EMPRESA EXEMPLO LTDA')
        ->and($p['impetrado'])->toContain('SUPERINTENDENTE DE FISCALIZAÇÃO')
        ->and($p['advogado'])->toContain('(RJ000001) ADVOGADA EXEMPLO UM');

    $pedidos = collect(Http::recorded())->map(fn ($par) => $par[0])->values();
    expect($pedidos)->toHaveCount(2)
        ->and($pedidos[0]->data())->toBe(['tipoProcesso' => '1', 'codigoProcesso' => '0041110-05.2022.8.19.0001'])
        ->and($pedidos[0]->hasHeader('recaptcha-token'))->toBeFalse()
        ->and($pedidos[1]->data())->toBe(['tipoProcesso' => '1', 'codigoProcesso' => '2022.001.034880-2',
            'indProcVolumoso' => 'N', 'ultimaOrdemExibida' => null]);
});

it('processo que o TJRJ não conhece é nao_encontrado, sem pedir movimentos', function () {
    tjrjDcpPortal(['processos/por-numeracao-unica' => Http::response(tjrjDcpFixture('unica-nao-encontrado.json'), 412)]);

    $r = app(TjrjDcpProvider::class)->consultar('tjrj-dcp/primeiro-grau', ['processo' => '09999917620248190001']);

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->origemRespondeu)->toBeTrue()
        ->and(Http::recorded())->toHaveCount(1);
});

it('número que o TJRJ manda para o eproc não está no sistema antigo: nao_encontrado, e o roteador pergunta ao eproc', function () {
    tjrjDcpPortal(['processos/por-numeracao-unica' => Http::response(tjrjDcpFixture('unica-eproc.json'))]);

    $r = app(TjrjDcpProvider::class)->consultar('tjrj-dcp/primeiro-grau', ['processo' => '30694749120268190001']);

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->mensagem)->toContain('eproc')
        ->and(Http::recorded())->toHaveCount(1);
});

it('recusa por captcha, erro do servidor e ficha de outro número nunca viram "não encontrado"', function (Closure $portal) {
    $portal();

    $r = app(TjrjDcpProvider::class)->consultar('tjrj-dcp/primeiro-grau', ['processo' => '00411100520228190001']);

    expect($r->status)->toBe('retry')->and($r->origemRespondeu)->toBeNull();
})->with([
    'captcha' => [fn () => tjrjDcpPortal(['processos/por-numeracao-unica' => Http::response('["Falha na validação do captcha."]', 412)])],
    'erro 500' => [fn () => tjrjDcpPortal(['processos/por-numeracao-unica' => Http::response('erro', 500)])],
    'movimentos de outro CNJ' => [fn () => tjrjDcpPortal([
        'processos/por-numeracao-unica' => Http::response(tjrjDcpFixture('unica-legado.json')),
        'processos/por-numero/movimentos' => Http::response(str_replace('0041110-05.2022.8.19.0001', '0041111-90.2022.8.19.0001', tjrjDcpFixture('movimentos-legado.json'))),
    ])],
]);

it('o 412 do TJRJ vem com "content-encoding: UTF-8": o cliente não pede decodificação, senão o cURL aborta (erro 61)', function () {
    // Medido em 2026-10-23 em produção: com a decodificação ligada, "O processo informado não foi
    // encontrado." virava exceção de transporte e o processo inexistente saía como `retry`.
    $opcoes = (new ReflectionMethod(TjrjDcpProvider::class, 'cliente'))->invoke(app(TjrjDcpProvider::class))->getOptions();

    expect($opcoes['decode_content'] ?? null)->toBeFalse()
        ->and($opcoes['force_ip_resolve'] ?? null)->toBe('v4');
});

it('processo volumoso declara a trilha parcial em vez de afirmá-la completa', function () {
    $volumoso = json_decode(tjrjDcpFixture('movimentos-legado.json'), true);
    $volumoso['processoVolumoso'] = true;
    tjrjDcpPortal([
        'processos/por-numeracao-unica' => Http::response(tjrjDcpFixture('unica-legado.json')),
        'processos/por-numero/movimentos' => Http::response(json_encode($volumoso)),
    ]);

    $r = app(TjrjDcpProvider::class)->consultar('tjrj-dcp/primeiro-grau', ['processo' => '00411100520228190001']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['processos'][0]['janela_movimentacoes'])->toBe('eventos_publicos_parciais');
});

it('não busca por documento nem número de outro tribunal, e desligada não sai para a rede', function (array $params, string $slug, bool $habilitado) {
    config(['consultas.providers.tjrj_dcp.habilitado' => $habilitado]);
    Http::fake();

    $r = app(TjrjDcpProvider::class)->consultar($slug, $params);

    expect($r->status)->toBe('fatal')->and(Http::recorded())->toHaveCount(0);
})->with([
    'CNPJ' => [['documento' => '02158163000107'], 'tjrj-dcp/primeiro-grau', true],
    'número do TJMG' => [['processo' => '50016511520268130460'], 'tjrj-dcp/primeiro-grau', true],
    'slug de outro grau' => [['processo' => '00411100520228190001'], 'tjrj-dcp/segundo-grau', true],
    'desligada' => [['processo' => '00411100520228190001'], 'tjrj-dcp/primeiro-grau', false],
]);
