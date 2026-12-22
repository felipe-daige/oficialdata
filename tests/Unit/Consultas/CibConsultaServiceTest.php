<?php

use App\Services\Consultas\Cib\CibConsultaService;
use Illuminate\Support\Facades\Storage;

/**
 * Lado Laravel do contrato de arquivo do atendente do CIB (`docker/rpa/ferramentas/cib-atendente.mjs`).
 * Diferente do MTE, a sessão EXPIRADA no batimento é o repouso: o atendente loga quando chega pedido.
 */
beforeEach(fn () => Storage::fake('local'));

$batimento = fn (string $sessao, ?\Illuminate\Support\Carbon $ts = null) => Storage::disk('local')
    ->put('rpa/cib/status.json', json_encode(['ts' => ($ts ?? now())->toIso8601String(), 'sessao' => $sessao]));

it('considera vivo o atendente com sessão EXPIRADA e batimento recente', function () use ($batimento) {
    $batimento('EXPIRADA');

    expect(app(CibConsultaService::class)->atendenteVivo())->toBeTrue();
});

it('sem batimento, ou com batimento velho, devolve indisponivel sem gravar pedido', function () use ($batimento) {
    expect(app(CibConsultaService::class)->consultar(['cib' => 'VQ9GCFQ1'], 1)['status'])->toBe('indisponivel');

    $batimento('ATIVA', now()->subMinutes(5));
    expect(app(CibConsultaService::class)->consultar(['cib' => 'VQ9GCFQ1'], 1)['status'])->toBe('indisponivel')
        ->and(Storage::disk('local')->files('rpa/cib/pedidos'))->toBe([]);
});

it('ao desistir apaga o pedido para o atendente não consultar por ninguém', function () use ($batimento) {
    $batimento('ATIVA');

    $r = app(CibConsultaService::class)->consultar(['cib' => 'VQ9GCFQ1'], 1);

    expect($r['status'])->toBe('erro')
        ->and(Storage::disk('local')->files('rpa/cib/pedidos'))->toBe([]);
});

it('grava o pedido no formato do atendente e lê a resposta', function () use ($batimento) {
    $batimento('ATIVA');
    // O "atendente" deste teste responde ao primeiro pedido que aparecer, como o laço do rpa-1.
    $disco = Storage::disk('local');
    app()->instance(CibConsultaService::class, new class extends CibConsultaService
    {
        protected function aguardar(): void
        {
            $disco = Storage::disk('local');
            foreach ($disco->files('rpa/cib/pedidos') as $arquivo) {
                $pedido = json_decode((string) $disco->get($arquivo), true);
                $disco->put('rpa/cib/respostas/'.$pedido['id'].'.json', json_encode([
                    'id' => $pedido['id'], 'status' => 'sucesso', 'imovel' => ['cib' => 'EPHDJ1JP', 'municipio' => 'Dourados'],
                    'municipio_ibge' => 5003702, 'mensagem' => null, 'pedido_visto' => $pedido,
                ]));
            }
            parent::aguardar();
        }
    });

    $r = app(CibConsultaService::class)->consultar(['municipio' => 'Dourados', 'uf' => 'ms', 'inscricao' => '1000'], 5);

    expect($r['status'])->toBe('sucesso')
        ->and($r['imovel']['cib'])->toBe('EPHDJ1JP')
        ->and($r['municipio_ibge'])->toBe(5003702)
        ->and($r['pedido_visto'] ?? null)->toBeNull()
        ->and($disco->files('rpa/cib/respostas'))->toBe([]);
});

it('o pedido leva só o CIB quando há CIB, e cidade, UF maiúscula e inscrição quando não há', function () {
    $s = app(CibConsultaService::class);

    expect($s->pedidoPara('id-1', ['cib' => 'vq9gcfq-1', 'municipio' => 'Rio de Janeiro', 'uf' => 'RJ', 'inscricao' => '1']))
        ->toMatchArray(['id' => 'id-1', 'cib' => 'VQ9GCFQ1'])->not->toHaveKey('inscricao')
        ->and($s->pedidoPara('id-2', ['municipio' => ' Dourados ', 'uf' => 'ms', 'inscricao' => '1000']))
        ->toMatchArray(['id' => 'id-2', 'municipio' => 'Dourados', 'uf' => 'MS', 'inscricao' => '1000'])->not->toHaveKey('cib');
});
