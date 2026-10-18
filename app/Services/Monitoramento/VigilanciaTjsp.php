<?php

namespace App\Services\Monitoramento;

use App\Models\VigilanciaExecucao;
use App\Models\VigilanciaParte;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Esaj\EnumerarRelacaoTjsp;
use App\Services\Consultas\Fontes\Advocacia\TjspEprocDistribuicaoFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte;
use App\Services\Consultas\Providers\IndiceDistribuicaoProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Execução isolada do TJSP; não altera roteamento, preço ou alcance de outro tribunal. */
class VigilanciaTjsp
{
    public function __construct(
        private EnumerarRelacaoTjsp $enumerador,
        private IndiceDistribuicaoProvider $indice,
        private DescobertasTjsp $descobertas,
    ) {}

    public function estruturaPronta(): bool
    {
        return Schema::hasTable('vigilancia_execucoes') && Schema::hasTable('processo_documentos')
            && Schema::hasTable('vigilancia_descobertas') && Schema::hasColumn('vigilancias_parte', 'tjsp_ultima_completa_em');
    }

    public function executar(VigilanciaParte $v): array
    {
        $resultado = ['chamadas' => 0, 'processos' => 0, 'novos' => 0, 'alertas' => 0];
        // Gate de schema falha fechado: nada volta para o caminho antigo que inferia alertas de
        // IDs globais. Instalar o delta não liga o motor nem o envio de alertas.
        if (! $this->estruturaPronta()) {
            return $resultado;
        }
        $trava = Cache::lock('vigilancia-tjsp:'.$v->id, 900);
        if (! $trava->get()) {
            return $resultado;
        }

        try {
            $v = $v->fresh(['participante', 'cliente']);
            if (! $this->descobertas->ativa($v) || ! \App\Support\Documento::valido($v->documento() ?? '')) {
                return $resultado;
            }
            $documento = $v->documento();
            $execucao = VigilanciaExecucao::where('vigilancia_id', $v->id)->whereNull('finalizada_em')->latest('id')->first();
            if ($execucao && ($execucao->documento !== $documento || $execucao->iniciada_em->lt($v->inicio_vigilancia_em ?? $v->created_at))) {
                $execucao->update(['status' => 'substituida', 'finalizada_em' => now()]);
                $execucao = null;
            }
            if (! $execucao) {
                if ($v->inclusa_plano && ! app(FranquiaPartes::class)->reservarVerificacao($v)) {
                    $v->update(['proxima_varredura_em' => now()->addDays(7)]);

                    return $resultado;
                }
                $acervos = array_fill_keys($v->grau === 1 ? ['cpopg'] : ['cposg', 'cposgcr'], []);
                $execucao = VigilanciaExecucao::create([
                    'vigilancia_id' => $v->id, 'user_id' => $v->user_id, 'documento' => $documento,
                    'status' => 'pendente', 'iniciada_em' => now(),
                    'acervos' => $acervos + [
                        'indice_distribuicao' => ['status' => 'pendente'],
                        'eproc_documental' => ['status' => 'indisponivel', 'motivo' => 'acesso_documental_nao_homologado'],
                    ],
                ]);
            }
            $v->update(['tjsp_ultima_tentativa_em' => now()]);
            $fonte = $v->grau === 1 ? new TjspEsajPrimeiroGrauFonte : new TjspEsajSegundoGrauFonte;
            $orcamento = max(1, min(VigilanciaParte::PAGINAS_MAX, (int) $v->paginas_por_varredura));
            $acervos = $execucao->acervos;
            $concluidaNestaTentativa = false;
            $nomes = $v->grau === 1 ? ['cpopg'] : ['cposg', 'cposgcr'];
            for ($n = 0; $n < $orcamento; $n++) {
                // Justiça entre acervos mesmo com orçamento 1: a porta que falha não pode
                // monopolizar as próximas rodadas. Menor número de tentativas vai primeiro.
                $pendentes = array_filter($nomes, fn ($nome) => ! in_array($acervos[$nome]['status'] ?? '', ['concluida', 'parcial'], true));
                usort($pendentes, fn ($a, $b) => ($acervos[$a]['chamadas'] ?? 0) <=> ($acervos[$b]['chamadas'] ?? 0));
                $acervo = $pendentes[0] ?? null;
                if ($acervo === null) {
                    break;
                }
                $estado = $acervos[$acervo];
                $entrada = ['documento' => $documento];
                if (! $fonte->pronta() || ! $fonte->aplicavelPara($entrada)) {
                    $acervos[$acervo] = ['status' => 'indisponivel', 'chamadas' => ($estado['chamadas'] ?? 0) + 1,
                        'motivo' => 'fonte_inelegivel'];

                    continue;
                }
                $baseline = ! VigilanciaExecucao::where('vigilancia_id', $v->id)
                    ->where('id', '<', $execucao->id)->where('iniciada_em', '>=', $v->inicio_vigilancia_em ?? $v->created_at)
                    ->whereNotNull('finalizada_em')->whereJsonContains('acervos->'.$acervo.'->status', 'concluida')->exists();
                // Um erro de elegibilidade não é checkpoint de enumeração.
                if (! isset($estado['versao'])) {
                    $estado = [];
                }
                try {
                    $acervos[$acervo] = $this->enumerador->executar($documento, $acervo, 1, $estado,
                        function (array $checkpoint, RespostaProvider $resposta) use ($v, $execucao, $fonte, $acervo, $baseline, &$resultado, &$acervos) {
                            $r = DB::transaction(function () use ($v, $execucao, $fonte, $acervo, $baseline, $checkpoint, $resposta, &$acervos) {
                                $r = ['processos' => 0, 'novos' => 0, 'alertas' => 0];
                                $vigente = VigilanciaParte::whereKey($v->id)->lockForUpdate()->first();
                                if (! $this->descobertas->ativa($vigente) || $vigente->documento() !== $execucao->documento) {
                                    throw new \RuntimeException('Vigilância deixou de estar elegível durante a consulta.');
                                }
                                if (in_array($resposta->status, ['sucesso', 'nao_encontrado'], true)
                                    && ! ($resposta->raw['data'][0]['documento_nao_indexado'] ?? false)) {
                                    $r = $this->descobertas->registrar($vigente, $execucao, $fonte, $resposta->raw, $acervo, $baseline);
                                }
                                $acervos[$acervo] = $checkpoint;
                                $execucao->update(['acervos' => $acervos]);

                                return $r;
                            });
                            foreach ($r as $chave => $valor) {
                                $resultado[$chave] += $valor;
                            }
                        });
                    $resultado['chamadas']++;
                    if (($acervos[$acervo]['status'] ?? '') === 'concluida') {
                        $concluidaNestaTentativa = true;
                    }
                } catch (\Throwable $e) {
                    report($e);
                    // Estado anterior conserva o cursor: falha ao persistir não perde página.
                    $acervos[$acervo] = $estado + ['status' => 'erro'];
                    $acervos[$acervo]['status'] = 'erro';
                    $acervos[$acervo]['motivo'] = 'falha_execucao';
                    $resultado['chamadas']++;
                }
            }

            // Complemento local roda inclusive quando TODAS as portas e-SAJ falham ou vêm vazias.
            $this->consultarIndice($v, $execucao, $acervos, $resultado);
            $terminouRelacoes = collect($nomes)->every(fn ($a) => in_array($acervos[$a]['status'] ?? '', ['concluida', 'parcial'], true));
            $algumaResposta = collect($nomes)->contains(fn ($a) => in_array($acervos[$a]['ultimo_desfecho'] ?? '', ['sucesso', 'nao_encontrado'], true));
            $execucao->update([
                'acervos' => $acervos,
                // Índice nominal e acesso documental não homologado impedem conclusão integral.
                'status' => $terminouRelacoes || $algumaResposta ? 'parcial' : 'indisponivel',
                'finalizada_em' => $terminouRelacoes ? now() : null,
            ]);
            // Não confundir tentativa, relação conferida e conclusão de todos os acervos.
            // `ultima_varredura_em` legado só avança com conclusão válida de relação completa.
            $mudancas = ['proxima_varredura_em' => $terminouRelacoes
                ? now()->addDays($v->frequencia_dias) : now()->addHour()];
            if ($concluidaNestaTentativa) {
                $mudancas['tjsp_ultima_valida_em'] = now();
                $mudancas['ultima_varredura_em'] = now();
            }
            if ($terminouRelacoes) {
                $mudancas['varreduras_total'] = (int) $v->varreduras_total + 1;
            }
            if ($this->descobertas->ativa($v->fresh())) {
                $v->update($mudancas);
            }

            return $resultado;
        } finally {
            $trava->release();
        }
    }

