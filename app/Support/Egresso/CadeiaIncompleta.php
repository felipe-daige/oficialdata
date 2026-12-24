<?php

namespace App\Support\Egresso;

/**
 * Origens que NÃO servem o emissor da própria folha, e o intermediário que falta em cada uma.
 *
 * 🔴 **A falha é da origem, não do nosso bundle** — medido em 31/10/2026 e registrado em
 * `docs/provedores/sefaz-estaduais/portais-uf.md`. Quem tem de mandar o intermediário é o servidor;
 * o AP serve a folha mais CINCO certificados e nenhum deles encadeia, e o MA serve só a folha.
 * Nenhum bundle de cliente resolve isso por si: é preciso ter o elo em mão.
 *
 * 🔴 **Isto NÃO é exceção de confiança, e a diferença é o ponto todo.** O intermediário vem do
 * campo AIA do próprio certificado da origem, e cada um é emitido por uma raiz que já está no
 * bundle do sistema (`GlobalSign Root R46`, `GlobalSign Root CA - R3`). A verificação segue
 * ESTRITA (`ssl_verify_result = 0` nas duas medições). **Nunca trocar isto por
 * `verify => false`:** ali o ganho de uma UF viraria um canal sem autenticação de servidor, e a
 * origem que a gente pensa estar falando com não é necessariamente a que responde.
 *
 * Atualizar um `.pem` daqui quando a origem trocar de CA: o sintoma é o mesmo
 * `unable to get local issuer certificate`, e o AIA da folha nova diz onde buscar.
 */
final class CadeiaIncompleta
{
    /** Origem → arquivo do intermediário que ela deixa de servir. */
    private const FALTANTES = [
        'sefaz_ma' => 'globalsign-gcc-r3-dv-tls-ca-2020.pem',
        'sefaz_ap' => 'soluti-v2-gr46-ov-tls-ca-2025.pem',
        // Prescon (Itapecerica da Serra, situação fiscal do imóvel): serve só a folha, medido em 07/12/2026.
        'prescon' => 'globalsign-gcc-r6-alphassl-ca-2025.pem',
        'funai' => 'sectigo-public-server-authentication-ca-ov-r36.pem',
    ];

    /**
     * O caminho de um bundle = CAs do sistema + o intermediário que a origem não manda, pronto
     * para `withOptions(['verify' => $caminho])`.
     *
     * Devolve `null` quando não há remendo para a origem ou quando o bundle do sistema não está
     * onde se espera — e aí o chamador fala com a origem com a verificação PADRÃO, que é o certo:
     * melhor a consulta falhar por cadeia incompleta do que seguir sem verificar ninguém.
     */
    public static function bundle(string $origem): ?string
    {
        if (! isset(self::FALTANTES[$origem])) {
            return null;
        }

        $intermediario = __DIR__.'/cadeias/'.self::FALTANTES[$origem];

        if (! is_readable($intermediario) || ($sistema = self::bundleDoSistema()) === null) {
            return null;
        }

        $destino = sys_get_temp_dir().'/cadeia-'.$origem.'-'
            .substr(hash('sha256', $sistema.'|'.filemtime($intermediario)), 0, 12).'.pem';

        // Montado uma vez por processo e reaproveitado: concatenar ~150 certificados a cada
        // consulta é desperdício, e o nome carrega o estado das partes.
        if (is_readable($destino) && filesize($destino) > 0) {
            return $destino;
        }

        $conteudo = file_get_contents($sistema).PHP_EOL.file_get_contents($intermediario).PHP_EOL;

        // Escrita atômica: processo concorrente que leia um arquivo pela metade perde a verificação
        // inteira, e o sintoma seria uma falha de TLS intermitente e inexplicável.
        $temporario = $destino.'.'.getmypid().'.tmp';

        if (file_put_contents($temporario, $conteudo) === false || ! rename($temporario, $destino)) {
            @unlink($temporario);

            return null;
        }

        return $destino;
    }

    /** O bundle de CAs do sistema, onde o PHP ou a distribuição o deixaram. */
    private static function bundleDoSistema(): ?string
    {
        foreach ([
            ini_get('curl.cainfo'),
            ini_get('openssl.cafile'),
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
        ] as $caminho) {
            if (is_string($caminho) && $caminho !== '' && is_readable($caminho) && ! is_dir($caminho)) {
                return $caminho;
            }
        }

        return null;
    }
}
