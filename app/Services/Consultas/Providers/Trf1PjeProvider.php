<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\Documento;
use App\Support\Egresso\Egresso;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * TRF1 pela consulta pública do PJe **2.x** — a API JSON por trás da SPA Angular —, 1º e 2º grau.
 *
 * Em 01/11/2026 a origem trocou o PJe 1.x (RichFaces, `listView.seam`) pela SPA, e o raspador
 * antigo morreu com o `.seam` (404). A SPA lê `assets/env.js` → `apiUrl` por grau e consome
 * `GET {apiUrl}/v1/processos`, com o envelope `{status, code, messages[], result, pageInfo}` — o
 * mesmo da família que o `PjeConsultaPublicaProvider` já atende no TJDFT. Sem captcha: o código da
 * SPA o suporta (header `X-Captcha-Token`), mas `env.js` do TRF1 não o liga (medido em 13/11/2026);
 * se religar, a busca devolve erro e a janela fica pendente, nunca vazia.
 *
 * 🔴 **Por que não o provider genérico:** lá o teto da busca é de 2.000 e a resposta ao corte é
 * uma janela RECENTE (o miolo some, declarado). No TRF1 o teto é de **300, mesmo com `size=300`**,
 * e o aviso "somente os 300 primeiros" vem em `messages`; litigante de massa (INSS, CEF, União) é
 * a regra aqui, então a partição por data — que cobre tudo dentro de um orçamento e declara o que
 * sobrou como período pendente — rende mais que o corte.
 *
 * A busca por CPF/CNPJ divide o período ao meio enquanto a janela bater no teto, mais recente
 * primeiro, dentro de um orçamento de buscas e de tempo: o que não coube vira período pendente,
 * nunca ausência. Medido em 13/11/2026: CNPJ sem processo 0,1 s; INSS no 2º grau 28,8 s; INSS no
 * 1º grau 85 s numa janela de 7 dias — o tempo segue a parte, não a janela.
 *
 * O `idProcesso` da relação é um token que MUDA a cada busca: serve só para abrir a ficha logo em
 * seguida e nunca sai deste provider (não vira link nem dado gravado).
 *
 * Contrato: docs/provedores/trf1/README.md (seção de 13/11/2026).
 */
class Trf1PjeProvider implements ConsultaProvider
{
    /** Teto da relação por busca, medido com `size=300` (e o default 30 × 10 páginas dá o mesmo). */
    public const TETO = 300;

    /** Ponto do `Egresso`: a chave da fonte. Sem declaração própria, sai direto. */
    private const PONTO = 'trf1_pje_processos';

    private const CNJ = '/^\d{7}-\d{2}\.\d{4}\.4\.01\.\d{4}$/';

    /** Único aviso que a origem dá numa busca aceita; qualquer OUTRA mensagem é falha. */
    private const AVISO_TETO = '/somente os \d+ primeiros/u';

    /** Coleções de partes da ficha → chave do polo no registro (rótulo do card). */
    private const POLOS = ['poloAtivo' => 'ativo', 'poloPassivo' => 'passivo', 'outrosInteressados' => 'interessados'];

    /** @var list<array<string, mixed>> */
    private array $evidencias = [];

    /** Token da origem por processo e grau, só durante esta consulta. @var array<string, string> */
    private array $tokens = [];

    private int $buscas = 0;

    private float $inicio = 0;

