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
    public const TRAVA_SEGUNDOS = 900;

    public const ADIAMENTO_SEGUNDOS = self::TRAVA_SEGUNDOS + 5;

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
        $trava = Cache::lock('vigilancia-tjsp:'.$v->id, self::TRAVA_SEGUNDOS);
        if (! $trava->get()) {
            $this->adiar($v);

            return $resultado + ['adiadas' => 1, 'pendentes' => 1];
        }

        try {
            $v = $v->fresh(['participante', 'cliente']);
            if (! $this->descobertas->ativa($v) || ! \App\Support\Documento::valido($v->documento() ?? '')) {
                return $resultado + ['canceladas' => 1, 'pendentes' => 1];
            }
            $documento = $v->documento();
            $execucao = VigilanciaExecucao::where('vigilancia_id', $v->id)->whereNull('finalizada_em')
                ->whereRaw("not jsonb_exists(acervos, 'somente_indice')")->latest('id')->first();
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
            $nomes = $this->prepararParticoes($acervos, $v->grau);
            for ($n = 0; $n < $orcamento; $n++) {
                $vigente = $v->fresh();
                if (! $this->descobertas->ativa($vigente) || $vigente->documento() !== $documento) {
                    return $resultado + ['canceladas' => 1, 'pendentes' => 1];
                }
                $nomes = $this->prepararParticoes($acervos, $v->grau);
                // Justiça entre acervos mesmo com orçamento 1: a porta que falha não pode
                // monopolizar as próximas rodadas. Menor número de tentativas vai primeiro.
                $pendentes = array_filter($nomes, fn ($nome) => ! in_array($acervos[$nome]['status'] ?? '', ['concluida', 'parcial'], true));
                usort($pendentes, fn ($a, $b) => ($acervos[$a]['chamadas'] ?? 0) <=> ($acervos[$b]['chamadas'] ?? 0));
                $recorte = $pendentes[0] ?? null;
                if ($recorte === null) {
                    break;
                }
                $foro = $recorte === 'cpopg_foro506' ? 506 : null;
                $acervo = $foro === null ? $recorte : 'cpopg';
                $estado = $acervos[$recorte];
                // Documento já validado; a elegibilidade comercial legada consulta o cache
                // das Câmaras e não representa o Colégio. Cada acervo é sondado separadamente,
                // sem custo; o provider mantém os guards de egresso e de documento não indexado.
                if (! $fonte->pronta()) {
                    $acervos[$recorte] = ['status' => 'indisponivel', 'chamadas' => ($estado['chamadas'] ?? 0) + 1,
                        'motivo' => 'fonte_inelegivel'];

                    continue;
                }
                $baseline = ! VigilanciaExecucao::where('vigilancia_id', $v->id)
                    ->where('id', '<', $execucao->id)->where('iniciada_em', '>=', $v->inicio_vigilancia_em ?? $v->created_at)
                    ->whereNotNull('finalizada_em')->whereJsonContains('acervos->'.$recorte.'->status', 'concluida')->exists();
                // Um erro de elegibilidade não é checkpoint de enumeração.
                if (! isset($estado['versao'])) {
                    $estado = [];
                }
                $acervosAntes = $acervos;
                try {
                    $this->enumerador->executar($documento, $acervo, 1, $estado,
                        function (array $checkpoint, RespostaProvider $resposta) use ($v, $execucao, $fonte, $acervo, $recorte, $foro, $baseline, &$resultado, &$acervos) {
                            $r = DB::transaction(function () use ($v, $execucao, $fonte, $acervo, $recorte, $foro, $baseline, $checkpoint, $resposta, &$acervos) {
                                $r = ['processos' => 0, 'novos' => 0, 'alertas' => 0];
                                $vigente = VigilanciaParte::whereKey($v->id)->lockForUpdate()->first();
                                if (! $this->descobertas->ativa($vigente) || $vigente->documento() !== $execucao->documento) {
                                    throw new \RuntimeException('Vigilância deixou de estar elegível durante a consulta.');
                                }
                                if (in_array($resposta->status, ['sucesso', 'nao_encontrado'], true)
                                    && ! ($resposta->raw['data'][0]['documento_nao_indexado'] ?? false)) {
                                    $raw = $resposta->raw;
                                    if ($foro !== null) {
                                        $raw['data'][0]['foro_relacao'] = $foro;
                                    }
                                    // Partição é evidência do mesmo acervo: sobreposição não cria
                                    // outra descoberta nem altera a identidade do documento.
                                    $r = $this->descobertas->registrar($vigente, $execucao, $fonte, $raw, $acervo, $baseline);
                                }
                                $acervos[$recorte] = $checkpoint;
                                $this->prepararParticoes($acervos, $v->grau);
                                $execucao->update(['acervos' => $acervos]);

                                return $r;
                            });
                            foreach ($r as $chave => $valor) {
                                $resultado[$chave] += $valor;
                            }
                        }, foro: $foro);
                    $resultado['chamadas']++;
                    if (($acervos[$recorte]['status'] ?? '') === 'concluida') {
                        $concluidaNestaTentativa = true;
                    }
                } catch (\Throwable $e) {
                    report($e);
                    // Estado anterior conserva o cursor: falha ao persistir não perde página.
                    $acervos = $acervosAntes;
                    $acervos[$recorte] = $estado + ['status' => 'erro'];
                    $acervos[$recorte]['status'] = 'erro';
                    $acervos[$recorte]['motivo'] = 'falha_execucao';
                    $resultado['chamadas']++;
                }
            }

            // Complemento local roda inclusive quando TODAS as portas e-SAJ falham ou vêm vazias.
            $nomes = $this->prepararParticoes($acervos, $v->grau);
            $this->consultarIndice($v, $execucao, $acervos, $resultado);
            $terminouRelacoes = collect($nomes)->every(fn ($a) => in_array($acervos[$a]['status'] ?? '', ['concluida', 'parcial'], true))
                && ($acervos['indice_distribuicao']['fim'] ?? false);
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
            } else {
                return $resultado + ['canceladas' => 1, 'pendentes' => 1];
            }

            return $resultado + ['pendentes' => $terminouRelacoes ? 0 : 1];
        } finally {
            $trava->release();
        }
    }

    private function prepararParticoes(array &$acervos, int $grau): array
    {
        if ($grau !== 1) {
            return ['cposg', 'cposgcr'];
        }
        // Só o corte efetivamente observado abre o foro comprovado. Não repetir até 1000
        // como se a relação geral fosse completa nem multiplicar o orçamento por partição.
        if (in_array('teto1000_origem', $acervos['cpopg']['problemas'] ?? [], true)) {
            $acervos['cpopg']['status'] = 'parcial';
            $acervos['cpopg']['motivo'] = 'teto1000_origem';
            $acervos['cpopg']['cobertura_integral'] = false;
            $acervos['cpopg_foro506'] ??= [];

            return ['cpopg', 'cpopg_foro506'];
        }

        return ['cpopg'];
    }

    private function adiar(VigilanciaParte $v): void
    {
        DB::transaction(function () use ($v) {
            $vigente = VigilanciaParte::whereKey($v->id)->lockForUpdate()->first();
            if (! $this->descobertas->ativa($vigente)) {
                return;
            }
            // O scheduler horário é a segunda via durável se o worker cair entre commit e enqueue.
            // Não toca no checkpoint nem na propriedade/expiração da trava de outro executor.
            $quando = now()->addSeconds(self::ADIAMENTO_SEGUNDOS);
            $vigente->update(['proxima_varredura_em' => $quando]);
        });
    }

    private function consultarIndice(VigilanciaParte $v, VigilanciaExecucao $execucao, array &$acervos, array &$resultado): void
    {
        if (($acervos['indice_distribuicao']['fim'] ?? false) === true) {
            return;
        }
        $estado = $acervos['indice_distribuicao'] ?? [];
        $fonte = new TjspEprocDistribuicaoFonte;
        if (! $fonte->pronta()) {
            $acervos['indice_distribuicao'] = array_replace($estado, ['status' => 'indisponivel', 'motivo' => 'fonte_inelegivel']);

            return;
        }
        try {
            $resposta = $this->indice->consultar($fonte->slug(), $fonte->params([
                'documento' => $v->documento(), 'nome' => $v->nomeDaParte(), 'grau' => $v->grau,
                'cursor' => $acervos['indice_distribuicao']['cursor'] ?? null,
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
            if (! in_array($resposta->status, ['sucesso', 'nao_encontrado'], true)) {
                $acervos['indice_distribuicao'] = array_replace($estado, [
                    'status' => $status, 'tentativa_em' => now()->toIso8601String(),
                    'motivo' => 'falha_indice',
                ]);

                return;
            }
            if (in_array($resposta->status, ['sucesso', 'nao_encontrado'], true)) {
                $baseline = ! VigilanciaExecucao::where('vigilancia_id', $v->id)
                    ->where('id', '<', $execucao->id)->where('iniciada_em', '>=', $v->inicio_vigilancia_em ?? $v->created_at)
                    ->whereJsonContains('acervos->indice_distribuicao->fim', true)->exists();
                $r = $this->descobertas->registrar($v, $execucao, $fonte, $raw, 'indice_distribuicao', $baseline);
                foreach ($r as $chave => $valor) {
                    $resultado[$chave] += $valor;
                }
            }
            $cursor = $resposta->raw['data'][0]['proximo_cursor'] ?? null;
            $acervos['indice_distribuicao'] = ['status' => $status, 'tentativa_em' => now()->toIso8601String(),
                'cursor' => $cursor, 'fim' => $cursor === null && in_array($resposta->status, ['sucesso', 'nao_encontrado'], true),
                'paginas_lidas' => (int) ($acervos['indice_distribuicao']['paginas_lidas'] ?? 0) + 1,
                'total_declarado' => $resposta->raw['data'][0]['total_encontrado'] ?? null,
                'motivo' => 'indice_nominal_nao_prova_identidade_ou_integralidade'];
        } catch (\Throwable $e) {
            report($e);
            // Falha não abre outro snapshot nem perde páginas já persistidas.
            $acervos['indice_distribuicao'] = array_replace($estado, [
                'status' => 'erro', 'tentativa_em' => now()->toIso8601String(), 'motivo' => 'falha_indice',
            ]);
        }
    }

    /** Só leitura local após coleta: não consulta portais, reserva franquia ou move a cadência. */
    public function executarSomenteIndice(VigilanciaParte $v): int
    {
        if (! $this->estruturaPronta()) {
            return 0;
        }
        $trava = Cache::lock('vigilancia-tjsp:'.$v->id, 900);
        if (! $trava->get()) {
            return 0;
        }
        try {
            $v = $v->fresh(['participante', 'cliente']);
            if (! $this->descobertas->ativa($v)) {
                return 0;
            }
            $execucao = VigilanciaExecucao::where('vigilancia_id', $v->id)->whereNull('finalizada_em')
                ->whereRaw("jsonb_exists(acervos, 'somente_indice')")->latest('id')->first();
            if ($execucao && $execucao->documento !== $v->documento()) {
                $execucao->update(['status' => 'substituida', 'finalizada_em' => now()]);
                $execucao = null;
            }
            $execucao ??= VigilanciaExecucao::create([
                'vigilancia_id' => $v->id, 'user_id' => $v->user_id, 'documento' => $v->documento(),
                'status' => 'pendente', 'iniciada_em' => now(),
                'acervos' => ['somente_indice' => true, 'indice_distribuicao' => ['status' => 'pendente']],
            ]);
            $acervos = $execucao->acervos;
            $resultado = ['chamadas' => 0, 'processos' => 0, 'novos' => 0, 'alertas' => 0];
            $this->consultarIndice($v, $execucao, $acervos, $resultado);
            $execucao->update(['acervos' => $acervos, 'status' => 'parcial',
                'finalizada_em' => ($acervos['indice_distribuicao']['fim'] ?? false) ? now() : null]);

            return $resultado['novos'];
        } finally {
            $trava->release();
        }
    }
}
