<?php

namespace App\Services\Monitoramento;

use App\Models\ConsultaLote;
use App\Models\Processo;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\RedeOficialPresenter;

/** Leitura do lote persistido: nenhuma chamada à origem e nenhuma inferência por posição. */
class ResultadoBuscaProcessos
{
    public function snapshot(ConsultaLote $lote): array
    {
        $rede = app(RedeOficialPresenter::class)->snapshot($lote);
        $rows = $lote->resultados()->get();
        $fontes = [];
        $numeros = [];
        $vinculoExato = $rows->isNotEmpty();

        foreach ((array) $lote->fontes_selecionadas as $chave) {
            $registrada = collect($rede['alvos'])->flatMap(fn ($a) => $a['fontes'])->firstWhere('chave', $chave);
            $real = $registrada['executada'] ?? $chave;
            $atributos = app(FonteRegistry::class)->get($real)?->fornece() ?? [$real];
            $blocos = $rows->flatMap(fn ($r) => array_values(array_intersect_key($r->resultado_dados ?? [], array_flip($atributos))))->filter(fn ($bloco) => is_array($bloco));
            $estado = $registrada['estado'] ?? 'espera';
            $qtd = null;
            $idsFonte = [];
            $relacao = false;
            $truncada = false;
            foreach ($blocos as $bloco) {
                if (! array_key_exists('registros', $bloco) || ! is_array($bloco['registros'])) {
                    continue;
                }
                $relacao = true;
                foreach ($bloco['registros'] as $registro) {
                    // Somente a identidade do registro, nunca apensos/processo principal.
                    $registro = (array) $registro;
                    foreach (array_intersect_key($registro, array_flip(['processo', 'numero_processo', 'numero_cnj', 'numero', 'descricao'])) as $valor) {
                        if (is_string($valor) && preg_match('/^(?:\d{20}|\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4})$/D', trim($valor))) {
                            $idsFonte[] = Processo::normalizarNumero(trim($valor));
                        }
                    }
                }
                $truncada = $truncada || (int) ($bloco['total_registros'] ?? 0) > count($bloco['registros']);
            }
            $idsFonte = array_values(array_unique($idsFonte));
            if ($relacao) {
                $qtd = count($idsFonte);
                if ($truncada || ($qtd === 0 && $blocos->contains(fn ($b) => (int) ($b['total_registros'] ?? 0) > 0 || ! empty($b['registros'])))) {
                    $qtd = null;
                }
            }
            $sucesso = $estado === 'recebida' && ($registrada['desfecho'] ?? '') === 'sucesso';
            $parcial = $blocos->contains(fn ($b) => ! empty($b['tem_mais_paginas']) || ! empty($b['relacao_incompleta']));
            $indisponivel = $blocos->contains(fn ($b) => in_array(strtoupper((string) ($b['status_consulta'] ?? '')), ['INDISPONIVEL', 'NAO_CONSULTADA', 'AUTORIZACAO_PENDENTE'], true));
            $falhou = $rows->contains(fn ($r) => isset($r->resultado_dados['_fontes_erro'][$real])
                || in_array($r->resultado_dados['_fontes_meta'][$real]['status'] ?? '', ['fatal', 'retry', 'erro_participante'], true));
            $status = match (true) {
                $estado === 'processando' => 'consultando',
                $sucesso && $parcial => 'parcial',
                $sucesso && $qtd === 0 => 'vazio',
                $sucesso => 'concluida',
                $indisponivel || $estado === 'nao_aplicada' => 'indisponivel',
                $falhou || (in_array($estado, ['falha', 'recebida'], true) && $blocos->isNotEmpty()) => 'erro',
                in_array($estado, ['aguardando_retorno', 'em_emissao'], true) => 'aguardando',
                in_array($rede['status'], ['pendente', 'processando'], true) => 'aguardando',
                default => 'sem_atualizacao',
            };
            // Sem relação completa persistida, conservar a janela histórica com ressalva.
            if ($sucesso && (! $relacao || $truncada || $qtd === null)) {
                $vinculoExato = false;
            }
            $numeros = array_merge($numeros, $idsFonte);
            $fontes[] = [
                'chave' => $chave,
                'nome' => $registrada['nome'] ?? \App\Support\NomeFonte::de($chave),
                'curto' => \App\Support\Consultas\MetadadosFonte::sigla($chave),
                'estado' => $status,
                'rotulo' => match ($status) {
                    'consultando' => 'Consultando', 'concluida' => 'Resposta recebida',
                    'vazio' => 'Nenhum processo', 'parcial' => 'Resposta parcial',
                    'erro' => 'Falha na consulta', 'indisponivel' => 'Indisponível',
                    'sem_atualizacao' => 'Sem atualização', default => 'Aguardando',
                },
                'quantidade' => $qtd,
            ];
        }

        return ['fontes' => $fontes, 'numeros' => array_values(array_unique($numeros)), 'vinculo_exato' => $vinculoExato];
    }
}
