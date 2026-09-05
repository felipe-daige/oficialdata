<?php

namespace App\Console\Commands;

use App\Services\Rpa\EstadoLeitura;
use App\Services\Rpa\RpaClient;
use Illuminate\Console\Command;

/**
 * Ferramenta de OPERADOR para a sessão do portal no container do RPA.
 *
 * Sem `--abrir` é só leitura: mostra saúde do container, estado do cookie jar e se a credencial
 * configurada cabe no campo do portal. Não toca no portal, não custa nada.
 *
 * 🔴 `--abrir` gasta um LOGIN — e o login é a parte cara e frágil do fluxo, porque é onde o
 * reCAPTCHA pode aparecer. Por isso é opção explícita e não comportamento padrão.
 */
class RpaSessaoCommand extends Command
{
    protected $signature = 'rpa:sessao
                            {--abrir : abre/renova a sessão no portal (gasta um login)}
                            {--forcar : com --abrir, ignora o jar existente e loga de novo}';

    protected $description = 'Mostra (ou abre) a sessão do portal no container do RPA';

    public function handle(RpaClient $rpa): int
    {
        if (! $rpa->configurado()) {
            $this->error('RPA_TOKEN ausente no .env — o container recusaria a chamada.');

            return self::FAILURE;
        }

        $saude = $rpa->saude();
        if (EstadoLeitura::de($saude['estado'] ?? 'SUCESSO') === EstadoLeitura::FALHA && isset($saude['codigo'])) {
            $this->error("Container fora de alcance ({$saude['codigo']}): ".($saude['mensagem'] ?? ''));

            return self::FAILURE;
        }

        $credencial = (array) ($saude['credencial'] ?? []);
        $this->table(['Item', 'Valor'], [
            ['seletores', (string) ($saude['versaoSeletores'] ?? '?').' (medidos em '.($saude['seletoresMedidosEm'] ?? '?').')'],
            ['chromium vivo', ($saude['navegador']['vivo'] ?? false) ? 'sim' : 'não'],
            ['execuções desde o último reciclo', (string) ($saude['navegador']['execucoes'] ?? '?')],
            ['recicla a cada', (string) ($saude['navegador']['reciclarACada'] ?? '?')],
            ['login configurado', ($credencial['login'] ?? false) ? 'sim' : 'NÃO'],
            ['tamanho da senha × maxlength do campo', ($credencial['tamanhoSenha'] ?? '?').' × '.($credencial['maxlengthCampoMedido'] ?? '?')],
        ]);

        if ($credencial['maiorQueOCampo'] ?? false) {
            // Informativo, não bloqueio: `maxlength` restringe DIGITAÇÃO, e o RPA preenche por
            // atribuição — a senha vai inteira no postback. O que fica em aberto é se o backend do
            // ONR aceita 14 caracteres, e isso só o primeiro login responde.
            $this->comment('A senha é maior que o `maxlength` do campo ('
                .($credencial['tamanhoSenha'] ?? '?').' × '.($credencial['maxlengthCampoMedido'] ?? '?').'). '
                .'Não impede o login: o RPA preenche por atribuição, não por digitação, e o formulário '
                .'serializa o valor inteiro. Sinal de que a senha foi definida por outro canal — e a '
                .'primeira hipótese a conferir se o portal passar a recusar.');
        }

        $sessao = $rpa->sessao();
        $this->line('Sessão: '.json_encode($sessao['sessao'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        if (! $this->option('abrir')) {
            return self::SUCCESS;
        }

        $this->comment('Abrindo sessão — isto gasta um login no portal.');
        $r = $rpa->abrirSessao((bool) $this->option('forcar'));

        if (EstadoLeitura::de($r['estado'] ?? null) === EstadoLeitura::SUCESSO) {
            $this->info(($r['reusouSessao'] ?? false) ? 'Sessão reusada do jar.' : 'Sessão nova aberta.');

            return self::SUCCESS;
        }

        $this->error("Não abriu ({$r['codigo']}): ".($r['mensagem'] ?? ''));

        if ($r['exige_humano'] ?? false) {
            $this->warn('Este código exige decisão humana. NÃO reexecute em laço: cada tentativa nova '
                .'aproxima o reCAPTCHA, e o captcha para o produto inteiro.');
        }

        return self::FAILURE;
    }
}
