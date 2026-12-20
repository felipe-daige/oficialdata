<?php

namespace App\Services\Djen;

use App\Support\Oab;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SplTempFileObject;

/** Relação de atuação por OAB. Contrato em docs/provedores/tjba/sistemas.md. */
class TjbaMilitanciaCarteira
{
    private const POR_PAGINA = 1000;

    private const POR_BLOCO = 500;

    private const TIMEOUT = 45;

    private const TTL = 4 * 3600;

    private const CAMPOS = ['situacaoProcesso', 'dtArquivamento', 'dtHabInicio', 'dtHabFinal', 'dtMovInicio', 'dtMovFinal'];

    /**
     * Sem chave, mantém a leitura síncrona da CLI. A carteira fornece uma chave privada por
     * execução e um prazo absoluto em segundos. Só expõe blocos após validar a relação inteira.
     */
    public function consultar(string $inscricao, string $inicio, string $fim, ?callable $progresso = null, ?string $chave = null, ?float $prazo = null): array
    {
        $oab = $this->validar($inscricao, $inicio, $fim);
        $prefixo = $chave === null ? null : $this->prefixo($chave);
        $alvo = [$oab->paraDjen(), $inicio, $fim];
        $estado = $prefixo === null ? null : $this->ler($prefixo);
        $estado ??= ['alvo' => $alvo, 'paginas' => null, 'total' => null, 'linhas' => 0, 'vistas' => [], 'nomes' => []];
        if ($estado['alvo'] !== $alvo) {
            throw new RuntimeException('A inscrição ou o período da coleta de Militância mudou.');
        }
        if (isset($estado['resumo'])) {
            return $estado['resumo'];
        }

        if ($prefixo !== null && ! isset($estado['janela_pje'])) {
            $ate = CarbonImmutable::createFromFormat('!d/m/Y', $fim);
            $estado['janela_pje'] = [$ate->subYearNoOverflow()->toDateString(), $ate->toDateString()];
            $estado['nomes_recentes'] = [];
        }
        $processos = [];
        for ($pagina = count($estado['vistas']); $estado['paginas'] === null || $pagina < $estado['paginas']; $pagina++) {
            if ($prefixo !== null && $prazo !== null && microtime(true) + self::TIMEOUT >= $prazo) {
                return $this->pendente($estado);
            }

            $itens = $this->pagina($oab, $inicio, $fim, $pagina, $estado);
            $pequena = $estado['paginas'] <= 1 && count($itens) <= self::POR_BLOCO;
            if ($prefixo === null || $pequena) {
                $this->juntar($processos, $itens);
            } else {
                // Se o worker cair entre as duas gravações, só a última página será refeita.
                $this->guardar($prefixo.':pagina:'.$pagina, $itens);
                $this->guardar($prefixo, $estado);
            }

            if ($progresso !== null) {
                $progresso(['pagina' => $pagina, 'paginas' => $estado['paginas'], 'linhas' => $estado['linhas'],
                    'total_linhas' => $estado['total'], 'processos_unicos' => $prefixo === null || $pequena ? count($processos) : null]);
            }
            unset($itens);
        }

        if ($estado['linhas'] !== $estado['total']) {
            throw new RuntimeException('A relação coletada não corresponde ao total.');
        }

        arsort($estado['nomes']);
        $resumo = ['oab' => $oab->numero, 'uf' => $oab->uf, 'nome' => (string) array_key_first($estado['nomes']),
            'inicio' => $inicio, 'fim' => $fim, 'total_linhas' => $estado['total'], 'paginas' => $estado['paginas'], 'relacao_integral' => true];
        if ($prefixo !== null) {
            // O nome dominante do histórico pode não ser o usado nas habilitações recentes.
            // A carteira envia uma grafia integral da própria OAB. A CLI mantém o nome histórico.
            arsort($estado['nomes_recentes']);
            $resumo['nome_pje'] = array_key_first($estado['nomes_recentes']) ?? $resumo['nome'];
        }
        if ($prefixo === null || $estado['total'] === 0 || $processos !== []) {
            return $resumo + ['total_processos' => count($processos), 'processos' => $this->lista($processos)];
        }

        // A última página pode ter chegado perto do prazo. Retomar sem consultar a origem de novo.
        $blocos = $this->consolidar($prefixo, $estado, $prazo);
        if ($blocos === null) {
            return $this->pendente($estado);
        }
        $resumo += $blocos + ['paginas_lidas' => $estado['paginas']];
        $this->guardar($prefixo, ['alvo' => $alvo, 'resumo' => $resumo]);
        $this->removerPaginas($prefixo, $estado['paginas']);

        return $resumo;
    }

