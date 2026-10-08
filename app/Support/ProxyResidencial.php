<?php

namespace App\Support;

use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

/**
 * A saída residencial brasileira, montada num lugar só.
 *
 * 🔴 **O IPRoyal não usa querystring: país, sessão e validade são SUFIXOS DA SENHA**
 * (`<senha>_country-br_session-<id>_lifetime-30m`). Mandar como parâmetro de URL não dá erro — dá
 * uma saída em outro país, que a origem recusa igual. Foi por isso que esta montagem virou peça
 * única: cada consumidor que a reescrevesse teria a mesma chance de errar em silêncio.
 *
 * 🔴 **Por que a CNDT passou a precisar disto em 2026-09-06.** A VPS saiu da Alemanha para São
 * Paulo, e o roteiro da migração previa o contrário — IP brasileiro dispensando o proxy. Na CNDT
 * deu o inverso: medido no corte, `cndt-certidao.tst.jus.br` responde `200` ao IP alemão e dá
 * **5/5 timeouts** ao IP do datacenter novo (os demais hosts do TST devolvem `403` para ele). Pelo
 * proxy residencial, `200` em 2,3 s. O bloqueio é do IP/ASN de saída, não da rota nem do país.
 *
 * A sessão pegajosa importa para quem faz mais de uma chamada por consulta: nó novo no meio do
 * fluxo é token emitido num IP e gasto em outro.
 */
class ProxyResidencial
{
    /** A saída recusou porque o tráfego pré-pago acabou. Recarregar é a única ação que resolve. */
    public const RECUSA_SEM_SALDO = 'EGRESSO_SEM_SALDO';

    /**
     * A URL de proxy pronta para `withOptions(['proxy' => ...])`, ou `null` quando a saída está
     * desligada ou sem credencial — o chamador então fala direto com a origem.
     *
     * @param  string  $sessao  identificador da sessão pegajosa; vazio deixa o provedor sortear nó a cada chamada
     */
    public static function url(string $sessao = ''): ?string
    {
        if (! config('rpa.proxy_residencial.ativo')) {
            return null;
        }

        $host = (string) config('rpa.proxy_residencial.host');
        $porta = (int) config('rpa.proxy_residencial.porta');

        if ($host === '' || $porta === 0) {
            return null;
        }

        $senha = (string) config('rpa.proxy_residencial.senha');
        $sessao = trim($sessao);

        foreach ([
            config('rpa.proxy_residencial.pais'),
            $sessao !== '' ? 'session-'.$sessao : '',
            config('rpa.proxy_residencial.sessao_ttl'),
        ] as $sufixo) {
            if (($sufixo = trim((string) $sufixo)) !== '') {
                $senha .= '_'.$sufixo;
            }
        }

        $usuario = rawurlencode((string) config('rpa.proxy_residencial.usuario'));
        $credencial = $usuario !== '' ? $usuario.':'.rawurlencode($senha).'@' : '';

        return sprintf('%s://%s%s:%d', config('rpa.proxy_residencial.tipo', 'http'), $credencial, $host, $porta);
    }

    /**
     * Os mesmos dados da saída, mas em CAMPOS separados — para quem não consome uma URL de proxy e
     * sim `proxyAddress`/`proxyLogin`/`proxyPassword` (o CapSolver resolvendo captcha de score por
     * IP residencial). A senha SAI JÁ com os sufixos (país, sessão, validade), pela mesma razão de
     * a montagem viver aqui: sufixo esquecido é saída noutro país que a origem recusa em silêncio.
     *
     * @return array{tipo: string, host: string, porta: int, usuario: string, senha: string}|null
     */
    public static function campos(string $sessao = ''): ?array
    {
        if (! config('rpa.proxy_residencial.ativo')) {
            return null;
        }

        $host = (string) config('rpa.proxy_residencial.host');
        $porta = (int) config('rpa.proxy_residencial.porta');

        if ($host === '' || $porta === 0) {
            return null;
        }

        $senha = (string) config('rpa.proxy_residencial.senha');
        $sessao = trim($sessao);

        foreach ([
            config('rpa.proxy_residencial.pais'),
            $sessao !== '' ? 'session-'.$sessao : '',
            config('rpa.proxy_residencial.sessao_ttl'),
        ] as $sufixo) {
            if (($sufixo = trim((string) $sufixo)) !== '') {
                $senha .= '_'.$sufixo;
            }
        }

        return [
            'tipo' => (string) config('rpa.proxy_residencial.tipo', 'http'),
            'host' => $host,
            'porta' => $porta,
            'usuario' => (string) config('rpa.proxy_residencial.usuario'),
            'senha' => $senha,
        ];
    }

