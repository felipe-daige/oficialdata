<?php

/*
 * Auxiliares dos testes do relatório do imóvel (R2 e Kit da escritura). Sem chamada paga:
 * catálogo, fonte de matrícula, leitor de IA e lotes são falsos.
 */

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Cartorio\LeituraMatricula;
use App\Services\Relatorios\LoteRelatorio;
use Illuminate\Support\Facades\Storage;

// CPF 529.982.247-25 e 111.444.777-35 e CNPJ 11.222.333/0001-81 têm DV válido.
const R2_CPF = '52998224725';
const R2_CPF2 = '11144477735';
const R2_CNPJ = '11222333000181';

if (! function_exists('r2Catalogo')) {
    function r2Catalogo(?array $disponiveis = null): void
    {
        $disponiveis ??= ['cnd_federal', 'cndt', 'certidao_trf', 'protestos_resumo', 'pgfn_devedores', 'ceis', 'tjsp_esaj_primeiro_grau',
            'geosampa_tombamento', 'geosampa_desapropriacao', 'geosampa_melhoramento_viario', 'geosampa_areas_contaminadas',
            'geosampa_imovel_notificado', 'pref_sp_valor_referencia', 'pref_sp_multas_unai'];
        $cat = Mockery::mock(App\Services\Advocacia\CatalogoFontesAvulsas::class);
        $cat->shouldReceive('chavesDisponiveis')->andReturn($disponiveis);
        $cat->shouldReceive('aceitaTipo')->andReturn(true);
        $cat->shouldReceive('fonteDe')->andReturn(null);
        app()->instance(App\Services\Advocacia\CatalogoFontesAvulsas::class, $cat);
    }

    /** Resultado com a matrícula arquivada no disco do dono (acervo). */
    function r2Acervo(User $dono): ConsultaResultado
    {
        $path = "comprovantes/{$dono->id}/2026/10/Registradores Matricula 555__".uniqid().'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 matrícula '.uniqid());
        $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'r2-'.uniqid()]);

        return ConsultaResultado::create([
            'consulta_lote_id' => $lote->id,
            'status' => ConsultaResultado::STATUS_SUCESSO,
            'resultado_dados' => ['registradores_matricula' => ['status_consulta' => 'SUCESSO', 'comprovante_arquivo' => $path,
                'matricula' => '555', 'cartorio' => '1', 'municipio' => 'Campo Grande', 'uf' => 'MS']],
            'consultado_em' => now(),
        ]);
    }

    function r2Leitor(string $status, ?array $leitura = null): void
    {
        $leitor = Mockery::mock(LeituraMatricula::class)->makePartial();
        $leitor->shouldReceive('ler')->andReturn(['status' => $status, 'leitura' => $leitura, 'recusados' => 0,
            'motivo' => $status === 'concluida' ? null : 'Ilegível.', 'medicao' => ['modelo' => 't', 'tokens_entrada' => 1, 'tokens_saida' => 1, 'custo_reais' => 0.01, 'segundos' => 1]]);
        app()->instance(LeituraMatricula::class, $leitor);
    }

    /** Lotes falsos: criam o registro e não chamam o motor. */
    function r2Lotes(): void
    {
        $lotes = Mockery::mock(LoteRelatorio::class);
        $lotes->shouldReceive('abrir')->andReturnUsing(function (RelatorioPedido $pedido, array $alvo, array $fontes, string $etapa) {
            $lote = ConsultaLote::create(['user_id' => $pedido->user_id, 'status' => ConsultaLote::STATUS_CONCLUIDO, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'r2-l-'.uniqid(), 'fontes_selecionadas' => $fontes]);
            $l = (array) $pedido->lotes;
            $l[$etapa][] = $lote->id;
            $pedido->update(['lotes' => $l]);

            return $lote;
        });
        $lotes->shouldReceive('fechados')->andReturn(true);
        app()->instance(LoteRelatorio::class, $lotes);
    }

    function r2Dados(array $sobrepor = []): array
    {
        return array_replace(['vendedores' => [['documento' => R2_CPF, 'nome' => 'MARIA DA SILVA']], 'aceite' => 1], $sobrepor);
    }
}
