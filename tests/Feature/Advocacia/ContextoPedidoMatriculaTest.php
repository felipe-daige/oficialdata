<?php

use App\Models\CertidaoPedido;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * REGRESSÃO de apresentação do lote #301 (2026-08-12) — a PRIMEIRA matrícula entregue.
 *
 * O pedido funcionou de ponta a ponta (protocolo `VM030158741`, PDF arquivado, R$ 44,00 cobrados) e
 * o card exibiu uma frase genérica e um botão de download. Nada mais: nem matrícula, nem cartório,
 * nem protocolo. `resultado_dados` gravou `identificadores: []` e `dados: []`.
 *
 * A causa é estrutural, não da fonte: `mapearObter()` só enxerga a resposta da ETAPA 2, e
 * `registradores/matric/download` devolve apenas `informacoes_conta` + `site_receipt`. Tudo que
 * identifica o imóvel foi digitado na etapa 1 e morria ali.
 *
 * O estrago passa do card. Sem item preenchido, `blocoTemConteudo()` dá `false`, o bloco cai no
 * bucket neutro e a análise do lote anuncia "1 sem fontes de regularidade" com a coluna N/CONSULT.
 * marcando 1 — ao lado do selo SUCESSO. E, sem matrícula+cartório gravados, o bloqueio de duplicata
 * do ONR (que vale para a nossa conta PJ inteira) fica impossível de reconciliar.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    Cache::flush();

    config()->set('consultas.registradores.login', 'conta@oficialdata.test');
    config()->set('consultas.registradores.senha', 'segredo');

    $this->fonte = new RegistradoresMatriculaFonte;
});

function alvoImovelContexto(array $extra = []): array
{
    return array_merge([
        'tipo' => 'cliente',
        'id' => 1,
        'tipo_pessoa' => 'PF',
        'documento' => '44227304873',
        'imovel_matricula' => '21916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga',
        'imovel_uf' => 'SP',
    ], $extra);
}

/** A cotação real é uma cascata de 5 postbacks pagos; aqui só interessa o número que ela devolve. */
function fakeCotacaoContexto(?float $emolumento = 23.08): void
{
    test()->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn($emolumento)
        ->shouldReceive('municipios')->andReturn(['Taquaritinga']);
}

it('congela o imóvel pedido e a quebra do preço no pedido', function () {
    fakeCotacaoContexto();

    $contexto = $this->fonte->contextoPedido(alvoImovelContexto());

    expect($contexto['matricula'])->toBe('21916')
        ->and($contexto['cartorio'])->toBe('1')
        ->and($contexto['municipio'])->toBe('Taquaritinga')
        ->and($contexto['uf'])->toBe('SP')
        // O emolumento é REPASSE ao cartório: o valor do dia do pedido é o que vale na nota, não o
        // da tabela de hoje.
        ->and($contexto['preco']['emolumento'])->toBe(23.08)
        // Sem user_id no alvo. Tela do Gratuito desde 25/11/2026: 23,08 + 0,48 de execução + 29,90 de taxa = 53,46.
        ->and($contexto['preco']['total'])->toBe(53.46);
});

/**
 * Sem cotação o documento não deixa de existir: ele já foi pago. Um card sem a quebra do preço é
 * muito melhor que um pedido perdido por exceção no meio do caminho.
 */
it('sobrevive à cotação indisponível, sem a quebra do preço', function () {
    fakeCotacaoContexto(null);

    $contexto = $this->fonte->contextoPedido(alvoImovelContexto());

    expect($contexto)->not->toHaveKey('preco')
        ->and($contexto['matricula'])->toBe('21916');
});

it('devolve ao bloco o protocolo, o imóvel e o preço que a etapa 2 não traz', function () {
    fakeCotacaoContexto();

    $contexto = $this->fonte->contextoPedido(alvoImovelContexto());
    // A resposta REAL do `matric/download` medida em 2026-08-11: só a conta e o PDF.
    $bloco = $this->fonte->mapearObter([
        'informacoes_conta' => ['saldo' => '51,92'],
        'site_receipt' => 'https://exemplo.test/matricula.pdf',
    ])['bloco'];

    expect($bloco['identificadores'])->toBe([])
        ->and($bloco['dados'])->toBe([]);

    $final = $this->fonte->enriquecerBloco($bloco, $contexto, ['numero_pedido' => 'VM030158741']);

    expect($final['identificadores']['numero_pedido'])->toBe('VM030158741')
        ->and($final['identificadores']['matricula'])->toBe('21916')
        ->and($final['dados']['cartorio'])->toBe('1º RI de Taquaritinga/SP')
        // Sem user_id no alvo. Tela do Gratuito desde 25/11/2026: 23,08 + 0,48 de execução + 29,90 de taxa = 53,46.
        ->and($final['dados']['total_pago'])->toBe('R$ 53,46')
        // O bloco vira card E export: a quebra do preço não sai daqui, só o total.
        ->and($final['dados'])->not->toHaveKey('emolumento')
        ->and($final['dados'])->not->toHaveKey('servico_interno')
        ->and($final['status_consulta'])->toBe('SUCESSO')
        // O PDF continua sendo a entrega: enriquecer não pode empurrar o comprovante pra dentro de
        // `dados`, senão o arquivador e o card param de achá-lo.
        ->and($final['comprovante'])->toBe('https://exemplo.test/matricula.pdf');
});