    private function consultarIndice(VigilanciaParte $v, VigilanciaExecucao $execucao, array &$acervos, array &$resultado): void
    {
        $fonte = new TjspEprocDistribuicaoFonte;
        if (! $fonte->pronta()) {
            $acervos['indice_distribuicao'] = ['status' => 'indisponivel', 'motivo' => 'fonte_inelegivel'];

            return;
        }
        try {
            $resposta = $this->indice->consultar($fonte->slug(), $fonte->params([
                'documento' => $v->documento(), 'nome' => $v->nomeDaParte(), 'grau' => $v->grau,
            ]));
            $resultado['chamadas']++;
            $raw = $resposta->raw;
            $raw['data'][0]['processos'] = array_values(array_filter($raw['data'][0]['processos'] ?? [],
                fn ($p) => (int) ($p['grau'] ?? 0) === $v->grau));
            $status = match ($resposta->status) {
                'sucesso' => 'identidade_pendente',
                'nao_encontrado' => 'parcial', // Índice nominal não prova negativa documental.
                default => 'indisponivel',
            };
            if (in_array($resposta->status, ['sucesso', 'nao_encontrado'], true)) {
                $r = $this->descobertas->registrar($v, $execucao, $fonte, $raw, 'indice_distribuicao', true);
                foreach ($r as $chave => $valor) {
                    $resultado[$chave] += $valor;
                }
            }
            $acervos['indice_distribuicao'] = ['status' => $status, 'tentativa_em' => now()->toIso8601String(),
                'motivo' => 'indice_nominal_nao_prova_identidade_ou_integralidade'];
        } catch (\Throwable $e) {
            report($e);
            $acervos['indice_distribuicao'] = ['status' => 'erro', 'motivo' => 'falha_indice'];
        }
    }
}
