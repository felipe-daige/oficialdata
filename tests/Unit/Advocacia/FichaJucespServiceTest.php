<?php

use App\Jobs\EmitirFichaJucespJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\FichaJucespService;
use Illuminate\Support\Facades\Queue;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Emissão da ficha da JUCESP por NIRE — a 2ª chamada paga.
 *
 * O smoke de 2026-07-30 mediu 4 CNPJs: só 1 devolveu a ficha direto; nos outros 3 a consulta por
 * CNPJ fez BUSCA e trouxe os NIREs. Daí a ação explícita, no padrão da paginação sob demanda.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.jucesp.preco_ficha_nire', 0.50);
});

/** Resultado com o bloco da JUCESP no shape que a fonte grava. */
function resultadoJucesp(array $bloco, ?User $user = null): ConsultaResultado
{
    $user ??= User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => null,
        'status' => 'concluido',
        'total_participantes' => 1,
        'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => ['jucesp_ficha'],
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => null,
        'cliente_id' => null,
        'status' => 'sucesso',
        'resultado_dados' => [
            'jucesp_ficha' => $bloco,
            '_alvo_contexto' => ['documento' => '60242518000163', 'tipo_pessoa' => 'PJ'],
        ],
    ]);
}

/** Bloco do caso real: busca por CNPJ devolveu 2 NIREs e nenhuma ficha (L.LOPES). */
function blocoBuscaJucesp(): array
{
    return [
        'status_consulta' => 'INDETERMINADO',
        'identificadores' => ['nome' => 'L. LOPES INDUSTRIA E COMERCIO LTDA', 'nire' => '35221999891'],
        'outras_empresas' => [['nire' => '35602168782', 'nome' => 'L.LOPES INDUSTRIA E COMERCIO LTDA']],
        'total_encontradas' => 2,
        'mensagem' => 'A JUCESP localizou a empresa mas não emitiu a ficha cadastral',
    ];
}

test('a busca por CNPJ oferece os dois NIREs, ao preço configurado', function () {
    $o = app(FichaJucespService::class)->orcamento(resultadoJucesp(blocoBuscaJucesp()));

    expect($o['nires'])->toHaveCount(2)
        ->and($o['nires'][0]['nire'])->toBe('35221999891')
        ->and($o['nires'][1]['nire'])->toBe('35602168782')
        // O nome vai junto porque o NIRE sozinho não diz qual registro é qual.
        ->and($o['nires'][1]['nome'])->toBe('L.LOPES INDUSTRIA E COMERCIO LTDA')
        ->and($o['preco'])->toBe(0.5)
        ->and($o['preco_label'])->toBe('R$ 0,50');
});

test('ficha já em mãos não é oferecida de novo', function () {
    // Nada a vender quando a consulta por CNPJ já emitiu (1 de 4 casos medidos).
    $comFicha = resultadoJucesp([
        'status_consulta' => 'SUCESSO',
        'identificadores' => ['nome' => 'VEDALL LTDA', 'nire' => '35226384711'],
        'dados' => ['tipo_societario' => 'SOCIEDADE EMPRESÁRIA LIMITADA'],
        'participantes' => [['nome' => 'SOCIO UM']],
    ]);

    expect(app(FichaJucespService::class)->orcamento($comFicha))->toBeNull();
});

test('busca sem NIRE nenhum não oferece emissão', function () {
    $semNire = resultadoJucesp(['status_consulta' => 'NAO_ENCONTRADO', 'mensagem' => 'Nenhum cadastro']);

    expect(app(FichaJucespService::class)->orcamento($semNire))->toBeNull();
});

test('NIRE duplicado entre principal e outras_empresas não vira duas opções', function () {
    $r = resultadoJucesp([
        'identificadores' => ['nire' => '35221999891', 'nome' => 'ACME'],
        'outras_empresas' => [['nire' => '35.221.999.891', 'nome' => 'ACME']],
    ]);

    expect(app(FichaJucespService::class)->orcamento($r)['nires'])->toHaveCount(1);
});

test('emitir debita o preço, cria o lote e enfileira o job', function () {
    Queue::fake();
    $user = User::factory()->create();
    app(App\Services\SaldoService::class)->add($user, 10.0, 'manual_add', 'saldo de teste');
    $r = resultadoJucesp(blocoBuscaJucesp(), $user);

    $lote = app(FichaJucespService::class)->iniciar($user->fresh(), $r, '35602168782');

    expect((float) $lote->creditos_cobrados)->toBe(0.5)
        ->and($lote->status)->toBe('processando')
        ->and($lote->resultado_resumo['modo'])->toBe('emissao_ficha_jucesp')
        ->and($lote->resultado_resumo['nire'])->toBe('35602168782')
        ->and($lote->resultado_resumo['resultado_origem_id'])->toBe($r->getKey())
        ->and(app(App\Services\SaldoService::class)->getBalance($user->fresh()))->toBe(9.5);

    Queue::assertPushed(EmitirFichaJucespJob::class, fn ($job) => $job->nire === '35602168782'
        && $job->resultadoId === $r->getKey()
        && $job->preco === 0.5);
});