    /** @return list<array{processo: string, atuacoes: list<array>}> */
    public function lerBloco(string $geracao, int $bloco): array
    {
        $prefixo = $this->prefixo($geracao);
        $estado = $this->ler($prefixo);
        if ($bloco < 0 || $bloco >= ($estado['resumo']['blocos'] ?? 0)) {
            throw new \UnexpectedValueException('Bloco indisponível ou coleta de Militância incompleta.');
        }

        return $this->ler($prefixo.':bloco:'.$bloco)
            ?? throw new \UnexpectedValueException('O bloco de Militância expirou antes da importação.');
    }

    public function limpar(string $geracao): void
    {
        $prefixo = $this->prefixo($geracao);
        $estado = $this->ler($prefixo);
        Cache::forget($prefixo);
        $this->removerPaginas($prefixo, count($estado['vistas'] ?? []));
        for ($i = 0; $i < ($estado['resumo']['blocos'] ?? 0); $i++) {
            Cache::forget($prefixo.':bloco:'.$i);
        }
    }

    private function validar(string $inscricao, string $inicio, string $fim): Oab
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

        return $oab;
    }

    private function pagina(Oab $oab, string $inicio, string $fim, int $pagina, array &$estado): array
    {
        $r = Http::acceptJson()->timeout(self::TIMEOUT)->get('https://certidaomilitancia-api.tjba.jus.br/api/certidao-militancia/consulta', [
            'pagina' => $pagina, 'tamanho' => self::POR_PAGINA, 'numOAB' => $oab->numero,
            'ufOAB' => $oab->uf, 'dataInicial' => $inicio, 'dataFinal' => $fim,
        ]);
        $d = $r->json();
        if (! $r->successful() || ! is_array($d) || ($d['paginaAtual'] ?? null) !== $pagina
            || ! is_int($d['totalItens'] ?? null) || ! is_int($d['totalPaginas'] ?? null)
            || ! is_array($d['itens'] ?? null) || ! array_is_list($d['itens'])) {
            throw new RuntimeException('A Militância TJBA não confirmou a página.');
        }
        if ($estado['total'] !== null && ($estado['total'] !== $d['totalItens'] || $estado['paginas'] !== $d['totalPaginas'])) {
            throw new \UnexpectedValueException('A contagem mudou durante a consulta.');
        }
        $total = $estado['total'] = $d['totalItens'];
        $paginas = $estado['paginas'] = $d['totalPaginas'];
        if ($total < 0 || $paginas < 0 || $paginas > 1000
            || ($total === 0 ? $paginas > 1 : $paginas !== (int) ceil($total / self::POR_PAGINA))) {
            throw new RuntimeException('A paginação não corresponde ao total.');
        }
        $esperados = min(self::POR_PAGINA, max(0, $total - $pagina * self::POR_PAGINA));
        if (count($d['itens']) !== $esperados) {
            throw new RuntimeException('A página contém uma relação incompleta.');
        }
        $hash = hash('sha256', json_encode($d['itens'], JSON_THROW_ON_ERROR));
        if (isset($estado['vistas'][$hash])) {
            throw new RuntimeException('A origem repetiu a página.');
        }
        $itens = [];
        foreach ($d['itens'] as $item) {
            $identificador = $item['numProcesso'] ?? '';
            if (! is_string($identificador) || ! preg_match('/^(\d{13}805\d{4})(R[1-3])?$/D', $identificador, $identidade)
                || ! is_scalar($item['numOAB'] ?? null) || ltrim((string) $item['numOAB'], '0') !== $oab->numero
                || ($item['ufOAB'] ?? null) !== $oab->uf) {
                throw new RuntimeException('A origem não confirmou a OAB e o processo TJBA.');
            }
            if (is_string($item['nome'] ?? null) && ($nome = trim($item['nome'])) !== '') {
                $estado['nomes'][$nome] = ($estado['nomes'][$nome] ?? 0) + 1;
                if (isset($estado['janela_pje']) && $this->habilitacaoNaJanela($item['dtHabInicio'] ?? null, $estado['janela_pje'])
                    && preg_match('/^\S+\s+\S+/u', $nome)) {
                    $estado['nomes_recentes'][$nome] = ($estado['nomes_recentes'][$nome] ?? 0) + 1;
                }
            }
            // Ordem estável para que repetições com chaves JSON em outra ordem sejam idênticas.
            $atuacao = [];
            foreach (self::CAMPOS as $campo) {
                if (array_key_exists($campo, $item)) {
                    $atuacao[$campo] = $item[$campo];
                }
            }
            $atuacao['identificador_origem'] = $identificador;
            $itens[$identidade[1]][] = $atuacao;
        }
        $estado['vistas'][$hash] = true;
        $estado['linhas'] += count($d['itens']);

        return $itens;
    }

    private function habilitacaoNaJanela(mixed $valor, array $janela): bool
    {
        if (! is_string($valor) || ! preg_match('~^(\d\d)/(\d\d)/(\d{4})$~D', $valor, $m)
            || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return false;
        }
        $data = $m[3].'-'.$m[2].'-'.$m[1];

        return $data >= $janela[0] && $data <= $janela[1];
    }

    private function pendente(array $estado): array
    {
        return ['relacao_integral' => false, 'paginas' => (int) $estado['paginas'], 'paginas_lidas' => count($estado['vistas']),
            'inicio' => $estado['alvo'][1], 'fim' => $estado['alvo'][2], 'nome' => '', 'blocos' => 0];
    }

    /**
     * O mesmo CNJ pode aparecer em páginas distantes, inclusive como recurso R1, R2 ou R3. Distribui
     * cada página pelo CNJ base e reúne um grupo por vez. Os fluxos temporários são privados,
     * cifrados e descartados no fim da tentativa. As páginas no cache sobrevivem à interrupção.
     */
    private function consolidar(string $prefixo, array $estado, ?float $prazo): ?array
    {
        $quantidade = (int) ceil($estado['total'] / 4000);
        $grupos = [];
        for ($i = 0; $i < $estado['paginas']; $i++) {
            if ($prazo !== null && microtime(true) >= $prazo) {
                return null;
            }
            $pagina = $this->ler($prefixo.':pagina:'.$i)
                ?? throw new \UnexpectedValueException('Página da Militância expirou antes da validação.');
            $partes = [];
            foreach ($pagina as $cnj => $atuacoes) {
                $partes[crc32($cnj) % $quantidade][$cnj] = $atuacoes;
            }
            foreach ($partes as $indice => $parte) {
                $arquivo = $grupos[$indice] ??= new SplTempFileObject(65536);
                $linha = $this->cifrar($parte)."\n";
                if ($arquivo->fwrite($linha) !== strlen($linha)) {
                    throw new RuntimeException('Falha ao agrupar a Militância.');
                }
            }
        }

        $bloco = [];
        $blocos = $total = 0;
        foreach ($grupos as $arquivo) {
            if ($prazo !== null && microtime(true) >= $prazo) {
                return null;
            }
            $processos = [];
            $arquivo->rewind();
            while (! $arquivo->eof()) {
                $linha = trim($arquivo->fgets());
                if ($linha !== '') {
                    $this->juntar($processos, $this->decifrar($linha));
                }
            }
            foreach ($processos as $cnj => $atuacoes) {
                $bloco[] = ['processo' => $cnj, 'atuacoes' => array_values($atuacoes)];
                $total++;
                if (count($bloco) === self::POR_BLOCO) {
                    $this->guardar($prefixo.':bloco:'.$blocos++, $bloco);
                    $bloco = [];
                }
            }
        }
        if ($bloco !== []) {
            $this->guardar($prefixo.':bloco:'.$blocos++, $bloco);
        }

        return ['blocos' => $blocos, 'total_processos' => $total];
    }

    private function juntar(array &$processos, array $itens): void
    {
        foreach ($itens as $cnj => $atuacoes) {
            foreach ($atuacoes as $atuacao) {
                $processos[$cnj][hash('sha256', json_encode($atuacao, JSON_THROW_ON_ERROR))] = $atuacao;
            }
        }
    }

    private function lista(array $processos): array
    {
        $lista = [];
        foreach ($processos as $cnj => $atuacoes) {
            $lista[] = ['processo' => $cnj, 'atuacoes' => array_values($atuacoes)];
        }

        return $lista;
    }

    private function prefixo(string $geracao): string
    {
        if (trim($geracao) === '') {
            throw new RuntimeException('Geração da coleta de Militância ausente.');
        }

        return 'oab:tjba:militancia:'.hash('sha256', $geracao);
    }

    private function guardar(string $chave, array $dados): void
    {
        if (! Cache::put($chave, $this->cifrar($dados), self::TTL)) {
            throw new RuntimeException('Não foi possível guardar a coleta de Militância.');
        }
    }

    private function ler(string $chave): ?array
    {
        $valor = Cache::get($chave);

        return $valor === null ? null : $this->decifrar($valor);
    }

    private function cifrar(array $dados): string
    {
        return Crypt::encryptString(gzencode(json_encode($dados, JSON_THROW_ON_ERROR), 1));
    }

    private function decifrar(string $valor): array
    {
        return json_decode(gzdecode(Crypt::decryptString($valor)), true, 512, JSON_THROW_ON_ERROR);
    }

    private function removerPaginas(string $prefixo, int $paginas): void
    {
        for ($i = 0; $i < $paginas; $i++) {
            Cache::forget($prefixo.':pagina:'.$i);
        }
    }
}
