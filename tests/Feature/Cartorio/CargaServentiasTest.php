<?php

use App\Models\CartorioServentia;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const ROTULO_SERRA_CARGA = '01º RI - SERRA - 1° OFÍCIO DA 1° ZONA DE SERRA - ES';
const OPCAO_SERRA_CARGA = 'SERRA - 1° OFÍCIO DA 1° ZONA DE SERRA';

/** O snapshot real é o da árvore viva: o teste mede para um arquivo temporário e prova que não o tocou. */
function isolarSnapshotDaCarga(): string
{
    $tmp = sys_get_temp_dir().'/cartorios-onr-teste-'.uniqid().'.php';
    config(['rpa.onr.arquivo_cartorios' => $tmp]);

    return $tmp;
}

function medirNaCarga(array $mapa, string $servico = 'certidao'): void
{
    test()->mock(CotacaoRiDigital::class)->shouldReceive('cartoriosPorUf')->andReturn($mapa);
    test()->artisan('onr:medir-cartorios', ['--uf' => ['ES'], '--servico' => $servico, '--pausa' => 0])->assertSuccessful();
}

it('espelha o mapa medido na tabela, com ordinal, grafia composta e inenderereçável', function () {
    $real = base_path('app/Services/Consultas/Cartorio/dados/cartorios-onr.php');
    $antes = is_file($real) ? sha1_file($real) : null;
    $tmp = isolarSnapshotDaCarga();

    medirNaCarga([
        OPCAO_SERRA_CARGA => [ROTULO_SERRA_CARGA],
        'CAETÉ' => ['Serviço de Registro de Imóveis de Caeté-MG'],
    ]);

    expect(CartorioServentia::where('ordinal', 1)->first())
        ->opcao_cidade->toBe(OPCAO_SERRA_CARGA)
        ->municipio->toBe('SERRA')
        ->cidade_base_slug->toBe('serra')
        ->enderecavel->toBeTrue()
        ->atende->toBeTrue()
        ->cns->toBeNull();
    expect(CartorioServentia::where('nome', 'Serviço de Registro de Imóveis de Caeté-MG')->first())
        ->ordinal->toBeNull()->enderecavel->toBeFalse();

    expect(is_file($tmp))->toBeTrue();
    expect(is_file($real) ? sha1_file($real) : null)->toBe($antes);
    @unlink($tmp);
});

it('serventia marcada como extinta no rótulo não é endereçável, mesmo com número', function () {
    $tmp = isolarSnapshotDaCarga();

    // 🔴 Grafia REAL do snapshot de produção (PR): a marca de extinta vem na opção de cidade e no
    // rótulo, e o ordinal sai normalmente do `01º`. Endereçar um pedido para lá volta FATURADO sem
    // documento, então número publicado não basta — o que a origem escreveu no rótulo é medição.
    medirNaCarga([
        'IRATI' => ['01º RI - IRATI - ES'],
        'IRATI 1° RI - (CARTÓRIO EXTINTO)' => ['01º RI - IRATI 1° RI - (CARTÓRIO EXTINTO) - ES'],
    ]);

    expect(CartorioServentia::where('opcao_cidade', 'IRATI')->first())
        ->ordinal->toBe(1)->enderecavel->toBeTrue();

    expect(CartorioServentia::where('opcao_cidade', 'IRATI 1° RI - (CARTÓRIO EXTINTO)')->first())
        // O ordinal continua medido (é o que a origem publica); o que cai é a aptidão.
        ->ordinal->toBe(1)->enderecavel->toBeFalse();

    @unlink($tmp);
});

it('apaga da tabela a serventia que a origem deixou de listar, sem tocar no outro serviço', function () {
    $tmp = isolarSnapshotDaCarga();

    medirNaCarga(['SERRA' => [ROTULO_SERRA_CARGA], 'CAETÉ' => ['02º RI - CAETÉ - ES']], 'certidao');
    medirNaCarga(['SERRA' => [ROTULO_SERRA_CARGA]], 'matricula');
    expect(CartorioServentia::where('servico', 'certidao')->count())->toBe(2);

    CartorioServentia::where('servico', 'certidao')->where('ordinal', 1)->update(['cns' => '123456']);

    medirNaCarga(['SERRA' => [ROTULO_SERRA_CARGA]], 'certidao');

    expect(CartorioServentia::where('servico', 'certidao')->count())->toBe(1);
    expect(CartorioServentia::where('servico', 'certidao')->first()->cns)->toBe('123456');
    expect(CartorioServentia::where('servico', 'matricula')->count())->toBe(1);
    @unlink($tmp);
});

it('não apaga nada quando a origem devolve UF vazia', function () {
    $tmp = isolarSnapshotDaCarga();

    medirNaCarga(['SERRA' => [ROTULO_SERRA_CARGA]]);
    medirNaCarga([]);

    expect(CartorioServentia::count())->toBe(1);
    @unlink($tmp);
});
