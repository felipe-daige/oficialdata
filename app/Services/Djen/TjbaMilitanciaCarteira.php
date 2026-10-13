<?php

namespace App\Services\Djen;

use App\Support\Oab;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Relação de atuação por OAB; contrato: docs/provedores/tjba/sistemas.md. */
class TjbaMilitanciaCarteira
{
    public function consultar(string $inscricao, string $inicio, string $fim, ?callable $progresso = null): array
    {
        $oab = Oab::de($inscricao);
        if ($oab === null) {
            throw new RuntimeException('Informe OAB numérica com UF.');
        }
        $datas = [];
        foreach ([$inicio, $fim] as $valor) {
            $data = \DateTimeImmutable::createFromFormat('!d/m/Y', $valor);
            if (! $data || $data->format('d/m/Y') !== $valor) {
                throw new RuntimeException('Informe datas válidas em dd/mm/aaaa.');
            }
            $datas[] = $data;
        }
        if ($datas[0] > $datas[1]) {
            throw new RuntimeException('Data inicial deve anteceder a final.');
        }
        $total = null;
        $paginas = null;
        $linhas = 0;
        $processos = [];
        $hashesPaginas = [];
        $nomes = [];
        for ($pagina = 0; $paginas === null || $pagina < $paginas; $pagina++) {
            $r = Http::acceptJson()->timeout(45)->get('https://certidaomilitancia-api.tjba.jus.br/api/certidao-militancia/consulta', [
                'pagina' => $pagina, 'tamanho' => 1000, 'numOAB' => $oab->numero,
                'ufOAB' => $oab->uf, 'dataInicial' => $inicio, 'dataFinal' => $fim,
            ]);
            $d = $r->json();
            if (! $r->successful() || ! is_array($d) || ($d['paginaAtual'] ?? null) !== $pagina
                || ! is_int($d['totalItens'] ?? null) || ! is_int($d['totalPaginas'] ?? null)
                || ! is_array($d['itens'] ?? null)) {
                throw new RuntimeException('A Militância TJBA não confirmou a página.');
            }
            if ($total !== null && ($total !== $d['totalItens'] || $paginas !== $d['totalPaginas'])) {
                throw new RuntimeException('A contagem mudou durante a consulta.');
            }
            $total = $d['totalItens'];
            $paginas = $d['totalPaginas'];
            if ($total < 0 || $paginas < 0 || $paginas > 1000
                || ($total > 0 && $paginas !== (int) ceil($total / 1000))) {
                throw new RuntimeException('A paginação não corresponde ao total.');
            }
            $esperados = min(1000, max(0, $total - $pagina * 1000));
            if (count($d['itens']) !== $esperados) {
                throw new RuntimeException('A página contém uma relação incompleta.');
            }
            $hash = hash('sha256', json_encode($d['itens'], JSON_THROW_ON_ERROR));
            if ($d['itens'] !== [] && isset($hashesPaginas[$hash])) {
                throw new RuntimeException('A origem repetiu a página.');
            }
            $hashesPaginas[$hash] = true;
            foreach ($d['itens'] as $item) {
                $identificador = $item['numProcesso'] ?? '';
                if (! is_string($identificador) || ! preg_match('/^(\d{13}805\d{4})(R1)?$/', $identificador, $identidade)
                    || ltrim((string) ($item['numOAB'] ?? ''), '0') !== $oab->numero
                    || ($item['ufOAB'] ?? null) !== $oab->uf) {
                    throw new RuntimeException('A origem não confirmou a OAB e o processo TJBA.');
                }
                $numero = $identidade[1];
                if (is_string($item['nome'] ?? null) && trim($item['nome']) !== '') {
                    $nomes[trim($item['nome'])] = ($nomes[trim($item['nome'])] ?? 0) + 1;
                }
                $processos[$numero]['processo'] = $numero;
                $atuacao = array_intersect_key($item, array_flip([
                    'situacaoProcesso', 'dtArquivamento', 'dtHabInicio', 'dtHabFinal', 'dtMovInicio', 'dtMovFinal',
                ]));
                $atuacao['identificador_origem'] = $identificador;
                $processos[$numero]['atuacoes'][hash('sha256', json_encode($atuacao, JSON_THROW_ON_ERROR))] = $atuacao;
            }
            $linhas += count($d['itens']);
            if ($progresso !== null) {
                $progresso(['pagina' => $pagina, 'paginas' => $paginas, 'linhas' => $linhas,
                    'total_linhas' => $total, 'processos_unicos' => count($processos)]);
            }
        }
        if ($linhas !== $total) {
            throw new RuntimeException('A relação coletada não corresponde ao total.');
        }
        foreach ($processos as &$processo) {
            $processo['atuacoes'] = array_values($processo['atuacoes']);
        }
        unset($processo);

        arsort($nomes);

        // Nome do advogado como a origem grafa — é a chave que o PJe público aceita no lugar da OAB.
        return ['oab' => $oab->numero, 'uf' => $oab->uf, 'nome' => (string) array_key_first($nomes), 'inicio' => $inicio, 'fim' => $fim,
            'total_linhas' => $linhas, 'total_processos' => count($processos), 'paginas' => $paginas,
            'processos' => array_values($processos), 'relacao_integral' => true];
    }
}
