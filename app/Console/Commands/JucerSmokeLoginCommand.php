<?php

namespace App\Console\Commands;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Jucer\JucerLoginService;
use App\Services\Rpa\RpaClient;
use App\Support\Egresso\Egresso;
use Illuminate\Console\Command;

/**
 * Prova o login na JUCER (Empresa Fácil de RO) pelo gov.br com certificado A1.
 *
 * 🔴 **Não protocola nada e não gasta emolumento.** Entra, confere que a sessão nasceu e sai. O
 * emolumento da JUCER é caro (R$ 76,04 a certidão simplificada) e mora atrás de outra trava
 * (`RPA_JUCER_PERMITIR_PROTOCOLO`).
 *
 * O que CUSTA aqui é a classificação do captcha: ~US$ 0,006 (≈ R$ 0,033) por RODADA no 2Captcha,
 * dinheiro nosso, fora do ledger do cliente. As medições viram 2 rodadas por login.
 *
 * Três coisas precisam estar de pé, e o comando recusa antes de gastar se faltar alguma:
 *
 * 1. o proxy BR ligado (`RPA_PROXY_*`) — a origem barra IP estrangeiro;
 * 2. a chave do 2Captcha, que classifica os ladrilhos;
 * 3. o A1 no banco NSS do contêiner, que o boot monta sozinho (`certificadoA1: true` na saúde).
 *
 * Contrato e armadilhas: docs/provedores/jucer/junta-comercial-ro.md
 */
class JucerSmokeLoginCommand extends Command
{
    protected $signature = 'jucer:smoke-login
        {--manter : não descarta a sessão ao final (para encadear a próxima medição)}
        {--cpf= : preenche o CPF antes de clicar no certificado (o titular da conta gov.br do A1)}
        {--sonda-cpf= : 🔬 diagnóstico — vence o captcha e envia pelo caminho do CPF, não pelo certificado. Separa "token recusado" de "certificado recusado". Use um CPF DESCARTÁVEL, nunca o do .env}';

    protected $description = 'Entra na JUCER pelo gov.br com o certificado A1, vencendo o hCaptcha na própria aba. Não protocola nada.';

    public function handle(RpaClient $rpa, TwoCaptcha $captcha, JucerLoginService $login): int
    {
        // Exige a saída BR (Oracle) ligada — ponto `jucer_smoke` em App\Support\Egresso.
        if (Egresso::para('jucer_smoke')->tipo !== 'oracle') {
            $this->error('RPA_PROXY_* não está configurado. Sem saída de rede no Brasil este login não passa.');

            return self::FAILURE;
        }

        if (! $captcha->configurado()) {
            $this->error('TWOCAPTCHA_KEY ausente — é ela que classifica os ladrilhos do desafio.');

            return self::FAILURE;
        }

        if ($cpf = (string) $this->option('sonda-cpf')) {
            return $this->sonda($login, $cpf);
        }

        $cpfTitular = preg_replace('/\D/', '', (string) $this->option('cpf')) ?: null;

        $this->line('entrando (abrir → desafio → classificar → responder → certificado A1)…');
        $this->line('⚠️  cada rodada de captcha custa ~R$ 0,033 do nosso bolso');

        if ($cpfTitular) {
            $this->line('   CPF do titular será preenchido antes do clique no certificado');
        }

        $r = $login->entrar('login-certificate', $cpfTitular);

        if (! $r['ok']) {
            $this->error('login recusado: '.$r['erro']);
            $this->line("   rodadas de captcha gastas: {$r['rodadas']}");

            return self::FAILURE;
        }

        $this->info('✅ sessão autenticada em '.($r['url'] ?: '(url não informada)'));
        $this->line("   rodadas de captcha: {$r['rodadas']} (~R$ ".number_format($r['rodadas'] * 0.033, 3, ',', '.').')');

        if (! $this->option('manter')) {
            $rpa->jucerLoginDescartar($r['sessao']);
            $this->line('   sessão descartada (use --manter para encadear a próxima etapa)');
        } else {
            $this->line("   sessão {$r['sessao']} MANTIDA — ela morre sozinha em 5 min");
        }

        return self::SUCCESS;
    }

    /**
     * 🔬 Diagnóstico: o mesmo token, pelo caminho do CPF.
     *
     * Se a tela pedir senha ou disser que o CPF não existe, o TOKEN está bom e quem trava é o
     * certificado. Se voltar `ERL0000900`, é o token — e mexer no certificado seria caçar o bug
     * errado.
     */
    private function sonda(JucerLoginService $login, string $cpf): int
    {
        $this->warn('🔬 modo diagnóstico: entra pelo CPF, NÃO pelo certificado');
        $this->line('   serve para separar "o gov.br recusou o captcha" de "recusou o certificado"');

        $r = $login->sondarPeloCpf($cpf);

        $this->line("   rodadas de captcha: {$r['rodadas']}");
        $this->line('   URL final: '.mb_substr((string) $r['url'], 0, 120));

        if ($r['ok']) {
            $this->info('✅ o captcha PASSOU pelo caminho do CPF — se o certificado falhar, é dele o problema');

            return self::SUCCESS;
        }

        $this->warn('⚠️  '.$r['erro']);

        // `ERL0000900` é "Captcha inválido" na tela do CPF. Se ele aparece aqui, o token não está
        // sendo aceito e mexer no certificado seria caçar o bug errado.
        if (str_contains((string) $r['erro'], 'ERL0000900')) {
            $this->error('o TOKEN é que não está sendo aceito — o certificado não é o problema');
        }

        return self::FAILURE;
    }
}
