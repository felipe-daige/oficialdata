<?php

use App\Models\CertidaoPedido;
use App\Models\User;
use App\Notifications\AtendimentoAssistidoPendenteAdmin;
use App\Services\Consultas\Contracts\FonteAtendimentoAssistido;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/**
 * A fila de atendimento assistido tem de ser OPERÁVEL por quem não construiu a fonte.
 *
 * 🔴 Estes testes existem por um buraco real, medido em 2026-09-09: a fila mostrava o número do
 * pedido, o CPF/CNPJ do consulente e um campo de protocolo — e mais nada. Nem o link do portal, nem
 * os passos, nem **o dado que endereça a consulta**. A UNAI e a SVMA são emitidas sobre o IMÓVEL,
 * pelo SQL; quem fosse protocolar teria de caçar o número num lote que a tela nem nomeia. Seis
 * fontes na mesma situação, cada uma com um balcão diferente.
 *
 * O que se protege aqui é o que volta a quebrar sozinho:
 *
 *   1. **fonte assistida nova nasce ensinando** — sem isto ela entra na fila muda, e ninguém percebe
 *      até alguém precisar protocolar;
 *   2. **os campos chegam ao pedido** — o roteiro sem o dado é um mapa sem endereço;
 *   3. **a equipe é avisada** — o prazo do órgão conta do PROTOCOLO, não da compra, e fila parada
 *      queima dias que o cliente acha que estão sendo usados.
 */
/**
 * Participante REAL — a FK de `certidao_pedidos` exige, e sem isto o teste morre no banco antes de
 * medir qualquer coisa.
 */
