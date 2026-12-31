<?php

use App\Services\Consultas\Fontes\CndFederalDiretaFonte;
use App\Services\Consultas\Rfb\CertidoesFila;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Storage;

/**
 * CND Federal é UMA fonte para quem compra e DOIS caminhos de execução: o provedor (InfoSimples,
 * R$ 0,30, segundos) e a emissão direta na Receita por robô próprio (R$ 0, dezenas de minutos).
 *
 * 🔴 **O que estes testes protegem é a CONFIANÇA NO VEREDITO, não dinheiro.** A porta da Receita é
 * probabilística — o hCaptcha decide por pontuação de risco — e um robô que não entrou não sabe
 * nada sobre o contribuinte. Se "não passei no captcha" virar "Positiva", a plataforma acusa de
 * dívida todo alvo consultado num dia ruim. É exatamente o bug do `certidao_tcu` (2026-07-29), e
 * por isso o primeiro teste aqui é o do veredito.
 *
 * Contrato e medições: docs/provedores/receita-federal/cnd-federal.md
 */
it('🔴 sem PDF devolve INDETERMINADO, nunca Positiva', function () {
    $fonte = new CndFederalDiretaFonte;

    // É a resposta real do robô quando esgota o teto sem passar no captcha.
    $bloco = $fonte->normalizar(['tentativas' => 40, 'codigo' => '023'])['cnd_federal_direta'];

    expect($bloco['status'])->toBe('INDETERMINADO');
});

it('com PDF lê o veredito da própria certidão', function () {
    $fonte = new CndFederalDiretaFonte;

    $negativa = $fonte->normalizar([
        'pdf' => base64_encode('%PDF-1.4 certidao'),
        'tipo' => 'Negativa',
        'certidao_codigo' => '4D40.4351.2FF1.AD1C',
    ])['cnd_federal_direta'];

    $positiva = $fonte->normalizar([
        'pdf' => base64_encode('%PDF-1.4 certidao'),
        'tipo' => 'Positiva',
    ])['cnd_federal_direta'];

    expect($negativa['status'])->toBe('Negativa')
        ->and($negativa['certidao_codigo'])->toBe('4D40.4351.2FF1.AD1C')
        ->and($positiva['status'])->toBe('Positiva');
});

it('não se anuncia pronta sem liberação explícita — a paga entrega e esta é lenta', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new CndFederalDiretaFonte)->pronta())->toBeFalse();
});

it('mesmo liberada, fica indisponível com o atendente das certidões parado', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_federal_direta']);

    $fila = Mockery::mock(CertidoesFila::class);
    $fila->shouldReceive('atendenteVivo')->andReturnFalse();

    expect((new CndFederalDiretaFonte($fila))->pronta())->toBeFalse();
});

it('exige data de nascimento para CPF, e não para CNPJ', function () {
    $fonte = new CndFederalDiretaFonte;

    expect($fonte->aplicavelPara(['documento' => '63112970000107']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '12345678901']))->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '12345678901', 'data_nascimento' => '1980-01-01']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '']))->toBeFalse();
});

/**
 * 🔴 O preço é do PRODUTO, não do caminho.
 *
 * O cliente compra "CND Federal", recebe a mesma certidão com o mesmo código de autenticidade, e
 * não escolhe (nem sabe) se ela saiu do provedor ou do nosso robô. A versão anterior devolvia
 * `0.0` aqui, confundindo "não temos custo" com "não cobramos": ligar o caminho direto daria a
 * fonte de graça para TODO MUNDO, inclusive o plano de entrada, e a receita sumiria junto com o
 * custo — o ganho do robô é margem, não desconto.
 *
 * Gratuidade é decisão comercial e mora em `capabilities.fontes_inclusas` (Corporativo).
 */
it('🔴 cobra o mesmo que a fonte paga — o preço é do produto, não do caminho', function () {
    config()->set('consultas.fontes.cnd_federal', 0.40);
    config()->set('consultas.fontes.cnd_federal_direta', 0.40);

    expect((new CndFederalDiretaFonte)->custoCreditos())
        ->toBe((float) config('consultas.fontes.cnd_federal'));
});

it('manda para o robô o documento limpo e o teto de tentativas', function () {
    config()->set('rpa.cnd_federal.teto_tentativas', 6);
    $fonte = new CndFederalDiretaFonte;

    expect($fonte->params(['documento' => '63.112.970/0001-07']))
        ->toBe(['ni' => '63112970000107', 'tipo' => 'PJ', 'teto' => 6]);

    expect($fonte->params(['documento' => '123.456.789-01', 'data_nascimento' => '1980-01-01']))
        ->toBe(['ni' => '12345678901', 'tipo' => 'PF', 'nascimento' => '1980-01-01', 'teto' => 6]);
});

/**
 * 🔴 O orçamento de relógio nasce no `RpaClient`, junto do timeout do HTTP — não em `params()`.
 *
 * Dois donos do mesmo número divergem. E se o relógio do cliente vencer antes de o robô devolver, a
 * fonte cai em `retry` SEM código da origem — indistinguível de recusa de captcha, que é o buraco
 * exato que prendeu o lote 555 em ciclos de 10 minutos. Por isso a folga é obrigatória.
 */
