<?php

namespace App\Console\Commands;

use App\Services\Consultas\Providers\InfoSimplesProvider;
use Illuminate\Console\Command;

/**
 * Probe da F0 nº 1 do vertical imobiliária (`docs/verticais/imobiliaria/README.md`): a credencial de
 * `pref/sp/sao-paulo/dados-imovel` precisa ser do **proprietário** do imóvel, ou a credencial de
 * SISTEMA consulta imóvel de terceiro?
 *
 * A resposta decide o desenho do produto, não um detalhe de implementação:
 * - **`200`** → credencial de sistema serve → o lado imóvel é INVESTIGAÇÃO e escala como as demais
 *   fontes (o usuário informa o SQL, nós consultamos).
 * - **`608`/erro de permissão** → precisa da credencial do dono → o lado imóvel vira AUTOSSERVIÇO,
 *   com onboarding de credencial por cliente. Feature diferente, custo diferente.
 *
 * Não existe classe `Fonte` para este slug de propósito — plugar a fonte é decisão posterior a esta
 * resposta, e depende de definir finalidade e retenção do `contribuintes[].cpf` (PII).
 *
 * ⚠️ **4 rodadas, 4× `609` não billable, R$ 0 — e a hipótese do HORÁRIO está DESCARTADA.** Duas em
 * 2026-07-30 (~05h SP), uma em 2026-07-31 01:50 e **uma em 2026-07-31 12:40, sexta-feira, horário
 * comercial pleno**. Não é a hora: a origem não responde. No mesmo dia o
 * `tribunal/tjsp/obter-cert-1grau` também devolveu `609` às 12:40, o que sugere problema mais amplo
 * do que este endpoint.
 *
 * O informativo continua sendo o que NÃO veio: sem `603` (o endpoint ESTÁ habilitado na nossa conta)
 * e sem `608` (a credencial de sistema não foi recusada de saída).
 *
 * **Insistir no probe não responde mais a F0** — 4 tentativas idênticas bastam. Caminhos que
 * sobraram, nenhum deles código: (a) colar aqui a página do painel InfoSimples deste slug, que pode
 * declarar a exigência de titularidade; (b) perguntar ao suporte da InfoSimples se a credencial
 * precisa ser do proprietário do imóvel. Ambos custam R$ 0.
 *
 *   php artisan consulta:probe-dados-imovel --sql=30600201152 --ano=2026
 *
 * O SQL default vem de um edital PÚBLICO de leilão — imóvel de terceiro, que é exatamente o caso
 * que precisa ser testado. Trocar por um SQL qualquer não responde a pergunta.
 *
 * PII: a resposta traz `contribuintes[]{cpf,nome}` de terceiros. O comando imprime apenas os NOMES
 * dos campos e a CONTAGEM de contribuintes — nunca os valores. Não persiste nada.
 */
class ProbeDadosImovelCommand extends Command
{
    protected $signature = 'consulta:probe-dados-imovel'
        .' {--sql=30600201152 : SQL do imóvel, 11 dígitos (default: imóvel de edital público)}'
        .' {--ano=2026 : ano do exercício}'
        .' {--force : pula a confirmação}';

    protected $description = 'Responde a F0 nº1 do vertical imobiliária: credencial de sistema consulta imóvel de terceiro?';

    public function handle(InfoSimplesProvider $provider): int
    {
        $cred = [
            'login_cpf' => preg_replace('/\D/', '', (string) config('consultas.govbr.login_cpf', '')),
            'login_senha' => (string) config('consultas.govbr.login_senha', ''),
        ];

        if ($cred['login_cpf'] === '' || $cred['login_senha'] === '') {
            $this->error('Sem credencial GOV.BR de sistema em config/consultas.php (govbr.login_cpf/login_senha).');

            return self::FAILURE;
        }

        $sql = preg_replace('/\D/', '', (string) $this->option('sql'));

        if (strlen($sql) !== 11) {
            $this->error("SQL deve ter 11 dígitos (recebido: {$sql}).");

            return self::FAILURE;
        }

        $this->warn('⚠️  1 consulta PAGA (~R$0,20) se a origem responder. Não cobra saldo nem persiste.');
        $this->line('Credencial de sistema: CPF ****'.substr($cred['login_cpf'], -3));
        $this->line("SQL do imóvel: {$sql} | exercício: ".$this->option('ano'));

        if (! $this->option('force') && ! $this->confirm('Rodar?', true)) {
            return self::SUCCESS;
        }

        $r = $provider->consultar('pref/sp/sao-paulo/dados-imovel', $cred + [
            'cadastro_imovel' => $sql,
            'ano_exercicio' => (string) $this->option('ano'),
        ]);

        $raw = $r->raw;
        $code = (int) ($raw['code'] ?? 0);

        $this->newLine();
        $this->line('status: '.$r->status.' | code: '.$code
            .' | billable: '.var_export($raw['header']['billable'] ?? null, true)
            .' | price: '.($raw['header']['price'] ?? '?'));
        $this->line('code_message: '.($raw['code_message'] ?? ''));
        $this->line('errors: '.json_encode($raw['errors'] ?? [], JSON_UNESCAPED_UNICODE));

        $data = $raw['data'][0] ?? [];
        // Só os NOMES dos campos: `contribuintes[].cpf` é PII de terceiro.
        $this->line('data[0] chaves: '.implode(', ', array_keys($data)));

        if (isset($data['contribuintes'])) {
            $this->line('contribuintes: '.count((array) $data['contribuintes']).' registro(s) — valores OMITIDOS (PII)');
        }

        $this->newLine();
        $this->line(match (true) {
            $code === 200 => '✅ VEREDITO: credencial de SISTEMA consulta imóvel de terceiro. '
                .'Lado imóvel é INVESTIGAÇÃO e escala — segue o rito normal de plugar fonte.',
            $code === 608 => '🔴 VEREDITO: a origem recusou a credencial. Se a mensagem citar permissão/'
                .'titularidade, o lado imóvel vira AUTOSSERVIÇO (credencial por cliente).',
            $code === 603 => '🔴 Serviço não habilitado na conta InfoSimples — preencher o formulário. '
                .'A pergunta da F0 continua sem resposta.',
            default => '⏸️  Inconclusivo (origem indisponível/instável). Não cobrou. Refazer em '
                .'horário comercial — só o 200 ou o 608 respondem a F0.',
        });

        return self::SUCCESS;
    }
}
