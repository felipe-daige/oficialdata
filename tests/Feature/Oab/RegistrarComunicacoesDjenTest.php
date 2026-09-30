<?php

use App\Models\DjenComunicacao;
use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Djen\RegistrarComunicacoesDjen;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function itemDjen(array $x = []): array
{
    return array_replace([
        'id' => 501, 'data_disponibilizacao' => '2026-09-29', 'siglaTribunal' => 'TJSP', 'tipoComunicacao' => 'Intimação',
        'nomeOrgao' => 'Foro de Santos - 4ª Vara Cível', 'texto' => '<p>Intima&ccedil;&atilde;o para manifesta&ccedil;&atilde;o</p>',
        'numero_processo' => '10007440420268260022', 'numeroprocessocommascara' => '1000744-04.2026.8.26.0022',
        'link' => 'https://esaj.tjsp.jus.br/x', 'status' => 'P', 'motivo_cancelamento' => null,
        'destinatarioadvogados' => [['advogado' => ['nome' => 'FULANO DE TAL', 'numero_oab' => 'SP117177', 'uf_oab' => 'SP']]],
    ], $x);
}

beforeEach(function () {
    $this->u = User::factory()->create();
    $this->oab = OabMonitorada::create(['user_id' => $this->u->id, 'numero' => '117177', 'uf' => 'SP']);
    $this->svc = app(RegistrarComunicacoesDjen::class);
});

it('cria processo não monitorado, comunicação limpa e movimentação', function () {
    $r = $this->svc->registrar($this->oab, [itemDjen()], historica: false);

    $p = Processo::first();
    expect($r['novas'])->toHaveCount(1)
        ->and($r['titular'])->toBe('FULANO DE TAL')
        ->and($p->monitorado)->toBeFalse()
        ->and($p->tribunal)->toBe('8.26')->and($p->grau)->toBe(1)
        ->and(DjenComunicacao::first()->texto)->toBe('Intimação para manifestação')
        ->and($this->oab->processos()->first()->pivot->origem)->toBe('djen')
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->count())->toBe(1)
        ->and(ProcessoMovimentacao::first()->historica)->toBeFalse();
});

it('a mesma comunicação duas vezes vira uma linha e nenhuma "nova" na segunda', function () {
    $this->svc->registrar($this->oab, [itemDjen()], historica: false);
    $r = $this->svc->registrar($this->oab, [itemDjen()], historica: false);

    expect($r['novas'])->toBeEmpty()
        ->and(DjenComunicacao::count())->toBe(1)
        ->and(ProcessoMovimentacao::count())->toBe(1);
});

it('cancelamento posterior marca a linha e não conta como nova', function () {
    $this->svc->registrar($this->oab, [itemDjen()], historica: false);
    $r = $this->svc->registrar($this->oab, [itemDjen(['status' => 'C', 'motivo_cancelamento' => 'Publicado por engano', 'destinatarioadvogados' => null])], historica: false);

    $c = DjenComunicacao::first();
    expect($r['novas'])->toBeEmpty()->and($c->status)->toBe('C')
        ->and($c->motivo_cancelamento)->toBe('Publicado por engano')->and($c->cancelada_em)->not->toBeNull();
});

it('reusa processo que já existe na conta — monitorado ou arquivado — sem mexer no monitoramento', function () {
    $p = Processo::create(['user_id' => $this->u->id, 'numero_cnj' => '10007440420268260022', 'numero_formatado' => '1000744-04.2026.8.26.0022',
        'tribunal' => '8.26', 'grau' => 1, 'monitorado' => true, 'arquivado_em' => now()]);

    $this->svc->registrar($this->oab, [itemDjen()], historica: false);

    expect(Processo::withoutGlobalScopes()->count())->toBe(1)
        ->and($p->fresh()->monitorado)->toBeTrue();
});

it('backfill grava movimentação histórica (não acorda alerta)', function () {
    $this->svc->registrar($this->oab, [itemDjen()], historica: true);

    expect(ProcessoMovimentacao::first()->historica)->toBeTrue();
});

it('lê grau e segmento do número e do órgão', function () {
    expect(RegistrarComunicacoesDjen::segmentoDe('10007440420268260022'))->toBe('8.26')
        ->and(RegistrarComunicacoesDjen::grauDe('TJMG - 12ª CÂMARA CÍVEL'))->toBe(2)
        ->and(RegistrarComunicacoesDjen::grauDe('Gabinete Desembargador X'))->toBe(2)
        ->and(RegistrarComunicacoesDjen::grauDe('Foro de Santos - 4ª Vara Cível'))->toBe(1)
        ->and(RegistrarComunicacoesDjen::segmentoDe('123'))->toBeNull();
});
