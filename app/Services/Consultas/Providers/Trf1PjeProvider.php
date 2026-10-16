<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PjeLegado\RichFacesPje;
use App\Support\Documento;
use App\Support\Egresso\Egresso;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Cookie\CookieJar;

/**
 * TRF1 pela consulta pública do PJe 1.x, 1º e 2º grau. hCaptcha presente e DESLIGADO
 * (`executarReCaptcha(){ if (false) {…} }`) — se religar, a busca falha em vez de afirmar vazio.
 *
 * A relação mostra no máximo 30 processos, os mais ANTIGOS, e não pagina; o filtro de data de
 * autuação funciona e o teto vale depois dele. A busca por CPF/CNPJ divide o período ao meio
 * enquanto a janela devolver o teto, mais recente primeiro, dentro de um orçamento de buscas e de
 * tempo: o que não coube vira período pendente, nunca ausência. Medido em 2026-10-16 (Energisa MT:
 * 321 processos em 33 buscas, 410 s, de madrugada). Contrato: docs/provedores/trf1/pje-consulta-publica.md.
 */
class Trf1PjeProvider implements ConsultaProvider
{
    public const TETO = 30;

    /** Ponto do `Egresso`: a chave da fonte. Sem declaração própria, sai direto. */
    private const PONTO = 'trf1_pje_processos';

    private const CNJ = '/\d{7}-\d{2}\.\d{4}\.4\.01\.\d{4}/';

    /** Frase da origem para busca aceita sem processo; qualquer OUTRA mensagem é falha. */
    private const SEM_RESULTADO = '/Sua pesquisa n[ãa]o encontrou nenhum processo dispon[íi]vel\.?/u';

    /** Coleções de partes da ficha → chave do polo no registro (rótulo do card). */
    private const POLOS = [
        'processoPartesPoloAtivoResumidoTableBinding' => 'ativo',
        'processoPartesPoloPassivoResumidoTableBinding' => 'passivo',
        'processoParteOutrosInteressadosResumidoTableBinding' => 'interessados',
    ];

    /** @var list<array<string, mixed>> */
    private array $evidencias = [];

    private int $buscas = 0;

    private float $inicio = 0;

