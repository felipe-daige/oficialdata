<?php

use App\Models\EventoUso;
use App\Models\ParecerUso;
use App\Models\User;
use App\Models\UsuarioEstado;
use App\Services\Comercial\ResumoOperacao;
use App\Services\Whatsapp\EvolutionWhatsappService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

/** Pessoa no estado, com parecer pendente. `$paga`: já comprou e entrou no estado há `$entrouHa` horas. */
function pessoaComParecer(string $estado, int $prioridade, string $email, float $paga = 0.0, int $entrouHa = 72): ParecerUso
{
    $user = User::factory()->create(['email' => $email]);
    UsuarioEstado::create([
        'user_id' => $user->id, 'estado' => $estado, 'entrou_em' => now()->subHours($entrouHa),
        'prioridade' => $prioridade, 'motivo' => ['total_pago' => $paga],
    ]);

    return ParecerUso::create([
        'user_id' => $user->id, 'estado' => $estado, 'texto' => "Diagnóstico de {$email}. Segunda frase que não deve aparecer.",
        'acao_proposta' => ParecerUso::ACAO_CONVERSA, 'valor_proposto' => 0, 'mensagem_proposta' => 'Oi', 'decisao' => ParecerUso::PENDENTE,
    ]);
}

function desistiu(ParecerUso $p, int $horasAtras = 1): void
{
    EventoUso::create([
        'user_id' => $p->user_id, 'sessao_id' => 's'.$p->id, 'tipo' => EventoUso::CUSTO_SEM_EXECUTAR,
        'contexto' => ['fontes' => ['cndt']], 'criado_em' => now()->subHours($horasAtras),
    ]);
}

beforeEach(function () {
    $this->travelTo(now()->setTimezone('America/Sao_Paulo')->setTime(12, 0));
    config(['analista.aviso_ativo' => true, 'resumo.whatsapp' => '5567999990000', 'analista.recomendacoes_dia' => 3, 'analista.recomendacoes_resumo' => 2]);
});

function textoDiario(): string
{
    return (string) app(ResumoOperacao::class)->texto(ResumoOperacao::DIARIO);
}

it('poe no maximo duas recomendacoes no resumo diario', function () {
    foreach ([10, 90, 50, 70, 30] as $i => $prio) {
        pessoaComParecer(UsuarioEstado::PAROU_POS_FALHA, $prio, "p{$prio}@x.com");
    }

    $texto = textoDiario();

    expect($texto)->toContain('p90@x.com')->toContain('p70@x.com')
        ->not->toContain('p50@x.com')->not->toContain('p10@x.com')
        ->toContain('/app/admin/analista/')->toContain('2 recomendações')
        ->not->toContain('Segunda frase');
});

it('ordena dentro do estado e deixa o estado de prioridade zero aparecer', function () {
    pessoaComParecer(UsuarioEstado::PAROU_POS_FALHA, 95, 'falha-alta@x.com');
    pessoaComParecer(UsuarioEstado::PAROU_POS_FALHA, 90, 'falha-media@x.com');
    pessoaComParecer(UsuarioEstado::UMA_VEZ_E_SUMIU, 0, 'sumiu-zero@x.com');

    $texto = textoDiario();

    expect($texto)->toContain('sumiu-zero@x.com')->toContain('falha-alta@x.com')->not->toContain('falha-media@x.com');
});

it('nunca recomenda quem esta ativo', function () {
    pessoaComParecer(UsuarioEstado::ATIVO, 91, 'ativo@x.com');
    pessoaComParecer(UsuarioEstado::NUNCA_RODOU, 1, 'nunca@x.com');

    $texto = textoDiario();

    expect($texto)->toContain('nunca@x.com')->not->toContain('ativo@x.com');
});

it('uma fila so de ativos nao gera aviso, nem no resumo nem no imediato', function () {
    $p = pessoaComParecer(UsuarioEstado::ATIVO, 91, 'so-ativo@x.com', 100.0, 1);
    desistiu($p, 1);
    $whatsapp = $this->mock(EvolutionWhatsappService::class);
    $whatsapp->shouldNotReceive('enviarTexto');

    Artisan::call('analista:avisar --enviar');

    expect(app(ResumoOperacao::class)->texto(ResumoOperacao::DIARIO))->toBeNull()
        ->and($p->fresh()->avisado_em)->toBeNull();
});

