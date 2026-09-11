<?php

namespace App\Console\Commands;

use App\Services\Consultas\PortalTransparencia\ComprovanteOficialCgu;
use App\Services\Consultas\PortalTransparencia\PortalSancaoLocalizador;
use App\Services\Consultas\PortalTransparencia\PortalWafToken;
use Illuminate\Console\Command;

/**
 * Recon do comprovante OFICIAL das fontes da CGU: acha a página de detalhe da sanção no Portal da
 * Transparência e a imprime pelo contêiner de RPA, sem tocar em saldo, lote nem banco.
 *
 * 🔴 **Gasta dinheiro de verdade — pouco, mas gasta.** Cada token de AWS WAF custa ~US$ 0,002 no
 * CapSolver. Não é chamada de provedor de consulta (a CGU é gratuita), então nada entra em
 * `provedor_custos`; ainda assim, rodar em laço queima crédito de captcha.
 *
 * O `documento` serve só à CONFERÊNCIA local (o portal é pesquisado pelo NOME; o CPF do alvo nunca
 * sai daqui). É ele que casa contra o CPF mascarado que a origem publica — os 6 dígitos do miolo.
 *
 *   php artisan portal-transparencia:comprovante ceaf "MARIA DE FATIMA PEREIRA" 00043515100
 */
class PortalComprovanteSmokeCommand extends Command
{
    protected $signature = 'portal-transparencia:comprovante'
        .' {cadastro : ceis|cnep|ceaf|leniencia|cepim}'
        .' {nome : nome do sancionado, como a API da CGU o publica}'
        .' {documento : CPF/CNPJ do alvo, só dígitos — usado só para casar com a máscara da origem}'
        .' {--so-localizar : para na URL de detalhe, sem acionar o contêiner de RPA}';

    protected $description = 'Recon: localiza e imprime a página de detalhe da sanção no Portal da Transparência.';

    public function handle(
        PortalSancaoLocalizador $localizador,
        PortalWafToken $waf,
        ComprovanteOficialCgu $comprovante,
    ): int {
        $cadastro = (string) $this->argument('cadastro');
        $nome = (string) $this->argument('nome');
        $doc = preg_replace('/\D/', '', (string) $this->argument('documento'));

        if (! array_key_exists($cadastro, PortalSancaoLocalizador::CADASTRO)) {
            $this->error('cadastro desconhecido: '.$cadastro.' (use '.implode('|', array_keys(PortalSancaoLocalizador::CADASTRO)).')');

            return self::FAILURE;
        }

        if (! config('consultas.providers.portal_transparencia.comprovante_oficial', false)) {
            $this->warn('PORTAL_TRANSPARENCIA_COMPROVANTE_OFICIAL está desligado — ligue no .env (e config:cache) para rodar.');

            return self::FAILURE;
        }

        $this->warn('Recon: NÃO cobra saldo, NÃO persiste. Resolve 1 token de AWS WAF no CapSolver (~US$ 0,002).');

        $t0 = microtime(true);
        $token = $waf->token();
        $this->line(sprintf('token WAF: %s (%.1fs)', $token === null ? 'FALHOU' : 'ok', microtime(true) - $t0));

        if ($token === null) {
            return self::FAILURE;
        }

        // 🔴 A localização só roda no `--so-localizar`. Cada busca gasta uma requisição do
        // orçamento do token do WAF, e o caminho de produção (`paraSancao`) já a faz — localizar
        // aqui "para mostrar" queimava o token e deixava a impressão sem cookie válido.
        if ($this->option('so-localizar')) {
            $t1 = microtime(true);
            $url = $localizador->detalhe($cadastro, $nome, $doc);
            $this->line(sprintf('detalhe: %s (%.1fs)', $url ?? 'NÃO ENCONTRADO', microtime(true) - $t1));

            return $url === null ? self::FAILURE : self::SUCCESS;
        }

        $t2 = microtime(true);
        $arquivo = $comprovante->paraSancao($cadastro, [$nome], $doc, $cadastro.'-smoke');
        $this->line(sprintf('impressão: %s (%.1fs)', $arquivo ?? 'FALHOU', microtime(true) - $t2));

        if ($arquivo === null) {
            $this->warn('Sem comprovante: ou o portal não tem o par (nome, miolo do CPF), ou o WAF barrou duas vezes.');

            return self::FAILURE;
        }

        $absoluto = storage_path('app/'.$arquivo);
        $this->info(sprintf('PDF: %s (%d bytes)', $absoluto, is_file($absoluto) ? filesize($absoluto) : 0));

        return self::SUCCESS;
    }
}
