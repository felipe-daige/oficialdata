<?php

namespace App\Services\Consultas\Tcu;

/**
 * Resolve o desafio de prova de trabalho do **Altcha** — o captcha que o portal de certidões do
 * TCU (`certidoes.apps.tcu.gov.br`) exige para EMITIR a certidão de licitantes inidôneos e de
 * responsáveis inabilitados.
 *
 * 🔴 **Não é captcha de imagem nem de comportamento: não precisa de humano, de 2Captcha nem de
 * navegador.** É custo de CPU e nada mais — a origem escolhe um número secreto, publica o
 * resultado da derivação e o cliente procura o número que reproduz aquele resultado. Por isso
 * esta classe é PHP puro e roda no worker, ao contrário do reCAPTCHA do CNJ
 * (`RecaptchaV2Cascata`, que compra a solução) e do hCaptcha da Receita (que exige o contêiner de
 * RPA em amd64).
 *
 * Contrato medido ao vivo em 2026-09-05, lendo o bundle do próprio portal
 * (`assets/index-*.js`, worker `solveChallenge`):
 *
 *   password    = hex2bin(nonce) . pack('N', counter)      ← contador uint32 BIG-ENDIAN no fim
 *   derivedKey  = PBKDF2(sha256, password, hex2bin(salt), cost, keyLength, raw)
 *   solução     = o menor counter ≥ 0 cujo derivedKey COMEÇA com hex2bin(keyPrefix)
 *
 * O envelope devolvido à origem é o mesmo que o widget monta:
 * `base64(json({challenge: {parameters, signature}, solution: {counter, derivedKey, time}}))`.
 *
 * ⚠️ **Um desafio serve a UMA emissão** (medido: a 2ª tentativa com o mesmo payload devolve
 * `412 captchaExpirou`). Não há cache a fazer — cada certidão paga seu próprio PoW.
 *
 * Custo medido no contêiner do app: ~2,6 mil tentativas, ~10 s de CPU. É o preço do documento
 * oficial; o orçamento (`$tetoSegundos`) existe para que uma mudança de dificuldade na origem não
 * prenda o worker — estourou, devolve `null` e a consulta segue sem o PDF.
 */
class AltchaPow
{
    /**
     * @param  array<string,mixed>  $desafio  corpo cru de `GET /api/publico/captcha`
     * @return string|null payload pronto para o campo `captcha`, ou `null` se o desafio é
     *                     inválido/expirado ou o orçamento acabou antes da solução
     */
    public function resolver(array $desafio, int $tetoSegundos = 45): ?string
    {
        $p = $desafio['parameters'] ?? null;

        if (! is_array($p) || ! is_string($desafio['signature'] ?? null)) {
            return null;
        }

        $algoritmo = (string) ($p['algorithm'] ?? '');
        $hash = match ($algoritmo) {
            'PBKDF2/SHA-256' => 'sha256',
            'PBKDF2/SHA-384' => 'sha384',
            'PBKDF2/SHA-512' => 'sha512',
            default => null,
        };

        if ($hash === null) {
            return null;
        }

        $nonce = $this->binario($p['nonce'] ?? null);
        $salt = $this->binario($p['salt'] ?? null);
        $prefixo = $this->binario($p['keyPrefix'] ?? null);
        $custo = (int) ($p['cost'] ?? 0);
        $tamanho = (int) ($p['keyLength'] ?? 32);

        if ($nonce === null || $salt === null || $prefixo === null || $custo < 1 || $tamanho < 1) {
            return null;
        }

        // Desafio já vencido na origem: gastar CPU aqui só adiaria o `412`.
        $expira = $p['expiresAt'] ?? null;
        if (is_numeric($expira) && (int) $expira <= time()) {
            return null;
        }

        $inicio = microtime(true);
        $contador = 0;
        $chave = null;

        while (true) {
            $derivada = hash_pbkdf2($hash, $nonce.pack('N', $contador), $salt, $custo, $tamanho, true);

            if (str_starts_with($derivada, $prefixo)) {
                $chave = $derivada;
                break;
            }

            $contador++;

            // Confere o relógio a cada 200 tentativas: `microtime` por iteração custaria mais que
            // a própria conferência num laço que já é o gargalo.
            if ($contador % 200 === 0 && (microtime(true) - $inicio) > $tetoSegundos) {
                return null;
            }
        }

        return base64_encode((string) json_encode([
            'challenge' => ['parameters' => $p, 'signature' => $desafio['signature']],
            'solution' => [
                'counter' => $contador,
                'derivedKey' => bin2hex($chave),
                // O widget manda quanto demorou; a origem não valida, mas mandar `0` num campo que
                // todo cliente real preenche é assinatura gratuita de robô.
                'time' => round((microtime(true) - $inicio) * 1000, 1),
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Hex da origem em bytes; `null` quando não é hex de tamanho par. */
    private function binario(mixed $hex): ?string
    {
        if (! is_string($hex) || $hex === '' || strlen($hex) % 2 !== 0 || preg_match('/[^0-9a-fA-F]/', $hex) === 1) {
            return null;
        }

        return hex2bin($hex) ?: null;
    }
}
