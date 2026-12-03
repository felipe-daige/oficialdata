<?php

namespace App\Services\Consultas\Eproc;

use App\Models\EprocDistribuicao;
use App\Models\EprocDistribuicaoColeta;
use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Providers\EsajProvider;
use App\Support\Egresso\Egresso;
use App\Support\NomeParte;
use Carbon\CarbonInterface;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Coleta a Lista de Distribuição pública do eproc de um dia e grava no índice por nome de parte.
 *
 * Complementa a descoberta documental, cujo acesso/grau ainda precisam de homologação. A lista do dia,
 * pública, traz TODO processo distribuído com as partes por nome — 11.271 no 1º grau em 30/09/2026.
 *
 * Transporte medido em 2026-10-02: o 2º grau responde DIRETO do nosso datacenter, com o Turnstile
 * (`0x4AAAAAABC6galUOytMs1K-`) resolvido sem proxy. O 1º grau amarra o token ao IP e exige a saída
 * residencial (ponto `tjsp_esaj_porta_eproc`, token resolvido pelo MESMO proxy).
 *
 * 🔴 Lista que não fecha com o total declarado NÃO é gravada como completa: é `falha`, e o dia é
 * recoletado. Dia sem distribuição (fim de semana) vem com "nenhum registro" e é sucesso com zero.
 * Doc: docs/produtos/monitoramento-processos/eproc-distribuicao-tjsp.md
 */
class ColetorDistribuicaoEproc
{
    /** Hosts da lista por grau — o da porta pública de consulta, não o de login. */
    private const HOSTS = [
        1 => 'https://eproc-consulta.tjsp.jus.br/consulta_1g',
        2 => 'https://eproc2g-consulta.tjsp.jus.br/eproc',
    ];

    /**
     * Bases com lista PRÓPRIA além da principal de cada grau.
     *
     * 🔴 A base EF (execução fiscal e Fazenda Pública, `eproc1g-ef`) publica a lista em
     * `consulta_1gef` — medido em 2026-10-20: o `eproc1g-ef` redireciona para lá, mesmo formulário e
     * mesmo Turnstile. A lista do `consulta_1g` NÃO traz esses processos: o índice tinha 3 de Vara da
     * Fazenda e nenhuma execução fiscal, e a expansão do eproc para a Fazenda começou em 19/10.
     */
    private const BASES = [
        'EF' => ['grau' => 1, 'host' => 'https://eproc-consulta.tjsp.jus.br/consulta_1gef'],
    ];

    public function __construct(
        private ListaDistribuicaoParser $parser = new ListaDistribuicaoParser,
        private ?CapSolver $capsolver = null,
    ) {}

