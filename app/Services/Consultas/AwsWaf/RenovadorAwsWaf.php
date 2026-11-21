<?php

namespace App\Services\Consultas\AwsWaf;

use App\Services\Consultas\Providers\PjeConsultaApiProvider;
use App\Services\Rpa\RpaClient;
use App\Support\Egresso\Egresso;
use Illuminate\Support\Facades\Http;

/**
 * Obtém o passaporte do AWS WAF de um portal: escolhe a sessão residencial → o Chrome honesto do nó
 * `rpa-tjes` abre a página nela e devolve o token → confere que a API aceita o par → devolve.
 *
 * O passo de conferência existe pela mesma razão do `RenovadorAnubis`: só guarda o que a origem
 * aceitou. Um token que nasceu num IP e é usado noutro leva `403` — e sem a prova o passaporte
 * envenenado ficaria 20 min no cache derrubando toda consulta do tribunal.
 *
 * Custo: um Chrome por ~10 s e ~0,6 MB de proxy residencial por renovação; nenhum captcha pago.
 */
class RenovadorAwsWaf
{
    public function __construct(private readonly RpaClient $rpa = new RpaClient) {}

    /**
     * @return array{token: string, sessao: string}
     *
     * @throws AwsWafFalhou
     */
    public function renovar(string $portal): array
    {
        $base = rtrim((string) config("consultas.providers.pje_consulta_api.portais.{$portal}.url", ''), '/');

        if ($base === '') {
            throw new AwsWafFalhou("Portal {$portal} sem URL configurada.", 'FORMA_INESPERADA', false);
        }

        // Sufixo `session-<id>` do IPRoyal — o nó usa o MESMO, então o IP do Chrome é o do Laravel.
        $sessao = 'waf'.bin2hex(random_bytes(5));
        $r = $this->rpa->awsWafToken($base.'/consultaprocessual/', $sessao);

        if (($r['estado'] ?? null) !== 'SUCESSO' || ($r['token'] ?? '') === '') {
            $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');

            throw new AwsWafFalhou((string) ($r['mensagem'] ?? 'O nó não devolveu o token do AWS WAF.'), $codigo, $codigo !== 'CAPTCHA_VISIVEL');
        }

        $token = (string) $r['token'];
        $prova = Egresso::para($portal.'_pje_consulta_api_primeiro_grau', $sessao)->aplicar(
            Http::timeout(30)->withHeaders(PjeConsultaApiProvider::cabecalhosDeNavegador() + [
                'User-Agent' => (string) config('consultas.providers.pje_consulta_api.user_agent'),
                'Accept-Language' => PjeConsultaApiProvider::ACCEPT_LANGUAGE,
                'Referer' => $base.'/consultaprocessual/',
                'X-Grau-Instancia' => '1',
                'Cookie' => 'aws-waf-token='.$token,
            ]),
        );

        try {
            $status = $prova->get($base.'/pje-consulta-api/api/propriedades')->status();
        } catch (\Throwable $e) {
            throw new AwsWafFalhou('A conferência do token do AWS WAF não respondeu: '.$e->getMessage(), 'TIMEOUT');
        }

        if ($status !== 200) {
            throw new AwsWafFalhou("A API recusou o token do AWS WAF recém-tirado (HTTP {$status}).", 'DESAFIO_ANTIBOT');
        }

        return ['token' => $token, 'sessao' => $sessao];
    }

}