it('ignora parecer de quem ja saiu do estado', function () {
    $p = pessoaComParecer(UsuarioEstado::PAROU_POS_FALHA, 80, 'saiu@x.com');
    UsuarioEstado::where('user_id', $p->user_id)->update(['saiu_em' => now()]);

    expect(app(ResumoOperacao::class)->texto(ResumoOperacao::DIARIO))->toBeNull();
});

it('um dia sem movimento ainda manda a recomendacao', function () {
    pessoaComParecer(UsuarioEstado::PAROU_POS_FALHA, 80, 'sozinho@x.com');

    expect(textoDiario())->toContain('sozinho@x.com');
});

it('nao envia nada sem --enviar', function () {
    $p = pessoaComParecer(UsuarioEstado::PAGOU_SALDO_PARADO, 60, 'quente@x.com', 100.0, 1);
    $whatsapp = $this->mock(EvolutionWhatsappService::class);
    $whatsapp->shouldNotReceive('enviarTexto');

    Artisan::call('analista:avisar');

    expect(Artisan::output())->toContain('quente@x.com')
        ->and($p->fresh()->avisado_em)->toBeNull();
});

it('com --enviar manda uma recomendacao quente e marca avisado', function () {
    $p = pessoaComParecer(UsuarioEstado::PAGOU_SALDO_PARADO, 60, 'quente@x.com', 100.0, 1);
    $whatsapp = $this->mock(EvolutionWhatsappService::class);
    $whatsapp->shouldReceive('enviarTexto')->once()
        ->withArgs(fn ($n, $t) => $n === '5567999990000' && str_contains($t, 'quente@x.com'))->andReturn([]);

    Artisan::call('analista:avisar --enviar');

    expect($p->fresh()->avisado_em)->not->toBeNull();
});

it('so avisa na hora a classe quente', function () {
    pessoaComParecer(UsuarioEstado::PAGOU_SALDO_PARADO, 60, 'antigo@x.com', 100.0, 72);   // pagante, parou ha 3 dias
    pessoaComParecer(UsuarioEstado::NUNCA_RODOU, 60, 'novo-sem-pagar@x.com', 0.0, 1);       // recente, mas nunca pagou
    $velha = pessoaComParecer(UsuarioEstado::UMA_VEZ_E_SUMIU, 10, 'desistencia-velha@x.com');
    desistiu($velha, 10);                                                                    // desistiu ha 10 h
    $whatsapp = $this->mock(EvolutionWhatsappService::class);
    $whatsapp->shouldNotReceive('enviarTexto');

    Artisan::call('analista:avisar --enviar');

    expect(ParecerUso::whereNotNull('avisado_em')->count())->toBe(0);
});

it('avisa a desistencia no preco das ultimas horas', function () {
    $p = pessoaComParecer(UsuarioEstado::UMA_VEZ_E_SUMIU, 10, 'desistiu@x.com');
    desistiu($p, 2);
    $whatsapp = $this->mock(EvolutionWhatsappService::class);
    $whatsapp->shouldReceive('enviarTexto')->once()->andReturn([]);

    Artisan::call('analista:avisar --enviar');

    expect($p->fresh()->avisado_em)->not->toBeNull();
});

it('respeita um aviso imediato por hora', function () {
    $a = pessoaComParecer(UsuarioEstado::PAGOU_SALDO_PARADO, 60, 'a@x.com', 100.0, 1);
    $b = pessoaComParecer(UsuarioEstado::PAGOU_SALDO_PARADO, 50, 'b@x.com', 100.0, 1);
    $whatsapp = $this->mock(EvolutionWhatsappService::class);
    $whatsapp->shouldReceive('enviarTexto')->once()->andReturn([]);

    Artisan::call('analista:avisar --enviar');
    Artisan::call('analista:avisar --enviar');

    expect(ParecerUso::whereNotNull('avisado_em')->count())->toBe(1);

    $this->travelTo(now()->addMinutes(61));
    $whatsapp->shouldReceive('enviarTexto')->once()->andReturn([]);
    Artisan::call('analista:avisar --enviar');

    expect(ParecerUso::whereNotNull('avisado_em')->count())->toBe(2);
});

