<?php

namespace Tests\Support;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use Mockery;

/**
 * Peças falsas dos testes do R4 com fiador (docs/produtos/relatorios/r4-inquilino.md). Nenhuma
 * chamada paga: catálogo, fonte de matrícula, leitor de IA e lotes são de mentira.
 */
final class FiadorTeste
{
    /** CPF do inquilino, CPF do fiador e CPF do cônjuge (DV válido). */
    public const INQUILINO = '52998224725';

    public const FIADOR = '11144477735';

    public const CONJUGE = '39053344705';

    public const EMOLUMENTO = 22.95;

    /** Catálogo do R4 com as fontes medidas no ar em 2026-10-07 (o mesmo de `relInqCatalogo`). */
    public static function catalogo(): void
    {
        $disponiveis = ['cadastro', 'cadastro_pf', 'cadastro_quod', 'credito_score_pf', 'credito_score_pj', 'renda_presumida',
            'protestos_resumo', 'protestos', 'cadin_nacional', 'pgfn_devedores', 'cndt', 'investigativa_cpf', 'participacao_societaria',
            'certidao_tjsp_civel', 'certidao_tjsp_falencias', 'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau',
            'certidao_tjms_falencia', 'tjms_esaj_primeiro_grau', 'tjms_esaj_segundo_grau'];
        $soPf = ['cadastro_pf', 'credito_score_pf', 'renda_presumida', 'investigativa_cpf'];
        $soPj = ['cadastro', 'credito_score_pj', 'certidao_tjsp_falencias', 'certidao_tjms_falencia'];
        $cat = Mockery::mock(CatalogoFontesAvulsas::class);
        $cat->shouldReceive('chavesDisponiveis')->andReturn($disponiveis);
        $cat->shouldReceive('aceitaTipo')->andReturnUsing(fn ($chave, $tipo) => ! ($tipo === 'PJ' && in_array($chave, $soPf, true)) && ! ($tipo === 'PF' && in_array($chave, $soPj, true)));
        $fonte = Mockery::mock(Fonte::class);
        $cat->shouldReceive('fonteDe')->andReturnUsing(fn ($chave) => in_array($chave, $disponiveis, true) ? $fonte : null);
        app()->instance(CatalogoFontesAvulsas::class, $cat);
    }

    /**
     * Fonte de matrícula falsa: cota `$emolumento` (null = cartório sem cotação) e diz `$bloqueio`
     * como motivo de venda bloqueada (null = vende).
     */
    public static function matricula(?float $emolumento = self::EMOLUMENTO, ?string $bloqueio = null): \Mockery\MockInterface
    {
        $fonte = Mockery::mock(RegistradoresMatriculaFonte::class);
        $fonte->shouldReceive('contextoPedido')->andReturn($emolumento === null ? [] : ['preco' => ['emolumento' => $emolumento]]);
        $fonte->shouldReceive('motivoVendaBloqueada')->andReturn($bloqueio);
        $original = app(FonteRegistry::class);
        $reg = Mockery::mock(FonteRegistry::class);
        $reg->shouldReceive('get')->andReturnUsing(fn ($c) => $c === 'registradores_matricula' ? $fonte : $original->get($c));
        $reg->shouldIgnoreMissing();
        app()->instance(FonteRegistry::class, $reg);

        return $fonte;
    }

    /** @return array<string, mixed> fiador válido, imóvel em Campo Grande/MS, matrícula 555 */
    public static function fiador(array $troca = []): array
    {
        return array_replace_recursive([
            'documento' => self::FIADOR,
            'nome' => 'JOAO FIADOR DA SILVA',
            'nascimento' => '1970-05-10',
            'imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'],
        ], $troca);
    }

    /** @return array<string, mixed> entrada do `RelatorioPedidoService::abrir` para o R4 */
    public static function pedido(?array $fiador = null): array
    {
        return array_filter([
            'tipo' => 'inquilino', 'documento' => self::INQUILINO, 'tipo_pessoa' => 'PF', 'ufs' => ['MS'],
            'nome' => 'MARIA INQUILINA', 'finalidade' => 'Análise cadastral e de crédito para locação de imóvel', 'aluguel' => 2500,
            'fiador' => $fiador,
        ], fn ($v) => $v !== null);
    }
}
