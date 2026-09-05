<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Abre o certificado A1 da nossa conta PJ no RI Digital e diz o que tem dentro — **sem chamar a
 * origem e sem custo**.
 *
 * 🔴 Existe para separar dois erros que a origem devolve com o MESMO código. Um `608` do
 * `registradores/*` pode ser senha errada, `.pfx` que não é o da conta, certificado vencido ou
 * `tipo_login` trocado — e cada tentativa custa R$ 0,26 faturada. Este comando elimina as três
 * primeiras hipóteses de graça, antes de gastar a primeira chamada.
 *
 * Rito completo da virada para a conta PJ:
 *   1. `consulta:validar-certificado-ridigital`  ← aqui (grátis)
 *   2. `consulta:probe-registradores-conta --tipo-login=corporativo` (R$ 0,26, sem emolumento)
 *   3. venda normal
 *
 * Contrato: docs/provedores/infosimples/registradores-matric.md §Certificado A1.
 */
class ValidarCertificadoRiDigitalCommand extends Command
{
    protected $signature = 'consulta:validar-certificado-ridigital
                            {--caminho= : sobrescreve consultas.registradores.certificado_caminho}
                            {--senha= : sobrescreve consultas.registradores.certificado_senha}';

    protected $description = 'Abre o certificado A1 do RI Digital e mostra titular, CNPJ e validade (grátis, não chama a origem)';

    public function handle(): int
    {
        $caminho = (string) ($this->option('caminho') ?: config('consultas.registradores.certificado_caminho', ''));
        $senha = (string) ($this->option('senha') ?: config('consultas.registradores.certificado_senha', ''));

        if ($caminho === '') {
            $this->error('Sem certificado configurado.');
            $this->line('Defina CONSULTAS_REGISTRADORES_CERT_CAMINHO no .env, ou passe --caminho=.');

            return self::FAILURE;
        }

        $this->line('Arquivo: '.$caminho);

        if (! is_readable($caminho)) {
            // O caso mais comum e o mais chato de diagnosticar: o arquivo existe, mas o processo
            // que consulta (php-fpm/worker, como `www-data`) não o alcança.
            $this->error('Ilegível por quem roda este comando.');
            $this->line('Confira dono e modo — o arquivo precisa ser legível por www-data:');
            $this->line('  sudo chown www-data:www-data '.$caminho.' && sudo chmod 0400 '.$caminho);
            $this->line('E confira se o diretório está montado nos containers (docker-compose.yml).');

            return self::FAILURE;
        }

        $conteudo = (string) file_get_contents($caminho);
        $this->line('Tamanho: '.strlen($conteudo).' bytes');

        if ($senha === '') {
            $this->warn('Sem senha configurada (CONSULTAS_REGISTRADORES_CERT_SENHA) — só dá para conferir a estrutura.');

            return self::FAILURE;
        }

        $info = $this->abrir($conteudo, $senha);

        if ($info === null) {
            $this->error('Não abriu: senha incorreta, ou o arquivo não é um .pfx válido.');
            $this->line('⚠️ Se a senha está certa, veja a nota do OpenSSL 3 x RC2-40-CBC em');
            $this->line('   app/Services/Clearance/CertificadoDigitalService.php — o fallback `-legacy` já é tentado aqui.');

            return self::FAILURE;
        }

        return $this->relatar($info);
    }

