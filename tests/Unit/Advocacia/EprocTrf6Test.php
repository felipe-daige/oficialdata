<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Fontes\Advocacia\Trf6EprocProcessosFonte;
use App\Services\Consultas\Providers\EprocProvider;
use Illuminate\Support\Facades\Http;

/**
 * eproc do TRF6 — contrato MEDIDO em 2026-09-02, via proxy BR.
 *
 * As fixtures são o HTML REAL da origem, **em latin-1**, como ela serve. Isso não é detalhe de
 * arquivo: é o insumo do teste mais importante daqui.
 *
 * Cada caso é uma armadilha que custou medição:
 *
 *  1. **O charset apaga dado sem erro.** A origem manda `iso-8859-1`; lido como UTF-8, o
 *     `preg_replace('/\s+/u')` do parser devolve `null` e todo evento acentuado vira string
 *     vazia. Medido: **12 eventos de 79** sobrevivem sem a conversão — e nada estoura.
 *  2. **Captcha errado devolve `200` com o formulário**, e a razão fica escondida num
 *     `<textarea>` invisível. Sem lê-lo, a resposta parece "processo não existe".
 *  3. **O muro de 10 eventos do TJSP não é regra da família.** Aqui o link `&eventos=true`
 *     entrega a trilha inteira, e presumir o contrário entregaria um terço do produto.
 *  4. **`janela_movimentacoes` precisa SUMIR quando a trilha é completa** — a convenção do
 *     produto é a ausência do campo, não um valor novo.
 *  5. **O prefixo do app muda por instalação** (`/eproc`, `/eprocV2`, `/consulta1g`…). Cravar
 *     `/eproc` dá `404` em cinco tribunais que estão de pé.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['trf6_eproc_processos']);
    config()->set('consultas.providers.eproc.portais.trf6.primeiro-grau', [
        'url' => 'https://eproc.test',
        'app' => 'eproc',
        'via_proxy' => false,
    ]);
    config()->set('consultas.providers.eproc.custo_captcha', 0.015);
    config()->set('rpa.proxy.ativo', false);
});

function eprocFixture(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/Eproc/{$nome}.html"));
}

/** A origem responde latin-1 e ANUNCIA latin-1 — reproduzir isso é o ponto. */
function eprocResposta(string $nome, int $status = 200)
{
    return Http::response(eprocFixture($nome), $status, ['Content-Type' => 'text/html; charset=ISO-8859-1']);
}

/**
 * A consulta são TRÊS chamadas na mesma sessão, em ordem fixa: o formulário (de onde sai o
 * captcha), o POST da busca, e o salto do `eventos=true`. Casar por URL não serve — as três batem
 * no mesmo `externo_controlador.php?acao=processo_consulta_publica`.
 */
function eprocSequencia(array $fixtures): void
{
    $seq = Http::fakeSequence();

    foreach ($fixtures as $f) {
        $seq->pushResponse(is_array($f) ? eprocResposta($f[0], $f[1]) : eprocResposta($f));
    }
}

function eprocSolver(string $texto = 'tnaa'): TwoCaptcha
{
    $m = Mockery::mock(TwoCaptcha::class);
    $m->shouldReceive('resolverImagem')->andReturn($texto);

    return $m;
}

// ------------------------------------------------------------------ charset

it('converte o latin-1 da origem e NÃO perde evento acentuado', function () {
    eprocSequencia(['trf6_formulario', 'trf6_ficha_10_eventos', 'trf6_ficha_completa']);

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800']);

    $movs = $r->raw['data'][0]['processos'][0]['ultimas_movimentacoes'];

    // 🔴 O número que prova a conversão. Sem ela sobram 12: só os eventos sem acento passam pelo
    // `/u` do parser, e os outros 67 viram string vazia e são descartados em silêncio.
    expect($movs)->toHaveCount(79);

    $texto = implode(' ', array_column($movs, 'movimento'));
    expect($texto)->toContain('Diário')
        ->and($texto)->toContain('citação');
});

// ------------------------------------------------------------------ trilha completa

it('segue o link de todos os eventos e traz a trilha inteira, não os 10 da primeira tela', function () {
    eprocSequencia(['trf6_formulario', 'trf6_ficha_10_eventos', 'trf6_ficha_completa']);

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800']);

    $p = $r->raw['data'][0]['processos'][0];

    expect($p['ultimas_movimentacoes'])->toHaveCount(79)
        ->and($p['eventos_janela'])->toMatchArray(['menor' => 1, 'maior' => 79, 'total' => 79]);
});

