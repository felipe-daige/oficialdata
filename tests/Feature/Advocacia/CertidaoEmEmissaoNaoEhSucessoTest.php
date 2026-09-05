<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

/**
 * Um documento PAGO e ainda na fila do cartório não é resultado entregue.
 *
 * Achado no lote 303 (2026-08-12), com a certidão de inteiro teor recém-protocolada: a tela dizia
 * "1 documento consultado: 1 com dados cadastrais consultados", pintava a barra de distribuição
 * inteira de teal ("Consultada") e carimbava **Sucesso** verde na linha — sobre uma certidão que
 * ainda não existia. Quem acabou de pagar R$ 98,00 lê isso como pronto, vai procurar o download,
 * não acha, e conclui que quebrou — ou pede de novo e paga outro emolumento não estornável.
 */
uses(RefreshDatabase::class);

// 🔴 Restaurar o relógio no `afterEach`, nunca no fim do corpo do teste: quando um teste que
// congelou o tempo FALHA, a linha de restauro no fim nunca roda e o relógio congelado vaza para os
// próximos arquivos da suíte — foi assim que uma falha aqui derrubou sete testes de fila do portal.
afterEach(function () {
    \Illuminate\Support\Carbon::setTestNow();
    \Carbon\Carbon::setTestNow();
    \Carbon\CarbonImmutable::setTestNow();
});

function loteComCertidaoEmEmissao(User $user): array
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => (MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail())->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 98,
        'tab_id' => 'tab-emissao',
        'fontes_selecionadas' => ['registradores_certidao'],
    ]);

    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '19131243000197',
        'razao_social' => 'IMOVEL TESTE LTDA',
        'uf' => 'SP',
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        // `sucesso` de propósito: a etapa 1 foi aceita e cobrada. É o que cobrança e estorno leem.
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'consultas_realizadas' => ['registradores_certidao'],
            'registradores_certidao' => [
                'status_consulta' => 'EM_EMISSAO',
                'identificadores' => ['numero_pedido' => 'P26080508027D'],
                'consultado_em' => now()->toIso8601String(),
                'previsao_entrega_em' => now()->addHours(4)->toIso8601String(),
                'mensagem' => 'Pedido protocolado no cartório sob o número P26080508027D.',
            ],
        ],
        'consultado_em' => now(),
    ]);

    return [$lote, $resultado];
}

it('o resultado sabe que tem documento pago ainda em emissão', function () {
    $user = User::factory()->create();
    [, $resultado] = loteComCertidaoEmEmissao($user);

    expect($resultado->temDocumentoEmEmissao())->toBeTrue()
        // O status gravado não muda: quem cobra e quem estorna dependem dele.
        ->and($resultado->isSucesso())->toBeTrue();
});

it('a Análise da Consulta não conta pedido em fila como consultado', function () {
    $user = User::factory()->create();
    [, $resultado] = loteComCertidaoEmEmissao($user);

    $presenter = app(ResultadoDetalhePresenter::class);
    $analise = $presenter->analiseLote([[
        'detalhe_blocos' => $presenter->blocos($resultado, ['registradores_certidao']),
    ]]);

    expect($analise['cnpjs']['aguardando'])->toBe(1)
        ->and($analise['cnpjs']['dados'])->toBe(0)
        ->and($analise['texto'])->toContain('em emissão no cartório')
        ->and($analise['texto'])->not->toContain('dados cadastrais consultados');

    $fonte = collect($analise['por_fonte'])->firstWhere('chave', 'registradores_certidao');

    expect($fonte['aguardando'])->toBe(1)
        // A barra de distribuição lê estas chaves: `dados` > 0 pintava tudo de "Consultada".
        ->and($fonte['dados'])->toBe(0)
        ->and($fonte['regular'])->toBe(0);
});

function previsaoDoCard(User $user): ?string
{
    [, $resultado] = loteComCertidaoEmEmissao($user);
    $blocos = app(ResultadoDetalhePresenter::class)->blocos($resultado, ['registradores_certidao']);
    $bloco = collect($blocos)->firstWhere('chave', 'registradores_certidao');

    return collect($bloco['itens'] ?? [])->pluck('valor', 'label')['Previsão de entrega'] ?? null;
}

