<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\ProvedorCusto;
use App\Models\RelatorioPedido;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Services\Relatorios\Conhecer\ComposicaoConhecer;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;

class CoberturaRelatorio
{
    private const ROTULOS = ['fiscal' => 'Regularidade fiscal', 'trabalhista' => 'Trabalhista',
        'judicial_federal' => 'Justiça federal', 'judicial_estadual' => 'Justiça estadual',
        'divida' => 'Dívidas', 'protesto' => 'Protestos', 'sancao' => 'Sanções', 'credito' => 'Crédito',
        'rural' => 'Imóveis rurais', 'imoveis_uniao' => 'Imóveis da União', 'marcas' => 'Marcas',
        'valores' => 'Valores a receber', 'participacoes' => 'Participações societárias', 'outros' => 'Outras bases'];

    /** Fontes disponíveis na compra; fontes futuras/condicionais não viram promessa adicional. */
    public function planejar(string $tipo, string $pessoa, array $ufs, ?string $base, string $documento, array $opcoes = []): array
    {
        $entradas = [];
        if ($tipo === 'imovel') {
            foreach ($opcoes['vendedores'] as $i => $vendedor) {
                $mapa = app(ComposicaoImovel::class)->pessoa((string) ($opcoes['modo'] ?? 'compra'), $vendedor['tipo_pessoa'], $opcoes['imovel']['uf'], $vendedor['uf'] ?? null, $vendedor);
                $entradas[] = [$mapa, $vendedor['documento'], 'Vendedor '.($i + 1)];
            }
        } elseif ($tipo === 'bens') {
            $entradas[] = [['base' => app(ComposicaoBens::class)->patrimonio($pessoa, [])['base']], $documento, ''];
        } elseif ($tipo === 'inquilino') {
            $c = app(ComposicaoInquilino::class);
            $entradas[] = [$this->mesclar($c->principal($pessoa, $ufs), $c->processos($pessoa, $ufs)), $documento, ''];
        } elseif (($opcoes['modelo'] ?? null) === 'conhecer') {
            $c = app(ComposicaoConhecer::class);
            // A base local (PEP, União Europeia, Reino Unido) fica fora: não entra nos lotes que `avaliar` lê.
            $entradas[] = [['' => array_merge($c->principal($pessoa, (bool) ($opcoes['credito'] ?? false)), $c->processos(null, $pessoa, (int) ($opcoes['user_id'] ?? 0)))], $documento, ''];
        } else {
            $c = app(ComposicaoEssencial::class);
            $mapa = $c->principal($pessoa, $base ?? ($ufs[0] ?? 'SP'), $ufs, $tipo);
            foreach ($ufs as $uf) {
                $mapa[$uf] = array_unique(array_merge($mapa[$uf] ?? [], $c->processosDaUf($uf, $pessoa), $c->processosFederais($uf, $pessoa)));
            }
            $entradas[] = [$mapa, $documento, ''];
        }
        $blocos = [];
        foreach ($entradas as [$mapa, $doc, $prefixo]) {
            foreach ($mapa as $uf => $fontes) {
                foreach ($fontes as $fonte) {
                    $grupo = app(LeitorResultados::class)->grupoDe($fonte);
                    if (in_array($grupo, ['identificacao', 'privada', 'imoveis'], true)) {
                        continue;
                    }
                    if (str_starts_with($fonte, 'credito_') || in_array($fonte, ['renda_presumida', 'cheque_sem_fundo', 'restricoes_socios_pj', 'cadastro_quod'], true)) {
                        $grupo = 'credito';
                    }
                    if ($grupo === 'processos' && self::federal($fonte)) {
                        $grupo = 'judicial_federal';
                    } elseif (str_starts_with($grupo, 'tj_') || $grupo === 'processos') {
                        $grupo = 'judicial_estadual';
                    }
                    $escopo = $grupo === 'judicial_estadual' ? $uf : '';
                    $id = $doc.'|'.$grupo.'|'.$escopo;
                    $blocos[$id] ??= ['id' => $id, 'documento' => $doc, 'rotulo' => trim($prefixo.' '.(self::ROTULOS[$grupo] ?? $grupo).' '.$escopo), 'fontes' => []];
                    $blocos[$id]['fontes'][] = $fonte;
                }
            }
        }
        foreach ($blocos as &$bloco) {
            $bloco['fontes'] = array_values(array_unique($bloco['fontes']));
        }

        return ['versao' => 1, 'regra' => 'Identificação válida e uma resposta útil por bloco. Bloco inteiro ausente recebe compensação proporcional do serviço, preservados custos externos pagos.',
            'blocos' => array_values($blocos)];
    }

