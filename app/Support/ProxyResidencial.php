<?php

namespace App\Support;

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
}
