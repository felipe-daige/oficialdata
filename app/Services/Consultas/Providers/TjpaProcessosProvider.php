<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;

/**
 * Consulta processual pública do TJPA (Consulta Unificada de Processos), pela SPA
 * `consulta-processual-unificada-prd.tjpa.jus.br` e a API `consilium-rest` por trás. Medido em
 * 15/11/2026 (docs/provedores/tjpa/processos.md). NÃO é HTTP puro: três camadas (F5 TSPD/Shape +
 * reCAPTCHA v2 invisível + header `Token` TOTP) exigem um navegador REAL, então o fluxo mora no nó
 * `rpa-tjpa` (`src/tjpa/processos.js`); aqui só se mapeia o payload bruto que o nó traz.
 *
 * - Custo de origem R$ 0: o deep-link para `#/consulta/resultado` pula o reCAPTCHA (que só trava a
 *   UI inicial) e o JS da página gera o `Token` sozinho. O custo é só de passagem (Chrome + proxy).
 * - O F5 Shape clampa o IP: ~1/3 dos IPs residenciais passam no 1º hit. O nó faz retry de IP até um
 *   200 limpo; esgotado, devolve `TJPA_F5_RECUSOU` → aqui vira `retry`, nunca "nada consta".
 * - Uma busca por IP: por CPF/CNPJ trazemos só a 1ª página (10) e DECLARAMOS o total; relação
 *   parcial não é ausência. Por número é uma chamada só (`processobycnj`), com a ficha e as partes
 *   (inclusive advogados).
 * - A origem não imprime o CPF/CNPJ das partes, mas é ELA que filtra por ele: identidade confirmada
 *   pelo próprio filtro, como no Projudi da Bahia e de Roraima.
 */
class TjpaProcessosProvider implements ConsultaProvider
{
    public function __construct(private RpaClient $rpa) {}

    public function nome(): string
    {
        return 'tjpa_processos';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        if ($slug !== 'tjpa-processos/primeiro-grau' || ! config('consultas.providers.tjpa_processos.habilitado')) {
            return $this->resposta('fatal', 'Consulta processual do TJPA desabilitada ou slug não homologado.');
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?? '';
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));

        if ($numero !== '' && (strlen($numero) !== 20 || substr($numero, 13, 3) !== '814')) {
            return $this->resposta('fatal', 'A consulta processual do TJPA é pelo número CNJ de um processo do TJPA (8.14).');
        }
        if ($numero === '' && ! preg_match('/^\d{11}(?:\d{3})?$/', $documento)) {
            return $this->resposta('fatal', 'Informe o número CNJ do processo ou o CPF/CNPJ da parte.');
        }

        $r = $this->rpa->tjpaProcessosConsultar($numero, $documento);
        $estado = (string) ($r['estado'] ?? 'FALHA');

        if ($estado !== 'SUCESSO') {
            // Nó não alcançado, F5 recusou todo IP, ou timeout: indisponível, sem cobrar e sem negar.
            return $this->resposta('retry', 'A consulta processual pública do TJPA não respondeu nesta passagem. Tente novamente.');
        }

        $bruto = (array) ($r['bruto'] ?? []);
        $tentativas = (int) ($r['tentativas'] ?? 1);

