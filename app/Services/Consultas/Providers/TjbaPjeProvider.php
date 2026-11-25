<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TencentCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PjeLegado\RichFacesPje;
use App\Services\Djen\TjbaMilitanciaCarteira;
use App\Support\Documento;
use App\Support\Egresso\Egresso;
use App\Support\Oab;
use DOMXPath;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** RichFaces com Tencent; núcleo em PjeLegado\RichFacesPje; contrato e evidências em docs/provedores/tjba/sistemas.md. */
class TjbaPjeProvider implements ConsultaProvider
{
    private array $evidencias = [];

    private float $custo = 0;

    private CookieJar $cookies;

    private string $base;

    private string $appId;

    private int $buscas = 0;

    /**
     * Causa da última pesquisa que falhou. As três tentativas eram engolidas e todas as
     * falhas viravam "a origem não respondeu" — indistinguível entre captcha recusado,
     * contrato do captcha mudado e portal fora. Só RuntimeException entra, pela mesma
     * regra do catch de `consultar()`: exceção de HTTP pode trazer token da sessão.
     */
    private ?string $ultimaFalhaPesquisa = null;

    /** Ponto de egresso do grau em curso: o 2º só responde pela saída residencial. */
    private string $ponto = 'tjba_pje_primeiro_grau';

    private float $inicio = 0;

    /** A soma das fatias não fechou o total da origem: refazer a partição inteira repete o resultado. */
    private bool $fatiasNaoFecharam = false;

