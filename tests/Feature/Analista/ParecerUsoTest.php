<?php

use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\ContatoMarketing;
use App\Models\EventoUso;
use App\Models\ParecerUso;
use App\Models\RelatorioPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Models\UsuarioEstado;
use App\Services\Analista\AnalistaParecer;
use App\Services\Analista\DossieUsuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/** Respostas fixas: nenhuma chamada paga de IA na suíte. */
function parecerRespostaFixa(array $conteudo = [], int $in = 8000, int $out = 300): array
{
    return [
        'texto' => json_encode($conteudo + [
            'diagnostico' => 'Cadastrou e nunca consultou.', 'acao' => 'credito', 'valor' => 20, 'mensagem' => 'Oi, tudo bem?',
        ]),
        'tokens_entrada' => $in, 'tokens_saida' => $out,
    ];
}

function parecerServico(?array &$chamadas = null, array $conteudo = []): AnalistaParecer
{
    $chamadas = [];
    $ref = &$chamadas;

    return new AnalistaParecer(function ($modelo, $instrucao, $entrada) use (&$ref, $conteudo) {
        $ref[] = compact('modelo', 'instrucao', 'entrada');

        return parecerRespostaFixa($conteudo);
    });
}

function parecerUsuario(): User
{
    $user = User::factory()->create();
    Account::create(['owner_user_id' => $user->id, 'nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

it('monta o dossie com o historico de contato e de credito', function () {
    $user = parecerUsuario();
    ContatoMarketing::create(['user_id' => $user->id, 'canal' => 'whatsapp', 'resultado' => 'sem_resposta', 'anotacao' => 'ligar CPF 123.456.789-09', 'contatado_em' => now()->subDays(3)]);
    SaldoTransacao::create(['user_id' => $user->id, 'amount' => 20, 'balance_after' => 20, 'type' => 'credito_campanha']);
    ConsultaLote::create(['user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 3, 'fontes_selecionadas' => ['cnd_federal', 'cndt']]);

    $dossie = DossieUsuario::montar($user);

    expect($dossie)->toHaveKeys(['extrato', 'lotes', 'fontes_escolhidas', 'pedidos', 'eventos', 'contatos', 'credito_concedido'])
        ->and($dossie['contatos'][0]['resultado'])->toBe('sem_resposta')
        ->and($dossie['credito_concedido']['concessoes'])->toHaveCount(1)
        ->and($dossie['fontes_escolhidas'])->toBe(['cnd_federal' => 1, 'cndt' => 1]);
});

it('nao leva documento de terceiro ao dossie, em nenhum dos caminhos', function () {
    $user = parecerUsuario();
    $docs = ['12345678909', '123.456.789-09', '12345678000195', '12.345.678/0001-95'];
    $plantado = implode(' ', $docs);

    ContatoMarketing::create(['user_id' => $user->id, 'canal' => 'email', 'resultado' => 'pendente', 'anotacao' => $plantado, 'contatado_em' => now()]);
    // Lote: fonte "escolhida" que é um documento, ao lado de uma chave real do catálogo.
    ConsultaLote::create(['user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 1, 'fontes_selecionadas' => ['cnd_federal', '123.456.789-09', '12345678000195']]);
    // Evento: documento em tipo, tela e contexto.
    foreach ([['tipo' => 'tela_vista', 'tela' => '/app/x/12345678909', 'contexto' => ['alvo' => '123.456.789-09']], ['tipo' => '12.345.678/0001-95', 'tela' => null, 'contexto' => null]] as $e) {
        EventoUso::create($e + ['user_id' => $user->id, 'criado_em' => now()]);
    }
    // Pedido: documento e nome do alvo (terceiro), e documento em tipo/status.
    RelatorioPedido::create(['user_id' => $user->id, 'tipo' => '12345678909', 'status' => '12.345.678/0001-95', 'documento' => '12345678909', 'nome_informado' => 'Fulano de Tal 123.456.789-09', 'tipo_pessoa' => 'pf', 'finalidade' => 'teste', 'preco_cobrado' => 10]);

    $json = json_encode(DossieUsuario::montar($user), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    foreach ($docs as $doc) {
        expect($json)->not->toContain($doc);
    }
    expect($json)->not->toContain('Fulano')
        ->and(preg_match('/\d{3}\.?\d{3}\.?\d{3}-?\d{2}|\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}/', $json))->toBe(0)
        ->and(DossieUsuario::montar($user)['fontes_escolhidas'])->toBe(['cnd_federal' => 1]);
});

it('descarta o parecer vazio ou incompleto sem gravar, mas deixa o custo no log', function (string $texto) {
    \Illuminate\Support\Facades\Log::spy();
    $servico = new AnalistaParecer(fn () => ['texto' => $texto, 'tokens_entrada' => 1117, 'tokens_saida' => 448]);

    expect(fn () => $servico->gerar(parecerUsuario(), UsuarioEstado::NUNCA_RODOU))->toThrow(RuntimeException::class)
        ->and(ParecerUso::count())->toBe(0);

    \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->withArgs(fn ($msg, $ctx = []) => str_contains($msg, 'descartado')
        && $ctx['tokens_entrada'] === 1117 && $ctx['tokens_saida'] === 448 && $ctx['custo_brl'] > 0 && $ctx['modelo'] === 'gpt-6-luna')->once();
})->with([
    'json vazio' => ['{}'],
    'sem diagnostico' => ['{"acao":"credito","valor":20,"mensagem":"oi"}'],
    'sem acao' => ['{"diagnostico":"algo","valor":0,"mensagem":""}'],
    'diagnostico em branco' => ['{"diagnostico":"  ","acao":"conversa"}'],
    'recusa sem json' => [''],
]);

it('grava o parecer com custo em reais e tokens', function () {
    $user = parecerUsuario();

    $parecer = parecerServico($chamadas)->gerar($user, UsuarioEstado::NUNCA_RODOU);

    // 8000 x US$ 0,10 + 300 x US$ 0,50 por milhão, no câmbio do config.
    $esperado = round((8000 * 0.10 + 300 * 0.50) / 1_000_000 * (float) config('cartorio.leitura_matricula.cambio_usd_brl'), 4);
    expect($parecer->custo_brl)->toBeGreaterThan(0)->and($parecer->custo_brl)->toBe($esperado)
        ->and($parecer->tokens_entrada)->toBe(8000)->and($parecer->tokens_saida)->toBe(300)
        ->and($parecer->modelo)->toBe('gpt-6-luna')->and($parecer->decisao)->toBe('pendente')
        ->and($parecer->acao_proposta)->toBe('credito')->and($parecer->valor_proposto)->toBe(20.0)
        ->and($chamadas)->toHaveCount(1);
});

it('aceita "sem credito" como acao proposta', function () {
    $parecer = parecerServico($c, ['acao' => 'conversa', 'valor' => 20])->gerar(parecerUsuario(), UsuarioEstado::PAGOU_SALDO_PARADO);

    expect($parecer->acao_proposta)->toBe('conversa')->and($parecer->valor_proposto)->toBe(0.0);
});

it('limita o credito ao padrao e rejeita acao fora do enum', function () {
    $alto = parecerServico($c, ['acao' => 'credito', 'valor' => 500])->gerar(parecerUsuario(), UsuarioEstado::NUNCA_RODOU);
    $estranha = parecerServico($c, ['acao' => 'ligar_de_madrugada'])->gerar(parecerUsuario(), UsuarioEstado::NUNCA_RODOU);

    expect($alto->valor_proposto)->toBe(20.0)->and($estranha->acao_proposta)->toBe('nenhuma')->and($estranha->valor_proposto)->toBe(0.0);
});

it('nao gera parecer novo para quem ja tem pendente no mesmo estado', function () {
    $user = parecerUsuario();
    $servico = parecerServico($chamadas);

    $a = $servico->gerar($user, UsuarioEstado::NUNCA_RODOU);
    $b = $servico->gerar($user, UsuarioEstado::NUNCA_RODOU);

    expect($b->id)->toBe($a->id)->and($chamadas)->toHaveCount(1)
        ->and(ParecerUso::where('user_id', $user->id)->count())->toBe(1);

    // Outro estado, ou o anterior já decidido, abre parecer novo.
    $servico->gerar($user, UsuarioEstado::UMA_VEZ_E_SUMIU);
    $a->update(['decisao' => 'recusado']);
    $servico->gerar($user, UsuarioEstado::NUNCA_RODOU);
    expect(ParecerUso::where('user_id', $user->id)->count())->toBe(3);
});

it('nao escreve emoji na mensagem proposta', function () {
    $parecer = parecerServico($c, ['mensagem' => "Oi \u{1F600} tudo bem? \u{1F680}\u{2728} Posso ajudar \u{1F44D}\u{1F3FD}"])
        ->gerar(parecerUsuario(), UsuarioEstado::NUNCA_RODOU);

    expect($parecer->mensagem_proposta)->toBe('Oi tudo bem? Posso ajudar')
        ->and(preg_match('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $parecer->mensagem_proposta))->toBe(0);
});

it('nao gera parecer para ativo e nao chama o provedor', function () {
    $servico = parecerServico($chamadas);

    expect(fn () => $servico->gerar(parecerUsuario(), UsuarioEstado::ATIVO))->toThrow(InvalidArgumentException::class)
        ->and($chamadas)->toBe([])->and(ParecerUso::count())->toBe(0);
});

it('manda ao modelo o aviso de que o titular pode ler e nenhum documento', function () {
    $user = parecerUsuario();
    ContatoMarketing::create(['user_id' => $user->id, 'canal' => 'email', 'resultado' => 'pendente', 'anotacao' => 'CNPJ 12345678000195', 'contatado_em' => now()]);

    parecerServico($chamadas)->gerar($user, UsuarioEstado::NUNCA_RODOU);

    expect($chamadas[0]['instrucao'])->toContain('direito de lê-la')->toContain('Sem emoji')
        ->and($chamadas[0]['entrada'])->not->toContain('12345678000195');
});

it('o comando respeita o limite, pula ativo e ordena so dentro de cada estado', function () {
    Http::fake(); // qualquer HTTP real seria falha
    // dayOfYear 4: a rotação começa em parou_pos_falha (4 % 4 = 0); a ordem inteira é checada abaixo.
    \Illuminate\Support\Carbon::setTestNow('2026-01-04 10:00');
    $alvos = [];
    foreach ([
        [UsuarioEstado::ATIVO, 99], [UsuarioEstado::UMA_VEZ_E_SUMIU, 0], [UsuarioEstado::UMA_VEZ_E_SUMIU, 0],
        [UsuarioEstado::NUNCA_RODOU, 10], [UsuarioEstado::NUNCA_RODOU, 40], [UsuarioEstado::PAROU_POS_FALHA, 5],
    ] as $i => [$estado, $prio]) {
        $u = parecerUsuario();
        UsuarioEstado::create(['user_id' => $u->id, 'estado' => $estado, 'entrou_em' => now(), 'prioridade' => $prio]);
        $alvos[$i] = $u;
    }

    $chamadas = [];
    app()->instance(AnalistaParecer::class, new AnalistaParecer(function ($m, $i, $entrada) use (&$chamadas) {
        $chamadas[] = $entrada;

        return parecerRespostaFixa();
    }));

    Artisan::call('analista:parecer', ['--limite' => 3]);

    $estados = ParecerUso::orderBy('id')->pluck('estado')->all();
    expect(ParecerUso::count())->toBe(3)
        ->and(ParecerUso::where('estado', UsuarioEstado::ATIVO)->count())->toBe(0)
        // Rodízio entre estados: a prioridade 40 de nunca_rodou não passa à frente dos zeros de outro estado.
        ->and($estados)->toBe([UsuarioEstado::PAROU_POS_FALHA, UsuarioEstado::UMA_VEZ_E_SUMIU, UsuarioEstado::NUNCA_RODOU])
        // Dentro de nunca_rodou vence quem tem maior prioridade.
        ->and(ParecerUso::where('estado', UsuarioEstado::NUNCA_RODOU)->value('user_id'))->toBe($alvos[4]->id);

    // Segunda passada não repete quem já tem pendente.
    Artisan::call('analista:parecer', ['--limite' => 10]);
    expect(ParecerUso::count())->toBe(6 - 1)->and(ParecerUso::where('user_id', $alvos[0]->id)->count())->toBe(0);
    Http::assertNothingSent();
    \Illuminate\Support\Carbon::setTestNow();
});

it('o ponto de partida gira e todo estado e alcancado em dias seguidos', function () {
    $porEstado = [];
    foreach ([UsuarioEstado::PAROU_POS_FALHA, UsuarioEstado::PAGOU_SALDO_PARADO, UsuarioEstado::UMA_VEZ_E_SUMIU, UsuarioEstado::NUNCA_RODOU] as $estado) {
        foreach (range(1, 6) as $i) {
            $u = parecerUsuario();
            UsuarioEstado::create(['user_id' => $u->id, 'estado' => $estado, 'entrou_em' => now(), 'prioridade' => $i]);
        }
    }
    app()->instance(AnalistaParecer::class, new AnalistaParecer(fn () => parecerRespostaFixa()));

    $alcancados = [];
    foreach (range(0, 3) as $d) {
        \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-11-05 10:00')->addDays($d));
        ParecerUso::query()->delete();
        Artisan::call('analista:parecer', ['--limite' => 3]);
        $dia = ParecerUso::pluck('estado')->unique()->all();
        expect($dia)->toHaveCount(3);
        $alcancados = array_merge($alcancados, $dia);
    }
    \Illuminate\Support\Carbon::setTestNow();

    expect(array_unique($alcancados))->toContain(UsuarioEstado::NUNCA_RODOU)
        ->and(array_unique($alcancados))->toHaveCount(4);
});
