<?php

use App\Models\CalculoAtualizacao;
use App\Models\Cliente;
use App\Models\IndiceEconomicoCache;
use App\Models\Processo;
use App\Models\User;
use App\Services\Correcao\BcbClient;
use App\Services\Correcao\IpeadataClient;
use App\Services\Correcao\PreviaValorDoProcesso;
use App\Services\Correcao\SidraClient;
use App\Services\Monitoramento\PolosProcesso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

/**
 * Cálculo judicial a partir do processo — os dois produtos passando a se conhecer.
 *
 * Spec: docs/verticais/advocacia/feats/calculo-judicial-no-processo.md
 */
beforeEach(function () {
    // Mesmo padrão da suíte de correção: clientes de índice offline + série semeada no banco.
    // Sem isto o teste depende de rede e o resultado deixa de ser determinístico.
    $this->mock(IpeadataClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    $this->mock(SidraClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));
    $this->mock(BcbClient::class)
        ->shouldReceive('buscarSerie')->andThrow(new RuntimeException('offline'));

    Cache::flush();
    IndiceEconomicoCache::insert([
        ['indice' => 'ipca', 'mes_referencia' => '2019-12-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'ipca', 'mes_referencia' => '2024-12-01', 'valor' => 150, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2019-12-01', 'valor' => 100, 'created_at' => now(), 'updated_at' => now()],
        ['indice' => 'selic', 'mes_referencia' => '2024-12-01', 'valor' => 150, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->user = User::factory()->create();
});

/**
 * `user_id` fica FORA do fillable de CalculoAtualizacao de propósito (o dono vem do usuário
 * autenticado, nunca do payload) — no teste ele é atribuído à mão, como o controller faz.
 */
function calculoDoProcesso(int $userId, string $titulo, string $numero): CalculoAtualizacao
{
    $calculo = new CalculoAtualizacao([
        'titulo' => $titulo,
        'numero_processo' => $numero,
        'valor_causa_base_cents' => 0,
    ]);
    $calculo->user_id = $userId;
    $calculo->save();

    return $calculo;
}

function processoParaCalculo(int $userId, array $atributos = []): Processo
{
    return Processo::create(array_merge([
        'user_id' => $userId,
        'numero_cnj' => '10018942920198260357',
        'numero_formatado' => '1001894-29.2019.8.26.0357',
        'tribunal' => '8.26',
        'classe' => 'Procedimento Comum Cível',
        'valor_acao' => 10000.00,
        'distribuicao_em' => '2020-01-15 10:00:00',
        'polos' => [
            'reqdo' => 'Usina Conquista do Pontal S/A Advogado:  Luiz Felipe Lelis Costa   Advogada:  Maitê Campos',
            'reqte' => 'Grazielli Aparecida Ruano Perez Advogado:  Luiz Claúdio Ubida de Souza',
        ],
    ], $atributos));
}

test('o botao leva ao formulario com valor, data-base, numero e partes ja preenchidos', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'nome' => 'Acme', 'ativo' => true,
    ]);
    $processo = processoParaCalculo($this->user->id, ['cliente_id' => $cliente->id]);

    $html = $this->actingAs($this->user)
        ->get('/app/atualizacao-judicial/novo?processo='.$processo->id)
        ->assertOk()
        ->getContent();

    // O estado vai para a tela num <script type="application/json"> — é o que o JS hidrata.
    preg_match('/id="assistente-dados">(.*?)<\/script>/s', $html, $m);
    $estado = json_decode($m[1] ?? '{}', true);

    $sugestoes = $estado['sugestoes'];
    expect($sugestoes['numero'])->toBe('1001894-29.2019.8.26.0357')
        ->and($sugestoes['cliente_id'])->toBe($cliente->id)
        ->and($sugestoes['autora'])->toBe('Grazielli Aparecida Ruano Perez')
        ->and($sugestoes['re'])->toBe('Usina Conquista do Pontal S/A')
        ->and($sugestoes['valor_cents'])->toBe(1000000)
        ->and($sugestoes['distribuicao'])->toBe('2020-01-15')
        ->and($html)->toContain('data-fluxo="atualizacao"')
        ->and($html)->toContain('Voltar ao processo')
        ->and($html)->not->toContain('data-campo="regime"');
});