        return $numero !== ''
            ? $this->porNumero($bruto, $tentativas)
            : $this->porDocumento($bruto, $tentativas);
    }

    /** @param array<string, mixed> $bruto */
    private function porNumero(array $bruto, int $tentativas): RespostaProvider
    {
        $itens = (array) ($bruto['listaProcessos'] ?? []);
        if ($itens === []) {
            return $this->resposta('nao_encontrado', 'Processo não localizado na consulta pública do TJPA.', $this->raw([], 0, false, $tentativas), true);
        }
        $processos = array_values(array_map([$this, 'daLinha'], $itens));

        return $this->resposta('sucesso', null, $this->raw($processos, count($processos), false, $tentativas), true);
    }

    /** @param array<string, mixed> $bruto */
    private function porDocumento(array $bruto, int $tentativas): RespostaProvider
    {
        $total = (int) ($bruto['qtdRegistrosTotal'] ?? 0);
        $linhas = [];
        foreach ((array) ($bruto['listaResultado'] ?? []) as $grupo) {
            foreach ((array) ($grupo['listaProcessos'] ?? []) as $proc) {
                $linhas[] = $this->daLinha((array) $proc);
            }
        }

        // Dedupe por número; o mesmo processo pode repetir entre grupos.
        $porNumero = [];
        foreach ($linhas as $l) {
            $porNumero[$l['processo']] ??= $l;
        }
        $processos = array_values($porNumero);

        if ($processos === [] && $total === 0) {
            return $this->resposta('nao_encontrado', 'Nenhum processo público no TJPA para o documento informado.', $this->raw([], 0, false, $tentativas), true);
        }

        // Uma busca por IP: só a 1ª página sai; o resto fica DECLARADO pelo total da origem.
        $parcial = $total > count($processos);

        return $this->resposta('sucesso', null, $this->raw($processos, $total, $parcial, $tentativas), true);
    }

    /**
     * Linha de processo a partir de um item de `listaProcessos` (lista ou ficha têm o mesmo molde).
     *
     * @param  array<string, mixed>  $p
     * @return array<string, mixed>
     */
    private function daLinha(array $p): array
    {
        $ms = is_numeric($p['dataDistribuicao'] ?? null) ? (int) $p['dataDistribuicao'] : null;
        $semCodigo = fn (?string $v) => $v === null ? null
            : (preg_replace('/^\s*\d+\s*-\s*/', '', trim($v)) ?: null);
        $naoInformado = fn (?string $v) => ($v === null || preg_match('/^n[aã]o\s+informad/iu', trim($v))) ? null : $v;

        $partes = $this->agruparPartes((array) ($p['partes'] ?? []));

        // 🔴 Os nomes das chaves são os que o card lê (`EsajProcessosFonteBase::linha()`): `foro`
        // (não "comarca"), `valor_acao` (não "valor_causa"), `juiz` (não "magistrado"), e as partes
        // por `partes_rotulos` + uma chave por rótulo. Fora desse contrato o campo some na tela.
        return array_filter(array_merge([
            'processo' => (string) ($p['numeroFormatado'] ?? $p['numero'] ?? ''),
            'classe' => $semCodigo($naoInformado($p['classe'] ?? null)),
            'assunto' => $semCodigo($naoInformado($p['assunto'] ?? null)),
            'foro' => $naoInformado($p['comarca'] ?? null),
            'vara' => $naoInformado($p['vara'] ?? null),
            'situacao' => $naoInformado($p['situacao'] ?? null),
            'juiz' => $naoInformado($p['magistrado'] ?? null),
            'valor_acao' => $naoInformado($p['valorCausaFormatado'] ?? null),
            'distribuicao' => $ms === null ? null
                : (new \DateTimeImmutable('@'.intdiv($ms, 1000)))->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('d/m/Y'),
            'partes_rotulos' => $partes['rotulos'] ?: null,
            'advogados' => $partes['advogados'] ?: null,
            'grau' => stripos((string) ($p['instancia'] ?? ''), 'segundo') !== false ? 2 : 1,
            'sistema_origem' => 'TJPA',
            'identidade_confirmada' => true,
        ], $partes['polos']), fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /**
     * Agrupa as partes pelo RÓTULO da origem (`Promovente`, `Reclamado`, …) — é o que o e-SAJ faz e
     * o que `partesDaLinha()` espera via `partes_rotulos`. Advogados saem à parte. Na LISTA o `polo`
     * vem `\0` e só o `tipo` textual é confiável; na FICHA o `polo` é A/P e serve de reserva do rótulo.
     *
     * @param  list<array<string, mixed>>  $partes
     * @return array{rotulos: list<string>, polos: array<string, string>, advogados: list<string>}
     */
    private function agruparPartes(array $partes): array
    {
        $polos = [];
        $advogados = [];
        foreach ($partes as $parte) {
            $nome = trim((string) ($parte['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }
            $tipo = trim((string) ($parte['tipo'] ?? ''));
            if (preg_match('/ADVOGAD|PROCURADOR|DEFENSOR/i', $tipo)) {
                $advogados[] = $nome;

                continue;
            }
            $rotulo = $this->rotuloParte($tipo, (string) ($parte['polo'] ?? ''));
            $polos[$rotulo][] = $nome;
        }

        $linhas = [];
        foreach ($polos as $rotulo => $nomes) {
            $linhas[$rotulo] = implode(', ', array_values(array_unique($nomes)));
        }

        return [
            'rotulos' => array_keys($linhas),
            'polos' => $linhas,
            'advogados' => array_values(array_unique($advogados)),
        ];
    }

    /** Rótulo da parte: o tipo da origem em Caixa de Título; sem tipo, cai no polo A/P. */
    private function rotuloParte(string $tipo, string $polo): string
    {
        if ($tipo !== '' && ! preg_match('/^n[aã]o\s+informad/iu', $tipo)) {
            return mb_convert_case(mb_strtolower($tipo), MB_CASE_TITLE, 'UTF-8');
        }

        return $polo === 'A' ? 'Polo ativo' : ($polo === 'P' ? 'Polo passivo' : 'Parte');
    }

    /**
     * @param  list<array<string, mixed>>  $processos
     * @return array<string, mixed>
     */
    private function raw(array $processos, int $totalOrigem, bool $parcial, int $tentativas): array
    {
        return ['data' => [[
            'processos' => $processos,
            // `total_encontrado` é o que a ORIGEM declara (vira `total_registros` no card), não o
            // que coube na página — a base conta assim de propósito (acervo de 198 com 10 na tela).
            'total_encontrado' => $totalOrigem,
            'mostrados' => count($processos),
            'relacao_truncada' => $parcial,
            'tentativas_ip' => $tentativas,
        ]]];
    }

    /** @param array<string, mixed> $raw */
    private function resposta(string $status, ?string $mensagem, array $raw = ['data' => [[]]], bool $origemRespondeu = false): RespostaProvider
    {
        $http = match ($status) {
            'sucesso', 'nao_encontrado' => 200,
            'retry' => 503,
            default => 422,
        };

        return new RespostaProvider(
            status: $status,
            httpCode: $http,
            raw: $raw,
            mensagem: $mensagem,
            billable: false,
            price: 0.0,
            origemRespondeu: $origemRespondeu ?: in_array($status, ['sucesso', 'nao_encontrado'], true),
        );
    }
}
