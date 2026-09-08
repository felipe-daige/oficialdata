<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * TJSP: a chave VENDIDA no lote antigo tem de rodar pela leitura PRÓPRIA.
 *
 * 🔴 As duas fontes pagas saíram da prateleira em 2026-09-06, quando o e-SAJ lido por nós passou a
 * entregar mais por menos (2º grau: 493 processos contra 125, R$ 0,00 contra R$ 0,20). Trocar a
 * vitrine não alcança o LOTE JÁ VENDIDO: ele guarda a chave antiga, e retry, backfill e pendência
 * continuavam mirando o endpoint morto. No lote 570 isso custou 18 tentativas em três dias contra
 * um `600`, um estorno de R$ 0,20 e um Agravo de Instrumento que o cliente nunca viu — a leitura
 * própria acha o mesmo processo em 1 segundo.
 */
$alvoPf = ['tipo_pessoa' => 'PF', 'documento' => '89795237853'];

it('roteia a chave paga do TJSP para a leitura própria nos dois graus', function () use ($alvoPf) {
    $registry = app(FonteRegistry::class);
    $resolver = app(CaminhoDiretoResolver::class);

    expect($resolver->efetiva($registry->get('tjsp_primeiro_grau'), $alvoPf))
        ->toBeInstanceOf(TjspEsajPrimeiroGrauFonte::class)
        ->and($resolver->efetiva($registry->get('tjsp_segundo_grau'), $alvoPf))
        ->toBeInstanceOf(TjspEsajSegundoGrauFonte::class);
});

/**
 * O pareamento por CHAVE é o que casa "o que foi vendido" com "o que rodou". Sem ele o retry
 * precifica pela chave vendida e lê o erro pela chave que rodou — foi assim que a reconsulta da
 * CND Federal saiu a R$ 0,00 no lote 571.
 */
it('declara o par vendida→direta também em chaves', function () {
    expect(CaminhoDiretoResolver::CAMINHOS_DIRETOS)
        ->toHaveKey('tjsp_primeiro_grau', 'tjsp_esaj_primeiro_grau')
        ->toHaveKey('tjsp_segundo_grau', 'tjsp_esaj_segundo_grau');
});

/**
 * 🔴 A saída de emergência. A paga continua REGISTRADA de propósito ("segue registrada como
 * queda"): se o portal do TJSP cair, tira-se a leitura própria de `fontes_publicas_liberadas` e a
 * paga volta a rodar, sem deploy. Sem o gate de `pronta()` a troca seria irreversível e o fallback
 * existiria só no papel.
 */
it('devolve a fonte paga quando a leitura própria não está liberada', function () use ($alvoPf) {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    $registry = app(FonteRegistry::class);
    $resolver = app(CaminhoDiretoResolver::class);

    expect($resolver->efetiva($registry->get('tjsp_segundo_grau'), $alvoPf)->chave())
        ->toBe('tjsp_segundo_grau');
})->skip(fn () => ! in_array(
    'tjsp_esaj_segundo_grau',
    (array) config('advocacia.fontes_publicas_liberadas', []),
    true,
), 'a leitura própria não passa por fontes_publicas_liberadas nesta configuração');
