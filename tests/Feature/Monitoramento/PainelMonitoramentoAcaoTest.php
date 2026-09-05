<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

/**
 * O painel `/app/monitoramento` abre pelo que EXIGE AÇÃO (F1, 2026-08-17).
 *
 * O que isto cobre não é layout: é o buraco de produto que existia até aqui. O motor já detectava
 * piora fonte a fonte (`DiffPorFonte`), certidão a vencer (`AvaliarMudancaSituacao`) e pausa por
 * saldo/falhas — e os três desaguavam SÓ em notificação. A tela do produto era uma tabela de
 * assinaturas com a data da próxima execução: o cliente pagava o ciclo, o protesto aparecia, e o
 * painel dizia "ativo · próxima 15/09".
 *
 * `cenprot_sp_protestos` é usada de propósito por estar FORA de `CERTIDOES_BADGE`: se a piora
 * aparecer, apareceu pelo diff por fonte, não pelo resumo do ciclo.
 */
function alvoDoPainel(User $user, string $razao = 'ACME', string $doc = '11222333000181'): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => $doc, 'razao_social' => $razao, 'uf' => 'SP',
    ]);
}

function assinaturaDoPainel(User $user, Participante $p, array $overrides = []): MonitoramentoAssinatura
{
    return MonitoramentoAssinatura::create(array_merge([
        'user_id' => $user->id, 'participante_id' => $p->id, 'plano_id' => null,
        'fontes' => ['cenprot_sp_protestos'], 'status' => 'ativo', 'frequencia_dias' => 30,
        'proxima_execucao_em' => now()->addDays(30),
    ], $overrides));
}

/** Um ciclo de sucesso com resultado real (o diff lê o lote, não o `resultado` da consulta). */
function cicloDoPainel(
    User $user,
    Participante $p,
    MonitoramentoAssinatura $assinatura,
    array $dados,
    array $overrides = [],
): MonitoramentoConsulta {
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 1, 'tab_id' => (string) Str::uuid(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id,
        'status' => ConsultaResultado::STATUS_SUCESSO, 'resultado_dados' => $dados,
    ]);

    return MonitoramentoConsulta::create(array_merge([
        'user_id' => $user->id, 'participante_id' => $p->id, 'assinatura_id' => $assinatura->id,
        'tipo' => 'assinatura', 'status' => 'sucesso', 'situacao_geral' => 'regular',
        'consulta_lote_id' => $lote->id, 'creditos_cobrados' => 1, 'executado_em' => now(),
    ], $overrides));
}

it('mostra a fonte que piorou entre os dois últimos ciclos, nomeada', function () {
    $user = User::factory()->create();
    $p = alvoDoPainel($user, 'PROTESTADA LTDA');
    $a = assinaturaDoPainel($user, $p);

    cicloDoPainel($user, $p, $a, ['cenprot_sp_protestos' => ['status' => 'Negativa']]);
    cicloDoPainel($user, $p, $a, ['cenprot_sp_protestos' => ['status' => 'Positiva', 'registros' => [['numero' => '1']]]]);

    $resp = actingAs($user)->get('/app/monitoramento')->assertOk();

    $resp->assertSee('Piorou desde o ciclo anterior')
        ->assertSee('data-piora="'.$a->id.'"', false)
        ->assertViewHas('precisaDeVoce', function (array $pv) use ($a) {
            // A FONTE é o dado acionável: "Protestos" diz o que fazer, "situação piorou" não —
            // e `situacao_geral` sequer enxerga protesto, então este bloco é o único que fala.
            return count($pv['pioras']) === 1
                && $pv['pioras'][0]['assinatura_id'] === $a->id
                && $pv['pioras'][0]['fontes'] !== []
                && $pv['tem_acao'] === true;
        });
});

it('não trata melhora como ação — só piora entra no bloco', function () {
    $user = User::factory()->create();
    $p = alvoDoPainel($user);
    $a = assinaturaDoPainel($user, $p);

    cicloDoPainel($user, $p, $a, ['cenprot_sp_protestos' => ['status' => 'Positiva']]);
    cicloDoPainel($user, $p, $a, ['cenprot_sp_protestos' => ['status' => 'Negativa']]);

    actingAs($user)->get('/app/monitoramento')->assertOk()
        ->assertViewHas('precisaDeVoce', fn (array $pv) => $pv['pioras'] === [] && $pv['tem_acao'] === false)
        ->assertDontSee('Piorou desde o ciclo anterior');
});

it('ignora piora de ciclo velho — isso é estado do alvo, não fila de trabalho', function () {
    $user = User::factory()->create();
    $p = alvoDoPainel($user);
    $a = assinaturaDoPainel($user, $p);

    cicloDoPainel($user, $p, $a, ['cenprot_sp_protestos' => ['status' => 'Negativa']], ['executado_em' => now()->subDays(120)]);
    cicloDoPainel($user, $p, $a, ['cenprot_sp_protestos' => ['status' => 'Positiva']], ['executado_em' => now()->subDays(90)]);

    // Uma piora de três meses atrás já gerou alerta e já foi lida. Repeti-la todo dia no topo do
    // painel é o que ensina o usuário a ignorar o bloco inteiro.
    actingAs($user)->get('/app/monitoramento')->assertOk()
        ->assertViewHas('precisaDeVoce', fn (array $pv) => $pv['pioras'] === []);
});

