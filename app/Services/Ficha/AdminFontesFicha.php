<?php

namespace App\Services\Ficha;

use App\Support\Ficha\DocumentosFicha;
use App\Support\Ficha\ProdutosFicha;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Saúde das fontes dos produtos da Ficha, lida de `GET /v1/relatorios/saude` da OficialData
 * (docs/plataforma/api/relatorios.md). A Ficha só lê: status, limiar e breaker se gerem no admin da
 * OficialData. Teto de 3 s e cache de 60 s, com a última leitura boa guardada para quando a API cair.
 */
class AdminFontesFicha
{
    public const CACHE = 'ficha:admin:fontes:v1';

    public const ULTIMA = 'ficha:admin:fontes:v1:ultima';

    private const CACHE_SEGUNDOS = 60;

    private const TETO_SEGUNDOS = 3;

    /** Do mais grave para o menos: ordena produtos e fontes e escolhe o pior de um grupo. */
    public const ORDEM = ['fora' => 0, 'manutencao' => 0, 'degradado' => 1, 'operacional' => 2, 'sem_dado' => 3];

    public const ROTULOS = ['fora' => 'Fora', 'manutencao' => 'Manutenção', 'degradado' => 'Atenção', 'operacional' => 'OK', 'sem_dado' => 'Sem dado'];

    public const CORES = ['fora' => ['#FFE0E0', '#792637'], 'manutencao' => ['#FFE0E0', '#792637'], 'degradado' => ['#FFF0C2', '#674409'],
        'operacional' => ['#D9F4E3', '#18482F'], 'sem_dado' => ['#ECEFED', '#3F4A44']];

    public const PESSOA = ['PF' => 'pessoa física (CPF)', 'PJ' => 'empresa (CNPJ)'];

    /** Relatório da Ficha → produto da API. Cobre todo `PedidoFichaService::PRODUTOS` (teste). */
    public const RELATORIOS = [
        'posso-comprar' => 'relatorio-imovel:compra',
        'pronto-para-anunciar' => 'relatorio-imovel:anunciar',
        'kit-da-escritura' => 'relatorio-imovel:escritura',
        'vigia-ate-a-escritura' => 'relatorio-imovel:vigia',
        'imoveis-da-pessoa' => 'relatorio-bens',
        'posso-alugar' => 'relatorio-inquilino',
    ];

    /** Documento cujo nome na API não é `documento:{slug}`. */
    private const DOCUMENTOS = [
        'quem-foi-dono' => 'documento:cadeia',
        'certidao-onus' => 'documento:certidao:registradores_certidao_onus',
        'certidao-propriedade' => 'documento:certidao:registradores_certidao_propriedade',
    ];

    /** Agrupa as certidões por tipo que não têm página própria na Ficha. */
    private const OUTRAS_CERTIDOES = 'outras-certidoes';

    private const PREFIXO_CERTIDAO = 'documento:certidao:';

    /** @return array{produtos: list<array>, fontes: list<array>, resumo: array<string, int>, erro: ?string, lido_em: ?CarbonImmutable, gerado_em: ?CarbonImmutable} */
    public function painel(bool $soProblemas = true): array
    {
        $leitura = $this->ler();
        $parados = $this->parados();
        $produtos = $this->produtos($leitura['dados'], $parados);

        return [
            'produtos' => $produtos,
            'fontes' => $this->fontes($leitura['dados'], $produtos, $soProblemas),
            'resumo' => [
                'total' => count($produtos),
                'ok' => count(array_filter($produtos, fn ($p) => $p['status'] === 'operacional')),
                'atencao' => count(array_filter($produtos, fn ($p) => $p['status'] === 'degradado')),
                'fora' => count(array_filter($produtos, fn ($p) => self::ORDEM[$p['status']] === 0)),
            ],
            'erro' => $leitura['erro'],
            'lido_em' => $leitura['lido_em'],
            'gerado_em' => isset($leitura['dados']['gerado_em']) ? CarbonImmutable::parse($leitura['dados']['gerado_em'])->setTimezone(AdminPedidosFicha::FUSO) : null,
        ];
    }