    /**
     * A saída recusou por conta PRÓPRIA? Devolve o código da recusa, ou `null` quando quem
     * respondeu foi a origem.
     *
     * 🔴 **Esta distinção é a diferença entre duas ações opostas.** Um `402` do IPRoyal é a NOSSA
     * conta de tráfego no zero — se resolve recarregando, e nenhum nó, nenhuma espera e nenhum
     * deploy muda isso. Um `402` vindo da ORIGEM seria dela. Enquanto as duas chegavam como
     * `ORIGEM_INALCANCAVEL`, 19 h de saída morta (2026-09-18) apareceram como "o TST não responde",
     * e o operador foi mandado conferir um portal intacto — ver `docs/provedores/tst/cndt-tst.md` §4.6.
     *
     * Quem assina a recusa é o cabeçalho `X-Response-Origin: proxy-server`, que o IPRoyal põe na
     * resposta dele e a origem não tem como forjar do outro lado do túnel. Sem ele, o status é da
     * origem e não se conclui nada sobre a nossa conta.
     */
    public static function recusaPropria(Response|RequestException|null $resposta): ?string
    {
        // 🔴 As duas formas são o MESMO evento. Em HTTP puro o proxy responde e vira `Response`; em
        // HTTPS ele recusa o `CONNECT` e o Laravel embrulha em `RequestException` — que NÃO é
        // `ConnectionException`, e por isso escapava do laço de retry do `CndtOrigem::get()`.
        // Quem consome não deve precisar saber de qual lado do túnel a falha veio.
        $resposta = $resposta instanceof RequestException ? $resposta->response : $resposta;

        if ($resposta === null || $resposta->header('X-Response-Origin') !== 'proxy-server') {
            return null;
        }

        return $resposta->status() === 402 ? self::RECUSA_SEM_SALDO : null;
    }

    /**
     * As chaves de fonte que dependem desta saída, DERIVADAS do config.
     *
     * 🔴 **Derivado, nunca escrito à mão.** O flag `via_proxy_residencial` é medido por tribunal e
     * por grau — o par TRIBUNAL × IP DE SAÍDA, como diz o comentário em `config/consultas.php` — e
     * muda de lado sem aviso. Uma segunda lista divergiria no primeiro tribunal que mudasse, e o
     * corte conjunto passaria a cobrir quem não precisa ou a deixar de fora quem precisa. Um teste
     * confere cada chave derivada contra o `FonteRegistry`, então portal novo sem fonte
     * correspondente quebra a suíte em vez de virar corte inócuo em produção.
     *
     * @return list<string> ordenada, para o corte e o log serem estáveis entre corridas
     */
    public static function fontesDependentes(): array
    {
        $fontes = [];

        if (config('rpa.cndt.via_proxy_residencial')) {
            $fontes[] = 'cndt';
        }

        foreach ((array) config('consultas.providers.eproc.portais', []) as $tribunal => $graus) {
            foreach ((array) $graus as $grau => $portal) {
                if (is_array($portal) && ($portal['via_proxy_residencial'] ?? false)) {
                    $fontes[] = $tribunal.'_eproc_'.str_replace('-', '_', (string) $grau);
                }
            }
        }

        // O flag do PJe é por TRIBUNAL (a config não separa grau ali), e os dois graus saem pelo
        // mesmo endereço — então os dois caem juntos.
        // Default `true`, igual ao `PjeConsultaApiProvider`: portal sem o flag SAI pelo residencial.
        foreach ((array) config('consultas.providers.pje_consulta_api.portais', []) as $trt => $portal) {
            if (is_array($portal) && ($portal['via_proxy_residencial'] ?? true)) {
                $fontes[] = $trt.'_pje_consulta_api_primeiro_grau';
                $fontes[] = $trt.'_pje_consulta_api_segundo_grau';
            }
        }

        // Projudi (TJPR, TJGO): residencial obrigatório declarado no App\Support\Egresso\Catalogo, sem flag
        // de config — ficava fora do corte e falhava um a um (furo 2 da §1.1, 2026-09-28).
        foreach (array_keys(app(\App\Services\Consultas\FonteRegistry::class)->todas()) as $chave) {
            $d = \App\Support\Egresso\Catalogo::declaracao((string) $chave);
            if ($d->grupo === 'projudi' && in_array('residencial', $d->cadeia, true)) {
                $fontes[] = (string) $chave;
            }
        }

        $fontes = array_values(array_unique($fontes));
        sort($fontes);

        return $fontes;
    }
}