    /**
     * @return array{status: string, grau: int, dia: string, linhas: int, partes: int, total_declarado: ?int, mensagem: ?string, fora_da_lista?: int}
     */
    public function coletar(CarbonInterface $dia, int $grau, string $base = ''): array
    {
        if (! in_array($grau, [1, 2], true) || ($base !== '' && (self::BASES[$base]['grau'] ?? null) !== $grau)) {
            throw new \InvalidArgumentException('Grau ou base inválidos para coleta TJSP.');
        }
        $resumo = ['status' => 'falha', 'grau' => $grau, 'base' => $base, 'dia' => $dia->toDateString(),
            'linhas' => 0, 'partes' => 0, 'total_declarado' => null, 'mensagem' => null];
        if ($base !== '' && ! Schema::hasColumn('eproc_distribuicoes', 'base')) {
            return ['mensagem' => 'Delta da base de distribuição não instalado (prepararBaseEprocDistribuicao).'] + $resumo;
        }
        // O collector existente pode operar antes do delta: nesse caso não afirma calendário
        // completo. Após instalação, uma falha jamais deixa o dia com status de coleta completa.
        // Ledger sem a coluna `base` só registra a lista principal — a EF colidiria no mesmo dia/grau.
        $ledgerPorBase = Schema::hasTable('eproc_distribuicao_coletas') && Schema::hasColumn('eproc_distribuicao_coletas', 'base');
        $ledger = Schema::hasTable('eproc_distribuicao_coletas') && ($base === '' || $ledgerPorBase);
        $trava = Cache::lock('eproc:lista:8.26:'.$grau.($base !== '' ? ':'.$base : '').':'.$dia->toDateString(), 1200);
        if (! $trava->get()) {
            return ['mensagem' => 'Coleta deste dia/grau já está em execução.'] + $resumo;
        }
        try {
            if ($ledger) {
                $coleta = EprocDistribuicaoColeta::firstOrCreate(['tribunal' => '8.26', 'grau' => $grau, 'dia' => $dia->toDateString()]
                    + ($ledgerPorBase ? ['base' => $base] : []));
                $coleta->update(['status' => 'coletando', 'iniciada_em' => now(), 'finalizada_em' => null, 'motivo' => null]);
            }
            // Medido em 2026-10-02: a 1ª tentativa do 1º grau voltou sem lista e a 2ª fechou 11.273 de
            // 11.273 — o token do Turnstile às vezes é recusado. Três tentativas, cada uma com saída nova.
            // 🔴 Medido 2026-10-02: no 2º grau a lista responde DIRETO do nosso datacenter, com o Turnstile
            // resolvido SEM proxy (01/10: 2.255 de 2.255 em 0,9 s) — só o captcha custa. No 1º grau o token
            // tem de sair pela residencial.
            for ($tentativa = 1; $tentativa <= 3; $tentativa++) {
                // 1º grau: o Turnstile do `consulta_1g` amarra ao IP ("Falha no processamento da
                // solicitação" com token sem proxy, medido 2026-10-02) — residencial sempre.
                $r = $this->tentar($dia, $grau, $base, residencial: $grau === 1 || $tentativa === 3);
                if ($ledger) {
                    $coleta->increment('tentativas');
                }

                if ($r['status'] === 'sucesso') {
                    if ($ledger) {
                        $fechada = $dia->toDateString() < now('America/Sao_Paulo')->toDateString();
                        $coleta->update([
                            'status' => $fechada ? 'completa' : 'aberta', 'total_declarado' => $r['total_declarado'],
                            'total_gravado' => $r['linhas'], 'partes_gravadas' => $r['partes'],
                            'sha256' => $r['sha256'] ?? null, 'finalizada_em' => now(),
                            ...($fechada ? ['ultima_completa_em' => now()] : []),
                        ]);
                    }

                    return $r + ['tentativas' => $tentativa];
                }
            }

            if ($ledger) {
                $coleta->update(['status' => 'falha', 'finalizada_em' => now(), 'motivo' => $r['mensagem'],
                    'total_declarado' => $r['total_declarado'], 'total_gravado' => null]);
            }

            return $r + ['tentativas' => 3];
        } catch (\Throwable $e) {
            if (isset($coleta)) {
                $coleta->update(['status' => 'falha', 'finalizada_em' => now(), 'motivo' => 'Falha durante a gravação/coleta; exige recoleta.', 'total_gravado' => null]);
            }

            throw $e;
        } finally {
            $trava->release();
        }
    }