it('manda ao robô um orçamento de relógio menor que o timeout da chamada', function () {
    config()->set('rpa.cnd_federal.timeout', 540);
    config()->set('rpa.base_url', 'http://rpa.teste');
    config()->set('rpa.token', 'tok');

    Illuminate\Support\Facades\Http::fake([
        '*/cnd-federal/emitir' => Illuminate\Support\Facades\Http::response(['estado' => 'FALHA']),
    ]);

    (new App\Services\Rpa\RpaClient)->cndFederalEmitir('63112970000107', 'PJ', null, 3);

    Illuminate\Support\Facades\Http::assertSent(function ($req) {
        return $req['orcamento_ms'] === 510000 && $req['orcamento_ms'] < 540 * 1000;
    });
});

/**
 * 🔴 A folga é PROPORCIONAL — 30 s fixos comiam o orçamento de 20 s inteiro.
 *
 * Com o orçamento do cliente em 20 s (o padrão desde 2026-09-04), a folga fixa de 30 s levava
 * `$timeout - 30` a um número negativo e o `max(...)` devolvia o piso: o robô recebia um orçamento
 * MAIOR que o timeout do HTTP e a trava de relógio virava enfeite. Um quarto do total mantém a
 * folga em 30 s no antigo 540 (o caso acima) e em 5 s aqui.
 */
it('encolhe a folga junto com o orçamento, em vez de estourá-lo', function () {
    config()->set('rpa.cnd_federal.timeout', 20);
    config()->set('rpa.base_url', 'http://rpa.teste');
    config()->set('rpa.token', 'tok');

    Illuminate\Support\Facades\Http::fake([
        '*/cnd-federal/emitir' => Illuminate\Support\Facades\Http::response(['estado' => 'FALHA']),
    ]);

    (new App\Services\Rpa\RpaClient)->cndFederalEmitir('63112970000107', 'PJ', null, 3);

    Illuminate\Support\Facades\Http::assertSent(function ($req) {
        return $req['orcamento_ms'] === 15000 && $req['orcamento_ms'] < 20 * 1000;
    });
});

/**
 * 🔴 O teto de tentativas tem de CABER no timeout da chamada, e por isso ele vem da config junto
 * com o timeout — não de uma constante.
 *
 * Cada volta custa ~25 s de trabalho mais 40–160 s de espera. Com o teto cravado em 40 e o timeout
 * padrão de 180 s (medido em 2026-09-03), a chamada morria no meio e a fonte devolvia `retry` por
 * relógio NOSSO, não por recusa da Receita — um falso negativo que parece problema da origem.
 * Tentativa que não cabe no timeout não acontece: só faz a fonte demorar mais para desistir.
 */
it('🔴 o teto acompanha a config, para caber no timeout da chamada', function () {
    config()->set('rpa.cnd_federal.teto_tentativas', 3);

    expect((new CndFederalDiretaFonte)->params(['documento' => '63112970000107'])['teto'])->toBe(3);
});

it('o comprovante sobe em base64 para o job arquivar, e some do bloco quando não há PDF', function () {
    $fonte = new CndFederalDiretaFonte;

    $com = $fonte->normalizar(['pdf' => base64_encode('%PDF-1.4'), 'tipo' => 'Negativa'])['cnd_federal_direta'];
    $sem = $fonte->normalizar(['tentativas' => 40])['cnd_federal_direta'];

    expect($com)->toHaveKey('comprovante_bytes_base64')
        ->and($sem)->not->toHaveKey('comprovante_bytes_base64');
});

/**
 * 🔴 A RFB usa TRÊS valores, não dois, e o do meio é o que se perde primeiro.
 *
 * "Positiva com efeitos de negativa" é débito com exigibilidade suspensa (parcelado, garantido,
 * discutido em juízo): o contribuinte DEVE, e a certidão só produz os efeitos da negativa. A versão
 * anterior do `veredito()` fazia `=== 'Positiva' ? 'Positiva' : 'Negativa'` e mandava esse caso para
 * "Negativa" — um parecer de due diligence sairia dizendo que está tudo limpo.
 */
it('🔴 preserva "Positiva com efeitos de negativa" — não colapsa em Negativa', function () {
    $bloco = (new CndFederalDiretaFonte)->normalizar([
        'pdf' => base64_encode('%PDF-1.4 certidao'),
        'tipo' => 'Positiva com efeitos de negativa',
        'certidao_codigo' => '1388.1833.3C22.9036',
    ])['cnd_federal_direta'];

    expect($bloco['status'])->toBe('Positiva com efeitos de negativa');
});

/**
 * `SemDireitoCertidao` é o `611` da InfoSimples com outro nome: a origem diz que os DADOS DELA são
 * insuficientes para emitir pela Internet. Medido em 2026-09-03 num CNPJ que tinha certidão válida
 * publicada e mesmo assim teve a emissão online recusada — ou seja, não diz nada sobre débito.
 */