    public function nome(): string
    {
        return 'trf1_pje';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->evidencias = [];
        $this->tokens = [];
        $this->buscas = 0;
        $this->inicio = $this->agora();

        // Uma consulta por grau (Felipe, 01/12/2026), por documento e por número. O recurso que mantém o
        // número é lido no monitoramento pela fonte irmã do outro grau (`acompanharOutroGrau`). `processos`
        // é a forma combinada anterior, fora do registro e mantida até o deploy que a apaga.
        $graus = match ($slug) {
            'trf1-pje/primeiro-grau' => [1],
            'trf1-pje/segundo-grau' => [2],
            'trf1-pje/processos' => [1, 2],
            default => [],
        };

        if ($graus === [] || ! config('consultas.providers.trf1_pje.habilitado')) {
            return $this->resposta('fatal', 'Consulta PJe TRF1 desabilitada ou slug inválido.');
        }
        if (Egresso::para(self::PONTO)->recusa()) {
            return $this->resposta('retry', 'A saída de rede para o TRF1 está recusada pela operação.');
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?? '';
        if ($numero !== '') {
            return strlen($numero) === 20 && substr($numero, 13, 3) === '401'
                ? $this->porNumero($numero, $graus)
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

        return $this->porDocumento($documento, new \DateTimeImmutable($desde), (bool) ($params['somente_relacao'] ?? false), $graus);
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
    /** @param  list<int>  $graus */
    private function porNumero(string $numero, array $graus = [1, 2]): RespostaProvider
    {
        $mascara = substr($numero, 0, 7).'-'.substr($numero, 7, 2).'.'.substr($numero, 9, 4).'.4.01.'.substr($numero, 16, 4);
        $achados = [];
        $ordem = substr($numero, 16, 4) === '0000' ? [2, 1] : [1, 2];
        foreach (array_values(array_intersect($ordem, $graus)) as $grau) {
            $r = $this->tentar(fn () => $this->buscar($grau, ['numeroProcesso' => $mascara]));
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
            if ($r['total'] !== 1 || $processo['processo'] !== $mascara) {
                return $this->resposta('retry', 'O PJe do TRF1 não confirmou o número consultado. Tente novamente.');
            }
            $ficha = $this->tentar(fn () => $this->comFicha($processo, $grau));
            if ($ficha === null) {
                return $this->resposta('retry', 'O PJe do TRF1 não abriu a ficha do processo. Tente novamente.');
            }
            $achados[] = $ficha;
        }

        return $achados === []
            ? $this->vazio('Processo não localizado no PJe do TRF1 ('.(count($graus) === 1 ? $graus[0].'º grau' : '1º e 2º grau').').')
            : $this->sucesso($this->ordenarInstancias($achados), [], 0);
    }

    /** @param  list<int>  $graus */
    private function porDocumento(string $documento, \DateTimeImmutable $desde, bool $somenteRelacao, array $graus = [1, 2]): RespostaProvider
    {
        $filtro = ['documento' => $documento];
        $hoje = new \DateTimeImmutable(now('America/Sao_Paulo')->toDateString());
        $orcamento = max(2, (int) config('consultas.providers.trf1_pje.max_buscas', 40));
        $reserva = min($orcamento - 1, max(1, (int) config('consultas.providers.trf1_pje.buscas_reservadas_2g', 8)));
        $prazo = (int) config('consultas.providers.trf1_pje.tempo_max_s', 480);
        $pendentes = [];
        $respondidas = 0;

        if (count($graus) === 1) {
            // Um grau só: o orçamento e o prazo inteiros são dele.
            [$lista] = $this->particionar($graus[0], $filtro, $desde, $hoje, $orcamento, $prazo, $pendentes, $respondidas);
        } else {
            [$primeiro, $usadas] = $this->particionar(1, $filtro, $desde, $hoje, $orcamento - $reserva,
                $prazo - (int) config('consultas.providers.trf1_pje.tempo_reservado_2g_s', 60), $pendentes, $respondidas);
            // O que o 1º grau não gastou passa ao 2º.
            [$segundo] = $this->particionar(2, $filtro, $desde, $hoje, $orcamento - $usadas, $prazo, $pendentes, $respondidas);
            $lista = array_merge($primeiro, $segundo);
        }
        $escopo = count($graus) === 1 ? $graus[0].'º grau' : '1º e 2º grau';

        if ($respondidas === 0) {
            return $this->resposta('retry', 'O PJe do TRF1 não respondeu a nenhuma janela da pesquisa. Tente novamente.');
        }
        if ($lista === [] && $pendentes !== []) {
            // Pendente nunca é ausência: sem processo achado e com janela sem resposta, não há veredito.
            return $this->resposta('retry', 'O PJe do TRF1 não confirmou uma pesquisa completa. Tente novamente.');
        }
        if ($lista === []) {
            return $this->vazio("Nenhum processo consta no PJe do TRF1 ({$escopo}) para o documento consultado.");
        }

        $teto = $somenteRelacao ? 0 : max(0, (int) config('consultas.providers.trf1_pje.max_fichas', 0));
        $naoAbertas = 0;
        foreach ($lista as $i => $processo) {
            if ($i < $teto && $this->cabeChamada($prazo)) {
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
     * Divide [de, ate] ao meio enquanto a janela bater no teto. Pilha: a metade recente sai antes,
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
            for ($t = 1; $t <= 3 && $r === null && $usadas < $orcamento && $this->cabeChamada($prazo); $t++) {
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
            if (! $r['limitada']) {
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
     * Uma pesquisa = uma chamada (`size` = teto). Vazio só com `status = ok`, lista vazia e
     * `count = 0`; envelope incompleto, contagem que não fecha ou mensagem que não seja o aviso de
     * teto é falha da janela.
     *
     * @param  array<string, string>  $filtro  `documento` (só dígitos) ou `numeroProcesso` (CNJ com máscara)
     * @return array{total: int, limitada: bool, lista: list<array<string, mixed>>}
     */
    private function buscar(int $grau, array $filtro, ?\DateTimeImmutable $de = null, ?\DateTimeImmutable $ate = null): array
    {
        $query = ['page' => 0, 'size' => self::TETO] + $filtro;
        if ($de !== null && $ate !== null) {
            // 🔴 O fim da origem é EXCLUSIVO — ela compara com a meia-noite do dia. Medido em
            // 13/11/2026 na Energisa (2º grau): [11/02, 11/02] = 0, [11/02, 12/02] = 1 (autuado
            // 11/02 14h03) e [1960, 11/02] + [11/02, 14/11] = 176 + 14 = 190, o total exato. Mandar
            // `$ate` cru zera toda janela de um dia e corta o dia de hoje da janela de topo — e zero
            // aqui é veredito de ausência. Dentro do provider o período é fechado em dias; na
            // origem vai como [de, ate + 1).
            $query += ['dataAutuacaoInicio' => $de->format('Y-m-d'), 'dataAutuacaoFim' => $ate->modify('+1 day')->format('Y-m-d')];
        }
        $this->buscas++;
        $corpo = $this->get($grau, 'processos', $query);
        $itens = $corpo['result'] ?? null;
        $total = $corpo['pageInfo']['count'] ?? null;
        if (! is_array($itens) || ! array_is_list($itens) || ! is_int($total)) {
            throw new \RuntimeException('A relação do PJe do TRF1 veio sem lista ou sem contagem.');
        }
        $mensagens = implode(' ', array_map('strval', (array) ($corpo['messages'] ?? [])));
        $aviso = preg_match(self::AVISO_TETO, $mensagens) === 1;
        if (trim((string) preg_replace('/Sua consulta retornou muitos processos e somente os \d+ primeiros serão exibidos\.\s*Por favor, refine sua pesquisa\./u', '', $mensagens)) !== '') {
            // Nunca o texto: mensagem da origem pode carregar sessão ou dado de terceiro.
            throw new \RuntimeException('O PJe do TRF1 devolveu mensagem desconhecida na pesquisa.');
        }
        if (count($itens) !== min($total, self::TETO)) {
            throw new \RuntimeException('A relação do PJe do TRF1 não fecha com o total declarado.');
        }
        $lista = array_map(fn ($item) => $this->linha(is_array($item) ? $item : [], $grau), $itens);

        // 300 sem aviso também é teto: a origem não pagina além disso, então não há como provar que acabou.
        return ['total' => $total, 'lista' => $lista, 'limitada' => $aviso || $total >= self::TETO];
    }

    /**
     * O que a linha publica além do número: classe, assunto, o primeiro de cada polo (com "e outros")
     * e a última movimentação com data. O token fica em `$tokens`, nunca no registro.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function linha(array $item, int $grau): array
    {
        $numero = (string) ($item['numeroProcesso'] ?? '');
        $token = (string) ($item['idProcesso'] ?? '');
        if (! preg_match(self::CNJ, $numero) || $token === '') {
            throw new \RuntimeException('Registro sem CNJ do TRF1 ou sem identificador da ficha.');
        }
        $this->tokens[$numero.'|'.$grau] = $token;

        $out = ['processo' => $numero, 'grau' => $grau, 'sistema_origem' => 'PJe', 'identidade_confirmada' => true,
            'ultimas_movimentacoes' => [], 'movimentacoes_nao_servidas' => true, 'ultimo_evento_em' => '',
            'classe' => trim((string) ($item['classe'] ?? '')), 'assunto' => trim((string) ($item['assunto'] ?? ''))];

        $rotulos = [];
        foreach (['poloAtivo' => 'ativo', 'poloPassivo' => 'passivo'] as $campo => $rotulo) {
            $polo = $item['partes'][$campo] ?? null;
            $nome = is_array($polo) ? trim((string) ($polo['nomeParte'] ?? '')) : '';
            if ($nome === '') {
                continue;
            }
            $outros = (int) ($polo['qntOutros'] ?? 0);
            $out[$rotulo] = $nome.($outros > 0 ? " e outros ({$outros})" : '');
            $rotulos[] = $rotulo;
        }
        if ($rotulos !== []) {
            $out['partes_rotulos'] = $rotulos;
        }

        $movimento = (string) ($item['ultimaMovimentacao'] ?? '');
        if (preg_match('/^(.*)\((\d{2})\/(\d{2})\/(\d{4})(?: (\d{2}:\d{2}:\d{2}))?\)\s*$/su', $movimento, $m)) {
            $hora = $m[5] ?? '';
            $out['ultimas_movimentacoes'] = [['data' => "{$m[2]}/{$m[3]}/{$m[4]}".($hora !== '' ? " {$hora}" : ''), 'movimento' => trim($m[1])]];
            $out['ultimo_evento_em'] = "{$m[4]}-{$m[3]}-{$m[2]} ".($hora !== '' ? $hora : '00:00:00');
        }

        return $out;
    }

    /**
     * Ficha pública: `dados`, os três polos e a trilha inteira, paginados até o total declarado.
     * O número de `dados` tem de ser o da linha — token trocado não abre o processo errado.
     *
     * @param  array<string, mixed>  $processo
     * @return array<string, mixed>
     */
    private function comFicha(array $processo, int $grau): array
    {
        $token = $this->tokens[$processo['processo'].'|'.$grau] ?? '';
        if ($token === '') {
            throw new \RuntimeException('Processo sem identificador da ficha.');
        }
        $base = 'processos/'.rawurlencode($token);
        $dados = $this->get($grau, $base.'/dados', [])['result'] ?? null;
        if (! is_array($dados) || ($dados['numeroProcesso'] ?? null) !== $processo['processo']) {
            throw new \RuntimeException('Ficha não confirmou o número.');
        }

        $ficha = [];
        foreach (['classeJudicial' => 'classe', 'assunto' => 'assunto', 'jurisdicao' => 'foro'] as $campo => $chave) {
            if (trim((string) ($dados[$campo] ?? '')) !== '') {
                $ficha[$chave] = trim((string) $dados[$campo]);
            }
        }
        $vara = array_filter([trim((string) ($dados['orgaoJulgador'] ?? '')), trim((string) ($dados['orgaoJulgadorColegiado'] ?? ''))]);
        if ($vara !== []) {
            $ficha['vara'] = implode(' · ', $vara);
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) ($dados['dataDistribuicao'] ?? ''), $d)) {
            $ficha['distribuicao'] = "{$d[3]}/{$d[2]}/{$d[1]}";
        }

        $polos = [];
        foreach (self::POLOS as $colecao => $rotulo) {
            $partes = array_filter(array_map(fn ($p) => trim((string) ($p['participante'] ?? '')), $this->colecao($grau, $base.'/'.$colecao)));
            if ($partes !== []) {
                $polos[$rotulo] = implode(', ', $partes);
            }
        }

        $movimentos = [];
        foreach ($this->colecao($grau, $base.'/movimentacoes') as $m) {
            $data = (string) ($m['dataAtualizacao'] ?? '');
            if (! preg_match('/^\d{2}\/\d{2}\/\d{4}(?: \d{2}:\d{2}:\d{2})?$/', $data)) {
                throw new \RuntimeException('Movimentação não reconhecida.');
            }
            $movimentos[] = ['data' => $data, 'movimento' => trim((string) ($m['movimento'] ?? ''))];
        }

        // Polos da ficha substituem os da linha (que trazem só o primeiro de cada lado).
        $processo = array_diff_key($processo, array_flip(['ativo', 'passivo', 'interessados', 'partes_rotulos', 'partes']));

        return array_merge($processo, $ficha, $polos, [
            'partes_rotulos' => array_keys($polos),
            'ultimas_movimentacoes' => $movimentos,
            'total_movimentacoes' => count($movimentos),
            'movimentacoes_nao_servidas' => false,
        ]);
    }

    /**
     * Coleção paginada da ficha (partes de 10 em 10 e trilha de 15 em 15 no default da origem;
     * pedimos `tamanho_colecao`). Lê até o total declarado; contagem que muda ou não fecha é falha.
     *
     * @return list<array<string, mixed>>
     */
    private function colecao(int $grau, string $caminho): array
    {
        $tamanho = max(1, (int) config('consultas.providers.trf1_pje.tamanho_colecao', 100));
        $itens = [];
        $total = null;
        for ($pagina = 0; $pagina < 1000; $pagina++) {
            $corpo = $this->get($grau, $caminho, ['page' => $pagina, 'size' => $tamanho]);
            $lote = $corpo['result'] ?? null;
            $contagem = $corpo['pageInfo']['count'] ?? null;
            if (! is_array($lote) || ! array_is_list($lote) || ! is_int($contagem) || ($total !== null && $contagem !== $total)) {
                throw new \RuntimeException('Coleção da ficha sem contagem estável.');
            }
            $total = $contagem;
            if ($total > 100000) {
                throw new \RuntimeException('Ficha excedeu o limite de leitura.');
            }
            foreach ($lote as $item) {
                $itens[] = is_array($item) ? $item : [];
            }
            if (count($itens) >= $total || $lote === []) {
                break;
            }
        }
        if (count($itens) !== $total) {
            throw new \RuntimeException('Contagem da ficha divergente.');
        }

        return $itens;
    }

    /**
     * Uma chamada à API do grau. Devolve o envelope com `status = ok`; qualquer outra coisa é
     * exceção SEM o corpo da origem na mensagem. Cada chamada vira evidência com o JSON cru.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(int $grau, string $caminho, array $query): array
    {
        $base = rtrim((string) config('consultas.providers.trf1_pje.'.($grau === 1 ? 'url_primeiro_grau' : 'url_segundo_grau')), '/');
        $url = $base.'/consultapublica/api/v1/'.$caminho;
        $resposta = $this->http()->get($url, $query);
        $corpo = $resposta->body();
        $this->evidencias[] = ['titulo' => "TRF1: PJe {$grau}º grau", 'url' => $url, 'metodo' => 'GET', 'params' => $query,
            'http' => $resposta->status(), 'bytes' => strlen($corpo), 'sha256' => hash('sha256', $corpo),
            'formato' => 'json', 'corpo' => $corpo];

        $json = $resposta->json();
        if (! $resposta->successful() || ! is_array($json) || ($json['status'] ?? null) !== 'ok') {
            throw new \RuntimeException("O PJe do TRF1 recusou a chamada (HTTP {$resposta->status()}).");
        }

        return $json;
    }

    private function http(): PendingRequest
    {
        // Só IPv4: pelo IPv6 a origem devolvia a página "PJe indisponível" (2026-10-16).
        return Egresso::para(self::PONTO)->aplicar(Http::withOptions(['force_ip_resolve' => 'v4'])
            ->withUserAgent((string) config('consultas.providers.trf1_pje.user_agent'))
            ->withHeaders(['Accept-Language' => 'pt-BR,pt;q=0.9'])
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout((int) config('consultas.providers.trf1_pje.timeout', 90)));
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

    /**
     * Só começa a chamada que ainda termina antes do prazo, contando o `timeout` inteiro dela.
     *
     * 🔴 Conferir só "o prazo já passou?" deixava começar uma busca a segundos do limite: medido em
     * 13/11/2026 (INSS desde 11/11), cada busca do 1º grau levou ~85 s, a última atravessou a reserva
     * e o 2º grau ficou sem nenhuma busca — e a consulta chegou a 498 s num job de 600.
     */
    private function cabeChamada(int $prazo): bool
    {
        $margem = min(max(1, (int) config('consultas.providers.trf1_pje.timeout', 90)), intdiv(max(0, $prazo), 2));

        return $this->agora() - $this->inicio + $margem <= $prazo;
    }

    /** Relógio em segundos; o teste o substitui para medir o orçamento de tempo sem esperar. */
    protected function agora(): float
    {
        return microtime(true);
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
