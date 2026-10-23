<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\PjeLegado\RichFacesPje;
use App\Support\Egresso\Egresso;
use DOMElement;
use GuzzleHttp\Cookie\CookieJar;

/**
 * TJMG pela consulta pública do PJe 1.x — SÓ por número, SÓ 1º grau. Medido em 2026-10-23.
 *
 * O TJMG está migrando o PJe para o eproc com o MESMO número (`5…`), comarca a comarca. Enquanto o
 * processo não migra, ele só existe aqui: o eproc responde `retry` por número e o monitoramento
 * mostrava "o tribunal não respondeu" para sempre (três processos da conta do Brasil Salomão, desde
 * 21/09). Quem decide entre os dois é o `TribunalRouter`, pelo número e por `extras.migrado_para`.
 *
 * Fora daqui, de propósito: busca por CPF/CNPJ. A relação do PJe para em 30 processos, os mais
 * antigos, sem paginar — foi o que tirou as leituras do PJe do projeto em 2026-09-14.
 *
 * reCaptcha carregado e DESLIGADO (`executarReCaptcha(){ if (false) {…} }`); se religar, a busca
 * falha em vez de afirmar ausência. Sem custo de origem. Contrato: docs/provedores/tjmg/pje.md.
 */
class TjmgPjeProvider implements ConsultaProvider
{
    /** Ponto do `Egresso`: a chave da fonte. Sem declaração própria, sai direto. */
    private const PONTO = 'tjmg_pje_processos';

    private const CNJ = '/\d{7}-\d{2}\.\d{4}\.8\.13\.\d{4}/';

    private const CAMPO_NUMERO = 'fPP:numProcesso-inputNumeroProcessoDecoration:numProcesso-inputNumeroProcesso';

    /** Tabelas de partes da ficha → chave do polo no registro (mesmos ids do PJe do TJBA). */
    private const POLOS = [
        'processoPartesPoloAtivoResumidoList' => 'ativo',
        'processoPartesPoloPassivoResumidoList' => 'passivo',
    ];

    /** @var list<array<string, mixed>> */
    private array $evidencias = [];