    /** @return array{status: string, grau: int, dia: string, linhas: int, partes: int, total_declarado: ?int, mensagem: ?string} */
    private function tentar(CarbonInterface $dia, int $grau, string $base, bool $residencial = false): array
    {
        $resumo = ['status' => 'falha', 'grau' => $grau, 'base' => $base, 'dia' => $dia->toDateString(), 'linhas' => 0, 'partes' => 0, 'total_declarado' => null, 'mensagem' => null];
        // A lista de UMA base num dia: a contagem e a divergência nunca somam outra base do mesmo grau.
        $doDia = fn () => EprocDistribuicao::where('tribunal', '8.26')->where('grau', $grau)->whereDate('dia_lista', $dia->toDateString())
            ->when(Schema::hasColumn('eproc_distribuicoes', 'base'), fn ($q) => $q->where('base', $base));

        $saida = $residencial ? Egresso::para('tjsp_esaj_porta_eproc', Str::random(10)) : null;

        if ($residencial && ($saida->recusa() || $saida->url() === null)) {
            return ['mensagem' => 'Sem saída residencial para o eproc do TJSP.'] + $resumo;
        }

        $jar = new CookieJar;
        $url = ($base !== '' ? self::BASES[$base]['host'] : self::HOSTS[$grau]).'/externo_controlador.php?acao=processo_distribuicao_listar';
        $cliente = function (int $timeout) use ($jar, $saida) {
            $http = Http::withOptions(['cookies' => $jar, 'allow_redirects' => true])
                ->timeout($timeout)
                // 🔴 gzip: a banda residencial é cobrada por BYTE, e a lista de um dia cai de 9,8 MB para
                // 0,96 MB comprimida (medido 2026-10-02). Sem pedir, o cliente baixava cru.
                ->withHeaders(['User-Agent' => EsajProvider::AGENTE_EPROC, 'Accept-Encoding' => 'gzip, deflate']);

            return $saida === null ? $http : $saida->aplicar($http);
        };

        try {
            $form = $this->utf8($cliente(60)->get($url)->body());
        } catch (\Throwable $e) {
            return ['mensagem' => 'Formulário não respondeu: '.Str::limit($e->getMessage(), 120)] + $resumo;
        }

        if (! preg_match('/data-sitekey="([^"]+)"/', $form, $sk)) {
            return ['mensagem' => 'Formulário sem o Turnstile esperado.'] + $resumo;
        }

        $capsolver = ($this->capsolver ??= app(CapSolver::class));
        // O token é amarrado ao IP: direto, o CapSolver resolve sem proxy; pela residencial, através dela.
        $token = $saida === null
            ? $capsolver->resolverTurnstileSemProxy($sk[1], $url)
            : $capsolver->resolverTurnstile($sk[1], $url, $saida->campos());

        if ($token === null) {
            return ['mensagem' => 'Turnstile não resolvido.'] + $resumo;
        }

        $campos = [
            'acao' => 'processo_distribuicao_listar', 'hdnInfraTipoPagina' => 1, 'hdnSubAcao' => '',
            'txtNumProcesso' => '', 'txtDtaInicial' => $dia->format('d/m/Y'), 'txtDtaFinal' => $dia->format('d/m/Y'),
            'cf-turnstile-response' => $token, 'hdnInfraCaptcha' => 1,
            'hdnInfraPrefixoCookie' => preg_match('/name="hdnInfraPrefixoCookie"[^>]*value="([^"]*)"/', $form, $px) ? $px[1] : 'TJSP_Eproc_',
        ];

        try {
            $html = $this->utf8($cliente((int) config('consultas.providers.eproc_distribuicao.timeout', 240))
                ->asForm()->withHeaders(['Referer' => $url])->post($url, $campos)->body());
        } catch (\Throwable $e) {
            return ['mensagem' => 'Lista não respondeu: '.Str::limit($e->getMessage(), 120)] + $resumo;
        }

        $total = $this->parser->totalDeclarado($html);
        $linhas = $this->parser->linhas($html);

        if ($linhas === [] && $this->parser->vazia($html)) {
            // Uma negativa posterior não apaga silenciosamente distribuições que já estavam
            // persistidas para o dia. Divergência precisa de reconciliação explícita.
            if ($doDia()->exists()) {
                return ['mensagem' => 'Origem vazia diverge dos registros já coletados; exige reconciliação.'] + $resumo;
            }

            return ['status' => 'sucesso', 'total_declarado' => 0, 'sha256' => hash('sha256', $html)] + $resumo;
        }

        if ($total === null || count($linhas) !== $total) {
            // Página desconhecida ou lista cortada: nunca gravar como o dia inteiro.
            $recusa = preg_match('/id="txaInfraValidacao"[^>]*>(.*?)<\/textarea>/s', $html, $v) ? trim(strip_tags($v[1])) : '';

            return ['total_declarado' => $total, 'linhas' => count($linhas), 'mensagem' => 'A lista não fechou com o total declarado pela origem.'
                .($recusa !== '' ? " Origem: {$recusa}" : ' ('.strlen($html).' bytes)')] + $resumo;
        }

        $numeros = array_column($linhas, 'numero_cnj');
        if (count(array_unique($numeros)) !== $total) {
            return ['mensagem' => 'Lista contém CNJs repetidos; não comprova o total do dia.', 'total_declarado' => $total] + $resumo;
        }
        // A prova é cada número PUBLICADO estar gravado. Processo que saiu da lista depois de coletado
        // (redistribuído, sigiloso) continua no índice e é só contado: comparar o total do dia com o
        // publicado revertia a lista inteira, e foi o que deixou o dia na coleta das 11h de 18/10 a
        // 24/11/2026.
        [$partes, $foraDaLista] = DB::transaction(function () use ($linhas, $numeros, $dia, $grau, $base, $doDia) {
            $partes = $this->gravar($linhas, $dia, $grau, $base);
            $gravados = $doDia()->pluck('numero_cnj')->all();
            if (array_diff($numeros, $gravados) !== []) {
                throw new \RuntimeException('Processo publicado não foi gravado; gravação revertida.');
            }

            return [$partes, count($gravados) - count($numeros)];
        });

        return ['status' => 'sucesso', 'fora_da_lista' => $foraDaLista, 'linhas' => count($linhas), 'partes' => $partes, 'total_declarado' => $total, 'mensagem' => null, 'sha256' => hash('sha256', $html)] + $resumo;
    }