it('🔴 SemDireitoCertidao é INDETERMINADO, e preserva a mensagem da origem', function () {
    $bloco = (new CndFederalDiretaFonte)->normalizar([
        'mensagem' => 'As informações disponíveis na Receita Federal e na PGFN sobre o contribuinte são insuficientes para emitir a certidão pela Internet.',
    ], 'indeterminado')['cnd_federal_direta'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['mensagem'])->toContain('insuficientes');
});

/**
 * `segunda-via` (a certidão já existia na Receita) × `emissao` (criamos uma nova). Só o segundo gera
 * documento novo do lado deles, e a trilha precisa distinguir os dois.
 */
it('guarda por qual via a certidão veio', function () {
    $bloco = (new CndFederalDiretaFonte)->normalizar([
        'pdf' => base64_encode('%PDF-1.4 certidao'),
        'tipo' => 'Negativa',
        'via' => 'segunda-via',
        'nome' => 'BANCO BRADESCO S.A.',
        'situacao' => 'Válida',
    ])['cnd_federal_direta'];

    expect($bloco['via'])->toBe('segunda-via')
        ->and($bloco['nome'])->toBe('BANCO BRADESCO S.A.')
        ->and($bloco['situacao'])->toBe('Válida');
});

/**
 * 🔴 Atendente parado tem de DESLIGAR a fonte, não pendurar a consulta.
 *
 * Desde 22/12/2026 a CND direta sai pela fila do atendente do CIB (o Chrome logado no portal da
 * Receita). Sem batimento recente em `rpa/rfb-certidoes/status.json`, a fonte some e a
 * `CndFederalFonte` do provedor atende como sempre: perde-se a economia, não a certidão.
 */
it('🔴 atendente sem batimento desliga a fonte e a paga volta a atender', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_federal_direta']);
    Storage::fake('local');
    Storage::disk('local')->put('rpa/rfb-certidoes/status.json', json_encode(['ts' => now()->subMinutes(5)->toIso8601String()]));

    expect((new CndFederalDiretaFonte)->pronta())->toBeFalse();

    $resolver = new \App\Services\Consultas\CaminhoDiretoResolver(federal: new CndFederalDiretaFonte);

    expect($resolver->efetiva(new \App\Services\Consultas\Fontes\CndFederalFonte, ['documento' => '60746948000112'])->chave())
        ->toBe('cnd_federal');
});

it('atendente com batimento recente mantém a fonte de pé e o resolver troca pela direta', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_federal_direta']);
    Storage::fake('local');
    Storage::disk('local')->put('rpa/rfb-certidoes/status.json', json_encode(['ts' => now()->subSeconds(20)->toIso8601String()]));

    expect((new CndFederalDiretaFonte)->pronta())->toBeTrue();

    $resolver = new \App\Services\Consultas\CaminhoDiretoResolver(federal: new CndFederalDiretaFonte);

    expect($resolver->efetiva(new \App\Services\Consultas\Fontes\CndFederalFonte, ['documento' => '60746948000112'])->chave())
        ->toBe('cnd_federal_direta');
});

/**
 * 🔴 Certidão vinda do FALLBACK pago não pode sair como indeterminada.
 *
 * O robô entrega `pdf` (bytes); a InfoSimples entrega `comprovante` (URL do `site_receipt`) e nunca
 * `pdf`. Testar só `pdf` fazia toda certidão do fallback virar INDETERMINADO — medido no lote 562
 * (2026-09-04): a CND do BANCO BRADESCO veio com número `A977.1A8D.2C38.8719` e validade
 * 03/11/2026, e o card dizia "indeterminada". Certidão real marcada como sem resposta é pior que
 * erro: o cliente pagou, recebeu o documento e a tela nega que ele exista.
 */
it('🔴 certidão do fallback pago tem veredito, não INDETERMINADO', function (array $prova) {
    $bloco = (new CndFederalDiretaFonte)->normalizar($prova + [
        'tipo' => 'Positiva com efeitos de negativa',
        'nome' => 'BANCO BRADESCO S.A.',
        'via' => 'infosimples',
    ])['cnd_federal_direta'];

    expect($bloco['status'])->toBe('Positiva com efeitos de negativa');
})->with([
    'bytes do robô' => [['pdf' => 'JVBERi0=']],
    'URL da paga' => [['comprovante' => 'https://exemplo/cnd.pdf']],
    'só o número da certidão' => [['certidao_codigo' => 'A977.1A8D.2C38.8719']],
]);

/** Sem NENHUMA prova de documento, aí sim é indeterminado — a regra original continua de pé. */
it('sem documento nenhum continua INDETERMINADO', function () {
    $bloco = (new CndFederalDiretaFonte)->normalizar(['tentativas' => 3, 'codigo' => '023'])['cnd_federal_direta'];

    expect($bloco['status'])->toBe('INDETERMINADO');
});