    public function avaliar(RelatorioPedido $pedido): array
    {
        $promessa = data_get($pedido->composicao, 'cobertura_prometida');
        if (! is_array($promessa)) {
            return [];
        }
        $resultados = ConsultaResultado::whereIn('consulta_lote_id', $pedido->todosLotes())->with(['participante', 'cliente'])->get();
        $leitor = app(LeitorResultados::class);
        // Kit da escritura: certidão que respondeu mas não entrou na pasta (`documento|fonte`) não foi entregue.
        $semPdf = (array) data_get($pedido->composicao, 'sem_pdf', []);
        $blocos = [];
        foreach ($promessa['blocos'] as $bloco) {
            $situacoes = [];
            foreach ($resultados as $resultado) {
                $doc = Documento::normalizar($resultado->alvo_documento ?? $resultado->participante?->documento
                    ?? $resultado->cliente?->documento ?? '') ?? '';
                if ($doc !== Documento::normalizar($bloco['documento'])) {
                    continue;
                }
                foreach ($bloco['fontes'] as $fonte) {
                    $situacoes[] = in_array($doc.'|'.$fonte, $semPdf, true) ? 'sem_pdf' : $leitor->situacao((array) $resultado->resultado_dados, $fonte);
                }
            }
            $entregue = array_intersect($situacoes, [LeitorResultados::NEGATIVA, LeitorResultados::POSITIVA]) !== [];
            $blocos[] = $bloco + ['entregue' => $entregue, 'situacoes' => array_values(array_unique($situacoes))];
        }

        return ['parcial' => in_array(false, array_column($blocos, 'entregue'), true), 'blocos' => $blocos];
    }

    public function compensar(RelatorioPedido $pedido): void
    {
        DB::transaction(function () use ($pedido) {
            $linha = RelatorioPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $comp = (array) $linha->composicao;
            if ($linha->status !== RelatorioPedido::STATUS_PRONTO || $linha->estornado_em !== null || isset($comp['compensacao_cobertura']['concluida_em'])) {
                return;
            }
            $cobertura = $this->avaliar($linha);
            if ($cobertura === []) {
                return;
            }
            $comp['cobertura_entregue'] = $cobertura;
            if (ConsultaLote::whereIn('id', $linha->todosLotes())->whereNotIn('status', [ConsultaLote::STATUS_CONCLUIDO, ConsultaLote::STATUS_ERRO, ConsultaLote::STATUS_FINALIZADO])->exists()) {
                $comp['compensacao_cobertura'] = ['estado' => 'aguardando_lotes'];
                $linha->update(['composicao' => $comp]);

                return;
            }
            $ausentes = count(array_filter($cobertura['blocos'], fn ($b) => ! $b['entregue']));
            $preco = (array) ($comp['preco'] ?? []);
            $cartorio = (float) ($preco['imoveis_total'] ?? $preco['emolumento'] ?? 0);
            $servico = max(0, (float) $linha->preco_cobrado - $cartorio - (float) data_get($preco, 'aprofundamento.total', 0) - (float) ($preco['credito_completo'] ?? 0));
            $jaDevolvido = array_sum(array_filter((array) ($comp['estornos_parciais'] ?? []),
                fn ($chave) => ! str_starts_with((string) $chave, 'cartorio_reembolso_'), ARRAY_FILTER_USE_KEY));
            $custosPagos = (float) ProvedorCusto::whereIn('consulta_lote_id', $linha->todosLotes())->where('billable', true)
                ->whereNotIn('fonte_chave', ['pesquisa_previa_bens', 'registradores_matricula', 'registradores_matricula_direta', 'registradores_certidao', 'registradores_certidao_direta'])
                ->where('custo_reais', '>', 0)->sum('custo_reais');
            $medicoes = (array) ($comp['medicoes_operacionais'] ?? []);
            foreach ($medicoes as $medicao) {
                if (data_get($medicao, 'ia_texto.solicitada') && data_get($medicao, 'ia_texto.custo_reais') === null) {
                    $comp['compensacao_cobertura'] = ['estado' => 'aguardando_custos'];
                    $linha->update(['composicao' => $comp]);

                    return;
                }
            }
            $ia = array_sum(array_map(fn ($m) => (float) data_get($m, 'ia_texto.custo_reais', 0)
                + (float) data_get($m, 'ia_matricula.custo_reais', 0), $medicoes));
            $candidato = count($cobertura['blocos']) > 0 ? floor($servico * $ausentes / count($cobertura['blocos']) * 100 + 0.000001) / 100 : 0;
            $valor = round(min($candidato, max(0, $servico - $jaDevolvido - $custosPagos - $ia)), 2);
            if ($valor > 0) {
                RelatorioPedidoService::devolver($linha, $valor, 'Compensação por '.$ausentes.' bloco(s) ausente(s): relatório #'.$linha->id);
                $comp['estornos_parciais']['cobertura'] = $valor;
            }
            // Na mesma transação e sob a mesma trava: `concluida_em` impede a segunda devolução.
            $credito = $this->creditoNaoEntregue($linha, $cobertura['blocos'], $valor, $ausentes);
            if ($credito > 0) {
                RelatorioPedidoService::devolver($linha, $credito, 'Crédito sem resposta: relatório #'.$linha->id);
                $comp['estornos_parciais']['credito'] = $credito;
            }
            $comp['compensacao_cobertura'] = ['valor' => $valor, 'blocos_ausentes' => $ausentes, 'custos_externos_preservados' => $custosPagos,
                'concluida_em' => now()->toIso8601String()];
            $linha->update(['composicao' => $comp]);
        });
    }