    public function nome(): string
    {
        return 'tjmg_pje';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->evidencias = [];

        if ($slug !== 'tjmg-pje/primeiro-grau' || ! config('consultas.providers.tjmg_pje.habilitado', false)) {
            return $this->resposta('fatal', 'Consulta PJe TJMG desabilitada ou slug inválido.');
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?? '';
        if (strlen($numero) !== 20 || substr($numero, 13, 3) !== '813') {
            return $this->resposta('fatal', 'O PJe do TJMG é consultado só pelo número CNJ de um processo do TJMG.');
        }

        if (Egresso::para(self::PONTO)->recusa()) {
            return $this->resposta('retry', 'A saída de rede para o TJMG está recusada pela operação.');
        }

        $mascara = substr($numero, 0, 7).'-'.substr($numero, 7, 2).'.'.substr($numero, 9, 4).'.8.13.'.substr($numero, 16, 4);

        $busca = $this->tentar(fn () => $this->buscar($mascara));
        if ($busca === null) {
            return $this->resposta('retry', 'O PJe do TJMG não respondeu à pesquisa por número. Tente novamente.');
        }
        if ($busca['total'] === 0) {
            return $this->resposta('nao_encontrado', 'Processo não localizado no PJe do TJMG (1º grau).', $this->raw([]));
        }

        $processo = $busca['lista'][0];
        if ($busca['total'] !== 1 || preg_replace('/\D/', '', $processo['processo']) !== $numero) {
            return $this->resposta('retry', 'O PJe do TJMG não confirmou o número consultado. Tente novamente.');
        }

        // A ficha pagina a trilha (15 por página) em requisições próprias: três tentativas, como a busca.
        $ficha = $this->tentar(fn () => $this->comFicha($processo));
        if ($ficha === null) {
            return $this->resposta('retry', 'O PJe do TJMG não abriu a ficha do processo. Tente novamente.');
        }

        return $this->resposta('sucesso', null, $this->raw([$ficha]));
    }

    /**
     * Uma pesquisa = sessão nova de formulário. Zero só com a tabela presente, o rótulo sem número e
     * NENHUMA mensagem: o TJMG não escreve frase de vazio (o TRF1 escreve), e a falha do banco da
     * origem devolve a mesma tabela vazia COM mensagem.
     *
     * @return array{total: int, lista: list<array<string, mixed>>}
     */
    private function buscar(string $mascara): array
    {
        $pje = $this->pje();
        $f = $pje->formulario();
        if (! preg_match('/function executarReCaptcha\(\)\s*\{\s*if \(false\)/', $f['html'])) {
            throw new \RuntimeException('O PJe do TJMG ligou o captcha da consulta pública.');
        }

        $campos = $f['campos'];
        $campos[self::CAMPO_NUMERO] = $mascara;
        $campos += ['AJAXREQUEST' => '_viewRoot', 'AJAX:EVENTS_COUNT' => '1', $f['botao'] => $f['botao']];

        $html = $pje->request($f['acao'], $campos);
        if (str_contains($html, 'content="redirect"')) {
            throw new \RuntimeException('A origem encerrou a sessão da pesquisa.');
        }

        $x = RichFacesPje::dom($html);
        if (trim(RichFacesPje::mensagens($x)) !== '') {
            // Nunca o texto: a mensagem de erro da origem carrega URL com `jsessionid`.
            throw new \RuntimeException('O PJe do TJMG devolveu mensagem na pesquisa.');
        }
        if (! $x->query('//table[@id="fPP:processosTable"]')->item(0) instanceof DOMElement) {
            throw new \RuntimeException('Tabela de processos ausente.');
        }

        $lista = $pje->relacao($x, self::CNJ);
        $total = RichFacesPje::totalDeclarado($x, $lista);
        if (count($lista) !== $total) {
            throw new \RuntimeException('A relação do PJe do TJMG não fecha com o total declarado.');
        }

        return ['total' => $total, 'lista' => $lista];
    }

    /**
     * Ficha pública da linha, numa sessão própria (a paginação RichFaces guarda estado).
     *
     * @param  array<string, mixed>  $processo
     * @return array<string, mixed>
     */
    private function comFicha(array $processo): array
    {
        $ficha = $this->pje()->ficha($processo['url'], $processo['processo'], array_keys(self::POLOS));

        $polos = [];
        foreach (self::POLOS as $sufixo => $rotulo) {
            if (($ficha['partes_colecoes'][$sufixo] ?? []) !== []) {
                $polos[$rotulo] = implode(', ', $ficha['partes_colecoes'][$sufixo]);
            }
        }
        unset($ficha['partes_colecoes'], $processo['partes']);

        return array_merge($processo, $ficha, $polos, [
            'grau' => 1,
            'sistema_origem' => 'PJe',
            'identidade_confirmada' => true,
            'partes_rotulos' => array_keys($polos),
        ]);
    }

    /** @return array<string, mixed>|null */
    private function tentar(\Closure $busca): ?array
    {
        for ($t = 1; $t <= 3; $t++) {
            try {
                return $busca();
            } catch (\Throwable) {
                if ($t < 3) {
                    usleep(1000 * $t * max(0, (int) config('consultas.providers.tjmg_pje.pausa_retentativa_ms', 3000)));
                }
            }
        }

        return null;
    }

    private function pje(): RichFacesPje
    {
        $base = rtrim((string) config('consultas.providers.tjmg_pje.url', 'https://pje-consulta-publica.tjmg.jus.br'), '/');
        $proxy = Egresso::para(self::PONTO)->url();

        return new RichFacesPje($base, '/pje', new CookieJar, 'TJMG — PJe 1º grau',
            fn (array $e) => $this->evidencias[] = $e,
            ['force_ip_resolve' => 'v4'] + ($proxy === null ? [] : ['proxy' => $proxy]),
            ['User-Agent' => (string) config('consultas.providers.tjmg_pje.user_agent',
                'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36'),
                'Accept-Language' => 'pt-BR,pt;q=0.9'],
            (int) config('consultas.providers.tjmg_pje.timeout', 60));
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

    private function resposta(string $status, ?string $mensagem, array $raw = []): RespostaProvider
    {
        return new RespostaProvider($status, 200, $raw, $mensagem, billable: false, price: 0.0, paginas: $this->evidencias,
            origemRespondeu: in_array($status, ['sucesso', 'nao_encontrado'], true) ? true : null);
    }
}
