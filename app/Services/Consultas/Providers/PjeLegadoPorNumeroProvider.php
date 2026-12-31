<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PjeLegado\RichFacesPje;
use App\Support\Egresso\Egresso;
use DOMElement;
use GuzzleHttp\Cookie\CookieJar;

/**
 * Consulta pública do PJe 1.x lida SÓ por número — o monitoramento de processo que mora no PJe de
 * um tribunal que também tem outro sistema (TJMG com eproc, TJCE com e-SAJ). Medido em 2026-10-23.
 *
 * Cada tribunal declara o host, as instâncias (slug → grau, rota e ponto do `Egresso`) e o segmento
 * do CNJ. O núcleo HTTP é o `RichFacesPje`, o mesmo do TJBA e do TRF1.
 *
 * Fora daqui, de propósito: busca por CPF/CNPJ. A relação do PJe para em 30 processos, os mais
 * antigos, sem paginar — foi o que tirou as leituras do PJe do projeto em 2026-09-14.
 *
 * reCaptcha carregado e DESLIGADO (`executarReCaptcha(){ if (false) {…} }`) nos portais medidos; se
 * religar, a busca falha em vez de afirmar ausência. Sem custo de origem.
 */
abstract class PjeLegadoPorNumeroProvider implements ConsultaProvider
{
    private const CAMPO_NUMERO = 'fPP:numProcesso-inputNumeroProcessoDecoration:numProcesso-inputNumeroProcesso';

    /** Tabelas de partes da ficha → chave do polo no registro (ids do PJe do TJBA, TJMG e TJCE). */
    private const POLOS = [
        'processoPartesPoloAtivoResumidoList' => 'ativo',
        'processoPartesPoloPassivoResumidoList' => 'passivo',
    ];

    /** @var list<array<string, mixed>> */
    private array $evidencias = [];

    /**
     * As instâncias que este portal publica, por slug.
     *
     * @return array<string, array{grau: int, contexto: string, ponto: string}>
     */
    abstract protected function instancias(): array;

    /** Chave em `consultas.providers.*` (`habilitado`, `url`, `timeout`…). */
    abstract protected function chaveConfig(): string;

    /** `J` + `TR` do CNJ, sem ponto: `813` (TJMG), `806` (TJCE). */
    abstract protected function segmento(): string;

    /** Sigla do tribunal nas mensagens. */
    abstract protected function sigla(): string;

    abstract protected function urlPadrao(): string;

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->evidencias = [];
        $instancia = $this->instancias()[$slug] ?? null;

        if ($instancia === null || ! config('consultas.providers.'.$this->chaveConfig().'.habilitado', false)) {
            return $this->resposta('fatal', "Consulta PJe {$this->sigla()} desabilitada ou slug inválido.");
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?? '';
        if (strlen($numero) !== 20 || substr($numero, 13, 3) !== $this->segmento()) {
            return $this->resposta('fatal', "O PJe do {$this->sigla()} é consultado só pelo número CNJ de um processo do {$this->sigla()}.");
        }

        if (Egresso::para($instancia['ponto'])->recusa()) {
            return $this->resposta('retry', "A saída de rede para o {$this->sigla()} está recusada pela operação.");
        }

        $busca = $this->tentar(fn () => $this->buscar($instancia, $this->mascara($numero)));
        if ($busca === null) {
            return $this->resposta('retry', "O PJe do {$this->sigla()} não respondeu à pesquisa por número. Tente novamente.");
        }
        if ($busca['total'] === 0) {
            return $this->resposta('nao_encontrado',
                "Processo não localizado no PJe do {$this->sigla()} ({$instancia['grau']}º grau).", $this->raw([]));
        }

        $processo = $busca['lista'][0];
        if ($busca['total'] !== 1 || preg_replace('/\D/', '', $processo['processo']) !== $numero) {
            return $this->resposta('retry', "O PJe do {$this->sigla()} não confirmou o número consultado. Tente novamente.");
        }

        // A ficha pagina a trilha (15 por página) em requisições próprias: mesmo limite de tentativas da busca.
        $ficha = $this->tentar(fn () => $this->comFicha($instancia, $processo));
        if ($ficha === null) {
            return $this->resposta('retry', "O PJe do {$this->sigla()} não abriu a ficha do processo. Tente novamente.");
        }

        return $this->resposta('sucesso', null, $this->raw([$ficha]));
    }

