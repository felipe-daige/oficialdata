<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Processo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

/**
 * A tela da busca (`/app/processos/busca/{lote}`) com relação PAGINADA na origem.
 *
 * Achado em 2026-09-22 no lote 729 (TJGO, Banco do Brasil): a origem declarou 1.946 páginas, a tela
 * mostrou 15 processos e escondeu a continuação num aviso de rodapé que mandava o usuário para
 * OUTRA tela. E mesmo quem comprasse as páginas não as veria aqui: a expansão não gravava no
 * acervo, e a janela da busca é a do lote original.
 */
function buscaTjgoComMaisPaginas(User $user, Cliente $cliente, Carbon $quando): array
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 1.5,
        'tab_id' => 'proc-teste',
        'fontes_selecionadas' => ['tjgo_projudi_processos'],
    ]);
    $lote->forceFill(['created_at' => $quando, 'processado_em' => $quando->copy()->addMinutes(2)])->save();

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '00000000000191', 'tipo_pessoa' => 'PJ'],
            'tjgo_projudi_processos' => [
                'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 15,
                'registros' => [], 'pagina_atual' => 1, 'total_paginas' => 1946, 'tem_mais_paginas' => true,
            ],
        ],
    ]);

    return [$lote, $resultado];
}

function processoVistoEm(User $user, Cliente $cliente, string $numero, Carbon $visto): Processo
{
    return Processo::create([
        'user_id' => $user->id,
        'cliente_id' => $cliente->id,
        'numero_cnj' => preg_replace('/\D/', '', $numero),
        'numero_formatado' => $numero,
        'tribunal' => '8.09',
        'monitorado' => false,
        'ultima_vez_visto_em' => $visto,
    ]);
}

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjgo_projudi_processos']);
    $this->user = User::factory()->create();
    $this->cliente = Cliente::create([
        'user_id' => $this->user->id, 'tipo_pessoa' => 'PJ',
        'documento' => '00000000000191', 'razao_social' => 'Banco do Brasil',
    ]);
});

test('a continuação da relação é OFERECIDA na própria tela, com o total de páginas do tribunal', function () {
    [$lote] = buscaTjgoComMaisPaginas($this->user, $this->cliente, now()->subHour());

    $html = $this->actingAs($this->user)
        ->get('/app/processos/busca/'.$lote->id.'?alvo=cliente:'.$this->cliente->id)
        ->assertOk()
        ->getContent();

    expect($html)->toContain('1.946 páginas')
        ->and($html)->toContain('window.expandirPaginasConsulta')
        ->and($html)->toContain('data-expandir-url=');
});

test('expansao repetida nao debita nem enfileira novamente e rele o resultado persistido', function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    \Illuminate\Support\Facades\Bus::fake();
    app(\App\Services\SaldoService::class)->add($this->user, 100, 'manual_add');
    [, $resultado] = buscaTjgoComMaisPaginas($this->user, $this->cliente, now()->subHour());
    $servico = app(\App\Services\Consultas\ExpansaoPaginasService::class);
    $primeira = $servico->iniciar($this->user, $resultado, 'tjgo_projudi_processos', 2);
    $saldo = app(\App\Services\SaldoService::class)->getBalance($this->user);

    expect(fn () => $servico->iniciar($this->user, $resultado, 'tjgo_projudi_processos', 2))
        ->toThrow(\RuntimeException::class, 'Já existe uma busca de páginas em andamento');
    expect(app(\App\Services\SaldoService::class)->getBalance($this->user))->toBe($saldo);
    \Illuminate\Support\Facades\Bus::assertDispatchedTimes(\App\Jobs\ExpandirPaginasJob::class, 1);

    $primeira->update(['status' => 'concluido']);
    $dados = $resultado->resultado_dados;
    $dados['tjgo_projudi_processos']['tem_mais_paginas'] = false;
    $dados['tjgo_projudi_processos']['pagina_atual'] = 1946;
    $dados['tjgo_projudi_processos']['paginas_coletadas'] = range(1, 1946);
    ConsultaResultado::whereKey($resultado->id)->update(['resultado_dados' => $dados]);
    // A instância antiga ainda declara páginas: o serviço deve reler sob a trava.
    expect(fn () => $servico->iniciar($this->user, $resultado, 'tjgo_projudi_processos', 2))
        ->toThrow(\RuntimeException::class, 'Não há páginas adicionais');
    expect(app(\App\Services\SaldoService::class)->getBalance($this->user))->toBe($saldo);
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

test('processos trazidos por uma EXPANSÃO do lote aparecem na tela da busca; os da varredura posterior não', function () {
    $t0 = now()->subHours(3)->startOfMinute();
    [$lote, $resultado] = buscaTjgoComMaisPaginas($this->user, $this->cliente, $t0);

    $expansao = ConsultaLote::create([
        'user_id' => $this->user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 0.5, 'fontes_selecionadas' => ['tjgo_projudi_processos'],
        'resultado_resumo' => ['modo' => 'expansao_paginas', 'resultado_origem_id' => $resultado->id, 'fonte' => 'tjgo_projudi_processos'],
    ]);
    $expansao->forceFill(['created_at' => $t0->copy()->addHour(), 'processado_em' => $t0->copy()->addHour()->addMinutes(5)])->save();

    processoVistoEm($this->user, $this->cliente, '5000001-11.2020.8.09.0051', $t0->copy()->addMinute());
    processoVistoEm($this->user, $this->cliente, '5000002-11.2020.8.09.0051', $t0->copy()->addHour()->addMinutes(3));
    processoVistoEm($this->user, $this->cliente, '5000003-11.2020.8.09.0051', $t0->copy()->addHours(2));

    $html = $this->actingAs($this->user)
        ->get('/app/processos/busca/'.$lote->id.'?alvo=cliente:'.$this->cliente->id)
        ->assertOk()
        ->getContent();

    expect($html)->toContain('5000001-11.2020.8.09.0051')
        ->and($html)->toContain('5000002-11.2020.8.09.0051')
        ->and($html)->not->toContain('5000003-11.2020.8.09.0051');
});
