<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Inbox\CodigoVerificacaoTjmg;
use App\Services\Consultas\Providers\RpaTjmgProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Http;

/**
 * O guarda de natureza do TJMG — a lição da solicitação `202608280035508046`.
 *
 * Em 2026-08-28 pediu-se `natureza=CRIMINAL` e o tribunal liberou uma **"CERTIDÃO CÍVEL NEGATIVA"**.
 * Isso é pior que uma fonte quebrada: ela não falhava, **entregava**. O `vereditoDoTexto` leria
 * aquele "NEGATIVA" como ficha criminal limpa, dentro de um parecer de due diligence.
 *
 * O que estes casos prendem:
 *
 *  1. Documento de natureza diferente da pedida **não é entregue** — vira `fatal`, o valor volta, e
 *     o `documento` some da resposta (avisar ao lado deixaria o arquivo virar veredito mesmo assim).
 *  2. Documento da natureza CERTA passa direto — o guarda não pode estorvar a cível, que vende.
 *  3. Texto que não afirma natureza nenhuma **não** vira falha: conservador nos dois sentidos.
 *  4. O número da solicitação sobrevive ao guarda — é o único fio que leva ao documento no tribunal.
 */
beforeEach(function () {
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.token', 'token-de-teste');
    config()->set('rpa.tjmg.permitir_protocolo', true);
    config()->set('rpa.tjmg.captcha.sitekey', 'sitekey');
    config()->set('rpa.tjmg.captcha.pagina_andamento', 'https://rupe.tjmg.jus.br/andamento');

    // O e-mail e o captcha são de outra frente: aqui eles sempre respondem, para o teste falar só
    // sobre a natureza do que voltou.
    $inbox = Mockery::mock(CodigoVerificacaoTjmg::class);
    $inbox->shouldReceive('codigos')->andReturn([]);
    $inbox->shouldReceive('esperar')->andReturn('1234-5678-9012-3456-7890');
    app()->instance(CodigoVerificacaoTjmg::class, $inbox);

    $captcha = Mockery::mock(CapSolver::class);
    $captcha->shouldReceive('resolverRecaptchaV3')->andReturn('token-do-captcha');
    app()->instance(CapSolver::class, $captcha);
});

/** Os três saltos do fluxo, com o texto da tela de andamento como única variável. */
function fakeTjmg(string $textoAndamento, bool $liberada = true): void
{
    Http::fake([
        'rpa:3000/tjmg/certidao/iniciar' => Http::response(['estado' => 'SUCESSO', 'sessao' => 'sessao-1']),
        'rpa:3000/tjmg/certidao/confirmar' => Http::response([
            'estado' => 'SUCESSO',
            'numeroSolicitacao' => '202608280035508046',
            'escolhasEnviadas' => ['natureza' => 'CRIMINAL'],
        ]),
        'rpa:3000/tjmg/certidao/andamento' => Http::response([
            'estado' => 'SUCESSO',
            'liberada' => $liberada,
            'texto' => $textoAndamento,
            'validaAte' => '25/11/2026',
            'documento' => ['baixado' => true, 'caminho' => '/tmp/c.pdf', 'nomeArquivo' => 'CERTIDAO_NORMAL_1.pdf'],
        ]),
    ]);
}

/** @return array<string, mixed> */
function consultarTjmg(string $natureza): array
{
    $r = (new RpaTjmgProvider(new RpaClient, app(CapSolver::class)))->consultar('tjmg/certidao', [
        'natureza' => $natureza,
        'documento' => '11144477735',
        'nome' => 'FULANO DE TAL',
        'comarca_id' => 30,
    ]);

    return ['status' => $r->status, 'dados' => $r->raw];
}

it('certidao civel para um pedido criminal nao e entregue e o valor volta', function () {
    fakeTjmg('Situação: Liberada. CERTIDÃO CÍVEL NEGATIVA. Válida até 25/11/2026');

    $r = consultarTjmg('CRIMINAL');

    expect($r['status'])->toBe('fatal')
        ->and($r['dados']['codigo'])->toBe('TJMG_NATUREZA_DIVERGENTE')
        // O número sobrevive: é o único fio que leva ao documento que ficou no tribunal.
        ->and($r['dados']['numero_solicitacao'])->toBe('202608280035508046')
        // O documento NÃO viaja: com ele na resposta, `blocoCertidao` o arquivaria assim mesmo.
        ->and($r['dados'])->not->toHaveKey('documento');
});

it('certidao criminal para um pedido criminal passa', function () {
    fakeTjmg('Situação: Liberada. CERTIDÃO CRIMINAL NEGATIVA. Válida até 25/11/2026');

    $r = consultarTjmg('CRIMINAL');

    expect($r['status'])->toBe('sucesso')
        ->and($r['dados']['liberada'])->toBeTrue();
});

