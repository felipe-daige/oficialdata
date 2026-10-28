<?php

use App\Models\MonitoramentoAssinatura;
use App\Models\Participante;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * Gate do que pode virar assinatura de monitoramento. O catálogo é a autoridade
 * (`motivoNaoMonitoravel`); o controller só traduz o motivo para o usuário.
 *
 * Antes deste gate a única barreira era o sensível: fonte que exige nº de matrícula/CAR/ano
 * entrava na assinatura, o ciclo disparava sem o campo e falhava todo ciclo até a assinatura
 * pausar sozinha por 3 falhas.
 *
 * O ambiente de teste só deixa `cadastro` pronta por padrão — as demais
 * precisam do gate público E da credencial (mesma receita de `CamposAlvoNoFormularioTest`).
 * Sem isso toda fonte cairia em `indisponivel` e o teste não exercitaria a classificação.
 */
function habilitaFontesDoGateMonitoravel(): void
{
    config()->set('advocacia.fontes_sensiveis.antecedentes_pf', true);
    config()->set('advocacia.fontes_publicas_liberadas', ['antecedentes_pf', 'registradores_matricula']);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    config()->set('consultas.registradores.login', 'teste@oficialdata.test');
    config()->set('consultas.registradores.senha', 'segredo-de-teste');
}

function participanteMonitoravelDe(User $user, string $doc = '11222333000181'): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => $doc, 'uf' => 'SP', 'razao_social' => 'ACME',
    ]);
}

it('monitoráveis são um subconjunto estrito das disponíveis', function () {
    habilitaFontesDoGateMonitoravel();
    $catalogo = app(CatalogoFontesAvulsas::class);

    $monitoraveis = $catalogo->chavesMonitoraveis();
    $disponiveis = $catalogo->chavesDisponiveis();

    // Monitorar o que não se vende avulso não existe; e as barradas acima garantem que sobra menos.
    expect($monitoraveis)->not->toBeEmpty()
        ->and(array_diff($monitoraveis, $disponiveis))->toBe([])
        ->and(count($monitoraveis))->toBeLessThan(count($disponiveis));
});

it('classifica o motivo de cada barrada: sensível, requer dados, indisponível', function () {
    habilitaFontesDoGateMonitoravel();
    $catalogo = app(CatalogoFontesAvulsas::class);

    // Sensível (LGPD art. 11): sem humano declarando finalidade a cada ciclo, não recorre.
    expect($catalogo->motivoNaoMonitoravel('antecedentes_pf'))->toBe('sensivel')
        // Exige `imovel_matricula`/`imovel_cartorio` E é repasse de emolumento: o repasse é dito
        // primeiro (precedência), porque destravar o dado do alvo não resolveria nada.
        ->and($catalogo->motivoNaoMonitoravel('registradores_matricula'))->toBe('repasse')
        // Nem registrada no catálogo.
        ->and($catalogo->motivoNaoMonitoravel('fonte_que_nao_existe'))->toBe('indisponivel')
        // Só precisa do CNPJ: o ciclo já carrega tudo que ela pede.
        ->and($catalogo->motivoNaoMonitoravel('cndt'))->toBeNull();
});

it('fonte sensível entra na repetição quando há finalidade declarada para acompanhá-la', function () {
    habilitaFontesDoGateMonitoravel();
    // Sensível que NÃO pede campo do alvo: é a única forma de ver o destravamento isolado —
    // `antecedentes_pf` cai em `requer_dados` mesmo com a finalidade declarada.
    config()->set('advocacia.fontes_sensiveis.mandado_prisao', true);
    config()->set('advocacia.fontes_publicas_liberadas', array_merge(
        (array) config('advocacia.fontes_publicas_liberadas'),
        ['mandado_prisao'],
    ));
    $catalogo = app(CatalogoFontesAvulsas::class);

    // A declaração feita na contratação fica congelada na assinatura e é carimbada no lote de cada
    // ciclo — é ela que ocupa o lugar do humano que digitaria a finalidade na consulta avulsa.
    expect($catalogo->motivoNaoMonitoravel('mandado_prisao', null, true))->toBeNull()
        ->and($catalogo->fontesNaoMonitoraveis(['mandado_prisao'], null, true))->toBe([])
        // Sem declaração, a trava do art. 11 continua de pé.
        ->and($catalogo->motivoNaoMonitoravel('mandado_prisao'))->toBe('sensivel')
        // Só o SENSÍVEL é destravado: falta de dado do alvo e fonte fora do ar continuam barrando.
        // `antecedentes_pf` é sensível E pede nome/nascimento/filiação — destravar um motivo não
        // apaga o outro.
        ->and($catalogo->motivoNaoMonitoravel('antecedentes_pf', null, true))->toBe('requer_dados')
        // Repasse também não é destravado pela finalidade: emolumento não é questão de LGPD.
        ->and($catalogo->motivoNaoMonitoravel('registradores_matricula', null, true))->toBe('repasse')
        ->and($catalogo->motivoNaoMonitoravel('fonte_que_nao_existe', null, true))->toBe('indisponivel');
});

it('indisponível vence os outros motivos — fonte fora do ar não vira "requer dados"', function () {
    // Sem a receita de habilitação: a matrícula não está vendável neste ambiente. O motivo tem
    // que ser o do dono certo (fonte fora do ar), não o do trabalho que falta do nosso lado.
    expect(app(CatalogoFontesAvulsas::class)->motivoNaoMonitoravel('registradores_matricula'))
        ->toBe('indisponivel');
});

it('fontesNaoMonitoraveis mapeia só as barradas, com o motivo de cada uma', function () {
    habilitaFontesDoGateMonitoravel();
    $catalogo = app(CatalogoFontesAvulsas::class);

    expect($catalogo->fontesNaoMonitoraveis(['cndt', 'antecedentes_pf', 'registradores_matricula']))
        ->toBe(['antecedentes_pf' => 'sensivel', 'registradores_matricula' => 'repasse'])
        ->and($catalogo->fontesNaoMonitoraveis(['cndt']))->toBe([]);
});

it('store rejeita (422) fonte de repasse, nomeando a fonte', function () {
    habilitaFontesDoGateMonitoravel();
    $user = User::factory()->create();
    $p = participanteMonitoravelDe($user);

    $resposta = actingAs($user)->postJson('/app/monitoramento/assinatura', [
        'participante_id' => $p->id,
        'fontes' => ['cndt', 'registradores_matricula'],
        'frequencia' => 'mensal',
    ]);

    $resposta->assertStatus(422)
        ->assertJsonPath('fontes_barradas.registradores_matricula.motivo', 'repasse');

    expect(MonitoramentoAssinatura::where('user_id', $user->id)->count())->toBe(0);
});

it('store rejeita fonte desconhecida em vez de descartá-la em silêncio', function () {
    $user = User::factory()->create();
    $p = participanteMonitoravelDe($user);

    // 🔴 Regressão: o `array_intersect` antigo filtrava a chave inválida e assinava o resto — o
    // usuário pagava 1 fonte por ciclo achando que monitorava 2, e nada na tela dizia o contrário.
    $resposta = actingAs($user)->postJson('/app/monitoramento/assinatura', [
        'participante_id' => $p->id,
        'fontes' => ['cndt', 'fonte_que_nao_existe'],
        'frequencia' => 'mensal',
    ]);

    $resposta->assertStatus(422)
        ->assertJsonPath('fontes_barradas.fonte_que_nao_existe.motivo', 'indisponivel');

    expect(MonitoramentoAssinatura::where('user_id', $user->id)->count())->toBe(0);
});
