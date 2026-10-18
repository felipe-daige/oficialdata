<?php

namespace App\Services\Consultas\Esaj;

use App\Services\Consultas\Providers\EsajProvider;
use App\Support\Documento;

/**
 * Duas passagens da relação pública, com orçamento por chamada e checkpoint após cada página.
 * Não contrata vigilância, não abre fichas e não prova identidade/polo dos números encontrados.
 * Contrato e limites: docs/provedores/tjsp/README.md.
 */
class EnumerarRelacaoTjsp
{
    public function __construct(private EsajProvider $provider) {}

    /**
     * O chamador guarda o checkpoint em armazenamento durável sob trava da execução. O retorno
     * `concluida` significa somente que a relação publicada permaneceu igual nas duas leituras.
     * `cobertura_integral` permanece falso: teto não observado não significa ausência de teto.
     */
    public function executar(string $documento, string $acervo, int $orcamento, array $estado = [], ?callable $checkpoint = null, ?int $foro = null): array
    {
        $documento = Documento::normalizar($documento);
        if (! Documento::valido($documento) || ! in_array($acervo, ['cpopg', 'cposg', 'cposgcr'], true)
            || $orcamento < 1 || $orcamento > 10
            || ($foro !== null && ($acervo !== 'cpopg' || $foro !== 506))) {
            throw new \InvalidArgumentException('Informe documento válido, acervo TJSP e orçamento entre 1 e 10 páginas.');
        }

        // Mantém checkpoints anteriores sem filtro; uma partição tem identidade própria.
        $alvo = hash('sha256', $documento.'|'.$acervo.($foro === null ? '' : '|foro='.$foro));
        if ($estado === []) {
            $estado = [
                'versao' => 1, 'alvo' => $alvo, 'acervo' => $acervo, 'passagem' => 1, 'pagina' => 1,
                'status' => 'pendente', 'cobertura_integral' => false, 'chamadas' => 0,
                'leituras' => [1 => ['paginas' => [], 'registros' => []], 2 => ['paginas' => [], 'registros' => []]],
                'problemas' => [],
            ];
            if ($foro !== null) {
                $estado['foro'] = $foro;
                $estado['alcance'] = 'particao_por_foro';
                $estado['ressalva'] = 'Somente o foro selecionado; demais foros e eproc não conferidos.';
            }
        } elseif (($estado['versao'] ?? null) !== 1 || ($estado['alvo'] ?? null) !== $alvo) {
            throw new \InvalidArgumentException('Checkpoint pertence a outro alvo, acervo ou versão.');
        }

        if (in_array($estado['status'], ['concluida', 'parcial'], true)) {
            return $estado;
        }

        $slug = 'esaj/tjsp/'.($acervo === 'cpopg' ? 'primeiro-grau' : 'segundo-grau');
        for ($chamada = 0; $chamada < $orcamento; $chamada++) {
            $pagina = $estado['pagina'];
            $passagem = $estado['passagem'];
            $params = [
                'documento' => $documento, 'acervo' => $acervo, 'pagina' => $pagina,
                'somente_relacao' => true, 'sem_custo' => true,
            ];
            if ($foro !== null) {
                $params['foro_relacao'] = $foro;
            }
            $resposta = $this->provider->consultar($slug, $params);
            $estado['chamadas']++;
            $dados = $resposta->raw['data'][0] ?? [];
            $estado['ultima_tentativa_em'] = now()->toIso8601String();
            $estado['ultimo_desfecho'] = $resposta->status;
            $valida = in_array($resposta->status, ['sucesso', 'nao_encontrado'], true)
                && ! ($dados['documento_nao_indexado'] ?? false);
            if (! $valida) {
                $estado['status'] = 'indisponivel';
                $estado['motivo'] = ($dados['documento_nao_indexado'] ?? false)
                    ? 'documento_nao_indexado' : ($resposta->mensagem ?? $resposta->status);
                if ($checkpoint !== null) {
                    $checkpoint($estado, $resposta);
                }

                return $estado;
            }

            unset($estado['motivo']);
            $estado['status'] = 'pendente';
            $leitura = &$estado['leituras'][$passagem];
            $itens = $dados['processos'] ?? [];
            $estado['desfecho'] = $itens === [] ? 'negativo_valido' : 'positivo';
            $total = (int) ($dados['total_encontrado'] ?? count($itens));
            $paginas = max(1, (int) ($dados['paginas'] ?? ceil($total / 25)));
            $alemDoFim = isset($leitura['total_paginas']) && $pagina > $leitura['total_paginas'];
            if (! $alemDoFim && isset($dados['pagina_publicada']) && (int) $dados['pagina_publicada'] !== $pagina) {
                $estado['problemas'][] = 'pagina_publicada_diferente_da_solicitada';
                $estado['status'] = 'parcial';
                if ($checkpoint !== null) {
                    $checkpoint($estado, $resposta);
                }

                return $estado;
            }

            if ($alemDoFim) {
                if ($itens !== []) {
                    $chavesFim = array_map(fn (array $item) => preg_replace('/\D/', '', (string) ($item['processo'] ?? '')).'|'.($item['codigo'] ?? '').'|'.($item['foro'] ?? ''), $itens);
                    $hashFim = hash('sha256', json_encode($chavesFim, JSON_THROW_ON_ERROR));
                    // Medido em 17/10 no Colégio/USP: pedir 5 de uma relação de 4 páginas
                    // publica de novo a página 4, exatamente igual. Isso é clamp explícito,
                    // não continuação nem duplicação interna da relação.
                    $clamp = (int) ($dados['pagina_publicada'] ?? 0) === $leitura['total_paginas']
                        && $hashFim === ($leitura['paginas'][$leitura['total_paginas']] ?? null)
                        && $total === $leitura['total'] && $paginas === $leitura['total_paginas'];
                    if ($clamp) {
                        $estado['fim_publicado'] = 'repete_ultima_pagina';
                    } else {
                        $estado['problemas'][] = 'pagina_alem_do_fim_nao_vazia';
                    }
                }
                $this->fecharPassagem($estado);
            } else {
                if (isset($leitura['total']) && ($leitura['total'] !== $total || $leitura['total_paginas'] !== $paginas)) {
                    $estado['problemas'][] = 'total_mudou_durante_passagem';
                }
                $leitura['total'] ??= $total;
                $leitura['total_paginas'] ??= $paginas;
                $chaves = [];
                foreach ($itens as $item) {
                    $numero = preg_replace('/\D/', '', (string) ($item['processo'] ?? ''));
                    if (strlen($numero) !== 20) {
                        $estado['problemas'][] = 'numero_invalido_na_relacao';

                        continue;
                    }
                    $chave = $numero.'|'.($item['codigo'] ?? '').'|'.($item['foro'] ?? '');
                    if (isset($leitura['registros'][$chave])) {
                        $estado['problemas'][] = 'registro_repetido_entre_paginas';
                    }
                    $chaves[] = $chave;
                    $leitura['registros'][$chave] = $numero;
                }
                $assinatura = hash('sha256', json_encode($chaves, JSON_THROW_ON_ERROR));
                if ($chaves !== [] && in_array($assinatura, $leitura['paginas'], true)) {
                    $estado['problemas'][] = 'pagina_repetida';
                    $estado['status'] = 'parcial';
                }
                $leitura['paginas'][$pagina] = $assinatura;
                // O teto de cpopg já está documentado; nenhum teto é herdado pelos outros acervos.
                if ($acervo === 'cpopg' && $total >= 1000) {
                    $estado['problemas'][] = 'teto1000_origem';
                }
                $estado['pagina']++;
            }

            $estado['problemas'] = array_values(array_unique($estado['problemas']));
            if ($checkpoint !== null) {
                $checkpoint($estado, $resposta);
            }
            unset($leitura);
            if (in_array($estado['status'], ['concluida', 'parcial'], true)) {
                break;
            }
        }

        return $estado;
    }

    private function fecharPassagem(array &$estado): void
    {
        $atual = $estado['leituras'][$estado['passagem']];
        if (count($atual['registros']) !== $atual['total']) {
            $estado['problemas'][] = 'contagem_diverge_do_total';
        }
        if ($estado['passagem'] === 1) {
            $estado['passagem'] = 2;
            $estado['pagina'] = 1;

            return;
        }

        $primeira = $estado['leituras'][1];
        if ($primeira['total'] !== $atual['total'] || $primeira['paginas'] !== $atual['paginas']) {
            $estado['problemas'][] = 'relacao_instavel_entre_passagens';
        }
        $estado['numeros'] = array_values(array_unique(array_merge(
            array_values($primeira['registros']), array_values($atual['registros']),
        )));
        sort($estado['numeros']);
        $estado['status'] = $estado['problemas'] === [] ? 'concluida' : 'parcial';
        $estado['relacao_conferida_em'] = now()->toIso8601String();
        $estado['teto'] = $estado['acervo'] === 'cpopg' ? 1000 : null;
        $estado['limite_observado'] = in_array('teto1000_origem', $estado['problemas'], true)
            ? 'atingido' : 'nao_observado_nesta_medicao';
    }
}
