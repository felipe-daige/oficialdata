<?php

use App\Services\Consultas\Providers\Trf1PjeProvider;
use Illuminate\Support\Facades\Http;

/*
 * TRF1 pela API JSON da consulta pública 2.x (SPA Angular), desde 13/11/2026. As respostas
 * sintéticas seguem o envelope medido na origem: {status, code, messages[], result, pageInfo}.
 */

require_once __DIR__.'/Apoio/trf1Api.php';

beforeEach(function () {
    config(['consultas.providers.trf1_pje.habilitado' => true, 'consultas.providers.trf1_pje.pausa_retentativa_ms' => 0,
        'consultas.providers.trf1_pje.max_fichas' => 0, 'consultas.providers.trf1_pje.max_buscas' => 40,
        'consultas.providers.trf1_pje.buscas_reservadas_2g' => 8]);
    Http::preventStrayRequests();
});

it('abaixo do teto é folha: uma busca por grau, documento sem máscara, janela inteira, size 300', function () {
    Http::fake([TRF1_API_1G => Http::response(trf1ApiRelacao(1, 12)), TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1))]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03.467.321/0001-99']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(12)
        ->and($d['relacao_truncada'])->toBeFalse()->and($d['periodos_pendentes'])->toBe([])
        ->and($d['buscas_realizadas'])->toBe(2)->and($r->price)->toBe(0.0)->and($r->billable)->toBeFalse();
    $buscas = trf1Buscas();
    // O fim da origem é EXCLUSIVO (meia-noite do dia): para incluir hoje, pede-se até amanhã.
    expect(trf1Query($buscas[0]))->toMatchArray(['page' => '0', 'size' => '300', 'documento' => '03467321000199',
        'dataAutuacaoInicio' => '1960-01-01', 'dataAutuacaoFim' => now('America/Sao_Paulo')->addDay()->toDateString()])
        ->and($buscas[0]->url())->toStartWith('https://pje1g-consultapublica.trf1.jus.br/consultapublica/api/v1/processos?')
        ->and($buscas[1]->url())->toStartWith('https://pje2g-consultapublica.trf1.jus.br/')
        ->and($buscas[0]->header('Accept'))->toContain('application/json');
});

it('janela no teto divide ao meio, mais recente primeiro, e soma sem repetir', function () {
    Http::fake([
        TRF1_API_1G => Http::sequence()
            ->push(trf1ApiRelacao(1, 300, true))     // [1960, hoje]: corte com aviso
            ->push(trf1ApiRelacao(301, 310))          // metade recente
            ->push(trf1ApiRelacao(1, 299)),           // metade antiga
        TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1)),
    ]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);
    $buscas = trf1Buscas();

    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'])->toHaveCount(310)
        ->and($r->raw['data'][0]['relacao_truncada'])->toBeFalse()
        ->and(trf1Query($buscas[1])['dataAutuacaoFim'])->toBe(now('America/Sao_Paulo')->addDay()->toDateString())
        ->and(trf1Query($buscas[1])['dataAutuacaoInicio'])->not->toBe('1960-01-01')
        ->and(trf1Query($buscas[2])['dataAutuacaoInicio'])->toBe('1960-01-01')
        // Metades meio-abertas e encostadas: o fim da antiga é o início da recente, sem buraco nem sobra.
        ->and(trf1Query($buscas[2])['dataAutuacaoFim'])->toBe(trf1Query($buscas[1])['dataAutuacaoInicio']);
});

it('o período vai à origem meio-aberto: dia único é [d, d+1), nunca [d, d)', function () {
    // Medido em 13/11/2026 (Energisa, 2º grau): [11/02, 11/02] = 0, [11/02, 12/02] = 1 com o processo
    // autuado em 11/02 14h03, e [1960, 11/02] + [11/02, 14/11] = 176 + 14 = 190, o total.
    Http::fake([TRF1_API_1G => Http::response(trf1ApiRelacao(1, 3)), TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1))]);

    app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199', 'autuacao_desde' => '2026-02-11']);

    expect(trf1Query(trf1Buscas()[0])['dataAutuacaoInicio'])->toBe('2026-02-11')
        ->and(trf1Query(trf1Buscas()[0])['dataAutuacaoFim'])->toBe(now('America/Sao_Paulo')->addDay()->toDateString());
});

