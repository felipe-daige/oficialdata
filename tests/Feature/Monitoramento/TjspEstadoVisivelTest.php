<?php

use App\Models\VigilanciaExecucao;
use App\Models\VigilanciaParte;
use App\Services\Monitoramento\EstadoVigilanciaTjsp;

it('apresenta somente recortes provados e separa tentativa de validade e integralidade', function () {
    $v = new VigilanciaParte(['tribunal' => '8.26', 'grau' => 2, 'tjsp_ultima_tentativa_em' => '2026-10-18 13:00:00',
        'tjsp_ultima_valida_em' => '2026-10-17 13:00:00']);
    $v->setRelation('ultimaExecucaoTjsp', new VigilanciaExecucao(['status' => 'parcial', 'iniciada_em' => '2026-10-18 13:00:00', 'acervos' => [
        'cposg' => ['status' => 'indisponivel', 'motivo' => 'documento_nao_indexado'],
        'cposgcr' => ['status' => 'concluida', 'leituras' => [1 => ['total' => 81]]],
        'indice_distribuicao' => ['status' => 'identidade_pendente'],
        'eproc_documental' => ['status' => 'indisponivel', 'motivo' => 'acesso_documental_nao_homologado'],
    ]]));
    $r = (new EstadoVigilanciaTjsp)->apresentar($v);
    expect($r['titulo'])->toBe('Verificação parcial')->and($r['tentativa'])->toBe('18/10/2026 10:00')
        ->and($r['valida'])->toBe('17/10/2026 10:00')->and($r['completa'])->toBe('Ainda não comprovada');
    $html = view('autenticado.processos._vigilancia-tjsp-escopo', ['escopoTjsp' => $r])->render();
    expect($html)->toContain('Documento não indexado', 'Relação pública conferida em duas leituras', 'identidade pendente',
        'ainda não homologada', 'A ausência de alerta não comprova ausência de novas ações')
        ->not->toContain('Nada consta');
});

it('não inventa execução para outro tribunal ou relação ainda não carregada', function () {
    $presenter = new EstadoVigilanciaTjsp;
    expect($presenter->apresentar(new VigilanciaParte(['tribunal' => '8.26'])))->toBeNull();
    $v = new VigilanciaParte(['tribunal' => '8.12']);
    $v->setRelation('ultimaExecucaoTjsp', new VigilanciaExecucao(['status' => 'parcial']));
    expect($presenter->apresentar($v))->toBeNull();
});
