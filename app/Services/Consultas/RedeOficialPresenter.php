<?php

namespace App\Services\Consultas;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Support\Documento;
use App\Support\Estudio\FamiliaEstudio;
use App\Support\NomeFonte;
use App\Support\SiglaFonte;

/** Snapshot somente de leitura. A execução registrada pelo job vence o catálogo. */
class RedeOficialPresenter
{
    public function snapshot(ConsultaLote $lote): array
    {
        $grupo = $lote->resultado_resumo['cnd_multiuf']['grupo'] ?? null;
        if (! $grupo) {
            return $this->snapshotDoLote($lote);
        }
        $lotes = ConsultaLote::where('user_id', $lote->user_id)
            ->where('resultado_resumo->cnd_multiuf->grupo', $grupo)->orderBy('id')->get();
        $rede = $this->snapshotDoLote($lote);
        $alvos = [];
        $snapshots = [];
        foreach ($lotes as $relacionado) {
            $snapshot = $this->snapshotDoLote($relacionado);
            $snapshots[] = $snapshot;
            $uf = $relacionado->resultado_resumo['cnd_multiuf']['uf'];
            foreach ($snapshot['alvos'] as $alvo) {
                $identidade = $alvo['documento'] ?: $alvo['id'];
                // Id pela identidade: a UF que ainda não começou não troca o alvo selecionado na tela.
                $alvos[$identidade] ??= array_replace($alvo, ['id' => 'alvo:'.$identidade, 'fontes' => []]);
                foreach ($alvo['fontes'] as $fonte) {
                    $fonte['resultado_id'] = $alvo['resultado_id'];
                    $fonte['resposta_url'] = route('app.consulta.lote.status', $relacionado->id)
                        .'?'.http_build_query(['resposta_id' => $alvo['resultado_id'], 'fonte' => $fonte['chave']]);
                    if (in_array($fonte['chave'], ['cnd_estadual', 'cnd_estadual_direta_mg'], true) && $uf !== 'outras') {
                        $fonte['chave'] .= ':'.$uf;
                        $fonte['nome'] = 'CND Estadual · '.$uf.' · '.\App\Support\Uf::nome($uf);
                        $fonte['marca'] = \App\Support\Consultas\MarcaCnd::para('cnd_estadual', ['uf' => $uf]);
                    }
                    if (! in_array($fonte['chave'], array_column($alvos[$identidade]['fontes'], 'chave'), true)) {
                        $alvos[$identidade]['fontes'][] = $fonte;
                    }
                }
            }
        }
        foreach ($alvos as &$alvo) {
            // Cada lote numera as próprias fontes a partir de 1; unida, a rede segue a ordem exibida.
            $numero = 0;
            foreach ($alvo['fontes'] as &$fonte) {
                $fonte['ordem'] = $fonte['estado'] === 'nao_aplicada' ? null : ++$numero;
            }
            unset($fonte);
        }
        unset($alvo);
        $pendente = collect($snapshots)->contains(fn ($s) => in_array($s['status'], ['pendente', 'processando'], true));
        $rede['status'] = $pendente ? 'processando' : (collect($snapshots)->contains(fn ($s) => in_array($s['status'], ['erro', 'timeout'], true)) ? 'erro' : 'finalizado');
        $rede['iniciado_em'] = collect($snapshots)->pluck('iniciado_em')->filter()->min();
        $rede['encerrado_em'] = $pendente ? null : collect($snapshots)->pluck('encerrado_em')->filter()->max();
        $rede['alvos'] = array_values($alvos);
        $rede['total_alvos'] = count($alvos);
        $rede['multiuf'] = true;

        return $rede;
    }