    /** @param  list<array<string, mixed>>  $linhas */
    private function gravar(array $linhas, CarbonInterface $dia, int $grau, string $base): int
    {
        $partes = 0;
        $comBase = Schema::hasColumn('eproc_distribuicoes', 'base');

        foreach (array_chunk($linhas, 500) as $lote) {
            DB::transaction(function () use ($lote, $dia, $grau, $base, $comBase, &$partes) {
                foreach ($lote as $l) {
                    // 🔴 `firstOrNew`, não `updateOrCreate`: este abre um SAVEPOINT por linha nova, e cada
                    // subtransação segura um lock até o commit do dia inteiro. Com ~9 mil linhas novas
                    // (22/10/2026) a tabela de locks do Postgres estourava ("out of shared memory"). A
                    // corrida que o savepoint cobre não existe aqui: a coleta do dia roda sob `Cache::lock`.
                    $dist = EprocDistribuicao::firstOrNew(
                        ['tribunal' => '8.26', 'grau' => $grau, 'numero_cnj' => $l['numero_cnj']],
                    );
                    $dist->fill(
                        [
                            'classe' => $l['classe'], 'assunto' => $l['assunto'], 'localidade' => $l['localidade'],
                            'orgao' => $l['orgao'], 'distribuido_em' => $l['distribuido_em'] !== null
                                ? \Carbon\CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $l['distribuido_em'], 'America/Sao_Paulo')->utc()
                                : null, 'dia_lista' => $dia->toDateString(),
                        ] + ($comBase ? ['base' => $base] : []),
                    )->save();

                    // Recoleta do mesmo dia substitui as partes — a lista é a fonte da verdade do dia.
                    $dist->partes()->delete();
                    $dist->partes()->createMany(array_map(fn (array $p) => [
                        'polo' => $p['polo'],
                        'papel' => $p['papel'] !== null ? mb_substr($p['papel'], 0, 80) : null,
                        'nome' => mb_substr($p['nome'], 0, 255),
                        'nome_normalizado' => mb_substr(NomeParte::normalizar($p['nome']), 0, 255),
                    ], $l['partes']));

                    $partes += count($l['partes']);
                }
            });
        }

        return $partes;
    }

    private function utf8(string $corpo): string
    {
        return mb_check_encoding($corpo, 'UTF-8') ? $corpo : mb_convert_encoding($corpo, 'UTF-8', 'ISO-8859-1');
    }
}