    /**
     * Uma pesquisa = sessão nova de formulário. Zero só com a tabela presente, o rótulo sem número e
     * NENHUMA mensagem: TJMG e TJCE não escrevem frase de vazio (o TRF1 escreve), e a falha do banco
     * da origem devolve a mesma tabela vazia COM mensagem.
     *
     * @param  array{grau: int, contexto: string, ponto: string}  $instancia
     * @return array{total: int, lista: list<array<string, mixed>>}
     */
    private function buscar(array $instancia, string $mascara): array
    {
        $pje = $this->pje($instancia);
        $f = $pje->formulario();
        if (! preg_match('/function executarReCaptcha\(\)\s*\{\s*if \(false\)/', $f['html'])) {
            throw new \RuntimeException("O PJe do {$this->sigla()} ligou o captcha da consulta pública.");
        }

        $campos = $f['campos'];
        $campos[self::CAMPO_NUMERO] = $mascara;
        $campos += ['AJAXREQUEST' => '_viewRoot', 'AJAX:EVENTS_COUNT' => '1', $f['botao'] => $f['botao']];

        $html = $pje->request($f['acao'], $campos);
        if (str_contains($html, 'content="redirect"')) {
            throw new \RuntimeException('A origem encerrou a sessão da pesquisa.');
        }

        $x = RichFacesPje::dom($html);
        if (RichFacesPje::semResultadoDeclarado($x)) {
            return ['total' => 0, 'lista' => []];
        }
        if (trim(RichFacesPje::mensagens($x)) !== '') {
            // Nunca o texto: a mensagem de erro da origem carrega URL com `jsessionid`.
            throw new \RuntimeException('O PJe devolveu mensagem na pesquisa.');
        }
        if (! $x->query('//table[@id="fPP:processosTable"]')->item(0) instanceof DOMElement) {
            throw new \RuntimeException('Tabela de processos ausente.');
        }

        $lista = $pje->relacao($x, $this->padraoCnj());
        $total = RichFacesPje::totalDeclarado($x, $lista);
        if (count($lista) !== $total) {
            throw new \RuntimeException('A relação do PJe não fecha com o total declarado.');
        }

        return ['total' => $total, 'lista' => $lista];
    }

    /**
     * Ficha pública da linha, numa sessão própria (a paginação RichFaces guarda estado).
     *
     * @param  array{grau: int, contexto: string, ponto: string}  $instancia
     * @param  array<string, mixed>  $processo
     * @return array<string, mixed>
     */
    protected function comFicha(array $instancia, array $processo): array
    {
        $ficha = $this->pje($instancia)->ficha($processo['url'], $processo['processo'], array_keys(self::POLOS));

        $polos = [];
        foreach (self::POLOS as $sufixo => $rotulo) {
            if (($ficha['partes_colecoes'][$sufixo] ?? []) !== []) {
                $polos[$rotulo] = implode(', ', $ficha['partes_colecoes'][$sufixo]);
            }
        }
        unset($ficha['partes_colecoes'], $processo['partes']);

        return array_merge($processo, $ficha, $polos, [
            'grau' => $instancia['grau'],
            'sistema_origem' => 'PJe',
            'identidade_confirmada' => true,
            'partes_rotulos' => array_keys($polos),
        ]);
    }

    /** @return array<string, mixed>|null */
    protected function tentar(\Closure $busca): ?array
    {
        $tentativas = max(1, min(3, (int) config('consultas.providers.'.$this->chaveConfig().'.tentativas_numero_ficha', 3)));
        for ($t = 1; $t <= $tentativas; $t++) {
            try {
                return $busca();
            } catch (\Throwable) {
                if ($t < $tentativas) {
                    usleep(1000 * $t * max(0, (int) config('consultas.providers.'.$this->chaveConfig().'.pausa_retentativa_ms', 3000)));
                }
            }
        }

        return null;
    }