    /** Leitura individual também usada para autorizar a resposta do lote correspondente. */
    public function snapshotDoLote(ConsultaLote $lote): array
    {
        $aberto = in_array(ConsultaLote::normalizeStatus($lote->status), ['pendente', 'processando'], true);
        $inicio = $aberto ? $lote->updated_at : $lote->created_at;
        $alvos = [];
        $penduradas = \App\Models\ConsultaPendencia::where('user_id', $lote->user_id)
            ->where('referencia_id', $lote->id)->where('tipo', \App\Models\ConsultaPendencia::TIPO_CONSULTA_CNPJ)
            ->aguardando()->get();
        $rows = $lote->resultados()->with([
            'participante' => fn ($q) => $q->where('user_id', $lote->user_id),
            'cliente' => fn ($q) => $q->where('user_id', $lote->user_id),
        ])->orderBy('id')->get();
        foreach ($rows as $row) {
            $dados = $row->resultado_dados ?? [];
            $execucao = $dados['_rede_execucao'] ?? [];
            $atual = ($execucao['tab_id'] ?? null) === $lote->tab_id;
            if ($atual && ! empty($execucao['iniciado_em'])) {
                $inicio = \Carbon\Carbon::parse($execucao['iniciado_em']);
            }
            $contexto = $dados['_alvo_contexto'] ?? [];
            $documento = $row->alvo_documento ?: ($row->participante?->documento ?: ($row->cliente?->documento ?: ($contexto['documento'] ?? '')));
            $alvos[] = [
                'id' => 'resultado:'.$row->id,
                'resultado_id' => $row->id,
                'nome' => $row->participante?->razao_social ?: ($row->cliente?->razao_social ?: ($row->cliente?->nome ?: ($contexto['nome'] ?? 'Alvo da consulta'))),
                'documento' => Documento::formatar($documento),
                'fontes' => $this->fontes($lote, $row, $atual ? $execucao : [], $aberto, $penduradas),
            ];
        }
        // O pivot existe antes de o primeiro job criar a linha de resultado.
        foreach ($lote->participantes()->where('participantes.user_id', $lote->user_id)->get() as $p) {
            if ($rows->contains('participante_id', $p->id)) {
                continue;
            }
            $alvos[] = ['id' => 'participante:'.$p->id, 'resultado_id' => null, 'nome' => $p->razao_social ?: 'Alvo da consulta', 'documento' => Documento::formatar($p->documento), 'fontes' => $this->fontes($lote, null, [], $aberto, $penduradas)];
        }
        // Cliente não entra no pivot; o lote multi-UF guarda seus alvos ao nascer.
        foreach ($lote->resultado_resumo['cnd_multiuf']['alvos'] ?? [] as $chaveAlvo) {
            [$tipo, $id] = array_pad(explode(':', (string) $chaveAlvo, 2), 2, '');
            if ($tipo !== 'cliente' || ! ctype_digit($id) || $rows->contains('cliente_id', (int) $id)) {
                continue;
            }
            $c = \App\Models\Cliente::where('user_id', $lote->user_id)->find((int) $id);
            if ($c) {
                $alvos[] = ['id' => 'cliente:'.$c->id, 'resultado_id' => null, 'nome' => $c->razao_social ?: ($c->nome ?: 'Alvo da consulta'), 'documento' => Documento::formatar($c->documento), 'fontes' => $this->fontes($lote, null, [], $aberto, $penduradas)];
            }
        }

        return [
            'tab_id' => $lote->tab_id,
            'status' => ConsultaLote::normalizeStatus($lote->status),
            'iniciado_em' => $inicio?->toIso8601String(),
            'encerrado_em' => $aberto ? null : ($lote->processado_em ?? $lote->updated_at)?->toIso8601String(),
            'total_alvos' => $lote->total_participantes,
            'alvos' => $alvos,
        ];
    }

