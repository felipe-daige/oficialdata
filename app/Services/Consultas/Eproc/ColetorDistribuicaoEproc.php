<?php

namespace App\Services\Consultas\Eproc;

use App\Models\EprocDistribuicao;
use App\Services\Captcha\CapSolver;
use App\Support\Egresso\Egresso;
use App\Support\NomeParte;
use Carbon\CarbonInterface;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Coleta a Lista de Distribuição pública do eproc de um dia e grava no índice por nome de parte.
 *
 * Por que existe: o eproc do TJSP não tem busca pública por CPF/CNPJ (a consulta pública redireciona
 * para a `consulta_unificada`, só por número), e o login exige conta do próprio eproc. A lista do dia,
 * pública, traz TODO processo distribuído com as partes por nome — 11.271 no 1º grau em 30/09/2026.
 *
 * Transporte medido em 2026-10-02: o Turnstile (`0x4AAAAAABC6galUOytMs1K-`) é o da unificada e
 * AMARRA O TOKEN AO IP — resolvido pelo CapSolver através do MESMO proxy residencial que faz o POST
 * (ponto de egresso `tjsp_esaj_porta_eproc`, o mesmo da porta eproc do `EsajProvider`).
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

    public function __construct(
        private ListaDistribuicaoParser $parser = new ListaDistribuicaoParser,
        private ?CapSolver $capsolver = null,
    ) {}

    /**
     * @return array{status: string, grau: int, dia: string, linhas: int, partes: int, total_declarado: ?int, mensagem: ?string}
     */
    public function coletar(CarbonInterface $dia, int $grau): array
    {
        // Medido em 2026-10-02: a 1ª tentativa do 1º grau voltou sem lista e a 2ª fechou 11.273 de
        // 11.273 — o token do Turnstile às vezes é recusado. Três tentativas, cada uma com saída nova.
        for ($tentativa = 1; $tentativa <= 3; $tentativa++) {
            $r = $this->tentar($dia, $grau);

            if ($r['status'] === 'sucesso') {
                return $r + ['tentativas' => $tentativa];
            }
        }

        return $r + ['tentativas' => 3];
    }

    /** @return array{status: string, grau: int, dia: string, linhas: int, partes: int, total_declarado: ?int, mensagem: ?string} */
    private function tentar(CarbonInterface $dia, int $grau): array
    {
        $resumo = ['status' => 'falha', 'grau' => $grau, 'dia' => $dia->toDateString(), 'linhas' => 0, 'partes' => 0, 'total_declarado' => null, 'mensagem' => null];

        $saida = Egresso::para('tjsp_esaj_porta_eproc', Str::random(10));

        if ($saida->recusa() || $saida->url() === null) {
            return ['mensagem' => 'Sem saída residencial para o eproc do TJSP.'] + $resumo;
        }

        $jar = new CookieJar;
        $url = self::HOSTS[$grau].'/externo_controlador.php?acao=processo_distribuicao_listar';
        $cliente = fn (int $timeout) => $saida->aplicar(
            Http::withOptions(['cookies' => $jar, 'allow_redirects' => true])
                ->timeout($timeout)
                ->withHeaders(['User-Agent' => (string) config('consultas.providers.eproc.user_agent')])
        );

        try {
            $form = $this->utf8($cliente(60)->get($url)->body());
        } catch (\Throwable $e) {
            return ['mensagem' => 'Formulário não respondeu: '.Str::limit($e->getMessage(), 120)] + $resumo;
        }

        if (! preg_match('/data-sitekey="([^"]+)"/', $form, $sk)) {
            return ['mensagem' => 'Formulário sem o Turnstile esperado.'] + $resumo;
        }

        $token = ($this->capsolver ??= app(CapSolver::class))->resolverTurnstile($sk[1], $url, $saida->campos());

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
            return ['status' => 'sucesso', 'total_declarado' => 0] + $resumo;
        }

        if ($total === null || count($linhas) !== $total) {
            // Página desconhecida ou lista cortada: nunca gravar como o dia inteiro.
            $recusa = preg_match('/id="txaInfraValidacao"[^>]*>(.*?)<\/textarea>/s', $html, $v) ? trim(strip_tags($v[1])) : '';

            return ['total_declarado' => $total, 'linhas' => count($linhas), 'mensagem' => 'A lista não fechou com o total declarado pela origem.'
                .($recusa !== '' ? " Origem: {$recusa}" : ' ('.strlen($html).' bytes)')] + $resumo;
        }

        $partes = $this->gravar($linhas, $dia, $grau);

        return ['status' => 'sucesso', 'linhas' => count($linhas), 'partes' => $partes, 'total_declarado' => $total, 'mensagem' => null] + $resumo;
    }

    /** @param  list<array<string, mixed>>  $linhas */
    private function gravar(array $linhas, CarbonInterface $dia, int $grau): int
    {
        $partes = 0;

        foreach (array_chunk($linhas, 500) as $lote) {
            DB::transaction(function () use ($lote, $dia, $grau, &$partes) {
                foreach ($lote as $l) {
                    $dist = EprocDistribuicao::updateOrCreate(
                        ['tribunal' => '8.26', 'grau' => $grau, 'numero_cnj' => $l['numero_cnj']],
                        [
                            'classe' => $l['classe'], 'assunto' => $l['assunto'], 'localidade' => $l['localidade'],
                            'orgao' => $l['orgao'], 'distribuido_em' => $l['distribuido_em'], 'dia_lista' => $dia->toDateString(),
                        ],
                    );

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