it('300 sem aviso ainda é teto: divide, porque a origem não pagina além disso', function () {
    Http::fake([
        TRF1_API_1G => Http::sequence()->push(trf1ApiRelacao(1, 300))->push(trf1ApiRelacao(301, 302))->push(trf1ApiRelacao(1, 10)),
        TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1)),
    ]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);

    expect($r->status)->toBe('sucesso')->and(trf1Buscas())->toHaveCount(4)
        ->and($r->raw['data'][0]['processos'])->toHaveCount(302);
});

it('dia único no teto vira período pendente; os 300 achados são reais', function () {
    $hoje = now('America/Sao_Paulo')->toDateString();
    Http::fake([TRF1_API_1G => Http::response(trf1ApiRelacao(1, 300, true)), TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1))]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199', 'autuacao_desde' => $hoje]);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(300)
        ->and($d['relacao_truncada'])->toBeTrue()
        ->and($d['periodos_pendentes'])->toBe([['grau' => 1, 'de' => $hoje, 'ate' => $hoje]])
        ->and(trf1Query(trf1Buscas()[0])['dataAutuacaoInicio'])->toBe($hoje)
        ->and(trf1Query(trf1Buscas()[0])['dataAutuacaoFim'])->toBe(now('America/Sao_Paulo')->addDay()->toDateString());
});

it('orçamento esgotado deixa pendente o acervo antigo, e o 2º grau usa a reserva', function () {
    config(['consultas.providers.trf1_pje.max_buscas' => 3, 'consultas.providers.trf1_pje.buscas_reservadas_2g' => 1]);
    Http::fake([
        TRF1_API_1G => Http::sequence()->push(trf1ApiRelacao(1, 300, true))->push(trf1ApiRelacao(301, 600, true)),
        TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1)),
    ]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(600)->and($d['buscas_realizadas'])->toBe(3)
        ->and($d['periodos_pendentes'])->toBe([['grau' => 1, 'de' => '1960-01-01', 'ate' => now('America/Sao_Paulo')->toDateString()]]);
});

it('chamada que não termina antes do prazo não começa: o 2º grau tem a sua vez e o job não estoura', function () {
    // Medido em 13/11/2026 (INSS desde 11/11): cada busca do 1º grau levou ~85 s, o laço começou
    // uma chamada a poucos segundos do prazo, ela atravessou a reserva e o 2º grau ficou sem busca.
    config(['consultas.providers.trf1_pje.tempo_max_s' => 480, 'consultas.providers.trf1_pje.tempo_reservado_2g_s' => 60,
        'consultas.providers.trf1_pje.timeout' => 90]);
    $provider = new class extends Trf1PjeProvider
    {
        public float $relogio = 1000.0;

        protected function agora(): float
        {
            return $this->relogio;
        }
    };
    Http::fake(function ($request) use ($provider) {
        $provider->relogio += 85;  // cada busca leva 85 s

        return Http::response(str_contains($request->url(), 'pje1g') ? trf1ApiRelacao(1, 300, true) : trf1ApiRelacao(0, -1));
    });

    $r = $provider->consultar('trf1-pje/processos', ['documento' => '29979036000140']);
    $graus = trf1Buscas()->map(fn ($b) => str_contains($b->url(), 'pje1g') ? 1 : 2)->all();

    expect($provider->relogio - 1000.0)->toBeLessThanOrEqual(480.0)
        ->and($graus)->toContain(2)
        ->and($r->raw['data'][0]['periodos_pendentes'][0]['grau'])->toBe(1);
});

it('erro da origem nunca é ausência: três tentativas e pendente, sem texto da origem na mensagem', function () {
    $erro = Http::response(['status' => 'error', 'code' => '500', 'messages' => ['Falha na transação JSESSIONID=abc']], 500);
    Http::fake([
        TRF1_API_1G => Http::sequence()->pushResponse($erro)->pushResponse($erro)->pushResponse($erro),
        TRF1_API_2G => Http::response(trf1ApiRelacao(1, 5)),
    ]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(5)
        ->and(array_values(array_unique(array_column($d['processos'], 'grau'))))->toBe([2])
        ->and($d['periodos_pendentes'][0]['grau'])->toBe(1)
        ->and((string) $r->mensagem)->not->toContain('JSESSIONID');
});

it('1º grau falhando e 2º grau vazio não afirmam ausência: retry', function () {
    Http::fake([TRF1_API_1G => Http::response('erro', 502), TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1))]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);

    expect($r->status)->toBe('retry')->and($r->raw)->toBe([])->and($r->mensagem)->toContain('pesquisa completa')
        ->and(trf1Buscas())->toHaveCount(4);
});