    private function fontes(ConsultaLote $lote, ?ConsultaResultado $row, array $execucao, bool $aberto, \Illuminate\Support\Collection $penduradas): array
    {
        $registry = app(FonteRegistry::class);
        $dados = $row?->resultado_dados ?? [];
        $catalogo = $execucao['fontes'] ?? [];
        $ordenadas = count($catalogo);
        if ($catalogo === []) {
            // Resolve o contrato salvo sem usar gates atuais nem chamar provedores.
            $atributos = $lote->fontes_selecionadas ?? $lote->plano?->consultas_incluidas ?? [];
            $porAtributo = [];
            foreach ($registry->todas() as $f) {
                foreach ($f->fornece() as $atributo) {
                    $porAtributo[$atributo] = $f;
                }
            }
            foreach ($atributos as $atributo) {
                if (! is_string($atributo)) {
                    continue;
                }
                $f = $registry->get($atributo) ?? $porAtributo[$atributo] ?? null;
                if ($f && $f->provider() !== 'derivado' && ! in_array($f->chave(), array_column($catalogo, 'chave'), true)) {
                    $catalogo[] = ['chave' => $f->chave(), 'nome' => NomeFonte::de($f->chave()), 'atributos' => $f->fornece()];
                }
            }
        }
        // Fontes recusadas/excluídas também devem aparecer; não ganharam posição de execução.
        foreach (array_unique(array_merge(array_keys($dados['_fontes_meta'] ?? []), array_keys($dados['_fontes_erro'] ?? []), array_keys($dados['_fontes_excluidas'] ?? []))) as $chave) {
            $vendida = array_search($chave, CaminhoDiretoResolver::CAMINHOS_DIRETOS, true);
            if (in_array($chave, array_column($catalogo, 'executada'), true) || in_array($chave, array_column($catalogo, 'chave'), true)) {
                continue;
            }
            if ($vendida !== false && in_array($vendida, array_column($catalogo, 'chave'), true)) {
                foreach ($catalogo as &$item) {
                    if ($item['chave'] === $vendida) {
                        $item['executada'] = $chave;
                        $item['atributos'] = $registry->get($chave)?->fornece() ?? [$chave];
                    }
                }
                unset($item);

                continue;
            }
            $catalogo[] = ['chave' => $chave, 'nome' => NomeFonte::de($chave), 'atributos' => $registry->get($chave)?->fornece() ?? [$chave]];
        }
        $out = [];
        foreach ($catalogo as $i => $fonte) {
            $chave = $fonte['chave'];
            $real = $fonte['executada'] ?? $chave;
            $meta = $dados['_fontes_meta'][$real] ?? $dados['_fontes_meta'][$chave] ?? null;
            $erros = $dados['_fontes_erro'][$real] ?? $dados['_fontes_erro'][$chave] ?? null;
            $atributos = $fonte['atributos'] ?? [$real];
            $blocos = array_intersect_key($dados, array_flip($atributos));
            $emEmissao = collect($blocos)->contains(fn ($b) => is_array($b) && ($b['status_consulta'] ?? '') === 'EM_EMISSAO');
            $semResposta = collect($blocos)->contains(fn ($b) => is_array($b) && in_array($b['status_consulta'] ?? $b['status'] ?? '', ['NAO_CONSULTADA', 'INDISPONIVEL', 'AUTORIZACAO_PENDENTE'], true));
            $recebida = ! $semResposta && ($meta ? (new \App\Services\Consultas\Dto\ResultadoFonte($real, $blocos, $meta['status'] ?? 'fatal'))->entregouResposta() : $blocos !== [] && ! $erros);
            $ativa = $aberto && in_array($chave, array_merge($execucao['ativas'] ?? [], [$execucao['ativa'] ?? '']), true) && (! $meta || ($meta['em'] ?? '') < ($execucao['ativa_em'] ?? ''));
            $retentar = $aberto && in_array($chave, $execucao['retentar'] ?? [], true);
            $excluida = isset($dados['_fontes_excluidas'][$chave]);
            $estado = match (true) {
                $ativa => 'processando',
                $excluida => 'nao_aplicada',
                ! $recebida && $row && $penduradas->contains(fn ($p) => in_array($p->fonte, [$chave, $real], true) && (($p->alvo_documento && $p->alvo_documento === $row->alvo_documento) || ($p->alvo_tipo === $row->alvo_tipo && (int) $p->alvo_id === (int) ($row->participante_id ?? $row->cliente_id)))) => 'aguardando_retorno',
                $emEmissao => 'em_emissao',
                $recebida => 'recebida',
                // A tentativa falhou, mas o job ainda vai repetir a fonte neste mesmo alvo.
                $retentar => 'espera',
                $meta !== null || $erros !== null || ! $aberto => 'falha',
                default => 'espera',
            };
            $indeterminado = ($meta['status'] ?? '') === 'indeterminado'
                || collect($blocos)->contains(fn ($b) => is_array($b) && strtoupper((string) ($b['status_consulta'] ?? $b['status'] ?? '')) === 'INDETERMINADO');
            $desfecho = match (true) {
                $estado === 'recebida' && ($meta['status'] ?? '') === 'erro_participante' => 'erro',
                $estado === 'recebida' && $indeterminado => 'indeterminado',
                $estado === 'recebida' => 'sucesso',
                $estado === 'falha' => 'erro',
                default => null,
            };
            // Veredito cru e o bloco do documento ARQUIVADO (a URL da origem expira), para quem lê
            // este retrato fora da tela do lote — o cartão da Clara (20/11/2026). Mesma ordem de
            // leitura do aviso de conclusão: `status`, depois `status_consulta`.
            [$veredito, $documento] = [null, null];
            foreach ($blocos as $atributo => $bloco) {
                if (! is_array($bloco)) {
                    continue;
                }
                $status = trim((string) ($bloco['status'] ?? '')) ?: trim((string) ($bloco['status_consulta'] ?? ''));
                $veredito ??= $status !== '' ? $status : null;
                if ($documento === null && trim((string) ($bloco['comprovante_arquivo'] ?? '')) !== '' && empty($bloco['comprovante_excluido_em'])) {
                    $documento = (string) $atributo;
                }
            }
            $out[] = [
                'chave' => $chave, 'executada' => $real, 'nome' => $fonte['nome'],
                'familia' => FamiliaEstudio::daFonte($chave),
                'veredito' => $veredito, 'documento' => $documento,
                'marca' => \App\Support\Consultas\MarcaCnd::para($real, $dados)
                    ?? app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->marcaOrgao($chave),
                'sigla' => SiglaFonte::de($chave, $fonte['nome']),
                // Só o plano registrado pelo executor define ordem, nunca o índice do catálogo.
                'ordem' => $i < $ordenadas ? $i + 1 : null,
                'estado' => $estado, 'desfecho' => $desfecho,
                'quantidade' => $estado === 'recebida' && $desfecho === 'sucesso'
                    ? $this->quantidade($chave, $blocos) : null,
                'label' => match ($estado) {
                    'processando' => in_array($chave, $execucao['ativas'] ?? [], true) ? 'Em consulta paralela' : 'Em consulta', 'recebida' => $desfecho === 'indeterminado' ? 'Resposta indeterminada' : ($desfecho === 'erro' ? 'Resposta com erro' : 'Resposta recebida'),
                    'aguardando_retorno' => 'Nova tentativa automática',
                    'em_emissao' => 'Aguardando emissão', 'falha' => 'Não concluída',
                    'nao_aplicada' => 'Não se aplica', default => $retentar ? 'Aguardando nova tentativa' : 'Aguardando execução',
                },
                'em' => $meta['em'] ?? null,
                'disponivel' => $blocos !== [],
                'aviso' => (string) config("consultas.fontes_lentas.{$real}", ''),
                'ressalva' => implode(' · ', \App\Support\RessalvaDeLeitura::de($chave)),
            ];
        }

        return $out;
    }

    /** Só os blocos já carregados. O número de fichas do lote não mede os achados. */
    private function quantidade(string $chave, array $blocos): ?int
    {
        $blocos = array_filter($blocos, 'is_array');
        if ($chave === 'investigativa_cpf' && isset($blocos[$chave])) {
            $total = 0;
            foreach (['enderecos', 'telefones', 'emails', 'parentes'] as $campo) {
                $lista = $blocos[$chave][$campo] ?? [];
                $total += is_array($lista) ? count($lista) : 0;
            }

            return $total;
        }

        $listados = $negativa = null;
        foreach ($blocos as $bloco) {
            foreach (['total_registros', 'total_processos', 'total_encontrado'] as $campo) {
                if (is_int($bloco[$campo] ?? null)) {
                    return $bloco[$campo];
                }
            }
            if (is_array($bloco['registros'] ?? null) && array_is_list($bloco['registros'])) {
                $listados ??= count($bloco['registros']);
            }
            if (($bloco['nada_consta'] ?? null) === true || ($bloco['status'] ?? null) === 'NAO_ENCONTRADO'
                || ($bloco['status_consulta'] ?? null) === 'NAO_ENCONTRADO') {
                $negativa = 0;
            }
        }

        return $listados ?? $negativa;
    }
}