it('a civel segue passando — o guarda nao estorva a fonte que vende', function () {
    fakeTjmg('Situação: Liberada. CERTIDÃO CÍVEL NEGATIVA. Válida até 25/11/2026');

    expect(consultarTjmg('CIVEL')['status'])->toBe('sucesso');
});

it('texto que nao afirma natureza nenhuma nao vira falha', function () {
    fakeTjmg('Situação: Liberada. Válida em 28/08/2026. Válida até 26/11/2026');

    expect(consultarTjmg('CRIMINAL')['status'])->toBe('sucesso');
});

it('pedido protocolado e ainda nao liberado nao passa pelo guarda', function () {
    fakeTjmg('Situação: Em análise', liberada: false);

    $r = consultarTjmg('CRIMINAL');

    expect($r['status'])->toBe('sucesso')
        ->and($r['dados']['liberada'])->toBeFalse();
});

/**
 * 🔴 O veredito e a natureza moram DENTRO do PDF.
 *
 * Medido no pedido criminal real `202608280035512616` (2026-08-28): a tela de andamento traz
 * situação, validade e solicitante — e mais nada. Nem "NEGATIVA", nem a natureza, nem o Código de
 * Autenticação. Enquanto o Laravel lia só a tela, uma certidão limpa saía `Indeterminada` e o guarda
 * de natureza era decorativo: nunca teria como acusar divergência nenhuma.
 */
it('a natureza sai do titulo do PDF, que e onde ela existe', function () {
    Http::fake([
        'rpa:3000/tjmg/certidao/iniciar' => Http::response(['estado' => 'SUCESSO', 'sessao' => 's']),
        'rpa:3000/tjmg/certidao/confirmar' => Http::response(['estado' => 'SUCESSO', 'numeroSolicitacao' => '202608280035512616']),
        'rpa:3000/tjmg/certidao/andamento' => Http::response([
            'estado' => 'SUCESSO',
            'liberada' => true,
            // A tela real, na íntegra do que importa: não fala de natureza em lugar nenhum.
            'texto' => 'Solicitação de certidão de número 202608280035512616 Certidão liberada em 28/08/26 11:03 '
                .'Situação: Liberada em 28/08/2026. Válida até 26/11/2026',
            'documento' => [
                'baixado' => true,
                'nomeArquivo' => 'CERTIDAO_NORMAL_35512616.pdf',
                'titulo' => 'CERTIDÃO CÍVEL NEGATIVA',
                'texto' => 'CERTIFICO que, revendo os registros de distribuição de ação de NATUREZA CÍVEL…',
            ],
        ]),
    ]);

    // Pediu criminal, o PDF diz cível: reprova, mesmo com a tela em silêncio sobre a natureza.
    expect(consultarTjmg('CRIMINAL')['status'])->toBe('fatal');
});

it('o titulo real da criminal nao e "CERTIDAO CRIMINAL NEGATIVA"', function () {
    Http::fake([
        'rpa:3000/tjmg/certidao/iniciar' => Http::response(['estado' => 'SUCESSO', 'sessao' => 's']),
        'rpa:3000/tjmg/certidao/confirmar' => Http::response(['estado' => 'SUCESSO', 'numeroSolicitacao' => '202608280035512616']),
        'rpa:3000/tjmg/certidao/andamento' => Http::response([
            'estado' => 'SUCESSO',
            'liberada' => true,
            'texto' => 'Situação: Liberada em 28/08/2026.',
            'documento' => [
                'baixado' => true,
                'nomeArquivo' => 'CERTIDAO_NORMAL_35512616.pdf',
                // A grafia MEDIDA no PDF real. Casar pela frase inteira "CERTIDÃO CRIMINAL NEGATIVA"
                // reprovaria a entrega certa — o "E DE EXECUÇÃO PENAL" fica no meio.
                'titulo' => 'CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA',
                'texto' => 'registros de distribuição de ação de NATUREZA PENAL nesta comarca',
            ],
        ]),
    ]);

    expect(consultarTjmg('CRIMINAL')['status'])->toBe('sucesso');
});

