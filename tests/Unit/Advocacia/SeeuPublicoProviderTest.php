<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Fontes\Advocacia\CnjSeeuProcessosFonte;
use App\Services\Consultas\Providers\SeeuPublicoProvider;
use App\Services\Consultas\Seeu\SeeuPublicoParser;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Seeu\PublicoSintetico as F;

beforeEach(function () {
    config(['consultas.providers.seeu_publico.habilitado' => true, 'consultas.cnj_seeu_provider' => 'seeu_publico',
        'rpa.proxy_residencial' => ['ativo' => true, 'host' => 'proxy.test', 'porta' => 12321, 'usuario' => 'u', 'senha' => 's'],
        'egresso.sobrepor' => '']);
    Http::preventStrayRequests();
});

it('entrega ficha e AJAX ao acervo sem tokens no comprovante', function () {
    Http::fakeSequence()->push(F::formulario())->push(F::ficha())->push(F::movimentos());
    $solver = Mockery::mock(CapSolver::class);
    $solver->shouldNotReceive('resolverAwsWaf');
    $fonte = new CnjSeeuProcessosFonte;
    $r = (new SeeuPublicoProvider(new SeeuPublicoParser, $solver))->consultar($fonte->slug(), $fonte->params(['processo' => '0041994-04.2018.8.09.0017']));
    $f = $fonte->registrosDe($r->raw)[0];
    expect($r->status)->toBe('sucesso')->and($r->billable)->toBeFalse()->and($r->origemRespondeu)->toBeTrue()
        ->and($r->paginas)->toHaveCount(2)->and($f['partes']['Executado'][0]['nome'])->toBe('Parte Sintética')
        ->and($fonte->movimentacoesDe($f))->toHaveCount(1)->and($fonte->movimentacoesDe($f)[0]['data'])->toBe('2026-08-03')
        ->and($fonte->dadosProcessoDe($f)['vara'])->toBe('Vara de Execução Penal')
        ->and($fonte->tribunaisAtendidos())->toBe([]);
    foreach ($r->paginas as $p) {
        expect($p['html'])->not->toContain('tokenSecreto', '_tj=', '<script', '<input')
            ->and(hash('sha256', $p['html']))->toBe($p['sha256']);
    }
    $reqs = Http::recorded();
    expect($reqs[1][0]['numeroProcesso'])->toBe('0041994-04.2018.8.09.0017')
        ->and($reqs[2][0]['dummy'])->toBe('true')->and($reqs[2][0]->header('Referer')[0])->toBe($reqs[1][0]->url());
    Http::assertSentCount(3);
});

it('resolve WAF uma vez com o egresso da própria sessão', function () {
    Http::fakeSequence()->push('Human Verification', 405)->push(F::formulario())->push(F::ficha())->push(F::movimentos());
    $solver = Mockery::mock(CapSolver::class);
    $solver->shouldReceive('resolverAwsWaf')->once()->with(Mockery::type('string'),
        Mockery::on(fn ($p) => $p['host'] === 'proxy.test' && str_contains($p['senha'], '_session-')))->andReturn('waf-token');
    $r = (new SeeuPublicoProvider(new SeeuPublicoParser, $solver))->consultar('', ['numero_processo' => '00419940420188090017']);
    expect($r->status)->toBe('sucesso');
    Http::assertSentCount(4);
});

it('recusa HTTP200 sem atos e não entrega acervo parcial ou negativa', function (string $resposta) {
    Http::fakeSequence()->push(F::formulario())->push(F::ficha())->push($resposta);
    $r = app(SeeuPublicoProvider::class)->consultar('', ['numero_processo' => '0041994-04.2018.8.09.0017']);
    expect($r->status)->toBe('retry')->and($r->raw)->toBe([])->and($r->paginas)->toBe([]);
})->with(['<h1>Acesso negado</h1>', '<form>Login</form>', '<table id="idTableMovimentacoesmov1Grau1"><tbody></tbody></table>']);

it('interrompe antes do AJAX quando CNJ ou sigilo divergem', function (string $ficha) {
    Http::fakeSequence()->push(F::formulario())->push($ficha);
    $r = app(SeeuPublicoProvider::class)->consultar('', ['numero_processo' => '0041994-04.2018.8.09.0017']);
    expect($r->status)->toBe('retry')->and($r->raw)->toBe([]);
    Http::assertSentCount(2);
})->with([
    'outro CNJ' => fn () => str_replace('0041994-04', '7000164-10', F::ficha()),
    'restrito' => fn () => str_replace('Público', 'Segredo de Justiça', F::ficha()),
]);

it('não envia formulário fora do host oficial da sessão', function () {
    Http::fakeSequence()->push(str_replace('/seeu/processo/consultaPublica.do?_tj=abc', 'https://outro.test/seeu/processo/consultaPublica.do', F::formulario()));
    $r = app(SeeuPublicoProvider::class)->consultar('', ['numero_processo' => '0041994-04.2018.8.09.0017']);
    expect($r->status)->toBe('retry');
    Http::assertSentCount(1);
});

it('mantém gates e recusa busca documental não homologada no caminho público', function () {
    $f = new CnjSeeuProcessosFonte;
    config(['advocacia.fontes_publicas_liberadas' => ['cnj_seeu_processos'], 'advocacia.fontes_sensiveis.cnj_seeu_processos' => false]);
    expect($f->pronta())->toBeFalse()->and($f->aceitaBuscaPorDocumento())->toBeFalse()
        ->and($f->aceitaNumeroProcesso())->toBeTrue()->and($f->aplicavelPara(['documento' => '52998224725']))->toBeFalse();
    config(['advocacia.fontes_sensiveis.cnj_seeu_processos' => true, 'consultas.infosimples_ativo' => false]);
    expect($f->pronta())->toBeTrue();
    config(['egresso.sobrepor' => 'seeu_publico=direto']);
    expect($f->pronta())->toBeFalse();
    $r = app(SeeuPublicoProvider::class)->consultar('', $f->params(['documento' => '52998224725']));
    expect($r->status)->toBe('erro_participante');
    Http::assertNothingSent();
});

it('preserva acentos apesar da meta WinAnsi e rejeita atos duplicados', function () {
    $p = new SeeuPublicoParser;
    expect($p->ficha(F::ficha(), '0041994-04.2018.8.09.0017')['classe_processual'])->toBe('386 - Execução da Pena');
    expect(fn () => $p->movimentacoes(str_replace('<td>1</td>', '<td>2</td>', F::movimentos())))->toThrow(UnexpectedValueException::class);
});

it('não aceita bloco parcial de AJAX como trilha integral', function () {
    $p = new SeeuPublicoParser;
    $html = str_replace('<td>2</td>', '<td>3</td>', F::movimentos());
    expect(fn () => $p->movimentacoes($html))->toThrow(UnexpectedValueException::class);
});
