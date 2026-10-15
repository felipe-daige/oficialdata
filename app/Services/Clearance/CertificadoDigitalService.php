<?php

namespace App\Services\Clearance;

use App\Models\CertificadoDigital;
use App\Models\Cliente;
use App\Support\Documento;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CertificadoDigitalService
{
    private const DISK = 'local';

    /** Validade da folha do PFX, sem extrair chave privada ou abrir sessão na origem. */
    public function validadeDoPfx(string $conteudo, string $senha): ?Carbon
    {
        $pem = $this->certificadoPem($conteudo, $senha);
        $dados = $pem !== null ? openssl_x509_parse($pem) : false;
        $fim = is_array($dados) ? ($dados['validTo_time_t'] ?? null) : null;

        return is_int($fim) ? Carbon::createFromTimestamp($fim) : null;
    }

    public function validarEArmazenar(UploadedFile $arquivo, string $senha, Cliente $cliente): CertificadoDigital
    {
        $conteudo = file_get_contents($arquivo->getRealPath());
        $pem = $this->certificadoPem($conteudo, $senha);

        if ($pem === null) {
            throw ValidationException::withMessages([
                'certificado' => 'Não foi possível abrir o certificado: senha incorreta ou arquivo inválido.',
            ]);
        }

        $parsed = openssl_x509_parse($pem);
        if (! $parsed) {
            throw ValidationException::withMessages(['certificado' => 'Certificado inválido (não foi possível ler os dados).']);
        }

        $validade = Carbon::createFromTimestamp((int) ($parsed['validTo_time_t'] ?? 0));
        if ($validade->isPast()) {
            throw ValidationException::withMessages(['certificado' => 'Certificado expirado em '.$validade->format('d/m/Y').'.']);
        }

        $cn = (string) ($parsed['subject']['CN'] ?? '');
        $cnpjCert = $this->extrairCnpj($cn);
        $docEmpresa = Documento::normalizar((string) $cliente->documento);
        if ($cnpjCert && $docEmpresa && $cnpjCert !== $docEmpresa) {
            throw ValidationException::withMessages(['certificado' => "O certificado pertence a outro CNPJ ({$cnpjCert})."]);
        }

        // Substituição: remove o anterior (arquivo + linha) antes de gravar o novo.
        $this->remover($cliente);

        $path = "certificados/{$cliente->id}/".Str::random(40).'.pfx';
        Storage::disk(self::DISK)->put($path, $conteudo);

        return CertificadoDigital::create([
            'user_id' => $cliente->user_id,
            'cliente_id' => $cliente->id,
            'arquivo_path' => $path,
            'senha_cifrada' => Crypt::encryptString($senha),
            'cnpj' => $cnpjCert ?: null,
            'titular_nome' => $this->extrairNome($cn),
            'validade' => $validade->toDateString(),
            'status' => 'ativo',
        ]);
    }

    /**
     * Material do certificado A1 pronto pra ir na consulta InfoSimples (`pkcs12_cert` +
     * `pkcs12_pass`). Null quando o cliente não tem certificado, ele está expirado/inativo
     * ou o arquivo sumiu do storage — nesses casos a consulta roda pública (sem cert), que
     * é o comportamento de sempre.
     *
     * O .pfx é binário; a chamada do provider é form-urlencoded → vai em base64. O formato
     * exato NÃO está na doc pública do InfoSimples (só os nomes dos params) — por isso o
     * DocumentoConsultaService tem fallback pra consulta sem cert se o provedor recusar o
     * parâmetro. Validar com `clearance:smoke {chave} {tipo} --cliente={id}` antes de confiar.
     *
     * ATENÇÃO (segurança): isto envia o certificado A1 do cliente + a senha em claro ao
     * InfoSimples a cada consulta. É o contrato que o provedor impõe (não há cofre/upload
     * prévio nesta API). A senha sai do `Crypt` só aqui, no momento do envio.
     *
     * @return array{pkcs12_cert: string, pkcs12_pass: string}|null
     */
    /**
     * O certificado, em PEM, saindo de um `.pfx` — inclusive dos ICP-Brasil.
     *
     * 🔴 **`openssl_pkcs12_read` NÃO abre certificado brasileiro neste contêiner.** Medido em
     * 2026-08-28 com um e-CNPJ A1 real (SERPRORFBv5) e a senha CORRETA:
     *
     *   `error:0308010C:digital envelope routines::unsupported`
     *
     * A causa é o OpenSSL 3 recusando `RC2-40-CBC`, a cifra legada que a ICP-Brasil ainda usa nos
     * `.pfx`, enquanto o provider `legacy` não estiver ativo. O `openssl.cnf` do contêiner só ativa
     * o `default` e mora na IMAGEM (mudar lá exige rebuild), mas o `legacy.so` está instalado — e a
     * CLI o carrega sob demanda com `-legacy`.
     *
     * ⚠️ **O sintoma engana:** a validação devolvia *"senha incorreta ou arquivo inválido"* para uma
     * senha certa e um arquivo válido. A tela de cadastro recusaria TODO certificado brasileiro.
     *
     * Ordem: extensão primeiro (rápida, cobre `.pfx` moderno), CLI com `-legacy` como resgate. Só o
     * CERTIFICADO sai daqui — a chave privada nunca é extraída, porque nada aqui precisa dela: a
     * consulta assinada manda o `.pfx` inteiro ao provedor.
     */
    private function certificadoPem(string $conteudo, string $senha): ?string
    {
        $info = [];

        if (@openssl_pkcs12_read($conteudo, $info, $senha) && filled($info['cert'] ?? null)) {
            return (string) $info['cert'];
        }

        $tmp = tempnam(sys_get_temp_dir(), 'pfx');

        if ($tmp === false) {
            return null;
        }

        try {
            file_put_contents($tmp, $conteudo);
            chmod($tmp, 0o600);

            // A senha vai por env (`-passin env:`), nunca em argv: argumento de processo é legível
            // por qualquer um com `ps` na mesma máquina.
            $p = new \Symfony\Component\Process\Process(
                ['openssl', 'pkcs12', '-in', $tmp, '-legacy', '-nokeys', '-clcerts', '-passin', 'env:PFXPASS'],
                env: ['PFXPASS' => $senha],
                timeout: 15,
            );
            $p->run();

            if (! $p->isSuccessful()) {
                return null;
            }

            return preg_match('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $p->getOutput(), $m)
                ? $m[0]
                : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * PEM completo (certificado + chave privada + cadeia) do `.pfx`, para **mTLS**.
     *
     * 🔴 Diferente de `certificadoPem()`, que extrai SÓ o certificado. Handshake TLS de cliente
     * exige a CHAVE — sem ela o servidor pede o certificado e a conexão morre em
     * `ERR_BAD_SSL_CLIENT_AUTH_CERT`. Nasceu para o CDT da SEFAZ-MG, que autentica por certificado
     * no handshake: `docs/plataforma/camada-consultas/sefaz-mg-cdt.md`.
     *
     * A mesma armadilha do `-legacy` vale aqui: OpenSSL 3 recusa `RC2-40-CBC`, a cifra que a
     * ICP-Brasil ainda usa, e o erro MENTE dizendo "senha incorreta". Ordem: extensão primeiro,
     * CLI com `-legacy` como resgate.
     *
     * ⚠️ Devolve o material em MEMÓRIA. Quem for usar em `cert`/`ssl_key` do Guzzle precisa
     * escrevê-lo num arquivo `0600` e APAGAR depois — chave privada em disco é exposição, e o
     * cliente HTTP não aceita a chave por string.
     */
    public function pemParaMtls(string $conteudo, string $senha): ?string
    {
        $info = [];

        if (@openssl_pkcs12_read($conteudo, $info, $senha)
            && filled($info['cert'] ?? null)
            && filled($info['pkey'] ?? null)) {
            return trim((string) $info['cert'])."\n".trim((string) $info['pkey'])."\n";
        }

        $tmp = tempnam(sys_get_temp_dir(), 'pfx');

        if ($tmp === false) {
            return null;
        }

        try {
            file_put_contents($tmp, $conteudo);
            chmod($tmp, 0o600);

            // `-nodes` = não cifrar a chave na saída. É o que o Guzzle precisa (ele não tem por
            // onde informar a senha da chave separada). A senha de ENTRADA vai por `-passin env:`,
            // nunca em argv — argumento de processo é legível por qualquer um com `ps`.
            $p = new \Symfony\Component\Process\Process(
                ['openssl', 'pkcs12', '-in', $tmp, '-legacy', '-nodes', '-passin', 'env:PFXPASS'],
                env: ['PFXPASS' => $senha],
                timeout: 15,
            );
            $p->run();

            if (! $p->isSuccessful()) {
                return null;
            }

            $saida = $p->getOutput();

            // A saída do `-nodes` traz "Bag Attributes" e "subject=/issuer=" entre os blocos. Eles
            // são inofensivos para o OpenSSL, mas ficam no arquivo que vai a disco — melhor sair
            // com só o que importa.
            preg_match_all(
                '/-----BEGIN (?:[A-Z ]*PRIVATE KEY|CERTIFICATE)-----.*?-----END (?:[A-Z ]*PRIVATE KEY|CERTIFICATE)-----/s',
                $saida,
                $blocos,
            );

            return $blocos[0] === [] ? null : implode("\n", $blocos[0])."\n";
        } catch (\Throwable $e) {
            report($e);

            return null;
        } finally {
            @unlink($tmp);
        }
    }

    public function materialParaConsulta(?int $clienteId): ?array
    {
        if (! $clienteId) {
            return null;
        }

        $cert = CertificadoDigital::where('cliente_id', $clienteId)
            ->where('status', 'ativo')
            ->whereDate('validade', '>=', now()->toDateString())
            ->first();

        if (! $cert || ! $cert->arquivo_path || ! Storage::disk(self::DISK)->exists($cert->arquivo_path)) {
            return null;
        }

        try {
            $conteudo = Storage::disk(self::DISK)->get($cert->arquivo_path);
            $senha = Crypt::decryptString($cert->senha_cifrada);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        if (! $conteudo) {
            return null;
        }

        return [
            'pkcs12_cert' => base64_encode($conteudo),
            'pkcs12_pass' => $senha,
        ];
    }

    public function remover(Cliente $cliente): void
    {
        $cert = CertificadoDigital::where('cliente_id', $cliente->id)->first();
        if (! $cert) {
            return;
        }
        if ($cert->arquivo_path && Storage::disk(self::DISK)->exists($cert->arquivo_path)) {
            Storage::disk(self::DISK)->delete($cert->arquivo_path);
        }
        $cert->delete();
    }

    /** @return array<string,mixed>|null */
    public function status(Cliente $cliente): ?array
    {
        $cert = CertificadoDigital::where('cliente_id', $cliente->id)->first();
        if (! $cert) {
            return null;
        }
        $dias = (int) now()->startOfDay()->diffInDays($cert->validade, false);

        return [
            'cnpj' => $cert->cnpj,
            'titular_nome' => $cert->titular_nome,
            'validade' => $cert->validade,
            'dias_para_expirar' => $dias,
            'expirado' => $dias < 0,
            'badge_hex' => $dias < 0 ? '#dc2626' : ($dias <= 30 ? '#b45309' : '#047857'),
            'atualizado_em' => $cert->updated_at,
        ];
    }

    /** e-CNPJ A1: CN = "NOME:CNPJ" → 14 dígitos do último segmento. */
    private function extrairCnpj(string $cn): ?string
    {
        $partes = explode(':', $cn);
        $cand = Documento::normalizar((string) end($partes));

        return strlen($cand) === 14 ? $cand : null;
    }

    private function extrairNome(string $cn): ?string
    {
        $nome = trim((string) (explode(':', $cn)[0] ?? ''));

        return $nome !== '' ? $nome : null;
    }
}