it('o veredito e o codigo de autenticacao saem do PDF, nao da tela', function () {
    $bloco = (new App\Services\Consultas\Fontes\Advocacia\CertidaoTjmgCriminalFonte)->normalizar([
        'status_consulta' => 'sucesso',
        'numero_solicitacao' => '202608280035512616',
        'liberada' => true,
        'valida_ate' => '26/11/2026',
        'liberada_em' => '28/08/26',
        'comarca_id' => 31,
        // A tela real: nem "NEGATIVA", nem código de autenticação.
        'texto' => 'Situação: Liberada em 28/08/2026. Válida até 26/11/2026. Solicitante: FULANO',
        'documento' => [
            'baixado' => true,
            'caminho' => '/dados/app/rpa/tjmg/certidao.pdf',
            'nomeArquivo' => 'CERTIDAO_NORMAL_35512616.pdf',
            'titulo' => 'CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA',
            'texto' => 'CERTIDÃO CRIMINAL E DE EXECUÇÃO PENAL NEGATIVA CERTIFICO que … NADA CONSTA '
                .'Código de Autenticação: 2608-2811-0345-0356-1040',
        ],
    ])['certidao_tjmg_criminal'];

    // Sem ler o PDF isto sairia `Indeterminada` com `certidao_codigo` nulo — certidão limpa e
    // cliente sem resposta, tendo pago.
    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['certidao_codigo'])->toBe('2608-2811-0345-0356-1040')
        ->and($bloco['data_validade'])->toBe('2026-11-26')
        ->and($bloco['emissao_data'])->toBe('2026-08-28');
});

/**
 * 🔴 O PDF do RPA precisa do caminho que o LARAVEL entende.
 *
 * Medido no lote 432 (2026-08-28): o volume `app_storage` é o mesmo nos dois contêineres, mas o
 * caminho não é — o RPA o monta em `/dados`, o Laravel em `storage/`. O bloco guardava
 * `/dados/app/rpa/tjmg/…`, que não abre em tela nenhuma: PDF gravado, do tamanho certo, e o cliente
 * sem documento. Quem adota o arquivo para `comprovantes/{user}/` é o job, que é onde há `userId`.
 */
it('o bloco entrega o caminho relativo do RPA, nunca o absoluto do container', function () {
    $fonte = new App\Services\Consultas\Fontes\Advocacia\CertidaoTjmgCivelFonte;

    $bloco = $fonte->normalizar([
        'status_consulta' => 'sucesso',
        'numero_solicitacao' => '202608280035513355',
        'liberada' => true,
        'documento' => [
            'baixado' => true,
            'caminho' => '/dados/app/rpa/tjmg/certidao__202608280035513355__CERTIDAO_NORMAL.pdf',
            'caminhoRelativo' => 'rpa/tjmg/certidao__202608280035513355__CERTIDAO_NORMAL.pdf',
            'titulo' => 'CERTIDÃO CÍVEL NEGATIVA',
            'texto' => 'CERTIDÃO CÍVEL NEGATIVA … NADA CONSTA',
        ],
    ])['certidao_tjmg_civel'];

    expect($fonte->arquivoDoRpa($bloco))->toBe('rpa/tjmg/certidao__202608280035513355__CERTIDAO_NORMAL.pdf')
        // O absoluto do contêiner NUNCA vira `arquivo_path` — quem o preenche é o job, depois de adotar.
        ->and($bloco['arquivo_path'])->toBeNull()
        // E sem PDF não vira linha em `certidoes`, senão o alerta contaria prazo de nada.
        ->and($fonte->blocoCertidao($bloco))->toBe([]);
});

/*
 * 🔴 A COMARCA volta na resposta — medido ausente no smoke de 2026-11-09 (protocolo 1093, API da
 * LM): `comarca_id` era aceito, usado no pedido e no PDF, e a resposta vinha `comarca: null`. A
 * tela de andamento não repete a comarca, e `andamento()` montava o payload só com o que ela diz;
 * `normalizar()` lia `$raw['comarca_id']`, que nunca existia. Quem pede uma certidão POR COMARCA
 * pela API não tinha como saber, pela resposta, qual comarca o documento cobre.
 */
it('a comarca pedida volta na resposta do provider', function () {
    fakeTjmg('Situação: Liberada. CERTIDÃO CÍVEL NEGATIVA. Válida até 25/11/2026');

    $r = consultarTjmg('CIVEL');

    expect($r['dados']['comarca_id'])->toBe(30)
        ->and(App\Support\ComarcaTjmg::porId(30)['nome'])->not->toBeEmpty();
});

/* E o bloco que chega ao cliente nomeia a comarca, não só o id. */
it('o bloco da certidao nomeia a comarca que o documento cobre', function () {
    fakeTjmg('Situação: Liberada. CERTIDÃO CÍVEL NEGATIVA. Válida até 25/11/2026');

    $bloco = (new App\Services\Consultas\Fontes\Advocacia\CertidaoTjmgCivelFonte)
        ->normalizar(consultarTjmg('CIVEL')['dados'])['certidao_tjmg_civel'];

    expect($bloco['comarca'])->toBe(App\Support\ComarcaTjmg::porId(30)['nome'])
        ->and($bloco['mensagem'])->not->toBeNull();
});