test('NIRE que não veio na busca é recusado sem cobrar', function () {
    // Guard contra NIRE arbitrário vindo da tela: cobraria uma consulta que o usuário não fez.
    Queue::fake();
    $user = User::factory()->create();
    app(App\Services\SaldoService::class)->add($user, 10.0, 'manual_add', 'saldo de teste');
    $r = resultadoJucesp(blocoBuscaJucesp(), $user);

    expect(fn () => app(FichaJucespService::class)->iniciar($user->fresh(), $r, '99999999999'))
        ->toThrow(RuntimeException::class, 'não está entre os encontrados');

    expect(app(App\Services\SaldoService::class)->getBalance($user->fresh()))->toBe(10.0);
    Queue::assertNothingPushed();
});

test('emissão em andamento trava o clique duplo', function () {
    Queue::fake();
    $user = User::factory()->create();
    app(App\Services\SaldoService::class)->add($user, 10.0, 'manual_add', 'saldo de teste');
    $r = resultadoJucesp(blocoBuscaJucesp(), $user);
    $servico = app(FichaJucespService::class);

    $servico->iniciar($user->fresh(), $r, '35221999891');

    expect($servico->emAndamento($r))->toBeTrue()
        ->and(fn () => $servico->iniciar($user->fresh(), $r, '35602168782'))
        ->toThrow(RuntimeException::class, 'emissão de ficha em andamento');

    // Debitou uma vez só.
    expect(app(App\Services\SaldoService::class)->getBalance($user->fresh()))->toBe(9.5);
});

test('sem saldo não chama a origem nem cria lote', function () {
    Queue::fake();
    $user = User::factory()->create();
    $r = resultadoJucesp(blocoBuscaJucesp(), $user);

    expect(fn () => app(FichaJucespService::class)->iniciar($user->fresh(), $r, '35221999891'))
        ->toThrow(RuntimeException::class, 'Saldo insuficiente');

    Queue::assertNothingPushed();
    expect(ConsultaLote::where('user_id', $user->id)->count())->toBe(1); // só o lote original
});

/**
 * 2026-07-30: a ficha simples saiu da vitrine e a emissão passou a produzir a COMPLETA. O botão tem
 * de continuar aparecendo em resultado comprado ANTES disso, cujo bloco de busca é `jucesp_ficha` —
 * senão o cliente perde a emissão que já pagou para poder fazer.
 */
test('oferta sobrevive ao bloco antigo: busca em jucesp_ficha ainda rende emissão', function () {
    // O helper grava o bloco justamente sob `jucesp_ficha` — é o formato do resultado antigo.
    $resultado = resultadoJucesp([
        'status_consulta' => 'INDETERMINADO',
        'identificadores' => ['nire' => '35300158814', 'nome' => 'ACME LTDA'],
        'outras_empresas' => [['nire' => '35500030081', 'nome' => 'ACME FILIAL']],
    ]);

    $orcamento = app(App\Services\Consultas\FichaJucespService::class)->orcamento($resultado);

    expect($orcamento)->not->toBeNull()
        ->and(array_column($orcamento['nires'], 'nire'))->toBe(['35300158814', '35500030081']);
});

test('bloco novo da completa tem precedência sobre o antigo da simples', function () {
    $resultado = resultadoJucesp([
        'status_consulta' => 'INDETERMINADO',
        'identificadores' => ['nire' => '35300158814', 'nome' => 'ACME LTDA'],
    ]);

    // Ficha COMPLETA já em mãos no mesmo resultado: não há o que emitir de novo, e a oferta some.
    $dados = (array) $resultado->resultado_dados;
    $dados['jucesp_completa'] = [
        'status_consulta' => 'SUCESSO',
        'identificadores' => ['nire' => '35300158814', 'nome' => 'ACME LTDA'],
        'dados' => ['objeto_social' => 'HOLDING'],
        'participantes' => [['nome' => 'SOCIO UM']],
    ];
    $resultado->resultado_dados = $dados;
    $resultado->save();

    expect(app(App\Services\Consultas\FichaJucespService::class)->orcamento($resultado->fresh()))->toBeNull();
});