it('nenhuma janela respondida nos dois graus é retry', function () {
    Http::fake(['*' => Http::response('erro', 502)]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);

    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('nenhuma janela')->and(trf1Buscas())->toHaveCount(6);
});

it('vazio declarado pela origem nos dois graus é não encontrado', function () {
    Http::fake([TRF1_API_1G => Http::response(trf1ApiRelacao(0, -1)), TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1))]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '012.345.678-90']);

    expect($r->status)->toBe('nao_encontrado')->and($r->raw['data'][0]['total_encontrado'])->toBe(0)
        ->and(trf1Query(trf1Buscas()[0])['documento'])->toBe('01234567890');
});

it('envelope sem pageInfo, status ok sem lista ou mensagem desconhecida não afirmam nada: retry', function (array $corpo) {
    Http::fake([TRF1_API_1G => Http::response($corpo), TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1))]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '01234567890']);

    expect($r->status)->toBe('retry')->and(trf1Buscas())->toHaveCount(4);
})->with([
    'sem pageInfo' => [['status' => 'ok', 'code' => '200', 'messages' => [], 'result' => []]],
    'result não é lista' => [['status' => 'ok', 'code' => '200', 'messages' => [], 'result' => null, 'pageInfo' => ['count' => 0]]],
    'contagem não fecha' => [array_replace(trf1ApiRelacao(1, 3), ['pageInfo' => ['current' => 1, 'last' => 1, 'size' => 300, 'count' => 5]])],
    'mensagem desconhecida' => [array_replace(trf1ApiRelacao(0, -1), ['messages' => ['Serviço em manutenção']])],
    'captcha religado' => [['status' => 'error', 'code' => '400', 'messages' => ['Por favor, complete a verificação do CAPTCHA.']]],
]);

it('linha da relação: classe, assunto, polos, última movimentação e grau por processo', function () {
    Http::fake([TRF1_API_1G => Http::response(trf1ApiRelacao(0, -1)), TRF1_API_2G => Http::response(trf1ApiRelacao(7, 7))]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);
    $p = $r->raw['data'][0]['processos'][0];

    expect($p['processo'])->toBe('0000007-00.2025.4.01.3600')
        ->and($p['grau'])->toBe(2)->and($p['sistema_origem'])->toBe('PJe')->and($p['identidade_confirmada'])->toBeTrue()
        ->and($p['classe'])->toBe('PROCEDIMENTO COMUM CÍVEL')->and($p['assunto'])->toBe('Tarifa')
        ->and($p['ativo'])->toBe('AUTOR 7')->and($p['passivo'])->toBe('ENERGISA MATO GROSSO e outros (1)')
        ->and($p['partes_rotulos'])->toBe(['ativo', 'passivo'])->and($p)->not->toHaveKey('partes')
        // O token da origem muda a cada busca: não vira link nem dado gravado.
        ->and($p)->not->toHaveKey('url')->and(json_encode($p))->not->toContain('tok7')
        ->and($p['ultimas_movimentacoes'])->toBe([['data' => '14/10/2026 11:51:42', 'movimento' => 'Conclusos para decisão']])
        ->and($p['ultimo_evento_em'])->toBe('2026-10-14 11:51:42')
        ->and($p['movimentacoes_nao_servidas'])->toBeTrue();
});

it('registro sem número CNJ do TRF1 derruba a janela, nunca entra na relação', function () {
    $ruim = trf1ApiRelacao(1, 2);
    $ruim['result'][1]['numeroProcesso'] = '0000002-00.2025.8.11.0041';
    Http::fake([TRF1_API_1G => Http::response($ruim), TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1))]);

    expect(app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199'])->status)->toBe('retry');
});

it('mesmo número nos dois graus: a instância de movimentação mais recente vai por último', function () {
    Http::fake([
        TRF1_API_1G => Http::response(trf1ApiRelacao(7, 7, false, 'Baixa (01/01/2025 10:00:00)')),
        TRF1_API_2G => Http::response(trf1ApiRelacao(7, 7, false, 'Conclusos (01/02/2026 10:00:00)')),
    ]);

    $p = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199'])->raw['data'][0]['processos'];

    expect(array_column($p, 'grau'))->toBe([1, 2])->and(array_unique(array_column($p, 'processo')))->toHaveCount(1);
});

