<?php

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\CnjSeeuProcessosFonte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Services\Consultas\Seeu\SeeuPublicoParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\Fixtures\Seeu\PublicoSintetico;

uses(RefreshDatabase::class);

it('persiste ficha e todos os atos válidos SEEU inclusive repetições reais de texto no mesmo dia', function () {
    Bus::fake();
    config(['consultas.cnj_seeu_provider' => 'seeu_publico']);
    $user = User::factory()->create();
    $parser = new SeeuPublicoParser;
    $ficha = $parser->ficha(PublicoSintetico::ficha(), '0041994-04.2018.8.09.0017');
    $html = PublicoSintetico::movimentos();
    preg_match('/<tr id="mov1GrauJUIZ[^>]*>.*?<\/tr>/s', $html, $tr);
    $html = str_replace('</tbody>', str_replace('<td>2</td>', '<td>3</td>', $tr[0]).'</tbody>', $html);
    $ficha['movimentacoes'] = $parser->movimentacoes($html);
    $ficha['origem_publica_conferida'] = true;
    $raw = ['data' => [['processos_encontrados' => [$ficha], 'primeiro_processo' => $ficha]]];
    $fonte = new CnjSeeuProcessosFonte;
    $service = app(PersistenciaProcessos::class);
    $r = $service->gravar($fonte, $raw, $user->id, numeroConsultado: $ficha['numero_processo']);
    $p = Processo::firstOrFail();
    expect($r['processos'])->toBe(1)->and($r['movimentacoes_historicas'])->toBe(2)
        ->and($r['notificadas'])->toBe(0)->and(ProcessoMovimentacao::count())->toBe(2)
        ->and($p->fonte_chave)->toBe('cnj_seeu_processos')->and($p->extras['nivel_sigilo'])->toBe('Público')
        ->and($p->extras['seeu_eventos_sequenciados'])->toBeTrue()
        ->and($p->polos['partes']['Executado'][0]['nome'])->toBe('Parte Sintética');
    $r = $service->gravar($fonte, $raw, $user->id, numeroConsultado: $ficha['numero_processo']);
    expect($r['novos'])->toBe(0)->and($r['movimentacoes_novas'])->toBe(0)
        ->and($r['movimentacoes_historicas'])->toBe(0)->and(ProcessoMovimentacao::count())->toBe(2);
});
