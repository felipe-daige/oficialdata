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
        // grau NULO: o DJEN não diz o grau, e chutar pelo órgão roteava o monitoramento pago para a
        // fonte do grau errado ("Turma Recursal" é juizado). Nulo = o roteador assume o 1º grau.
        ->and($p->tribunal)->toBe('8.26')->and($p->grau)->toBeNull()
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

it('lê o segmento do número', function () {
    expect(RegistrarComunicacoesDjen::segmentoDe('10007440420268260022'))->toBe('8.26')
        ->and(RegistrarComunicacoesDjen::segmentoDe('123'))->toBeNull();
});

it('a movimentação do DJEN nasce notificada — o alerta é do canal da OAB, não do processo', function () {
    $this->svc->registrar($this->oab, [itemDjen()], historica: false);

    expect(ProcessoMovimentacao::first()->notificada_em)->not->toBeNull();
});

it('comunicação que já chega cancelada não cria processo nem movimentação', function () {
    $this->svc->registrar($this->oab, [itemDjen(['status' => 'C', 'motivo_cancelamento' => 'erro', 'destinatarioadvogados' => null])], historica: false);

    expect(DjenComunicacao::first()->status)->toBe('C')
        ->and(DjenComunicacao::first()->processo_id)->toBeNull()
        ->and(Processo::withoutGlobalScopes()->count())->toBe(0)
        ->and(ProcessoMovimentacao::count())->toBe(0);
});

it('cancelamento posterior rebaixa a movimentação a ruído', function () {
    $this->svc->registrar($this->oab, [itemDjen()], historica: false);
    $this->svc->registrar($this->oab, [itemDjen(['status' => 'C', 'destinatarioadvogados' => null])], historica: false);

    expect(ProcessoMovimentacao::first()->tier)->toBe(ProcessoMovimentacao::TIER_RUIDO);
});

it('link que não é http(s) não é gravado', function () {
    $this->svc->registrar($this->oab, [itemDjen(['link' => 'javascript:alert(1)'])], historica: false);

    expect(DjenComunicacao::first()->link)->toBeNull();
});

it('no backfill não acumula comunicações na memória', function () {
    expect($this->svc->registrar($this->oab, [itemDjen()], historica: true)['novas'])->toBe([]);
});

it('processo do próprio tribunal (origem 0000) nasce no 2º grau', function () {
    // O DJEN não diz o grau, mas o número diz: origem `0000` é competência originária do tribunal.
    // Sem isto o 12159 (Agravo de Instrumento, TJMS) foi procurado no 1º grau e "não existia".
    $this->svc->registrar($this->oab, [itemDjen(['numero_processo' => '14201709020268120000', 'numeroprocessocommascara' => '1420170-90.2026.8.12.0000'])], historica: true);

    expect(Processo::where('numero_cnj', '14201709020268120000')->first()->grau)->toBe(2);
});

it('inscrição com complemento só recebe publicações do destinatário exato e preserva cancelamento conhecido', function () {
    $this->oab->update(['numero' => '47081', 'uf' => 'GO', 'complemento' => 'A']);
    $destino = fn ($numero) => [['advogado' => ['nome' => 'ADVOGADO GO', 'numero_oab' => $numero, 'uf_oab' => 'GO']]];
    $itens = [
        itemDjen(['id' => 801, 'destinatarioadvogados' => $destino('47081A')]),
        itemDjen(['id' => 802, 'destinatarioadvogados' => $destino('47081S')]),
        itemDjen(['id' => 803, 'destinatarioadvogados' => $destino('47081')]),
    ];
    $r = $this->svc->registrar($this->oab, $itens, historica: false);
    expect($r['novas'])->toHaveCount(1)->and($r['titular'])->toBe('ADVOGADO GO')
        ->and(DjenComunicacao::pluck('djen_id')->all())->toBe([801]);
    $this->svc->registrar($this->oab, [itemDjen(['id' => 801, 'status' => 'C', 'destinatarioadvogados' => null])], historica: false);
    expect(DjenComunicacao::first()->status)->toBe('C');
});

it('processo novo apensado a um processo com pasta herda a pasta do principal', function () {
    $cliente = App\Models\Cliente::create(['user_id' => $this->u->id, 'tipo_pessoa' => 'PJ', 'nome' => 'ACME', 'razao_social' => 'ACME', 'documento' => '11222333000181']);
    $principal = Processo::create(['user_id' => $this->u->id, 'numero_cnj' => '00000010120268260022', 'cliente_id' => $cliente->id, 'tribunal' => '8.26', 'grau' => 1]);
    App\Models\ProcessoVinculo::create(['processo_id' => $principal->id, 'numero_cnj' => '10007440420268260022', 'tipo' => App\Models\ProcessoVinculo::TIPO_APENSO]);

    $this->svc->registrar($this->oab, [itemDjen()], historica: false);

    $novo = Processo::where('numero_cnj', '10007440420268260022')->firstOrFail();
    expect($novo->cliente_id)->toBe($cliente->id)->and($novo->participante_id)->toBeNull();
});

it('processo novo sem principal fica sem pasta — nunca cai na empresa própria', function () {
    // Processo da carteira da OAB é de cliente do advogado: arquivá-lo na pasta do escritório
    // misturaria processo de terceiro com o da empresa (docs/produtos/monitoramento-processos/acervo-por-cliente.md).
    App\Models\Cliente::create(['user_id' => $this->u->id, 'tipo_pessoa' => 'PJ', 'nome' => 'ESCRITORIO', 'razao_social' => 'ESCRITORIO',
        'documento' => '11222333000181', 'is_empresa_propria' => true]);

    $this->svc->registrar($this->oab, [itemDjen()], historica: false);

    $novo = Processo::where('numero_cnj', '10007440420268260022')->firstOrFail();
    expect($novo->cliente_id)->toBeNull()->and($novo->participante_id)->toBeNull();
});

it('processo que já existia não tem a pasta trocada pela herança', function () {
    $outro = App\Models\Cliente::create(['user_id' => $this->u->id, 'tipo_pessoa' => 'PJ', 'nome' => 'OUTRO', 'razao_social' => 'OUTRO', 'documento' => '11444777000161']);
    $cliente = App\Models\Cliente::create(['user_id' => $this->u->id, 'tipo_pessoa' => 'PJ', 'nome' => 'ACME', 'razao_social' => 'ACME', 'documento' => '11222333000181']);
    $principal = Processo::create(['user_id' => $this->u->id, 'numero_cnj' => '00000010120268260022', 'cliente_id' => $cliente->id, 'tribunal' => '8.26', 'grau' => 1]);
    App\Models\ProcessoVinculo::create(['processo_id' => $principal->id, 'numero_cnj' => '10007440420268260022', 'tipo' => App\Models\ProcessoVinculo::TIPO_APENSO]);
    $existente = Processo::create(['user_id' => $this->u->id, 'numero_cnj' => '10007440420268260022', 'cliente_id' => $outro->id, 'tribunal' => '8.26', 'grau' => 1]);

    $this->svc->registrar($this->oab, [itemDjen()], historica: false);

    expect($existente->fresh()->cliente_id)->toBe($outro->id);
});