it('vigilância: autuacao_desde é o início da janela', function () {
    Http::fake([TRF1_API_1G => Http::response(trf1ApiRelacao(1, 2)), TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1))]);

    app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199', 'autuacao_desde' => '2026-09-28']);

    expect(trf1Query(trf1Buscas()[0])['dataAutuacaoInicio'])->toBe('2026-09-28');
});

it('ficha aberta na busca por parte quando max_fichas permite', function () {
    config(['consultas.providers.trf1_pje.max_fichas' => 1]);
    Http::fake([TRF1_API_1G => Http::response(trf1ApiRelacao(1, 2)), TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1))]
        + trf1ApiFicha('0000001-00.2025.4.01.3600'));

    $d = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199'])->raw['data'][0];

    expect($d['fichas_truncadas'])->toBe(1)
        ->and(collect($d['processos'])->firstWhere('processo', '0000001-00.2025.4.01.3600')['movimentacoes_nao_servidas'])->toBeFalse()
        ->and(collect($d['processos'])->firstWhere('processo', '0000002-00.2025.4.01.3600')['movimentacoes_nao_servidas'])->toBeTrue();
});

it('número originário do tribunal (.0000) vai direto ao 2º grau e abre a ficha com polos e trilha', function () {
    $n = '1004895-11.2026.4.01.0000';
    Http::fake([TRF1_API_2G => Http::response(trf1ApiProcesso($n)), TRF1_API_1G => Http::response(trf1ApiRelacao(0, -1))] + trf1ApiFicha($n));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['processo' => '10048951120264010000']);
    $p = $r->raw['data'][0]['processos'][0];

    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'])->toHaveCount(1)
        ->and($p['grau'])->toBe(2)->and($p['processo'])->toBe($n)
        ->and($p['classe'])->toBe('AGRAVO DE INSTRUMENTO (202)')->and($p['distribuicao'])->toBe('11/02/2026')
        ->and($p['foro'])->toBe('Tribunal Regional Federal da 1ª Região')
        ->and($p['vara'])->toBe('Gab. 04 - DESEMBARGADORA FEDERAL · 2ª Turma')
        ->and($p['partes_rotulos'])->toBe(['ativo', 'passivo'])->and($p['ativo'])->toBe('UNIÃO FEDERAL (AGRAVANTE)')
        ->and($p['passivo'])->toBe('FULANO DE TAL - CPF: ***.947.028-** (AGRAVADO), ADVOGADA - OAB MT4719-A (ADVOGADO)')
        ->and($p)->not->toHaveKey('partes')->and($p['ultimas_movimentacoes'])->toHaveCount(21)
        ->and($p['ultimas_movimentacoes'][0])->toBe(['data' => '06/04/2026 17:00:00', 'movimento' => 'Movimento 0'])
        ->and($p['total_movimentacoes'])->toBe(21)->and($p['movimentacoes_nao_servidas'])->toBeFalse();
    $buscas = trf1Buscas();
    expect(trf1Query($buscas[0])['numeroProcesso'])->toBe($n)
        ->and($buscas[0]->url())->toStartWith('https://pje2g-consultapublica.trf1.jus.br/')
        // O outro grau também é lido: no monitoramento, a apelação mora no 2º grau com o MESMO número.
        ->and($buscas->last()->url())->toStartWith('https://pje1g-consultapublica.trf1.jus.br/')
        ->and(trf1Query($buscas->last())['numeroProcesso'])->toBe($n);
});

it('coleção da ficha maior que a página é lida até o total declarado', function () {
    config(['consultas.providers.trf1_pje.tamanho_colecao' => 15]);
    $n = '1004895-11.2026.4.01.0000';
    $movs = array_map(fn ($i) => ['movimento' => 'M'.$i, 'dataAtualizacao' => '06/04/2026 17:00:00'], range(1, 28));
    $ficha = trf1ApiFicha($n);
    $ficha['*/v1/processos/*/movimentacoes*'] = Http::sequence()->push(trf1ApiColecao($movs, 0, 15))->push(trf1ApiColecao($movs, 1, 15));
    Http::fake([TRF1_API_2G => Http::response(trf1ApiProcesso($n)), TRF1_API_1G => Http::response(trf1ApiRelacao(0, -1))] + $ficha);

    $p = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['processo' => '10048951120264010000'])->raw['data'][0]['processos'][0];

    expect($p['ultimas_movimentacoes'])->toHaveCount(28)->and(array_column($p['ultimas_movimentacoes'], 'movimento'))->toBe(array_map(fn ($i) => 'M'.$i, range(1, 28)));
});

