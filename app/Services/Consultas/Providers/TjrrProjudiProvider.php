<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TencentCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Support\Documento;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Consulta processual pública do Projudi de Roraima (`consultaprojudi.tjrr.jus.br`), a API REST
 * `consilium-api` por trás da SPA. Medido em 14/11/2026 do IP de produção, sem proxy
 * (docs/provedores/tjrr/README.md):
 *
 * - O PJe do TJRR (`pje.tjrr.jus.br`) NÃO é o sistema do tribunal: não acha processo de 2026
 *   publicado no DJEN, e o CNPJ do Banco do Brasil volta 0. O acervo de 1º grau está aqui.
 * - Toda chamada leva `Authorization: {randstr}:{ticket}` do captcha Tencent (app `189992716`),
 *   resolvido pelo 2Captcha com o script `TCaptcha-global.js` (o `TJNCaptcha-global.js` que a
 *   página carrega dá `ERROR_CAPTCHA_UNSOLVABLE`). O ticket vale ~50 CHAMADAS, não tempo (medido
 *   duas vezes: 401 na 52ª); acabou, a origem devolve `401` e o provider compra outro.
 * - Por CPF/CNPJ, acima de um teto pequeno (19 passou; o Banco do Brasil estoura até numa vara de
 *   São Luiz do Anauá) a origem recusa com `400 "excedeu o limite de resultados"`. Os únicos
 *   refinamentos são `comarca` e `vara`: o provider desce raiz → comarca → vara, e a vara que
 *   ainda estoura fica DECLARADA no resultado, nunca calada.
 * - Relação em páginas de 10 (base 0). Ficha por número com 20 movimentações e o total; o resto em
 *   `/movimentacoes`, 20 por página. Número inexistente: `404 "Item não encontrado"`.
 * - A relação não traz o documento das partes, mas é a ORIGEM que filtra por ele: identidade
 *   confirmada pelo próprio filtro, como no Projudi da Bahia.
 */
class TjrrProjudiProvider implements ConsultaProvider
{
    private const BASE = 'https://consultaprojudi.tjrr.jus.br';

    private const API = self::BASE.'/consilium-api';

    private const APP_ID = '189992716';

    private const EXCEDEU = 'excedeu o limite';

    /** Código da exceção quando o 2Captcha não devolve ticket ou o orçamento de captchas acaba. */
    private const SEM_CAPTCHA = 9301;

    private string $token = '';

    private int $captchas = 0;

    private int $buscas = 0;

    private float $inicio = 0;

    /** @var list<array<string, mixed>> */
    private array $evidencias = [];

    public function __construct(private TencentCaptcha $captcha) {}