    /**
     * Conhecer com crédito e sem resposta do score: o que foi pago pelo crédito, depois do desconto do
     * plano, menos o que a cobertura já devolveu pelo bloco dele, e nunca além do que ainda não voltou.
     * O score que chegou conta como resposta mesmo com as negativações inconclusivas.
     */
    private function creditoNaoEntregue(RelatorioPedido $linha, array $blocos, float $cobertura, int $ausentes): float
    {
        $adicional = (float) data_get($linha->composicao, 'preco.credito_completo', 0);
        $bruto = (float) data_get($linha->composicao, 'preco.bruto', 0) - $adicional;
        if (! $linha->conhecer() || ! data_get($linha->composicao, 'opcoes.credito') || $bruto <= 0) {
            return 0.0;
        }
        $leitor = app(LeitorResultados::class);
        $chave = $linha->tipo_pessoa === 'PF' ? 'credito_score_pf' : 'credito_score_pj';
        $dados = GerarRelatorioJob::dadosDosLotes($linha->todosLotes());
        if (isset($leitor->bloco($dados, $chave)['score'])
            || in_array($leitor->situacao($dados, $chave), [LeitorResultados::NEGATIVA, LeitorResultados::POSITIVA], true)) {
            return 0.0;
        }
        $cobrado = (float) $linha->preco_cobrado;
        // Pedido de antes de o valor ficar gravado: vale o preço da config.
        $doCredito = (float) (data_get($linha->composicao, 'preco.credito') ?? config('relatorios.conhecer.precos.credito', 15.00));
        $pago = ($cobrado - $adicional) * min(1, $doCredito / $bruto);
        $doBloco = array_filter($blocos, fn (array $b) => ! $b['entregue'] && in_array($chave, $b['fontes'], true)) !== [] ? $cobertura / $ausentes : 0;

        return max(0.0, round(min($pago - $doBloco, $cobrado - $linha->devolvido() - $cobertura), 2));
    }

    /** Processo da Justiça Federal: a fonte do TRF ou o PDPJ filtrado por um TRF (`pdpj_processos_trf1_g2`). */
    private static function federal(string $fonte): bool
    {
        return str_starts_with($fonte, 'trf') || str_starts_with($fonte, PdpjProcessosFonte::PREFIXO.'trf');
    }

    private function mesclar(array $a, array $b): array
    {
        foreach ($b as $uf => $fontes) {
            $a[$uf] = array_merge($a[$uf] ?? [], $fontes);
        }

        return $a;
    }
}
