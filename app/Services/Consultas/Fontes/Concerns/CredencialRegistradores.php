<?php

namespace App\Services\Consultas\Fontes\Concerns;

use Illuminate\Support\Facades\Log;

/**
 * Credencial da conta do OficialData no portal RI Digital do ONR (`registradores/*`).
 *
 * Irmã de `CredencialGovBr`, com uma diferença que não é detalhe: lá a credencial é de SISTEMA
 * enquanto a custódia por usuário não existe. Aqui a conta é nossa **por decisão de produto**
 * (2026-08-07, modelo de intermediação) — nós compramos e revendemos, e o cliente nunca terá conta
 * no portal. Não há migração pendente para credencial por usuário.
 *
 * Lida da config a cada chamada, nunca copiada para dentro de um pedido persistido: pedido
 * represado por falta de crédito pode esperar dias, e senha gravada envelhece.
 *
 * ## Dois modos, e o certificado vence
 *
 * | Modo | Params | Quando |
 * |---|---|---|
 * | Certificado A1 | `pkcs12_cert` (base64) + `pkcs12_pass` | conta PJ / área restrita |
 * | E-mail e senha | `email` + `senha` | conta pessoal (`saec`), o modo original |
 *
 * 🔴 **Nunca os dois juntos.** A API aceita um OU outro, e mandar o par completo além do
 * certificado é pedir para a origem escolher por nós — com a conta errada respondendo, o
 * emolumento sai do lugar errado.
 *
 * ⚠️ **Conta corporativa não expõe saldo.** Com `tipo_login=corporativo`, o `info-conta` deixa de
 * devolver `creditos` (contrato da InfoSimples). Quem cobre isso é o `SaldoProvedorService`, que lê
 * o portal por RPA e cai no derivado (marco − gasto) quando a leitura falha — o monitoramento não
 * depende do `info-conta`. Ver `docs/provedores/infosimples/registradores-matric.md`.
 *
 * Contrato: docs/provedores/infosimples/registradores-matric.md.
 */
trait CredencialRegistradores
{
    /**
     * @return array{email?:string,senha?:string,pkcs12_cert?:string,pkcs12_pass?:string,tipo_login?:string}
     *                                                                                                       vazio quando não configurada
     */
    protected function credencialRegistradores(): array
    {
        $cred = $this->credencialPorCertificado() ?? $this->credencialPorSenha();

        if ($cred === []) {
            return [];
        }

        // Opcional: a API assume `saec` (conta padrão). Vira `corporativo` com a conta PJ.
        $tipoLogin = trim((string) config('consultas.registradores.tipo_login', ''));
        if ($tipoLogin !== '') {
            $cred['tipo_login'] = $tipoLogin;
        }

        return $cred;
    }

    protected function temCredencialRegistradores(): bool
    {
        return $this->credencialRegistradores() !== [];
    }

    /**
     * Certificado A1 da nossa conta PJ, em base64 — o modo preferido quando configurado.
     *
     * 🔴 **Lê o arquivo a cada chamada, sem cache.** Um `.pfx` memoizado num worker (processo longo)
     * sobreviveria à troca do certificado vencido: o arquivo novo estaria no disco e o worker
     * continuaria assinando com o velho até alguém reciclar a fila — e certificado vencido não
     * falha claro, devolve erro de autenticação na origem, faturado.
     *
     * `null` (e não `[]`) quando não há certificado: é o sinal de "use o outro modo", diferente de
     * "não há credencial nenhuma".
     *
     * @return array{pkcs12_cert:string,pkcs12_pass:string}|null
     */
    private function credencialPorCertificado(): ?array
    {
        $caminho = trim((string) config('consultas.registradores.certificado_caminho', ''));
        $senha = (string) config('consultas.registradores.certificado_senha', '');

        if ($caminho === '' || $senha === '') {
            return null;
        }

        if (! is_readable($caminho)) {
            // Configurado e ilegível é defeito de OPERAÇÃO (permissão, caminho errado, arquivo
            // movido) e precisa aparecer. Cair calado no e-mail/senha faria os pedidos saírem pela
            // conta errada — e ninguém perceberia até a fatura.
            Log::error('Certificado do RI Digital configurado mas ilegível — a credencial cai para e-mail/senha', [
                'caminho' => $caminho,
            ]);

            return null;
        }

        $conteudo = @file_get_contents($caminho);

        if ($conteudo === false || $conteudo === '') {
            Log::error('Certificado do RI Digital vazio ou ilegível', ['caminho' => $caminho]);

            return null;
        }

        // Binário num corpo `form-urlencoded` vai em base64 — o mesmo formato do certificado do
        // cliente no clearance (`CertificadoDigitalService`), que é o caminho já provado contra
        // esta API.
        return [
            'pkcs12_cert' => base64_encode($conteudo),
            'pkcs12_pass' => $senha,
        ];
    }

    /** @return array{email?:string,senha?:string} */
    private function credencialPorSenha(): array
    {
        $login = trim((string) config('consultas.registradores.login', ''));
        $senha = (string) config('consultas.registradores.senha', '');

        if ($login === '' || $senha === '') {
            return [];
        }

        return ['email' => $login, 'senha' => $senha];
    }
}