it('apaga a declaração de janela quando a trilha começa no evento 1', function () {
    eprocSequencia(['trf6_formulario', 'trf6_ficha_10_eventos', 'trf6_ficha_completa']);

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800']);

    // A convenção do produto é a AUSÊNCIA (ver `Processo::extras` e `LinhaDoTempoProcesso`):
    // "sem declaração" já significa completa. Manter `ultimos_10_eventos_publicos` aqui faria a
    // linha do tempo desenhar horizonte em trilha inteira.
    expect($r->raw['data'][0]['processos'][0])->not->toHaveKey('janela_movimentacoes');
});

it('MANTÉM a janela declarada quando só veio a primeira tela', function () {
    // O segundo salto falha: a origem devolve erro no `eventos=true`. A ficha rasa ainda vale,
    // mas mentir que ela é completa é o que não pode acontecer.
    Http::fakeSequence()
        ->pushResponse(eprocResposta('trf6_formulario'))
        ->pushResponse(eprocResposta('trf6_ficha_10_eventos'))
        ->pushResponse(Http::response('erro', 500));

    $p = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800'])
        ->raw['data'][0]['processos'][0];

    expect($p['janela_movimentacoes'])->toBe('ultimos_10_eventos_publicos')
        ->and(count($p['ultimas_movimentacoes']))->toBeLessThan(79);
});

// ------------------------------------------------------------------ captcha

it('lê o erro que a origem esconde no textarea e devolve retry, nunca nada consta', function () {
    eprocSequencia(['trf6_formulario', 'trf6_captcha_incorreto']);

    $r = (new EprocProvider(solver: eprocSolver('errado')))
        ->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800']);

    // 🔴 `nao_encontrado` aqui apagaria do acervo do cliente um processo que existe. O captcha é
    // problema NOSSO, e a próxima varredura tenta de novo.
    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('captcha');
});

it('não chuta consulta quando o solver falha', function () {
    Http::fake(['*' => eprocResposta('trf6_formulario')]);

    $m = Mockery::mock(TwoCaptcha::class);
    $m->shouldReceive('resolverImagem')->andReturn(null);

    $r = (new EprocProvider(solver: $m))->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800']);

    expect($r->status)->toBe('retry');
    // Só o formulário foi buscado: postar sem token gastaria uma chamada para receber a mesma
    // resposta de captcha errado, indistinguível de ausência.
    Http::assertSentCount(1);
});

// ------------------------------------------------------------------ relação por documento

it('lê a relação por CNPJ com o número e o endereço da ficha', function () {
    eprocSequencia(['trf6_formulario', 'trf6_relacao_por_cnpj']);

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['documento' => '02558157000162']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(61)
        ->and($r->raw['data'][0]['processos'][0]['processo'])->toMatch('/^\d{7}-\d{2}\.\d{4}\.4\.06\.\d{4}$/');
});

it('manda CPF ou CNPJ conforme o tamanho do documento', function () {
    eprocSequencia(['trf6_formulario', 'trf6_relacao_por_cnpj']);

    (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['documento' => '12345678901']);

    // Sem o rádio a origem devolve a relação do tipo errado, ou nada.
    Http::assertSent(fn ($r) => $r->method() !== 'POST' || ($r->data()['rdoTipo'] ?? null) === 'CPF');
});

// ------------------------------------------------------------------ caminho e custo

it('usa o prefixo de app que a config declara, e não o /eproc presumido', function () {
    config()->set('consultas.providers.eproc.portais.trf6.primeiro-grau.app', 'eprocV2');
    eprocSequencia(['trf6_formulario', 'trf6_ficha_10_eventos', 'trf6_ficha_completa']);

    (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800']);

    Http::assertSent(fn ($r) => str_contains($r->url(), '/eprocV2/externo_controlador.php'));
});

it('declara o custo do captcha mesmo quando não acha nada', function () {
    eprocSequencia(['trf6_formulario', 'trf6_formulario']);

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['documento' => '02558157000162']);

    // O token foi comprado do mesmo jeito. Declarar zero faria a fatura do 2Captcha não bater
    // com o que o produto registra ter gastado.
    expect($r->price)->toBe(0.015);
});

// ------------------------------------------------------------------ contrato da fonte

it('a fonte declara custo e roteia o TRF6 pelo eproc, com a PJe atrás', function () {
    $f = new Trf6EprocProcessosFonte;

    expect($f->provider())->toBe('eproc')
        ->and($f->slug())->toBe('eproc/trf6/primeiro-grau')
        ->and($f->tribunaisAtendidos())->toBe(['4.06'])
        // Só 1º grau: o `eproc2g` responde formulário, mas nenhum processo foi consultado nele.
        ->and($f->grausAtendidos())->toBe([1])
        // Única fonte processual de robô próprio que custa do nosso caixa.
        ->and($f->custoCreditos())->toBe(0.015)
        ->and($f->pronta())->toBeTrue();

    expect(app(\App\Services\Monitoramento\TribunalRouter::class)->fonteDoDestino('4.06', 1)?->chave())
        ->toBe('trf6_eproc_processos');
});
