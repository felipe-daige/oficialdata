<?php

use App\Models\Cliente;
use App\Models\Processo;
use App\Models\User;
use App\Services\Monitoramento\ConferenciaParteDistribuicao;
use Illuminate\Support\Facades\Queue;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Conferência do processo achado PELO NOME na lista de distribuição do TJSP (2026-10-02):
 * Prefixo diferente descarta; coincidência permanece provável até confirmação do usuário.
 */
beforeEach(function () {
    Illuminate\Support\Facades\Http::preventStrayRequests();
    Illuminate\Support\Facades\Notification::fake();
    Queue::fake();
    $this->user = User::factory()->create();
});

function conferenciaProcesso(User $user, array $cliente, array $partes, array $attrs = []): Processo
{
    $c = Cliente::create(['user_id' => $user->id, 'ativo' => true] + $cliente);

    return Processo::create([
        'user_id' => $user->id, 'cliente_id' => $c->id, 'numero_cnj' => '40841303820268260002', 'tribunal' => '8.26', 'grau' => 1,
        'classe' => 'Procedimento Comum Cível', 'foro' => 'Foro Regional II - Santo Amaro', 'vara' => '1ª Vara Cível de São Paulo',
        'extras' => ['correspondencia' => 'nome', 'partes_documentos' => $partes],
    ] + $attrs);
}

function parteFicha(string $nome, string $prefixo, string $polo = 'ativo'): array
{
    return ['polo' => $polo, 'nome' => $nome, 'documento_mascarado' => $prefixo.'.**********', 'prefixo' => $prefixo, 'advogados' => ['FULANO OAB/SP 1']];
}

it('prefixo diferente é homônimo: descartado', function () {
    $p = conferenciaProcesso($this->user, ['documento' => '11122233344', 'razao_social' => 'João da Silva', 'municipio' => 'São Paulo', 'uf' => 'SP'],
        [parteFicha('JOAO DA SILVA', '999'), parteFicha('BANCO X SA', '', 'passivo')]);

    expect(app(ConferenciaParteDistribuicao::class)->conferir($p)['nivel'])->toBe('descartado');
});

it('homônimo com prefixo igual e mesma cidade permanece provável até confirmação do usuário', function () {
    $p = conferenciaProcesso($this->user, ['documento' => '11122233344', 'razao_social' => 'João da Silva', 'municipio' => 'São Paulo', 'uf' => 'SP'],
        [parteFicha('JOAO DA SILVA', '111')]);

    $r = app(ConferenciaParteDistribuicao::class)->conferir($p);
    expect($r['nivel'])->toBe('provavel')->and($r['motivo'])->toContain('não confirma a identidade');
});

it('prefixo igual em outra cidade: provável, com as informações para o usuário decidir', function () {
    $p = conferenciaProcesso($this->user, ['documento' => '11122233344', 'razao_social' => 'João da Silva', 'municipio' => 'Campinas', 'uf' => 'SP'],
        [parteFicha('JOAO DA SILVA', '111'), parteFicha('BANCO X SA', '', 'passivo')]);

    $r = app(ConferenciaParteDistribuicao::class)->conferir($p);

    expect($r['nivel'])->toBe('provavel')
        ->and($r['informacoes'])->toMatchArray([
            'documento_no_processo' => '111.**********',
            'documento_do_cliente' => '111.***.***-**',
            'regiao_do_cliente' => 'Campinas / SP',
            'comarca' => 'Foro Regional II - Santo Amaro',
            'advogados_da_parte' => ['FULANO OAB/SP 1'],
            'outras_partes' => ['passivo: BANCO X SA'],
        ]);
});

it('ficha sem documento da parte: provável, nunca descartado', function () {
    $p = conferenciaProcesso($this->user, ['documento' => '11122233344', 'razao_social' => 'João da Silva', 'uf' => 'SP'],
        [parteFicha('JOAO DA SILVA', '')]);

    expect(app(ConferenciaParteDistribuicao::class)->conferir($p)['nivel'])->toBe('provavel');
});

it('sem ficha ainda não decide', function () {
    $p = conferenciaProcesso($this->user, ['documento' => '11122233344', 'razao_social' => 'João da Silva'], []);

    expect(app(ConferenciaParteDistribuicao::class)->conferir($p))->toBeNull();
});

it('a tela mostra lado a lado e o "não é" tira do acervo o processo não monitorado', function () {
    $p = conferenciaProcesso($this->user, ['documento' => '11122233344', 'razao_social' => 'João da Silva', 'municipio' => 'Campinas', 'uf' => 'SP'],
        [parteFicha('JOAO DA SILVA', '111')]);
    $p->extras = array_merge($p->extras, ['conferencia' => app(ConferenciaParteDistribuicao::class)->conferir($p)]);
    $p->save();

    $this->actingAs($this->user)->get("/app/processos/{$p->id}")
        ->assertOk()->assertSee('Confirme se é o seu cliente')->assertSee('111.***.***-**')->assertSee('Campinas / SP');

    $this->actingAs($this->user)->postJson("/app/processos/{$p->id}/conferencia", ['resposta' => 'nao'])
        ->assertOk()->assertJson(['removido' => true]);

    expect(Processo::find($p->id))->toBeNull();
});

