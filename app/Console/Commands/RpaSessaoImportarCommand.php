<?php

namespace App\Console\Commands;

use App\Services\Rpa\EstadoLeitura;
use App\Services\Rpa\RpaClient;
use Illuminate\Console\Command;

/**
 * Importa para o robô a sessão que um HUMANO abriu num navegador de verdade.
 *
 * 🔴 Por que isto existe, medido em 2026-08-19 no `get_user_permissions` da API do PNB: com
 * `autenticacaoVia: "EmailSenha"` o perfil recebe 12 permissões em `pnb` — saldo, listagem,
 * resultado, pagamento — e **nenhuma de criar pesquisa**. Não é a tela escondendo o botão: o
 * servidor não concede. Protocolar exige certificado digital, IDRC, gov.br ou e-Not, e o gov.br
 * está fechado para automação (o hCaptcha desafia na etapa do CPF).
 *
 * Então o humano loga **uma vez** e entrega a sessão ao robô. Depois disso ela se sustenta sozinha:
 * a janela é de 4 h e ROLANTE, e `rpa:sessao-manter` a empurra de 90 em 90 min.
 *
 * O cookie é lido de STDIN ou de um arquivo, nunca de argumento de linha de comando — argumento
 * fica no `ps` e no histórico do shell, e este cookie É a sessão autenticada.
 */
class RpaSessaoImportarCommand extends Command
{
    protected $signature = 'rpa:sessao-importar
                            {--arquivo= : caminho de um arquivo contendo o cabeçalho Cookie}';

    protected $description = 'Importa para o robô uma sessão do RI Digital aberta por humano (gov.br, certificado…)';

    public function handle(RpaClient $rpa): int
    {
        if (! $rpa->configurado()) {
            $this->error('RPA_TOKEN ausente no .env.');

            return self::FAILURE;
        }

        $arquivo = $this->option('arquivo');

        if ($arquivo !== null) {
            if (! is_readable($arquivo)) {
                $this->error("Não consegui ler {$arquivo}.");

                return self::FAILURE;
            }
            $cookie = (string) file_get_contents($arquivo);
        } else {
            $this->comment('Cole o cabeçalho `Cookie` e finalize com Ctrl+D:');
            $cookie = (string) stream_get_contents(STDIN);
        }

        // Aceita "Copy as cURL", bloco de headers colado inteiro, ou o valor puro — e recusa o que
        // já deu errado uma vez (headers de resposta de CDN de terceiro) explicando o que fazer.
        ['cookie' => $cookie, 'erro' => $erro] = \App\Services\Rpa\CookieColado::extrair($cookie);

        if ($erro !== null) {
            $this->error($erro);

            return self::FAILURE;
        }

        // Nunca ecoar o valor. O que se mostra é o formato, não o conteúdo.
        $nomes = collect(\App\Services\Rpa\CookieColado::nomes($cookie));

        $this->line("Recebi {$nomes->count()} cookie(s): ".$nomes->take(6)->implode(', ').($nomes->count() > 6 ? '…' : ''));

        $r = $rpa->importarSessao($cookie);

        if (EstadoLeitura::de($r['estado'] ?? null) !== EstadoLeitura::SUCESSO) {
            $this->error("Não importou ({$r['codigo']}): ".($r['mensagem'] ?? ''));
            $this->line('Confira: a sessão ainda está viva no navegador? Copiou o cabeçalho `Cookie` '
                .'inteiro, de uma requisição para `ridigital.org.br`?');

            return self::FAILURE;
        }

        $this->info('Sessão importada e CONFERIDA contra o portal.');
        app(\App\Services\Rpa\OnrSessaoAviso::class)->voltou();
        $this->line('Vence em: '.($r['sessao']['expiraEm'] ?? '?').' (janela rolante de 4 h)');
        $this->line('A batida `rpa:sessao-manter` roda a cada 90 min e mantém viva sem novo login.');

        return self::SUCCESS;
    }
}
