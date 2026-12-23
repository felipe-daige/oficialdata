<?php

namespace App\Services\Monitoramento\Estudio;

use App\Support\Documento;

/** Cada parte pode agrupar vários processos. Nomes coincidentes não comprovam identidade. */
class QuadroEstudio
{
    public function __construct(private CarteiraEstudio $carteira) {}

    private function titulo(array $c): string
    {
        if ($c['shortType']) {
            return $c['shortType'];
        }
        if ($c['type'] !== 'Classe não informada') {
            return $c['type'];
        }

        return $c['court'] !== 'Tribunal não informado' ? 'Processo do '.$c['court'] : 'Processo sem partes informadas';
    }

    public function pagina(int $conta, array $f): array
    {
        $seletor = $f['seletor'] ?? false;
        $somenteLista = $f['lista'] ?? false;
        $termo = CarteiraEstudio::normalizar($f['q'] ?? '');
        $atual = $f['centro'] ?? null;
        $alvo = isset($f['processo']) ? (int) $f['processo'] : null;
        $indice = $this->carteira->comPartes($conta)
            ->select(['id', 'cliente_id', 'participante_id', 'numero_cnj', 'numero_formatado', 'tribunal', 'grau', 'classe',
                'assunto', 'foro', 'vara', 'polos', 'monitorado', 'monitoramento_pausado_motivo']);
        if ($alvo && $atual === null) {
            $atual = $this->carteira->identificar((clone $indice)->findOrFail($alvo))['hub'];
        }

        // A composição dos polos é a mesma da carteira. O índice mantém somente
        // IDs e rótulos. Atos, pastas e origens são lidos para os cartões da página.
        $grupos = [];
        $processos = $indice
            ->orderByDesc('ultima_vez_visto_em')->orderByDesc('processos.id')->lazy(250);
        foreach ($processos as $p) {
            $c = $this->carteira->identificar($p);
            $atual ??= $c['hub'];
            $doc = ($p->participante ?? $p->cliente)?->documento;
            $tipo = match (true) {
                ! $doc, CarteiraEstudio::normalizar($c['client']) !== CarteiraEstudio::normalizar($c['hub']) => null,
                Documento::ehCpf($doc) => 'PF',
                Documento::ehCnpj($doc) => 'PJ',
                default => null,
            };
            $nomes = array_unique([$c['hub'], ...$c['parties']['ativo'], ...$c['parties']['passivo']]);
            $porAtributos = $termo !== '' && $this->corresponde($c, $termo, $somenteLista ? $nomes : []);
            foreach ($nomes as $nome) {
                if ((! $seletor || $somenteLista) && $atual !== $nome) {
                    continue;
                }
                $semNome = $nome === $c['cnj'];
                // O cadastro identifica apenas o cliente vinculado. Uma divergência entre
                // homônimos em qualquer página mantém o grupo sem identificação.
                $tipoDoGrupo = $nome === $c['hub'] && ! $semNome ? $tipo : null;
                $grupos[$nome] ??= [
                    'name' => $nome, 'label' => $semNome ? $this->titulo($c) : $nome, 'unnamed' => $semNome,
                    'first' => ['id' => $p->id, 'cnj' => $c['cnj'], 'court' => $c['court']],
                    'courts' => [], 'count' => 0, 'ids' => [], 'personType' => $tipoDoGrupo,
                    'match' => $termo === '' || str_contains(CarteiraEstudio::normalizar($nome), $termo),
                ];
                if ($grupos[$nome]['personType'] !== $tipoDoGrupo) {
                    $grupos[$nome]['personType'] = null;
                }
                $grupos[$nome]['count']++;
                $grupos[$nome]['courts'][$c['court']] = true;
                if ($porAtributos || $grupos[$nome]['match']) {
                    $grupos[$nome]['ids'][] = $p->id;
                }
            }
        }

        $grupos = array_filter($grupos, static fn ($g) => ! empty($g['ids']));
        if ($seletor) {
            uasort($grupos, static fn ($a, $b) => ($b['name'] === $atual) <=> ($a['name'] === $atual)
                ?: $a['unnamed'] <=> $b['unnamed'] ?: $b['count'] <=> $a['count']
                ?: strcmp(CarteiraEstudio::normalizar($a['label']), CarteiraEstudio::normalizar($b['label'])));
        }
        $totalGrupos = count($grupos);
        $paginaGrupos = $f['grupos'] ?? 1;
        $faixa = array_slice($grupos, ($paginaGrupos - 1) * 30, 30, true);
        $selecao = $f['grupo'] ?? array_key_first($faixa);
        $grupo = $grupos[$selecao] ?? null;
        $ids = $grupo['ids'] ?? [];
        $tamanho = $seletor ? 30 : 6;
        $pagina = $f['pagina'] ?? 1;
        if ($alvo && ! $seletor) {
            $posicao = array_search($alvo, $ids, true);
            abort_if($posicao === false, 404);
            $pagina = intdiv($posicao, $tamanho) + 1;
        }
        $lista = array_slice($ids, ($pagina - 1) * $tamanho, $tamanho);
        $dados = $this->carteira->pagina($conta, $lista);
        $rotulos = collect($faixa)->map(function ($g) {
            unset($g['ids'], $g['match']);
            $g['courts'] = array_keys($g['courts']);

            return $g;
        })->values();

        return [
            'groups' => $rotulos, 'groupTotal' => $totalGrupos, 'groupPages' => max(1, (int) ceil($totalGrupos / 30)),
            'hub' => $grupo['name'] ?? null, 'label' => $grupo['label'] ?? null, 'count' => $grupo['count'] ?? 0,
            'total' => count($ids), 'pages' => max(1, (int) ceil(count($ids) / $tamanho)), 'page' => $pagina,
            'courtLogos' => $dados['courtLogos'] + $this->carteira->logos($rotulos->pluck('first.court')),
        ] + $dados;
    }

    private function corresponde(array $c, string $termo, array $partes): bool
    {
        foreach ([$c['cnj'], $c['court'], $c['type'], $c['unit'], $c['subject'], $c['shortType'], $c['shortUnit'], ...$partes] as $campo) {
            if ($campo && str_contains(CarteiraEstudio::normalizar($campo), $termo)) {
                return true;
            }
        }

        return false;
    }
}
