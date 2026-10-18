<?php

use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Esaj\EnumerarRelacaoTjsp;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->pastaPiloto = sys_get_temp_dir().'/tjsp-piloto-teste-'.bin2hex(random_bytes(6));
    config(['monitoramento_processos.tjsp_piloto_diretorio' => $this->pastaPiloto]);
});
afterEach(function () {
    $this->travelBack();
    File::deleteDirectory($this->pastaPiloto);
});

it('piloto gratuito exige executar, reserva a data e não repete a rede', function () {
    $this->travelTo(now()->setDate(2026, 10, 18)->setTime(15, 0));
    $this->artisan('tjsp:observar-piloto')->assertSuccessful();
    expect(is_dir($this->pastaPiloto))->toBeFalse();
    $e = Mockery::mock(EnumerarRelacaoTjsp::class);
    $e->shouldReceive('executar')->once()->withArgs(function ($doc, $acervo, $limite, $estado, $salvar) {
        $salvar(['chamadas' => 1], new RespostaProvider('sucesso', 200, ['data' => [['processos' => []]]], billable: false, price: 0));

        return $doc === '63025530000104' && $acervo === 'cposgcr' && $limite === 10 && $estado === [];
    })->andReturn(['status' => 'concluida', 'numeros' => ['10011223320258260100'], 'chamadas' => 10]);
    $this->app->instance(EnumerarRelacaoTjsp::class, $e);
    $this->artisan('tjsp:observar-piloto --executar')->assertSuccessful();
    $this->artisan('tjsp:observar-piloto --executar')->assertSuccessful();
    $r = json_decode(file_get_contents($this->pastaPiloto.'/2026-10-18/observacao.json'), true);
    expect($r['novos_na_relacao'])->toBeNull()->and($r['novas_distribuicoes_comprovadas'])->toBeNull()
        ->and($r['aviso_externo'])->toBeFalse()->and($r['cobertura_integral'])->toBeFalse();
    Http::assertNothingSent();
});

it('piloto expirado não consulta e interrupção não autoriza outra rodada de dez', function () {
    $e = Mockery::mock(EnumerarRelacaoTjsp::class);
    $e->shouldNotReceive('executar');
    $this->app->instance(EnumerarRelacaoTjsp::class, $e);
    $this->travelTo(now()->setDate(2026, 10, 21)->setTime(15, 0));
    $this->artisan('tjsp:observar-piloto --executar')->assertSuccessful();
    expect(is_dir($this->pastaPiloto))->toBeFalse();
    $this->travelTo(now()->setDate(2026, 10, 19)->setTime(15, 0));
    File::makeDirectory($this->pastaPiloto.'/2026-10-19', 0700, true);
    file_put_contents($this->pastaPiloto.'/2026-10-19/tentativa.json', '{"iniciada_em":"controle interrompido"}');
    $this->artisan('tjsp:observar-piloto --executar')->assertSuccessful();
    expect(is_file($this->pastaPiloto.'/2026-10-19/observacao.json'))->toBeFalse();
    Http::assertNothingSent();
});

it('piloto parcial não afirma ausência de novidades nem medição de aviso ao vivo', function () {
    $this->travelTo(now()->setDate(2026, 10, 18)->setTime(15, 0));
    $e = Mockery::mock(EnumerarRelacaoTjsp::class);
    $e->shouldReceive('executar')->once()->andReturn(['status' => 'parcial', 'numeros' => ['10011223320258260100'], 'chamadas' => 10]);
    $this->app->instance(EnumerarRelacaoTjsp::class, $e);
    $this->artisan('tjsp:observar-piloto --executar')->assertFailed();
    $r = json_decode(file_get_contents($this->pastaPiloto.'/2026-10-18/observacao.json'), true);
    expect($r['relacao_conferida'])->toBeFalse()->and($r['numeros'])->toBe([])
        ->and($r['novos_na_relacao'])->toBeNull()->and($r['latencia_publicacao_ate_aviso_s'])->toBeNull();
});

it('agenda tem uma entrada e admite somente19 e20 às09h35 de São Paulo', function () {
    $agenda = app(\Illuminate\Console\Scheduling\Schedule::class);
    $eventos = array_values(array_filter($agenda->events(), fn ($e) => str_contains($e->command ?? '', 'tjsp:observar-piloto')));
    expect($eventos)->toHaveCount(1)->and($eventos[0]->expression)->toBe('35 9 * * *')
        ->and($eventos[0]->timezone)->toBe('America/Sao_Paulo');
    foreach ([18 => false, 19 => true, 20 => true, 21 => false] as $dia => $permitida) {
        $this->travelTo(now()->setDate(2026, 10, $dia)->setTime(15, 0));
        expect($eventos[0]->filtersPass($this->app))->toBe($permitida);
    }
});
