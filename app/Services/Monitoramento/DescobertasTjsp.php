<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Models\ProcessoDocumento;
use App\Models\VigilanciaDescoberta;
use App\Models\VigilanciaExecucao;
use App\Models\VigilanciaParte;
use App\Services\AlertaCentralService;
use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;

/** Vínculos e eventos restritos ao documento desta execução; pasta do processo não é identidade. */
class DescobertasTjsp
{
    public function __construct(private PersistenciaProcessos $persistencia, private AlertaCentralService $alertas) {}

    public function registrar(VigilanciaParte $vigilancia, VigilanciaExecucao $execucao, FonteProcessual $fonte, array $raw, string $acervo, bool $baseline): array
    {
        $resultado = ['processos' => 0, 'novos' => 0, 'alertas' => 0];
        foreach ($fonte->registrosDe($raw) as $registro) {
            $numero = Processo::normalizarNumero($registro[$fonte->chaveNumeroNoRegistro()] ?? null);
            if ($numero === '' || Processo::tribunalDoNumero($numero) !== '8.26'
                || (isset($registro['grau']) && (int) $registro['grau'] !== (int) $vigilancia->grau)) {
                continue;
            }

            // Trava de conta/CNJ cobre também dois documentos diferentes descobrindo o MESMO
            // processo ao mesmo tempo. Outros consumidores conservam a unique da persistência.
            $r = DB::transaction(function () use ($vigilancia, $execucao, $fonte, $raw, $registro, $numero, $acervo, $baseline) {
                DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['descoberta-tjsp:'.$vigilancia->user_id.':'.$numero]);
                $vigente = $vigilancia->fresh();
                if (! $this->ativa($vigente) || $vigente->documento() !== $execucao->documento
                    || $execucao->vigilancia_id !== $vigente->id || $execucao->user_id !== $vigente->user_id) {
                    return ['processos' => 0, 'novos' => 0, 'alertas' => 0];
                }

                $nominal = $acervo === 'indice_distribuicao';
                $registro['leitura_rasa'] = true;
                if ($nominal) {
                    $registro['descoberta_execucao_id'] = $execucao->id;
                }
                $r = $this->persistencia->gravar($fonte, ['data' => [['processos' => [$registro]]]],
                    $vigilancia->user_id, $vigilancia->participante_id, $vigilancia->cliente_id);
                $processo = Processo::comArquivados()->where('user_id', $vigilancia->user_id)->where('numero_cnj', $numero)->firstOrFail();
                $evidencia = [
                    'execucao_id' => $execucao->id, 'acervo' => $acervo, 'fonte' => $fonte->chave(),
                    'grau' => (int) $vigilancia->grau, 'consultado_em' => now()->toIso8601String(),
                    'metodo' => $nominal ? 'nome' : 'consulta_documental',
                    'pagina' => $raw['data'][0]['pagina_atual'] ?? null,
                    'sha256_resposta' => hash('sha256', json_encode($raw, JSON_THROW_ON_ERROR)),
                ];
                if (isset($raw['data'][0]['foro_relacao'])) {
                    $evidencia['foro_relacao'] = $raw['data'][0]['foro_relacao'];
                    $evidencia['alcance'] = 'particao_por_foro';
                }
                $vinculo = ProcessoDocumento::where('processo_id', $processo->id)->where('documento', $execucao->documento)
                    ->lockForUpdate()->firstOrNew();
                $vinculo->processo_id = $processo->id;
                $vinculo->documento = $execucao->documento;
                $vinculo->user_id = $vigilancia->user_id;
                $vinculo->primeira_deteccao_em ??= now();
                $vinculo->ultima_deteccao_em = now();
                // Nome, inclusive PJ, jamais confirma. Consulta DOCPARTE prova o vínculo ao CNJ;
                // a posição exige documento integral publicado na parte ou conferência humana.
                if (! $nominal && ! isset($vinculo->evidencias['conferencia_humana'])) {
                    $vinculo->identidade = 'confirmada';
                } else {
                    $vinculo->identidade ??= 'pendente';
                }
                $papel = $this->papelComDocumento($registro, $execucao->documento);
                $evidencia['papel_documental'] = $papel;
                if ($papel !== null) {
                    $vinculo->papel = $papel;
                }
                $vinculo->evidencias = array_replace((array) $vinculo->evidencias, [$acervo.':'.$vigilancia->grau => $evidencia]);
                $vinculo->save();

                $descoberta = VigilanciaDescoberta::firstOrCreate([
                    'execucao_id' => $execucao->id, 'processo_documento_id' => $vinculo->id, 'acervo' => $acervo,
                ], [
                    'grau' => $vigilancia->grau, 'linha_de_base' => $baseline,
                    'evento' => $this->evento($registro, $vigente, $acervo, $baseline),
                    'evidencia' => $evidencia, 'detectada_em' => now(),
                ]);
                if ($nominal && $descoberta->wasRecentlyCreated
                    && config('monitoramento_processos.vigilancia_parte.tjsp.conferir_nominais', false)) {
                    $teto = max(0, min(3, (int) config('monitoramento_processos.vigilancia_parte.tjsp.max_conferencias', 3)));
                    $agendadas = VigilanciaDescoberta::where('execucao_id', $execucao->id)
                        ->whereJsonContains('evidencia->conferencia_fila', true)->count();
                    if ($agendadas < $teto) {
                        $evidencia['conferencia_fila'] = true;
                        $descoberta->update(['evidencia' => $evidencia]);
                        \App\Jobs\ConferirDocumentoTjspJob::dispatch($vinculo->id, $execucao->id)->afterCommit();
                    }
                }

                return ['processos' => $r['processos'], 'novos' => $r['novos'],
                    'alertas' => $this->alertar($vigente, $descoberta, $vinculo, $processo)];
            });
            foreach ($resultado as $chave => $valor) {
                $resultado[$chave] += $r[$chave];
            }
        }