it('o card mostra a previsão de entrega em vez de silêncio', function () {
    $user = User::factory()->create();
    [, $resultado] = loteComCertidaoEmEmissao($user);

    $blocos = app(ResultadoDetalhePresenter::class)->blocos($resultado, ['registradores_certidao']);
    $bloco = collect($blocos)->firstWhere('chave', 'registradores_certidao');
    $itens = collect($bloco['itens'] ?? [])->pluck('valor', 'label');

    expect($itens['Status da consulta'] ?? null)->toBe('Aguardando emissão pelo cartório')
        ->and($itens['Protocolo do pedido'] ?? null)->toBe('P26080508027D')
        ->and($itens['Previsão de entrega'] ?? null)->not->toBeNull();
});

it('o item "Previsão de entrega" é só a data — a espera é explicada pelo painel', function () {
    // 🔴 História: este item já mostrou "13/08 às 13h00 (faltam 17h09)" — os dois números certos,
    // juntos parecendo defeito, porque 13 daquelas 17 horas são de cartório fechado. Hoje o
    // contexto (contador, expediente, linha do tempo) mora no painel de acompanhamento, e repetir
    // a mesma frase dois centímetros acima só polui.
    $texto = previsaoDoCard(User::factory()->create());

    expect($texto)->toMatch('~^\d{2}/\d{2}/\d{4} às \d{2}h\d{2}$~')
        ->and($texto)->not->toContain('faltam')
        ->and($texto)->not->toContain('fechado');
});

it('a Análise do lote conta o documento em emissão — senão o lote inteiro fica sem desfecho', function () {
    // 🔴 O bucket `aguardando` foi criado ranqueado ACIMA de `dados`, mas a contagem por documento
    // só iterava regular/pendencia/indeterminado/dados/sem_info. Um lote cujo único desfecho é
    // "certidão em fila" saía sem nenhum agregado — nem regular, nem pendência, nem nada.
    //
    // ⚠️ A asserção era sobre o HTML de `/app/consulta/lote/{id}`, onde a fita de chips vivia. O
    // resumo agregado SAIU daquela página (a tela passou a abrir direto nos resultados), e o teste
    // virou vermelho sem que nada tivesse quebrado. Ele agora pergunta ao PRESENTER, que é onde a
    // garantia mora de verdade e de onde qualquer tela futura vai ler.
    $user = User::factory()->create();
    [$lote] = loteComCertidaoEmEmissao($user);

    // `analiseLote()` recebe LINHAS JÁ APRESENTADAS (`detalhe_blocos`), não `ConsultaResultado`
    // cru — é assim que o controller a monta. Passar o model devolve zero em tudo, calado.
    $presenter = app(ResultadoDetalhePresenter::class);
    $linhas = $lote->resultados()->get()
        ->map(fn ($r) => ['detalhe_blocos' => $presenter->blocos($r, ['registradores_certidao'])])
        ->all();

    $analise = $presenter->analiseLote($linhas);

    expect($analise['cnpjs']['aguardando'] ?? 0)->toBe(1)
        ->and($analise['texto'])->toContain('com documento em emissão')
        // 🔴 E o alvo NÃO pode ser contado como regular ao mesmo tempo: enquanto o documento está
        // na fila da origem, a consulta não terminou e todo veredito é provisório.
        ->and($analise['cnpjs']['regular'] ?? 0)->toBe(0);
});

it('o tooltip do chip sai pronto do presenter, com a descrição capada', function () {
    // Duas telas mostram este chip e cada uma montava o próprio texto: a do lote sem descrição e
    // sem `aria-label`. E a mensagem de um pedido em emissão passa de 400 caracteres — inteira no
    // `aria-label`, um leitor de tela lê tudo.
    $user = User::factory()->create();
    [, $resultado] = loteComCertidaoEmEmissao($user);

    $cert = collect(app(ResultadoDetalhePresenter::class)->certidoes($resultado, ['registradores_certidao']))
        ->firstWhere('chave', 'registradores_certidao');

    expect($cert['tooltip'])->toContain('Em emissão')
        ->and(mb_strlen($cert['descricao']))->toBeLessThanOrEqual(140)
        // Sem separador solto quando o label vem vazio.
        ->and($cert['tooltip'])->not->toContain(' ·'."\n")
        ->and(rtrim($cert['tooltip']))->toBe($cert['tooltip']);
});

it('a linha do lote não carimba Sucesso verde sobre certidão que não chegou', function () {
    $user = User::factory()->create();
    [$lote] = loteComCertidaoEmEmissao($user);

    $html = actingAs($user)->get("/app/consulta/lote/{$lote->id}")->assertOk()->getContent();

    expect($html)->toContain('Em emissão')
        // #047857 é o verde de "Sucesso"; não pode estar carimbando esta linha.
        ->and($html)->not->toContain('background-color: #047857">Sucesso');
});