it('número presente nos dois graus traz as duas instâncias', function () {
    $n = '1002368-87.2025.4.01.3600';
    Http::fake([TRF1_API_1G => Http::response(trf1ApiProcesso($n)), TRF1_API_2G => Http::response(trf1ApiProcesso($n))] + trf1ApiFicha($n));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['processo' => '10023688720254013600']);

    expect($r->status)->toBe('sucesso')
        ->and(array_column($r->raw['data'][0]['processos'], 'grau'))->toEqualCanonicalizing([1, 2])
        ->and(array_unique(array_column($r->raw['data'][0]['processos'], 'processo')))->toBe([$n]);
});

it('número de 1º grau ausente nos dois graus é não encontrado', function () {
    Http::fake([TRF1_API_1G => Http::response(trf1ApiRelacao(0, -1)), TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1))]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['processo' => '10800045020254013400']);

    expect($r->status)->toBe('nao_encontrado')->and(trf1Buscas()[0]->url())->toStartWith('https://pje1g-consultapublica.trf1.jus.br/')
        ->and(trf1Buscas()[1]->url())->toStartWith('https://pje2g-consultapublica.trf1.jus.br/');
});

it('número que a origem não confirma é retry', function () {
    Http::fake([TRF1_API_1G => Http::response(trf1ApiProcesso('1004895-11.2026.4.01.0000'))]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['processo' => '10800045020254013400']);

    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('não confirmou o número')->and(trf1Buscas())->toHaveCount(1);
});

it('ficha cujos dados trazem outro número não é aceita: retry', function () {
    $n = '1004895-11.2026.4.01.0000';
    Http::fake([TRF1_API_2G => Http::response(trf1ApiProcesso($n))] + trf1ApiFicha('9999999-99.2026.4.01.0000'));

    expect(app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['processo' => '10048951120264010000'])->status)->toBe('retry');
});

it('ficha que falha uma vez na busca por número é aberta de novo', function () {
    $n = '1004895-11.2026.4.01.0000';
    $ficha = trf1ApiFicha($n);
    $ficha['*/v1/processos/*/dados*'] = Http::sequence()->push('erro', 502)->pushResponse($ficha['*/v1/processos/*/dados*']);
    Http::fake([TRF1_API_2G => Http::response(trf1ApiProcesso($n)), TRF1_API_1G => Http::response(trf1ApiRelacao(0, -1))] + $ficha);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['processo' => '10048951120264010000']);

    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'][0]['ultimas_movimentacoes'])->toHaveCount(21);
});

it('ficha que não abre na busca por número é retry', function () {
    $n = '1004895-11.2026.4.01.0000';
    Http::fake([TRF1_API_2G => Http::response(trf1ApiProcesso($n)), '*/v1/processos/*/dados*' => Http::response('erro', 502)]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['processo' => '10048951120264010000']);

    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('ficha');
});

it('evidência de cada chamada guarda o JSON da origem', function () {
    Http::fake([TRF1_API_1G => Http::response(trf1ApiRelacao(1, 1)), TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1))]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);

    expect($r->paginas)->toHaveCount(2)
        ->and($r->paginas[0])->toMatchArray(['metodo' => 'GET', 'http' => 200, 'formato' => 'json'])
        ->and($r->paginas[0]['titulo'])->toBe('TRF1 — PJe 1º grau')
        ->and(json_decode($r->paginas[0]['corpo'], true)['pageInfo']['count'])->toBe(1);
});

it('entrada inválida e gate desligado não chamam a origem', function () {
    $p = app(Trf1PjeProvider::class);
    expect($p->consultar('trf1-pje/processos', ['processo' => '123'])->status)->toBe('fatal')
        ->and($p->consultar('trf1-pje/processos', ['processo' => '10341240420268110000'])->status)->toBe('fatal')
        ->and($p->consultar('trf1-pje/processos', [])->status)->toBe('fatal')
        ->and($p->consultar('outro/slug', ['documento' => '03467321000199'])->status)->toBe('fatal');
    config(['consultas.providers.trf1_pje.habilitado' => false]);
    expect($p->consultar('trf1-pje/processos', ['documento' => '03467321000199'])->status)->toBe('fatal');
    Http::assertNothingSent();
});