        return $resultado;
    }

    public function ativa(?VigilanciaParte $v): bool
    {
        return $v !== null && $v->tribunal === '8.26' && $v->status === VigilanciaParte::STATUS_ATIVA
            && in_array($v->pausada_motivo, [null, 'cobertura'], true)
            && ($v->inclusa_plano || $v->cobrado_ate?->isFuture());
    }

    public function papelComDocumento(array $registro, string $documento): ?string
    {
        foreach ((array) ($registro['partes_documentos'] ?? []) as $parte) {
            $publicado = (string) ($parte['documento'] ?? $parte['documento_mascarado'] ?? '');
            if (! preg_match('/[*xX]/', $publicado) && Documento::normalizar($publicado) === $documento) {
                return mb_strtolower(trim((string) ($parte['polo'] ?? ''))) ?: null;
            }
        }

        return null;
    }

    private function evento(array $registro, VigilanciaParte $v, string $acervo, bool $baseline): string
    {
        if ($baseline) {
            return 'linha_de_base';
        }
        if (! empty($registro['migrado_para']) || ! empty($registro['migracao'])) {
            return 'migracao';
        }
        if ($v->grau === 2 || in_array($acervo, ['cposg', 'cposgcr'], true)) {
            return 'recurso';
        }
        $data = \App\Support\DataBr::parse($registro['distribuicao'] ?? null);
        if ($data === null) {
            return 'data_desconhecida';
        }
        $inicio = $v->inicio_vigilancia_em ?? $v->created_at;
        if (preg_match('#^\d{2}/\d{2}/\d{4}#', (string) ($registro['distribuicao'] ?? ''))) {
            $data = $data->shiftTimezone('America/Sao_Paulo');
        }
        // Dia sem horário não prova posterioridade dentro do mesmo dia.
        $comHorario = preg_match('/\d{1,2}:\d{2}/', (string) ($registro['distribuicao'] ?? '')) === 1;
        $posterior = $comHorario ? $data->gt($inicio) : $data->toDateString() > $inicio->copy()->timezone('America/Sao_Paulo')->toDateString();

        return $posterior ? 'distribuicao_posterior' : 'historico_descoberto';
    }

    private function alertar(VigilanciaParte $v, VigilanciaDescoberta $d, ProcessoDocumento $vinculo, Processo $p): int
    {
        if ($d->alertada_em || $d->linha_de_base || $vinculo->identidade !== 'confirmada'
            || ! in_array($d->evento, ['distribuicao_posterior', 'recurso', 'migracao'], true)) {
            return 0;
        }
        // Não reavisar o mesmo evento/vínculo em outro ciclo ou pelo outro acervo.
        $jaAvisado = VigilanciaDescoberta::where('processo_documento_id', $vinculo->id)
            ->where('evento', $d->evento)->whereNotNull('alertada_em')
            ->whereHas('execucao', fn ($q) => $q->where('vigilancia_id', $v->id))->exists();
        if ($jaAvisado) {
            return 0;
        }
        // O vínculo é compartilhado entre graus, mas o polo pertence à prova desta descoberta.
        // Papel observado no recurso ou em outro ciclo não prova réu na ação original.
        $contra = $d->grau === 1 && in_array($d->evidencia['papel_documental'] ?? null,
            ['réu', 'reu', 'requerido', 'requerida', 'executado', 'executada', 'passivo'], true);
        $tipo = match ($d->evento) {
            'recurso' => 'Recurso envolvendo',
            'migracao' => 'Migração de processo envolvendo',
            default => $contra ? 'Distribuição nova contra' : 'Distribuição nova envolvendo',
        };
        $evidencia = $d->evidencia;
        $evidencia['alerta_planejado'] = [
            'user_id' => $v->user_id, 'participante_id' => $v->participante_id,
            'cliente_id' => $v->cliente_id, 'titulo' => $tipo.' '.$v->nomeDaParte(),
        ];
        $d->evidencia = $evidencia;
        $d->save();
        if (! config('monitoramento_processos.vigilancia_parte.tjsp.enviar_alertas', false)) {
            return 0;
        }
        $vigente = $v->fresh();
        if (! $this->ativa($vigente) || $vigente->documento() !== $vinculo->documento) {
            return 0;
        }
        $this->alertas->registrarAlertaMonitoramento([
            'user_id' => $v->user_id, 'tipo' => 'processo_novo_contra_parte', 'severidade' => 'alta',
            'titulo' => $evidencia['alerta_planejado']['titulo'],
            'descricao' => $p->numero_formatado.' - '.($p->classe ?: 'classe não informada')
                .'. Descoberta no acervo '.$d->acervo.', '.$d->grau.'º grau. '
                .($contra ? 'Documento e polo passivo comprovados.' : 'Vínculo documental comprovado; não afirma posição na ação original.'),
            'participante_id' => $v->participante_id, 'cliente_id' => $v->cliente_id, 'processo_id' => $p->id,
            'dedup_extra' => 'tjsp:'.$v->id.':'.$vinculo->id.':'.$d->evento,
            'detalhes_extra' => ['execucao_id' => $d->execucao_id, 'descoberta_id' => $d->id, 'evento' => $d->evento],
        ]);
        $d->update(['alertada_em' => now()]);

        return 1;
    }

    /** Conferência por documento publicada na ficha; não promove prefixo, nome ou polo sozinho. */
    public function conferirFicha(ProcessoDocumento $vinculo, VigilanciaExecucao $execucao, array $registro): void
    {
        DB::transaction(function () use ($vinculo, $execucao, $registro) {
            // A ficha pode chegar depois da decisão humana: não confiar no model carregado antes
            // da rede. A mesma trava usada na decisão serializa confirmação e gravação da prova.
            $vinculo = ProcessoDocumento::whereKey($vinculo->id)->lockForUpdate()->firstOrFail();
            $v = VigilanciaParte::find($execucao->vigilancia_id);
            if (! $this->ativa($v) || $v->user_id !== $vinculo->user_id || $v->documento() !== $vinculo->documento
                || $execucao->documento !== $vinculo->documento || $execucao->user_id !== $v->user_id
                || $execucao->iniciada_em->lt($v->inicio_vigilancia_em ?? $v->created_at)) {
                return;
            }
            $p = Processo::comArquivados()->where('user_id', $v->user_id)->find($vinculo->processo_id);
            if (! $p || (isset($registro['grau']) && (int) $registro['grau'] !== (int) $v->grau)) {
                return;
            }
            if (isset($registro['processo']) && Processo::normalizarNumero($registro['processo']) !== $p->numero_cnj) {
                return;
            }
            $confirmada = false;
            foreach ((array) ($registro['partes_documentos'] ?? []) as $parte) {
                $doc = (string) ($parte['documento'] ?? $parte['documento_mascarado'] ?? '');
                if (! preg_match('/[*xX]/', $doc) && Documento::normalizar($doc) === $vinculo->documento) {
                    $confirmada = true;
                }
            }
            $evidencias = (array) $vinculo->evidencias;
            $evidencias['conferencia_ficha'] = [
                'execucao_id' => $execucao->id, 'grau' => $v->grau, 'conferida_em' => now()->toIso8601String(),
                'identidade_integral' => $confirmada, 'sha256_registro' => hash('sha256', json_encode($registro, JSON_THROW_ON_ERROR)),
                'papel_documental' => $confirmada ? $this->papelComDocumento($registro, $vinculo->documento) : null,
            ];
            if ($confirmada && ! isset($vinculo->evidencias['conferencia_humana'])) {
                $vinculo->identidade = 'confirmada';
                $vinculo->papel = $this->papelComDocumento($registro, $vinculo->documento);
            }
            $vinculo->evidencias = $evidencias;
            $vinculo->save();
            foreach (VigilanciaDescoberta::where('execucao_id', $execucao->id)->where('processo_documento_id', $vinculo->id)
                ->where('grau', $v->grau)->get() as $d) {
                $prova = $d->evidencia;
                $prova['papel_documental'] = $confirmada ? $this->papelComDocumento($registro, $vinculo->documento) : null;
                $prova['conferencia_ficha'] = $evidencias['conferencia_ficha'];
                $d->update(['evidencia' => $prova]);
                $this->alertar($v, $d, $vinculo, $p);
            }
        });
    }

    public function conferirHumana(ProcessoDocumento $vinculo, Processo $processo, bool $confirmar, int $ator): void
    {
        if ($vinculo->processo_id !== $processo->id || $vinculo->user_id !== $processo->user_id) {
            throw new \InvalidArgumentException('Vínculo não pertence ao processo/conta.');
        }
        DB::transaction(function () use ($vinculo, $processo, $confirmar, $ator) {
            $vinculo = ProcessoDocumento::whereKey($vinculo->id)->lockForUpdate()->firstOrFail();
            $evidencia = (array) $vinculo->evidencias;
            $evidencia['conferencia_humana'] = ['usuario_id' => $ator, 'decidido_em' => now()->toIso8601String(), 'confirmada' => $confirmar];
            $vinculo->update(['identidade' => $confirmar ? 'confirmada' : 'descartada', 'evidencias' => $evidencia]);
            if (! $confirmar) {
                return;
            }
            foreach (VigilanciaDescoberta::where('processo_documento_id', $vinculo->id)->get() as $d) {
                $v = VigilanciaParte::find($d->execucao->vigilancia_id);
                if ($this->ativa($v) && $v->documento() === $vinculo->documento
                    && $v->grau === $d->grau && ! $d->execucao->iniciada_em->lt($v->inicio_vigilancia_em ?? $v->created_at)) {
                    $this->alertar($v, $d, $vinculo, $processo);
                }
            }
        });
    }
}
