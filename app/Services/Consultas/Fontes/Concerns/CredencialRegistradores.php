<?php

namespace App\Services\Consultas\Fontes\Concerns;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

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
        $cert = $this->credencialPorCertificado();

        // 🔴 FECHA em vez de cair para o e-mail/senha. O `[]` é "certificado configurado e
        // QUEBRADO" — e desde 2026-09-12 as duas credenciais são de CONTAS DIFERENTES: a de
        // senha é pessoal, de terceiro; a de certificado é a PJ. Cair calado de uma para a outra
        // protocolaria na conta errada, debitando o emolumento do caixa errado, e ninguém
        // perceberia até a fatura. Sem credencial, a fonte fica INDISPONÍVEL: não chama, não
        // cobra, não protocola. Este docblock já dizia isso e o código fazia o contrário.
        if ($cert === []) {
            return [];
        }

        $cred = $cert ?? $this->credencialPorSenha();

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
     * Três respostas, e a diferença entre as duas últimas é dinheiro:
     *
     * | Devolve | Significa | O chamador |
     * |---|---|---|
     * | `array` | certificado lido | usa |
     * | `null` | não configurado | tenta e-mail+senha |
     * | `[]` | configurado e QUEBRADO | **para** — não cai para a outra conta |
     *
     * ⚠️ O caminho aceita as DUAS grafias: absoluto, ou relativo ao disco `local` (raiz
     * `storage/app/private`), que é como `consultas.certificado_a1.caminho` já é escrito. Uma
     * convenção por chave de config era armadilha garantida no dia da virada — e o custo de errar
     * aqui não é um 500, é um pedido pago na conta errada.
     *
     * @return array{pkcs12_cert:string,pkcs12_pass:string}|array{}|null
     */
    private function credencialPorCertificado(): ?array
    {
        $caminho = trim((string) config('consultas.registradores.certificado_caminho', ''));
        $senha = (string) config('consultas.registradores.certificado_senha', '');

        if ($caminho === '' || $senha === '') {
            return null;
        }

        $conteudo = $this->lerCertificado($caminho);

        if ($conteudo === null || $conteudo === '') {
            // Configurado e ilegível é defeito de OPERAÇÃO (permissão, caminho errado, arquivo
            // movido) e precisa aparecer — e PARAR, não escolher outra conta por conta própria.
            Log::error('Certificado do RI Digital configurado mas ilegível — as fontes registradores/* ficam INDISPONÍVEIS', [
                'caminho' => $caminho,
            ]);

            return [];
        }

        // Binário num corpo `form-urlencoded` vai em base64 — o mesmo formato do certificado do
        // cliente no clearance (`CertificadoDigitalService`), que é o caminho já provado contra
        // esta API.
        return [
            'pkcs12_cert' => base64_encode($conteudo),
            'pkcs12_pass' => $senha,
        ];
    }

    /**
     * Lê o `.pfx` aceitando caminho absoluto OU relativo ao disco `local`.
     *
     * `null` = não deu para ler, por qualquer motivo. Quem chama transforma isso em parada, nunca
     * em troca de conta.
     */
    private function lerCertificado(string $caminho): ?string
    {
        if (is_readable($caminho)) {
            $conteudo = @file_get_contents($caminho);

            return $conteudo === false ? null : $conteudo;
        }

        try {
            $disco = Storage::disk('local');

            return $disco->exists($caminho) ? $disco->get($caminho) : null;
        } catch (\Throwable $e) {
            Log::error('Certificado do RI Digital ilegível no disco local', [
                'caminho' => $caminho,
                'erro' => $e->getMessage(),
            ]);

            return null;
        }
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