function participanteAssistido(int $userId, string $documento = '63112970000107'): int
{
    return \DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($userId),
        'user_id' => $userId,
        'documento' => $documento,
        'razao_social' => 'F D D SERVICOS LTDA',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/** @return list<\App\Services\Consultas\Contracts\Fonte> */
function fontesAssistidas(): array
{
    return collect(app(FonteRegistry::class)->todas())
        ->filter(fn ($f) => $f->provider() === 'assistido')
        ->values()
        ->all();
}

it('🔴 TODA fonte de atendimento assistido ensina onde protocolar', function () {
    $mudas = [];

    foreach (fontesAssistidas() as $fonte) {
        if (! $fonte instanceof FonteAtendimentoAssistido) {
            $mudas[] = $fonte->chave();
        }
    }

    // Sem esta trava, fonte assistida nova entra na fila sem link, sem passos e sem os campos — e o
    // defeito só aparece quando alguém abre a tela para protocolar um pedido JÁ PAGO.
    expect($mudas)->toBe([], 'Fontes assistidas sem roteiro para o operador: '.implode(', ', $mudas));
});

it('o roteiro de cada fonte é utilizável — link, balcão, passos e campos', function () {
    foreach (fontesAssistidas() as $fonte) {
        expect($fonte)->toBeInstanceOf(FonteAtendimentoAssistido::class);

        $chave = $fonte->chave();

        expect($fonte->portalOperador())->toStartWith('https://', "portal de {$chave}")
            ->and($fonte->balcaoOperador())->not->toBe('', "balcão de {$chave}")
            ->and($fonte->passosOperador())->not->toBe([], "passos de {$chave}")
            // Campo sem rótulo não ajuda: o operador procura na origem o nome que a ORIGEM usa.
            ->and($fonte->camposOperador())->not->toBe([], "campos de {$chave}");

        foreach ($fonte->camposOperador() as $campoChave => $rotulo) {
            expect($campoChave)->toBeString()->and($rotulo)->not->toBe('');
        }
    }
});

it('🔴 o roteiro NUNCA carrega o VALOR de uma credencial', function () {
    // 🔴 A checagem é por VALOR, não por vocabulário — e a primeira versão deste teste policiava a
    // palavra "credencial", reprovando o passo legítimo *"entre com a credencial gov.br do
    // operador"*, que é exatamente o que a pessoa precisa ler. Guard que reprova a instrução certa
    // treina quem mantém a suíte a desligá-lo.
    //
    // O que não pode vazar é o SEGREDO configurado. Se um dia alguém colar um token no roteiro
    // "só para testar", este teste pega.
    $segredos = array_filter([
        config('rpa.token'),
        config('onr.senha'),
        config('consultas.registradores.senha'),
        config('services.infosimples.token'),
        env('INFOSIMPLES_TOKEN'),
    ], fn ($v) => is_string($v) && strlen($v) >= 8);

    foreach (fontesAssistidas() as $fonte) {
        $texto = $fonte->portalOperador().' '.$fonte->balcaoOperador().' '.implode(' ', $fonte->passosOperador());

        foreach ($segredos as $segredo) {
            expect(str_contains($texto, $segredo))->toBeFalse(
                "o roteiro de {$fonte->chave()} contém o valor de um segredo configurado"
            );
        }

        // E o roteiro nunca manda a pessoa digitar a senha DENTRO da nossa tela: o login acontece
        // no portal da origem, não aqui.
        expect(mb_strtolower($texto))->not->toContain('senha:');
    }
});

it('🔴 os campos que endereçam a consulta chegam ao pedido do operador', function () {
    Notification::fake();

    $user = User::factory()->create(['is_admin' => false]);
    $fonte = app(FonteRegistry::class)->get('pref_sp_multas_unai');

    $pedido = app(\App\Services\Consultas\CertidaoPedidoService::class)->criarEmail(
        $fonte,
        // O alvo carrega o SQL — é ele que a UNAI exige, e é ele que sumia da tela.
        ['documento' => '63112970000107', 'nome' => 'F D D SERVICOS LTDA', 'sql' => '00508200420', 'uf' => 'SP'],
        ['status' => \App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO],
        $user->id,
        'participante',
        participanteAssistido($user->id),
        '63112970000107',
        null,
    );

    expect($pedido)->not->toBeNull();

    $operador = (array) ($pedido->alvo_contexto['operador'] ?? []);

    // Rótulo da ORIGEM, não o nosso: o SP156 pede "Código de Contribuinte". Escrever "SQL" faria o
    // operador procurar um campo que não existe no formulário.
    expect($operador)->toHaveKey('Código de Contribuinte (IPTU)')
        ->and($operador['Código de Contribuinte (IPTU)'])->toBe('00508200420');
});

it('🔴 a equipe é avisada quando um pedido pago entra na fila', function () {
    Notification::fake();

    $operacional = User::factory()->create(['is_admin' => true, 'alertas_operacionais' => true]);
    $mudo = User::factory()->create(['is_admin' => true, 'alertas_operacionais' => false]);
    $cliente = User::factory()->create(['is_admin' => false]);

    app(\App\Services\Consultas\CertidaoPedidoService::class)->criarEmail(
        app(FonteRegistry::class)->get('pref_sp_multas_unai'),
        ['documento' => '63112970000107', 'sql' => '00508200420'],
        ['status' => \App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO],
        $cliente->id,
        'participante',
        participanteAssistido($cliente->id),
        '63112970000107',
        null,
    );

    // O prazo do órgão conta do PROTOCOLO, não da compra: sem aviso, a fila dorme e o cliente
    // perde dias que ele acredita estarem sendo usados.
    Notification::assertSentTo($operacional, AtendimentoAssistidoPendenteAdmin::class);
    // Quem desligou alertas de operação não recebe — é o mesmo toggle dos demais avisos.
    Notification::assertNotSentTo($mudo, AtendimentoAssistidoPendenteAdmin::class);
    // Cliente NUNCA recebe aviso de fila interna.
    Notification::assertNotSentTo($cliente, AtendimentoAssistidoPendenteAdmin::class);
});

it('o aviso automático não derruba a criação do pedido se o e-mail falhar', function () {
    // O pedido PAGO existir vale mais que o aviso sair. Sem admin nenhum cadastrado, o envio é
    // pulado e o pedido continua de pé.
    Notification::fake();
    User::query()->where('is_admin', true)->delete();

    $cliente = User::factory()->create(['is_admin' => false]);

    $pedido = app(\App\Services\Consultas\CertidaoPedidoService::class)->criarEmail(
        app(FonteRegistry::class)->get('pref_sp_multas_unai'),
        ['documento' => '63112970000107', 'sql' => '00508200420'],
        ['status' => \App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO],
        $cliente->id,
        'participante',
        participanteAssistido($cliente->id),
        '63112970000107',
        null,
    );

    expect($pedido)->toBeInstanceOf(CertidaoPedido::class);
    Notification::assertNothingSent();
});

it('o admin escolhe quem avisar, e só admin recebe', function () {
    Notification::fake();

    $admin = User::factory()->create(['is_admin' => true, 'alertas_operacionais' => true]);
    $escolhido = User::factory()->create(['is_admin' => true, 'alertas_operacionais' => false]);
    $naoAdmin = User::factory()->create(['is_admin' => false]);

    $pedido = CertidaoPedido::create([
        'user_id' => $admin->id,
        'participante_id' => participanteAssistido($admin->id),
        'alvo_tipo' => 'participante',
        'alvo_documento' => '63112970000107',
        'tipo' => 'pref_sp_multas_unai',
        'entrega' => CertidaoPedido::ENTREGA_EMAIL,
        'slug_obter' => null,
        'estado' => CertidaoPedido::SOLICITADA,
        'correlacao' => ['orgao' => 'unai_sp'],
        'alvo_contexto' => ['operador' => ['Código de Contribuinte (IPTU)' => '00508200420']],
        'solicitado_em' => now(),
    ]);

    $this->actingAs($admin)
        ->post(route('app.admin.atendimento-assistido.avisar', $pedido), [
            'destinatarios' => [$escolhido->id, $naoAdmin->id],
        ])
        ->assertRedirect();

    // Cutucar a pessoa CERTA é o ponto: ela recebe mesmo tendo os automáticos desligados.
    Notification::assertSentTo($escolhido, AtendimentoAssistidoPendenteAdmin::class);
    // E não-admin não entra na fila de avisos internos nem quando marcado no formulário.
    Notification::assertNotSentTo($naoAdmin, AtendimentoAssistidoPendenteAdmin::class);
});
