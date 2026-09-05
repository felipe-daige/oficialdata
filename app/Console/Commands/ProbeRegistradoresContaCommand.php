<?php

namespace App\Console\Commands;

use App\Services\Consultas\Fontes\Concerns\CredencialRegistradores;
use App\Services\Consultas\Providers\InfoSimplesProvider;
use Illuminate\Console\Command;

/**
 * Probe de R$ ~0,26 do portal RI Digital do ONR (`docs/verticais/advocacia/expansao-endpoints-sp-brasil.md`
 * §F6). Responde as DUAS perguntas que travam a implementação da fila de crédito, e **nenhuma
 * delas protocola pedido** — `info-conta` não usa saldo do portal, então não há emolumento.
 *
 * 1. **Qual valor de `tipo_login`?** A doc pública lista o parâmetro sem dizer os valores aceitos —
 *    mesmo padrão que já custou `607` faturado em outras fontes. Por isso o valor sai de
 *    `config('consultas.registradores.tipo_login')` (env, sem deploy) e pode ser sobrescrito aqui.
 *
 * 2. **Conta PJ devolve `creditos`?** A doc diz que o saldo vem *"caso conta não seja
 *    corporativa"* — e a nossa é PJ por decisão de produto (2026-08-07, modelo de intermediação).
 *    Se `creditos` vier vazio numa conta corporativa, **o monitoramento de saldo não pode depender
 *    de `info-conta`**: teria que sair do `informacoes_conta` que a resposta do `matric/pedido`
 *    devolve junto, ou seja, só descobriríamos o fim do crédito ao tentar gastar.
 *
 *   php artisan consulta:probe-registradores-conta
 *   php artisan consulta:probe-registradores-conta --tipo-login=certificado
 *
 * Não persiste nada. A senha nunca é impressa, nem em erro.
 */
class ProbeRegistradoresContaCommand extends Command
{
    protected $signature = 'consulta:probe-registradores-conta'
        .' {--tipo-login= : sobrescreve config(consultas.registradores.tipo_login)}'
        .' {--force : pula a confirmação}';

    protected $description = 'Probe do RI Digital: valida a credencial REAL (certificado ou senha) e diz se a conta devolve saldo';

    use CredencialRegistradores;

    public function handle(InfoSimplesProvider $provider): int
    {
        // 🔴 A credencial vem do MESMO trait que as fontes usam, não montada aqui. Um probe que
        // monta e-mail e senha à mão aprova um caminho que a produção não percorre — e desde
        // 2026-08-31 a produção pode entrar por certificado A1.
        $params = $this->credencialRegistradores();

        if ($params === []) {
            $this->error('Sem credencial do RI Digital em config/consultas.php. Configure UM dos dois:');
            $this->line('  · certificado A1: CONSULTAS_REGISTRADORES_CERT_CAMINHO + _CERT_SENHA');
            $this->line('  · e-mail e senha: CONSULTAS_REGISTRADORES_LOGIN + _SENHA');

            return self::FAILURE;
        }

        $porCertificado = isset($params['pkcs12_cert']);

        // `--tipo-login` sobrescreve para poder descobrir qual valor a conta aceita sem editar env.
        $tipoLogin = trim((string) ($this->option('tipo-login') ?: ($params['tipo_login'] ?? '')));
        unset($params['tipo_login']);
        if ($tipoLogin !== '') {
            $params['tipo_login'] = $tipoLogin;
        }

        $this->warn('⚠️  1 chamada PAGA (~R$ 0,26) à InfoSimples. NÃO usa saldo do portal e NÃO '
            .'protocola pedido — nenhum emolumento é cobrado.');

        $this->line('Modo: '.($porCertificado
            ? '🔐 CERTIFICADO A1 ('.strlen((string) $params['pkcs12_cert']).' bytes em base64)'
            : '👤 e-mail e senha · '.$this->mascarar(trim((string) config('consultas.registradores.login', '')))));
        $this->line('tipo_login: '.($tipoLogin === '' ? '(vazio — não será enviado, a API assume `saec`)' : $tipoLogin));

        if (! $this->option('force') && ! $this->confirm('Rodar?', true)) {
            return self::SUCCESS;
        }

        $r = $provider->consultar('registradores/info-conta', $params);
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

        if ($data !== []) {
            $this->newLine();
            foreach (['nome', 'convenio', 'departamento', 'creditos', 'normalizado_creditos', 'ultimo_acesso'] as $k) {
                if (array_key_exists($k, $data)) {
                    $this->line("   {$k}: ".json_encode($data[$k], JSON_UNESCAPED_UNICODE));
                }
            }
        }

        $temCredito = array_key_exists('creditos', $data)
            && $data['creditos'] !== null && $data['creditos'] !== '';

        $this->newLine();
        $this->line(match (true) {
            $code === 200 && $temCredito => '✅ VEREDITO: credencial OK e a conta DEVOLVE saldo. '
                .'O monitoramento de crédito pode consultar `info-conta` de forma barata, antes de '
                .'protocolar qualquer pedido.',
            $code === 200 => '⚠️  VEREDITO: credencial OK, mas `creditos` NÃO veio — é o caso da conta '
                .'corporativa descrito na doc. NÃO é problema: o `SaldoProvedorService` lê o portal '
                .'por RPA e cai no derivado (marco − gasto) quando a leitura falha, e o alerta de '
                .'`provedores:verificar-saldo` continua funcionando. Registre um marco em '
                .'/app/admin/provedores para o derivado ter de onde partir.',
            $code === 607 || $code === 606 => '🔴 Parâmetro recusado (FATURADO). Provável `tipo_login` '
                .'errado — repetir com outro valor via --tipo-login. Ler `errors` acima.',
            $code === 608 && $porCertificado => '🔴 A origem recusou o CERTIFICADO. Confira, nesta ordem: '
                .'(1) o .pfx é o e-CNPJ da conta do portal e está na validade; (2) a senha em '
                .'CONSULTAS_REGISTRADORES_CERT_SENHA; (3) o `tipo_login` — conta PJ normalmente exige '
                .'`corporativo`, teste com --tipo-login=corporativo. 608 é faturado: mude UMA coisa por vez.',
            $code === 608 => '🔴 A origem recusou a credencial. Conferir login/senha no portal antes '
                .'de repetir — 608 é faturado.',
            $code === 603 => '🔴 Serviço não habilitado na conta InfoSimples (inesperado: nenhum slug '
                .'de registradores/ está marcado como restrito no catálogo).',
            default => '⏸️  Inconclusivo (origem instável). Ver billable acima antes de repetir.',
        });

        return self::SUCCESS;
    }

    /** Login é e-mail: mostra só o suficiente para conferir a conta, nunca o endereço inteiro. */
    private function mascarar(string $email): string
    {
        [$user, $dominio] = array_pad(explode('@', $email, 2), 2, '');

        return substr($user, 0, 2).str_repeat('*', max(1, strlen($user) - 2)).'@'.$dominio;
    }
}
