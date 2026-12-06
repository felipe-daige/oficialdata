<?php

namespace Tests\Support;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\Relatorios\LoteRelatorio;
use Illuminate\Support\Facades\Storage;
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
    /** @param  list<string>  $sem  chaves fora do ar no catálogo */
    public static function catalogo(array $sem = []): void
    {
        $disponiveis = ['registradores_matricula', 'cadastro', 'cadastro_pf', 'cadastro_quod', 'credito_score_pf', 'credito_score_pj', 'renda_presumida',
            'protestos_resumo', 'protestos', 'cadin_nacional', 'pgfn_devedores', 'cndt', 'investigativa_cpf', 'participacao_societaria',
            'certidao_tjsp_civel', 'certidao_tjsp_falencias', 'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau',
            'certidao_tjms_falencia', 'tjms_esaj_primeiro_grau', 'tjms_esaj_segundo_grau'];
        $soPf = ['cadastro_pf', 'credito_score_pf', 'renda_presumida', 'investigativa_cpf'];
        $soPj = ['cadastro', 'credito_score_pj', 'certidao_tjsp_falencias', 'certidao_tjms_falencia'];
        $disponiveis = array_values(array_diff($disponiveis, $sem));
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

    /** Leitor de IA falso, como o `r2Leitor` do R2. */
    public static function leitor(string $status, ?array $leitura = null): void
    {
        $leitor = Mockery::mock(LeituraMatricula::class)->makePartial();
        $leitor->shouldReceive('ler')->andReturn(['status' => $status, 'leitura' => $leitura, 'recusados' => 0,
            'motivo' => $status === 'concluida' ? null : 'Ilegível.', 'medicao' => ['modelo' => 't', 'tokens_entrada' => 1, 'tokens_saida' => 1, 'custo_reais' => 0.01, 'segundos' => 1]]);
        app()->instance(LeituraMatricula::class, $leitor);
    }

    /**
     * Lotes falsos: criam o registro e não chamam o motor. `$fechados` decide por lista de ids
     * (padrão: tudo fechado).
     *
     * @param  (callable(list<int>): bool)|null  $fechados
     */
    public static function lotes(?callable $fechados = null): void
    {
        $lotes = Mockery::mock(LoteRelatorio::class);
        $lotes->shouldReceive('abrir')->andReturnUsing(function (RelatorioPedido $pedido, array $alvo, array $fontes, string $etapa) {
            $lote = ConsultaLote::create(['user_id' => $pedido->user_id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'fiador-l-'.uniqid(), 'fontes_selecionadas' => $fontes]);
            $pedido->refresh();
            $l = (array) $pedido->lotes;
            $l[$etapa][] = $lote->id;
            $pedido->update(['lotes' => $l]);

            return $lote;
        });
        $lotes->shouldReceive('fechados')->andReturnUsing($fechados ?? fn () => true);
        app()->instance(LoteRelatorio::class, $lotes);
    }

    /**
     * Lote da matrícula do fiador com um resultado. `$pdf` arquiva um PDF no disco do dono.
     *
     * @param  array<string, mixed>  $bloco  o bloco `registradores_matricula`
     * @param  array<string, mixed>|null  $meta  `_fontes_meta.registradores_matricula`
     */
    public static function loteMatricula(User $dono, array $bloco = [], ?array $meta = null, bool $pdf = false): ConsultaLote
    {
        $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'fiador-m-'.uniqid()]);
        if ($pdf) {
            $path = "comprovantes/{$dono->id}/2026/12/Registradores Matricula 555__".uniqid().'.pdf';
            Storage::disk('local')->put($path, '%PDF-1.4 matrícula do fiador '.uniqid());
            $bloco += ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path, 'matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'];
        }
        ConsultaResultado::create([
            'consulta_lote_id' => $lote->id,
            'status' => $pdf ? ConsultaResultado::STATUS_SUCESSO : ConsultaResultado::STATUS_ERRO,
            'resultado_dados' => ['registradores_matricula' => $bloco] + ($meta !== null ? ['_fontes_meta' => ['registradores_matricula' => $meta]] : []),
            'consultado_em' => now(),
        ]);

        return $lote;
    }

    /** Pedido do R4 em andamento, com o fiador da entrada (`opcoes.fiador`) salvo como o `abrir` salva. */
    public static function pedidoR4(User $dono, array $composicao = [], array $lotes = [], string $etapa = RelatorioPedido::ETAPA_PRINCIPAL, bool $comFiador = true): RelatorioPedido
    {
        $fiador = ['documento' => self::FIADOR, 'tipo_pessoa' => 'PF', 'nome' => 'JOAO FIADOR DA SILVA', 'nascimento' => '1970-05-10',
            'imovel' => ['matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS'], 'emolumento' => self::EMOLUMENTO];

        return RelatorioPedido::create([
            'user_id' => $dono->id, 'tipo' => 'inquilino', 'documento' => self::INQUILINO, 'tipo_pessoa' => 'PF', 'ufs' => ['MS'],
            'finalidade' => 'Análise cadastral e de crédito para locação de imóvel', 'nome_informado' => 'MARIA INQUILINA',
            'status' => RelatorioPedido::STATUS_PROCESSANDO, 'etapa' => $etapa, 'etapa_iniciada_em' => now(),
            'preco_cobrado' => $comFiador ? 90.95 : 29.0, 'lotes' => $lotes,
            'composicao' => array_replace_recursive([
                'preco' => ['nosso' => $comFiador ? 68.0 : 29.0, 'emolumentos' => $comFiador ? self::EMOLUMENTO : 0.0, 'total' => $comFiador ? 90.95 : 29.0],
                'opcoes' => ['aluguel' => 2500.0, 'aceite_autorizacao' => true] + ($comFiador ? ['fiador' => $fiador] : []),
            ], $composicao),
        ]);
    }

    /** Fatos de uma pessoa limpa com renda 4× o aluguel (a base do `relInqFatos`), para o `ParecerLocacao`. */
    public static function fatos(array $troca = []): array
    {
        return array_replace_recursive([
            'tipo_pessoa' => 'PF',
            'aluguel' => 2500.0,
            'cadastral_irregular' => null,
            'credito' => ['situacao' => 'negativa', 'score' => 750, 'faixa' => null, 'negativacoes' => 0, 'valor_negativado' => null],
            'ccf' => ['situacao' => 'negativa'],
            'restricoes_socios' => null,
            'renda' => ['situacao' => 'positiva', 'valor' => 10000.0],
            'locacao' => ['reu' => 0, 'sem_polo' => 0],
            'outros_reu' => 0,
            'itens' => [],
        ], $troca);
    }

    /** Lote fechado com o resultado dado, registrado na etapa (sem motor), como o `relInqLote`. */
    public static function lote(RelatorioPedido $pedido, string $etapa, array $dados, array $fontes = []): ConsultaLote
    {
        $lote = ConsultaLote::create(['user_id' => $pedido->user_id, 'status' => 'concluido', 'total_participantes' => 1,
            'creditos_cobrados' => 0, 'origem' => ConsultaLote::ORIGEM_RELATORIO, 'fontes_selecionadas' => $fontes]);
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'alvo_tipo' => 'participante',
            'resultado_dados' => $dados, 'status' => ConsultaResultado::STATUS_SUCESSO, 'consultado_em' => now()]);
        $pedido->refresh();
        $lotes = (array) $pedido->lotes;
        $lotes[$etapa][] = $lote->id;
        $pedido->update(['lotes' => $lotes]);

        return $lote;
    }
}