/**
 * A retomada do estado DISPONIVEL reaplica o enriquecimento sobre um bloco já enriquecido — e não
 * pode duplicar nem embaralhar nada.
 */
it('é idempotente na retomada', function () {
    fakeCotacaoContexto();

    $contexto = $this->fonte->contextoPedido(alvoImovelContexto());
    $bloco = $this->fonte->mapearObter(['site_receipt' => 'https://exemplo.test/m.pdf'])['bloco'];
    $correlacao = ['numero_pedido' => 'VM030158741'];

    $uma = $this->fonte->enriquecerBloco($bloco, $contexto, $correlacao);
    $duas = $this->fonte->enriquecerBloco($uma, $contexto, $correlacao);

    expect($duas)->toBe($uma);
});

/** O que a origem devolver vale mais que o campo digitado na tela — se um dia devolver. */
it('deixa o dado da origem vencer o congelado', function () {
    fakeCotacaoContexto();

    $contexto = $this->fonte->contextoPedido(alvoImovelContexto());
    $bloco = [
        'identificadores' => ['matricula' => '99999'],
        'dados' => ['cartorio' => '2º RI de Ribeirão Preto/SP'],
    ];

    $final = $this->fonte->enriquecerBloco($bloco, $contexto, []);

    expect($final['identificadores']['matricula'])->toBe('99999')
        ->and($final['dados']['cartorio'])->toBe('2º RI de Ribeirão Preto/SP');
});

it('grava o contexto no pedido criado a partir da etapa 1', function () {
    fakeCotacaoContexto();

    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    $pedido = app(CertidaoPedidoService::class)->criar(
        $this->fonte,
        alvoImovelContexto(['tipo' => 'participante', 'id' => $participanteId]),
        ['numero_pedido' => 'VM030158741'],
        $userId,
        'participante',
        $participanteId,
        '44227304873',
        $loteId,
    );

    expect($pedido)->toBeInstanceOf(CertidaoPedido::class)
        ->and($pedido->correlacao)->toBe(['numero_pedido' => 'VM030158741'])
        ->and($pedido->alvo_contexto['matricula'])->toBe('21916')
        ->and($pedido->alvo_contexto['preco']['emolumento'])->toBe(23.08);

    // Sobreviveu ao banco: o card é montado noutra requisição, dias depois no caso geral.
    expect(CertidaoPedido::findOrFail($pedido->id)->alvo_contexto['cartorio'])->toBe('1');
});

/**
 * A cotação da tela de consulta mostra PREÇO FECHADO (decisão comercial de 2026-08-12). O JSON
 * devolvia `detalharPreco()` inteiro — emolumento, custo de API e margem —, então a nossa margem
 * saía no devtools de qualquer cliente mesmo depois de o texto sumir da tela.
 */
it('a cotação da tela de consulta devolve o total sem abrir a margem', function () {
    fakeCotacaoContexto();

    $resposta = $this->actingAs(\App\Models\User::factory()->create())
        ->getJson('/app/consulta/nova/fontes/preco-cartorio?uf=SP&municipio=Taquaritinga&cartorio=1')
        ->assertOk()
        ->json();

    // `total` é a ÚNICA chave: um `toHaveKey` por campo deixaria passar a próxima que for somada.
    // Usuário recém-criado sem assinatura = plano Gratuito. Tela do Gratuito desde 25/11/2026: 23,08 + 0,48 de execução + 29,90 de taxa = 53,46.
    expect(array_keys($resposta['preco']))->toBe(['total'])
        ->and((float) $resposta['preco']['total'])->toBe(53.46);
});

/**
 * O sintoma que o usuário viu: a análise do lote dizendo "1 sem fontes de regularidade" numa
 * consulta que deu SUCESSO, porque o bloco não tinha item nenhum.
 */
it('tira o lote do balde "sem fontes de regularidade"', function () {
    fakeCotacaoContexto();

    $presenter = app(ResultadoDetalhePresenter::class);
    $contexto = $this->fonte->contextoPedido(alvoImovelContexto());
    $bloco = $this->fonte->mapearObter(['site_receipt' => 'https://exemplo.test/m.pdf'])['bloco'];

    $analisar = function (array $blocoFonte) use ($presenter) {
        $resultado = new \App\Models\ConsultaResultado([
            'resultado_dados' => [
                'consultas_realizadas' => ['registradores_matricula'],
                'registradores_matricula' => $blocoFonte,
            ],
            'status' => 'sucesso',
        ]);

        return $presenter->analiseLote([['detalhe_blocos' => $presenter->blocos($resultado)]]);
    };

    // O card exatamente como o lote #301 gravou: sem um único item preenchido.
    expect($analisar($bloco)['cnpjs']['sem_info'])->toBe(1);

    $depois = $analisar($this->fonte->enriquecerBloco($bloco, $contexto, ['numero_pedido' => 'VM030158741']));

    expect($depois['cnpjs']['sem_info'])->toBe(0)
        ->and($depois['cnpjs']['dados'])->toBe(1)
        ->and($depois['por_fonte'][0]['dados'])->toBe(1);
});
