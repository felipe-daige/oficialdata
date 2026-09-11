<?php

use App\Models\Alerta;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Investigacao\AvisarCruzamentos;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O aviso de que um documento nomeado por uma consulta já é gente do usuário.
 *
 * 🔴 A varredura NÃO consulta origem e NÃO cobra: relê o `resultado_dados` que já está no banco.
 * O que ela procura é o cruzamento que nasceu sem ninguém ver — e ele nasce pelos DOIS lados:
 * consulta nova sobre cadastro velho, e cadastro novo sobre consulta velha.
 */
function avisoUsuario(): User
{
    return User::factory()->create();
}

function avisoAlvo(User $user, string $documento, string $nome = 'ALVO'): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => $documento,
        'razao_social' => $nome,
    ]);
}

function avisoResultado(User $user, Participante $alvo, array $dados): ConsultaResultado
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => 'concluido',
        'total_participantes' => 1,
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $alvo->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => $dados,
    ]);
}

it('avisa quando o titular do telefone ja e cadastro do usuario', function () {
    $user = avisoUsuario();
    $alvo = avisoAlvo($user, '11144477735', 'EXECUTADO');
    avisoAlvo($user, '52998224725', 'MARIA TITULAR');

    avisoResultado($user, $alvo, [
        'titular_telefone' => ['status' => 'Positiva', 'telefone' => '67981625058', 'titular_documento' => '52998224725'],
    ]);

    expect(app(AvisarCruzamentos::class)->executar($user->id))->toBe(1);

    $alerta = Alerta::where('user_id', $user->id)->firstOrFail();
    expect($alerta->categoria)->toBe('rede');
    expect($alerta->titulo)->toContain('MARIA TITULAR');
    expect($alerta->descricao)->toContain('EXECUTADO');
});

it('nao repete o aviso quando a varredura roda de novo', function () {
    $user = avisoUsuario();
    $alvo = avisoAlvo($user, '11144477735');
    avisoAlvo($user, '52998224725', 'MARIA TITULAR');

    avisoResultado($user, $alvo, [
        'titular_telefone' => ['status' => 'Positiva', 'titular_documento' => '52998224725'],
    ]);

    $servico = app(AvisarCruzamentos::class);
    $servico->executar($user->id);
    $servico->executar($user->id);
    $servico->executar($user->id);

    // 🔴 Sem dedup por hash, a varredura diária reemite o mesmo achado e o usuário aprende a
    // ignorar a sineta — que é pior que não ter sineta.
    expect(Alerta::where('user_id', $user->id)->count())->toBe(1);
});

it('nao avisa sobre o proprio alvo da consulta', function () {
    $user = avisoUsuario();
    $alvo = avisoAlvo($user, '11144477735');

    avisoResultado($user, $alvo, [
        'titular_telefone' => ['status' => 'Positiva', 'titular_documento' => '11144477735'],
    ]);

    expect(app(AvisarCruzamentos::class)->executar($user->id))->toBe(0);
    expect(Alerta::count())->toBe(0);
});

it('nao vaza cruzamento entre contas', function () {
    $user = avisoUsuario();
    $outro = avisoUsuario();
    $alvo = avisoAlvo($user, '11144477735');
    avisoAlvo($outro, '52998224725', 'MARIA DE OUTRA CONTA');

    avisoResultado($user, $alvo, [
        'titular_telefone' => ['status' => 'Positiva', 'titular_documento' => '52998224725'],
    ]);

    expect(app(AvisarCruzamentos::class)->executar($user->id))->toBe(0);
    expect(Alerta::count())->toBe(0);
});

it('trata o candidato de e-mail como o indicio mais fraco', function () {
    $user = avisoUsuario();
    $alvo = avisoAlvo($user, '11144477735');
    avisoAlvo($user, '52998224725', 'MARIA LISTADA');

    avisoResultado($user, $alvo, [
        '_alvo_contexto' => ['email' => 'alvo@example.test'],
        'titular_email' => ['status' => 'Positiva', 'candidatos' => [['nome' => 'MARIA L', 'documento' => '52998224725']]],
    ]);

    app(AvisarCruzamentos::class)->executar($user->id);

    $alerta = Alerta::where('user_id', $user->id)->firstOrFail();
    // 🔴 `baixa` nunca dispara e-mail imediato (só o centro e o resumo). O smoke de 2026-08-27
    // provou que o e-mail devolve quem NÃO é o titular: mandar e-mail sobre isso seria a
    // notificação achatando a diferença que a tela levou trabalho para preservar.
    expect($alerta->severidade)->toBe('baixa');
});