it('respeita tres recomendacoes por dia somando resumo e imediato', function () {
    pessoaComParecer(UsuarioEstado::PAROU_POS_FALHA, 80, 'r1@x.com');
    pessoaComParecer(UsuarioEstado::UMA_VEZ_E_SUMIU, 80, 'r2@x.com');
    pessoaComParecer(UsuarioEstado::PAGOU_SALDO_PARADO, 80, 'quente1@x.com', 100.0, 1);
    pessoaComParecer(UsuarioEstado::PAGOU_SALDO_PARADO, 70, 'quente2@x.com', 100.0, 1);

    $resumo = app(ResumoOperacao::class);
    $resumo->texto(ResumoOperacao::DIARIO);
    $resumo->confirmarAvisos();
    expect(ParecerUso::whereNotNull('avisado_em')->count())->toBe(2);

    $this->travelTo(now()->addHours(2));
    $whatsapp = $this->mock(EvolutionWhatsappService::class);
    $whatsapp->shouldReceive('enviarTexto')->once()->andReturn([]);
    Artisan::call('analista:avisar --enviar');
    expect(ParecerUso::whereNotNull('avisado_em')->count())->toBe(3);

    // O teto do dia acabou: nem o imediato nem outro resumo citam mais ninguem.
    $this->travelTo(now()->addHours(2));
    Artisan::call('analista:avisar --enviar');
    expect(ParecerUso::whereNotNull('avisado_em')->count())->toBe(3)
        ->and(app(ResumoOperacao::class)->texto(ResumoOperacao::DIARIO))->toBeNull();

    // No dia seguinte o teto reabre.
    $this->travelTo(now()->addDay());
    pessoaComParecer(UsuarioEstado::NUNCA_RODOU, 5, 'amanha@x.com');
    expect(textoDiario())->toContain('amanha@x.com');
});

it('nao avisa duas vezes o mesmo parecer', function () {
    $p = pessoaComParecer(UsuarioEstado::PAROU_POS_FALHA, 80, 'uma-vez@x.com');
    $resumo = app(ResumoOperacao::class);

    expect($resumo->texto(ResumoOperacao::DIARIO))->toContain('uma-vez@x.com');
    $resumo->confirmarAvisos();
    expect($p->fresh()->avisado_em)->not->toBeNull()
        ->and($resumo->texto(ResumoOperacao::DIARIO))->toBeNull();
});

it('imprimir o resumo nao gasta a recomendacao', function () {
    $p = pessoaComParecer(UsuarioEstado::PAROU_POS_FALHA, 80, 'imprime@x.com');

    textoDiario();
    textoDiario();

    expect($p->fresh()->avisado_em)->toBeNull();
});

it('o resumo semanal nao leva recomendacao', function () {
    pessoaComParecer(UsuarioEstado::PAROU_POS_FALHA, 80, 'semanal@x.com');

    expect((string) app(ResumoOperacao::class)->texto(ResumoOperacao::SEMANAL))->not->toContain('semanal@x.com');
});

it('o comando do resumo marca como avisada so depois de enviar', function () {
    $p = pessoaComParecer(UsuarioEstado::PAROU_POS_FALHA, 80, 'cmd@x.com');
    $whatsapp = $this->mock(EvolutionWhatsappService::class);
    $whatsapp->shouldReceive('enviarTexto')->once()->withArgs(fn ($n, $t) => str_contains($t, 'cmd@x.com'))->andReturn([]);

    Artisan::call('resumo:operacao diario');
    expect($p->fresh()->avisado_em)->toBeNull();

    Artisan::call('resumo:operacao diario --enviar');
    expect($p->fresh()->avisado_em)->not->toBeNull();
});

it('com o aviso automatico desligado o resumo sai sem o bloco, salvo --analista', function () {
    config(['analista.aviso_ativo' => false]);
    $p = pessoaComParecer(UsuarioEstado::PAROU_POS_FALHA, 80, 'gate@x.com');

    expect(app(ResumoOperacao::class)->texto(ResumoOperacao::DIARIO))->toBeNull();

    Artisan::call('resumo:operacao diario --analista');
    expect(Artisan::output())->toContain('gate@x.com')->and($p->fresh()->avisado_em)->toBeNull();
});