test('processo de OUTRO usuario nao preenche nada', function () {
    $outro = User::factory()->create();
    $processo = processoParaCalculo($outro->id);

    $html = $this->actingAs($this->user)
        ->get('/app/atualizacao-judicial/novo?processo='.$processo->id)
        ->assertOk()
        ->getContent();

    preg_match('/id="assistente-dados">(.*?)<\/script>/s', $html, $m);
    $estado = json_decode($m[1] ?? '{}', true);

    expect($estado['sugestoes'])->toBeNull()
        ->and($html)->not->toContain('data-calculo-retorno');
});

test('processo sem valor da acao abre o formulario sem lancamento semeado', function () {
    $processo = processoParaCalculo($this->user->id, ['valor_acao' => null]);

    $html = $this->actingAs($this->user)
        ->get('/app/atualizacao-judicial/novo?processo='.$processo->id)
        ->assertOk()
        ->getContent();

    preg_match('/id="assistente-dados">(.*?)<\/script>/s', $html, $m);
    $estado = json_decode($m[1] ?? '{}', true);

    // O número e as partes ainda servem — o que não existe é o valor.
    expect($estado['sugestoes']['numero'])->toBe('1001894-29.2019.8.26.0357')
        ->and($estado['sugestoes']['valor_cents'])->toBe(0);
});

test('a previa corrige o valor da causa sem juros, multa ou honorarios', function () {
    $processo = processoParaCalculo($this->user->id);

    // IPCA 100 → 150 entre a distribuição e o último ponto da série: +50%.
    $previa = app(PreviaValorDoProcesso::class)->calcular($processo);

    expect($previa)->not->toBeNull()
        ->and($previa['base_cents'])->toBe(1000000)
        ->and($previa['total_cents'])->toBe(1500000)
        ->and($previa['correcao_cents'])->toBe(500000);
});

test('a previa nao aparece sem valor da acao nem sem data de distribuicao', function () {
    $servico = app(PreviaValorDoProcesso::class);

    expect($servico->calcular(processoParaCalculo($this->user->id, ['valor_acao' => null])))->toBeNull();

    $semData = processoParaCalculo($this->user->id, [
        'numero_cnj' => '10018942920198260358',
        'distribuicao_em' => null,
    ]);

    expect($servico->calcular($semData))->toBeNull();
});

test('a previa aparece na tela do processo e nao persiste calculo nenhum', function () {
    $processo = processoParaCalculo($this->user->id);

    $this->actingAs($this->user)
        ->get('/app/processos/'.$processo->id)
        ->assertOk()
        ->assertSee('Valor da causa corrigido')
        ->assertSee('Atualizar este valor')
        // A base tem que estar declarada: o número circula fora do produto.
        ->assertSee('Sem juros, multa ou honorários', false)
        // No celular o mesmo valor vem numa linha que abre ao toque.
        ->assertSee('data-processo-valor-celular', false);

    expect(CalculoAtualizacao::count())->toBe(0);
});

test('calculos deste processo casam por digitos e respeitam o dono', function () {
    $processo = processoParaCalculo($this->user->id);

    // Mesmo processo, número escrito de dois jeitos — os dois têm que casar.
    $comMascara = calculoDoProcesso($this->user->id, 'Cálculo com máscara', '1001894-29.2019.8.26.0357');
    $semMascara = calculoDoProcesso($this->user->id, 'Cálculo sem máscara', '10018942920198260357');

    // Cálculo de outra conta com o MESMO número nunca pode vazar para esta tela.
    $outro = User::factory()->create();
    calculoDoProcesso($outro->id, 'Cálculo de outra conta', '1001894-29.2019.8.26.0357');

    $this->actingAs($this->user)
        ->get('/app/processos/'.$processo->id)
        ->assertOk()
        ->assertSee('Cálculos deste processo')
        ->assertSee('Cálculo com máscara')
        ->assertSee('Cálculo sem máscara')
        ->assertDontSee('Cálculo de outra conta');

    expect([$comMascara->id, $semMascara->id])->toHaveCount(2);
});