it('o titular do telefone vale mais que o candidato do e-mail', function () {
    $user = avisoUsuario();
    $alvo = avisoAlvo($user, '11144477735');
    avisoAlvo($user, '52998224725', 'MARIA TITULAR');

    avisoResultado($user, $alvo, [
        'titular_telefone' => ['status' => 'Positiva', 'titular_documento' => '52998224725'],
    ]);

    app(AvisarCruzamentos::class)->executar($user->id);

    expect(Alerta::where('user_id', $user->id)->firstOrFail()->severidade)->toBe('media');
});

it('avisa sobre o proprietario da placa que e cadastro do usuario', function () {
    $user = avisoUsuario();
    $alvo = avisoAlvo($user, '11144477735', 'EXECUTADO');
    avisoAlvo($user, '52998224725', 'LARANJA CADASTRADO');

    avisoResultado($user, $alvo, [
        'confirmacao_veicular' => [
            'status' => 'OK',
            'placa' => 'ABC1D23',
            'proprietario_documento' => '52998224725',
        ],
    ]);

    app(AvisarCruzamentos::class)->executar($user->id);

    $alerta = Alerta::where('user_id', $user->id)->firstOrFail();
    expect($alerta->titulo)->toContain('LARANJA CADASTRADO');
    expect($alerta->severidade)->toBe('media');
});

it('varre todas as contas quando nenhuma e pedida', function () {
    foreach ([['11144477735', '52998224725'], ['39053344705', '12876665008']] as [$docAlvo, $docDono]) {
        $user = avisoUsuario();
        $alvo = avisoAlvo($user, $docAlvo);
        avisoAlvo($user, $docDono, 'CONHECIDO');

        avisoResultado($user, $alvo, [
            'titular_telefone' => ['status' => 'Positiva', 'titular_documento' => $docDono],
        ]);
    }

    expect(app(AvisarCruzamentos::class)->executar())->toBe(2);
    expect(Alerta::count())->toBe(2);
});

it('nunca manda e-mail imediato, em nenhuma severidade', function () {
    Illuminate\Support\Facades\Notification::fake();
    Illuminate\Support\Facades\Mail::fake();

    $user = avisoUsuario();
    $alvo = avisoAlvo($user, '11144477735');
    avisoAlvo($user, '52998224725', 'MARIA TITULAR');

    avisoResultado($user, $alvo, [
        'titular_telefone' => ['status' => 'Positiva', 'titular_documento' => '52998224725'],
    ]);

    app(AvisarCruzamentos::class)->executar($user->id);

    // 🔴 O achado é útil e NÃO é urgente: nada vence, nada prescreve, e continua verdadeiro
    // amanhã. `notificado_em` nulo é a prova de que ninguém foi acordado.
    expect(Alerta::where('user_id', $user->id)->firstOrFail()->notificado_em)->toBeNull();
    Illuminate\Support\Facades\Notification::assertNothingSent();
    Illuminate\Support\Facades\Mail::assertNothingSent();
});

it('o cruzamento so serve a quem faz execucao', function () {
    // 🔴 Tipo NÃO declarado no catálogo cai em TODAS as visões — e vaza para o resumo semanal do
    // contador e da imobiliária, que não fazem nada com este achado.
    expect(App\Support\Alertas\CatalogoAlertas::verticaisDe('cruzamento_cadastro'))->toBe(['advogado']);
});

it('fica de fora do resumo semanal — o unico e-mail que ainda o citaria', function () {
    $user = avisoUsuario();
    $alvo = avisoAlvo($user, '11144477735');
    avisoAlvo($user, '52998224725', 'MARIA TITULAR');

    avisoResultado($user, $alvo, [
        'titular_telefone' => ['status' => 'Positiva', 'titular_documento' => '52998224725'],
    ]);

    app(AvisarCruzamentos::class)->executar($user->id);
    expect(Alerta::where('user_id', $user->id)->where('categoria', 'rede')->count())->toBe(1);

    $resumo = app(App\Services\Alertas\ResumoSemanalService::class)
        ->montar($user, now()->subWeek(), now()->addDay());

    // 🔴 Nenhum canal de e-mail cita o cruzamento. Ele vive no centro de alertas, e só.
    foreach ($resumo['destaques'] as $destaque) {
        expect($destaque['titulo'])->not->toContain('MARIA TITULAR');
    }
    expect(array_sum($resumo['por_severidade']))->toBe(0);
});