it('"é meu cliente" confirma; outro usuário não decide', function () {
    $p = conferenciaProcesso($this->user, ['documento' => '11122233344', 'razao_social' => 'João da Silva'], [parteFicha('JOAO DA SILVA', '')]);

    $this->actingAs(User::factory()->create())->postJson("/app/processos/{$p->id}/conferencia", ['resposta' => 'sim'])->assertNotFound();

    $this->actingAs($this->user)->postJson("/app/processos/{$p->id}/conferencia", ['resposta' => 'sim'])
        ->assertOk()->assertJson(['nivel' => 'confirmado']);

    expect($p->fresh()->extras['conferencia'])->toMatchArray(['nivel' => 'confirmado', 'por' => 'usuario']);
});

it('processo achado pelo nome agenda a conferência ao nascer', function () {
    conferenciaProcesso($this->user, ['documento' => '11122233344', 'razao_social' => 'João da Silva'], []);

    Queue::assertPushed(\App\Jobs\ConferirProcessoDistribuicaoJob::class);
});

it('empresa por razão social permanece candidata sem prova documental', function () {
    $p = conferenciaProcesso($this->user, ['documento' => '60746948000112', 'razao_social' => 'Banco Bradesco S.A.'], []);
    $c = app(ConferenciaParteDistribuicao::class);

    expect($c->precisaDaFicha($p))->toBeTrue()
        ->and($c->conferir($p)['nivel'])->toBe('provavel');
});

it('alerta só processo distribuído depois do início da vigilância; o histórico entra calado', function () {
    $this->artisan('tjsp:estrutura-vigilancia', ['--aplicar' => true])->assertSuccessful();
    Queue::fake();
    $cliente = Cliente::create(['user_id' => $this->user->id, 'documento' => '60746948000112', 'razao_social' => 'Banco Bradesco S.A.', 'ativo' => true]);
    App\Models\VigilanciaParte::create([
        'user_id' => $this->user->id, 'cliente_id' => $cliente->id, 'tribunal' => '8.26', 'grau' => 1,
        'status' => App\Models\VigilanciaParte::STATUS_ATIVA, 'frequencia_dias' => 7, 'preco_mensal' => 7, 'proxima_varredura_em' => now()->addDay(),
        'inicio_vigilancia_em' => now()->subDay(), 'cobrado_ate' => now()->addMonth(),
    ]);
    $processos = [];
    foreach (['40000000120258260100' => now()->subMonths(3), '40000000220268260100' => now()] as $numero => $quando) {
        App\Models\EprocDistribuicao::create(['tribunal' => '8.26', 'grau' => 1, 'numero_cnj' => $numero, 'distribuido_em' => $quando, 'dia_lista' => $quando->toDateString()]);
        $processos[$numero] = Processo::create(['user_id' => $this->user->id, 'cliente_id' => $cliente->id, 'numero_cnj' => $numero, 'tribunal' => '8.26', 'grau' => 1,
            'extras' => ['correspondencia' => 'nome', 'partes_documentos' => [[
                'nome' => 'Banco Bradesco S.A.', 'documento' => '60746948000112', 'polo' => 'réu',
            ]]]]);
    }

    $alertas = Mockery::mock(App\Services\AlertaCentralService::class);
    $alertas->shouldReceive('registrarAlertaMonitoramento')->once()->withArgs(fn ($a) => $a['processo_id'] === $processos['40000000220268260100']->id);
    foreach ($processos as $p) {
        (new App\Jobs\ConferirProcessoDistribuicaoJob($p->id))->handle(app(App\Services\Monitoramento\TribunalRouter::class), app(App\Services\Consultas\ProviderResolver::class), app(App\Services\Consultas\Persistencia\PersistenciaProcessos::class), app(ConferenciaParteDistribuicao::class), $alertas);
    }

    expect($processos['40000000120258260100']->fresh()->extras['conferencia']['nivel'])->toBe('confirmado');
});

it('ficha fechada (2º grau): provável com as partes da lista, nunca silêncio', function () {
    $p = conferenciaProcesso($this->user, ['documento' => '81858108691', 'razao_social' => 'José Geraldo Ferreira'], [],
        ['grau' => 2, 'polos' => ['autor' => 'JOSE GERALDO FERREIRA', 'reu' => 'MERCADO PAGO LTDA | MERCADOLIVRE LTDA']]);
    $p->extras = array_merge($p->extras, ['ficha_indisponivel' => true]);
    $p->save();

    $r = app(ConferenciaParteDistribuicao::class)->conferir($p);

    expect($r['nivel'])->toBe('provavel')
        ->and($r['informacoes']['outras_partes'])->toBe(['reu: MERCADO PAGO LTDA', 'reu: MERCADOLIVRE LTDA']);
});