test('o calculo salvo aponta de volta para o processo do acervo', function () {
    $processo = processoParaCalculo($this->user->id);

    $calculo = calculoDoProcesso($this->user->id, 'Atualização', '1001894-29.2019.8.26.0357');

    $this->actingAs($this->user)
        ->get('/app/atualizacao-judicial/'.$calculo->id)
        ->assertOk()
        ->assertSee('Processo no seu acervo')
        ->assertSee('/app/processos/'.$processo->id, false);
});

test('numero parcial no calculo nao inventa vinculo com processo do acervo', function () {
    processoParaCalculo($this->user->id);

    // 7 dígitos: casaria por prefixo com qualquer processo daquele sequencial.
    $calculo = calculoDoProcesso($this->user->id, 'Cálculo avulso', '1001894');

    $this->actingAs($this->user)
        ->get('/app/atualizacao-judicial/'.$calculo->id)
        ->assertOk()
        ->assertDontSee('Processo no seu acervo');
});

test('o custo de processo herda numero e titulo, mas nunca o valor da causa', function () {
    $processo = processoParaCalculo($this->user->id);

    $html = $this->actingAs($this->user)
        ->get('/app/custo-processo/novo?processo='.$processo->id)
        ->assertOk()
        ->getContent();

    preg_match('/id="custo-estado">(.*?)<\/script>/s', $html, $m);
    $estado = json_decode($m[1] ?? '{}', true);

    expect($estado['numero_processo'] ?? null)->toBe('1001894-29.2019.8.26.0357')
        // Nenhum item de custo semeado: o valor da causa não é insumo desta calculadora.
        ->and($estado['itens'] ?? [])->toBe([]);
});

test('polo que a fonte nao declarou fica vazio em vez de chutar a parte', function () {
    $polos = app(PolosProcesso::class);

    $semPassivo = processoParaCalculo($this->user->id, [
        'numero_cnj' => '10018942920198260359',
        'polos' => ['reqte' => 'Fulano de Tal Advogado: Ciclano'],
    ]);

    expect($polos->autora($semPassivo))->toBe('Fulano de Tal')
        ->and($polos->re($semPassivo))->toBeNull();

    // Abreviação fora do vocabulário não vira parte nenhuma.
    $desconhecido = processoParaCalculo($this->user->id, [
        'numero_cnj' => '10018942920198260360',
        'polos' => ['tercinteressado' => 'Beltrano'],
    ]);

    expect($polos->autora($desconhecido))->toBeNull()
        ->and($polos->re($desconhecido))->toBeNull();
});

test('ficha oferece os dois assistentes e inclui custos salvos apenas da conta', function () {
    $processo = processoParaCalculo($this->user->id);
    $custo = new \App\Models\CalculoCustoProcesso([
        'titulo' => 'Custo associado', 'numero_processo' => $processo->numero_formatado,
    ]);
    $custo->user_id = $this->user->id;
    $custo->save();
    $outro = new \App\Models\CalculoCustoProcesso([
        'titulo' => 'Custo de outra conta', 'numero_processo' => $processo->numero_cnj,
    ]);
    $outro->user_id = User::factory()->create()->id;
    $outro->save();
    $this->actingAs($this->user)->get('/app/processos/'.$processo->id)
        ->assertOk()->assertSee('fluxo=sentenca')->assertSee('fluxo=atualizacao')
        ->assertSee('Custo associado')->assertDontSee('Custo de outra conta')
        ->assertSee('/app/custo-processo/'.$custo->id, false);
    $this->get('/app/custo-processo/'.$custo->id)->assertOk()
        ->assertSee('Voltar ao processo')->assertSee('/app/processos/'.$processo->id, false);
});