    public function nome(): string
    {
        return 'tjrr_projudi';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->token = '';
        $this->captchas = 0;
        $this->buscas = 0;
        $this->evidencias = [];
        $this->inicio = microtime(true);

        if ($slug !== 'tjrr-projudi/primeiro-grau' || ! $this->cfg('habilitado', false)) {
            return $this->resposta('fatal', 'Projudi TJRR desabilitado ou grau não homologado.');
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?? '';
        $documento = Documento::normalizar((string) ($params['documento'] ?? ''));

        if ($numero !== '' && (strlen($numero) !== 20 || substr($numero, 13, 3) !== '823')) {
            return $this->resposta('fatal', 'O Projudi do TJRR é consultado pelo número CNJ de um processo do TJRR.');
        }
        if ($numero === '' && ! preg_match('/^\d{11}(?:\d{3})?$/', $documento)) {
            return $this->resposta('fatal', 'Informe o número CNJ do processo ou o CPF/CNPJ da parte.');
        }

        try {
            return $numero !== '' ? $this->porNumero($numero) : $this->porDocumento($documento);
        } catch (\Throwable $e) {
            return $this->resposta('retry', $e->getCode() === self::SEM_CAPTCHA
                ? 'O captcha da consulta pública do TJRR não foi resolvido. Tente novamente.'
                : 'A consulta pública do Projudi do TJRR não respondeu. Tente novamente.');
        }
    }

    private function porNumero(string $numero): RespostaProvider
    {
        $ficha = $this->ficha($this->mascara($numero));
        if ($ficha === null) {
            return $this->resposta('nao_encontrado', 'Processo não localizado no Projudi do TJRR (1º grau).', $this->raw([]), true);
        }

        return $this->resposta('sucesso', null, $this->raw([$ficha]), true);
    }

    private function porDocumento(string $documento): RespostaProvider
    {
        $linhas = [];
        $pendentes = [];
        $raiz = $this->relacao($documento, []);

        if ($raiz !== null) {
            $linhas = $raiz;
        } else {
            foreach ($this->lista('/comarcas') as $comarca) {
                $daComarca = $this->relacao($documento, ['comarca' => $comarca['id']]);
                if ($daComarca !== null) {
                    array_push($linhas, ...$daComarca);

                    continue;
                }
                foreach ($this->varasDe((int) $comarca['id']) as $vara) {
                    if ($this->esgotado()) {
                        $pendentes[] = ['comarca' => $comarca['descricao'], 'vara' => $vara['descricao'], 'motivo' => 'orcamento'];

                        continue;
                    }
                    $daVara = $this->relacao($documento, ['comarca' => $comarca['id'], 'vara' => $vara['id']]);
                    if ($daVara === null) {
                        $pendentes[] = ['comarca' => $comarca['descricao'], 'vara' => $vara['descricao'], 'motivo' => 'excedeu'];

                        continue;
                    }
                    array_push($linhas, ...$daVara);
                }
            }
        }

        // O mesmo auto pode voltar na comarca e na vara; a chave é o número.
        $porNumero = [];
        foreach ($linhas as $l) {
            $porNumero[$l['processo']] ??= $l;
        }
        $processos = array_values($porNumero);

        if ($processos === [] && $pendentes === []) {
            return $this->resposta('nao_encontrado', 'Nenhum processo público no Projudi do TJRR (1º grau) para o documento.', $this->raw([]), true);
        }

        $maxFichas = max(0, (int) $this->cfg('max_fichas', 3));
        $truncadas = 0;
        foreach ($processos as $i => $p) {
            if ($i >= $maxFichas || $this->esgotado()) {
                $truncadas++;

                continue;
            }
            $ficha = $this->ficha($p['processo']);
            $processos[$i] = $ficha === null ? $p : $ficha + $p;
            $truncadas += $ficha === null ? 1 : 0;
        }

        $raw = $this->raw($processos, $truncadas);
        if ($pendentes !== []) {
            $raw['data'][0]['relacao_truncada'] = true;
            $raw['data'][0]['recortes_pendentes'] = $pendentes;
        }

        return $this->resposta('sucesso', null, $raw, true);
    }

    /**
     * Relação inteira de um recorte, ou `null` quando a origem diz que o recorte excede o teto.
     *
     * @param  array<string, int|string>  $filtro
     * @return list<array<string, mixed>>|null
     */
    private function relacao(string $documento, array $filtro): ?array
    {
        $out = [];
        for ($pagina = 0; ; $pagina++) {
            $q = http_build_query(['cpfCnpj' => $documento] + $filtro + ['page' => $pagina, 'size' => 10]);
            $r = $this->get('/processos?'.$q, aceita400: true);
            if ($r->status() === 400) {
                if (str_contains((string) json_encode($r->json('errors')), self::EXCEDEU)) {
                    return null;
                }
                throw new \RuntimeException('Recusa desconhecida da origem.');
            }
            $j = $r->json();
            if (! is_array($j) || ! array_key_exists('totalElements', $j) || ! is_array($j['data'] ?? null)) {
                throw new \RuntimeException('Relação fora do formato.');
            }
            foreach ($j['data'] as $linha) {
                $out[] = $this->daLinha((array) $linha);
            }
            if ($pagina + 1 >= (int) ($j['totalPages'] ?? 0)) {
                break;
            }
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    private function ficha(string $mascara): ?array
    {
        $r = $this->get('/processos/'.$mascara, aceita404: true);
        if ($r->status() === 404) {
            return null;
        }
        $f = (array) $r->json();
        if (($f['numeroUnico'] ?? null) !== $mascara) {
            throw new \RuntimeException('A ficha não confirmou o número consultado.');
        }

        $movs = (array) ($f['movimentacoes'] ?? []);
        $total = (int) ($f['totalMovimentacoes'] ?? count($movs));
        if ($total > count($movs)) {
            $movs = [];
            for ($p = 0; count($movs) < $total; $p++) {
                $pag = (array) $this->get("/processos/{$mascara}/movimentacoes?page={$p}&size=20")->json('data');
                if ($pag === []) {
                    break;
                }
                array_push($movs, ...$pag);
            }
        }

        $polo = fn (array $lista) => implode(', ', array_filter(array_map(fn ($p) => trim((string) ($p['descricao'] ?? '')), $lista)));
        $advogados = array_values(array_unique(array_merge(...array_map(
            fn ($p) => array_map('strval', (array) ($p['advogados'] ?? [])),
            [...(array) ($f['polosAtivos'] ?? []), ...(array) ($f['polosPassivos'] ?? [])],
        ) ?: [[]])));

        $ms = is_numeric($f['dataDistribuicao'] ?? null) ? (int) $f['dataDistribuicao'] : null;

        return array_filter([
            'processo' => $mascara,
            'classe' => $f['classe'] ?? null,
            'assunto' => $f['assunto'] ?? null,
            'comarca' => $f['comarca'] ?? null,
            'vara' => $f['vara'] ?? null,
            'distribuicao' => $ms === null ? null
                : (new \DateTimeImmutable('@'.intdiv($ms, 1000)))->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('d/m/Y H:i'),
            'polo_ativo' => $polo((array) ($f['polosAtivos'] ?? [])) ?: null,
            'polo_passivo' => $polo((array) ($f['polosPassivos'] ?? [])) ?: null,
            'advogados' => $advogados ?: null,
            'ultimas_movimentacoes' => array_values(array_filter(array_map([$this, 'movimento'], $movs))),
            'grau' => 1,
            'sistema_origem' => 'Projudi',
            'identidade_confirmada' => true,
        ], fn ($v) => $v !== null);
    }

    /**
     * `"83 - 11/11/2026 00:45:10 - ENVIO DE COMUNICAÇÃO…"` → evento, data e texto separados: o hash
     * do monitoramento é `data|texto`, e o sequencial não pode entrar no texto.
     *
     * @return array{data: string, movimento: string, evento: int}|null
     */
    private function movimento(mixed $m): ?array
    {
        $d = is_array($m) ? (string) ($m['descricao'] ?? '') : '';
        if (! preg_match('/^\s*(\d+)\s*-\s*(\d{2}\/\d{2}\/\d{4})(?:\s+\d{2}:\d{2}(?::\d{2})?)?\s*-\s*(.+)$/su', $d, $x)) {
            return null;
        }

        return ['data' => $x[2], 'movimento' => trim($x[3]), 'evento' => (int) $x[1]];
    }

    /** @return array<string, mixed> */
    private function daLinha(array $l): array
    {
        $ultima = $this->movimento(['descricao' => '0 - '.($l['ultimaMovimentacaoDescricao'] ?? '')]);

        return array_filter([
            'processo' => (string) ($l['numeroUnico'] ?? ''),
            'classe' => $l['classe'] ?? null,
            'assunto' => $l['assunto'] ?? null,
            'partes' => $l['versusDescricao'] ?? null,
            'ultimas_movimentacoes' => $ultima === null ? null : [['data' => $ultima['data'], 'movimento' => $ultima['movimento']]],
            'grau' => 1,
            'sistema_origem' => 'Projudi',
            'identidade_confirmada' => true,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** @return list<array<string, mixed>> */
    private function lista(string $caminho): array
    {
        $j = $this->get($caminho)->json();
        if (! is_array($j) || ! array_is_list($j)) {
            throw new \RuntimeException('Lista fora do formato.');
        }

        return $j;
    }

    /** @var list<array<string, mixed>>|null */
    private ?array $varas = null;

    /** @return list<array<string, mixed>> */
    private function varasDe(int $comarca): array
    {
        $this->varas ??= $this->lista('/varas');

        return array_values(array_filter($this->varas, fn ($v) => (int) ($v['comarcaId'] ?? 0) === $comarca));
    }

    private function esgotado(): bool
    {
        return $this->buscas >= (int) $this->cfg('max_buscas', 300)
            || microtime(true) - $this->inicio > (int) $this->cfg('tempo_max_s', 240);
    }

    /** GET com o ticket. `401` = ticket gasto → compra outro, até `max_captchas`. `429` = espera e repete. */
    private function get(string $caminho, bool $aceita400 = false, bool $aceita404 = false): Response
    {
        $limite429 = 3;
        while (true) {
            if ($this->token === '') {
                $this->renovar();
            }
            usleep(1000 * max(0, (int) $this->cfg('pausa_ms', 300)));
            $this->buscas++;
            $r = Http::withHeaders([
                'Authorization' => $this->token,
                'Accept' => 'application/json, text/plain, */*',
                'User-Agent' => (string) $this->cfg('user_agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'),
                'Referer' => self::BASE.'/app/consulta',
            ])->withOptions(['force_ip_resolve' => 'v4'])->connectTimeout(10)->timeout((int) $this->cfg('timeout', 45))->get(self::API.$caminho);

            if ($r->status() === 401) {
                $this->token = '';

                continue;
            }
            if ($r->status() === 429 && $limite429-- > 0) {
                sleep(5);

                continue;
            }
            $this->evidencias[] = ['titulo' => 'TJRR — Projudi 1º grau', 'url' => self::API.preg_replace('/cpfCnpj=\d+/', 'cpfCnpj=***', $caminho),
                'metodo' => 'GET', 'params' => [], 'http' => $r->status(), 'bytes' => strlen($r->body()), 'sha256' => hash('sha256', $r->body())];
            if ($r->successful() || ($aceita400 && $r->status() === 400) || ($aceita404 && $r->status() === 404)) {
                return $r;
            }
            throw new \RuntimeException('Origem respondeu HTTP '.$r->status().'.');
        }
    }

    private function renovar(): void
    {
        if ($this->captchas >= (int) $this->cfg('max_captchas', 6)) {
            throw new \RuntimeException('Sem ticket do captcha.', self::SEM_CAPTCHA);
        }
        $this->captchas++;
        $s = $this->captcha->resolver(self::APP_ID, self::BASE.'/app/consulta');
        if ($s === null) {
            throw new \RuntimeException('Sem ticket do captcha.', self::SEM_CAPTCHA);
        }
        $this->token = $s['randstr'].':'.$s['ticket'];
    }

    private function mascara(string $n): string
    {
        return substr($n, 0, 7).'-'.substr($n, 7, 2).'.'.substr($n, 9, 4).'.8.23.'.substr($n, 16, 4);
    }

    private function cfg(string $chave, mixed $padrao = null): mixed
    {
        return config('consultas.providers.tjrr_projudi.'.$chave, $padrao);
    }

    /**
     * @param  list<array<string, mixed>>  $processos
     * @return array<string, mixed>
     */
    private function raw(array $processos, int $truncadas = 0): array
    {
        return ['data' => [[
            'processos' => $processos, 'pagina_atual' => 1, 'paginas' => 1,
            'total_encontrado' => count($processos), 'fichas_truncadas' => $truncadas,
            'captchas' => $this->captchas, 'buscas' => $this->buscas,
        ]]];
    }

    private function resposta(string $status, ?string $mensagem, array $raw = [], bool $respondeu = false): RespostaProvider
    {
        return new RespostaProvider($status, 200, $raw, $mensagem, false,
            round($this->captchas * (float) $this->cfg('custo_captcha', 0.04), 4), $this->evidencias, $respondeu ? true : null);
    }
}