    /** Nomes dos produtos com fonte essencial fora para todos. Lê a API (com cache). */
    public function produtosFora(): array
    {
        $dados = $this->ler()['dados'];

        return $dados === null ? [] : $this->nomesFora($dados);
    }

    /** Para o menu: só o que já está em cache, sem chamar a API em toda página do admin. */
    public function temForaEmCache(): bool
    {
        $leitura = Cache::store('file')->get(self::CACHE);

        return is_array($leitura['dados'] ?? null) && $this->nomesFora($leitura['dados']) !== [];
    }

    /** @return list<string> as chaves de produto da API que um produto da Ficha usa */
    public static function produtosApi(string $produto, array $chavesApi): array
    {
        if (isset(self::RELATORIOS[$produto])) {
            $chaves = [self::RELATORIOS[$produto]];
        } else {
            $slug = substr($produto, strlen(DocumentosFicha::PREFIXO));
            $proprias = array_filter(self::DOCUMENTOS, fn ($c) => str_starts_with($c, self::PREFIXO_CERTIDAO));
            $chaves = match (true) {
                isset(self::DOCUMENTOS[$slug]) => [self::DOCUMENTOS[$slug]],
                $slug === self::OUTRAS_CERTIDOES => array_values(array_filter($chavesApi,
                    fn ($c) => str_starts_with($c, self::PREFIXO_CERTIDAO) && ! in_array($c, $proprias, true))),
                default => ['documento:'.$slug],
            };
        }

        return array_values(array_intersect($chaves, $chavesApi));
    }

    /** @return list<string> os produtos à venda na Ficha, relatórios primeiro */
    public static function produtosFicha(): array
    {
        return [...array_keys(PedidoFichaService::PRODUTOS), ...DocumentosFicha::produtos()];
    }

    /** @return array{dados: ?array, erro: ?string, lido_em: ?CarbonImmutable} */
    private function ler(): array
    {
        return Cache::store('file')->remember(self::CACHE, self::CACHE_SEGUNDOS, function () {
            $erro = null;
            $dados = null;
            $url = rtrim(trim((string) config('app.ficha_motor.url')), '/');
            $token = trim((string) config('app.ficha_motor.token'));
            if ($url === '' || $token === '') {
                $erro = 'Falta o endereço ou a credencial da API da OficialData.';
            } else {
                try {
                    $r = Http::withToken($token)->acceptJson()->withoutRedirecting()
                        ->connectTimeout(self::TETO_SEGUNDOS)->timeout(self::TETO_SEGUNDOS)->get($url.'/v1/relatorios/saude');
                    $dados = $r->successful() && is_array($r->json('data.produtos')) && is_array($r->json('data.fontes')) ? $r->json('data') : null;
                    $erro = $dados === null ? "A API respondeu HTTP {$r->status()}." : null;
                } catch (ConnectionException) {
                    $erro = 'A API não respondeu em até '.self::TETO_SEGUNDOS.' segundos.';
                } catch (\Throwable $e) {
                    // A tela do admin nunca cai por causa da API: mostra o motivo e a última leitura.
                    report($e);
                    $erro = 'A leitura da API falhou.';
                }
            }

            if ($dados !== null) {
                $leitura = ['dados' => $dados, 'erro' => null, 'lido_em' => CarbonImmutable::now(AdminPedidosFicha::FUSO)];
                Cache::store('file')->forever(self::ULTIMA, $leitura);

                return $leitura;
            }

            // Sem resposta boa: a última leitura que deu certo, com a hora dela, e o motivo.
            $ultima = Cache::store('file')->get(self::ULTIMA);

            return ['dados' => $ultima['dados'] ?? null, 'erro' => $erro, 'lido_em' => $ultima['lido_em'] ?? null];
        });
    }

