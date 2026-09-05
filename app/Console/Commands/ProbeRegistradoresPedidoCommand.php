<?php

namespace App\Console\Commands;

use App\Services\Consultas\Providers\InfoSimplesProvider;
use Illuminate\Console\Command;

/**
 * Captura o comportamento do `registradores/matric/pedido` com **saldo do portal em R$ 0,00** —
 * o gatilho de toda a fila de crédito (`docs/verticais/advocacia/expansao-endpoints-sp-brasil.md` §F6).
 *
 * Por que rodar isto com saldo zerado é seguro E é o melhor momento: `matric/pedido` é o único slug
 * da família que gasta saldo do portal, e sem saldo ele **não consegue protocolar** — logo nenhum
 * emolumento é cobrado, aconteça o que acontecer. É a janela para descobrir de graça (a menos da
 * chamada InfoSimples de R$ 0,20) duas coisas que a doc pública não diz:
 *
 * 1. **Qual código/mensagem a origem devolve quando falta crédito.** É o que o sistema vai ter que
 *    reconhecer para represar o pedido em vez de falhá-lo. Sem isso, "sem saldo" fica indistinguível
 *    de "matrícula não existe", e o pedido do cliente vira erro em vez de fila.
 * 2. **A grafia exata de `cartorio` e `finalidade`.** A doc lista os params sem os valores aceitos;
 *    a mensagem de `607` da InfoSimples costuma enumerar as opções válidas, então um erro aqui
 *    ensina o contrato por R$ 0,20 — e sem risco de emolumento, que é o que o torna barato.
 *
 *   php artisan consulta:probe-registradores-pedido --matricula=123456 --cartorio="1" --force
 *
 * ⚠️ NÃO rodar com saldo no portal: com crédito disponível o pedido é protocolado de verdade e o
 * emolumento (R$ 22,95 em SP capital) é debitado. O comando confere o saldo antes e ABORTA se
 * houver crédito, mas a checagem custa 1 chamada e não substitui atenção.
 *
 * Não persiste nada. A senha nunca é impressa.
 */
class ProbeRegistradoresPedidoCommand extends Command
{
    protected $signature = 'consulta:probe-registradores-pedido'
        .' {--matricula=1 : número da matrícula}'
        .' {--cartorio=1 : identificação do cartório (grafia é a incógnita)}'
        .' {--municipio=São Paulo : município do cartório}'
        .' {--uf=SP : UF do cartório}'
        .' {--finalidade= : 1 crédito/solvência, 2 investigação jurídica do imóvel, 3 sou titular}'
        .' {--pular-checagem-saldo : NÃO conferir o saldo antes (perigoso)}'
        .' {--force : pula a confirmação}';

    protected $description = 'Captura o erro de saldo insuficiente do RI Digital (seguro só com saldo zerado)';

    public function handle(InfoSimplesProvider $provider): int
    {
        $login = trim((string) config('consultas.registradores.login', ''));
        $senha = (string) config('consultas.registradores.senha', '');

        if ($login === '' || $senha === '') {
            $this->error('Sem credencial do RI Digital no .env (CONSULTAS_REGISTRADORES_LOGIN/_SENHA).');

            return self::FAILURE;
        }

        $cred = ['email' => $login, 'senha' => $senha];
        $tipoLogin = trim((string) config('consultas.registradores.tipo_login', ''));
        if ($tipoLogin !== '') {
            $cred['tipo_login'] = $tipoLogin;
        }

        if (! $this->option('pular-checagem-saldo') && ! $this->saldoEstaZerado($provider, $cred)) {
            return self::FAILURE;
        }

        $params = $cred + [
            'cartorio' => (string) $this->option('cartorio'),
            'municipio' => (string) $this->option('municipio'),
            'uf' => (string) $this->option('uf'),
            'matricula' => (string) $this->option('matricula'),
        ];

        $finalidade = trim((string) $this->option('finalidade'));
        if ($finalidade !== '') {
            $params['finalidade'] = $finalidade;
        }

        $this->warn('⚠️  1 chamada PAGA (~R$ 0,20). Com saldo ZERADO no portal não há emolumento.');
        $this->line('params: '.json_encode(
            array_diff_key($params, ['senha' => null, 'email' => null]),
            JSON_UNESCAPED_UNICODE
        ));

        if (! $this->option('force') && ! $this->confirm('Rodar?', true)) {
            return self::SUCCESS;
        }

        $r = $provider->consultar('registradores/matric/pedido', $params);
        $raw = $r->raw;
        $code = (int) ($raw['code'] ?? 0);

        $this->newLine();
        $this->line('status: '.$r->status.' | code: '.$code
            .' | billable: '.var_export($raw['header']['billable'] ?? null, true)
            .' | price: '.($raw['header']['price'] ?? '?'));
        $this->line('code_message: '.($raw['code_message'] ?? ''));
        $this->line('errors: '.json_encode($raw['errors'] ?? [], JSON_UNESCAPED_UNICODE));

        $data = $raw['data'][0] ?? [];
        $this->line('data[0] chaves: '.(($data === []) ? '(vazio)' : implode(', ', array_keys($data))));

        if (isset($data['numero_pedido'])) {
            $this->error('🔴 UM PEDIDO FOI PROTOCOLADO: '.$data['numero_pedido']
                .' — houve saldo e o emolumento FOI cobrado. Registrar o número para reconciliar.');
        }

        if (isset($data['informacoes_conta'])) {
            $this->line('informacoes_conta: '.json_encode($data['informacoes_conta'], JSON_UNESCAPED_UNICODE));
        }

        $this->newLine();
        $this->line(match (true) {
            $code === 607 || $code === 606 => '📋 Parâmetro recusado (FATURADO). A mensagem acima costuma '
                .'listar os valores aceitos — é o contrato de `cartorio`/`finalidade` saindo por R$ 0,20.',
            $code === 608 || $code === 620 => '🎯 A ORIGEM respondeu e recusou. Se a mensagem citar saldo/'
                .'crédito, este é o código que a fila de crédito deve reconhecer. Copiar a string exata.',
            $code === 200 => '⚠️  Pedido aceito — conferir acima se protocolou e cobrou emolumento.',
            default => '⏸️  Inconclusivo. Ver billable antes de repetir.',
        });

        return self::SUCCESS;
    }

    /** Guarda-corpo: só é seguro sondar params neste slug enquanto o portal estiver sem crédito. */
    private function saldoEstaZerado(InfoSimplesProvider $provider, array $cred): bool
    {
        $this->line('Conferindo o saldo do portal antes (1 chamada, ~R$ 0,20)...');

        $r = $provider->consultar('registradores/info-conta', $cred);
        $data = $r->raw['data'][0] ?? [];

        if ((int) ($r->raw['code'] ?? 0) !== 200) {
            $this->error('Não deu para confirmar o saldo (code '.($r->raw['code'] ?? '?').'). '
                .'Abortando: sem essa confirmação, um pedido pode ser protocolado e cobrar emolumento.');

            return false;
        }

        $saldo = (float) ($data['normalizado_creditos'] ?? -1);
        $this->line('saldo no portal: '.($data['creditos'] ?? '?')." (normalizado: {$saldo})");

        if ($saldo > 0) {
            $this->error('🔴 HÁ SALDO no portal. Abortando: o pedido seria protocolado de verdade e o '
                .'emolumento cobrado. Use --pular-checagem-saldo apenas se for essa a intenção.');

            return false;
        }

        return true;
    }
}