    public function nome(): string
    {
        return 'tjba_pje';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->evidencias = [];
        $this->custo = 0;
        $this->buscas = 0;
        $this->ultimaFalhaPesquisa = null;
        $this->fatiasNaoFecharam = false;
        $this->inicio = microtime(true);
        $grau = match ($slug) {
            'tjba-pje/primeiro-grau' => 1, 'tjba-pje/segundo-grau' => 2, default => 0
        };
        if (! $grau || ! config('consultas.providers.tjba_pje.habilitado')) {
            return $this->resposta('fatal', 'Consulta PJe TJBA desabilitada ou grau inválido.');
        }
        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? ''));
        if ($numero === '' && ! config('consultas.providers.tjba_pje.busca_partes_habilitada', false)) {
            return $this->resposta('fatal', 'O PJe TJBA está disponível por número.');
        }
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));
        $nome = trim((string) ($params['nome_parte'] ?? ''));
        $oab = Oab::de((string) ($params['oab'] ?? ''));
        if ($numero !== '' && (strlen($numero) !== 20 || substr($numero, 13, 3) !== '805')) {
            return $this->resposta('fatal', 'Informe um número CNJ do TJBA.');
        }
        if ($numero === '' && $documento !== '' && ! preg_match('/^\d{11}(?:\d{3})?$/', $documento)) {
            return $this->resposta('fatal', 'Informe CPF ou CNPJ numérico.');
        }
        if ($numero === '' && $documento === '' && $oab === null
            && (mb_strlen($nome) > 100 || count(preg_split('/\s+/', $nome)) < 2)) {
            return $this->resposta('fatal', 'Informe número, CPF/CNPJ, OAB com UF ou nome completo.');
        }
        $desde = (string) ($params['autuacao_desde'] ?? '1900-01-01');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            return $this->resposta('fatal', 'Data inicial de autuação inválida.');
        }
        // `periodos`: só estas janelas de autuação, para completar uma relação que ficou com períodos
        // pendentes sem refazer o que já foi buscado (lote 1170, 24/11/2026).
        $janelas = [[new \DateTimeImmutable($desde), new \DateTimeImmutable(now('America/Sao_Paulo')->toDateString())]];
        if ($numero === '' && array_key_exists('periodos', $params)) {
            $janelas = [];
            foreach ((array) $params['periodos'] as $p) {
                $de = (string) ($p['de'] ?? '');
                $ate = (string) ($p['ate'] ?? '');
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $de) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate) || $de > $ate) {
                    return $this->resposta('fatal', 'Período de autuação inválido.');
                }
                $janelas[] = [new \DateTimeImmutable($de), new \DateTimeImmutable($ate)];
            }
            if ($janelas === [] || count($janelas) > 50) {
                return $this->resposta('fatal', 'Período de autuação inválido.');
            }
        }
        $this->base = $grau === 1 ? 'https://consultapublicapje.tjba.jus.br' : 'https://pje2g.tjba.jus.br';
        $this->ponto = $grau === 1 ? 'tjba_pje_primeiro_grau' : 'tjba_pje_segundo_grau';
        $this->appId = $grau === 1 ? '189956587' : '189939991';
        $this->cookies = new CookieJar;
        try {
            if ($numero !== '') {
                $tentativas = 3;
                $r = $this->pesquisarComRetentativa(['numero' => $this->mascara($numero)], null, null, $tentativas)
                    ?? throw new \RuntimeException('A origem não respondeu à pesquisa.'
                        .($this->ultimaFalhaPesquisa !== null ? ' Causa: '.$this->ultimaFalhaPesquisa : ''));
                $lista = $r['lista'];
                if ($r['total'] !== 1 || count($lista) !== 1 || preg_replace('/\D/', '', $lista[0]['processo']) !== $numero) {
                    // Contagens, nunca conteúdo: distinguem "número não está neste sistema"
                    // (relação vazia) de "o filtro foi ignorado" (relação com outros processos).
                    throw new \RuntimeException(sprintf(
                        'Relação incompleta ou número não confirmado (origem declarou %d, relação trouxe %d).',
                        $r['total'], count($lista)
                    ));
                }
                $pendentes = [];
            } else {
                // O filtro OAB do PJe público volta vazio para OAB com processos (BA40895, 2026-10-05);
                // o nome do advogado funciona. A Militância (grátis) dá o nome e confirma a OAB.
                $confirmadosOab = null;
                if ($oab !== null && $documento === '') {
                    $militancia = app(TjbaMilitanciaCarteira::class)->consultar($oab->uf.$oab->numero, '01/01/1900', now('America/Sao_Paulo')->format('d/m/Y'));
                    if (($militancia['nome'] ?? '') === '') {
                        return $this->resposta('nao_encontrado', 'A OAB não tem atuação registrada no TJBA (certidão de militância).', [], true);
                    }
                    $confirmadosOab = array_flip(array_column($militancia['processos'], 'processo'));
                    $filtro = ['advogado' => $militancia['nome']];
                } else {
                    $filtro = $documento !== '' ? ['documento' => Documento::formatar($documento)] : ['nome' => $nome];
                }
                // `max_buscas` do chamador só reduz o teto da config, nunca aumenta.
                $orcamento = max(1, min((int) config('consultas.providers.tjba_pje.max_buscas_particao', 25),
                    (int) ($params['max_buscas'] ?? PHP_INT_MAX)));
                $pendentes = [];
                $raiz = null;
                $lista = $this->particionar($filtro, $janelas, $orcamento, $pendentes, $raiz);
            }
            $lista = array_values(array_column($lista, null, 'processo'));
            if ($lista === [] && $pendentes !== []) {
                throw new \RuntimeException('A origem não respondeu a nenhuma fatia da pesquisa.');
            }
            $homonimos = 0;
            if (isset($confirmadosOab)) {
                [$lista, $homonimos] = $this->conferirOabNaFicha($lista, $confirmadosOab, $oab);
            }
            $teto = ($params['somente_relacao'] ?? false) ? 0 : (int) config('consultas.providers.tjba_pje.max_fichas', 3);
            foreach ($lista as $i => &$p) {
                $cnj = preg_replace('/\D/', '', $p['processo']);
                $p['grau'] = $grau;
                $p['sistema_origem'] = 'PJE'.$grau.'G';
                $p['identidade_confirmada'] = $numero !== '' || $documento !== ''
                    || (isset($confirmadosOab) && (isset($confirmadosOab[$cnj]) || ($p['oab_na_ficha'] ?? false)));
                $p['busca_nominal'] = ! $p['identidade_confirmada'];
                if ($i < $teto || $numero !== '') {
                    try {
                        $p = array_merge($p, $this->ficha($p['url'], $p['processo']));
                    } catch (\Throwable $e) {
                        // Na busca por número a ficha É a resposta.
                        if ($numero !== '') {
                            throw $e;
                        }
                        // Na busca por parte a relação já está pronta e paga: o processo fica sem movimentos,
                        // como os que passam do teto. Uma conexão caída jogou fora R$ 1,48 no lote 1170.
                        Log::warning('tjba_pje.ficha.falhou', ['grau' => $grau, 'motivo' => $this->motivoSeguro($e) ?? class_basename($e)]);
                        if ($e instanceof ConnectionException) {
                            $teto = 0; // a saída caiu: insistir nas seguintes só gasta o tempo do job
                        }
                    }
                }
            }
            unset($p);
            $total = count($lista);

            return $this->resposta($total ? 'sucesso' : 'nao_encontrado', null, ['data' => [[
                'processos' => $lista, 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => $total,
                'relacao_truncada' => $pendentes !== [], 'periodos_pendentes' => $pendentes,
                // O que a origem declarou para o período INTEIRO, antes de qualquer corte: é o único
                // número disponível quando as fatias pendentes nem responderam (`declarados` null).
                // `limitada` significa corte em 50 — total é PISO, nunca contagem.
                'relacao_raiz' => $raiz ?? null,
                'buscas_realizadas' => $this->buscas, 'homonimos_descartados' => $homonimos,
                'fichas_truncadas' => count(array_filter($lista, fn ($p) => $p['movimentacoes_nao_servidas'] ?? true)),
            ]]], true);
        } catch (\Throwable $e) {
            $motivo = $this->motivoSeguro($e);
            if ($motivo === null) {
                Log::warning('tjba_pje.falha_interna', ['grau' => $grau, 'classe' => $e::class, 'linha' => $e->getLine()]);
            }

            return $this->resposta('retry', 'O PJe TJBA não confirmou uma pesquisa completa.'.($motivo === null ? '' : ' '.$motivo).' Tente novamente.');
        }
    }

    /** Causa que pode ser lida por fora: a mensagem de exceção HTTP traz o endereço com token da sessão. */
    private function motivoSeguro(\Throwable $e): ?string
    {
        return match (true) {
            get_class($e) === \RuntimeException::class => $e->getMessage(),
            $e instanceof ConnectionException => 'A conexão com a origem caiu'
                .(preg_match('/cURL error (\d+)/', $e->getMessage(), $m) ? ' (cURL '.$m[1].')' : '').'.',
            default => null,
        };
    }

    /**
     * A busca pública mostra no máximo 50 (30 por página) e a página 2 perde o filtro. Abaixo de
     * 50 o total é exato, então o período de autuação é dividido até cada fatia caber na 1ª
     * página; a soma das fatias precisa fechar o total exato do pai. Dia único acima de 30,
     * orçamento ou tempo esgotados, ou três falhas na mesma fatia viram período pendente — nunca
     * ausência.
     *
     * Em largura, por nível: os captchas do nível são pedidos juntos (`resolverVarios`), então o
     * tempo cresce com a PROFUNDIDADE da árvore, não com o número de buscas. Sequencial, uma OAB
     * com ~230 processos estourou o tempo do job em 17 buscas (2026-10-05).
     *
     * Janela de total exato (31 a 49) já trouxe 30 processos na própria página: busca primeiro só a
     * metade recente e deixa a antiga `adiado`. Se a recente for folha e as duas listas somarem o
     * total, a antiga já está inteira na página da janela (`dispensado`, um captcha a menos). Nas 3
     * janelas assim do lote 1170 em que as duas metades foram buscadas, a antiga estava contida.
     *
     * @param  list<array{0: \DateTimeImmutable, 1: \DateTimeImmutable}>  $janelas  raízes, buscadas juntas
     */
    private function particionar(array $filtro, array $janelas, int &$orcamento, array &$pendentes, ?array &$raiz = null): array
    {
        // Mais recente primeiro também entre as janelas pedidas.
        usort($janelas, fn (array $a, array $b) => $b[0] <=> $a[0]);
        $nos = [];
        $fila = [];
        foreach ($janelas as [$de, $ate]) {
            $nos[] = ['de' => $de, 'ate' => $ate, 'tentativas' => 0, 'r' => null, 'filhos' => [], 'estado' => 'aberto', 'pai' => null];
            $fila[] = array_key_last($nos);
        }
        $raizes = $fila;
        $paralelo = max(1, (int) config('consultas.providers.tjba_pje.buscas_paralelas', 8));
        while ($fila !== [] && $orcamento > 0 && ! $this->tempoEsgotado()) {
            $lote = array_splice($fila, 0, min($paralelo, $orcamento));
            $orcamento -= count($lote);
            $solucoes = app(TencentCaptcha::class)->resolverVarios($this->appId, $this->base.'/pje/ConsultaPublica/listView.seam', count($lote));
            // O solver cobra o que resolveu, mesmo que a busca falhe depois.
            $this->custo += count(array_filter($solucoes)) * (float) config('consultas.providers.tjba_pje.custo_captcha', 0.04);
            foreach ($lote as $k => $id) {
                try {
                    if (($solucoes[$k] ?? null) === null) {
                        throw new \RuntimeException('Captcha do PJe não resolvido.');
                    }
                    $this->cookies = new CookieJar;
                    $r = $this->pesquisar($filtro, $nos[$id]['de'], $nos[$id]['ate'], $solucoes[$k]);
                } catch (\Throwable) {
                    // Sessão derrubada e 502 são passageiros (medido): volta à fila do próximo nível.
                    if (++$nos[$id]['tentativas'] >= 3) {
                        $nos[$id]['estado'] = 'pendente';
                        $this->liberarAdiada($nos, $fila, $id);
                    } else {
                        $fila[] = $id;
                    }

                    continue;
                }
                $nos[$id]['r'] = $r;
                $exato = ! $r['limitada'] && $r['total'] < 50;
                if ($exato && $r['total'] <= 30 && count($r['lista']) === $r['total']) {
                    $nos[$id]['estado'] = 'folha';
                } elseif ($nos[$id]['de'] == $nos[$id]['ate']) {
                    $nos[$id]['estado'] = 'pendente';
                } else {
                    $inicio = $nos[$id]['de'];
                    $meio = $inicio->modify('+'.intdiv((int) $inicio->diff($nos[$id]['ate'])->days, 2).' days');
                    // Mais recente primeiro: se o orçamento acabar, fica pendente o acervo antigo.
                    foreach ([[$meio->modify('+1 day'), $nos[$id]['ate']], [$inicio, $meio]] as $i => [$a, $b]) {
                        $adiada = $exato && $i === 1;
                        $nos[] = ['de' => $a, 'ate' => $b, 'tentativas' => 0, 'r' => null, 'filhos' => [], 'estado' => $adiada ? 'adiado' : 'aberto', 'pai' => $id];
                        $nos[$id]['filhos'][] = array_key_last($nos);
                        if (! $adiada) {
                            $fila[] = array_key_last($nos);
                        }
                    }
                    $nos[$id]['estado'] = 'dividido';
                }
                $this->liberarAdiada($nos, $fila, $id);
            }
        }

        if (count($raizes) === 1 && isset($nos[$raizes[0]]['r'])) {
            $raiz = ['declarados' => (int) $nos[$raizes[0]]['r']['total'], 'limitada' => (bool) $nos[$raizes[0]]['r']['limitada']];
        }

        $lista = [];
        foreach ($raizes as $id) {
            $lista = array_merge($lista, $this->coletar($nos, $id, $pendentes)[0]);
        }

        return $lista;
    }

    /** A metade recente terminou: a antiga, se adiada, é dispensada (a conta fechou) ou vai à fila. */
    private function liberarAdiada(array &$nos, array &$fila, int $id): void
    {
        $pai = $nos[$id]['pai'];
        $irma = $pai === null ? null : ($nos[$pai]['filhos'][1] ?? null);
        if ($irma === null || $irma === $id || $nos[$irma]['estado'] !== 'adiado') {
            return;
        }
        $fecha = $nos[$id]['estado'] === 'folha' && count(array_unique(array_column(
            array_merge($nos[$pai]['r']['lista'], $nos[$id]['r']['lista']), 'url'))) === $nos[$pai]['r']['total'];
        $nos[$irma]['estado'] = $fecha ? 'dispensado' : 'aberto';
        if (! $fecha) {
            $fila[] = $irma;
        }
    }

    /** Junta a árvore: [lista, tem pendência]. Pai exato sem pendência precisa fechar a soma. */
    private function coletar(array $nos, int $id, array &$pendentes): array
    {
        $no = $nos[$id];
        if ($no['estado'] === 'folha') {
            return [$no['r']['lista'], false];
        }
        if ($no['estado'] === 'dispensado') {
            return [[], false]; // inteira na página da janela de cima
        }
        if ($no['estado'] !== 'dividido') {
            // 🔴 O TAMANHO do buraco, não só onde ele está. A fatia pendente quase sempre tem o
            // total DECLARADO pela origem (ela só deixa de declarar quando a busca nem respondeu, e
            // aí `r` é null): sem gravar esse número, a fonte só conseguia dizer "pode faltar
            // período", que é verdade inútil — o cliente não sabe se faltam 2 ou 400 processos.
            // `declarados` null = fatia sem contagem da origem, buraco de tamanho desconhecido;
            // `limitada` = a origem cortou em 50 e o total é PISO, não contagem.
            //
            // 🔴 `motivo` separa dois fatos que viravam a mesma frase e NÃO são a mesma coisa:
            // `nao_pesquisado` = a fatia nunca foi buscada porque o orçamento de captchas ou o
            // tempo acabou (medido em 07/11/2026 no Bradesco: 32 janelas assim, de 1987 a 2026,
            // com 39 das 40 buscas gastas); `falhou` = foi buscada e a origem não respondeu 3×;
            // `contado` = a origem declarou o total da fatia e o buraco é subtração exata.
            $entregues = count($no['r']['lista'] ?? []);
            $pendentes[] = [
                'de' => $no['de']->format('Y-m-d'),
                'ate' => $no['ate']->format('Y-m-d'),
                'declarados' => isset($no['r']['total']) ? (int) $no['r']['total'] : null,
                'entregues' => $entregues,
                'limitada' => isset($no['r']) ? (bool) $no['r']['limitada'] : null,
                'motivo' => match (true) {
                    isset($no['r']['total']) => 'contado',
                    $no['estado'] === 'pendente' => 'falhou',
                    default => 'nao_pesquisado',
                },
            ];

            // A 1ª página de uma fatia pendente (os mais antigos dela) continua sendo processo real.
            return [$no['r']['lista'] ?? [], true];
        }
        // A página da própria janela entra na conta: com a metade antiga dispensada, é ela que a traz.
        $lista = $no['r']['lista'];
        $pendente = false;
        $locais = [];
        foreach ($no['filhos'] as $filho) {
            [$l, $p] = $this->coletar($nos, $filho, $locais);
            $lista = array_merge($lista, $l);
            $pendente = $pendente || $p;
        }
        // A origem conta AUTUAÇÕES, e o recurso interno é autuado no mesmo CNJ do principal: contar por
        // CNJ nunca fechava (lote 1170). A ficha (`ca=`) é uma por autuação. Contar só linhas seria
        // pior: fatias sobrepostas passariam por completas.
        if (! $no['r']['limitada'] && $no['r']['total'] < 50) {
            if (count(array_unique(array_column($lista, 'url'))) === $no['r']['total']) {
                return [$lista, false]; // total exato entregue: o que ficou pendente embaixo já veio
            }
            if (! $pendente) {
                $this->fatiasNaoFecharam = true;
                throw new \RuntimeException('As fatias de data não fecharam o total da origem.');
            }
        }
        array_push($pendentes, ...$locais);

        return [$lista, $pendente];
    }

    /**
     * Busca por OAB sai pelo nome do advogado, que traz homônimos. A ficha pública (sem captcha)
     * lista "NOME - OAB UF000000 (ADVOGADO)": com a OAB, confirma; sem ela, é outro advogado e sai
     * da lista. Ficha não lida (tempo/limite/erro) mantém o processo como candidato.
     */
    private function conferirOabNaFicha(array $lista, array $confirmados, Oab $oab): array
    {
        $limite = (int) config('consultas.providers.tjba_pje.max_conferencias_ficha', 300);
        $padrao = '/OAB\s*'.preg_quote($oab->uf, '/').'\s*0*'.preg_quote($oab->numero, '/').'(?![0-9])/i';
        $conferir = [];
        foreach ($lista as $i => $p) {
            if (! isset($confirmados[preg_replace('/\D/', '', $p['processo'])]) && count($conferir) < $limite) {
                $conferir[] = $i;
            }
        }
        $descartar = [];
        // Ficha abre sem captcha; 5 por vez para não martelar a origem.
        foreach (array_chunk($conferir, 5) as $grupo) {
            if ($this->tempoEsgotado()) {
                break;
            }
            $respostas = Http::pool(fn ($pool) => array_map(
                fn ($i) => $pool->as((string) $i)->connectTimeout(10)->timeout(30)->get($lista[$i]['url']), $grupo));
            foreach ($grupo as $i) {
                $r = $respostas[(string) $i] ?? null;
                if (! $r instanceof \Illuminate\Http\Client\Response || ! $r->successful()
                    || ! str_contains($r->body(), $lista[$i]['processo'])) {
                    continue; // não lida: segue candidata
                }
                if (preg_match($padrao, html_entity_decode(strip_tags($r->body())))) {
                    $lista[$i]['oab_na_ficha'] = true;
                } else {
                    $descartar[$i] = true;
                }
            }
        }

        return [array_values(array_diff_key($lista, $descartar)), count($descartar)];
    }

    private function tempoEsgotado(): bool
    {
        return microtime(true) - $this->inicio > (int) config('consultas.providers.tjba_pje.tempo_max_s', 700);
    }

    /**
     * A origem derruba a sessão (AJAX redirect para o login) e devolve 502 de vez em quando —
     * medido em 2026-10-05 numa partição real. Cada tentativa gasta o orçamento de captchas.
     * Orçamento esgotado ou três falhas devolvem `null`: a fatia fica pendente, nunca ausente.
     */
    private function pesquisarComRetentativa(array $filtro, ?\DateTimeImmutable $de, ?\DateTimeImmutable $ate, int &$orcamento): ?array
    {
        for ($tentativa = 1; ; $tentativa++) {
            if ($orcamento <= 0) {
                return null;
            }
            $orcamento--;
            try {
                return $this->pesquisar($filtro, $de, $ate);
            } catch (\Throwable $e) {
                if (get_class($e) === \RuntimeException::class) {
                    $this->ultimaFalhaPesquisa = $e->getMessage();
                }
                if ($tentativa >= 3) {
                    return null;
                }
                $this->cookies = new CookieJar;
                usleep(1000 * $tentativa * (int) config('consultas.providers.tjba_pje.pausa_retentativa_ms', 5000));
            }
        }
    }

    /** Uma pesquisa = sessão nova de formulário + um captcha (o ticket Tencent é de uso único). */
    private function pesquisar(array $filtro, ?\DateTimeImmutable $de = null, ?\DateTimeImmutable $ate = null, ?array $solucao = null): array
    {
        $url = $this->base.'/pje/ConsultaPublica/listView.seam';
        $f = $this->pje()->formulario();
        if (! str_contains($f['html'], "TencentCaptcha('".$this->appId."'")) {
            throw new \RuntimeException('Captcha do PJe mudou de contrato.');
        }
        $fields = $f['campos'];
        $campo = ['numero' => 'fPP:numProcesso-inputNumeroProcessoDecoration:numProcesso-inputNumeroProcesso',
            'documento' => 'fPP:dpDec:documentoParte', 'nome' => 'fPP:dnp:nomeParte', 'advogado' => 'fPP:j_id182:nomeAdv'];
        foreach ($filtro as $chave => $valor) {
            $fields[$campo[$chave]] = $valor;
        }
        foreach (['Inicio' => $de, 'Fim' => $ate] as $lado => $data) {
            if ($data !== null) {
                $fields["fPP:dataAutuacaoDecoration:dataAutuacao{$lado}InputDate"] = $data->format('d/m/Y');
                $fields["fPP:dataAutuacaoDecoration:dataAutuacao{$lado}InputCurrentDate"] = $data->format('m/Y');
            }
        }
        if ($solucao === null) {
            $solucao = app(TencentCaptcha::class)->resolver($this->appId, $url)
                ?? throw new \RuntimeException('Captcha do PJe não resolvido.');
            $this->custo += (float) config('consultas.providers.tjba_pje.custo_captcha', 0.04);
        }
        $this->buscas++;
        $fields += ['AJAXREQUEST' => '_viewRoot', 'AJAX:EVENTS_COUNT' => '1', $f['botao'] => $f['botao']];
        $fields['fPP:tencentCaptchaTicket'] = $solucao['ticket'];
        $fields['fPP:tencentCaptchaRandStr'] = $solucao['randstr'];
        $html = $this->pje()->request($f['acao'], $fields);
        if (str_contains($html, 'content="redirect"')) {
            throw new \RuntimeException('A origem encerrou a sessão da pesquisa.');
        }
        $x = RichFacesPje::dom($html);
        $text = RichFacesPje::texto($x->query('//body')->item(0));
        if (preg_match('/captcha|verifica[cç][aã]o.*incorreta/i', RichFacesPje::mensagens($x))) {
            throw new \RuntimeException('O TJBA recusou o captcha.');
        }
        if (! $x->query('//table[@id="fPP:processosTable"]')->item(0)) {
            throw new \RuntimeException('Tabela de processos ausente.');
        }
        $lista = $this->relacao($x);
        $total = RichFacesPje::totalDeclarado($x, $lista);
        if ($total > 50) {
            throw new \RuntimeException('O PJe devolveu relação sem confirmar o filtro.');
        }

        return ['total' => $total, 'limitada' => str_contains($text, 'somente os 50 primeiros'), 'lista' => $lista];
    }

    private function relacao(DOMXPath $x): array
    {
        return $this->pje()->relacao($x, '/\d{7}-\d{2}\.\d{4}\.8\.05\.\d{4}/');
    }

    private function ficha(string $url, string $numero): array
    {
        $p = $this->pje(tentativas: 2)->ficha($url, $numero, ['processoPartesPoloAtivoResumidoList', 'processoPartesPoloPassivoResumidoList']);
        $p['partes'] = implode('; ', array_merge(...array_values($p['partes_colecoes'])));
        unset($p['partes_colecoes']);

        return $p;
    }

    private function colecao(string $html, string $sufixo, bool $movimentos): array
    {
        return $this->pje()->colecao($html, $sufixo, $movimentos);
    }

    /**
     * O núcleo é refeito por chamada: a sessão é `$this->cookies`, trocada a cada pesquisa. `??`
     * porque os testes de reflexão chamam `colecao()` antes de qualquer pesquisa.
     *
     * `$tentativas` repete a requisição cuja CONEXÃO caiu: só a ficha, que não usa captcha. A pesquisa
     * não pode, o ticket do captcha é de uso único.
     */
    private function pje(int $tentativas = 1): RichFacesPje
    {
        // 🔴 O egresso é do PONTO, não do provider: o 2º grau do TJBA é 403 pelo datacenter e abre
        // pelo residencial (medido em 02/11/2026). Sem isto a fonte nunca lê, por melhor que seja o
        // parser — foi o que manteve `tjba_pje_segundo_grau` fora desde 22/10.
        $proxy = Egresso::para($this->ponto)->url();

        return new RichFacesPje($this->base ?? '', '/pje', $this->cookies ??= new CookieJar, 'TJBA: PJe',
            fn (array $e) => $this->evidencias[] = $e, $proxy === null ? [] : ['proxy' => $proxy],
            tentativasTransporte: $tentativas,
            pausaTransporteMs: (int) config('consultas.providers.tjba_pje.pausa_retentativa_ms', 5000));
    }

    private function mascara(string $n): string
    {
        return substr($n, 0, 7).'-'.substr($n, 7, 2).'.'.substr($n, 9, 4).'.8.05.'.substr($n, 16);
    }

    private function resposta(string $status, ?string $mensagem, array $raw = [], bool $confirmado = false): RespostaProvider
    {
        return new RespostaProvider($status, 200, $raw, $mensagem, false, $this->custo, $this->evidencias, $confirmado ? true : null,
            semRetentativa: $this->fatiasNaoFecharam);
    }
}