    /** @return array<string, int> pedidos de cada produto na fila "Precisa de você" */
    private function parados(): array
    {
        return app(AdminPedidosFicha::class)->fila()->toBase()
            ->selectRaw('produto, count(*) as total')->groupBy('produto')->pluck('total', 'produto')
            ->map(fn ($n) => (int) $n)->all();
    }

    private function produtos(?array $dados, array $parados): array
    {
        $daApi = collect($dados['produtos'] ?? [])->keyBy('chave');
        $fontes = collect($dados['fontes'] ?? [])->keyBy('chave');
        $linhas = [];
        foreach (self::produtosFicha() as $produto) {
            $api = $daApi->only(self::produtosApi($produto, $daApi->keys()->all()));
            $status = $api->isEmpty() ? 'sem_dado' : $api->sortBy(fn ($p) => self::ORDEM[$p['status']] ?? 3)->first()['status'];
            $status = isset(self::ORDEM[$status]) ? $status : 'sem_dado';
            $chaves = $api->flatMap(fn ($p) => (array) ($p['fontes'] ?? []))->unique()->values()->all();
            $problemas = collect($chaves)->map(fn ($c) => $fontes->get($c))->filter()
                ->reject(fn ($f) => $f['status'] === 'operacional')
                ->sortBy(fn ($f) => [self::ORDEM[$f['status']] ?? 3, $f['nome']])->values();
            $foraPara = $api->flatMap(fn ($p) => (array) ($p['fora_para'] ?? []))->unique()->values()->all();
            $linhas[] = [
                'produto' => $produto,
                'nome' => ProdutosFicha::nomeDe($produto) ?? $produto,
                'status' => $status,
                // Quem não sai (só faz sentido enquanto o produto inteiro não está fora).
                'fora_para' => self::ORDEM[$status] === 0 ? [] : $foraPara,
                'problemas' => $problemas->take(3)->all(),
                'mais_problemas' => max(0, $problemas->count() - 3),
                'parados' => $parados[$produto] ?? 0,
                'fontes' => $chaves,
            ];
        }

        usort($linhas, fn ($a, $b) => [self::ORDEM[$a['status']], $a['nome']] <=> [self::ORDEM[$b['status']], $b['nome']]);

        return $linhas;
    }

    private function fontes(?array $dados, array $produtos, bool $soProblemas): array
    {
        $usadaEm = [];
        foreach ($produtos as $p) {
            foreach ($p['fontes'] as $chave) {
                $usadaEm[$chave][] = $p['nome'];
            }
        }

        return collect($dados['fontes'] ?? [])
            ->filter(fn ($f) => isset($usadaEm[$f['chave']]))
            ->when($soProblemas, fn ($c) => $c->reject(fn ($f) => $f['status'] === 'operacional'))
            ->map(fn ($f) => $f + ['usada_em' => $usadaEm[$f['chave']]])
            ->sortBy(fn ($f) => [self::ORDEM[$f['status']] ?? 3, $f['nome']])->values()->all();
    }

    private function nomesFora(array $dados): array
    {
        return array_values(array_map(fn ($p) => $p['nome'],
            array_filter($this->produtos($dados, []), fn ($p) => self::ORDEM[$p['status']] === 0)));
    }

    /** "95 s" vira "1 min 35 s". */
    public static function tempo(?float $segundos): string
    {
        if ($segundos === null) {
            return '-';
        }
        $s = (int) round($segundos);

        return $s < 60 ? $s.' s' : intdiv($s, 60).' min'.($s % 60 ? ' '.($s % 60).' s' : '');
    }

    public static function quando(?string $iso): ?string
    {
        return $iso === null ? null : CarbonImmutable::parse($iso)->setTimezone(AdminPedidosFicha::FUSO)->format('d/m H:i');
    }
}