    /**
     * Lê o `.pfx`, com o resgate `-legacy`.
     *
     * 🔴 **`openssl_pkcs12_read` NÃO abre certificado ICP-Brasil neste contêiner** (medido em
     * 2026-08-28): o OpenSSL 3 recusa o `RC2-40-CBC` que a ICP-Brasil ainda usa, com
     * `error:0308010C:digital envelope routines::unsupported`. O sintoma engana — parece senha
     * errada. A CLI carrega o provider legado sob demanda com `-legacy`, e é o que salva.
     *
     * @return array<string, mixed>|null
     */
    private function abrir(string $conteudo, string $senha): ?array
    {
        $info = [];

        if (@openssl_pkcs12_read($conteudo, $info, $senha) && filled($info['cert'] ?? null)) {
            $this->line('Leitura: extensão openssl_pkcs12_read');

            return openssl_x509_parse((string) $info['cert']) ?: null;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'pfx');

        if ($tmp === false) {
            return null;
        }

        try {
            file_put_contents($tmp, $conteudo);
            chmod($tmp, 0o600);

            // A senha vai por ENV (`-passin env:`), nunca em argv: argumento de processo é legível
            // por qualquer um com `ps`.
            $saida = [];
            $status = 0;
            exec(
                'PFXPASS='.escapeshellarg($senha).' openssl pkcs12 -in '.escapeshellarg($tmp)
                    .' -clcerts -nokeys -legacy -passin env:PFXPASS 2>/dev/null',
                $saida,
                $status
            );

            $pem = implode("\n", $saida);

            if ($status !== 0 || ! str_contains($pem, 'BEGIN CERTIFICATE')) {
                return null;
            }

            $this->line('Leitura: CLI openssl com -legacy (RC2-40-CBC da ICP-Brasil)');

            return openssl_x509_parse($pem) ?: null;
        } finally {
            @unlink($tmp);
        }
    }

    /** @param array<string, mixed> $cert */
    private function relatar(array $cert): int
    {
        $sujeito = (array) ($cert['subject'] ?? []);
        $cn = (string) ($sujeito['CN'] ?? '');
        $validoAte = isset($cert['validTo_time_t']) ? \Carbon\CarbonImmutable::createFromTimestamp((int) $cert['validTo_time_t']) : null;

        // O CN do e-CNPJ traz o documento depois do nome: "RAZAO SOCIAL LTDA:63112970000107".
        preg_match('/(\d{14})/', $cn, $m);
        $cnpj = $m[1] ?? null;

        $this->newLine();
        $this->line('Titular : '.(explode(':', $cn)[0] ?: '(não identificado)'));
        $this->line('CNPJ    : '.($cnpj ? $this->formatarCnpj($cnpj) : '(não encontrado no CN)'));
        $this->line('Emissor : '.((array) ($cert['issuer'] ?? []))['CN'] ?? '?');
        $this->line('Válido  : até '.($validoAte?->format('d/m/Y') ?? '?'));

        $this->newLine();

        if ($validoAte === null) {
            $this->warn('⏸️  Sem data de validade legível — confira o arquivo.');

            return self::FAILURE;
        }

        $dias = (int) now()->startOfDay()->diffInDays($validoAte, false);

        if ($dias < 0) {
            // Vencido não falha claro na origem: devolve erro de autenticação, faturado.
            $this->error('🔴 VENCIDO há '.abs($dias).' dias. NÃO configure — todo pedido viraria 608 FATURADO.');

            return self::FAILURE;
        }

        if ($dias <= 30) {
            $this->warn('⚠️  Vence em '.$dias.' dias. Programe a troca: certificado vencido não falha claro na origem.');
        }

        $this->info('✅ Certificado ABRE com a senha configurada, e está na validade ('.$dias.' dias).');
        $this->newLine();
        $this->line('Próximo passo — 1 chamada de R$ 0,26, sem emolumento e sem protocolar:');
        $this->line('  php artisan consulta:probe-registradores-conta --tipo-login=corporativo --force');
        $this->newLine();
        $this->warn('⚠️ Conferir que o CNPJ acima é o MESMO da conta liberada no portal. Certificado válido de'
            .' outra empresa abre aqui e é recusado lá — com 608 faturado.');

        return self::SUCCESS;
    }

    private function formatarCnpj(string $d): string
    {
        return substr($d, 0, 2).'.'.substr($d, 2, 3).'.'.substr($d, 5, 3).'/'.substr($d, 8, 4).'-'.substr($d, 12, 2);
    }
}