    /** @param  array{grau: int, contexto: string, ponto: string}  $instancia */
    protected function pje(array $instancia): RichFacesPje
    {
        $chave = 'consultas.providers.'.$this->chaveConfig();
        // Host por grau quando o portal publica cada grau num host (TJMA `pje`/`pje2`, TJRO `pjepg`/`pjesg`).
        $base = rtrim((string) ($instancia['url'] ?? config("{$chave}.url", $this->urlPadrao())), '/');
        $ua = (string) config("{$chave}.user_agent",
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36');
        $cabecalhos = ['User-Agent' => $ua, 'Accept-Language' => 'pt-BR,pt;q=0.9'];
        $extra = $this->transporte($instancia, $base, $cabecalhos);
        $proxy = Egresso::para($instancia['ponto'], $extra['sessao'])->url();
        $cabecalhos = $extra['cabecalhos'] + $cabecalhos;

        return new RichFacesPje($base, $instancia['contexto'], new CookieJar(false, $extra['cookies']), "{$this->sigla()}: PJe {$instancia['grau']}º grau",
            fn (array $e) => $this->evidencias[] = $e,
            ['force_ip_resolve' => 'v4'] + ($proxy === null ? [] : ['proxy' => $proxy]),
            $cabecalhos,
            (int) config("{$chave}.timeout", 60),
            // Queda de conexão no meio da paginação (TJCE, 2026-10-23): repete a página, não a ficha.
            tentativasTransporte: 3,
            pausaTransporteMs: (int) config("{$chave}.pausa_retentativa_ms", 3000),
            // Portal que corta o TLS em rajada (TJCE): espaçamento medido, por portal, entre requisições.
            pausaEntreRequisicoesMs: (int) config("{$chave}.pausa_entre_requisicoes_ms", 0),
            transporte: $this->transporteNavegador($instancia));
    }

    /**
     * Quem leva as requisições quando o HTTP direto não alcança a origem (Akamai do TRF3, que só deixa
     * passar navegador). Padrão: nulo, HTTP direto.
     *
     * @param  array{grau: int, contexto: string, ponto: string}  $instancia
     * @return (\Closure(string, ?array<string, mixed>): ?array{http: int, corpo: string})|null
     */
    protected function transporteNavegador(array $instancia): ?\Closure
    {
        return null;
    }

    /**
     * Sessão de egresso, cabeçalhos e cookies extras da instância — portal atrás de borda que exige
     * passaporte (AWS WAF do TJPE) sobrescreve. Padrão: nada.
     *
     * @param  array{grau: int, contexto: string, ponto: string}  $instancia
     * @param  array<string, string>  $cabecalhos
     * @return array{sessao: string, cabecalhos: array<string, string>, cookies: list<array<string, mixed>>}
     */
    protected function transporte(array $instancia, string $base, array $cabecalhos): array
    {
        return ['sessao' => '', 'cabecalhos' => [], 'cookies' => []];
    }

    protected function padraoCnj(): string
    {
        $s = $this->segmento();

        return '/\d{7}-\d{2}\.\d{4}\.'.$s[0].'\.'.substr($s, 1).'\.\d{4}/';
    }

    private function mascara(string $numero): string
    {
        $s = $this->segmento();

        return substr($numero, 0, 7).'-'.substr($numero, 7, 2).'.'.substr($numero, 9, 4).'.'.$s[0].'.'.substr($s, 1).'.'.substr($numero, 16, 4);
    }

    /**
     * @param  list<array<string, mixed>>  $processos
     * @return array<string, mixed>
     */
    private function raw(array $processos): array
    {
        return ['data' => [[
            'processos' => $processos, 'pagina_atual' => 1, 'paginas' => 1,
            'total_encontrado' => count($processos), 'fichas_truncadas' => 0,
        ]]];
    }

    protected function resposta(string $status, ?string $mensagem, array $raw = []): RespostaProvider
    {
        return new RespostaProvider($status, 200, $raw, $mensagem, billable: false, price: 0.0, paginas: $this->evidencias,
            origemRespondeu: in_array($status, ['sucesso', 'nao_encontrado'], true) ? true : null);
    }
}