it('lista a certidão a vencer dentro da janela do alerta e ignora a de longe', function () {
    $user = User::factory()->create();

    $perto = alvoDoPainel($user, 'VENCE PERTO', '11222333000181');
    $aPerto = assinaturaDoPainel($user, $perto);
    cicloDoPainel($user, $perto, $aPerto, ['cenprot_sp_protestos' => ['status' => 'Negativa']], [
        'proxima_validade' => now()->addDays(9),
    ]);

    $longe = alvoDoPainel($user, 'VENCE LONGE', '11444777000161');
    $aLonge = assinaturaDoPainel($user, $longe);
    cicloDoPainel($user, $longe, $aLonge, ['cenprot_sp_protestos' => ['status' => 'Negativa']], [
        'proxima_validade' => now()->addDays(120),
    ]);

    $resp = actingAs($user)->get('/app/monitoramento')->assertOk();

    $resp->assertSee('Certidão a vencer')
        ->assertSee('vence em 9 dias')
        ->assertViewHas('precisaDeVoce', function (array $pv) use ($aPerto) {
            // A janela é a MESMA constante do alerta (`JANELA_VALIDADE_DIAS`): tela e aviso
            // discordando sobre o que está vencendo custa as duas superfícies.
            return count($pv['vencendo']) === 1
                && $pv['vencendo'][0]['assinatura_id'] === $aPerto->id
                && $pv['vencendo'][0]['vencida'] === false;
        });
});

it('põe a pausa por saldo na frente e oferece o caminho de resolver', function () {
    $user = User::factory()->create();

    $manual = alvoDoPainel($user, 'PAUSA MANUAL', '11222333000181');
    assinaturaDoPainel($user, $manual, ['status' => 'pausado', 'pausada_motivo' => 'manual']);

    $semSaldo = alvoDoPainel($user, 'SEM SALDO SA', '11444777000161');
    $aSaldo = assinaturaDoPainel($user, $semSaldo, ['status' => 'pausado', 'pausada_motivo' => 'saldo']);

    $resp = actingAs($user)->get('/app/monitoramento')->assertOk();

    $resp->assertSee('monitorados pausados')
        ->assertSee('sem saldo')
        ->assertSee('Adicionar saldo')
        ->assertViewHas('precisaDeVoce', function (array $pv) use ($aSaldo) {
            // Sem saldo primeiro: é a única pausa que o usuário resolve sozinho, e a única que
            // volta a acontecer amanhã se ele não resolver.
            return count($pv['pausadas']) === 2
                && $pv['pausadas'][0]['assinatura_id'] === $aSaldo->id
                && $pv['pausadas'][0]['sem_saldo'] === true;
        });
});

it('a lista de monitorados abre na mesma ordem dos blocos', function () {
    $user = User::factory()->create();

    // Criado PRIMEIRO, e por isso o último na ordem antiga (created_at desc) — é justamente o que
    // o rank precisa consertar: apontar "a Alfa piorou" no topo e deixar a Alfa lá embaixo obriga
    // o usuário a procurar o que a tela acabou de apontar.
    $alfa = alvoDoPainel($user, 'ALFA PIOROU', '11222333000181');
    $aAlfa = assinaturaDoPainel($user, $alfa);
    cicloDoPainel($user, $alfa, $aAlfa, ['cenprot_sp_protestos' => ['status' => 'Negativa']]);
    cicloDoPainel($user, $alfa, $aAlfa, ['cenprot_sp_protestos' => ['status' => 'Positiva']]);

    $quieto = alvoDoPainel($user, 'BETA QUIETA', '11444777000161');
    assinaturaDoPainel($user, $quieto);

    actingAs($user)->get('/app/monitoramento')->assertOk()
        ->assertViewHas('assinaturas', function ($assinaturas) use ($aAlfa) {
            return $assinaturas->first()['id'] === $aAlfa->id
                && $assinaturas->first()['urgencia'] === 0
                && $assinaturas->last()['urgencia'] === 3;
        });
});

it('sem monitorado nenhum, o bloco explica o produto em vez de mostrar alarme vazio', function () {
    actingAs(User::factory()->create())->get('/app/monitoramento')->assertOk()
        ->assertSee('Você ainda não monitora ninguém')
        ->assertDontSee('Nada exige sua atenção agora')
        ->assertViewHas('precisaDeVoce', fn (array $pv) => $pv['tem_acao'] === false);
});

it('com monitorado e nada acontecendo, diz que não há o que fazer', function () {
    $user = User::factory()->create();
    assinaturaDoPainel($user, alvoDoPainel($user));

    actingAs($user)->get('/app/monitoramento')->assertOk()
        ->assertSee('Nada exige sua atenção agora')
        ->assertDontSee('Você ainda não monitora ninguém');
});

it('não mostra a piora de outro usuário', function () {
    $dono = User::factory()->create();
    $p = alvoDoPainel($dono, 'DO VIZINHO');
    $a = assinaturaDoPainel($dono, $p);
    cicloDoPainel($dono, $p, $a, ['cenprot_sp_protestos' => ['status' => 'Negativa']]);
    cicloDoPainel($dono, $p, $a, ['cenprot_sp_protestos' => ['status' => 'Positiva']]);

    actingAs(User::factory()->create())->get('/app/monitoramento')->assertOk()
        ->assertDontSee('DO VIZINHO')
        ->assertViewHas('precisaDeVoce', fn (array $pv) => $pv['pioras'] === []);
});