    public function nome(): string
    {
        return 'trf1_pje';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->evidencias = [];
        $this->buscas = 0;
        $this->inicio = microtime(true);

        if ($slug !== 'trf1-pje/processos' || ! config('consultas.providers.trf1_pje.habilitado')) {
            return $this->resposta('fatal', 'Consulta PJe TRF1 desabilitada ou slug inválido.');
        }
        if (Egresso::para(self::PONTO)->recusa()) {
            return $this->resposta('retry', 'A saída de rede para o TRF1 está recusada pela operação.');
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?? '';
        if ($numero !== '') {
            return strlen($numero) === 20 && substr($numero, 13, 3) === '401'
                ? $this->porNumero($numero)
                : $this->resposta('fatal', 'Informe um número CNJ do TRF1.');
        }

        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));
        if (! preg_match('/^\d{11}(?:\d{3})?$/', $documento)) {
            return $this->resposta('fatal', 'Informe o número do processo ou o CPF/CNPJ da parte.');
        }
        $desde = (string) ($params['autuacao_desde'] ?? config('consultas.providers.trf1_pje.autuacao_inicial', '1960-01-01'));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            return $this->resposta('fatal', 'Data inicial de autuação inválida.');
        }

        return $this->porDocumento($documento, new \DateTimeImmutable($desde), (bool) ($params['somente_relacao'] ?? false));
    }

    /**
     * Um número, os dois graus: o recurso mantém o número, então no monitoramento a apelação mora no
     * 2º grau enquanto o 1º fica parado em "remetidos os autos" — ler só o grau em que o número
     * aparece primeiro perderia o andamento que importa (visto no TRT23 em 2026-10-16). Cada grau
     * achado vira uma instância com ficha; a persistência guarda uma linha por número e a de
     * movimentação mais recente vence. Originário do tribunal (`.0000`) começa pelo 2º grau.
     * "Não encontrado" só quando os dois graus responderam de verdade; grau que não responde depois
     * de outro ter achado o processo não derruba o que já veio.
     */
    private function porNumero(string $numero): RespostaProvider
    {
        $mascara = substr($numero, 0, 7).'-'.substr($numero, 7, 2).'.'.substr($numero, 9, 4).'.4.01.'.substr($numero, 16, 4);
        $achados = [];
        foreach (substr($numero, 16, 4) === '0000' ? [2, 1] : [1, 2] as $grau) {
            $r = $this->tentar(fn () => $this->buscar($grau, ['numero' => $mascara]));
            if ($r === null) {
                if ($achados === []) {
                    return $this->resposta('retry', 'O PJe do TRF1 não respondeu à pesquisa por número. Tente novamente.');
                }
                break;
            }
            if ($r['total'] === 0) {
                continue;
            }
            $processo = $r['lista'][0];
            if ($r['total'] !== 1 || preg_replace('/\D/', '', $processo['processo']) !== $numero) {
                return $this->resposta('retry', 'O PJe do TRF1 não confirmou o número consultado. Tente novamente.');
            }
            // A mesma ficha levou 9 s e 47 s em duas leituras seguidas (2026-10-16): três tentativas,
            // como na busca, antes de devolver o processo à fila.
            $ficha = $this->tentar(fn () => $this->comFicha($processo, $grau));
            if ($ficha === null) {
                return $this->resposta('retry', 'O PJe do TRF1 não abriu a ficha do processo. Tente novamente.');
            }
            $achados[] = $ficha;
        }

        return $achados === []
            ? $this->vazio('Processo não localizado no PJe do TRF1 (1º e 2º grau).')
            : $this->sucesso($this->ordenarInstancias($achados), [], 0);
    }

    private function porDocumento(string $documento, \DateTimeImmutable $desde, bool $somenteRelacao): RespostaProvider
    {
        $filtro = ['documento' => (string) Documento::formatar($documento)];
        $hoje = new \DateTimeImmutable(now('America/Sao_Paulo')->toDateString());
        $orcamento = max(2, (int) config('consultas.providers.trf1_pje.max_buscas', 40));
        $reserva = min($orcamento - 1, max(1, (int) config('consultas.providers.trf1_pje.buscas_reservadas_2g', 8)));
        $prazo = (int) config('consultas.providers.trf1_pje.tempo_max_s', 480);
        $pendentes = [];
        $respondidas = 0;

        [$primeiro, $usadas] = $this->particionar(1, $filtro, $desde, $hoje, $orcamento - $reserva,
            $prazo - (int) config('consultas.providers.trf1_pje.tempo_reservado_2g_s', 60), $pendentes, $respondidas);
        // O que o 1º grau não gastou passa ao 2º.
        [$segundo] = $this->particionar(2, $filtro, $desde, $hoje, $orcamento - $usadas, $prazo, $pendentes, $respondidas);

        $lista = array_merge($primeiro, $segundo);
        if ($respondidas === 0) {
            return $this->resposta('retry', 'O PJe do TRF1 não respondeu a nenhuma janela da pesquisa. Tente novamente.');
        }
        if ($lista === [] && $pendentes !== []) {
            // Pendente nunca é ausência: sem processo achado e com janela sem resposta, não há veredito.
            return $this->resposta('retry', 'O PJe do TRF1 não confirmou uma pesquisa completa. Tente novamente.');
        }
        if ($lista === []) {
            return $this->vazio('Nenhum processo consta no PJe do TRF1 (1º e 2º grau) para o documento consultado.');
        }

        $teto = $somenteRelacao ? 0 : max(0, (int) config('consultas.providers.trf1_pje.max_fichas', 0));
        $naoAbertas = 0;
        foreach ($lista as $i => $processo) {
            if ($i < $teto && ! $this->tempoEsgotado($prazo)) {
                try {
                    $lista[$i] = $this->comFicha($processo, $processo['grau']);

                    continue;
                } catch (\Throwable) {
                    // Ficha que falha deixa o item raso; a relação já é veredito.
                }
            }
            $naoAbertas++;
        }

        return $this->sucesso($this->ordenarInstancias($lista), self::juntarPendentes($pendentes), $naoAbertas);
    }

    /**
     * Divide [de, ate] ao meio enquanto a janela devolver o teto. Pilha: a metade recente sai antes,
     * então se o orçamento ou o tempo acabar fica pendente o acervo antigo. Dia único no teto e
     * janela que falha três vezes também ficam pendentes. Cada tentativa gasta uma busca.
     *
     * @param  array<string, string>  $filtro
     * @param  list<array{grau: int, de: string, ate: string}>  $pendentes
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    private function particionar(int $grau, array $filtro, \DateTimeImmutable $de, \DateTimeImmutable $ate,
        int $orcamento, int $prazo, array &$pendentes, int &$respondidas): array
    {
        $pilha = [[$de, $ate]];
        $achados = [];
        $usadas = 0;
        while ($pilha !== []) {
            [$a, $b] = array_pop($pilha);
            $r = null;
            for ($t = 1; $t <= 3 && $r === null && $usadas < $orcamento && ! $this->tempoEsgotado($prazo); $t++) {
                $usadas++;
                try {
                    $r = $this->buscar($grau, $filtro, $a, $b);
                } catch (\Throwable) {
                    if ($t < 3) {
                        usleep(1000 * $t * max(0, (int) config('consultas.providers.trf1_pje.pausa_retentativa_ms', 3000)));
                    }
                }
            }
            if ($r === null) {
                $pendentes[] = ['grau' => $grau, 'de' => $a->format('Y-m-d'), 'ate' => $b->format('Y-m-d')];

                continue;
            }
            $respondidas++;
            foreach ($r['lista'] as $p) {
                $achados[$p['processo']] = $p;
            }
            if ($r['total'] < self::TETO && ! $r['limitada']) {
                continue;
            }
            if ($a == $b) {
                $pendentes[] = ['grau' => $grau, 'de' => $a->format('Y-m-d'), 'ate' => $b->format('Y-m-d')];

                continue;
            }
            $meio = $a->modify('+'.intdiv((int) $a->diff($b)->days, 2).' days');
            $pilha[] = [$a, $meio];
            $pilha[] = [$meio->modify('+1 day'), $b];
        }

        return [array_values($achados), $usadas];
    }

    /**
     * Uma pesquisa = sessão nova de formulário. A origem devolve a MESMA tabela vazia com
     * "resultados encontrados" sem número quando o banco dela falha ("Falha na transação", medido
     * em 2026-10-16): zero só com a frase de vazio, e qualquer outra mensagem é falha.
     *
     * @param  array<string, string>  $filtro  `documento` (com máscara) ou `numero` (CNJ com máscara)
     * @return array{total: int, limitada: bool, lista: list<array<string, mixed>>}
     */
    private function buscar(int $grau, array $filtro, ?\DateTimeImmutable $de = null, ?\DateTimeImmutable $ate = null): array
    {
        $pje = $this->pje($grau);
        $f = $pje->formulario();
        if (! preg_match('/function executarReCaptcha\(\)\s*\{\s*if \(false\)/', $f['html'])) {
            throw new \RuntimeException('O PJe do TRF1 ligou o captcha da consulta pública.');
        }
        $campos = $f['campos'];
        $nomes = ['numero' => 'fPP:numProcesso-inputNumeroProcessoDecoration:numProcesso-inputNumeroProcesso',
            'documento' => 'fPP:dpDec:documentoParte'];
        foreach ($filtro as $chave => $valor) {
            $campos[$nomes[$chave]] = $valor;
        }
        foreach (['Inicio' => $de, 'Fim' => $ate] as $lado => $data) {
            if ($data !== null) {
                $campos["fPP:dataAutuacaoDecoration:dataAutuacao{$lado}InputDate"] = $data->format('d/m/Y');
                $campos["fPP:dataAutuacaoDecoration:dataAutuacao{$lado}InputCurrentDate"] = $data->format('m/Y');
            }
        }
        $campos += ['AJAXREQUEST' => '_viewRoot', 'AJAX:EVENTS_COUNT' => '1', $f['botao'] => $f['botao']];
        $this->buscas++;
        $html = $pje->request($f['acao'], $campos);
        if (str_contains($html, 'content="redirect"')) {
            throw new \RuntimeException('A origem encerrou a sessão da pesquisa.');
        }
        $x = RichFacesPje::dom($html);
        $mensagem = RichFacesPje::mensagens($x);
        if (trim((string) preg_replace(self::SEM_RESULTADO, '', $mensagem)) !== '') {
            // Nunca o texto: a mensagem de erro da origem carrega URL com `jsessionid`.
            throw new \RuntimeException('O PJe do TRF1 devolveu erro na pesquisa.');
        }
        if (! $x->query('//table[@id="fPP:processosTable"]')->item(0)) {
            throw new \RuntimeException('Tabela de processos ausente.');
        }
        $lista = $pje->relacao($x, self::CNJ, fn (DOMElement $row, DOMXPath $x) => $this->linha($row, $x, $grau));
        // Com os polos lidos, a chave `partes` (vazia, do núcleo) sai — senão o card a imprime.
        $lista = array_map(fn (array $p) => isset($p['partes_rotulos']) ? array_diff_key($p, ['partes' => true]) : $p, $lista);
        $total = RichFacesPje::totalDeclarado($x, $lista);
        if ($total > self::TETO || count($lista) !== $total) {
            throw new \RuntimeException('A relação do PJe do TRF1 não fecha com o total declarado.');
        }
        if ($total === 0 && ! preg_match(self::SEM_RESULTADO, $mensagem)) {
            throw new \RuntimeException('O PJe do TRF1 não confirmou a ausência de processos.');
        }

        return ['total' => $total, 'lista' => $lista,
            'limitada' => str_contains(RichFacesPje::texto($x->query('//body')->item(0)), 'somente os '.self::TETO.' primeiros')];
    }

    /**
     * O que a linha publica além do número: classe, assunto, partes ("AUTOR X RÉU", PF às vezes
     * abreviada) e a última movimentação com data. O número vem do `<b>`, nunca do texto corrido.
     *
     * @return array<string, mixed>
     */
    private function linha(DOMElement $row, DOMXPath $x, int $grau): array
    {
        $out = ['grau' => $grau, 'sistema_origem' => 'PJe', 'identidade_confirmada' => true, 'ultimo_evento_em' => ''];
        $celulas = $x->query('./td', $row);
        $processo = $celulas->item(1);
        if (! $processo instanceof DOMElement) {
            return $out;
        }
        $titulo = RichFacesPje::texto($x->query('.//b', $processo)->item(0));
        $texto = RichFacesPje::texto($processo);
        if ($titulo !== '' && str_contains($texto, $titulo)) {
            [$classe, $partes] = explode($titulo, $texto, 2);
            $out['classe'] = trim($classe);
            // Por polo, como a ficha ("ATIVO X PASSIVO" é o formato do PJe): a chave `partes` sairia
            // no card como "Partes: Partes: …" (visto na tela em 2026-10-16).
            $polos = preg_split('/\s+X\s+/u', trim($partes), 2);
            $out += count($polos) === 2 && $polos[0] !== '' && $polos[1] !== ''
                ? ['ativo' => $polos[0], 'passivo' => $polos[1], 'partes_rotulos' => ['ativo', 'passivo']]
                : ['envolvidos' => trim($partes), 'partes_rotulos' => ['envolvidos']];
        }
        if (preg_match(self::CNJ, $titulo, $n)) {
            $out['processo'] = $n[0];
        }
        if (preg_match('/\d{4}\.4\.01\.\d{4}\s*-\s*(.+)$/u', $titulo, $a)) {
            $out['assunto'] = trim($a[1]);
        }
        $movimento = RichFacesPje::texto($celulas->item(2));
        if (preg_match('/^(.*)\((\d{2})\/(\d{2})\/(\d{4})(?: (\d{2}:\d{2}:\d{2}))?\)\s*$/su', $movimento, $m)) {
            $hora = $m[5] ?? '';
            $out['ultimas_movimentacoes'] = [['data' => "{$m[2]}/{$m[3]}/{$m[4]}".($hora !== '' ? " {$hora}" : ''), 'movimento' => trim($m[1])]];
            $out['ultimo_evento_em'] = "{$m[4]}-{$m[3]}-{$m[2]} ".($hora !== '' ? $hora : '00:00:00');
        }

        return $out;
    }

    /**
     * Ficha pública da linha, numa sessão própria (a paginação RichFaces guarda estado). As partes
     * saem por polo; os "outros interessados" (MPF, fiscal da lei) quando a ficha os traz.
     *
     * @param  array<string, mixed>  $processo
     * @return array<string, mixed>
     */
    private function comFicha(array $processo, int $grau): array
    {
        $sufixos = array_keys(self::POLOS);
        $ficha = $this->pje($grau)->ficha($processo['url'], $processo['processo'], array_slice($sufixos, 0, 2), [$sufixos[2]]);
        $polos = [];
        foreach (self::POLOS as $sufixo => $rotulo) {
            if (($ficha['partes_colecoes'][$sufixo] ?? []) !== []) {
                $polos[$rotulo] = implode(', ', $ficha['partes_colecoes'][$sufixo]);
            }
        }
        unset($ficha['partes_colecoes'], $processo['partes']);

        return array_merge($processo, $ficha, $polos, ['partes_rotulos' => array_keys($polos)]);
    }

    /** @return array<string, mixed>|null */
    private function tentar(\Closure $busca): ?array
    {
        for ($t = 1; $t <= 3; $t++) {
            try {
                return $busca();
            } catch (\Throwable) {
                if ($t < 3) {
                    usleep(1000 * $t * max(0, (int) config('consultas.providers.trf1_pje.pausa_retentativa_ms', 3000)));
                }
            }
        }

        return null;
    }

    private function pje(int $grau): RichFacesPje
    {
        $base = rtrim((string) config('consultas.providers.trf1_pje.'.($grau === 1 ? 'url_primeiro_grau' : 'url_segundo_grau')), '/');
        $proxy = Egresso::para(self::PONTO)->url();

        // Só IPv4: pelo IPv6 a origem devolve a página "PJe indisponível" (2026-10-16).
        return new RichFacesPje($base, '/consultapublica', new CookieJar, "TRF1 — PJe {$grau}º grau",
            fn (array $e) => $this->evidencias[] = $e,
            ['force_ip_resolve' => 'v4'] + ($proxy === null ? [] : ['proxy' => $proxy]),
            ['User-Agent' => (string) config('consultas.providers.trf1_pje.user_agent'), 'Accept-Language' => 'pt-BR,pt;q=0.9'],
            (int) config('consultas.providers.trf1_pje.timeout', 90));
    }

    private function tempoEsgotado(int $prazo): bool
    {
        return microtime(true) - $this->inicio > $prazo;
    }

    /**
     * Mesmo número nos dois graus (o recurso mantém o número). A persistência grava UMA linha por
     * número e o último registro vence: dentro de cada número, a instância de movimentação mais
     * recente vai por último (mesma regra do TJMT).
     *
     * @param  list<array<string, mixed>>  $processos
     * @return list<array<string, mixed>>
     */
    private function ordenarInstancias(array $processos): array
    {
        $grupos = [];
        foreach ($processos as $i => $processo) {
            $grupos[(string) $processo['processo']][] = [$i, $processo];
        }
        $saida = [];
        foreach ($grupos as $grupo) {
            usort($grupo, fn (array $a, array $b) => [(string) ($a[1]['ultimo_evento_em'] ?? ''), $a[0]]
                <=> [(string) ($b[1]['ultimo_evento_em'] ?? ''), $b[0]]);
            foreach ($grupo as [, $processo]) {
                $saida[] = $processo;
            }
        }

        return $saida;
    }

    /**
     * Junta janelas pendentes contíguas do mesmo grau — o card diz "de X a Y", não 12 pedaços.
     *
     * @param  list<array{grau: int, de: string, ate: string}>  $pendentes
     * @return list<array{grau: int, de: string, ate: string}>
     */
    private static function juntarPendentes(array $pendentes): array
    {
        usort($pendentes, fn ($a, $b) => [$a['grau'], $a['de']] <=> [$b['grau'], $b['de']]);
        $saida = [];
        foreach ($pendentes as $p) {
            $k = array_key_last($saida);
            if ($k !== null && $saida[$k]['grau'] === $p['grau']
                && (new \DateTimeImmutable($saida[$k]['ate']))->modify('+1 day')->format('Y-m-d') >= $p['de']) {
                $saida[$k]['ate'] = max($saida[$k]['ate'], $p['ate']);

                continue;
            }
            $saida[] = $p;
        }

        return $saida;
    }

    /** @param  list<array<string, mixed>>  $processos */
    private function sucesso(array $processos, array $pendentes, int $naoAbertas): RespostaProvider
    {
        return $this->resposta('sucesso', null, ['data' => [[
            'processos' => $processos, 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => count($processos),
            'relacao_truncada' => $pendentes !== [], 'periodos_pendentes' => $pendentes,
            'buscas_realizadas' => $this->buscas, 'fichas_truncadas' => $naoAbertas,
        ]]]);
    }

    private function vazio(string $mensagem): RespostaProvider
    {
        return $this->resposta('nao_encontrado', $mensagem, ['data' => [[
            'processos' => [], 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 0, 'buscas_realizadas' => $this->buscas,
        ]]]);
    }

    private function resposta(string $status, ?string $mensagem, array $raw = []): RespostaProvider
    {
        return new RespostaProvider($status, 200, $raw, $mensagem, billable: false, price: 0.0, paginas: $this->evidencias,
            origemRespondeu: in_array($status, ['sucesso', 'nao_encontrado'], true) ? true : null);
    }
}
